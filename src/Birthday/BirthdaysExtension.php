<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\Grammars;
use RuntimeException;

/**
 * The birthday of datlechin/flarum-birthdays, with its permission and each
 * member's choice to show it.
 *
 * Its column is a whole date without an index, so finding a month's birthdays
 * reads every member. Who was born on which day is therefore kept for a while,
 * a month at a time. That list only narrows the search: the query still asks
 * the table for the day and the member's choice, so a birthday that was hidden
 * or changed a moment ago is never shown from it.
 */
class BirthdaysExtension implements Source
{
    /** Seconds a month's list is kept. */
    private const TTL = 600;

    private const CACHE = 'ernestdefoe-calendar.birthdays.';

    public function __construct(private Repository $cache)
    {
    }

    public function allows(User $actor): bool
    {
        return $actor->hasPermission('user.viewBirthday');
    }

    public function shown(Builder $query): void
    {
        $query->whereNotNull('users.birthday')->where('users.show_birthday', true);
    }

    public function on(Builder $query, array $days): void
    {
        $query->whereIntegerInRaw('users.id', $this->bornOn($days))
            ->whereIn(new Expression($this->monthDay()), $days);
    }

    public function monthDay(): string
    {
        $grammar = User::query()->getQuery()->getGrammar();
        $column = $grammar->wrap('users.birthday');

        return match (true) {
            $grammar instanceof Grammars\SQLiteGrammar => "strftime('%m-%d', $column)",
            $grammar instanceof Grammars\PostgresGrammar => "to_char($column, 'MM-DD')",
            $grammar instanceof Grammars\MySqlGrammar => "date_format($column, '%m-%d')",
            default => throw new RuntimeException('Unsupported database grammar: '.$grammar::class),
        };
    }

    /** Has a month's list ("06") read again the next time it is needed. */
    public function forget(string $month): void
    {
        $this->cache->forget(self::CACHE.$month);
    }

    /**
     * @param list<string> $days
     * @return list<string> member ids
     */
    private function bornOn(array $days): array
    {
        $months = array_values(array_unique(array_map(fn (string $day) => substr($day, 0, 2), $days)));
        $lists = [];
        foreach ($months as $month) {
            $lists[$month] = $this->cache->get(self::CACHE.$month);
        }

        $missing = array_keys(array_filter($lists, 'is_null'));
        if ($missing) {
            foreach ($this->read($missing) as $month => $list) {
                $this->cache->put(self::CACHE.$month, $list, self::TTL);
                $lists[$month] = $list;
            }
        }

        $ids = array_filter(array_map(fn (string $day) => $lists[substr($day, 0, 2)][$day] ?? '', $days));

        return $ids ? explode(',', implode(',', $ids)) : [];
    }

    /**
     * Who was born on each day of these months, in one query. The ids of a day
     * are one string, which takes a tenth of the memory of an array.
     *
     * @param list<string|int> $months
     * @return array<string|int, array<string, string>>
     */
    private function read(array $months): array
    {
        $born = User::query()->toBase()
            ->where(function (QueryBuilder $query) use ($months) {
                foreach ($months as $month) {
                    $query->orWhereMonth('users.birthday', $month);
                }
            })
            ->selectRaw(User::query()->getQuery()->getGrammar()->wrap('users.id').' as id, '.$this->monthDay().' as month_day')
            ->cursor();

        $lists = array_fill_keys($months, []);
        foreach ($born as $row) {
            $list = &$lists[substr($row->month_day, 0, 2)][$row->month_day];
            $list = $list === null ? (string) $row->id : $list.','.$row->id;
            unset($list);
        }

        return $lists;
    }
}
