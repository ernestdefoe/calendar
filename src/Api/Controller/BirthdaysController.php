<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Api\Controller;

use Carbon\CarbonImmutable;
use ErnestDefoe\Calendar\Birthdays;
use ErnestDefoe\Calendar\Options;
use Flarum\Http\RequestUtil;
use Flarum\User\Exception\PermissionDeniedException;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** GET /api/calendar/birthdays?date=2026-12-25 — whose birthday the calendar shows on that day. */
class BirthdaysController implements RequestHandlerInterface
{
    public function __construct(private Birthdays $birthdays, private Options $options)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        // A forum guests can't view keeps its calendar from them too.
        $actor->assertCan('viewForum');
        $actor->assertCan('calendar.viewCelebrations');

        if (! $this->options->calendarBirthdays() || ! $this->birthdays->allowed($actor)) {
            throw new PermissionDeniedException();
        }

        $params = $request->getQueryParams();
        $date = (string) Arr::get($params, 'date', '');
        $day = preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC')
            : CarbonImmutable::now('UTC');

        return new JsonResponse(['data' => $this->birthdays->on($actor, $day, max(0, (int) Arr::get($params, 'offset', 0)))]);
    }
}
