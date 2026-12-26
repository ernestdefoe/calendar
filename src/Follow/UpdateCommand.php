<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use Carbon\Carbon;
use Flarum\Console\AbstractCommand;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;

/** `php flarum calendar:follow`, every minute from the scheduler: updates the followed calendars that are due. */
class UpdateCommand extends AbstractCommand
{
    /** In one run; the others are due in the next. */
    private const AT_ONCE = 20;

    public function __construct(private Queue $queue, private ConnectionInterface $db)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('calendar:follow')->setDescription('Update the followed calendars that are due');
    }

    protected function fire(): int
    {
        // Between updating the extension and running its migrations.
        if (! $this->db->getSchemaBuilder()->hasTable('calendar_followed')) { // standards-ok: a console command, never a request
            return 0;
        }

        $now = Carbon::now();
        $due = FollowedCalendar::query()
            ->where('is_enabled', true)
            ->where('next_at', '<=', $now)
            ->orderBy('next_at')
            ->limit(self::AT_ONCE)
            ->pluck('id');

        // Not due again while they wait in a busy queue.
        FollowedCalendar::query()->whereIn('id', $due)->update(['next_at' => $now->copy()->addMinutes(10)]);

        foreach ($due as $id) {
            $this->queue->push(new UpdateJob((int) $id));
        }

        return 0;
    }
}
