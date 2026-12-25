<?php

namespace ErnestDefoe\Calendar\Api\Controller;

use ErnestDefoe\Calendar\Activity\ActivityRepository;
use ErnestDefoe\Calendar\BasicUser;
use ErnestDefoe\Calendar\SettingIds;
use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/calendar/pulse.
 *
 * The forum-wide heartbeat: a daily activity series for the pulse widget plus a
 * "most active" leaderboard. Query params: `days` (series length, 14–365),
 * `leaderDays` (leaderboard window), `limit` (leaderboard size).
 */
class PulseController implements RequestHandlerInterface
{
    /** Seconds a computed pulse is served from the cache. */
    public const TTL = 600;

    public function __construct(protected ActivityRepository $activity, protected Repository $cache, protected SettingsRepositoryInterface $settings, protected BasicUser $basicUser)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // A forum guests can't view keeps its calendar from them too.
        $actor = RequestUtil::getActor($request);
        $actor->assertCan('viewForum');
        $actor->assertCan('calendar.viewPulse');

        $qp = $request->getQueryParams();
        $days = max(14, min(365, (int) ($qp['days'] ?? 120)));
        $leaderDays = max(1, min(365, (int) ($qp['leaderDays'] ?? 30)));
        $limit = max(1, min(25, (int) ($qp['limit'] ?? 10)));

        /*
         * 🚨 Cached. The pulse widget sits on the index sidebar by default,
         * so this ran two aggregate scans over up to a year of the posts
         * table for every visitor on every index view. The answer is the
         * same for everyone (aggregate counts of public comments) and a
         * heartbeat ten minutes old is still a heartbeat.
         */
        $groups = (string) $this->settings->get('ernestdefoe-calendar.pulse_exclude_groups');
        $users = (string) $this->settings->get('ernestdefoe-calendar.pulse_exclude_users');

        // The exclusions are part of the key, so changing them in the admin
        // takes effect on the next request instead of after the TTL.
        $data = $this->cache->remember(
            "ernestdefoe-calendar.pulse.$days.$leaderDays.$limit.".md5($groups.'|'.$users),
            self::TTL,
            fn () => $this->compute($days, $leaderDays, $limit, $this->exclusions($groups, $users))
        );

        return new JsonResponse(['data' => $data]);
    }

    /**
     * The authors the admin left out of the pulse: groups by id, users by
     * username — resolved to ids here, inside the cached compute, so the
     * lookup runs once per TTL rather than on every request.
     */
    private function exclusions(string $groups, string $users): array
    {
        $groupIds = SettingIds::from($groups);

        // "@newsbot, rss-feed" — a leading @ is how members write a username.
        $names = array_values(array_filter(array_map(fn ($n) => ltrim(trim($n), '@'), explode(',', $users))));
        $userIds = $names ? User::query()->whereIn('username', $names)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];

        return ['groups' => $groupIds, 'users' => $userIds];
    }

    private function compute(int $days, int $leaderDays, int $limit, array $exclude): array
    {
        $daily = $this->activity->forumDaily($days, $exclude);

        $leaders = $this->activity->leaders($leaderDays, $limit, $exclude);
        $users = User::query()->whereIn('id', array_column($leaders, 'userId'))->get()->keyBy('id');

        $board = [];
        foreach ($leaders as $row) {
            $u = $users->get($row['userId']);
            if (! $u) {
                continue;
            }
            $board[] = ['userId' => (int) $u->id] + $this->basicUser->of($u) + ['count' => $row['count']];
        }

        return [
            'days' => (object) $daily,
            'total' => array_sum($daily),
            'max' => $daily ? max($daily) : 0,
            'leaders' => $board,
            'leaderDays' => $leaderDays,
        ];
    }
}
