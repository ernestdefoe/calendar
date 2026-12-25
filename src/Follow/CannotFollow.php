<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use RuntimeException;

/**
 * Why a calendar can't be followed. The message is a short reason the admin
 * page has words for (`follow_error_*`), with an HTTP status after a colon; it
 * never holds the address, which can be a secret one.
 */
class CannotFollow extends RuntimeException
{
    /** Not https, or not a web address at all. */
    public const ADDRESS = 'address';

    /** It leads into a private network, or to this server. */
    public const NOT_PUBLIC = 'not_public';

    /** There is no such site. */
    public const NOT_FOUND = 'not_found';

    /** It didn't answer, or not in time. */
    public const NO_ANSWER = 'no_answer';

    public const STATUS = 'status';

    public const REDIRECTS = 'redirects';

    public const TOO_LARGE = 'too_large';

    public const NO_CALENDAR = 'no_calendar';

    /** Its repeating events take too long to work out. */
    public const TOO_SLOW = 'too_slow';

    public const UNEXPECTED = 'unexpected';
}
