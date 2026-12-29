<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use ErnestDefoe\Calendar\Api\EventSerializer;
use ErnestDefoe\Calendar\BasicUser;
use ErnestDefoe\Calendar\Event;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Members on the calendar have the picture the user resource hands out, with and without
 * Gravatar. Member 2 has none, member 3 uploaded one.
 */
class GravatarTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @param list<string>|null $gravatar the settings to switch on, null without the extension */
    #[Test]
    #[DataProvider('forums')]
    public function pictures_are_the_ones_the_rest_of_the_forum_shows(?array $gravatar, ?string $address): void
    {
        $this->extension('ernestdefoe-calendar');
        if ($gravatar !== null) {
            $this->extension('ianm-gravatar');
            foreach ($gravatar as $setting) {
                $this->setting("ianm-gravatar.$setting", true);
            }
        }
        $this->prepareDatabase([User::class => [
            $this->normalUser(),
            ['id' => 3, 'username' => 'rival', 'email' => 'rival@machine.local', 'is_email_confirmed' => 1],
        ]]);
        $basicUser = $this->app()->getContainer()->make(BasicUser::class);
        User::query()->whereKey(2)->update(['avatar_url' => null]); // the test factory invents one
        User::query()->whereKey(3)->update(['avatar_url' => 'own.png']);

        foreach ([2, 3] as $id) {
            $user = User::query()->findOrFail($id);
            $response = $this->send($this->request('GET', "/api/users/$id", ['authenticatedAs' => 1]));
            $forum = json_decode((string) $response->getBody(), true)['data']['attributes']['avatarUrl'];
            if ($id === 2) {
                $address === null ? $this->assertNull($forum) : $this->assertStringContainsString($address, (string) $forum);
            }

            $this->assertSame($forum, $basicUser->of($user)['avatarUrl'], "member $id");
            $srcset = json_decode((string) $response->getBody(), true)['data']['attributes']['avatarSrcset'] ?? null;
            $this->assertSame($srcset, $basicUser->of($user)['avatarSrcset'], "sharper sizes, member $id");

            $event = (new Event())->forceFill(['id' => 1, 'title' => 'Meetup', 'start_at' => '2027-01-01 18:00:00', 'user_id' => $id])->setRelation('user', $user);
            $this->assertSame($forum, EventSerializer::serialize($event)['author']['avatarUrl'], "event author, member $id");
        }
    }

    /** @return array<string, array{list<string>|null, string|null}> */
    public static function forums(): array
    {
        $hash = 'gravatar.com/avatar/'.md5('normal@machine.local');

        return [
            'without Gravatar' => [null, null],
            'Gravatar as installed' => [[], $hash],
            'Gravatar instead of uploads' => [['replace-flarum-custom'], $hash],
            'Gravatar through the forum' => [['proxy'], '/api/users/2/gravatar.jpg'],
        ];
    }
}
