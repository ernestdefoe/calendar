<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\User\User;

/** A member entered or changed their birthday: its month is read again, so it shows right away. */
class ReadMonthAgain
{
    public function __construct(private BirthdaysExtension $birthdays)
    {
    }

    public function handle(User $user): void
    {
        $birthday = $user->getAttribute('birthday');

        if ($birthday && ($user->wasRecentlyCreated || $user->wasChanged('birthday'))) {
            $this->birthdays->forget($birthday->format('m'));
        }
    }
}
