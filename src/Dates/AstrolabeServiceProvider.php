<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Dates;

use Flarum\Foundation\AbstractServiceProvider;

/** Registered only while ernestdefoe/astrolabe is enabled (Extend\\Conditional in extend.php). */
class AstrolabeServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->bind(SystemSource::class, AstrolabeSystem::class);
    }
}
