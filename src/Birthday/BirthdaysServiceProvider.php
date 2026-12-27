<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\Foundation\AbstractServiceProvider;

class BirthdaysServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->bind(Source::class, BirthdaysExtension::class);
    }
}
