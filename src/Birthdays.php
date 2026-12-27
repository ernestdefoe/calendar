<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar;

use Carbon\CarbonImmutable;
use ErnestDefoe\Calendar\Access\ScopeBirthdays;
use ErnestDefoe\Calendar\Birthday\Source;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Members' birthdays on the calendar, for the days of a span. Only what someone
 * may see is counted, and never a year: all that leaves here is month and day.
 */
class Birthdays
{
    /** Members in one answer of on(). */
    public const PAGE = 50;

    public function __construct(private BasicUser $basicUser, private Source $source)
    {
    }

    /** Whether someone may see members' birthdays at all. */
    public function allowed(User $actor): bool
    {
        return $actor->can('calendar.viewCelebrations') && $this->source->allows($actor);
    }

    /**
     * How many there are on each day, with the member's name where it is one:
     * one query, whatever the number of days and members, and now and then the
     * source's own to read its list.
     *
     * @return list<array{date: string, count: int, name: string|null}>
     */
    public function between(User $actor, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        for ($day = $from->startOfDay(); $day <= $to; $day = $day->addDay()) {
            $days[$day->toDateString()] = self::keys($day);
        }

        // Raw, because the query builder has no way to select two aggregates.
        $monthDay = $this->source->monthDay();
        $perDay = $this->born($actor, array_values(array_unique(array_merge(...array_values($days)))))
            ->groupByRaw($monthDay)
            ->selectRaw($monthDay.' as month_day, MIN('.$this->wrap('users.id').') as first_id, COUNT(*) as birthdays')
            ->toBase();

        $found = User::query()
            ->joinSub($perDay, 'per_day', 'per_day.first_id', '=', 'users.id')
            ->select('users.*', 'per_day.birthdays', 'per_day.month_day')
            ->get()
            // A plain collection: a model collection's only() looks for ids.
            ->toBase()
            ->keyBy('month_day');

        $out = [];
        foreach ($days as $date => $keys) {
            $members = $found->only($keys);
            $count = (int) $members->sum('birthdays');

            if ($count > 0) {
                $out[] = ['date' => $date, 'count' => $count, 'name' => $count === 1 ? $members->first()->display_name : null];
            }
        }

        return $out;
    }

    /**
     * The members whose birthday shows on a day, by name.
     *
     * @return array{people: list<array<string, mixed>>, more: bool}
     */
    public function on(User $actor, CarbonImmutable $day, int $offset = 0): array
    {
        $members = $this->byName($this->born($actor, self::keys($day)))
            ->offset($offset)
            ->limit(self::PAGE + 1)
            ->get();

        return [
            'people' => $members->take(self::PAGE)->map($this->person(...))->values()->all(),
            'more' => $members->count() > self::PAGE,
        ];
    }

    /**
     * The members born on exactly this day, "12-25", by name.
     *
     * @return list<array<string, mixed>>
     */
    public function exactly(User $actor, string $monthDay, int $limit): array
    {
        return $this->byName($this->born($actor, [$monthDay]))
            ->limit($limit)
            ->get()
            ->map($this->person(...))
            ->values()->all();
    }

    /**
     * By name, and not through the index on it: with a LIMIT, MySQL would go
     * through all members in that order until it met enough of these few.
     *
     * @param Builder<User> $query
     * @return Builder<User>
     */
    private function byName(Builder $query): Builder
    {
        return $query->orderByRaw('LOWER('.$this->wrap('users.username').')')->orderBy('users.id');
    }

    /** @return array<string, mixed> */
    private function person(User $user): array
    {
        return ['userId' => (int) $user->id] + $this->basicUser->of($user);
    }

    /**
     * The members born on these days whose birthday someone may see.
     *
     * @param list<string> $days
     * @return Builder<User>
     */
    private function born(User $actor, array $days): Builder
    {
        $query = User::query()->whereVisibleTo($actor, ScopeBirthdays::ABILITY);

        if ($this->allowed($actor)) {
            $this->source->on($query, $days);
        }

        return $query;
    }

    /**
     * The stored birthdays that fall on a day; February 29 is the 28th in years without one.
     *
     * @return list<string>
     */
    private static function keys(CarbonImmutable $day): array
    {
        $key = $day->format('m-d');

        return $key === '02-28' && ! $day->isLeapYear() ? [$key, '02-29'] : [$key];
    }

    private function wrap(string $column): string
    {
        return User::query()->getQuery()->getGrammar()->wrap($column);
    }
}
