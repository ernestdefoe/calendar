<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Access;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The events the calendar lists for someone: published ones, on a forum they
 * can view. An extension with a stricter rule (events for one group, say) adds
 * its own scope, and search follows it: results and counts alike.
 */
class ScopeEventVisibility
{
    /** @param Builder<\ErnestDefoe\Calendar\Event> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if ($actor->cannot('viewForum')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('calendar_events.is_published', true);
    }
}
