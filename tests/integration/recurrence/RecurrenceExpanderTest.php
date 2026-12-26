<?php

namespace ErnestDefoe\Calendar\Tests\integration\recurrence;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Recurrence\RecurrenceExpander;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** On which days the forum's own repeating events fall. */
class RecurrenceExpanderTest extends TestCase
{
    public static function rules(): array
    {
        return [
            'the 31st, or the last day of a shorter month' => ['FREQ=MONTHLY', '2026-01-31', '2026-01-01', '2026-07-31', ['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31', '2026-06-30', '2026-07-31']],
            'the 30th comes back after February' => ['FREQ=MONTHLY;COUNT=4', '2026-01-30', '2026-01-01', '2026-12-31', ['2026-01-30', '2026-02-28', '2026-03-30', '2026-04-30']],
            'every other month' => ['FREQ=MONTHLY;INTERVAL=2;UNTIL=20260630', '2025-12-31', '2026-01-01', '2026-12-31', ['2026-02-28', '2026-04-30', '2026-06-30']],
            'looked at years later' => ['FREQ=MONTHLY', '2020-01-31', '2026-02-15', '2026-04-15', ['2026-02-28', '2026-03-31']],
            'February 29, and the 28th in other years' => ['FREQ=YEARLY', '2024-02-29', '2024-01-01', '2028-12-31', ['2024-02-29', '2025-02-28', '2026-02-28', '2027-02-28', '2028-02-29']],
            'any other day of the month' => ['FREQ=MONTHLY;COUNT=3', '2026-01-15', '2026-01-01', '2026-12-31', ['2026-01-15', '2026-02-15', '2026-03-15']],
            'days' => ['FREQ=DAILY;INTERVAL=10;COUNT=4', '2026-01-25', '2026-02-01', '2026-12-31', ['2026-02-04', '2026-02-14', '2026-02-24']],
            'weeks' => ['FREQ=WEEKLY;INTERVAL=2', '2026-01-05', '2026-01-10', '2026-02-20', ['2026-01-19', '2026-02-02', '2026-02-16']],
        ];
    }

    /** @param list<string> $dates */
    #[Test]
    #[DataProvider('rules')]
    public function an_event_repeats_on_its_own_day(string $rule, string $start, string $from, string $to, array $dates)
    {
        $found = RecurrenceExpander::occurrences($rule, Carbon::parse($start.' 19:00', 'UTC'), Carbon::parse($from, 'UTC'), Carbon::parse($to.' 23:59', 'UTC'));

        $this->assertSame(array_map(fn (string $date) => $date.' 19:00', $dates), array_map(fn (Carbon $date) => $date->format('Y-m-d H:i'), $found));
    }
}
