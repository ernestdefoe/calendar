<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

/** What another site sent. Without a body, the calendar is unchanged. */
final readonly class Answer
{
    public function __construct(public ?string $body, public ?string $etag = null, public ?string $lastModified = null)
    {
    }
}
