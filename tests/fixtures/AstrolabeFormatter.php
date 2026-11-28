<?php

/*
 * A stand-in for ernestdefoe/astrolabe's Formatter, which these tests can't
 * install (Astrolabe is released separately): it answers system() from the
 * same settings the real one reads, so binding AstrolabeServiceProvider can be
 * tested. Loaded only by the test that needs it, and only when the real class
 * isn't there.
 */

namespace ErnestDefoe\Astrolabe;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;

class Formatter
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /** @return array{calendar: string, numerals: string} */
    public function system(?User $reader = null): array
    {
        return [
            'calendar' => (string) $this->settings->get('ernestdefoe-astrolabe.calendar'),
            'numerals' => (string) $this->settings->get('ernestdefoe-astrolabe.numerals'),
        ];
    }
}
