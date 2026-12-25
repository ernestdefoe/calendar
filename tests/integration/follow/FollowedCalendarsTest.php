<?php

namespace ErnestDefoe\Calendar\Tests\integration\follow;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Follow\Answer;
use ErnestDefoe\Calendar\Follow\CannotFollow;
use ErnestDefoe\Calendar\Follow\Download;
use ErnestDefoe\Calendar\Follow\FollowedCalendar;
use ErnestDefoe\Calendar\Follow\FollowedEvent;
use ErnestDefoe\Calendar\Follow\UpdateJob;
use ErnestDefoe\Calendar\Follow\Updater;
use Flarum\Testing\integration\ConsoleTestCase;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** Following a calendar: who manages it, how it is updated, and what the calendar page gets. */
class FollowedCalendarsTest extends ConsoleTestCase
{
    use RetrievesAuthorizedUsers;

    /** What the other site answers next: a file, null for "unchanged", or a reason it can't be had. */
    private string|null $file = null;

    private ?string $refused = null;

    /** What an admin does while the other site is asked. */
    private \Closure $meanwhile;

    /** @var list<array{string, string|null}> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->meanwhile = fn () => null;
        $this->extension('ernestdefoe-calendar');
        $this->prepareDatabase([User::class => [$this->normalUser()]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function follow(array $attributes = []): int
    {
        $this->app()->getContainer()->instance(Download::class, $this->download());

        return (int) FollowedCalendar::query()->insertGetId($attributes + [
            'name' => 'Holidays', 'url' => 'https://example.com/a.ics', 'color' => '#1098ad', 'is_enabled' => true, 'is_waiting' => true, 'next_at' => Carbon::now()->subMinute(),
        ]);
    }

    private function download(): Download
    {
        $download = $this->createStub(Download::class);
        $download->method('get')->willReturnCallback(function (string $url, ?string $etag) {
            $this->asked[] = [$url, $etag];
            ($this->meanwhile)();
            if ($this->refused) {
                throw new CannotFollow($this->refused);
            }

            return new Answer($this->file, '"v1"');
        });

        return $download;
    }

    /** As "Update now" does it. */
    private function update(int $id): void
    {
        FollowedCalendar::query()->whereKey($id)->update(['is_waiting' => true]);
        $this->app()->getContainer()->make(Updater::class)->update($id);
    }

    private function calendar(int $id): FollowedCalendar
    {
        return FollowedCalendar::query()->findOrFail($id);
    }

    private static function ics(string ...$titles): string
    {
        $day = Carbon::now()->format('Ymd');
        $events = array_map(fn (string $title) => "BEGIN:VEVENT\r\nUID:$title\r\nDTSTART;VALUE=DATE:$day\r\nSUMMARY:$title\r\nEND:VEVENT\r\n", $titles);

        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n".implode($events)."END:VCALENDAR\r\n";
    }

    /** @return array<string, mixed> */
    private function page(?int $actor = null, string $query = ''): array
    {
        $response = $this->send($this->request('GET', '/api/calendar/events', $actor ? ['authenticatedAs' => $actor] : [])
            ->withQueryParams(['layers' => '1', 'from' => Carbon::now()->subDays(3)->toIso8601String(), 'to' => Carbon::now()->addDays(3)->toIso8601String(), 'category' => $query]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    #[Test]
    public function only_admins_manage_them()
    {
        $id = $this->follow();
        $body = ['json' => ['data' => ['type' => 'followed-calendars', 'attributes' => ['name' => 'A', 'url' => 'https://example.com/b.ics', 'color' => '#ff0000']]]];

        foreach ([null, 2] as $actor) {
            $as = $actor ? ['authenticatedAs' => $actor] : [];
            foreach ([['GET', ''], ['POST', ''], ['PATCH', "/$id"], ['DELETE', "/$id"], ['POST', "/$id/refresh"]] as [$method, $path]) {
                $response = $this->send($this->request($method, '/api/followed-calendars'.$path, $as + ($method === 'GET' ? [] : $body)));
                $this->assertContains($response->getStatusCode(), [400, 401, 403], "$method $path");
                $this->assertStringNotContainsString('example.com', (string) $response->getBody());
            }
        }

        $this->assertSame(1, FollowedCalendar::query()->count());
    }

    #[Test]
    public function an_admin_adds_changes_and_removes_one()
    {
        $this->follow();
        $ask = fn (string $method, string $path, array $attributes = [], ?string $id = null) => $this->send($this->request($method, '/api/followed-calendars'.$path, ['authenticatedAs' => 1]
            + ($attributes ? ['json' => ['data' => array_filter(['type' => 'followed-calendars', 'id' => $id]) + ['attributes' => $attributes]]] : [])));

        $response = $ask('POST', '', ['name' => 'Weather', 'url' => 'webcal://example.com/w.ics', 'color' => '#ff0000']);
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame('https://example.com/w.ics', $data['data']['attributes']['url']);
        $this->assertSame(['waiting', true, 0], [$data['data']['attributes']['state'], $data['data']['attributes']['isEnabled'], $data['data']['attributes']['eventCount']]);
        $this->assertSame(201, $ask('POST', '', ['name' => 'No color', 'url' => 'https://example.com/n.ics'])->getStatusCode());
        $id = $data['data']['id'];

        // The forum has no queue of its own here, so nothing was fetched while the admin waited.
        $this->assertSame([], $this->asked);

        foreach ([['url' => 'http://example.com/a.ics'], ['url' => 'https://localhost/'], ['name' => ''], ['color' => 'red'], ['color' => '#fff;x:y']] as $wrong) {
            $this->assertSame(422, $ask('PATCH', "/$id", $wrong, $id)->getStatusCode(), json_encode($wrong));
        }

        $this->file = self::ics('A');
        $this->app()->getContainer()->make(Updater::class)->update((int) $id);
        $this->assertSame(1, $this->calendar((int) $id)->event_count);

        $response = $ask('PATCH', "/$id", ['url' => 'https://example.com/other.ics'], $id);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(0, FollowedEvent::query()->count(), 'Another address leaves nothing of the old one');
        $this->assertNull($this->calendar((int) $id)->etag);

        $this->app()->getContainer()->make(Updater::class)->update((int) $id);
        $this->assertSame(200, $ask('POST', "/$id/refresh")->getStatusCode());
        $this->assertTrue($this->calendar((int) $id)->is_waiting);
        $this->assertCount(3, json_decode((string) $ask('GET', '')->getBody(), true)['data']);

        $this->assertSame(204, $ask('DELETE', "/$id")->getStatusCode());
        $this->assertSame(0, FollowedEvent::query()->count(), 'Its events go with it');
    }

    #[Test]
    public function the_scheduler_updates_what_is_due()
    {
        $due = $this->follow();
        $later = $this->follow(['next_at' => Carbon::now()->addHour()]);
        $off = $this->follow(['is_enabled' => false]);
        $this->file = self::ics('A', 'B', 'B');

        $this->runCommand(['command' => 'calendar:follow']);

        $calendar = $this->calendar($due);
        $this->assertSame([2, 0, null, false, 'updated'], [$calendar->event_count, $calendar->failures, $calendar->error, $calendar->is_waiting, $calendar->state()]);
        $this->assertEqualsWithDelta(Carbon::now()->addHour()->timestamp, $calendar->next_at->timestamp, 60);
        $this->assertNull($this->calendar($later)->tried_at);
        $this->assertNull($this->calendar($off)->tried_at);
        $this->assertCount(1, $this->asked);
    }

    #[Test]
    public function only_what_changed_is_written()
    {
        $id = $this->follow();
        $update = fn () => $this->update($id);

        $this->file = self::ics('A', 'B');
        $update();
        $kept = FollowedEvent::query()->where('title', 'B')->value('id');

        $this->file = self::ics('B', 'C');
        $update();
        $this->assertSame(['B', 'C'], FollowedEvent::query()->orderBy('title')->pluck('title')->all());
        $this->assertSame($kept, FollowedEvent::query()->where('title', 'B')->value('id'));

        $this->file = null;
        $update();
        $this->assertSame([null, '"v1"', '"v1"'], array_column($this->asked, 1));
        $this->assertSame(2, FollowedEvent::query()->count());

        // Once in a while it is read in full, so a yearly holiday goes on.
        Carbon::setTestNow(Carbon::now()->addDays(8));
        $this->file = self::ics('D');
        $update();
        $this->assertNull(end($this->asked)[1]);
    }

    #[Test]
    public function a_failed_update_keeps_the_copy_and_waits_longer_each_time()
    {
        $id = $this->follow();
        $update = fn () => $this->update($id);
        $this->file = self::ics('A');
        $update();

        $this->refused = 'status:503';
        $waits = [];
        for ($i = 0; $i < 7; $i++) {
            $update();
            $waits[] = (int) round(Carbon::now()->diffInMinutes($this->calendar($id)->next_at) / 60);
        }

        $calendar = $this->calendar($id);
        $this->assertSame([1, 2, 4, 8, 16, 24, 24], $waits);
        $this->assertSame(['failed', 'status:503', 7, 1], [$calendar->state(), $calendar->error, $calendar->failures, $calendar->event_count]);
        $this->assertSame(1, FollowedEvent::query()->count());

        $this->refused = null;
        $this->file = '<html>Sign in</html>';
        $update();
        $this->assertSame(CannotFollow::NO_CALENDAR, $this->calendar($id)->error);
        $this->assertSame(1, FollowedEvent::query()->count());

        $this->file = self::ics('B');
        $update();
        $this->assertSame([null, 0], [$this->calendar($id)->error, $this->calendar($id)->failures]);
    }

    #[Test]
    public function the_calendar_page_shows_them_and_nothing_else_does()
    {
        $id = $this->follow(['name' => 'Australian holidays']);
        $this->file = self::ics('Boxing Day');
        $this->app()->getContainer()->make(Updater::class)->update($id);

        $layers = $this->page()['layers'];
        $this->assertSame([['id' => $id, 'name' => 'Australian holidays', 'color' => '#1098ad']], $layers['calendars']);
        $this->assertSame(['Boxing Day'], array_column($layers['followed'], 'title'));
        $this->assertStringNotContainsString('example.com', json_encode($layers));

        // The filter shows one of them, or none beside a category.
        $this->assertCount(1, $this->page(query: "~$id")['layers']['followed']);
        $this->assertCount(0, $this->page(query: '~999')['layers']['followed']);
        $this->assertCount(0, $this->page(query: 'raids')['layers']['followed']);

        foreach (['/api/calendar/events', '/calendar/feed.ics', '/api/calendar-events?filter[q]=boxing'] as $path) {
            parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
            $this->assertStringNotContainsString('Boxing', (string) $this->send($this->request('GET', $path)->withQueryParams($query))->getBody(), $path);
        }

        FollowedCalendar::query()->update(['is_enabled' => false]);
        $this->assertSame([[], []], [$this->page()['layers']['calendars'], $this->page()['layers']['followed']]);
    }

    #[Test]
    public function the_calendar_opens_before_the_migrations_have_run()
    {
        $db = $this->app()->getContainer()->make('flarum.db');
        if ($db->getDriverName() === 'pgsql') {
            $this->markTestSkipped('PostgreSQL ends the transaction a test runs in at the first error; a request has none.');
        }
        $schema = $db->getSchemaBuilder();
        // Renaming commits by itself on some databases, so it is always put back.
        $schema->rename('calendar_followed', 'calendar_followed_away');

        try {
            $this->assertSame([], $this->page()['layers']['calendars']);
            $this->assertStringNotContainsString('rror', $this->runCommand(['command' => 'calendar:follow']));
        } finally {
            $schema->rename('calendar_followed_away', 'calendar_followed');
        }
    }

    #[Test]
    public function jobs_that_piled_up_fetch_it_once()
    {
        $id = $this->follow();
        $this->file = self::ics('A');
        for ($i = 0; $i < 5; $i++) {
            (new UpdateJob($id))->handle($this->app()->getContainer()->make(Updater::class));
        }
        $this->assertCount(1, $this->asked);

        Carbon::setTestNow(Carbon::now()->addHour());
        (new UpdateJob($id))->handle($this->app()->getContainer()->make(Updater::class));
        $this->assertCount(2, $this->asked);
    }

    #[Test]
    public function what_an_admin_does_during_an_update_is_not_lost()
    {
        $id = $this->follow();
        $this->file = self::ics('A');

        $this->meanwhile = fn () => FollowedCalendar::query()->whereKey($id)->update(['is_waiting' => true, 'next_at' => Carbon::now()]);
        $this->update($id);
        $calendar = $this->calendar($id);
        $this->assertTrue($calendar->is_waiting);
        $this->assertTrue($calendar->next_at->lte(Carbon::now()), 'It is still due');

        $this->meanwhile = function () use ($id) {
            $calendar = $this->calendar($id);
            $calendar->changeUrl('https://example.com/other.ics');
            $calendar->save();
            // The scheduler comes by as well; its job finds this one still running.
            $this->runCommand(['command' => 'calendar:follow']);
        };
        $this->update($id);
        $calendar = $this->calendar($id);
        $this->assertSame(['waiting', null, 0], [$calendar->state(), $calendar->etag, $calendar->event_count]);
        $this->assertTrue($calendar->next_at->lte(Carbon::now()), 'The new address is due right away');
        $this->assertSame(0, FollowedEvent::query()->count(), 'Nothing of the old address comes back');
    }

    #[Test]
    public function a_job_for_a_removed_calendar_does_nothing()
    {
        $this->follow();
        (new UpdateJob(999))->handle($this->app()->getContainer()->make(Updater::class));

        $this->assertSame([], $this->asked);
    }
}
