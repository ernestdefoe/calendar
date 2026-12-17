<?php

namespace ErnestDefoe\Calendar\Api\Controller;

use ErnestDefoe\Calendar\Api\EventInput;
use ErnestDefoe\Calendar\Api\EventSerializer;
use ErnestDefoe\Calendar\Event;
use ErnestDefoe\Calendar\EventDiscussion;
use ErnestDefoe\Calendar\Events\EventSaved;
use Flarum\Http\RequestUtil;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** POST /api/calendar/events — create an event (requires calendar.create). */
class CreateEventController implements RequestHandlerInterface
{
    public function __construct(private EventDiscussion $discussions, private Dispatcher $events, private EventInput $input)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();
        $actor->assertCan('calendar.create');

        $attrs = (array) Arr::get((array) $request->getParsedBody(), 'data.attributes', []);

        $event = new Event();
        $event->user_id = $actor->id;
        $this->input->apply($event, $attrs, true, $actor);

        // EventInput picks a unique slug with a check-then-insert; under
        // concurrency two requests can pass the check and collide on the unique
        // index. Retry with a fresh suffix instead of returning a 500.
        $baseSlug = $event->slug;
        for ($attempt = 0; ; $attempt++) {
            try {
                $event->save();
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
                $event->slug = $baseSlug.'-'.Str::lower(Str::random(5));
            }
        }

        // A draft's thread would show it to everyone before it is published.
        // (null on a fresh model: the column default is true.)
        if ($event->is_published !== false && $this->discussions->automatic()) {
            $this->discussions->startQuietly($event, $actor, $request);
        }

        $this->events->dispatch(new EventSaved($event, $actor));

        $event->load(['user', 'category']);

        return new JsonResponse(['data' => EventSerializer::serialize($event, $actor)], 201);
    }
}
