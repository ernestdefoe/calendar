<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Dates;

use Flarum\Settings\SettingsRepositoryInterface;

/** Calendar's own settings (Admin → Calendar), each checked against its list. */
class CalendarSettings implements SystemSource
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function system(): array
    {
        $second = (string) $this->settings->get('ernestdefoe-calendar.second_calendar');

        return [
            'calendar' => self::pick((string) $this->settings->get('ernestdefoe-calendar.calendar_system'), self::CALENDARS, 'gregory'),
            'numerals' => self::pick((string) $this->settings->get('ernestdefoe-calendar.numerals'), self::NUMERALS, 'latn'),
            'second' => in_array($second, self::CALENDARS, true) ? $second : 'none',
        ];
    }

    /** `$value` when it is one of `$allowed`, else `$fallback`. */
    public static function pick(string $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }
}
