<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Search;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Event;
use Flarum\Search\Database\AbstractSearcher;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds events the actor may see: what is on or coming up first, soonest
 * first, then what is over, latest first. A repeating event is one result,
 * placed by its next date.
 */
class EventSearcher extends AbstractSearcher
{
    public function getQuery(User $actor): Builder
    {
        return Event::whereVisibleTo($actor)->select('calendar_events.*');
    }

    protected function applySort(DatabaseSearchState $state, ?array $sort = null, bool $sortIsDefault = false): void
    {
        if ($sort && ! $sortIsDefault) {
            parent::applySort($state, $sort, $sortIsDefault);

            return;
        }

        $this->sortByNextDate($state->getQuery(), Carbon::now());
    }

    /**
     * SQL can't expand a repeat rule, so the matching series (only those, and
     * only the columns this needs) are worked out here and handed back to the
     * query, which then sorts and pages everything together.
     *
     * @param Builder<Event> $query
     */
    private function sortByNextDate(Builder $query, Carbon $now): void
    {
        $series = (clone $query)->toBase()
            ->select(['calendar_events.id', 'start_at', 'end_at', 'all_day', 'rrule'])
            ->where('rrule', '<>', '')
            ->get();

        $over = $current = $dates = $dateBindings = [];
        foreach (Event::hydrate($series->all()) as $event) {
            $next = $event->nextDate($now);
            $id = (int) $event->id;

            $next->past ? $over[] = $id : $current[] = $id;
            $dates[] = "WHEN $id THEN ?";
            $dateBindings[] = $next->start->toDateTimeString();
        }

        $grammar = $query->getQuery()->getGrammar();
        [$id, $start, $end, $allDay] = array_map(
            fn (string $column) => $grammar->wrap('calendar_events.'.$column),
            ['id', 'start_at', 'end_at', 'all_day']
        );

        $past = '(CASE '
            .($over ? "WHEN $id IN (".implode(',', $over).') THEN 1 ' : '')
            .($current ? "WHEN $id IN (".implode(',', $current).') THEN 0 ' : '')
            ."WHEN COALESCE($end, $start) < (CASE WHEN $allDay THEN ? ELSE ? END) THEN 1 ELSE 0 END)";
        // Typed for PostgreSQL, which reads bare parameters here as text.
        if ($query->getConnection()->getDriverName() === 'pgsql') {
            $past = str_replace('THEN ? ELSE ?', 'THEN ?::timestamp ELSE ?::timestamp', $past);
        }
        $pastBindings = [$now->copy()->subDay()->toDateTimeString(), $now->toDateTimeString()];

        $date = $dates ? "(CASE $id ".implode(' ', $dates)." ELSE $start END)" : $start;

        $query
            ->orderByRaw($past, $pastBindings)
            ->orderByRaw("CASE WHEN $past = 0 THEN $date END", [...$pastBindings, ...$dateBindings])
            ->orderByRaw("$date DESC", $dateBindings);
    }
}
