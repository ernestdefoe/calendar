<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

use ErnestDefoe\Calendar\Access\ScopeBirthdays;
use ErnestDefoe\Calendar\Access\ScopeEventVisibility;
use ErnestDefoe\Calendar\Access\ScopeSuspendedBirthdays;
use ErnestDefoe\Calendar\Api\Controller;
use ErnestDefoe\Calendar\Api\Resource\EventResource;
use ErnestDefoe\Calendar\Api\Resource\FollowedCalendarResource;
use ErnestDefoe\Calendar\Birthday;
use ErnestDefoe\Calendar\Event;
use ErnestDefoe\Calendar\Follow\UpdateCommand;
use ErnestDefoe\Calendar\Pictures;
use ErnestDefoe\Calendar\Search;
use Flarum\Api\Context;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\Extension\ExtensionManager;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\User\User;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Psr\Log\LoggerInterface;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // The calendar page and the event modals are their own chunks, loaded
        // only when opened; this publishes them.
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/calendar', 'calendar'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/resources/locale'),

    // ---- Read/write JSON API (custom controllers) ----
    (new Extend\Routes('api'))
        ->get('/calendar/events', 'calendar.events.list', Controller\ListEventsController::class)
        ->get('/calendar/events/{id}', 'calendar.events.show', Controller\ShowEventController::class)
        ->post('/calendar/events', 'calendar.events.create', Controller\CreateEventController::class)
        ->patch('/calendar/events/{id}', 'calendar.events.update', Controller\UpdateEventController::class)
        ->delete('/calendar/events/{id}', 'calendar.events.delete', Controller\DeleteEventController::class)
        ->post('/calendar/events/{id}/discussion', 'calendar.events.discussion', Controller\StartEventDiscussionController::class)
        ->post('/calendar/events/{id}/rsvp', 'calendar.events.rsvp', Controller\RsvpController::class)
        ->get('/calendar/categories', 'calendar.categories.list', Controller\ListCategoriesController::class)
        ->post('/calendar/categories', 'calendar.categories.create', Controller\SaveCategoryController::class)
        ->patch('/calendar/categories/{id}', 'calendar.categories.update', Controller\SaveCategoryController::class)
        ->delete('/calendar/categories/{id}', 'calendar.categories.delete', Controller\DeleteCategoryController::class)
        // ---- Engagement: activity heatmap / streaks / forum pulse ----
        ->get('/calendar/activity/{id}', 'calendar.activity.user', Controller\UserActivityController::class)
        ->get('/calendar/pulse', 'calendar.activity.pulse', Controller\PulseController::class)
        // ---- Engagement: on-this-day memories + member celebrations ----
        ->get('/calendar/onthisday', 'calendar.onthisday', Controller\OnThisDayController::class)
        ->get('/calendar/celebrations', 'calendar.celebrations', Controller\CelebrationsController::class)
        // The members behind a birthday line on the calendar.
        ->get('/calendar/birthdays', 'calendar.birthdays', Controller\BirthdaysController::class),

    // ---- Members' birthdays on the calendar: who is shown, and to whom ----
    (new Extend\ModelVisibility(User::class))
        ->scope(ScopeBirthdays::class, 'viewCalendarBirthday'),
    (new Extend\Conditional())
        // Members' pictures follow the Gravatar extension's settings.
        ->whenExtensionEnabled('ianm-gravatar', fn () => [new Pictures()])
        ->whenExtensionEnabled('flarum-suspend', fn () => [
            (new Extend\ModelVisibility(User::class))
                ->scope(ScopeSuspendedBirthdays::class, 'viewCalendarBirthday'),
        ]),

    // Where birthdays come from: Calendar's own field, or datlechin/flarum-birthdays
    // while it is enabled, whose "Birthdays" menu link can then be left out.
    (new Extend\ServiceProvider())
        ->register(Birthday\SourceServiceProvider::class),
    (new Extend\Conditional())
        ->whenExtensionEnabled('datlechin-birthdays', fn () => [
            (new Extend\ServiceProvider())
                ->register(Birthday\BirthdaysServiceProvider::class),
            (new Extend\Event())
                ->listen('eloquent.saved: '.User::class, Birthday\ReadMonthAgain::class),
            (new Extend\Settings())
                ->serializeToForum('ernestdefoe-calendar.hideBirthdaysLink', 'ernestdefoe-calendar.hide_birthdays_link', 'boolval'),
        ]),

    // ---- Followed calendars: .ics addresses of other sites, fetched by the
    // scheduler and the queue, never while someone waits for a page ----
    new Extend\ApiResource(FollowedCalendarResource::class),
    (new Extend\Console())
        ->command(UpdateCommand::class)
        ->schedule(UpdateCommand::class, function (ScheduledEvent $event): void {
            $event->everyMinute()->withoutOverlapping(15);
        }),

    // ---- Event search: GET /api/calendar-events, through Flarum's search ----
    (new Extend\ModelVisibility(Event::class))
        ->scope(ScopeEventVisibility::class),
    new Extend\ApiResource(EventResource::class),
    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(Event::class, Search\EventSearcher::class)
        ->setFulltext(Search\EventSearcher::class, Search\FulltextFilter::class)
        ->addFilter(Search\EventSearcher::class, Search\CategoryFilter::class),

    // ---- iCal export (served as text/calendar for direct download / subscription) ----
    (new Extend\Routes('forum'))
        ->get('/calendar/feed.ics', 'calendar.ical.feed', Controller\IcalFeedController::class)
        ->get('/calendar/events/{id}/ical', 'calendar.ical.event', Controller\IcalEventController::class),

    // ---- Expose settings + the create permission to the forum payload ----
    (new Extend\Settings())
        ->default('ernestdefoe-calendar.calendar_system', 'gregory')
        ->default('ernestdefoe-calendar.numerals', 'latn')
        ->default('ernestdefoe-calendar.second_calendar', 'none')
        ->default('ernestdefoe-calendar.calendar_birthdays', false)
        ->default('ernestdefoe-calendar.hide_birthdays_link', false)
        // The calendar system, numerals and second calendar of Calendar's own
        // dates; js/src/common/calendarSystem.ts checks each against its list
        // and what the browser can show.
        ->serializeToForum('ernestdefoe-calendar.calendarSystem', 'ernestdefoe-calendar.calendar_system', 'strval')
        ->serializeToForum('ernestdefoe-calendar.numerals', 'ernestdefoe-calendar.numerals', 'strval')
        ->serializeToForum('ernestdefoe-calendar.secondCalendar', 'ernestdefoe-calendar.second_calendar', 'strval')
        ->serializeToForum('ernestdefoe-calendar.calendarBirthdays', 'ernestdefoe-calendar.calendar_birthdays', 'boolval')
        ->serializeToForum('ernestdefoe-calendar.dateOrder', 'ernestdefoe-calendar.date_order', fn ($v) => in_array($v, ['dmy', 'mdy'], true) ? $v : 'auto')
        ->serializeToForum('ernestdefoe-calendar.locationMode', 'ernestdefoe-calendar.location_mode', fn ($v) => in_array($v, ['apple', 'osm', 'text', 'off'], true) ? $v : 'google')
        // Whether one account starts every event thread: the "Start a discussion"
        // button then depends on that account, not on the viewer.
        ->serializeToForum('ernestdefoe-calendar.postsAs', 'ernestdefoe-calendar.event_discussion_author', fn ($v) => trim((string) $v) !== '')
        ->serializeToForum('ernestdefoe-calendar.hideNavLink', 'ernestdefoe-calendar.hide_nav_link', fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.defaultView', 'ernestdefoe-calendar.default_view', fn ($v) => $v ?: 'month')
        ->serializeToForum('ernestdefoe-calendar.weekStartsOn', 'ernestdefoe-calendar.week_starts_on', fn ($v) => (int) ($v ?? 0))
        ->serializeToForum('ernestdefoe-calendar.showIndexWidget', 'ernestdefoe-calendar.show_index_widget', fn ($v) => (bool) $v)
        ->serializeToForum('ernestdefoe-calendar.indexWidgetCount', 'ernestdefoe-calendar.index_widget_count', fn ($v) => (int) ($v ?: 5))
        ->serializeToForum('ernestdefoe-calendar.showPulseWidget', 'ernestdefoe-calendar.show_pulse_widget', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showMemoriesWidget', 'ernestdefoe-calendar.show_memories_widget', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showCelebrationsWidget', 'ernestdefoe-calendar.show_celebrations_widget', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        // What the calendar page and the event window show. Each one that is
        // on by default reads an unset value as on, so a forum that never saved
        // it keeps the buttons it had.
        ->serializeToForum('ernestdefoe-calendar.sidebarAddEvent', 'ernestdefoe-calendar.sidebar_add_event', fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showSubscribe', 'ernestdefoe-calendar.show_subscribe', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showExport', 'ernestdefoe-calendar.show_export_buttons', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showCountdown', 'ernestdefoe-calendar.show_countdown', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.rsvpEnabled', 'ernestdefoe-calendar.rsvp_enabled', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.formatDescriptions', 'ernestdefoe-calendar.format_descriptions', fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN))
        ->serializeToForum('ernestdefoe-calendar.showProfileHeatmap', 'ernestdefoe-calendar.show_profile_heatmap', fn ($v) => $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOLEAN)),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(function () {
            // Resolve fof-upload availability ONCE here, in the fields builder
            // (request-time, not file-parse time) — keeps resolve() out of the
            // per-field ->get() closure while staying a process-cheap single call.
            $coverUploadsEnabled = false;

            try {
                $coverUploadsEnabled = resolve(ExtensionManager::class)->isEnabled('fof-upload');
            } catch (\Throwable $e) {
                try {
                    resolve(LoggerInterface::class)->debug('[calendar] fof-upload detection failed: '.$e->getMessage());
                } catch (\Throwable $ignored) {
                }
            }

            return [
                Schema\Boolean::make('canCreateEvent')
                    ->get(fn ($model, Context $context) => $context->getActor()->can('calendar.create')),
                Schema\Boolean::make('canManageCalendar')
                    ->get(fn ($model, Context $context) => $context->getActor()->can('calendar.manage')),
                // Who sees the Forum pulse, "On this day" and "Today's
                // celebrations"; their endpoints check the same permissions.
                Schema\Boolean::make('canViewCalendarPulse')
                    ->get(fn ($model, Context $context) => $context->getActor()->can('calendar.viewPulse')),
                Schema\Boolean::make('canViewCalendarMemories')
                    ->get(fn ($model, Context $context) => $context->getActor()->can('calendar.viewMemories')),
                Schema\Boolean::make('canViewCalendarCelebrations')
                    ->get(fn ($model, Context $context) => $context->getActor()->can('calendar.viewCelebrations')),
                // True when FoF Upload is installed + enabled AND the actor may upload,
                // so the event form can offer a real file picker for cover images
                // (it always falls back to a plain URL field otherwise).
                Schema\Boolean::make('calendarCoverUploads')
                    ->get(fn ($model, Context $context) => $coverUploadsEnabled && $context->getActor()->hasPermission('fof-upload.upload')),
            ];
        }),

    // "Post event discussions as" is checked when the settings are saved.
    // RSVPs and saved events are checked against FoF Badges triggers (the
    // listener does nothing without fof/badges).
    (new Extend\Event())
        ->listen(\Flarum\Settings\Event\Saving::class, \ErnestDefoe\Calendar\Listener\ValidateDiscussionAuthor::class)
        ->listen(\ErnestDefoe\Calendar\Events\RsvpChanged::class, \ErnestDefoe\Calendar\Badges\EvaluateCalendarBadges::class)
        ->listen(\ErnestDefoe\Calendar\Events\EventSaved::class, \ErnestDefoe\Calendar\Badges\EvaluateCalendarBadges::class),

    // Two FoF Badges metrics: events attended and events organized.
    (new Extend\ServiceProvider())
        ->register(\ErnestDefoe\Calendar\Badges\BadgesServiceProvider::class),

    // ---- The calendar system of event-thread dates: Calendar's settings, or
    // Astrolabe's (the forum-wide calendar) while it is enabled ----
    (new Extend\ServiceProvider())
        ->register(\ErnestDefoe\Calendar\Dates\SystemServiceProvider::class),
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-astrolabe', fn () => [
            (new Extend\ServiceProvider())
                ->register(\ErnestDefoe\Calendar\Dates\AstrolabeServiceProvider::class),
        ]),

    // ---- Opt-in birthday (MM-DD only) on the user resource; self-editable. ----
    // Sent only to its owner and to those who may edit that member: everyone
    // else learns of it on the day, from the celebrations, if they may see those.
    // While datlechin/flarum-birthdays is enabled members enter theirs there:
    // this field is neither sent nor taken then, and what it holds is kept.
    (new Extend\Conditional())
        ->whenExtensionDisabled('datlechin-birthdays', fn () => [
            (new Extend\ApiResource(UserResource::class))
                ->fields(fn () => [
                    Schema\Str::make('calendarBirthday')
                        ->nullable()
                        ->visible(fn (User $user, Context $context) => $context->getActor()->id === $user->id
                            || $context->getActor()->can('editUser', $user))
                        ->writable(fn (User $user, Context $context) => $context->getActor()->id === $user->id
                            || $context->getActor()->can('editUser', $user))
                        ->get(fn (User $user) => $user->getAttribute('cal_birthday'))
                        ->set(function (User $user, ?string $value) {
                            $value = is_string($value) ? trim($value) : '';
                            $user->setAttribute('cal_birthday', preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $value) ? $value : null);
                        }),
                ]),
        ]),

    // ---- Live countdowns: a [countdown] BBCode usable in any post ----
    // The formatter emits a placeholder span; countdowns.ts turns it into a live
    // ticking timer client-side. Server output is cached HTML, so the clock has
    // to run on the client. `[countdown=2026-12-31T23:59:59]New Year[/countdown]`.
    (new Extend\Formatter())
        ->configure(function ($config) {
            $config->BBCodes->addCustom(
                '[COUNTDOWN={TEXT1}]{TEXT2}[/COUNTDOWN]',
                '<span class="CalCountdown" data-deadline="{TEXT1}">{TEXT2}</span>'
            );
        }),

    // ---- Page Builder blocks (palette) ----
    // The JS render components are registered in integrations.ts. To appear in
    // Page Builder's editor palette a block also needs a server manifest entry,
    // added only while Page Builder is enabled.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-page-builder', fn () => [
            new \ErnestDefoe\PageBuilder\Extend\PageBuilderBlock(\ErnestDefoe\Calendar\PageBuilder\EventsBlock::class),
            new \ErnestDefoe\PageBuilder\Extend\PageBuilderBlock(\ErnestDefoe\Calendar\PageBuilder\PulseBlock::class),
            new \ErnestDefoe\PageBuilder\Extend\PageBuilderBlock(\ErnestDefoe\Calendar\PageBuilder\MemoriesBlock::class),
            new \ErnestDefoe\PageBuilder\Extend\PageBuilderBlock(\ErnestDefoe\Calendar\PageBuilder\CelebrationsBlock::class),
        ]),
];
