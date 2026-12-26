<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Node;
use Sabre\VObject\Property\ICalendar\DateTime;
use Sabre\VObject\Property\ICalendar\Duration;
use Sabre\VObject\Property\ICalendar\Recur;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\NoInstancesException;
use Sabre\VObject\Settings;
use Sabre\VObject\TimeZoneUtil;
use Throwable;

/**
 * The events of an .ics file within a span of time, each date of a repeating
 * one by itself. sabre/vobject (which Nextcloud uses) reads the file and works
 * out the dates; this decides what the calendar takes from it.
 *
 * Left out on purpose: what is marked private or canceled, guests, reminders.
 */
class CalendarFile
{
    public const MAX_EVENTS = 3000;

    /** Seconds for working out all the dates. */
    public const SECONDS = 20;

    /** @var array<string, array{title: string, description: string|null, location: string|null, url: string|null, start_at: string, end_at: string, all_day: bool}> by hash */
    public array $events = [];

    /** Events that can't be read, or are more than MAX_EVENTS. */
    public int $skipped = 0;

    private DateTimeZone $utc;

    /** For times that don't say where they are. */
    private DateTimeZone $zone;

    private float $deadline;

    /** @throws CannotFollow */
    public function __construct(string $file, private DateTimeImmutable $from, private DateTimeImmutable $to)
    {
        $this->utc = new DateTimeZone('UTC');
        $this->deadline = microtime(true) + self::SECONDS;

        $pieces = new Pieces($file);
        $this->skipped = $pieces->skipped;
        $this->zone = $this->zoneNamed($pieces->zone);

        // sabre's own limit counts from the first date, and would drop a daily
        // event that began ten years ago. The time limit here takes its place.
        $limit = Settings::$maxRecurrences;
        Settings::$maxRecurrences = -1;

        try {
            foreach ($pieces->events as $events) {
                $this->read($pieces->zonesOf($events).$events);
            }
        } finally {
            Settings::$maxRecurrences = $limit;
        }

        $this->keepNearest();
    }

    /** The events under one UID, with their time zones. What is wrong with them stays with them. */
    private function read(string $pieces): void
    {
        $this->assertInTime();

        try {
            if (strlen($pieces) > 2 * Pieces::MAX_BYTES) {
                throw new InvalidArgumentException('Too many time zones');
            }
            $calendar = $this->parse($pieces);
            [$masters, $changed] = $this->versions(array_values($calendar->select('VEVENT')));
            $this->take($masters, $changed, $calendar);
        } catch (CannotFollow $e) {
            throw $e;
        } catch (Throwable $e) {
            // Whatever a file can hold, the library has an error of its own for.
            // Only a series with every date left out isn't one: it was canceled.
            $this->skipped += $e instanceof NoInstancesException ? 0 : 1;
        }
        // Its parts point at each other, which PHP would only notice much later.
        ($calendar ?? null)?->destroy();
    }

    /** UTC when a calendar names no zone, or one nobody knows. */
    private function zoneNamed(string $name): DateTimeZone
    {
        try {
            return TimeZoneUtil::getTimeZone($name, null, true);
        } catch (InvalidArgumentException) {
            return $this->utc;
        }
    }

    private function parse(string $pieces): VCalendar
    {
        $calendar = Reader::read("BEGIN:VCALENDAR\nVERSION:2.0\n{$pieces}END:VCALENDAR\n", Reader::OPTION_FORGIVING | Reader::OPTION_IGNORE_INVALID_LINES);

        return $calendar instanceof VCalendar ? $calendar : throw new InvalidArgumentException('VCALENDAR');
    }

    /**
     * The event itself, and its dates that were changed one by one. One that is
     * in the file twice is taken once, as its newest version; two different
     * events under one UID by mistake are both meant.
     *
     * @param list<Node> $events
     * @return array{list<VEvent>, list<VEvent>}
     */
    private function versions(array $events): array
    {
        $newest = 0;
        $masters = $changed = [];

        foreach ($events as $event) {
            if (! $event instanceof VEvent || ! $event->DTSTART instanceof DateTime) {
                throw new InvalidArgumentException('DTSTART');
            }
            $version = (int) (string) $event->SEQUENCE;

            if (isset($event->{'RECURRENCE-ID'})) {
                $date = (string) $event->{'RECURRENCE-ID'};
                if ($version >= ($changed[$date][0] ?? 0)) {
                    $changed[$date] = [$version, $event];
                }
            } elseif (! $masters || $version >= $newest) {
                $masters = $version > $newest ? [] : $masters;
                $masters[(string) $event->DTSTART] = $event;
                $newest = $version;
            }
        }

        return [array_values($masters), array_column($changed, 1)];
    }

    /**
     * @param list<VEvent> $masters
     * @param list<VEvent> $changed
     */
    private function take(array $masters, array $changed, VCalendar $calendar): void
    {
        foreach ([...$masters, ...$changed] as $event) {
            $this->assertReadable($event, $calendar);
        }

        // Single dates of a series that isn't in the file stand by themselves.
        if (! $masters) {
            foreach ($changed as $event) {
                $this->add($event, $this->date($event, 'DTSTART') ?? throw new InvalidArgumentException('DTSTART'));
            }

            return;
        }

        foreach ($masters as $i => $event) {
            $this->dates($event, $i ? [] : $changed);
        }
    }

    private function assertInTime(): void
    {
        if (microtime(true) > $this->deadline) {
            throw new CannotFollow(CannotFollow::TOO_SLOW);
        }
    }

    /** Times in a zone nobody can place would show at the wrong hour. */
    private function assertReadable(VEvent $event, VCalendar $calendar): void
    {
        foreach (['DTSTART', 'DTEND'] as $name) {
            $date = $event->$name;
            if ($date instanceof DateTime && isset($date['TZID'])) {
                TimeZoneUtil::getTimeZone((string) $date->offsetGet('TZID'), $calendar, true);
            }
        }
        // Exceptions as a rule: withdrawn from the standard, and sabre passes over it.
        if (isset($event->EXRULE) || count($event->select('RRULE')) > 1) {
            throw new InvalidArgumentException('EXRULE');
        }
        if ($event->RRULE instanceof Recur) {
            $event->RRULE->setParts($this->rule($event->RRULE->getParts(), $event));
        }
    }

    /**
     * A repeat rule sabre gets right: every so many days, weeks, months or
     * years, by weekday, date or "the last Friday". It passes over the parts it
     * doesn't know for a rule, which gives wrong dates, and some that never fall
     * on a day keep it looking forever; those are refused.
     *
     * @param array<string, string|list<string>> $parts
     * @return array<string, string|list<string>>
     */
    private function rule(array $parts, VEvent $event): array
    {
        // The hour the event begins at, once more. Several hours a day are not taken.
        foreach (['BYHOUR', 'BYMINUTE', 'BYSECOND'] as $name) {
            if (is_string($parts[$name] ?? null)) {
                unset($parts[$name]);
            }
        }
        // "05" and "5" are one month, but not to sabre.
        foreach (['BYMONTH', 'BYMONTHDAY', 'BYSETPOS'] as $name) {
            if (isset($parts[$name])) {
                $parts[$name] = array_map(fn (string $n) => (string) (int) $n, (array) $parts[$name]);
            }
        }

        $parts['FREQ'] = strtoupper((string) ($parts['FREQ'] ?? ''));
        if (is_string($parts['UNTIL'] ?? null)) {
            $parts['UNTIL'] = $this->until($parts['UNTIL'], $this->isWholeDay($event));
        }
        $by = array_values(array_filter(array_keys($parts), fn (string $name) => str_starts_with($name, 'BY')));
        $every = (int) ($parts['INTERVAL'] ?? 1);
        $months = count((array) ($parts['BYMONTH'] ?? []));
        $anyWeek = ! preg_match('/\d/', implode((array) ($parts['BYDAY'] ?? [])));

        $isKnown = $every <= 1000 && match ($parts['FREQ']) {
            'DAILY' => ! array_diff($by, ['BYDAY', 'BYMONTH']) && $anyWeek && (! $by || $every === 1),
            'WEEKLY' => ! array_diff($by, ['BYDAY']) && $anyWeek,
            'MONTHLY' => ! array_diff($by, ['BYDAY', 'BYMONTHDAY', 'BYSETPOS']) && $by !== ['BYSETPOS'],
            'YEARLY' => ! $by || ($months > 0 && ! array_diff($by, ['BYDAY', 'BYMONTH', 'BYMONTHDAY', 'BYSETPOS'])
                && (! isset($parts['BYSETPOS']) || ($months === 1 && count($by) > 2))),
            default => false,
        };

        if (! $isKnown) {
            throw new InvalidArgumentException('RRULE');
        }

        // "Daily in June" and "yearly in March and May": without the days said
        // as well, sabre passes over the months, or slips from a 31st to the 1st.
        if ($by === ['BYMONTH']) {
            $parts += $parts['FREQ'] === 'DAILY'
                ? ['BYDAY' => ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU']]
                : ['BYMONTHDAY' => [(string) $this->date($event, 'DTSTART')?->format('j')]];
        }

        return $parts;
    }

    /**
     * The end of a rule, a second later: when it is a 1st, sabre stops looking
     * at that moment itself and gives the 1st as a date. For an event with an
     * hour, an end without one means that whole day.
     */
    private function until(string $until, bool $isWholeDay): string
    {
        if (preg_match('/^\d{8}$/D', $until)) {
            return $until.($isWholeDay ? 'T000001' : 'T235959');
        }

        return preg_match('/^(\d{8}T\d{6})(Z?)$/Di', $until, $m)
            ? (new DateTimeImmutable($m[1], $this->utc))->modify('+1 second')->format('Ymd\THis').$m[2]
            : $until;
    }

    /** @param list<VEvent> $changed */
    private function dates(VEvent $event, array $changed): void
    {
        $zone = $this->zoneFor($event);
        $without = $this->wholeDaysOut($event);

        if (! isset($event->RRULE, $event->RDATE)) {
            $this->walk(new EventIterator([$event, ...$changed], null, $zone), $without);

            return;
        }

        // A rule and extra dates together: sabre reads only the dates, so each
        // goes by itself. A date in both is one, by its hash.
        $byRule = clone $event;
        unset($byRule->RDATE);
        $this->walk(new EventIterator([$byRule, ...$changed], null, $zone), $without);

        $byDate = clone $event;
        unset($byDate->RRULE);
        foreach ($changed as $one) {
            $without[] = $this->date($one, 'RECURRENCE-ID')?->getTimestamp();
        }
        $this->walk(new EventIterator([$byDate], null, $zone), $without);
    }

    /** @param list<int|string|null> $without timestamps, or dates in the event's own zone */
    private function walk(EventIterator $dates, array $without): void
    {
        for (; $dates->valid(); $dates->next()) {
            $this->assertInTime();
            $start = $dates->getDtStart();
            if ($start > $this->to) {
                return;
            }
            if ($dates->getDtEnd() < $this->from || in_array($start->getTimestamp(), $without, true) || in_array($start->format('Ymd'), $without, true)) {
                continue;
            }

            $this->add($dates->getEventObject(), $start);
        }
    }

    /**
     * Dates left out of a timed event by day alone ("not on the 25th"), which
     * sabre compares with the event's hour and so doesn't find.
     *
     * @return list<string>
     */
    private function wholeDaysOut(VEvent $event): array
    {
        $days = [];
        foreach ($this->isWholeDay($event) ? [] : $event->select('EXDATE') as $dates) {
            if ($dates instanceof DateTime && ! $dates->hasTime()) {
                array_push($days, ...$dates->getParts());
            }
        }

        return $days;
    }

    private function isWholeDay(VEvent $event): bool
    {
        return $event->DTSTART instanceof DateTime && ! $event->DTSTART->hasTime();
    }

    /** Whole days are the same date everywhere, so they are counted in UTC. */
    private function zoneFor(VEvent $event): DateTimeZone
    {
        return $this->isWholeDay($event) ? $this->utc : $this->zone;
    }

    private function date(VEvent $event, string $name): ?DateTimeImmutable
    {
        $date = $event->$name;

        return $date instanceof DateTime ? $date->getDateTime($this->zoneFor($event)) : null;
    }

    private function add(VEvent $event, DateTimeImmutable $start): void
    {
        if (in_array(strtoupper((string) $event->CLASS), ['PRIVATE', 'CONFIDENTIAL'], true) || strtoupper((string) $event->STATUS) === 'CANCELLED') {
            return;
        }

        $allDay = $this->isWholeDay($event);
        $end = $this->date($event, 'DTEND')
            ?? ($event->DURATION instanceof Duration ? $start->add($event->DURATION->getDateInterval()) : $start);
        if ($allDay) {
            // The file names the day after the last one.
            $end = $end->modify('-1 day');
        }
        $end = max($start, $end);

        if ($end < $this->from || $start > $this->to) {
            return;
        }

        // Years a database or a browser can't write down.
        if ((int) $start->format('Y') < 1001 || (int) $end->format('Y') > 9998) {
            throw new InvalidArgumentException('year');
        }

        $url = trim((string) $event->URL);
        $row = [
            'title' => Text::line((string) $event->SUMMARY, 255),
            'description' => Text::block((string) $event->DESCRIPTION, 1000) ?: null,
            'location' => Text::line((string) $event->LOCATION, 255) ?: null,
            'url' => strlen($url) <= 600 && preg_match('~^https?://[^\s"<>\\\\\x00-\x1F\x7F]+$~Di', $url) ? $url : null,
            'start_at' => $start->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            'end_at' => $end->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            'all_day' => $allDay,
        ];

        $this->events[sha1((string) json_encode([(string) $event->UID, $row], JSON_INVALID_UTF8_SUBSTITUTE))] = $row;

        // Now and then on the way, so thousands of daily events don't fill the memory.
        if (count($this->events) >= 2 * self::MAX_EVENTS) {
            $this->keepNearest();
        }
    }

    /** Of too many, the ones that are on now or coming up first, then the latest that are over. */
    private function keepNearest(): void
    {
        $extra = count($this->events) - self::MAX_EVENTS;
        if ($extra <= 0) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');
        uasort($this->events, fn (array $a, array $b) => [$a['end_at'] < $now, $a['end_at'] < $now ? $b['start_at'] : $a['start_at']]
            <=> [$b['end_at'] < $now, $b['end_at'] < $now ? $a['start_at'] : $b['start_at']]);
        $this->events = array_slice($this->events, 0, self::MAX_EVENTS, true);
        $this->skipped += $extra;
    }
}
