<?php

namespace ErnestDefoe\Calendar\Api;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Event;
use Flarum\Foundation\ValidationException;
use Flarum\User\User;
use Illuminate\Support\Str;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Validates and applies incoming event attributes onto an Event model. Datetimes
 * arrive as ISO strings (the client sends UTC); we store them in UTC and keep
 * the chosen display timezone in `timezone`.
 */
class EventInput
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function apply(Event $event, array $attrs, bool $creating, ?User $actor = null): void
    {
        $errors = [];

        if (array_key_exists('title', $attrs) || $creating) {
            $title = trim((string) ($attrs['title'] ?? ''));
            if ($title === '') {
                $errors['title'] = $this->t('title_required');
            } else {
                $event->title = mb_substr($title, 0, 255);
            }
        }

        if (array_key_exists('start', $attrs) || $creating) {
            $start = self::parseDate($attrs['start'] ?? null);
            if (! $start) {
                $errors['start'] = $this->t('start_required');
            } else {
                $event->start_at = $start;
            }
        }

        if (array_key_exists('end', $attrs)) {
            $end = self::parseDate($attrs['end']);
            $event->end_at = $end; // null clears it
            if ($end && isset($event->start_at) && $end->lt($event->start_at)) {
                $errors['end'] = $this->t('end_before_start');
            }
        }

        if (array_key_exists('allDay', $attrs)) {
            $event->all_day = (bool) $attrs['allDay'];
        }
        if (array_key_exists('timezone', $attrs)) {
            $event->timezone = self::safeTimezone((string) $attrs['timezone']);
        }
        if (array_key_exists('description', $attrs)) {
            $event->description = mb_substr((string) $attrs['description'], 0, 20000);
        }
        // Ignored while the admin has the location field switched off.
        if (array_key_exists('location', $attrs) && Event::locationEnabled()) {
            $event->location = self::str($attrs['location'], 255);
        }
        if (array_key_exists('url', $attrs)) {
            $event->url = self::url($attrs['url']);
        }
        if (array_key_exists('coverUrl', $attrs)) {
            $event->cover_url = self::url($attrs['coverUrl']);
        }
        if (array_key_exists('rrule', $attrs)) {
            $event->rrule = self::rrule($attrs['rrule']);
        }
        // Only a calendar manager names someone else as the organizer; anyone
        // else's value is ignored, as a switched-off location is.
        if (array_key_exists('organizerName', $attrs) && $actor && ($actor->isAdmin() || $actor->hasPermission('calendar.manage'))) {
            $event->organizer_name = self::str($attrs['organizerName'], 100);
        }
        if (array_key_exists('categoryId', $attrs)) {
            $event->category_id = $attrs['categoryId'] ? (int) $attrs['categoryId'] : null;
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        if ($creating || ! $event->slug) {
            $event->slug = self::uniqueSlug($event->title, $event->id);
        }
    }

    /**
     * Validation messages reach the member, so they are translated rather than
     * hardcoded English.
     */
    private function t(string $key): string
    {
        $full = 'ernestdefoe-calendar.api.'.$key;

        try {
            $translated = $this->translator->trans($full);
        } catch (\Throwable $e) {
            return $full;
        }

        // Symfony returns the key itself when nothing is registered; the raw key
        // is not a sentence, so fall back to something a human can read.
        return $translated === $full ? self::FALLBACK[$key] ?? $full : $translated;
    }

    private const FALLBACK = [
        'title_required' => 'The title is required.',
        'start_required' => 'A valid start date/time is required.',
        'end_before_start' => 'The end must be after the start.',
    ];

    private static function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->utc();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function safeTimezone(string $tz): string
    {
        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }

    private static function str(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function url(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        // Root-relative paths (e.g. FoF Upload's local file URLs) are allowed, but
        // never protocol-relative "//host" which could point off-site.
        if (str_starts_with($v, '/') && ! str_starts_with($v, '//')) {
            return mb_substr($v, 0, 600);
        }
        // Absolute URLs must be valid AND http/https. filter_var(FILTER_VALIDATE_URL)
        // alone accepts javascript:/data:/vbscript: schemes, which become stored XSS
        // when rendered as an <a href>. Allowlist the scheme.
        if (filter_var($v, FILTER_VALIDATE_URL)) {
            $scheme = strtolower((string) parse_url($v, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true)) {
                return mb_substr($v, 0, 600);
            }
        }

        return null;
    }

    /** Keep only a safe RRULE-ish charset; the expander/iCal tolerate the rest. */
    private static function rrule(mixed $v): ?string
    {
        $v = strtoupper(trim((string) $v));
        if ($v === '') {
            return null;
        }
        $v = preg_replace('/[^A-Z0-9;:=,\-]/', '', $v);

        return mb_substr($v, 0, 600);
    }

    private static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'event';
        $slug = $base;
        $i = 2;
        while (Event::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
