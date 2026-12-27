<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** Members' birthdays on the calendar: whose, for whom, and on which day. */
class BirthdaysTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-suspend', 'ernestdefoe-calendar');
        $this->setting('ernestdefoe-calendar.calendar_birthdays', '1');

        $member = fn (int $id, string $name, ?string $day, array $more = []) => $more + ['id' => $id, 'username' => $name, 'email' => "$name@machine.local", 'is_email_confirmed' => 1, 'cal_birthday' => $day];
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                $member(3, 'ada', '06-10'),
                $member(4, 'ben', '06-12'),
                $member(5, 'cleo', '06-12'),
                $member(6, 'leap', '02-29'),
                $member(7, 'last', '02-28'),
                $member(8, 'suspended', '06-11', ['suspended_until' => Carbon::now()->addYear()]),
                $member(9, 'back', '06-14', ['suspended_until' => Carbon::now()->subYear()]),
                $member(10, 'unconfirmed', '06-11', ['is_email_confirmed' => 0]),
                $member(11, 'silent', null),
            ],
        ]);
    }

    private function get(string $path, array $query, ?int $actor = null): array
    {
        $response = $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : [])->withQueryParams($query));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    private function between(string $from, string $to, ?int $actor = null, string $category = ''): ?array
    {
        [$status, $body] = $this->get('/api/calendar/events', ['layers' => '1', 'from' => $from, 'to' => $to, 'category' => $category], $actor);
        $this->assertSame(200, $status);

        return $body['layers']['birthdays'];
    }

    #[Test]
    public function each_day_says_how_many_there_are_and_who_if_it_is_one()
    {
        $this->assertSame([
            ['date' => '2027-06-10', 'count' => 1, 'name' => 'ada'],
            ['date' => '2027-06-12', 'count' => 2, 'name' => null],
            ['date' => '2027-06-14', 'count' => 1, 'name' => 'back'],
        ], $this->between('2027-06-01T00:00:00Z', '2027-06-30T23:59:59Z'));

        [, $body] = $this->get('/api/calendar/birthdays', ['date' => '2027-06-12']);
        $this->assertSame(['ben', 'cleo'], array_column($body['data']['people'], 'username'));
        $this->assertFalse($body['data']['more']);
        $this->assertStringNotContainsString('06-12', json_encode($body));
    }

    #[Test]
    public function suspended_and_unconfirmed_members_stay_out()
    {
        [, $body] = $this->get('/api/calendar/birthdays', ['date' => '2027-06-11'], 1);

        $this->assertSame([], $body['data']['people']);
        $this->assertSame([], $this->between('2027-06-11T00:00:00Z', '2027-06-11T23:00:00Z', 1));
    }

    #[Test]
    public function february_29_is_the_28th_in_other_years()
    {
        $february = fn (int $year) => array_map(fn (array $d) => [$d['date'], $d['count']], $this->between("$year-02-20T00:00:00Z", "$year-03-05T00:00:00Z"));

        $this->assertSame([['2027-02-28', 2]], $february(2027));
        $this->assertSame([['2028-02-28', 1], ['2028-02-29', 1]], $february(2028));

        [, $body] = $this->get('/api/calendar/birthdays', ['date' => '2027-02-28']);
        $this->assertSame(['last', 'leap'], array_column($body['data']['people'], 'username'));
        [, $body] = $this->get('/api/calendar/birthdays', ['date' => '2028-02-28']);
        $this->assertSame(['last'], array_column($body['data']['people'], 'username'));
    }

    #[Test]
    public function over_a_year_only_the_first_month_has_them()
    {
        $this->assertSame(['2027-06-10', '2027-06-12', '2027-06-14'], array_column($this->between('2027-05-25T00:00:00Z', '2028-05-25T00:00:00Z'), 'date'));
        $this->assertSame([], $this->between('2027-04-01T00:00:00Z', '2028-04-01T00:00:00Z'));
    }

    #[Test]
    public function the_filter_can_show_only_them()
    {
        $this->assertCount(3, $this->between('2027-06-01T00:00:00Z', '2027-06-30T00:00:00Z', null, '~birthdays'));
        $this->assertSame([], $this->between('2027-06-01T00:00:00Z', '2027-06-30T00:00:00Z', null, 'raids'));
    }

    #[Test]
    public function without_the_permission_the_server_sends_none()
    {
        $this->database()->table('group_permission')->where('permission', 'calendar.viewCelebrations')->update(['group_id' => Group::MODERATOR_ID]);

        foreach ([null, 2] as $actor) {
            $this->assertNull($this->between('2027-06-01T00:00:00Z', '2027-06-30T00:00:00Z', $actor));
            [$status, $body] = $this->get('/api/calendar/birthdays', ['date' => '2027-06-12'], $actor);
            $this->assertContains($status, [401, 403]);
            $this->assertStringNotContainsString('cleo', json_encode($body));
        }

        $this->assertCount(3, $this->between('2027-06-01T00:00:00Z', '2027-06-30T00:00:00Z', 1));
    }

    #[Test]
    public function they_start_switched_off()
    {
        $this->setting('ernestdefoe-calendar.calendar_birthdays', '');

        $this->assertNull($this->between('2027-06-01T00:00:00Z', '2027-06-30T00:00:00Z', 1));
        $this->assertSame(403, $this->get('/api/calendar/birthdays', ['date' => '2027-06-12'], 1)[0]);
    }

    #[Test]
    public function the_number_of_queries_does_not_grow_with_members()
    {
        $count = function (): int {
            $db = $this->database();
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->between('2027-06-01T00:00:00Z', '2027-07-12T00:00:00Z');

            return count(array_filter($db->getQueryLog(), fn (array $q) => str_contains($q['query'], 'cal_birthday')));
        };

        $this->assertSame(1, $count());
        $this->database()->table('users')->insert(array_map(fn (int $i) => ['username' => "m$i", 'email' => "m$i@machine.local", 'password' => '', 'is_email_confirmed' => 1, 'cal_birthday' => sprintf('%02d-%02d', 6, 1 + $i % 30)], range(1, 300)));
        $this->assertSame(1, $count());
    }

    #[Test]
    public function the_feed_and_the_plain_list_do_not_have_them()
    {
        $this->assertStringNotContainsString('ada', (string) $this->send($this->request('GET', '/calendar/feed.ics'))->getBody());
        [, $body] = $this->get('/api/calendar/events', ['from' => '2027-06-01T00:00:00Z', 'to' => '2027-06-30T00:00:00Z'], 1);
        $this->assertSame(['data', 'categories'], array_keys($body));
    }

    #[Test]
    public function without_the_birthdays_extension_members_enter_theirs_here()
    {
        $this->assertStringNotContainsString('hideBirthdaysLink', (string) $this->send($this->request('GET', '/api'))->getBody());

        $change = fn (string $day) => $this->send($this->request('PATCH', '/api/users/2', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'users', 'id' => '2', 'attributes' => ['calendarBirthday' => $day]]],
        ]));
        $this->assertStringContainsString('"calendarBirthday":"06-20"', (string) $change('06-20')->getBody());
        $this->assertSame('normal', $this->between('2027-06-20T00:00:00Z', '2027-06-20T12:00:00Z')[0]['name']);
    }

    #[Test]
    public function todays_celebrations_leave_out_the_same_members_as_the_calendar()
    {
        Carbon::setTestNow('2027-06-11 09:00:00');
        $this->assertStringNotContainsString('"type":"birthday"', (string) $this->send($this->request('GET', '/api/calendar/celebrations', ['authenticatedAs' => 1]))->getBody());
        Carbon::setTestNow('2027-06-12 09:00:00');
        [, $body] = $this->get('/api/calendar/celebrations', []);
        Carbon::setTestNow();
        $this->assertSame(['ben', 'cleo'], array_column($body['data'], 'username'));
    }
}
