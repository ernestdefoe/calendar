<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * The dates of followed calendars, each date of a repeating event a row of its
 * own: a copy that is replaced as the calendar changes, never edited here.
 */
return Migration::createTable('calendar_followed_events', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('followed_id');
    $table->char('hash', 40);
    $table->string('title', 255);
    $table->text('description')->nullable();
    $table->string('location', 255)->nullable();
    $table->string('url', 600)->nullable();
    $table->dateTime('start_at');
    $table->dateTime('end_at');
    $table->boolean('all_day');

    $table->unique(['followed_id', 'hash']);
    $table->index(['followed_id', 'start_at']);
    $table->foreign('followed_id')->references('id')->on('calendar_followed')->cascadeOnDelete();
});
