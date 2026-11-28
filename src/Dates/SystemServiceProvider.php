<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Dates;

use Flarum\Foundation\AbstractServiceProvider;

/** Calendar's own settings, unless AstrolabeServiceProvider binds Astrolabe's. */
class SystemServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->bind(SystemSource::class, CalendarSettings::class);
    }
}
