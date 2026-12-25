<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Who gets "On this day", "Today's celebrations" and members' birthdays. */
class WidgetPermissionsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-calendar');

        $then = Carbon::now()->subYears(4);
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'birthday', 'email' => 'birthday@machine.local', 'is_email_confirmed' => 1, 'cal_birthday' => Carbon::now()->format('m-d'), 'joined_at' => Carbon::now()],
            ],
            Discussion::class => [['id' => 1, 'title' => 'Years ago today', 'created_at' => $then, 'user_id' => 3, 'first_post_id' => 1, 'comment_count' => 7]],
            Post::class => [['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>Post</p></t>', 'created_at' => $then]],
        ]);
    }

    public static function widgets(): array
    {
        return [
            'on this day' => ['calendar.viewMemories', '/api/calendar/onthisday', 'canViewCalendarMemories', 'Years ago today'],
            'forum pulse' => ['calendar.viewPulse', '/api/calendar/pulse', 'canViewCalendarPulse', '"leaders":'],
            'celebrations' => ['calendar.viewCelebrations', '/api/calendar/celebrations', 'canViewCalendarCelebrations', '"birthday"'],
        ];
    }

    /** @return array{int, string, bool} status, body, and the forum attribute */
    private function ask(string $path, string $attribute, ?int $actor): array
    {
        $options = $actor ? ['authenticatedAs' => $actor] : [];
        $response = $this->send($this->request('GET', $path, $options));
        $forum = json_decode((string) $this->send($this->request('GET', '/api', $options))->getBody(), true);

        return [$response->getStatusCode(), (string) $response->getBody(), $forum['data']['attributes'][$attribute]];
    }

    #[Test]
    #[DataProvider('widgets')]
    public function everyone_has_it_until_an_admin_says_otherwise(string $permission, string $path, string $attribute, string $data)
    {
        foreach ([null, 2, 1] as $actor) {
            [$status, $body, $can] = $this->ask($path, $attribute, $actor);
            $this->assertSame(200, $status);
            $this->assertStringContainsString($data, $body);
            $this->assertTrue($can);
        }
    }

    #[Test]
    #[DataProvider('widgets')]
    public function without_the_permission_nothing_is_sent(string $permission, string $path, string $attribute, string $data)
    {
        $this->app();
        // Members only.
        $this->database()->table('group_permission')->where('permission', $permission)->update(['group_id' => 3]);

        [$status, $body, $can] = $this->ask($path, $attribute, null);
        $this->assertSame(403, $status);
        $this->assertSame(['errors'], array_keys(json_decode($body, true)));
        $this->assertFalse($can);

        [$status, $body, $can] = $this->ask($path, $attribute, 2);
        $this->assertSame(200, $status);
        $this->assertStringContainsString($data, $body);
        $this->assertTrue($can);
    }

    #[Test]
    #[DataProvider('widgets')]
    public function an_admin_can_keep_it_to_themselves(string $permission, string $path, string $attribute, string $data)
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', $permission)->delete();
        $this->assertSame(403, $this->ask($path, $attribute, 2)[0]);
        $this->assertSame(200, $this->ask($path, $attribute, 1)[0]);
    }

    #[Test]
    #[DataProvider('widgets')]
    public function they_are_separate(string $permission, string $path, string $attribute, string $data)
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', $permission)->delete();
        $other = array_values(array_filter(self::widgets(), fn (array $widget) => $widget[0] !== $permission))[0];

        $this->assertSame(200, $this->ask($other[1], $other[2], null)[0]);
    }

    #[Test]
    public function a_birthday_is_sent_only_to_its_owner_and_those_who_may_edit_them()
    {
        $this->prepareDatabase(['group_permission' => [['group_id' => 2, 'permission' => 'searchUsers']]]);

        foreach (['/api/users/3', '/api/users', '/api/discussions/1?include=user', '/api/posts?include=user'] as $path) {
            [$url, $query] = explode('?', $path) + [1 => ''];
            parse_str($query, $params);

            foreach ([null, 2] as $actor) {
                $body = (string) $this->send($this->request('GET', $url, $actor ? ['authenticatedAs' => $actor] : [])->withQueryParams($params))->getBody();
                $this->assertStringContainsString('"username":"birthday"', $body, $path);
                $this->assertStringNotContainsString('calendarBirthday":"'.Carbon::now()->format('m-d'), $body, $path);
            }
        }

        foreach ([3, 1] as $actor) {
            $body = (string) $this->send($this->request('GET', '/api/users/3', ['authenticatedAs' => $actor]))->getBody();
            $this->assertStringContainsString('"calendarBirthday":"'.Carbon::now()->format('m-d').'"', $body);
        }
    }
}
