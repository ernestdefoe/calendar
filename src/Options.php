<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The admin's on/off options the server acts on. An unset value is the
 * default, so a forum that never saved the setting keeps what it had.
 */
class Options
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /** RSVP buttons for every event (a category can still switch its own off). */
    public function rsvpEnabled(): bool
    {
        return $this->flag('rsvp_enabled', true);
    }

    /** Event descriptions formatted like posts (Markdown, BBCode, links, embeds). */
    public function formatDescriptions(): bool
    {
        return $this->flag('format_descriptions', false);
    }

    /** Members' birthdays on the calendar page itself. */
    public function calendarBirthdays(): bool
    {
        return $this->flag('calendar_birthdays', false);
    }

    private function flag(string $key, bool $default): bool
    {
        $value = $this->settings->get('ernestdefoe-calendar.'.$key);

        return $value === null || $value === '' ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
