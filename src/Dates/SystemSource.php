<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Dates;

/** The calendar system, numerals and second calendar Calendar writes its dates in. */
interface SystemSource
{
    public const CALENDARS = ['gregory', 'persian', 'hebrew', 'islamic-umalqura', 'japanese', 'buddhist'];

    public const NUMERALS = ['latn', 'arabext', 'arab', 'beng', 'deva'];

    /** @return array{calendar: string, numerals: string, second: string} second is 'none' or a calendar */
    public function system(): array;
}
