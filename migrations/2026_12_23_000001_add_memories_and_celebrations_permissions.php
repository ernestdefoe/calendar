<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

/*
 * Everyone who can view the forum saw both widgets before these permissions
 * existed, so both start at Everyone. Viewing the forum is still required too:
 * on a private forum, guests get neither.
 */
return Migration::addPermissions([
    'calendar.viewMemories' => Group::GUEST_ID,
    'calendar.viewCelebrations' => Group::GUEST_ID,
]);
