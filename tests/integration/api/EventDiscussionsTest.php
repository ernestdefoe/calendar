<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class EventDiscussionsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'ernestdefoe-calendar');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'organiser', 'email' => 'organiser@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'organiser2', 'email' => 'organiser2@machine.local', 'is_email_confirmed' => 1],
            ],
            Group::class => [
                ['id' => 5, 'name_singular' => 'Organiser', 'name_plural' => 'Organisers'],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => 5],
                ['user_id' => 4, 'group_id' => 5],
            ],
            'group_permission' => [
                ['permission' => 'calendar.create', 'group_id' => 5],
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'Events', 'slug' => 'events', 'position' => 0],
            ],
            'calendar_events' => [
                [
                    'id' => 1, 'title' => 'Made before threads', 'slug' => 'made-before', 'user_id' => 3,
                    'start_at' => '2030-05-10 18:00:00', 'all_day' => false, 'timezone' => 'UTC', 'is_published' => true,
                    'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                ],
                [
                    'id' => 2, 'title' => 'Secret draft', 'slug' => 'secret-draft', 'user_id' => 3,
                    'start_at' => '2030-05-11 18:00:00', 'all_day' => false, 'timezone' => 'UTC', 'is_published' => false,
                    'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
                ],
            ],
        ]);

        $this->setting('ernestdefoe-calendar.event_discussion_tags', '[1]');

        // flarum/tags' own limits, as its install seeds them: on a fresh test
        // database they are not there yet for the first test that posts, and
        // tags then refuses every new discussion.
        $this->setting('flarum-tags.min_primary_tags', '1');
        $this->setting('flarum-tags.max_primary_tags', '1');
        $this->setting('flarum-tags.min_secondary_tags', '0');
        $this->setting('flarum-tags.max_secondary_tags', '3');
    }

    private function json(string $method, string $path, int $actor, ?array $attrs = null): array
    {
        $options = ['authenticatedAs' => $actor];
        if ($attrs !== null) {
            $options['json'] = ['data' => ['attributes' => $attrs]];
        }

        $response = $this->send($this->request($method, $path, $options));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    private function create(array $attrs = []): array
    {
        return $this->json('POST', '/api/calendar/events', 3, $attrs + [
            'title' => 'Launch party', 'start' => '2030-06-01T18:00:00Z', 'timezone' => 'UTC', 'location' => 'The Old Mill',
        ]);
    }

    public static function calendarSystems(): array
    {
        return [
            'Gregorian, the default' => ['gregory', 'latn', 'none', ['Saturday, June 1, 2030'], ['|']],
            'Persian with Gregorian beside it' => ['persian', 'latn', 'gregory', ['Khordad 11, 1409', ' | ', 'June 1, 2030'], ['۱']],
            'Persian numerals' => ['persian', 'arabext', 'none', ['۱۴۰۹'], ['1409', '|']],
            'Gregorian with Persian beside it' => ['gregory', 'latn', 'persian', ['Saturday, June 1, 2030', ' | ', 'Khordad 11, 1409'], []],
            'an unknown system falls back to Gregorian' => ['martian', 'roman', 'none', ['Saturday, June 1, 2030'], ['|']],
        ];
    }

    #[Test]
    #[DataProvider('calendarSystems')]
    public function the_thread_writes_the_date_in_the_calendar_system(string $calendar, string $numerals, string $second, array $has, array $hasNot)
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        $this->setting('ernestdefoe-calendar.calendar_system', $calendar);
        $this->setting('ernestdefoe-calendar.numerals', $numerals);
        $this->setting('ernestdefoe-calendar.second_calendar', $second);

        [, $body] = $this->create(['allDay' => true, 'start' => '2030-06-01T00:00:00Z']);
        $content = Discussion::query()->find($body['data']['discussionId'])->firstPost->content;
        $line = (string) current(array_filter(explode("\n\n", $content), fn ($l) => str_starts_with($l, '📅')));

        foreach ($has as $text) {
            $this->assertStringContainsString($text, $line);
        }
        foreach ($hasNot as $text) {
            $this->assertStringNotContainsString($text, $line);
        }
    }

    /** The thread's 📅 line for a new all-day event on 1 June 2030. */
    private function threadDate(): string
    {
        [, $body] = $this->create(['allDay' => true, 'start' => '2030-06-01T00:00:00Z']);
        $content = Discussion::query()->find($body['data']['discussionId'])->firstPost->content;

        return (string) current(array_filter(explode("\n\n", $content), fn ($l) => str_starts_with($l, '📅')));
    }

    #[Test]
    public function without_astrolabe_its_leftover_settings_change_nothing()
    {
        // Settings an uninstalled Astrolabe left behind: Calendar keeps to its own (Gregorian here).
        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        $this->setting('ernestdefoe-astrolabe.calendar', 'persian');
        $this->setting('ernestdefoe-astrolabe.numerals', 'arabext');
        $this->setting('ernestdefoe-astrolabe.second_calendar', 'hebrew');

        $this->assertStringContainsString('Saturday, June 1, 2030', $this->threadDate());
        $this->assertStringNotContainsString('|', $this->threadDate());
    }

    #[Test]
    public function with_astrolabe_the_thread_follows_its_calendar_over_calendars_own()
    {
        if (! class_exists(\ErnestDefoe\Astrolabe\Formatter::class)) {
            require_once __DIR__.'/../../fixtures/AstrolabeFormatter.php';
        }
        // What Extend\Conditional does while Astrolabe is enabled.
        $this->extend((new \Flarum\Extend\ServiceProvider())->register(\ErnestDefoe\Calendar\Dates\AstrolabeServiceProvider::class));

        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        $this->setting('ernestdefoe-calendar.calendar_system', 'hebrew'); // ignored while Astrolabe is on
        $this->setting('ernestdefoe-astrolabe.calendar', 'persian');
        $this->setting('ernestdefoe-astrolabe.numerals', 'latn');
        $this->setting('ernestdefoe-astrolabe.second_calendar', 'gregory');

        $line = $this->threadDate();
        $this->assertStringContainsString('Khordad 11, 1409', $line);
        $this->assertStringContainsString('June 1, 2030', $line);
    }

    #[Test]
    public function no_thread_is_started_while_the_setting_is_off()
    {
        [$status, $body] = $this->create();

        $this->assertSame(201, $status);
        $this->assertNull($body['data']['discussionId']);
        $this->assertSame(0, Discussion::query()->count());
    }

    #[Test]
    public function a_new_event_gets_a_thread_started_by_its_organiser()
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');

        [$status, $body] = $this->create();

        $this->assertSame(201, $status);
        $discussion = Discussion::query()->find($body['data']['discussionId']);
        $this->assertNotNull($discussion);
        $this->assertSame('Launch party', $discussion->title);
        $this->assertSame(3, (int) $discussion->user_id);
        $this->assertSame(1, (int) $discussion->comment_count);

        $content = $discussion->firstPost->content;
        $this->assertStringContainsString('The Old Mill', $content);
        $this->assertStringContainsString('/calendar?event='.$body['data']['id'], $content);
    }

    /** Settings are read once per app boot, so each value is its own run. */
    public static function authors(): array
    {
        return ['a user ID' => ['2', 2], 'a username' => ['normal', 2], 'an account that is gone' => ['999', 3], 'empty' => ['', 3]];
    }

    #[Test]
    #[DataProvider('authors')]
    public function the_admin_can_have_every_thread_posted_by_one_account(string $setting, int $expected)
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        $this->setting('ernestdefoe-calendar.event_discussion_author', $setting);

        [, $body] = $this->create();

        $discussion = Discussion::query()->find($body['data']['discussionId']);
        $this->assertSame($expected, (int) $discussion->user_id);
        // Posted by another account, the post still names the organiser.
        $expected === 3
            ? $this->assertStringNotContainsString('👤', $discussion->firstPost->content)
            : $this->assertStringContainsString('👤 organiser', $discussion->firstPost->content);
    }

    /** A restricted tag, and the bot (user 2) allowed only to skip approval there. */
    private function restrictedTag(bool $canStart): void
    {
        $this->prepareDatabase([
            Tag::class => [['id' => 2, 'name' => 'Calendar', 'slug' => 'calendar', 'position' => 1, 'is_restricted' => true]],
            Group::class => [['id' => 6, 'name_singular' => 'Bot', 'name_plural' => 'Bots']],
            'group_user' => [['user_id' => 2, 'group_id' => 6]],
            'group_permission' => array_merge(
                [['permission' => 'tag2.viewForum', 'group_id' => 6], ['permission' => 'tag2.discussion.startWithoutApproval', 'group_id' => 6]],
                $canStart ? [['permission' => 'tag2.startDiscussion', 'group_id' => 6]] : []
            ),
        ]);
        $this->setting('ernestdefoe-calendar.event_discussion_tags', '[2]');
        $this->setting('ernestdefoe-calendar.event_discussion_author', '2');
    }

    #[Test]
    public function an_account_that_may_only_skip_approval_is_told_what_is_missing()
    {
        $this->restrictedTag(false);

        // An event from before threads were on, started by hand.
        [$status, $error] = $this->json('POST', '/api/calendar/events/1/discussion', 3);

        $this->assertSame(422, $status);
        $this->assertSame($this->trans('discussion_author_cannot_start_in_tags', ['account' => 'normal', 'tags' => 'Calendar']), $error['errors'][0]['detail']);
        $this->assertSame(0, Discussion::query()->count());
    }

    #[Test]
    public function an_older_event_gets_its_thread_from_the_post_as_account()
    {
        $this->restrictedTag(true);

        [$status, $body] = $this->json('POST', '/api/calendar/events/1/discussion', 3);

        $this->assertSame(200, $status);
        $discussion = Discussion::query()->find($body['data']['discussionId']);
        $this->assertSame(2, (int) $discussion->user_id);
        $this->assertSame([2], $discussion->tags()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    private function saveSettings(array $settings): array
    {
        $response = $this->send($this->request('POST', '/api/settings', ['authenticatedAs' => 1, 'json' => $settings]));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    #[Test]
    public function saving_an_account_that_does_not_exist_is_refused()
    {
        [$status, $error] = $this->saveSettings(['ernestdefoe-calendar.event_discussion_author' => 'nobody-here']);

        $this->assertSame(422, $status);
        $this->assertSame('/data/attributes/ernestdefoe-calendar.event_discussion_author', $error['errors'][0]['source']['pointer']);
        $this->assertSame($this->trans('discussion_author_not_found', ['name' => 'nobody-here']), $error['errors'][0]['detail']);
    }

    #[Test]
    public function saving_an_account_that_cannot_post_in_the_tags_is_refused_while_threads_are_on()
    {
        $this->restrictedTag(false);

        [$status] = $this->saveSettings(['ernestdefoe-calendar.event_discussion_author' => 'normal']);
        $this->assertSame(204, $status, 'With threads off, only the account itself is checked');

        [$status, $error] = $this->saveSettings(['ernestdefoe-calendar.event_discussions' => '1']);
        $this->assertSame(422, $status);
        $this->assertSame($this->trans('discussion_author_cannot_start_in_tags', ['account' => 'normal', 'tags' => 'Calendar']), $error['errors'][0]['detail']);

        [$status] = $this->saveSettings(['ernestdefoe-calendar.event_discussions' => '1', 'ernestdefoe-calendar.event_discussion_tags' => '[1]']);
        $this->assertSame(204, $status, 'An open tag is fine');
    }

    #[Test]
    public function the_cover_is_the_first_picture_in_the_post()
    {
        $this->extension('flarum-markdown');
        $this->setting('ernestdefoe-calendar.event_discussions', '1');

        [, $body] = $this->create(['coverUrl' => 'https://example.com/cover(1).jpg', 'description' => 'Bring snacks.']);

        $post = Discussion::query()->find($body['data']['discussionId'])->firstPost;
        $this->assertStringStartsWith('![](https://example.com/cover%281%29.jpg)', $post->content);
        $this->assertMatchesRegularExpression('/^<r><p><IMG [^>]*src="https:\/\/example\.com\/cover%281%29\.jpg"/', $post->getParsedContentAttribute());
    }

    #[Test]
    public function the_thread_carries_the_configured_tags()
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');

        [, $body] = $this->create();

        $discussion = Discussion::query()->find($body['data']['discussionId']);
        $this->assertSame([1], $discussion->tags()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    #[Test]
    public function a_thread_the_forum_refuses_never_loses_the_event()
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        // Tags are on and the admin has chosen none.
        $this->setting('ernestdefoe-calendar.event_discussion_tags', '[]');

        [$status, $body] = $this->create();

        $this->assertSame(201, $status, 'The event is saved');
        $this->assertNull($body['data']['discussionId']);
        $this->assertSame(0, Discussion::query()->count());

        // Starting it by hand says what is missing.
        [$status, $error] = $this->json('POST', '/api/calendar/events/'.$body['data']['id'].'/discussion', 3);
        $this->assertSame(422, $status);
        $this->assertSame('/data/attributes/discussion', $error['errors'][0]['source']['pointer']);
    }

    #[Test]
    public function renaming_the_event_renames_its_thread()
    {
        $this->setting('ernestdefoe-calendar.event_discussions', '1');
        [, $body] = $this->create();

        [$status] = $this->json('PATCH', '/api/calendar/events/'.$body['data']['id'], 3, ['title' => 'Launch party (moved)']);

        $this->assertSame(200, $status);
        $this->assertSame('Launch party (moved)', Discussion::query()->find($body['data']['discussionId'])->title);
    }

    #[Test]
    public function an_older_event_gets_its_thread_on_request_once()
    {
        [$status, $body] = $this->json('POST', '/api/calendar/events/1/discussion', 3);

        $this->assertSame(200, $status);
        $id = $body['data']['discussionId'];
        $this->assertSame('Made before threads', Discussion::query()->find($id)->title);

        [$status, $body] = $this->json('POST', '/api/calendar/events/1/discussion', 3);
        $this->assertSame(200, $status);
        $this->assertSame($id, $body['data']['discussionId'], 'A second request starts no second thread');
        $this->assertSame(1, Discussion::query()->count());
    }

    #[Test]
    public function only_the_organiser_or_a_manager_can_start_it()
    {
        [$status] = $this->json('POST', '/api/calendar/events/1/discussion', 4);
        $this->assertSame(403, $status);

        [$status] = $this->json('POST', '/api/calendar/events/1/discussion', 2);
        $this->assertSame(403, $status);

        $this->assertSame(0, Discussion::query()->count());
    }

    #[Test]
    public function a_draft_never_gets_a_public_thread()
    {
        [$status] = $this->json('POST', '/api/calendar/events/2/discussion', 3);

        $this->assertSame(404, $status);
        $this->assertSame(0, Discussion::query()->count());
    }

    /** A message as the forum renders it: the raw key on Flarum 2.0 (no strings loaded in tests), the English sentence on 2.x (default-language fallback). */
    private function trans(string $key, array $params = []): string
    {
        return $this->app()->getContainer()->make('translator')->trans('ernestdefoe-calendar.api.'.$key, $params);
    }
}
