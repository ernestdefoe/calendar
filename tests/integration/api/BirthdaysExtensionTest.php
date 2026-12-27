<?php

namespace ErnestDefoe\Calendar\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Test;

/** With datlechin/flarum-birthdays (the real one) enabled, birthdays are that extension's: its field, its permission, each member's choice. */
class BirthdaysExtensionTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-suspend', 'datlechin-birthdays', 'ernestdefoe-calendar');
        $this->setting('ernestdefoe-calendar.calendar_birthdays', '1');
        // Another extension that keeps a member to itself.
        $this->extend((new Extend\ModelVisibility(User::class))
            ->scope(fn (User $actor, Builder $query) => $query->where('users.username', '!=', 'ghost'), 'viewCalendarBirthday'));

        $member = fn (int $id, string $name, ?string $born, array $more = []) => $more + ['id' => $id, 'username' => $name, 'email' => "$name@machine.local", 'is_email_confirmed' => 1, 'birthday' => $born, 'show_birthday' => 1, 'show_age' => 1];
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                $member(3, 'ada', '1987-06-10'),
                $member(4, 'ben', '1991-06-12'),
                $member(5, 'cleo', '1964-06-12'),
                $member(6, 'leap', '1996-02-29'),
                $member(7, 'last', '1975-02-28'),
                $member(8, 'suspended', '1982-06-11', ['suspended_until' => Carbon::now()->addYear()]),
                $member(9, 'unconfirmed', '1983-06-11', ['is_email_confirmed' => 0]),
                $member(10, 'hidden', '1984-06-11', ['show_birthday' => 0]),
                $member(11, 'ghost', '1985-06-11'),
                // Entered in Calendar's own field, before that extension came.
                $member(12, 'ours', null, ['cal_birthday' => '06-15']),
            ],
            'group_permission' => [['permission' => 'user.viewBirthday', 'group_id' => Group::MEMBER_ID]],
        ]);
        $this->app()->getContainer()->make(Repository::class)->flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{int, string} */
    private function raw(string $path, array $query = [], ?int $actor = 2): array
    {
        $response = $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : [])->withQueryParams($query));

        return [$response->getStatusCode(), (string) $response->getBody()];
    }

    private function between(string $from, string $to, ?int $actor = 2): ?array
    {
        [$status, $body] = $this->raw('/api/calendar/events', ['layers' => '1', 'from' => $from.'T00:00:00Z', 'to' => $to.'T12:00:00Z'], $actor);
        $this->assertSame(200, $status);

        return json_decode($body, true)['layers']['birthdays'];
    }

    private function on(string $date, ?int $actor = 2): array
    {
        return array_column(json_decode($this->raw('/api/calendar/birthdays', ['date' => $date], $actor)[1], true)['data']['people'], 'username');
    }

    /** Usernames in "Today's celebrations" with a birthday. */
    private function celebrated(string $today, ?int $actor = 2): array
    {
        Carbon::setTestNow($today.' 09:00:00');
        [$status, $body] = $this->raw('/api/calendar/celebrations', [], $actor);
        Carbon::setTestNow();
        $this->assertSame(200, $status);

        return array_values(array_column(array_filter(json_decode($body, true)['data'], fn (array $p) => $p['type'] === 'birthday'), 'username'));
    }

    private function change(int $user, array $attributes, ?int $actor = null): int
    {
        return $this->send($this->request('PATCH', "/api/users/$user", [
            'authenticatedAs' => $actor ?? $user,
            'json' => ['data' => ['type' => 'users', 'id' => (string) $user, 'attributes' => $attributes]],
        ]))->getStatusCode();
    }

    #[Test]
    public function the_calendar_and_the_celebrations_take_them_from_that_extension()
    {
        $this->assertSame([
            ['date' => '2027-06-10', 'count' => 1, 'name' => 'ada'],
            ['date' => '2027-06-12', 'count' => 2, 'name' => null],
        ], $this->between('2027-06-01', '2027-06-30'));
        $this->assertSame(['ben', 'cleo'], $this->on('2027-06-12'));
        $this->assertSame(['ben', 'cleo'], $this->celebrated('2027-06-12'));
        $this->assertSame([], $this->celebrated('2027-06-15'));
    }

    #[Test]
    public function hidden_suspended_unconfirmed_and_kept_back_members_stay_out_even_for_an_admin()
    {
        foreach ([1, 2] as $actor) {
            $this->assertSame([], $this->between('2027-06-11', '2027-06-11', $actor));
            $this->assertSame([], $this->on('2027-06-11', $actor));
            $this->assertSame([], $this->celebrated('2027-06-11', $actor));
        }
    }

    #[Test]
    public function without_that_extensions_permission_there_are_none()
    {
        // Granted to members only, so guests are without it.
        $this->assertNull($this->between('2027-06-01', '2027-06-30', null));
        $this->assertContains($this->raw('/api/calendar/birthdays', ['date' => '2027-06-12'], null)[0], [401, 403]);
        $this->assertSame([], $this->celebrated('2027-06-12', null));

        $this->database()->table('group_permission')->where('permission', 'user.viewBirthday')->delete();
        $this->assertNull($this->between('2027-06-01', '2027-06-30'));
        $this->assertSame(403, $this->raw('/api/calendar/birthdays', ['date' => '2027-06-12'])[0]);
        // Right after an admin's request, which must not leave a list behind for others.
        $this->assertSame(['ben', 'cleo'], $this->celebrated('2027-06-12', 1));
        $this->assertSame([], $this->celebrated('2027-06-12'));
    }

    #[Test]
    public function calendars_own_permission_is_asked_as_well()
    {
        $this->database()->table('group_permission')->where('permission', 'calendar.viewCelebrations')->update(['group_id' => Group::MODERATOR_ID]);

        $this->assertNull($this->between('2027-06-01', '2027-06-30'));
        foreach (['/api/calendar/birthdays', '/api/calendar/celebrations'] as $path) {
            $this->assertSame(403, $this->raw($path, ['date' => '2027-06-12'])[0]);
        }
    }

    #[Test]
    public function no_answer_has_a_year_or_an_age()
    {
        foreach ([1, 2] as $actor) {
            Carbon::setTestNow('2027-06-12 09:00:00');
            $answers = [
                $this->raw('/api/calendar/events', ['layers' => '1', 'from' => '2027-02-01T00:00:00Z', 'to' => '2027-03-05T00:00:00Z'], $actor)[1],
                $this->raw('/api/calendar/events', ['layers' => '1', 'from' => '2027-06-01T00:00:00Z', 'to' => '2027-06-30T00:00:00Z'], $actor)[1],
                $this->raw('/api/calendar/birthdays', ['date' => '2027-06-12'], $actor)[1],
                $this->raw('/api/calendar/celebrations', [], $actor)[1],
            ];
            Carbon::setTestNow();

            foreach (['ada', 'cleo'] as $name) {
                $this->assertStringContainsString($name, implode($answers));
            }
            $this->assertDoesNotMatchRegularExpression('/19\d\d|"age"|birth_?day"|show_?(birthday|age)/i', str_replace('"type":"birthday"', '', implode($answers)));
        }
    }

    #[Test]
    public function february_29_is_the_28th_in_other_years()
    {
        $february = fn (int $year) => array_map(fn (array $d) => [$d['date'], $d['count']], $this->between("$year-02-20", "$year-03-05"));

        $this->assertSame([['2027-02-28', 2]], $february(2027));
        $this->assertSame([['2028-02-28', 1], ['2028-02-29', 1]], $february(2028));
        $this->assertSame(['last', 'leap'], $this->on('2027-02-28'));
        $this->assertSame(['last'], $this->on('2028-02-28'));
    }

    #[Test]
    public function a_change_shows_right_away()
    {
        $this->assertSame(['ben', 'cleo'], $this->on('2027-06-12'));

        $this->assertSame(200, $this->change(5, ['showBirthday' => false]));
        $this->assertSame(['ben'], $this->on('2027-06-12'));
        $this->assertSame(['ben'], $this->celebrated('2027-06-12'));

        $this->assertSame(200, $this->change(4, ['birthday' => '1991-07-03']));
        $this->assertSame([], $this->on('2027-06-12'));
        $this->assertSame(['ben'], $this->on('2027-07-03'));

        $this->assertSame(200, $this->change(2, ['birthday' => '1990-06-12']));
        $this->assertSame(['normal'], $this->on('2027-06-12'));

        $this->assertSame(200, $this->change(2, ['birthday' => null]));
        $this->assertSame([], $this->on('2027-06-12'));
    }

    #[Test]
    public function calendars_own_field_is_neither_sent_nor_taken_and_keeps_what_it_has()
    {
        foreach ([1, 12] as $actor) {
            $this->assertStringNotContainsString('calendarBirthday', $this->raw('/api/users/12', [], $actor)[1]);
            $this->assertGreaterThanOrEqual(400, $this->change(12, ['calendarBirthday' => '01-02'], $actor));
        }
        $this->assertSame('06-15', $this->database()->table('users')->where('id', 12)->value('cal_birthday'));
    }

    #[Test]
    public function the_page_is_told_to_leave_the_link_out_only_if_the_admin_said_so()
    {
        $this->assertStringContainsString('"ernestdefoe-calendar.hideBirthdaysLink":false', $this->raw('/api')[1]);
    }

    #[Test]
    public function the_whole_table_is_read_once_however_many_look()
    {
        $scans = function (callable $ask): array {
            $db = $this->database();
            $db->flushQueryLog();
            $db->enableQueryLog();
            $ask();
            $all = array_filter($db->getQueryLog(), fn (array $q) => str_contains($q['query'], 'birthday'));

            // Everything but the reading of a month's list names the members it wants.
            return [count($all), count(array_filter($all, fn (array $q) => ! preg_match('/["`]id["`] in \(|0 = 1/', $q['query'])))];
        };

        // One moment for all of it: the list is kept for ten minutes.
        Carbon::setTestNow('2027-06-12 09:00:00');
        $june = fn () => $this->between('2027-05-31', '2027-07-11');
        $this->assertSame([2, 1], $scans($june));
        $this->assertSame([1, 0], $scans($june));

        $this->database()->table('users')->insert(array_map(fn (int $i) => ['username' => "m$i", 'email' => "m$i@machine.local", 'password' => '', 'is_email_confirmed' => 1, 'birthday' => sprintf('19%02d-06-%02d', 50 + $i % 50, 1 + $i % 30), 'show_birthday' => 1], range(1, 300)));
        $this->app()->getContainer()->make(Repository::class)->flush();
        $this->assertSame([2, 1], $scans($june));
        $this->assertSame([1, 0], $scans($june));
        $this->assertSame([1, 0], $scans(fn () => $this->raw('/api/calendar/celebrations')));
        $this->assertSame(303, array_sum(array_column($june(), 'count')));
    }
}
