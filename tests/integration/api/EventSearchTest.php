<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Calendar\Event;
use Flarum\Extend\ModelVisibility;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/calendar-events: what the search window and the calendar's own search field ask. */
class EventSearchTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-calendar');
    }

    /**
     * Full-text indexes only see committed rows, so these are written outside
     * the test's transaction and cleaned up in tearDown, as core's own do.
     */
    private function seed(?array $events = null): void
    {
        $now = Carbon::now()->startOfMinute();
        $at = fn (string $change) => $now->copy()->modify($change)->toDateTimeString();
        $events ??= [
            ['id' => 1, 'title' => 'Winter gala', 'start_at' => $at('+20 days'), 'location' => 'Riverside Hall'],
            ['id' => 2, 'title' => 'Gala rehearsal', 'start_at' => $at('+5 days'), 'description' => 'Bring your instruments', 'category_id' => 1],
            ['id' => 3, 'title' => 'Old gala', 'start_at' => $at('-400 days')],
            ['id' => 4, 'title' => 'Last month gala', 'start_at' => $at('-30 days')],
            // Began long ago, every week: next on in one day.
            ['id' => 5, 'title' => 'Weekly gala planning', 'start_at' => $at('-69 days'), 'end_at' => $at('-69 days +1 hour'), 'rrule' => 'FREQ=WEEKLY'],
            // Three times, ten weeks ago: over, last on eight weeks (56 days) ago.
            ['id' => 6, 'title' => 'Gala workshop', 'start_at' => $at('-70 days'), 'rrule' => 'FREQ=WEEKLY;COUNT=3'],
            ['id' => 7, 'title' => 'Secret gala', 'start_at' => $at('+2 days'), 'is_published' => false],
            // Under way: started yesterday, ends tomorrow.
            ['id' => 8, 'title' => 'Gala festival', 'start_at' => $at('-1 day'), 'end_at' => $at('+1 day')],
            // All day today counts until the day is over.
            ['id' => 9, 'title' => 'Gala day', 'start_at' => Carbon::now('UTC')->startOfDay()->toDateTimeString(), 'all_day' => true],
            ['id' => 10, 'title' => 'Chess night', 'start_at' => $at('+3 days'), 'location' => 'The Gala Room'],
        ];

        $this->app();
        $db = $this->database();
        $db->rollBack();
        $db->table('users')->insert($this->normalUser());
        $db->table('calendar_categories')->insert(['id' => 1, 'name' => 'Music', 'slug' => 'music', 'color' => '#112233', 'position' => 0]);
        foreach ($events as $event) {
            $db->table('calendar_events')->insert($event + ['slug' => 'event-'.$event['id'], 'is_published' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        $db->beginTransaction();
    }

    protected function tearDown(): void
    {
        $db = $this->database();
        $db->rollBack();
        $db->table('calendar_events')->delete();
        $db->table('calendar_categories')->delete();
        $db->table('users')->where('id', 2)->delete();
        $db->beginTransaction();

        parent::tearDown();
    }

    private function search(array $query, ?int $actor = null): array
    {
        $options = $actor ? ['authenticatedAs' => $actor] : [];
        $response = $this->send($this->request('GET', '/api/calendar-events', $options)->withQueryParams($query));
        $body = (string) $response->getBody();
        $this->assertSame(200, $response->getStatusCode(), $body);

        return json_decode($body, true);
    }

    private function ids(array $query, ?int $actor = null): array
    {
        return array_map('intval', array_column($this->search($query, $actor)['data'], 'id'));
    }

    #[Test]
    public function upcoming_events_come_first_by_next_date_then_past_ones_latest_first()
    {
        $this->seed();

        $ids = $this->ids(['filter' => ['q' => 'gala']]);

        // Today's all-day event and the one that began yesterday are both on
        // now; which began first depends on the time of day.
        $this->assertEqualsCanonicalizing([8, 9], array_slice($ids, 0, 2));
        $this->assertSame([5, 10, 2, 1, 4, 6, 3], array_slice($ids, 2));
    }

    #[Test]
    public function a_repeating_event_is_one_result_with_its_next_date()
    {
        $this->seed();

        $found = array_column($this->search(['filter' => ['q' => 'weekly planning']])['data'], 'attributes');

        $this->assertCount(1, $found);
        $this->assertTrue($found[0]['recurring']);
        $this->assertFalse($found[0]['past']);
        $next = Carbon::now()->startOfMinute()->addDay();
        $this->assertSame($next->toIso8601String(), $found[0]['start']);
        $this->assertSame($next->copy()->addHour()->toIso8601String(), $found[0]['end']);

        // Opening it shows the same date, not the day the series began.
        $event = json_decode((string) $this->send($this->request('GET', '/api/calendar/events/5')->withQueryParams(['next' => '1']))->getBody(), true)['data'];
        $this->assertSame($next->toIso8601String(), $event['start']);
        $this->assertSame($next->toIso8601String(), $event['occurrence']);
    }

    #[Test]
    public function a_series_that_is_over_shows_its_last_date()
    {
        $this->seed();

        $found = $this->search(['filter' => ['q' => 'workshop']])['data'][0]['attributes'];

        $this->assertTrue($found['past']);
        $this->assertSame(Carbon::now()->startOfMinute()->modify('-56 days')->toIso8601String(), $found['start']);
    }

    public static function queries(): array
    {
        return [
            'the title' => ['chess', [10]],
            'the description' => ['instruments', [2]],
            'the place' => ['riverside', [1]],
            'the start of a word' => ['instru', [2]],
            'every word, in any field' => ['winter riverside', [1]],
            'words that never meet' => ['winter chess', []],
            'capitals' => ['CHESS', [10]],
            'operators are only text' => ['+chess -night* "', [10]],
            'nothing but punctuation' => ['"%*+-', []],
            'a wildcard is not one' => ['%', []],
            'no match' => ['zeppelin', []],
        ];
    }

    #[Test]
    #[DataProvider('queries')]
    public function words_are_looked_up_in(string $q, array $expected)
    {
        $this->seed();

        $this->assertSame($expected, $this->ids(['filter' => ['q' => $q]]));
    }

    #[Test]
    public function a_title_of_short_words_is_found()
    {
        $this->seed([['id' => 1, 'title' => 'Co-op session', 'start_at' => '2090-01-01 10:00:00']]);

        $this->assertSame([1], $this->ids(['filter' => ['q' => 'co-op']]));
    }

    /**
     * Between `composer update` and `php flarum migrate` the indexes aren't
     * there yet, and MySQL refuses MATCH without one.
     */
    #[Test]
    public function a_search_before_the_migration_ran_finds_titles_instead_of_failing()
    {
        $this->seed();
        $db = $this->database();
        $mysql = in_array($db->getDriverName(), ['mysql', 'mariadb'], true);
        $indexes = [
            'calendar_events_search' => ['title', 'description', 'location'],
            'calendar_events_search_no_place' => ['title', 'description'],
        ];
        $change = function (callable $each) use ($db, $indexes, $mysql) {
            // Changing a table ends MySQL's transaction, so step out of it.
            $db->rollBack();
            foreach ($mysql ? $indexes : [] as $name => $columns) {
                $db->getSchemaBuilder()->table('calendar_events', fn ($table) => $each($table, $db->getTablePrefix().$name, $columns));
            }
            $db->beginTransaction();
        };

        $change(fn ($table, string $name) => $table->dropFullText($name));

        try {
            $this->assertSame([10], $this->ids(['filter' => ['q' => 'chess']]));
            $this->assertSame([2], $this->ids(['filter' => ['q' => 'gala reh', 'category' => 'music']]));
            $this->assertSame([], $this->ids(['filter' => ['q' => 'secret']]), 'Drafts stay hidden');
            $this->assertSame([], $this->ids(['filter' => ['q' => 'zeppelin']]));
        } finally {
            $change(fn ($table, string $name, array $columns) => $table->fullText($columns, $name));
        }
    }

    #[Test]
    public function cjk_mode_matches_inside_text()
    {
        $this->setting('search_cjk_mode', true);
        $this->seed([['id' => 1, 'title' => '東京新年会', 'start_at' => '2090-01-01 10:00:00']]);

        $this->assertSame([1], $this->ids(['filter' => ['q' => '新年']]));
    }

    #[Test]
    public function a_draft_is_neither_found_nor_counted_by_anyone()
    {
        $this->seed();

        foreach ([null, 1, 2] as $actor) {
            $body = $this->search(['filter' => ['q' => 'secret']], $actor);
            $this->assertSame([], $body['data']);
            $this->assertStringNotContainsString('Secret', json_encode($body));
            $this->assertSame(0, $body['meta']['page']['total'] ?? 0);
        }
    }

    #[Test]
    public function an_extension_that_hides_an_event_hides_it_from_search_and_counts()
    {
        $this->extend((new ModelVisibility(Event::class))->scope(fn (User $actor, $query) => $query->where('calendar_events.id', '<>', 10)));
        $this->seed();

        $body = $this->search(['filter' => ['q' => 'chess']]);
        $this->assertSame([], $body['data']);
        $this->assertSame(0, $body['meta']['page']['total'] ?? 0);
    }

    #[Test]
    public function a_guest_finds_nothing_on_a_private_forum()
    {
        $this->seed();
        $permissions = $this->database()->table('group_permission');
        $permissions->clone()->where('group_id', 2)->where('permission', 'viewForum')->delete();
        $permissions->clone()->insert(['group_id' => 3, 'permission' => 'viewForum']);

        $this->assertSame([], $this->ids(['filter' => ['q' => 'gala']]));
        $this->assertSame([], $this->ids([]));
        $this->assertCount(9, $this->ids(['filter' => ['q' => 'gala']], 2));
    }

    #[Test]
    public function a_switched_off_place_is_not_searched_or_sent()
    {
        $this->setting('ernestdefoe-calendar.location_mode', 'off');
        $this->seed();

        $this->assertSame([], $this->ids(['filter' => ['q' => 'riverside']]));
        $found = $this->search(['filter' => ['q' => 'winter']])['data'];
        $this->assertCount(1, $found);
        $this->assertNull($found[0]['attributes']['location']);
    }

    #[Test]
    public function the_part_of_a_description_that_matched_comes_along()
    {
        $long = str_repeat('before ', 40).'the trombone solo '.str_repeat('after ', 40);
        $this->seed([
            ['id' => 1, 'title' => 'Concert', 'start_at' => '2090-01-01 10:00:00', 'description' => $long],
            ['id' => 2, 'title' => 'Trombone class', 'start_at' => '2090-01-02 10:00:00', 'description' => 'Beginners welcome'],
        ]);

        $found = array_column($this->search(['filter' => ['q' => 'trombone']])['data'], 'attributes');
        $this->assertMatchesRegularExpression('/^….*the trombone solo.*…$/u', $found[0]['excerpt']);
        $this->assertLessThanOrEqual(122, mb_strlen($found[0]['excerpt']));
        $this->assertNull($found[1]['excerpt']);
        $this->assertNull($this->search([])['data'][0]['attributes']['excerpt']);
    }

    #[Test]
    public function a_formatted_description_is_never_quoted_raw()
    {
        $this->setting('ernestdefoe-calendar.format_descriptions', true);
        $this->seed([['id' => 1, 'title' => 'Film night', 'start_at' => '2090-01-01 10:00:00', 'description' => 'It is >!Casablanca!<']]);

        $this->assertStringNotContainsString('Casablanca', json_encode($this->search(['filter' => ['q' => 'casablanca']])['data']));
    }

    #[Test]
    public function results_narrow_to_a_category_and_page()
    {
        $this->seed();

        $this->assertSame([2], $this->ids(['filter' => ['q' => 'gala', 'category' => 'music']]));
        $this->assertNotContains(2, $this->ids(['filter' => ['q' => 'gala', '-category' => 'music']]));
        $this->assertCount(8, $this->ids(['filter' => ['q' => 'gala', '-category' => 'music']]));

        $all = $this->ids(['filter' => ['q' => 'gala']]);
        $first = $this->search(['filter' => ['q' => 'gala'], 'page' => ['limit' => 4]]);
        $this->assertArrayHasKey('next', $first['links']);
        $this->assertSame(array_slice($all, 0, 4), array_map('intval', array_column($first['data'], 'id')));
        $this->assertSame(array_slice($all, 4, 4), $this->ids(['filter' => ['q' => 'gala'], 'page' => ['limit' => 4, 'offset' => 4]]));
    }

    #[Test]
    public function twenty_results_take_as_many_queries_as_one()
    {
        $events = array_map(fn (int $i) => [
            'id' => $i,
            'title' => $i === 1 ? 'Lonely quiz' : 'Crowded meetup '.$i,
            'start_at' => '2090-01-01 10:00:00',
            'category_id' => 1,
            'rrule' => $i % 2 ? 'FREQ=MONTHLY' : null,
        ], range(1, 21));
        $this->seed($events);
        $db = $this->database();

        foreach ([null, 1] as $actor) {
            $this->ids(['filter' => ['q' => 'lonely']], $actor); // warm-up

            $count = function (string $q, int $results) use ($db, $actor): int {
                $db->flushQueryLog();
                $db->enableQueryLog();
                $this->assertCount($results, $this->ids(['filter' => ['q' => $q]], $actor));
                $db->disableQueryLog();

                return count($db->getQueryLog());
            };

            $this->assertSame($count('lonely', 1), $count('crowded', 20));
        }
    }
}
