<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/*
 * Full-text indexes for event search (Search\FulltextFilter). Two, because an
 * index is only used for exactly the columns it covers, and the place is left
 * out of a search while the admin has the location field switched off.
 *
 * SQLite has no such index; core's search uses LIKE there and so does ours.
 * Laravel's own PostgreSQL index joins the columns without coalesce(), so an
 * event with no description would never be found; hence the statement here.
 * The names carry the table prefix: two forums can share one database.
 */
$indexes = [
    'calendar_events_search' => ['title', 'description', 'location'],
    'calendar_events_search_no_place' => ['title', 'description'],
];

return [
    'up' => function (Builder $schema) use ($indexes) {
        $db = $schema->getConnection();
        $prefix = $db->getTablePrefix();

        foreach ($indexes as $name => $columns) {
            if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
                $schema->table('calendar_events', fn (Blueprint $table) => $table->fullText($columns, $prefix.$name));
            } elseif ($db->getDriverName() === 'pgsql') {
                $config = (string) $db->table('settings')->where('key', 'pgsql_search_configuration')->value('value') ?: 'english';
                $document = implode(" || ' ' || ", array_map(fn (string $column) => "coalesce(\"$column\", '')", $columns));

                $db->statement(sprintf(
                    'CREATE INDEX "%s" ON %s USING gin (to_tsvector(%s::regconfig, %s))',
                    $prefix.$name,
                    $db->getQueryGrammar()->wrapTable('calendar_events'),
                    $db->getPdo()->quote($config),
                    $document
                ));
            }
        }
    },

    'down' => function (Builder $schema) use ($indexes) {
        $db = $schema->getConnection();

        foreach (array_keys($indexes) as $name) {
            $name = $db->getTablePrefix().$name;

            if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
                $schema->table('calendar_events', fn (Blueprint $table) => $table->dropFullText($name));
            } elseif ($db->getDriverName() === 'pgsql') {
                $db->statement('DROP INDEX IF EXISTS "'.$name.'"');
            }
        }
    },
];
