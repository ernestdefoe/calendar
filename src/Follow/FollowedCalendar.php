<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A calendar of another site whose events show on this one, read-only.
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $color
 * @property bool $is_enabled
 * @property bool $is_waiting
 * @property Carbon|null $next_at
 * @property Carbon|null $tried_at
 * @property Carbon|null $updated_at when it was last known to be up to date
 * @property Carbon|null $read_at when its file was last read in full
 * @property int $failures in a row
 * @property string|null $error a CannotFollow reason, "status:404"
 * @property int $event_count
 * @property int $skipped_count
 * @property string|null $etag
 * @property string|null $last_modified
 * @property string|null $body_hash
 */
class FollowedCalendar extends AbstractModel
{
    /** An update that is under way, or was cut off, has this as its error. */
    public const STOPPED = 'stopped';

    protected $table = 'calendar_followed';

    protected $casts = [
        'is_enabled' => 'boolean',
        'is_waiting' => 'boolean',
        'failures' => 'integer',
        'event_count' => 'integer',
        'skipped_count' => 'integer',
        'next_at' => 'datetime',
        'tried_at' => 'datetime',
        'updated_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    /** @return HasMany<FollowedEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(FollowedEvent::class, 'followed_id');
    }

    /** Have the next scheduler run fetch it. */
    public function askForUpdate(): void
    {
        $this->is_waiting = true;
        $this->next_at = Carbon::now();
    }

    /** Another address is another calendar: nothing known about the old one applies. */
    public function changeUrl(string $url): void
    {
        if ($this->exists && $url !== $this->url) {
            $this->events()->delete();
            $this->forceFill([
                'etag' => null, 'last_modified' => null, 'body_hash' => null, 'read_at' => null, 'updated_at' => null,
                'tried_at' => null, 'error' => null, 'failures' => 0, 'event_count' => 0, 'skipped_count' => 0,
            ]);
            $this->askForUpdate();
        }

        $this->url = $url;
    }

    /** What the admin is told: waiting, updating, failed or updated. */
    public function state(): string
    {
        $running = $this->error === self::STOPPED && $this->tried_at?->gt(Carbon::now()->subMinutes(2));

        return match (true) {
            $running => 'updating',
            $this->is_waiting => 'waiting',
            $this->error !== null => 'failed',
            default => 'updated',
        };
    }
}
