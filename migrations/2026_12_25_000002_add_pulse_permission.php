<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

/* Everyone had the Forum pulse before there was a permission, so it starts there. */
return Migration::addPermissions([
    'calendar.viewPulse' => Group::GUEST_ID,
]);
