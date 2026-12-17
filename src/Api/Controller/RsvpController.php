<?php

namespace ErnestDefoe\Calendar\Api\Controller;

use ErnestDefoe\Calendar\Attendees;
use ErnestDefoe\Calendar\Event;
use ErnestDefoe\Calendar\EventRsvp;
use ErnestDefoe\Calendar\Events\RsvpChanged;
use ErnestDefoe\Calendar\Options;
use Flarum\Http\RequestUtil;
use Flarum\User\Exception\PermissionDeniedException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST /api/calendar/events/{id}/rsvp  { data: { status: going|interested|none } }.
 *
 * Sets (or clears, with "none") the current user's RSVP and returns the fresh
 * counts + the user's status. Any registered user may RSVP to a visible event.
 */
class RsvpController implements RequestHandlerInterface
{
    public function __construct(private Dispatcher $events, private Attendees $attendees, private Options $options)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        // The admin can switch RSVP off for every event.
        if (! $this->options->rsvpEnabled()) {
            throw new PermissionDeniedException();
        }

        $id = (int) Arr::get($request->getAttributes(), 'routeParameters.id');
        // Only published events accept RSVPs — except the event's own author, who
        // may RSVP to their draft. Stops a registered user who guesses/brute-forces
        // a draft's integer ID from polluting its RSVP counts before publication.
        $event = Event::query()
            ->where(fn ($q) => $q->where('is_published', true)->orWhere('user_id', $actor->id))
            ->findOrFail($id);

        // A category can have its RSVP buttons switched off ("game releases").
        if ($event->category && ! $event->category->rsvp_enabled) {
            throw new PermissionDeniedException();
        }

        $status = (string) Arr::get((array) $request->getParsedBody(), 'data.status', '');

        $existing = EventRsvp::query()->where('event_id', $event->id)->where('user_id', $actor->id)->first();
        $before = $existing?->status;

        if ($status === 'none' || $status === '') {
            $existing?->delete();
            $mine = null;
        } elseif (in_array($status, [EventRsvp::GOING, EventRsvp::INTERESTED], true)) {
            // 🚨 Never construct with an attribute array. Flarum's AbstractModel
            // guards every attribute (core no longer unguards globally), so this
            // threw MassAssignmentException — a 500 on every first RSVP. The two
            // lines below already set both ids, so the array was redundant as
            // well as fatal.
            $rsvp = $existing ?: new EventRsvp();
            $rsvp->event_id = $event->id;
            $rsvp->user_id = $actor->id;
            $rsvp->status = $status;
            $rsvp->save();
            $mine = $status;
        } else {
            $mine = $existing?->status;
        }

        if ($mine !== $before) {
            $this->events->dispatch(new RsvpChanged($event, $actor, $mine));
        }

        $rows = EventRsvp::query()->where('event_id', $event->id)
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return new JsonResponse(['data' => [
            'going' => (int) ($rows[EventRsvp::GOING] ?? 0),
            'interested' => (int) ($rows[EventRsvp::INTERESTED] ?? 0),
            'mine' => $mine,
            'attendees' => $this->attendees->build((int) $event->id),
        ]]);
    }
}
