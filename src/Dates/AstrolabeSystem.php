<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Dates;

use ErnestDefoe\Astrolabe\Formatter;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * ernestdefoe/astrolabe's forum-wide calendar, which Calendar follows while it
 * is enabled (bound by Extend\Conditional in extend.php). No reader is passed:
 * an event's discussion post is the same for everyone who reads it.
 */
class AstrolabeSystem implements SystemSource
{
    public function __construct(private Formatter $astrolabe, private SettingsRepositoryInterface $settings)
    {
    }

    public function system(): array
    {
        $system = $this->astrolabe->system();
        $second = (string) $this->settings->get('ernestdefoe-astrolabe.second_calendar');

        return [
            'calendar' => CalendarSettings::pick($system['calendar'], self::CALENDARS, 'gregory'),
            'numerals' => CalendarSettings::pick($system['numerals'], self::NUMERALS, 'latn'),
            'second' => in_array($second, self::CALENDARS, true) ? $second : 'none',
        ];
    }
}
