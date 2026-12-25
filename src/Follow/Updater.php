<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/** Brings one followed calendar up to date. When that fails, the copy there is stays. */
class Updater
{
    /** Minutes until the next look; after failures twice as long each time, up to a day. */
    public const EVERY = 60;

    public const LONGEST_WAIT = 1440;

    /** Minutes between two tries nobody asked for. */
    private const PAUSE = 5;

    /** Days a file counts as read. Then it is read again even if unchanged, so its repeating events go on. */
    private const READ_FOR = 7;

    public function __construct(
        private Download $download,
        private Repository $cache,
        private ConnectionInterface $db,
        private LoggerInterface $log,
    ) {
    }

    public function update(int $id): void
    {
        // Longer than an update can take; two at once would do the work twice.
        $lock = $this->cache->getStore() instanceof \Illuminate\Contracts\Cache\LockProvider
            ? $this->cache->getStore()->lock('ernestdefoe-calendar.follow.'.$id, 120)
            : null;

        if ($lock && ! $lock->get()) {
            return;
        }

        try {
            $calendar = FollowedCalendar::query()->where('is_enabled', true)->find($id);
            if ($calendar && ! $this->isDone($calendar)) {
                $this->run($calendar);
            }
        } finally {
            $lock?->release();
            // Asked for again while this one ran: its own job found the lock
            // taken, so it is due now, not whenever the scheduler had put it.
            FollowedCalendar::query()->whereKey($id)->where('is_waiting', true)->where('next_at', '>', Carbon::now())
                ->update(['next_at' => Carbon::now()]);
        }
    }

    /** Tried moments ago: jobs that piled up while no worker ran would each fetch it again. */
    private function isDone(FollowedCalendar $calendar): bool
    {
        return ! $calendar->is_waiting && $calendar->tried_at?->gt(Carbon::now()->subMinutes(self::PAUSE));
    }

    private function run(FollowedCalendar $calendar): void
    {
        // Written down as failed first: if the process is stopped halfway, that
        // is what it says, and it isn't tried again right away.
        $failures = $calendar->failures + 1;
        $isOurs = $this->finish($calendar, [
            'is_waiting' => false,
            'tried_at' => Carbon::now(),
            'failures' => $failures,
            'error' => FollowedCalendar::STOPPED,
            'next_at' => Carbon::now()->addMinutes(self::wait($failures)),
        ]);
        if (! $isOurs) {
            return;
        }

        try {
            $result = $this->fetch($calendar);
        } catch (CannotFollow $e) {
            $this->finish($calendar, ['error' => $e->getMessage()]);

            return;
        } catch (Throwable $e) {
            $this->log->error('[calendar] Followed calendar '.$calendar->id.' could not be updated: '.$e::class.' in '.basename($e->getFile()).':'.$e->getLine());
            $this->finish($calendar, ['error' => CannotFollow::UNEXPECTED]);

            return;
        }

        $this->finish($calendar, $result + [
            'error' => null,
            'failures' => 0,
            'updated_at' => Carbon::now(),
        ]);

        // Unless an admin has asked for another update since this one began.
        FollowedCalendar::query()->whereKey($calendar->id)->where('is_waiting', false)
            ->update(['next_at' => Carbon::now()->addMinutes(self::EVERY)]);
    }

    /**
     * Writes that down, unless an admin has meanwhile removed the calendar or
     * given it another address: then nothing about this one matters.
     *
     * @param array<string, mixed> $values
     */
    private function finish(FollowedCalendar $calendar, array $values): bool
    {
        return (bool) FollowedCalendar::query()->whereKey($calendar->id)->where('url', $calendar->url)->update($values);
    }

    /** Minutes to wait after so many failures in a row: 1 hour, 2, 4, 8, 16, a day. */
    public static function wait(int $failures): int
    {
        return min(self::LONGEST_WAIT, self::EVERY * 2 ** min(10, max(0, $failures - 1)));
    }

    /**
     * @return array<string, mixed> what to keep about the calendar
     *
     * @throws CannotFollow
     */
    private function fetch(FollowedCalendar $calendar): array
    {
        $isRead = $calendar->read_at?->gt(Carbon::now()->subDays(self::READ_FOR)) ?? false;
        $answer = $this->download->get($calendar->url, $isRead ? $calendar->etag : null, $isRead ? $calendar->last_modified : null);

        if ($answer->body === null) {
            return [];
        }

        $kept = ['etag' => $answer->etag, 'last_modified' => $answer->lastModified, 'body_hash' => sha1($answer->body)];
        if ($isRead && $kept['body_hash'] === $calendar->body_hash) {
            return $kept;
        }

        $now = CarbonImmutable::now('UTC');
        $file = new CalendarFile($answer->body, $now->subYear(), $now->addYears(2));
        $this->store($calendar, $file->events);

        return $kept + ['read_at' => $now, 'event_count' => count($file->events), 'skipped_count' => $file->skipped];
    }

    /**
     * Only what is new or gone is written; a changed event is both.
     *
     * @param array<string, array<string, mixed>> $events by hash
     */
    private function store(FollowedCalendar $calendar, array $events): void
    {
        $this->db->transaction(function () use ($calendar, $events) {
            // Removed, or given another address, while its file was fetched.
            if (! FollowedCalendar::query()->whereKey($calendar->id)->where('url', $calendar->url)->exists()) {
                return;
            }

            $here = $calendar->events()->pluck('id', 'hash')->all();

            foreach (array_chunk(array_values(array_diff_key($here, $events)), 500) as $ids) {
                FollowedEvent::query()->whereIn('id', $ids)->delete();
            }
            foreach (array_chunk(array_diff_key($events, $here), 500, true) as $some) {
                FollowedEvent::query()->insert(array_map(
                    fn (string $hash, array $event) => $event + ['hash' => $hash, 'followed_id' => $calendar->id],
                    array_keys($some),
                    $some
                ));
            }
        });
    }
}
