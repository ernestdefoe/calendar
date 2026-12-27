import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import IndexPage from 'flarum/forum/components/IndexPage';
import PostsUserPage from 'flarum/forum/components/PostsUserPage';
import LinkButton from 'flarum/common/components/LinkButton';
import Button from 'flarum/common/components/Button';
import FieldSet from 'flarum/common/components/FieldSet';
import UpcomingEvents from './components/UpcomingEvents';
import ActivityHeatmap from './components/ActivityHeatmap';
import PulseWidget from './components/PulseWidget';
import OnThisDayWidget from './components/OnThisDayWidget';
import CelebrationsWidget from './components/CelebrationsWidget';
import BirthdayField from './components/BirthdayField';
import { registerIntegrations } from './integrations';
import registerFofWidget, { hasFofWidgets } from '../common/registerFofWidget';
import { peek } from '../common/widgetData';
import { birthdaysExtension } from '../common/birthdays';
import { startCountdowns } from './countdowns';
import registerSearch from './search';

declare const m: any;

export { default as extend } from './extend';

/**
 * Forum entry point.
 *  - Adds a nav link (the /calendar route is in extend.ts).
 *  - On stock Flarum, mounts the "Upcoming events" widget in the index sidebar
 *    (no theme required). Bespoke / Page Builder get a proper widget/block via
 *    registerIntegrations().
 */
app.initializers.add('ernestdefoe/calendar', () => {
  // Nav link sits with "All Discussions" in the sidebar navigation (Flarum 2
  // exposes these via navItems, not items — items is the New Discussion button +
  // the nav dropdown itself). Admins can hide it — the widgets link to /calendar
  // too, so some forums prefer an uncluttered nav.
  extend(IndexSidebar.prototype, 'navItems', function (items: any) {
    if (app.forum.attribute('ernestdefoe-calendar.hideNavLink')) return;
    items.add(
      'calendar',
      LinkButton.component({ href: app.route('calendar'), icon: 'fas fa-calendar-days' }, app.translator.trans('ernestdefoe-calendar.forum.nav')),
      5
    );
  });

  /*
   * On the calendar page, "Add event" can take the top of the sidebar in
   * place of "Start a Discussion", as Byobu does on private discussions. It
   * keeps core's App-primaryControl, so on a phone it is the header's button.
   * The page passes `calendarAddEvent` to its sidebar; elsewhere it's absent.
   */
  extend(IndexSidebar.prototype, 'items', function (this: any, items: any) {
    const open = this.attrs?.calendarAddEvent;
    if (!open || !items.has('newDiscussion')) return;

    items.setContent(
      'newDiscussion',
      Button.component(
        {
          icon: 'fas fa-calendar-plus',
          className: 'Button Button--primary IndexPage-newDiscussion CalendarPage-sidebarAdd',
          itemClassName: 'App-primaryControl',
          'aria-label': app.translator.trans('ernestdefoe-calendar.forum.add_event'),
          onclick: open,
        },
        app.translator.trans('ernestdefoe-calendar.forum.add_event')
      )
    );
  });

  // With fof/forum-widgets-core enabled, every calendar widget is a managed
  // widget (registered below) — the admin places each one there, so the
  // hardcoded sidebar mounts step aside to avoid showing anything twice.
  const hasWidgetCore = hasFofWidgets();

  // Stock-theme widgets, each its own sidebar block below the navigation.
  extend(IndexSidebar.prototype, 'items', function (items: any) {
    /*
     * 🚨 The INDEX only, and that is not an optimisation.
     *
     * Core renders this list as `<li>`s inside the navigation's own `<ul>`:
     *
     *     <nav class="IndexPage-nav sideNav"><ul>{items}</ul></nav>
     *
     * On the index, where that nav is a vertical column, a widget in there
     * happens to look like a block underneath it. `IndexSidebar` is reused by
     * other pages though — the Hashtags page is one — and those lay the same
     * `<ul>` out HORIZONTALLY. The widgets are then dragged into the nav row,
     * turning "Upcoming events" and the pulse chart into nav entries that
     * overflow the bar and force a horizontal scrollbar across the page.
     *
     * They are widgets, so they render where widgets render and nowhere else.
     * Anything wanting them on another page should use the FoF widget
     * registration below, where an admin places them deliberately.
     */
    if (!app.current || !app.current.matches(IndexPage) || hasWidgetCore) return;

    if (app.forum.attribute('ernestdefoe-calendar.showIndexWidget')) {
      const count = app.forum.attribute('ernestdefoe-calendar.indexWidgetCount') || 5;
      items.add('calendar-upcoming', m(UpcomingEvents, { count }), -10);
    }
    if (app.forum.attribute('ernestdefoe-calendar.showPulseWidget') && app.forum.attribute('canViewCalendarPulse')) {
      items.add('calendar-pulse', m(PulseWidget, { count: 5 }), -12);
    }
    if (app.forum.attribute('ernestdefoe-calendar.showCelebrationsWidget') && app.forum.attribute('canViewCalendarCelebrations')) {
      items.add('calendar-celebrations', m(CelebrationsWidget), -13);
    }
    if (app.forum.attribute('ernestdefoe-calendar.showMemoriesWidget') && app.forum.attribute('canViewCalendarMemories')) {
      items.add('calendar-memories', m(OnThisDayWidget, { count: 6 }), -14);
    }
  });

  // Self-service birthday picker in the account settings page (opt-in, MM-DD only).
  // SettingsPage is a lazily loaded chunk in Flarum 2, so it is extended by path:
  // its route component is an async loader with no prototype to extend.
  extend('flarum/forum/components/SettingsPage', 'settingsItems', function (items: any) {
    // Members enter it in one place: with that extension on, over there.
    if (birthdaysExtension()) return;

    items.add(
      'calendarBirthday',
      FieldSet.component({ className: 'Settings-calendarBirthday', label: app.translator.trans('ernestdefoe-calendar.forum.birthday_section') }, [
        m(BirthdayField),
      ]),
      5
    );
  });

  /*
   * A contribution heatmap + streaks at the top of every member's profile.
   *
   * 🚨 Stands down when ernestdefoe/cadence is drawing one, or a profile shows
   * TWO activity maps stacked on each other. Cadence is the dedicated one —
   * absolute scale, activity by kind, the reader's own timezone — and this one
   * stays for the forums that have only ever had Calendar.
   *
   * The check is deliberately narrow: Cadence being INSTALLED is not enough,
   * because its profile placement is a setting an admin can turn off. If it is
   * off, Calendar keeps drawing, and nobody ends up with no map at all.
   */
  override(PostsUserPage.prototype, 'content', function (this: any, original: any) {
    const cadenceIsDrawing =
      'ernestdefoe-cadence' in ((window as any).flarum?.extensions ?? {}) && app.forum.attribute<boolean>('cadenceShowOnProfile') !== false;

    const heatmap =
      this.user && !cadenceIsDrawing && app.forum.attribute('ernestdefoe-calendar.showProfileHeatmap') !== false
        ? m('.PostsUserPage-heatmap', m(ActivityHeatmap, { userId: this.user.id() }))
        : null;

    return [heatmap, original()];
  });

  // fof/forum-widgets-core (optional): register each widget as a managed
  // widget. Its modules live in the main bundle, so this is safe at init time.
  registerFofWidget(
    app,
    {
      calendarUpcoming: () => m(UpcomingEvents, { count: app.forum.attribute('ernestdefoe-calendar.indexWidgetCount') || 5 }),
      calendarPulse: () => m(PulseWidget, { count: 5 }),
      calendarCelebrations: () => m(CelebrationsWidget),
      calendarMemories: () => m(OnThisDayWidget, { count: 6 }),
    },
    {
      // Celebrations draws nothing on a day with nobody to celebrate; until the
      // day's answer is in, it shows its skeleton (and that is what asks).
      calendarCelebrations: () => {
        if (!app.forum.attribute('canViewCalendarCelebrations')) return false;
        const people = peek<unknown[]>('celebrations');
        return !(Array.isArray(people) && people.length === 0);
      },
      calendarPulse: () => !!app.forum.attribute('canViewCalendarPulse'),
      calendarMemories: () => !!app.forum.attribute('canViewCalendarMemories'),
    }
  );

  // An "Events" tab in the forum's search window.
  registerSearch();

  // Defer so sibling extensions (Bespoke / Page Builder) have run their own
  // initializers and created app.bespoke / app.pageBuilder before we register our
  // widgets into them — cross-extension initializer order isn't guaranteed, and a
  // macrotask runs after Flarum's synchronous boot completes.
  setTimeout(registerIntegrations, 0);

  // Turn [countdown=…] placeholders (and event-modal countdowns) into live timers.
  startCountdowns();
});

/*
 * The admin can leave the Birthdays extension's link out of the menu once the
 * calendar shows the birthdays. A list of its own, last of all: this has to
 * run after that extension added its link, whichever of the two loads first.
 */
app.initializers.add(
  'ernestdefoe/calendar-birthdays-link',
  () => {
    extend(IndexSidebar.prototype, 'navItems', function (items: any) {
      if (
        app.forum.attribute('ernestdefoe-calendar.hideBirthdaysLink') &&
        app.forum.attribute('ernestdefoe-calendar.calendarBirthdays') &&
        // Someone who gets none on the calendar keeps the way to that page.
        app.forum.attribute('canViewCalendarCelebrations') &&
        items.has('birthdays')
      ) {
        items.remove('birthdays');
      }
    });
  },
  -100
);

export { default as UpcomingEvents } from './components/UpcomingEvents';
