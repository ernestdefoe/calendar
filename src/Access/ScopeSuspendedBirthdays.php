<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Access;

use Carbon\Carbon;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** With flarum/suspend enabled: a suspended member's birthday stays out until they are back. */
class ScopeSuspendedBirthdays
{
    /** @param Builder<User> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNull('users.suspended_until')
            ->orWhere('users.suspended_until', '<=', Carbon::now()));
    }
}
