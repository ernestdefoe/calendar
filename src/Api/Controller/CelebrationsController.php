<?php

namespace ErnestDefoe\Calendar\Api\Controller;

use Carbon\Carbon;
use ErnestDefoe\Calendar\BasicUser;
use ErnestDefoe\Calendar\Birthdays;
use Flarum\Http\RequestUtil;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/calendar/celebrations.
 *
 * Today's member milestones: birthdays (month and day only — no age exposed)
 * and join-anniversaries (derived from the public joined_at). Social glue for
 * the celebrations widget.
 */
class CelebrationsController implements RequestHandlerInterface
{
    /** Seconds today's anniversaries are served from the cache. */
    public const TTL = 600;

    /** The most of each kind in one answer. */
    private const MAX = 40;

    public function __construct(protected Repository $cache, protected BasicUser $basicUser, protected Birthdays $birthdays)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // A forum guests can't view keeps its calendar from them too.
        $actor = RequestUtil::getActor($request);
        $actor->assertCan('viewForum');
        $actor->assertCan('calendar.viewCelebrations');

        $now = Carbon::now();

        /*
         * 🚨 Anniversaries are cached per day. The widget sits on the index
         * sidebar by default, and they match on MONTH() and DAY() of joined_at,
         * which no index can serve — a scan of the users table for every
         * visitor on every index view, to produce a list that is the same for
         * everyone all day. Birthdays are not: who sees them differs, and a
         * member can hide theirs at any moment.
         */
        $anniversaries = $this->cache->remember(
            'ernestdefoe-calendar.anniversaries.'.$now->toDateString(),
            self::TTL,
            fn () => $this->anniversaries($now)
        );
        $birthdays = array_map(
            fn (array $person) => $person + ['type' => 'birthday'],
            $this->birthdays->exactly($actor, $now->format('m-d'), self::MAX)
        );

        return new JsonResponse(['data' => [...$birthdays, ...$anniversaries]]);
    }

    /** @return list<array<string, mixed>> */
    private function anniversaries(Carbon $now): array
    {
        return User::query()
            ->whereNotNull('joined_at')
            ->whereMonth('joined_at', $now->month)
            ->whereDay('joined_at', $now->day)
            ->whereYear('joined_at', '<', $now->year)
            ->orderBy('username')
            ->limit(self::MAX)
            ->get()
            ->map(fn (User $u) => ['userId' => (int) $u->id] + $this->basicUser->of($u) + [
                'type' => 'anniversary',
                'years' => $now->year - $u->joined_at->year,
            ])
            ->values()->all();
    }
}
