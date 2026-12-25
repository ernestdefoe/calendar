<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use Flarum\Queue\AbstractJob;

class UpdateJob extends AbstractJob
{
    /** Once: the updater decides itself when to try again. */
    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(private int $id)
    {
        parent::__construct();
    }

    public function handle(Updater $updater): void
    {
        $updater->update($this->id);
    }
}
