# Calendar & Events for Flarum

[![License](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/ernestdefoe/calendar/blob/main/LICENSE)
[![Latest version](https://img.shields.io/github/v/tag/ernestdefoe/calendar?label=release)](https://github.com/ernestdefoe/calendar/releases)
[![Flarum](https://img.shields.io/badge/Flarum-%5E2.0-orange.svg)](https://flarum.org)

A full-featured, **free** calendar & events extension for **Flarum 2** — and an
**engagement engine** that makes your whole community feel alive. Events (month/
week/day/list, RSVPs, recurrence, iCal + Google Calendar) **plus** a GitHub-style
activity heatmap with streaks, a forum-pulse leaderboard, live countdowns in any
post, "on this day" memories, and member birthday/anniversary celebrations.

Everything works on the **default theme** and integrates natively with
[Bespoke](https://github.com/ernestdefoe/bespoke) and
[Page Builder](https://github.com/ernestdefoe/page-builder).

> Built to feel premium. Priced at free.

---

## ✨ Engagement engine (the reason to install even if you don't need a calendar)

- 🔥 **Activity heatmap + streaks** — every member profile gets a GitHub-style
  year-long contribution graph with current/longest **streaks**, totals, and
  earned **achievement badges**. The single best driver of daily return visits.
- 📈 **Forum Pulse** — a community-wide activity heatmap + "most active"
  leaderboard widget that shows, at a glance, that the place is buzzing.
- ⏳ **Live countdowns** — drop `[countdown=2026-12-31T23:59:59]New Year[/countdown]`
  into *any* post for a live ticking timer; upcoming events get one automatically.
- 🕰️ **On this day** — resurfaces the most-discussed threads from today's date in
  years past, reviving old conversations.
- 🎂 **Member celebrations** — opt-in **birthdays** (month/day only — never a year)
  and join-**anniversaries**, shown in a "today's celebrations" widget, and
  birthdays on the calendar itself if you switch that on.

Each appears on the default theme **and** as a Bespoke widget / Page Builder block,
with admin toggles for the index widgets.

## Calendar & events features

- 🗓️ **Month, Week, Day & list** views with quick prev / today / next navigation.
  Week/Day are true time grids with hour lines, a live "now" indicator, side-by-side
  overlapping events, and double-click-to-create at the clicked time slot.
- 📍 **Optional location** on every event. A web address (a Discord invite, a
  stream) links straight to it; anything else links to **Google Maps**, **Apple
  Maps** or **OpenStreetMap**, or shows as plain text — the admin's choice. Forums
  whose events all happen online can switch the field **off** entirely: it leaves
  the form and is hidden on event pages, widgets, threads and the `.ics` feed.
- 🔁 **Recurring events** (daily / weekly / monthly / yearly) via standard `RRULE`,
  expanded on the fly so each occurrence shows on the right day.
- ✅ **RSVP** — members mark themselves *Going* or *Interested*, with live counts.
- 🎨 **Categories with colours** — filter the calendar and give each event a
  coloured accent. Managed from a dedicated admin panel with a colour picker.
- 🖼️ **Cover image** per event — paste a URL, or **upload a file** directly when
  [FoF Upload](https://github.com/FriendsOfFlarum/upload) is installed (auto-detected;
  falls back to a URL field otherwise).
- 📅 **iCal export** — a subscribable `feed.ics` for the whole calendar plus a
  per-event `.ics` download (RFC 5545, proper escaping & folding).
- 📡 **Follow other calendars** — public holidays, sports fixtures, a weather
  forecast: paste the iCal address (`.ics` or `webcal://`) and its events show on
  yours, read-only, in a color of their own and marked with the calendar's name.
- 🟦 **Google Calendar** — "Add to Google Calendar" deep-links with title, time,
  description and location pre-filled.
- 💬 **Optional discussion thread** per event (hybrid model) so members can
  comment using Flarum's native discussion UI.
- 🧩 **Upcoming Events widget** — works standalone on the **default theme**, and
  registers as a first-class widget/block in **Bespoke** and **Page Builder**.
- 🌓 **Theme-aware** — every colour resolves through Flarum's own CSS variables,
  so it looks correct in light & dark and on custom themes out of the box.
- 🔎 **Search** — an "Events" tab in the forum's own search window, and a search
  field on the calendar. Finds events by title, description and place; upcoming
  ones first, and a repeating event once, on its next date.
- 🔐 **Permissions** — separate controls for creating events, managing all events,
  and seeing the Forum pulse, "On this day" and "Today's celebrations".

## Installation

```bash
composer require ernestdefoe/calendar
php flarum migrate
php flarum cache:clear
```

Then open **Admin → Calendar** to configure it.

## Updating

```bash
composer update ernestdefoe/calendar
php flarum migrate
php flarum cache:clear
```

## Configuration

**Admin → Calendar** gives you:

| Setting | What it does |
| --- | --- |
| **Default view** | Month, week, day or upcoming list when the calendar opens. |
| **Week starts on** | Sunday or Monday. |
| **Event location** | Where a location links: Google Maps (default), Apple Maps, OpenStreetMap, plain text, or **Off** to remove the field everywhere. A location that is a web address always links straight to it. |
| **Index widget** | Show an "Upcoming events" widget on the forum index. |
| **Widget count** | How many upcoming events the widget lists. |
| **Forum pulse exclusions** | Leave groups or named members (bots, feed importers) out of the pulse chart and leaderboard. |
| **On this day exclusions** | Never resurface discussions from chosen tags — e.g. read-only ones nobody can reply in. |
| **Link discussion** | Auto-create a discussion thread for each new event (for comments). |
| **Add event in the sidebar** | On the calendar page, "Add event" takes the top of the sidebar (and the phone header) in place of "Start a Discussion". Off by default. |
| **Subscribe, Google and .ics buttons** | Hide the "Subscribe (iCal feed)" button on the calendar page, and the "Add to Google Calendar" / "Download .ics" buttons on events. The feed keeps working. |
| **"Starts in" countdown** | Show or hide the countdown on upcoming events. |
| **RSVP buttons** | Turn RSVP off for every event; on, each category can still turn its own off. |
| **Format descriptions like posts** | Markdown, BBCode, links and media embeds in event descriptions, with your forum's own formatting. Off by default (plain text). |
| **Activity map on profiles** | Show or hide the activity heatmap on member profiles. |
| **Members' birthdays on the calendar** | In the month, week and day, and for the next month in the list. Off by default. See [Birthdays on the calendar](#birthdays-on-the-calendar). |
| **Hide the "Birthdays" link** | With the Birthdays extension: takes its link out of the menu. Its page stays at `/birthdays`. Off by default. |
| **Followed calendars** | Calendars of other sites whose events show on yours. See [Following other calendars](#following-other-calendars). |
| **Categories** | Add / rename / recolour / delete colour-coded categories. |

Five permissions are added under **Admin → Permissions**:

- **Create calendar events** — who can add events.
- **Manage all calendar events** — who can edit/delete events they don't own,
  and set an event's "Organized by" name (a club, or the member it's for when
  someone else posted it).
- **See "Forum pulse"**, **See "On this day"** and **See "Today's celebrations"** —
  who gets each of these, wherever it is placed. All start at Everyone. Without
  the permission the server doesn't send the data at all. "Today's celebrations"
  also decides who sees birthdays on the calendar. A member's birthday itself is only
  ever sent to that member and to people who may edit their account.

A fresh install lets Members create events (unless a group already has the
permission); managing stays with admins until you grant it. Updating a forum
that already runs Calendar never changes what it has set.

## Birthdays on the calendar

Switched on, the calendar shows the birthdays members entered in their settings,
to everyone with the **See "Today's celebrations"** permission. One birthday on a
day shows the member's name; more become one line ("12 birthdays") that opens the
list of names. There is never a year or an age: only the month and day are stored.
February 29 shows on the 28th in years without one.

Suspended members (with [flarum/suspend](https://github.com/flarum/suspend)) and
members who haven't confirmed their email address are left out. An extension that
hides members can leave out its own with
`(new Extend\ModelVisibility(User::class))->scope(…, 'viewCalendarBirthday')`.

### With the Birthdays extension

With [datlechin/flarum-birthdays](https://github.com/datlechin/flarum-birthdays) 3.0
or newer enabled, Calendar takes birthdays from it, on the calendar and in "Today's
celebrations":

- Only members who chose to show their birthday are included, and only for people who
  have that extension's **View birthdays** permission as well as **See "Today's
  celebrations"**. The extension starts without giving the first to anyone, so check it.
- Calendar never sends the year or the age, whatever the member shows on their profile.
- Calendar's own birthday field leaves the members' settings, so nobody enters it twice.
  What members entered there is kept, and is used again if the extension is disabled.

## Following other calendars

**Admin → Calendar → Followed calendars**: a name, the calendar's iCal address
and a color. The events show in the month, week, day and list, read-only and with
the calendar's name on them, and members can filter for one calendar. They have
no RSVP and no discussion, and stay out of the widgets, the search and your own
`feed.ics`.

- **Updates** run every hour, from the scheduler and the queue, so
  [Flarum's scheduler](https://docs.flarum.org/scheduler) has to be running.
  **Update now** asks for one right away. An unchanged calendar isn't downloaded
  again if its site supports that. When an update fails, the last copy stays, the
  settings page says why, and the next try waits longer each time, up to a day.
- **What is shown** is a year back and two years ahead, up to 3,000 dates per
  calendar. Repeating events, moved and canceled dates, whole days and time zones
  are worked out by [sabre/vobject](https://sabre.io/vobject/). Events marked
  private stay out, and what can't be read is counted on the settings page.
- **Safety.** Your server fetches these addresses, so it only takes `https` ones
  on the public internet. Every IP address of the site is checked, again at each
  redirect, and the connection goes to the address that was checked. A calendar
  may be 2 MB. Its text is stored as plain text, and only web links are kept.
  Only admins see the addresses.
- Removing a calendar removes its events.

## The Upcoming Events widget

Events already under way are listed under **Happening now** with the date they
end; multi-day events show their date span.

The widget is a self-contained component, so it shows up automatically wherever
your theme supports it:

- **Default theme** — appears in the index sidebar (toggle in admin).
- **FoF Widgets Core** — Upcoming events, Forum pulse, Today's celebrations and
  On this day are each a separate widget, placed independently in its widget manager.
  Each shows only once you drag it into a section and save (Today's celebrations
  only on a day with someone to celebrate).
- **Bespoke** — available in the widget tray as **Upcoming events**.
- **Page Builder** — available as an **Events** block.

## Calendar subscription (iCal)

Every calendar exposes a subscribable feed at:

```
https://your-forum.example/calendar/feed.ics
```

Paste that URL into Google Calendar (*Other calendars → From URL*), Apple
Calendar (*File → New Calendar Subscription*), or Outlook to keep events in sync.
Each event also has its own `.ics` download and an "Add to Google Calendar" link.

## Creating events from outside Flarum (REST API)

Every screen in the calendar is built on public HTTP endpoints under `/api`, so
anything that can talk to your forum can create events — a cron job, a Discord
bot, a game server, another site. There is no separate integration to install.

Authenticate the way you would with any Flarum endpoint: a
[master API key](https://docs.flarum.org/extend/api/) sent as
`Authorization: Token <key>; userId=<id>`. The acting user needs the
**Create calendar events** permission.

```bash
curl -X POST https://your-forum.example/api/calendar/events \
  -H 'Authorization: Token YOUR_API_KEY; userId=1' \
  -H 'Content-Type: application/json' \
  -d '{
        "data": {
          "attributes": {
            "title":    "Raid night",
            "start":    "2026-10-04T19:00:00Z",
            "end":      "2026-10-04T22:00:00Z",
            "allDay":   false,
            "timezone": "Europe/Berlin",
            "location": "Discord",
            "description": "Bring consumables."
          }
        }
      }'
```

`start` and `end` are ISO-8601 and are **stored in UTC** — send an offset (or a
trailing `Z`) rather than a bare local time, or the server has to guess. For an
**all-day** event send `allDay: true` with the date's UTC midnight
(`2026-10-04T00:00:00Z`); that is what keeps a birthday on the 4th for a reader in
Auckland as well as in Los Angeles. `timezone` is the *display* timezone and does
not change what is stored.

Only `title` and `start` are required. `location` is optional free text (up to
255 characters; a URL is fine and is linked directly). When the admin has set
**Event location** to *Off*, a `location` sent to the API is ignored and every
event is returned with `"location": null`.

The rest of the surface:

| Method   | Route                             | Purpose                          |
| -------- | --------------------------------- | -------------------------------- |
| `GET`    | `/api/calendar/events`            | List (accepts `from` / `to`; `layers=1` adds birthdays and followed calendars) |
| `GET`    | `/api/calendar/events/{id}`       | One event                        |
| `GET`    | `/api/calendar-events?filter[q]=` | Search (also `filter[category]`, `page[limit]`, `page[offset]`) |
| `POST`   | `/api/calendar/events`            | Create                           |
| `PATCH`  | `/api/calendar/events/{id}`       | Update                           |
| `DELETE` | `/api/calendar/events/{id}`       | Delete                           |
| `POST`   | `/api/calendar/events/{id}/rsvp`  | Set the actor's RSVP             |
| `GET`    | `/api/calendar/categories`        | List categories                  |
| `GET`    | `/api/calendar/birthdays?date=`   | The members whose birthday shows on that day |
| `GET` `POST` `PATCH` `DELETE` | `/api/followed-calendars` | Followed calendars, for admins (`POST …/{id}/refresh` updates one now) |

Requests take the JSON:API envelope (`{"data": {"attributes": {…}}}`); responses
come back as `{"data": {…}}` with the event flattened into one object — id, slug,
resolved category, author, RSVP counts and the export links — rather than as
JSON:API `included` relationships you have to stitch together.

A rejected save is a `422` carrying `errors[]` with a `source.pointer` per field,
the same shape Flarum uses everywhere else, so existing error handling works
unchanged.

## Search

Event search is a searcher on Flarum's own search system, with the default
(database) driver: full-text indexes on MySQL, MariaDB and PostgreSQL, and a
plain text match on SQLite and in CJK mode, as core does for discussions.
Another search driver (OpenSearch, Scout, …) keeps handling what it supports;
events stay on the database unless that driver registers a searcher for
`ErnestDefoe\Calendar\Event`.

Results are the events `Event::whereVisibleTo($actor)` returns, so an extension
that hides some events from some members does it with
`(new Extend\ModelVisibility(Event::class))->scope(…)`.

## How events are modelled

Events are their own records (title, time, location, recurrence, etc.). When
**Link discussion** is enabled, creating an event also spins up a normal Flarum
discussion linked to it, so comments, mentions, likes and notifications all work
exactly as members expect — no parallel comment system to learn.

## Compatibility

- Flarum `^2.0`
- PHP `^8.3`
- No required third-party extensions. Plays nicely with Bespoke & Page Builder
  when present, and degrades gracefully when they aren't.
- **Optional:** [FoF Upload](https://github.com/FriendsOfFlarum/upload) — enables
  drag-free file uploads for event cover images.

## Contributing

Issues and PRs welcome. To build the front-end locally:

```bash
cd js
npm install
npm run dev      # watch
npm run build    # production
```

## Support

- **Support forum:** [Calendar on ernestdefoe.online](https://ernestdefoe.online/d/39)
- **Flarum community:** [Calendar on discuss.flarum.org](https://discuss.flarum.org/d/39377-calendar)
- **Bug reports:** [GitHub issues](https://github.com/ernestdefoe/calendar/issues)

## License

[MIT](LICENSE) © ernestdefoe
