<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/* The calendars of other sites the forum follows, and how the last update went. */
return Migration::createTable('calendar_followed', function (Blueprint $table) {
    $table->increments('id');
    $table->string('name', 100);
    $table->text('url');
    $table->string('color', 20);
    $table->boolean('is_enabled')->default(true);

    // An admin asked for an update that hasn't begun yet.
    $table->boolean('is_waiting')->default(true);
    $table->dateTime('next_at')->nullable()->index();
    $table->dateTime('tried_at')->nullable();
    $table->dateTime('updated_at')->nullable();
    $table->dateTime('read_at')->nullable();
    $table->unsignedInteger('failures')->default(0);
    $table->string('error', 40)->nullable();
    $table->unsignedInteger('event_count')->default(0);
    $table->unsignedInteger('skipped_count')->default(0);

    // What the other site is asked with, so an unchanged calendar isn't sent again.
    $table->string('etag', 255)->nullable();
    $table->string('last_modified', 255)->nullable();
    $table->char('body_hash', 40)->nullable();
});
