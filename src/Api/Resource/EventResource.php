<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Api\Resource;

use ErnestDefoe\Calendar\Event;
use ErnestDefoe\Calendar\Options;
use ErnestDefoe\Calendar\Search\FulltextFilter;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context;

/**
 * `GET /api/calendar-events`: events as search results, for the forum's search
 * window and the calendar's own search field. Read-only; each event comes once,
 * with its next date, and opens through `/api/calendar/events/{id}?next=1`.
 *
 * @extends AbstractDatabaseResource<Event>
 */
class EventResource extends AbstractDatabaseResource
{
    /** Characters of a description shown around the word that matched. */
    private const EXCERPT = 120;

    public function __construct(private Options $options)
    {
    }

    public function type(): string
    {
        return 'calendar-events';
    }

    public function model(): string
    {
        return Event::class;
    }

    public function scope(Builder $query, Context $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->eagerLoad('category')
                ->paginate(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('title'),
            Schema\Str::make('start')
                ->get(fn (Event $event) => $event->nextDate()->start->toIso8601String()),
            Schema\Str::make('end')
                ->nullable()
                ->get(fn (Event $event) => $event->nextDate()->end?->toIso8601String()),
            Schema\Boolean::make('allDay')
                ->property('all_day'),
            Schema\Boolean::make('past')
                ->get(fn (Event $event) => $event->nextDate()->past),
            Schema\Boolean::make('recurring')
                ->get(fn (Event $event) => $event->isRecurring()),
            // Null while the admin has the location field switched off.
            Schema\Str::make('location')
                ->nullable(),
            Schema\Str::make('excerpt')
                ->nullable()
                ->get(fn (Event $event, Context $context) => $this->excerpt($event, $context)),
            Schema\Arr::make('category')
                ->nullable()
                ->get(fn (Event $event) => $event->category?->toPayload()),
        ];
    }

    /**
     * The words around the match, when it is in the description. Only while
     * descriptions are plain text: a formatted one can hold a spoiler or a
     * block for some members, which its raw text would give away.
     */
    private function excerpt(Event $event, Context $context): ?string
    {
        $query = $context->queryParam('filter')['q'] ?? null;
        if (! is_string($query) || $this->options->formatDescriptions()) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $event->description));

        foreach (FulltextFilter::words($query) as $word) {
            $at = mb_stripos($text, $word);
            if ($at !== false) {
                $from = max(0, $at - 40);

                return ($from ? '…' : '').trim(mb_substr($text, $from, self::EXCERPT)).($from + self::EXCERPT < mb_strlen($text) ? '…' : '');
            }
        }

        return null;
    }
}
