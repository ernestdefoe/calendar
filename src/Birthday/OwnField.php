<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** The birthday members enter in Calendar's own field, which is indexed. */
class OwnField implements Source
{
    public function allows(User $actor): bool
    {
        return true;
    }

    public function shown(Builder $query): void
    {
        $query->whereNotNull('users.cal_birthday');
    }

    public function on(Builder $query, array $days): void
    {
        $query->whereIn('users.cal_birthday', $days);
    }

    public function monthDay(): string
    {
        return User::query()->getQuery()->getGrammar()->wrap('users.cal_birthday');
    }
}
