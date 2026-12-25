<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar;

use Carbon\CarbonImmutable;
use ErnestDefoe\Calendar\Access\ScopeBirthdays;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Members' birthdays on the calendar, for the days of a span. Only what someone
 * may see is counted, and never a year: only month and day are ever stored.
 */
class Birthdays
{
    /** Members in one answer of on(). */
    public const PAGE = 50;

    public function __construct(private BasicUser $basicUser)
    {
    }

    /**
     * How many there are on each day, with the member's name where it is one:
     * one query, whatever the number of days and members.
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
        $perDay = $this->visibleTo($actor)
            ->whereIn('users.cal_birthday', array_values(array_unique(array_merge(...array_values($days)))))
            ->groupBy('users.cal_birthday')
            ->selectRaw('MIN('.$this->wrap('users.id').') as first_id, COUNT(*) as birthdays')
            ->toBase();

        $found = User::query()
            ->joinSub($perDay, 'per_day', 'per_day.first_id', '=', 'users.id')
            ->select('users.*', 'per_day.birthdays')
            ->get()
            // A plain collection: a model collection's only() looks for ids.
            ->toBase()
            ->keyBy('cal_birthday');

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
        $members = $this->visibleTo($actor)
            ->whereIn('users.cal_birthday', self::keys($day))
            ->orderBy('users.username')
            ->offset($offset)
            ->limit(self::PAGE + 1)
            ->get();

        return [
            'people' => $members->take(self::PAGE)->map(fn (User $user) => ['userId' => (int) $user->id] + $this->basicUser->of($user))->values()->all(),
            'more' => $members->count() > self::PAGE,
        ];
    }

    /** @return Builder<User> */
    private function visibleTo(User $actor): Builder
    {
        return User::query()->whereVisibleTo($actor, ScopeBirthdays::ABILITY);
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
