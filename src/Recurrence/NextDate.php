<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Recurrence;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Event;

/**
 * The one date a search result shows for an event: the time it is on now or
 * next, or the last time it was on once it is over. For an event that doesn't
 * repeat that is simply its own date.
 */
class NextDate
{
    private function __construct(
        public readonly Carbon $start,
        public readonly ?Carbon $end,
        public readonly bool $past,
    ) {
    }

    public static function of(Event $event, ?Carbon $now = null): self
    {
        $now ??= Carbon::now();
        $start = $event->start_at->copy();
        $length = $event->end_at ? (int) $start->diffInSeconds($event->end_at) : 0;
        // Anything still on at $now started after this. An all-day event's end
        // is stored as its last day's midnight, and it runs to that day's end.
        $current = $now->copy()->subSeconds($length + ($event->all_day ? 86400 : 0));

        if ($event->isRecurring()) {
            $next = RecurrenceExpander::occurrences($event->rrule, $start, $current, $now->copy()->addYears(50), 1)[0] ?? null;

            if ($next === null) {
                $all = RecurrenceExpander::occurrences($event->rrule, $start, $start, $now, PHP_INT_MAX);
                $start = end($all) ?: $start;
            } else {
                $start = $next;
            }
        }

        return new self($start, $event->end_at ? $start->copy()->addSeconds($length) : null, $start->lt($current));
    }
}
