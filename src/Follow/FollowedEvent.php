<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * One date of a followed calendar. A whole day is its date at UTC midnight, as
 * in calendar_events, and `end_at` is the last day it covers.
 *
 * @property int $id
 * @property int $followed_id
 * @property string $title
 * @property string|null $description plain text
 * @property string|null $location
 * @property string|null $url
 * @property Carbon $start_at
 * @property Carbon $end_at the same as start_at when the calendar gives no end
 * @property bool $all_day
 */
class FollowedEvent extends AbstractModel
{
    protected $table = 'calendar_followed_events';

    protected $casts = ['start_at' => 'datetime', 'end_at' => 'datetime', 'all_day' => 'boolean', 'followed_id' => 'integer'];
}
