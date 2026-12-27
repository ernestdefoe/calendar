<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Access;

use ErnestDefoe\Calendar\Birthday\Source;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose birthday the calendar shows to someone: the ability is
 * `viewCalendarBirthday`, and an extension that hides members adds a scope of
 * its own to it.
 */
class ScopeBirthdays
{
    public const ABILITY = 'viewCalendarBirthday';

    public function __construct(private Source $source)
    {
    }

    /** @param Builder<User> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if ($actor->cannot('calendar.viewCelebrations') || ! $this->source->allows($actor)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereVisibleTo($actor)
            ->where('users.is_email_confirmed', true);

        $this->source->shown($query);
    }
}
