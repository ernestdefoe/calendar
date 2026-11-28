<?php

/*
 * AstrolabeSystem reads ernestdefoe/astrolabe's Formatter. Astrolabe is an
 * optional, separately released extension, so it stays out of require-dev;
 * this is the one method Calendar calls, for PHPStan. Never autoloaded;
 * extend.php binds AstrolabeSystem only while Astrolabe is enabled.
 */

namespace ErnestDefoe\Astrolabe;

use Flarum\User\User;

class Formatter
{
    /** @return array{calendar: string, numerals: string} */
    public function system(?User $reader = null): array
    {
        return ['calendar' => 'gregory', 'numerals' => 'latn'];
    }
}
