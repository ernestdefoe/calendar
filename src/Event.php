<?php

namespace ErnestDefoe\Calendar;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Recurrence\NextDate;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Discussion\Discussion;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A calendar event.
 *
 * Hybrid model: an Event is its own first-class record (so the calendar and the
 * iCal feed stay clean and self-contained), but may optionally link to a
 * Discussion (`discussion_id`) that hosts comments/notifications for it.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $category_id
 * @property int|null $discussion_id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property \Carbon\Carbon $start_at
 * @property \Carbon\Carbon|null $end_at
 * @property bool $all_day
 * @property string $timezone
 * @property string|null $location
 * @property string|null $url
 * @property string|null $cover_url
 * @property string|null $rrule
 * @property string|null $organizer_name
 * @property bool $is_published
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Event extends AbstractModel
{
    use ScopeVisibilityTrait;

    protected $table = 'calendar_events';

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'all_day' => 'boolean',
        'is_published' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $attributes = [
        'all_day' => false,
        'timezone' => 'UTC',
        'is_published' => true,
    ];

    /**
     * The admin can switch the location field off (`location_mode` = off) for
     * forums whose events all happen online. The stored value is kept, so
     * switching it back on restores it, but while it is off every reader — the
     * API, the .ics feed, Google Calendar links, event threads — sees none.
     */
    public function getLocationAttribute(?string $value): ?string
    {
        return $value !== null && ! self::locationEnabled() ? null : $value;
    }

    public static function locationEnabled(): bool
    {
        // Static on purpose: the model accessor above reads it, and Eloquent
        // builds models with `new`, so they can't take constructor injection.
        return resolve(SettingsRepositoryInterface::class)->get('ernestdefoe-calendar.location_mode') !== 'off';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<EventCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'category_id');
    }

    /** @return BelongsTo<Discussion, $this> */
    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class, 'discussion_id');
    }

    /** @return HasMany<EventRsvp, $this> */
    public function rsvps(): HasMany
    {
        return $this->hasMany(EventRsvp::class, 'event_id');
    }

    public function isRecurring(): bool
    {
        return ! empty($this->rrule);
    }

    private ?NextDate $nextDate = null;

    /** When it is on now or next, or was last; worked out once per loaded event. */
    public function nextDate(?Carbon $now = null): NextDate
    {
        return $this->nextDate ??= NextDate::of($this, $now);
    }

    /**
     * Events that overlap the [$from, $to] window. For recurring events this only
     * matches the SERIES anchor by its first occurrence window being before $to;
     * occurrence expansion within the range is done in the recurrence layer.
     */
    public function scopeInWindow(Builder $query, Carbon $from, Carbon $to): Builder
    {
        // A series anchor that starts after the window end can't produce any
        // occurrence inside [$from, $to], so we only need rows whose start_at is
        // on/before $to. The inner orWhereNotNull('rrule') already pulls in
        // recurring series that started before the window (their occurrences are
        // expanded in the recurrence layer) — so the old standalone
        // `orWhere(whereNotNull('rrule'))` was a strict superset that loaded
        // EVERY recurring event ever created on every window query. Dropped.
        return $query->where('start_at', '<=', $to)
            // …and either ends after the window starts, is open-ended, or recurs.
            ->where(function (Builder $q2) use ($from) {
                $q2->whereNull('end_at')
                    ->orWhere('end_at', '>=', $from)
                    ->orWhereNotNull('rrule');
            });
    }
}
