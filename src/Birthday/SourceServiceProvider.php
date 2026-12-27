<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Birthday;

use Flarum\Foundation\AbstractServiceProvider;

class SourceServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->bind(Source::class, OwnField::class);
    }
}
