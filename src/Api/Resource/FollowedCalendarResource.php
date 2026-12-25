<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Api\Resource;

use ErnestDefoe\Calendar\Follow\Address;
use ErnestDefoe\Calendar\Follow\CannotFollow;
use ErnestDefoe\Calendar\Follow\FollowedCalendar;
use ErnestDefoe\Calendar\Follow\UpdateJob;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Queue\SyncQueue;
use Tobyz\JsonApiServer\Context;

/**
 * `/api/followed-calendars`: the calendars of other sites the forum follows.
 * For admins only, all of it: an address can be a secret one.
 *
 * @extends AbstractDatabaseResource<FollowedCalendar>
 */
class FollowedCalendarResource extends AbstractDatabaseResource
{
    public function __construct(private Address $address, private Queue $queue, private TranslatorInterface $translator)
    {
    }

    public function type(): string
    {
        return 'followed-calendars';
    }

    public function model(): string
    {
        return FollowedCalendar::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->authenticated()->admin(),
            Endpoint\Create::make()->authenticated()->admin(),
            Endpoint\Update::make()->authenticated()->admin(),
            Endpoint\Delete::make()->authenticated()->admin(),
            Endpoint\Endpoint::make('refresh')
                ->route('POST', '/{id}/refresh')
                ->authenticated()
                ->admin()
                ->action(function (Context $context) {
                    /** @var FollowedCalendar $calendar */
                    $calendar = $context->model;
                    $calendar->askForUpdate();
                    $calendar->save();
                    $this->updateSoon($calendar);

                    return $calendar;
                }),
        ];
    }

    public function fields(): array
    {
        $number = fn (string $name, string $column) => Schema\Integer::make($name)->property($column);
        $time = fn (string $name, string $column) => Schema\DateTime::make($name)->property($column)->nullable();

        return [
            Schema\Str::make('name')
                ->requiredOnCreate()
                ->rule('filled')
                ->maxLength(100)
                ->writable(),
            Schema\Str::make('url')
                ->requiredOnCreate()
                ->maxLength(Address::LONGEST)
                ->writable()
                ->rule(fn () => function (string $attribute, mixed $value, callable $fail) {
                    // Only how it's written. Whether it can be reached is found
                    // out in the queue, so nobody waits for another site here.
                    try {
                        $this->address->clean((string) $value);
                    } catch (CannotFollow) {
                        $fail($this->translator->trans('ernestdefoe-calendar.api.follow_address'));
                    }
                })
                ->set(fn (FollowedCalendar $calendar, string $value) => $calendar->changeUrl($this->address->clean($value))),
            Schema\Str::make('color')
                ->regex('/^#[0-9a-fA-F]{6}$/')
                ->writable(),
            Schema\Boolean::make('isEnabled')
                ->property('is_enabled')
                ->writable()
                ->set(function (FollowedCalendar $calendar, bool $value) {
                    if ($value && ! $calendar->is_enabled) {
                        $calendar->askForUpdate();
                    }
                    $calendar->is_enabled = $value;
                }),
            Schema\Str::make('state')
                ->get(fn (FollowedCalendar $calendar) => $calendar->state()),
            Schema\Str::make('error')->nullable(),
            $number('eventCount', 'event_count'),
            $number('skippedCount', 'skipped_count'),
            $time('updatedAt', 'updated_at'),
            $time('triedAt', 'tried_at'),
            $time('nextAt', 'next_at'),
        ];
    }

    public function creating(object $model, Context $context): ?object
    {
        // Here, because Flarum's models start without defaults of their own.
        $model->color ??= '#1098ad';
        $model->is_enabled ??= true;
        $model->event_count = $model->skipped_count = $model->failures = 0;
        $model->askForUpdate();

        return $model;
    }

    public function created(object $model, Context $context): ?object
    {
        $this->updateSoon($model);

        return $model;
    }

    /** Not left to the foreign key alone: SQLite may not follow it. */
    public function deleting(object $model, Context $context): void
    {
        $model->events()->delete();
    }

    /**
     * A real queue begins right away. Without one a job runs inside the request
     * that adds it, so then it is left to the scheduler, within a minute.
     */
    private function updateSoon(FollowedCalendar $calendar): void
    {
        if ($calendar->is_enabled && ! $this->queue instanceof SyncQueue) {
            $this->queue->push(new UpdateJob((int) $calendar->id));
        }
    }
}
