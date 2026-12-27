<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where members' birthdays come from: Calendar's own field, or an extension
 * that has one. Only ever a month and a day, "12-25"; never a year.
 */
interface Source
{
    /** What the source itself asks of a visitor, beside Calendar's own permission. */
    public function allows(User $actor): bool;

    /**
     * Keeps the members who let others see their birthday.
     *
     * @param Builder<User> $query
     */
    public function shown(Builder $query): void;

    /**
     * Keeps the members born on one of these days.
     *
     * @param Builder<User> $query
     * @param list<string> $days
     */
    public function on(Builder $query, array $days): void;

    /** The SQL of a member's month and day, for the database in use. */
    public function monthDay(): string;
}
