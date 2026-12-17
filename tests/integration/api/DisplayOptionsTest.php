<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * The admin's display options (flavour1, ernestdefoe.online d/39 #43): each
 * one's default keeps what forums had, and the server-side ones hold.
 */
class DisplayOptionsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'organiser', 'email' => 'organiser@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'manager', 'email' => 'manager@machine.local', 'is_email_confirmed' => 1],
            ],
            Group::class => [
                ['id' => 5, 'name_singular' => 'Organiser', 'name_plural' => 'Organisers'],
                ['id' => 6, 'name_singular' => 'Manager', 'name_plural' => 'Managers'],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => 5],
                ['user_id' => 4, 'group_id' => 6],
            ],
            'group_permission' => [
                ['permission' => 'calendar.create', 'group_id' => 5],
                ['permission' => 'calendar.create', 'group_id' => 6],
                ['permission' => 'calendar.manage', 'group_id' => 6],
            ],
            'calendar_events' => [[
                'id' => 1, 'slug' => 'event-1', 'title' => 'Meetup', 'user_id' => 3,
                'description' => "**Bring snacks** and see https://example.com\n\n<script>alert(1)</script>",
                'start_at' => '2030-05-10 18:00:00', 'all_day' => false, 'timezone' => 'UTC', 'is_published' => true,
                'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
            ]],
        ]);
    }

    private function json(string $method, string $path, ?int $actor = null, ?array $body = null, array $query = []): array
    {
        $options = [];
        if ($actor) {
            $options['authenticatedAs'] = $actor;
        }
        if ($body !== null) {
            $options['json'] = $body;
        }

        $response = $this->send($this->request($method, $path, $options)->withQueryParams($query));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    #[Test]
    public function the_defaults_keep_what_forums_had()
    {
        $this->extension('ernestdefoe-calendar');

        [, $body] = $this->json('GET', '/api');
        $forum = $body['data']['attributes'];

        $this->assertFalse($forum['ernestdefoe-calendar.sidebarAddEvent']);
        $this->assertTrue($forum['ernestdefoe-calendar.showSubscribe']);
        $this->assertTrue($forum['ernestdefoe-calendar.showExport']);
        $this->assertTrue($forum['ernestdefoe-calendar.showCountdown']);
        $this->assertTrue($forum['ernestdefoe-calendar.rsvpEnabled']);
        $this->assertFalse($forum['ernestdefoe-calendar.formatDescriptions']);
        $this->assertTrue($forum['ernestdefoe-calendar.showProfileHeatmap']);

        // RSVP works, and the description comes back as the plain text it is.
        $this->assertSame(200, $this->json('POST', '/api/calendar/events/1/rsvp', 2, ['data' => ['status' => 'going']])[0]);
        [, $body] = $this->json('GET', '/api/calendar/events/1', 2);
        $this->assertArrayNotHasKey('descriptionHtml', $body['data']);
        $this->assertSame(['normal'], array_column($body['data']['rsvp']['attendees']['going'], 'username'));
    }

    #[Test]
    public function rsvp_switched_off_for_every_event_is_refused()
    {
        $this->setting('ernestdefoe-calendar.rsvp_enabled', '0');
        $this->extension('ernestdefoe-calendar');

        [, $body] = $this->json('GET', '/api');
        $this->assertFalse($body['data']['attributes']['ernestdefoe-calendar.rsvpEnabled']);

        $this->assertSame(403, $this->json('POST', '/api/calendar/events/1/rsvp', 2, ['data' => ['status' => 'going']])[0]);
        $this->assertSame(0, $this->database()->table('calendar_event_rsvps')->count());

        [, $body] = $this->json('GET', '/api/calendar/events/1', 2);
        $this->assertNull($body['data']['rsvp']['attendees'], 'No roster is built when nobody can RSVP');
    }

    #[Test]
    public function descriptions_formatted_like_posts_are_rendered_and_sanitised()
    {
        $this->setting('ernestdefoe-calendar.format_descriptions', '1');
        $this->extension('flarum-markdown', 'ernestdefoe-calendar');

        [$status, $body] = $this->json('GET', '/api/calendar/events/1');
        $this->assertSame(200, $status);

        $html = $body['data']['descriptionHtml'];
        $this->assertStringContainsString('<strong>Bring snacks</strong>', $html);
        $this->assertStringContainsString('<a href="https://example.com"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringStartsWith('**Bring snacks**', $body['data']['description'], 'The stored text is unchanged');

        // The month list never formats: one event per request, not a month's worth.
        [, $body] = $this->json('GET', '/api/calendar/events', null, null, ['from' => '2030-05-01T00:00:00Z', 'to' => '2030-06-01T00:00:00Z']);
        $this->assertArrayNotHasKey('descriptionHtml', $body['data'][0]);
    }

    #[Test]
    public function only_a_calendar_manager_sets_the_organizer_name()
    {
        $this->extension('ernestdefoe-calendar');

        // The event's own author, without Manage, can't change it.
        [$status, $body] = $this->json('PATCH', '/api/calendar/events/1', 3, ['data' => ['attributes' => ['organizerName' => 'Someone else']]]);
        $this->assertSame(200, $status);
        $this->assertNull($body['data']['organizer']);

        [$status, $body] = $this->json('PATCH', '/api/calendar/events/1', 4, ['data' => ['attributes' => ['organizerName' => '  Chess Club  ']]]);
        $this->assertSame(200, $status);
        $this->assertSame('Chess Club', $body['data']['organizer']);
        $this->assertSame('organiser', $body['data']['author']['username'], 'The author stays who made it');

        // Created by a manager with a name, too; an empty name clears it.
        [$status, $body] = $this->json('POST', '/api/calendar/events', 4, ['data' => ['attributes' => [
            'title' => 'Quiz night', 'start' => '2030-06-01T18:00:00Z', 'organizerName' => 'Quiz team',
        ]]]);
        $this->assertSame(201, $status);
        $this->assertSame('Quiz team', $body['data']['organizer']);

        [, $body] = $this->json('PATCH', '/api/calendar/events/1', 4, ['data' => ['attributes' => ['organizerName' => '']]]);
        $this->assertNull($body['data']['organizer']);
    }

    #[Test]
    public function the_month_list_runs_as_many_queries_for_20_events_as_for_1()
    {
        $this->setting('ernestdefoe-calendar.format_descriptions', '1');
        $this->extension('flarum-markdown', 'ernestdefoe-calendar');

        $count = function (?int $actor): int {
            $db = $this->database();
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->json('GET', '/api/calendar/events', $actor, null, ['from' => '2030-05-01T00:00:00Z', 'to' => '2030-06-01T00:00:00Z']);
            $n = count($db->getQueryLog());
            $db->disableQueryLog();

            return $n;
        };

        // Warm-up: the first request also boots and caches (settings, groups).
        $count(null);
        $count(1);
        $one = [$count(null), $count(1)];

        $rows = [];
        foreach (range(2, 20) as $id) {
            $rows[] = [
                'id' => $id, 'slug' => 'event-'.$id, 'title' => 'Event '.$id, 'user_id' => $id % 2 ? 3 : 4,
                'organizer_name' => $id % 3 ? null : 'Club', 'description' => '**x**',
                'start_at' => '2030-05-'.str_pad((string) ($id % 28 + 1), 2, '0', STR_PAD_LEFT).' 18:00:00',
                'all_day' => false, 'timezone' => 'UTC', 'is_published' => true,
                'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
            ];
        }
        $this->database()->table('calendar_events')->insert($rows);

        $this->assertSame($one, [$count(null), $count(1)], 'Guest and admin: the same queries for 20 events as for 1');
    }
}
