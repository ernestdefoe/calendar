<?php

namespace ErnestDefoe\Calendar\Tests\integration\follow;

use DateTimeImmutable;
use DateTimeZone;
use ErnestDefoe\Calendar\Follow\CalendarFile;
use ErnestDefoe\Calendar\Follow\CannotFollow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What the calendar takes from an .ics file, and on which dates. */
class CalendarFileTest extends TestCase
{
    private function read(string $events, string $head = '', string $from = '2026-01-01', string $to = '2027-12-31'): CalendarFile
    {
        $utc = new DateTimeZone('UTC');

        return new CalendarFile(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".$head.preg_replace('/^ {12}/m', '', $events)."\r\nEND:VCALENDAR\r\n",
            new DateTimeImmutable($from, $utc),
            new DateTimeImmutable($to, $utc)
        );
    }

    /** @return list<string> "start > end title", soonest first */
    private function dates(CalendarFile $file): array
    {
        $out = array_map(fn (array $e) => ($e['all_day'] ? substr($e['start_at'], 0, 10).' > '.substr($e['end_at'], 0, 10) : substr($e['start_at'], 0, 16).' > '.substr($e['end_at'], 11, 5)).' '.$e['title'], array_values($file->events));
        sort($out);

        return $out;
    }

    private static function event(string ...$lines): string
    {
        return implode("\r\n", ['BEGIN:VEVENT', ...$lines, 'END:VEVENT']);
    }

    public static function files(): array
    {
        $ny = 'TZID=America/New_York';

        return [
            'one whole day' => [
                [self::event('UID:1', 'DTSTART;VALUE=DATE:20260126', 'DTEND;VALUE=DATE:20260127', 'SUMMARY:Australia Day')],
                ['2026-01-26 > 2026-01-26 Australia Day'],
            ],
            'whole days with no end, a duration, or an end that is its start' => [
                [
                    self::event('UID:1', 'DTSTART;VALUE=DATE:20260101', 'SUMMARY:A'),
                    self::event('UID:2', 'DTSTART;VALUE=DATE:20260102', 'DURATION:P3D', 'SUMMARY:B'),
                    self::event('UID:3', 'DTSTART;VALUE=DATE:20260110', 'DTEND;VALUE=DATE:20260110', 'SUMMARY:C'),
                ],
                ['2026-01-01 > 2026-01-01 A', '2026-01-02 > 2026-01-04 B', '2026-01-10 > 2026-01-10 C'],
            ],
            'several whole days, over the day the clocks change' => [
                [self::event('UID:1', 'DTSTART;VALUE=DATE:20261031', 'DTEND;VALUE=DATE:20261103', 'SUMMARY:A')],
                ['2026-10-31 > 2026-11-02 A'],
                "X-WR-TIMEZONE:America/New_York\r\n",
            ],
            'every year, whole days, from long ago' => [
                [self::event('UID:1', 'DTSTART;VALUE=DATE:19700704', 'RRULE:FREQ=YEARLY', 'SUMMARY:A')],
                ['2026-07-04 > 2026-07-04 A', '2027-07-04 > 2027-07-04 A'],
            ],
            'the last Monday in May' => [
                [self::event('UID:1', 'DTSTART;VALUE=DATE:19710531', 'RRULE:FREQ=YEARLY;BYMONTH=5;BYDAY=-1MO', 'SUMMARY:Memorial Day')],
                ['2026-05-25 > 2026-05-25 Memorial Day', '2027-05-31 > 2027-05-31 Memorial Day'],
            ],
            'the hour stays when the clocks change' => [
                [self::event('UID:1', "DTSTART;$ny:20260306T190000", "DTEND;$ny:20260306T200000", 'RRULE:FREQ=WEEKLY;COUNT=2', 'SUMMARY:A')],
                ['2026-03-07 00:00 > 01:00 A', '2026-03-13 23:00 > 00:00 A'],
            ],
            'daily for ten years' => [
                [self::event('UID:1', 'DTSTART:20140101T080000Z', 'RRULE:FREQ=DAILY;UNTIL=20260103T080000Z', 'SUMMARY:A')],
                ['2026-01-01 08:00 > 08:00 A', '2026-01-02 08:00 > 08:00 A', '2026-01-03 08:00 > 08:00 A'],
            ],
            'dates left out: by hour, by day alone, and two in a line' => [
                [self::event('UID:1', "DTSTART;$ny:20260601T120000", 'RRULE:FREQ=DAILY;COUNT=6', "EXDATE;$ny:20260602T120000", 'EXDATE;VALUE=DATE:20260603', 'EXDATE:20260604T160000Z,20260605T160000Z', 'SUMMARY:A')],
                ['2026-06-01 16:00 > 16:00 A', '2026-06-06 16:00 > 16:00 A'],
            ],
            'one date moved and renamed, one canceled' => [
                [
                    self::event('UID:1', "DTSTART;$ny:20260601T120000", 'DURATION:PT1H', 'RRULE:FREQ=WEEKLY;COUNT=4', 'SUMMARY:A'),
                    self::event('UID:1', "RECURRENCE-ID;$ny:20260608T120000", "DTSTART;$ny:20260609T150000", 'DURATION:PT2H', 'SUMMARY:Moved'),
                    self::event('UID:1', "RECURRENCE-ID;$ny:20260615T120000", "DTSTART;$ny:20260615T120000", 'STATUS:CANCELLED', 'SUMMARY:A'),
                ],
                ['2026-06-01 16:00 > 17:00 A', '2026-06-09 19:00 > 21:00 Moved', '2026-06-22 16:00 > 17:00 A'],
            ],
            'a rule and extra dates' => [
                [self::event('UID:1', 'DTSTART:20260601T120000Z', 'RRULE:FREQ=WEEKLY;COUNT=2', 'RDATE:20260604T120000Z,20260608T120000Z', 'SUMMARY:A')],
                ['2026-06-01 12:00 > 12:00 A', '2026-06-04 12:00 > 12:00 A', '2026-06-08 12:00 > 12:00 A'],
            ],
            'the same event twice is one, in its newest version' => [
                [
                    self::event('UID:1', 'SEQUENCE:2', 'DTSTART;VALUE=DATE:20260302', 'SUMMARY:New'),
                    self::event('UID:1', 'SEQUENCE:1', 'DTSTART;VALUE=DATE:20260301', 'SUMMARY:Old'),
                    self::event('UID:2', 'DTSTART;VALUE=DATE:20260401', 'SUMMARY:Twice'),
                    self::event('UID:2', 'DTSTART;VALUE=DATE:20260401', 'SUMMARY:Twice'),
                ],
                ['2026-03-02 > 2026-03-02 New', '2026-04-01 > 2026-04-01 Twice'],
            ],
            'two events under one UID are both meant' => [
                [
                    self::event('UID:1', 'DTSTART;VALUE=DATE:20260301', 'SUMMARY:A'),
                    self::event('UID:1', 'DTSTART;VALUE=DATE:20260401', 'SUMMARY:B'),
                ],
                ['2026-03-01 > 2026-03-01 A', '2026-04-01 > 2026-04-01 B'],
            ],
            'one date of a series that is not in the file' => [
                [self::event('UID:1', 'RECURRENCE-ID:20260301T120000Z', 'DTSTART:20260301T130000Z', 'DTEND:20260301T140000Z', 'SUMMARY:A')],
                ['2026-03-01 13:00 > 14:00 A'],
            ],
            'a time without a zone is in the calendar\'s own' => [
                [self::event('UID:1', 'DTSTART:20260701T090000', 'SUMMARY:A')],
                ['2026-06-30 23:00 > 23:00 A'],
                "X-WR-TIMEZONE:Australia/Sydney\r\n",
            ],
            'Outlook\'s names for time zones' => [
                [self::event('UID:1', 'DTSTART;TZID="Eastern Standard Time":20260701T090000', 'SUMMARY:A')],
                ['2026-07-01 13:00 > 13:00 A'],
            ],
            'private, confidential and canceled events stay out' => [
                [
                    self::event('UID:1', 'CLASS:PRIVATE', 'DTSTART;VALUE=DATE:20260301', 'SUMMARY:A'),
                    self::event('UID:2', 'CLASS:CONFIDENTIAL', 'DTSTART;VALUE=DATE:20260301', 'SUMMARY:B'),
                    self::event('UID:3', 'STATUS:CANCELLED', 'DTSTART;VALUE=DATE:20260301', 'SUMMARY:C'),
                ],
                [],
            ],
            'before and after the span' => [
                [
                    self::event('UID:1', 'DTSTART;VALUE=DATE:20250301', 'SUMMARY:A'),
                    self::event('UID:2', 'DTSTART;VALUE=DATE:20290301', 'SUMMARY:B'),
                    self::event('UID:3', 'DTSTART;VALUE=DATE:20251230', 'DTEND;VALUE=DATE:20260103', 'SUMMARY:Into it'),
                ],
                ['2025-12-30 > 2026-01-02 Into it'],
            ],
        ];
    }

    /**
     * @param list<string> $events
     * @param list<string> $dates
     */
    #[Test]
    #[DataProvider('files')]
    public function an_event_is_on_its_dates(array $events, array $dates, string $head = '')
    {
        $file = $this->read(implode("\r\n", $events), $head);

        $this->assertSame($dates, $this->dates($file));
        $this->assertSame(0, $file->skipped);
    }

    #[Test]
    public function what_cannot_be_read_is_left_out_and_counted()
    {
        $file = $this->read(implode("\r\n", [
            self::event('UID:1', 'DTSTART;TZID=Our Own Zone:20260301T120000', 'SUMMARY:Where?'),
            self::event('UID:2', 'SUMMARY:When?'),
            self::event('UID:3', 'DTSTART:next tuesday', 'SUMMARY:When?'),
            self::event('UID:4', 'DTSTART:20260301T120000Z', 'RRULE:FREQ=SOMETIMES', 'SUMMARY:How often?'),
            self::event('UID:5', 'DTSTART;VALUE=DATE:20260302', 'SUMMARY:Fine'),
        ]));

        $this->assertSame(['2026-03-02 > 2026-03-02 Fine'], $this->dates($file));
        $this->assertSame(4, $file->skipped);

        // A zone of the file's own that says which one it really is.
        $zone = "BEGIN:VTIMEZONE\r\nTZID:Our Own Zone\r\nX-LIC-LOCATION:Europe/Berlin\r\nEND:VTIMEZONE\r\n";
        $this->assertSame(['2026-03-01 11:00 > 11:00 Here'], $this->dates($this->read(self::event('UID:1', 'DTSTART;TZID=Our Own Zone:20260301T120000', 'SUMMARY:Here'), $zone)));
    }

    #[Test]
    public function text_is_plain_and_links_are_web_addresses()
    {
        $file = $this->read(implode("\r\n", [
            self::event(
                'UID:1',
                'DTSTART;VALUE=DATE:20260101',
                'SUMMARY:<b>Bold</b> &amp\; <script>alert(1)</script>5 < 7',
                'DESCRIPTION:<p>One</p><p>Two <a href="https://x.test" onclick="x()">link</a></p><img src=x onerror=alert(1)>\nThree',
                'LOCATION:Here\, there\nand '."\u{202E}".'there',
                'URL:javascript:alert(1)'
            ),
            self::event('UID:2', 'DTSTART;VALUE=DATE:20260102', 'SUMMARY:B', 'URL:https://example.com/a?b=1'),
            self::event('UID:3', 'DTSTART;VALUE=DATE:20260103', 'SUMMARY:C', 'URL:data:text/html,x'),
            self::event('UID:4', 'DTSTART;VALUE=DATE:20260104', 'SUMMARY:'.str_repeat('é', 400), 'DESCRIPTION:'.str_repeat('word ', 2000)),
        ]));
        $events = array_column($file->events, null, 'start_at');

        $first = $events['2026-01-01 00:00:00'];
        $this->assertSame('Bold & 5 < 7', $first['title']);
        $this->assertSame("One\nTwo link\n\nThree", $first['description']);
        $this->assertSame('Here, there and there', $first['location']);
        $this->assertNull($first['url']);
        $this->assertSame('https://example.com/a?b=1', $events['2026-01-02 00:00:00']['url']);
        $this->assertNull($events['2026-01-03 00:00:00']['url']);
        $this->assertSame(255, mb_strlen($events['2026-01-04 00:00:00']['title']));
        $this->assertLessThanOrEqual(1000, mb_strlen($events['2026-01-04 00:00:00']['description']));
    }

    #[Test]
    public function of_too_many_events_the_nearest_are_kept()
    {
        $file = $this->read(
            implode("\r\n", array_map(fn (int $i) => self::event("UID:$i", 'DTSTART:20200101T'.sprintf('%02d', $i).'0000Z', 'RRULE:FREQ=DAILY', 'SUMMARY:A'), range(0, 23))),
            from: gmdate('Y-m-d', time() - 86400 * 30),
            to: gmdate('Y-m-d', time() + 86400 * 365)
        );

        $this->assertCount(CalendarFile::MAX_EVENTS, $file->events);
        $this->assertGreaterThan(6000, $file->skipped);
        $this->assertGreaterThan(gmdate('Y-m-d H:i:s', time() - 86400), min(array_column($file->events, 'start_at')));
    }

    /** @return array<string, array{string, list<string>}> the rule for an event from 2026-01-05 (a Monday), and its dates to June */
    public static function rules(): array
    {
        return [
            'weekdays, as a daily rule' => ['FREQ=DAILY;BYDAY=MO,TU,WE,TH,FR;UNTIL=20260113', ['01-05', '01-06', '01-07', '01-08', '01-09', '01-12', '01-13']],
            'every other week on two days' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,TH;COUNT=5', ['01-05', '01-08', '01-19', '01-22', '02-02']],
            'the first Monday' => ['FREQ=MONTHLY;BYDAY=1MO', ['01-05', '02-02', '03-02', '04-06', '05-04', '06-01']],
            'the last working day' => ['FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1;COUNT=4', ['01-05', '01-30', '02-27', '03-31']],
            'the last day of the month' => ['FREQ=MONTHLY;BYMONTHDAY=-1;COUNT=4', ['01-05', '01-31', '02-28', '03-31']],
            'a month written with a zero' => ['FREQ=YEARLY;BYMONTH=01,05;BYDAY=1MO', ['01-05', '05-04']],
            'the second Tuesday, until a 1st' => ['FREQ=MONTHLY;BYDAY=2TU;UNTIL=20260601', ['01-05', '01-13', '02-10', '03-10', '04-14', '05-12']],
            'the 1st, until a 1st' => ['FREQ=MONTHLY;BYMONTHDAY=1;UNTIL=20260301', ['01-05', '02-01', '03-01']],
            'every day of one month' => ['FREQ=DAILY;BYMONTH=6;COUNT=4', ['01-05', '06-01', '06-02', '06-03']],
            'its date in some months' => ['FREQ=YEARLY;BYMONTH=1,3,5', ['01-05', '03-05', '05-05']],
            'its own hour once more' => ['FREQ=WEEKLY;COUNT=2;BYHOUR=9;BYMINUTE=0', ['01-05', '01-12']],
        ];
    }

    /** @param list<string> $dates */
    #[Test]
    #[DataProvider('rules')]
    public function a_repeating_event_falls_on_its_days(string $rule, array $dates)
    {
        $file = $this->read(self::event('UID:1', 'DTSTART;VALUE=DATE:20260105', 'RRULE:'.$rule, 'SUMMARY:A'), to: '2026-06-30');

        $this->assertSame($dates, array_map(fn (string $line) => substr($line, 5, 5), $this->dates($file)));
    }

    #[Test]
    public function a_rule_ends_with_its_last_date()
    {
        $dates = fn (string $until) => array_map(fn (string $line) => substr($line, 0, 10), $this->dates($this->read(self::event('UID:1', 'DTSTART:20260104T190000Z', "RRULE:FREQ=MONTHLY;BYDAY=1SU;UNTIL=$until", 'SUMMARY:A'))));

        $this->assertSame(['2026-01-04', '2026-02-01', '2026-03-01'], $dates('20260301T190000Z'));
        $this->assertSame(['2026-01-04', '2026-02-01'], $dates('20260301T185900Z'));
        $this->assertSame(['2026-01-04', '2026-02-01', '2026-03-01'], $dates('20260301'), 'A day alone is all of that day');
    }

    #[Test]
    public function letters_survive_a_bad_neighbour_and_a_line_cut_inside_one()
    {
        $titles = fn (string $events) => array_column($this->read($events)->events, 'title');

        $this->assertSame(['Café', 'Bad Ã'], $titles(implode("\r\n", [
            self::event('UID:1', 'DTSTART;VALUE=DATE:20260101', 'SUMMARY:Café'),
            self::event('UID:2', 'DTSTART;VALUE=DATE:20260102', "SUMMARY:Bad \xC3"),
        ])));
        $this->assertSame(['Café Zürich'], $titles(self::event('UID:1', 'DTSTART;VALUE=DATE:20260101', "SUMMARY:Caf\xC3\r\n \xA9 Zürich")));
        $this->assertSame(['Café'], $titles(self::event('UID:1', 'DTSTART;VALUE=DATE:20260101', "SUMMARY:Caf\xE9")), 'Windows-1252');
    }

    #[Test]
    public function a_zone_of_the_files_own_is_found_whatever_its_name()
    {
        foreach (['tzone://Microsoft/Custom' => 'tzone://Microsoft/Custom', 'Our\\, own\\; zone' => 'Our, own; zone', 'Plain' => 'Plain'] as $defined => $named) {
            $zone = "BEGIN:VTIMEZONE\r\nTZID:$defined\r\nX-LIC-LOCATION:Australia/Sydney\r\n".str_repeat("BEGIN:STANDARD\r\nDTSTART:19700101T000000\r\nTZOFFSETFROM:+1100\r\nTZOFFSETTO:+1000\r\nEND:STANDARD\r\n", 200)."END:VTIMEZONE\r\n";
            $file = $this->read(self::event('UID:1', "DTSTART;TZID=\"$named\":20260701T100000", 'SUMMARY:A'), $zone);
            $this->assertSame(['2026-07-01 00:00 > 00:00 A'], $this->dates($file), $defined);
        }
    }

    #[Test]
    public function an_alarm_with_a_uid_of_its_own_does_not_split_a_series()
    {
        $alarm = ['BEGIN:VALARM', 'UID:alarm-%d', 'ACTION:DISPLAY', 'TRIGGER:-PT5M', 'END:VALARM'];
        $file = $this->read(implode("\r\n", [
            sprintf(self::event(...[...$alarm, 'UID:1', 'DTSTART:20260101T100000Z', 'RRULE:FREQ=WEEKLY;COUNT=2', 'SUMMARY:A']), 1),
            sprintf(self::event(...[...$alarm, 'UID:1', 'RECURRENCE-ID:20260108T100000Z', 'DTSTART:20260109T100000Z', 'SUMMARY:Moved']), 2),
        ]));

        $this->assertSame(['2026-01-01 10:00 > 10:00 A', '2026-01-09 10:00 > 10:00 Moved'], $this->dates($file));
    }

    #[Test]
    public function a_31st_and_a_leap_day_do_not_slip_to_another_date()
    {
        $file = $this->read(implode("\r\n", [
            self::event('UID:1', 'DTSTART;VALUE=DATE:20260131', 'RRULE:FREQ=YEARLY;BYMONTH=1,4,7', 'SUMMARY:A'),
            self::event('UID:2', 'DTSTART;VALUE=DATE:20240229', 'RRULE:FREQ=YEARLY;BYMONTH=2', 'SUMMARY:B'),
        ]), to: '2028-12-31');

        $this->assertSame(['2026-01-31', '2026-07-31', '2027-01-31', '2027-07-31', '2028-01-31', '2028-02-29', '2028-07-31'], array_map(fn (string $line) => substr($line, 0, 10), $this->dates($file)));
    }

    /** Each beside a good event, which has to stay. */
    public static function oddEvents(): array
    {
        return [
            'a series with every date left out' => [0, ['DTSTART:20260601T120000Z', 'RRULE:FREQ=DAILY;COUNT=2', 'EXDATE:20260601T120000Z,20260602T120000Z']],
            'an end that is two' => [1, ['DTSTART:20260601T120000Z', 'RRULE:FREQ=DAILY;UNTIL=20270101,20270102']],
            'a rule that is none' => [1, ['DTSTART:20260601T120000Z', 'RRULE:DAILY']],
            'a duration without end' => [1, ['DTSTART:20260601T120000Z', 'DURATION:P99999999999999999999D']],
            'an end in the year 29406' => [1, ['DTSTART:20260601T120000Z', 'DURATION:P9999999D']],
            'a start in the year 0' => [1, ['DTSTART;TZID=Asia/Tokyo:00000101T000000', 'DTEND:20270101T000000Z']],
            'a line of nothing but parameters' => [1, ['DTSTART:20260601T120000Z', 'X'.str_repeat(';A=B', 100000).':']],
            'a wall of lines' => [1, ['DTSTART:20260601T120000Z', rtrim(str_repeat("A:\r\n", 100000))]],
            'an event that never ends' => [1, ['DTSTART:20260601T120000Z', 'BEGIN:VEVENT', 'DTSTART:20270101T120000Z', 'RRULE:FREQ=DAILY;COUNT=0;COUNT=0', 'EXDATE:20270101T120000Z']],
        ];
    }

    /** @param list<string> $lines */
    #[Test]
    #[DataProvider('oddEvents')]
    public function one_odd_event_does_not_take_the_others_along(int $skipped, array $lines)
    {
        $file = $this->read(implode("\r\n", [self::event('UID:1', 'DTSTART;VALUE=DATE:20260101', 'SUMMARY:Good'), self::event('UID:odd', ...$lines), self::event('UID:2', 'DTSTART;VALUE=DATE:20260102', 'SUMMARY:Good')]));

        $this->assertSame(['2026-01-01 > 2026-01-01 Good', '2026-01-02 > 2026-01-02 Good'], $this->dates($file));
        $this->assertSame($skipped, $file->skipped);
    }

    #[Test]
    public function a_file_as_large_as_allowed_fits_in_a_workers_memory()
    {
        $event = fn (int $i) => self::event("UID:$i", 'DTSTART;VALUE=DATE:20260101', 'SUMMARY:A', 'DESCRIPTION:'.str_repeat('x', 100))."\r\n";
        $files = [
            'many events' => implode(array_map($event, range(1, 8000))),
            'lines' => self::event('UID:1', rtrim(str_repeat("A:\r\n", 480000))),
            'lines outside' => str_repeat("A:\r\n", 480000),
            'begun and never ended' => str_repeat("BEGIN:VEVENT\r\n", 140000),
        ];

        foreach ($files as $name => $events) {
            $before = memory_get_usage();
            memory_reset_peak_usage();
            $begun = microtime(true);
            $this->read($events);
            $this->assertLessThan(90, (memory_get_peak_usage() - $before) / 1e6, $name);
            $this->assertLessThan(15, microtime(true) - $begun, $name);
        }
    }

    /** Rules the library behind this reads wrong or never finishes, and ones without end. */
    public static function refusedRules(): array
    {
        return array_map(fn (string $rule) => [$rule], [
            'FREQ=MONTHLY;BYMONTH=2;BYMONTHDAY=1',
            'FREQ=DAILY;BYMONTHDAY=13',
            'FREQ=DAILY;INTERVAL=7;BYDAY=TU',
            'FREQ=YEARLY;BYDAY=1MO',
            'FREQ=YEARLY;BYMONTHDAY=1',
            'FREQ=YEARLY;BYYEARDAY=100',
            'FREQ=YEARLY;BYWEEKNO=20',
            'FREQ=YEARLY;BYMONTH=0;BYDAY=MO',
            'FREQ=YEARLY;BYMONTH=13',
            'FREQ=WEEKLY;BYHOUR=9,99;BYDAY=TU',
            'FREQ=DAILY;INTERVAL=0',
            'FREQ=DAILY;INTERVAL=-1',
            'FREQ=YEARLY;INTERVAL=999999999',
            'FREQ=HOURLY',
            'FREQ=MINUTELY',
            'FREQ=SECONDLY',
        ]);
    }

    #[Test]
    #[DataProvider('refusedRules')]
    public function a_rule_it_would_get_wrong_is_left_out(string $rule)
    {
        $begun = microtime(true);
        $file = $this->read(self::event('UID:1', 'DTSTART:19700102T090000Z', 'RRULE:'.$rule, 'SUMMARY:A'));

        $this->assertSame([0, 1], [count($file->events), $file->skipped]);
        $this->assertLessThan(2, microtime(true) - $begun);
    }

    #[Test]
    public function a_rule_that_never_falls_on_a_day_ends()
    {
        $begun = microtime(true);
        foreach (['FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30', 'FREQ=MONTHLY;BYDAY=MO;BYSETPOS=9', 'FREQ=MONTHLY;INTERVAL=12;BYMONTHDAY=32', 'FREQ=YEARLY;BYMONTH=2;BYDAY=MO;BYMONTHDAY=30'] as $rule) {
            $this->assertCount(0, $this->read(self::event('UID:1', 'DTSTART:19700102T090000Z', 'RRULE:'.$rule, 'SUMMARY:A'))->events, $rule);
        }

        $this->assertLessThan(10, microtime(true) - $begun);
    }

    #[Test]
    public function something_else_than_a_calendar_is_refused()
    {
        foreach (['', '<!doctype html><title>Sign in</title>', "BEGIN:VCARD\r\nEND:VCARD\r\n"] as $file) {
            try {
                new CalendarFile($file, new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2027-01-01'));
                $this->fail('It was read');
            } catch (CannotFollow $e) {
                $this->assertSame(CannotFollow::NO_CALENDAR, $e->getMessage());
            }
        }
    }
}
