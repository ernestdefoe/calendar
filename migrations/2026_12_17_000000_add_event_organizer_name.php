<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// The "Organized by" name a calendar manager can set on an event (a club, a
// guild, the person running it when someone else posted it). Empty = the
// member who created the event, as before.
return [
    'up' => function (Builder $schema) {
        if ($schema->hasColumn('calendar_events', 'organizer_name')) {
            return;
        }

        $schema->table('calendar_events', function (Blueprint $table) {
            $table->string('organizer_name', 100)->nullable();
        });
    },

    'down' => function (Builder $schema) {
        $schema->table('calendar_events', function (Blueprint $table) {
            $table->dropColumn('organizer_name');
        });
    },
];
