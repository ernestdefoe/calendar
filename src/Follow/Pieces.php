<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

/**
 * An .ics file cut into its events, still as text. A parsed file takes a
 * hundred times its size in memory and fails as a whole over one bad line, so
 * its events are parsed one after the other instead.
 */
final class Pieces
{
    /** Bytes for the events under one UID. */
    public const MAX_BYTES = 256 * 1024;

    /** @var array<string, string> the events under each UID */
    public array $events = [];

    /** @var array<string, string> the time zones the file explains, by name */
    public array $zones = [];

    /** The zone it names for all of it. */
    public string $zone = '';

    /** Events that are too large. */
    public int $skipped = 0;

    /** @throws CannotFollow */
    public function __construct(string $file)
    {
        if (stripos($file, 'BEGIN:VCALENDAR') === false) {
            throw new CannotFollow(CannotFollow::NO_CALENDAR);
        }

        // A long line goes on after a line break and a space, which some
        // programs put in the middle of a character.
        $file = str_replace(["\r\n", "\r"], "\n", $file);
        $file = str_replace(["\n ", "\n\t"], '', $file);

        $from = $kind = null;
        $uid = '';
        $inner = 0;
        for ($at = 0, $length = strlen($file); $at < $length; $at = $end + 1) {
            $end = strpos($file, "\n", $at);
            $end = $end === false ? $length : $end;
            $line = strtoupper(rtrim(substr($file, $at, min(80, $end - $at))));

            if ($line === 'BEGIN:VEVENT' || $line === 'BEGIN:VTIMEZONE') {
                [$from, $kind, $uid, $inner] = [$at, substr($line, 6), '', 0];
            } elseif ($from !== null && $line === 'END:'.$kind) {
                $this->keep($kind, substr($file, $from, $end - $from)."\n", $uid);
                $from = null;
            } elseif ($from === null && str_starts_with($line, 'X-WR-TIMEZONE:')) {
                $this->zone = self::utf8(trim(substr($file, $at + 14, min(200, $end - $at - 14))));
            } elseif (str_starts_with($line, 'BEGIN:')) {
                $inner++;
            } elseif (str_starts_with($line, 'END:')) {
                $inner--;
            } elseif ($inner === 0 && preg_match('/^UID[:;]/', $line)) {
                // The event's own: its alarms can have one, too.
                $uid = trim((string) strstr(substr($file, $at, $end - $at), ':'), ": \t");
            }
        }
    }

    /** Those of the file's own zones that some events name. */
    public function zonesOf(string $events): string
    {
        preg_match_all('/;TZID=(?:"([^"\n]+)"|([^":;\n]+))/i', $events, $m);

        return implode(array_intersect_key($this->zones, array_flip([...$m[1], ...$m[2]])));
    }

    private function keep(string $kind, string $piece, string $uid): void
    {
        $piece = self::utf8($piece);

        if ($kind === 'VTIMEZONE') {
            // Only its names: what the clocks did there since 1900 can be
            // long, and which zone it is gets decided by name.
            preg_match_all('/^(?:TZID|X-LIC-LOCATION|X-MICROSOFT-CDO-TZID)[:;][^\n]*\n/mi', $piece, $lines);
            $names = implode($lines[0]);

            if (strlen($names) <= 2000 && preg_match('/^TZID[^:\n]*:(.*)$/mi', $names, $m)) {
                $this->zones[strtr(trim($m[1]), ['\\,' => ',', '\\;' => ';', '\\\\' => '\\'])] = "BEGIN:VTIMEZONE\n{$names}END:VTIMEZONE\n";
            }

            return;
        }

        $key = 'uid:'.($uid === '' ? sha1($piece) : $uid);

        if (strlen($this->events[$key] ?? '') + strlen($piece) > self::MAX_BYTES) {
            $this->skipped++;
        } else {
            $this->events[$key] = ($this->events[$key] ?? '').$piece;
        }
    }

    /** Each piece by itself, so one bad byte doesn't change the letters of all the others. */
    private static function utf8(string $piece): string
    {
        return mb_check_encoding($piece, 'UTF-8') ? $piece : mb_convert_encoding($piece, 'UTF-8', 'Windows-1252');
    }
}
