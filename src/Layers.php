<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Follow\FollowedCalendar;
use ErnestDefoe\Calendar\Follow\FollowedEvent;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;

/**
 * What the calendar page shows beside the forum's own events: members'
 * birthdays and the events of followed calendars. Asked for by that page only,
 * so widgets, the feed and the search never carry them.
 */
class Layers
{
    /** In the filter, "~birthdays" and "~3" (a followed calendar); no category has a slug like that. */
    public const PREFIX = '~';

    private const MAX_EVENTS = 1000;

    /** Over a longer span (the list looks a year ahead), birthdays are those of its first days. */
    private const BIRTHDAY_DAYS = 31;

    public function __construct(private Options $options, private Birthdays $birthdays, private ConnectionInterface $db)
    {
    }

    /**
     * @param string $filter '' for all of them, or one of them
     * @return array{birthdays: list<array<string, mixed>>|null, followed: list<array<string, mixed>>, calendars: list<array<string, mixed>>}
     */
    public function between(User $actor, Carbon $from, Carbon $to, string $filter): array
    {
        $birthdaysOn = $this->options->calendarBirthdays() && $actor->can('calendar.viewCelebrations');
        $calendars = $this->calendars();
        $shown = $filter === '' ? $calendars : array_filter($calendars, fn (array $c) => $filter === self::PREFIX.$c['id']);

        return [
            // null: not for this visitor at all, so the filter doesn't offer them.
            'birthdays' => match (true) {
                ! $birthdaysOn => null,
                in_array($filter, ['', self::PREFIX.'birthdays'], true) => $this->birthdaysBetween($actor, $from, $to),
                default => [],
            },
            'followed' => $shown ? $this->followed(array_column($shown, 'id'), $from, $to) : [],
            'calendars' => $calendars,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function birthdaysBetween(User $actor, Carbon $from, Carbon $to): array
    {
        $from = $from->toImmutable()->utc();
        $to = $to->toImmutable()->utc();

        return $this->birthdays->between($actor, $from, $from->diffInDays($to) > 62 ? $from->addDays(self::BIRTHDAY_DAYS) : $to);
    }

    /** @return list<array{id: int, name: string, color: string}> */
    private function calendars(): array
    {
        try {
            return FollowedCalendar::query()->where('is_enabled', true)->orderBy('name')->get(['id', 'name', 'color'])
                ->map(fn (FollowedCalendar $c) => ['id' => (int) $c->id, 'name' => $c->name, 'color' => $c->color])
                ->values()->all();
        } catch (QueryException $e) {
            // Between updating the extension and running its migrations the
            // table isn't there yet; the calendar still has to open.
            if ($this->db->getSchemaBuilder()->hasTable('calendar_followed')) { // standards-ok: only after the query failed, never on a normal request
                throw $e;
            }

            return [];
        }
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    private function followed(array $ids, Carbon $from, Carbon $to): array
    {
        return FollowedEvent::query()
            ->whereIn('followed_id', $ids)
            ->where('start_at', '<=', $to)
            // A day more: a whole day is stored as its UTC midnight, which is
            // before the visitor's own midnight west of Greenwich.
            ->where('end_at', '>=', $from->copy()->subDay())
            ->orderBy('start_at')
            ->limit(self::MAX_EVENTS)
            ->get()
            ->map(fn (FollowedEvent $event) => [
                'calendarId' => $event->followed_id,
                'title' => $event->title,
                'description' => $event->description,
                'start' => $event->start_at->toIso8601String(),
                'end' => $event->end_at->eq($event->start_at) ? null : $event->end_at->toIso8601String(),
                'allDay' => $event->all_day,
                'location' => Event::locationEnabled() ? $event->location : null,
                'url' => $event->url,
            ])
            ->values()->all();
    }
}
