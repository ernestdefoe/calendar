import app from 'flarum/forum/app';
import Modal, { IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import { rsvp, deleteEvent, showEvent, startDiscussion, abs, type CalEvent, type RsvpAttendee } from '../../common/api';
import { num, formatRangeWithSecond, eventDate } from '../../common/dates';
import Avatar from 'flarum/common/components/Avatar';
import { asUser } from '../../common/users';

// Official WoW class colors — used to tint attendee character names when the
// armory extension supplies them. Static reference data; harmless elsewhere.
const CLASS_COLORS: Record<string, string> = {
  'Death Knight': '#C41E3A',
  'Demon Hunter': '#A330C9',
  Druid: '#FF7C0A',
  Evoker: '#33937F',
  Hunter: '#AAD372',
  Mage: '#3FC7EB',
  Monk: '#00FF98',
  Paladin: '#F48CBA',
  Priest: '#FFFFFF',
  Rogue: '#FFF468',
  Shaman: '#0070DD',
  Warlock: '#8788EE',
  Warrior: '#C69B6D',
};

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

interface DetailAttrs extends IInternalModalAttrs {
  event: CalEvent;
  onchange?: () => void;
}

const MAPS: Record<string, string> = {
  google: 'https://www.google.com/maps/search/?api=1&query=',
  apple: 'https://maps.apple.com/?q=',
  osm: 'https://www.openstreetmap.org/search?query=',
};

/**
 * Where an event's location links to: a web address (a Discord invite, a
 * stream) opens directly; anything else goes to the admin's chosen map, or
 * nowhere when they picked plain text.
 */
function locationHref(location: string): string | null {
  if (/^https?:\/\/\S+$/i.test(location)) return location;
  const map = MAPS[app.forum.attribute<string>('ernestdefoe-calendar.locationMode')];

  return map ? map + encodeURIComponent(location) : null;
}

function locationLink(location: string) {
  const href = locationHref(location);

  return href ? m('a', { href, target: '_blank', rel: 'noopener noreferrer' }, location) : m('span', location);
}

/** Read view of an event: details, location→link, RSVP, export, edit/delete. */
export default class EventDetailModal extends Modal<DetailAttrs> {
  event!: CalEvent;
  busy = false;
  starting = false;
  // The show endpoint answered: until then a formatted description is unknown.
  detailLoaded = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.event = this.attrs.event;

    this.refresh();
  }

  /**
   * The grid passes a list-endpoint event, which omits the attendee roster and
   * the formatted description. Take just those from the show endpoint (keeping
   * the rest of the object intact so recurring occurrences keep their expanded
   * dates). Also run after an edit, whose answer has no formatted description.
   */
  refresh() {
    if (!this.event.id) {
      this.detailLoaded = true;
      return;
    }

    showEvent(this.event.id)
      .then((full) => {
        if (full && full.id === this.event.id && full.rsvp) {
          this.event.rsvp = full.rsvp;
          this.event.descriptionHtml = full.descriptionHtml ?? null;
        }
      })
      .catch(() => {})
      .finally(() => {
        this.detailLoaded = true;
        m.redraw();
      });
  }

  startThread() {
    this.starting = true;
    startDiscussion(this.event.id)
      .then((ev) => {
        this.event.discussionId = ev.discussionId;
        this.attrs.onchange?.();
      })
      .catch(() => {})
      .finally(() => {
        this.starting = false;
        m.redraw();
      });
  }

  className() {
    return 'CalendarEventModal CalendarEventDetail Modal--medium';
  }
  /**
   * The category pill sits above the title, in the modal header, the way a tag
   * is shown everywhere else in Flarum. Suggested by ClaudiusH with a mockup;
   * it used to be the first thing in the body, floating above the countdown
   * with nothing tying it to the event's name.
   */
  title() {
    return [this.badge(), this.event.title];
  }

  badge() {
    const cat = this.event.category;

    return cat ? m('span.CalendarBadge', { style: { background: cat.color } }, cat.name) : null;
  }

  /**
   * On a phone the title is the top bar: one line, which cuts off a long name.
   * The category goes under it there, and so does a name too long for the bar.
   */
  phoneHead() {
    const { title } = this.event;

    return m('.CalendarDetail-phoneHead', [this.badge(), title.length > 22 ? m('.CalendarDetail-phoneTitle', title) : null]);
  }

  content() {
    const ev = this.event;
    const cat = ev.category;
    // RSVP can be off for every event (admin), or for this event's category.
    const rsvpOn = app.forum.attribute('ernestdefoe-calendar.rsvpEnabled') !== false && cat?.rsvp !== false;
    // An event from a followed calendar isn't ours to hand on.
    const exportOn = !ev.calendar && app.forum.attribute('ernestdefoe-calendar.showExport') !== false;
    const countdownOn = app.forum.attribute('ernestdefoe-calendar.showCountdown') !== false;
    // A whole day begins at midnight where the reader is, not at the UTC midnight it is stored as.
    const starts = eventDate(ev, ev.start);
    const row = (icon: string, content: any) => (content ? m('.CalendarDetail-row', [m('i.icon.' + icon), m('span', content)]) : null);

    return m('.Modal-body.CalendarDetail', [
      this.phoneHead(),
      ev.coverUrl ? m('.CalendarDetail-cover', { style: { backgroundImage: `url("${ev.coverUrl.replace(/"/g, '%22')}")` } }) : null,

      // Live countdown for events that haven't started yet (the global ticker in
      // countdowns.ts animates any .CalCountdown[data-deadline] it finds).
      countdownOn && starts.getTime() > Date.now()
        ? m('.CalCountdown.CalCountdown--event', { 'data-deadline': starts.toISOString() }, t('starts_in'))
        : null,

      m('.CalendarDetail-meta', [
        row('fas fa-clock', formatRangeWithSecond(ev) + (ev.recurring ? ' · ' + t('repeat_' + freqWord(ev.rrule)) : '')),
        ev.location ? m('.CalendarDetail-row', [m('i.icon.fas.fa-location-dot'), locationLink(ev.location)]) : null,
        ev.url && (/^https?:\/\//i.test(ev.url) || (ev.url.startsWith('/') && !ev.url.startsWith('//')))
          ? m('.CalendarDetail-row', [m('i.icon.fas.fa-link'), m('a', { href: ev.url, target: '_blank', rel: 'noopener noreferrer' }, ev.url)])
          : null,
        ev.calendar ? row('fas fa-rss', t('from_calendar', { calendar: ev.calendar })) : null,
        ev.organizer || ev.author ? row('fas fa-user', t('organizer') + ' ' + (ev.organizer || ev.author!.displayName)) : null,
      ]),

      this.description(),

      // RSVP — unless the event's category has it off; a category can also
      // word the buttons its own way (then the lists use that wording too).
      rsvpOn
        ? [
            m('.CalendarRsvp', [
              rsvpButton(this, 'going', 'fas fa-check', cat?.goingLabel || t('rsvp_going'), ev.rsvp.going),
              rsvpButton(this, 'interested', 'far fa-star', cat?.interestedLabel || t('rsvp_interested'), ev.rsvp.interested),
            ]),
            // Who's coming — with main-character class/spec/ilvl when armory is installed.
            attendeeGroup(cat?.goingLabel || t('attendees_going'), ev.rsvp.attendees?.going),
            attendeeGroup(cat?.interestedLabel || t('attendees_interested'), ev.rsvp.attendees?.interested),
          ]
        : null,

      // Export + links
      m('.CalendarDetail-actions', [
        exportOn
          ? m('a.Button.Button--icon', { href: ev.googleUrl, target: '_blank', rel: 'noopener' }, [
              m('i.Button-icon.fab.fa-google'),
              m('span.Button-label', t('add_to_google')),
            ])
          : null,
        exportOn
          ? m('a.Button.Button--icon', { href: abs(ev.icalUrl) }, [m('i.Button-icon.fas.fa-download'), m('span.Button-label', t('download_ics'))])
          : null,
        ev.discussionId
          ? m('a.Button.Button--icon', { href: app.route('discussion', { id: ev.discussionId }) }, [
              m('i.Button-icon.fas.fa-comments'),
              m('span.Button-label', t('view_discussion')),
            ])
          : ev.canEdit && (app.forum.attribute('canStartDiscussion') || app.forum.attribute('ernestdefoe-calendar.postsAs'))
            ? Button.component(
                { className: 'Button Button--icon', icon: 'fas fa-comments', loading: this.starting, onclick: () => this.startThread() },
                t('start_discussion')
              )
            : null,
      ]),

      ev.canEdit
        ? m('.CalendarDetail-manage', [
            Button.component({ className: 'Button Button--link', icon: 'fas fa-pencil', onclick: () => this.edit() }, t('edit_event')),
            Button.component(
              { className: 'Button Button--link CalendarDetail-delete', icon: 'fas fa-trash', loading: this.busy, onclick: () => this.remove() },
              t('delete_event')
            ),
          ])
        : null,
    ]);
  }

  /**
   * Plain text, or — with the admin's "format like posts" on — the HTML the
   * server's formatter made (sanitised there, as a post's is). Until the show
   * endpoint answers, a formatted description isn't drawn as raw Markdown.
   */
  description() {
    const ev = this.event;
    if (!ev.description) return null;

    if (app.forum.attribute('ernestdefoe-calendar.formatDescriptions')) {
      if (ev.descriptionHtml) return m('.CalendarDetail-desc.CalendarDetail-desc--formatted.Post-body', m.trust(ev.descriptionHtml));
      if (!this.detailLoaded) return m('.CalendarDetail-desc.CalendarDetail-desc--loading', { 'aria-busy': 'true' });
    }

    return m('.CalendarDetail-desc', m.trust(safe(ev.description)));
  }

  setRsvp(status: string) {
    const next = this.event.rsvp.mine === status ? 'none' : status;
    rsvp(this.event.id, next)
      .then((r) => {
        this.event.rsvp = r;
        m.redraw();
      })
      .catch(() => {});
  }

  edit() {
    app.modal.show(() => import('./EventFormModal'), {
      event: this.event,
      onsave: (ev: CalEvent) => {
        this.attrs.onchange?.();
        Object.assign(this.event, ev);
        this.refresh();
      },
    });
  }

  remove() {
    if (!confirm(t('delete_confirm') as any)) return;
    this.busy = true;
    deleteEvent(this.event.id)
      .then(() => {
        this.attrs.onchange?.();
        app.modal.close();
      })
      .catch(() => {
        this.busy = false;
        m.redraw();
      });
  }
}

function attendeeGroup(label: any, attendees?: RsvpAttendee[]) {
  if (!attendees || !attendees.length) return null;
  return m('.CalendarAttendees', [
    m('.CalendarAttendees-label', label),
    m(
      '.CalendarAttendees-list',
      attendees.map((a) => {
        const c = a.character;
        const color = c?.class ? CLASS_COLORS[c.class] : undefined;
        return m('.CalendarAttendee', { title: a.displayName }, [
          // The initial is always rendered, with the avatar laid over it as a
          // positioned child. A member with no avatar — or one whose avatar file
          // has gone missing — falls back to the letter rather than showing the
          // browser's broken-image glyph.
          // notranslate: the initial is a lone letter, and a lone letter is a
          // word in some language — a browser translating the page turns "E"
          // into "AND". See PulseWidget.
          // The image is core's Avatar on a real User model, so it is the same
          // face the member has everywhere else on the forum.
          m('span.CalendarAttendee-avatar.notranslate', [
            a.displayName.charAt(0).toUpperCase(),
            a.avatarUrl
              ? m(Avatar, {
                  user: asUser(a.id, a),
                  className: 'CalendarAttendee-avatarImg',
                  title: null,
                  onerror: (e: Event) => ((e.target as HTMLElement).style.display = 'none'),
                })
              : null,
          ]),
          m('.CalendarAttendee-names', [
            m('.CalendarAttendee-user', a.displayName),
            c
              ? m('.CalendarAttendee-char', { style: color ? { color } : undefined }, [
                  c.name,
                  c.spec ? ' · ' + c.spec : '',
                  c.itemLevel ? m('span.CalendarAttendee-ilvl', ' ' + c.itemLevel) : null,
                ])
              : null,
          ]),
        ]);
      })
    ),
  ]);
}

function rsvpButton(modal: EventDetailModal, status: string, icon: string, label: string, count: number) {
  const active = modal.event.rsvp.mine === status;
  return m('button.Button.CalendarRsvp-btn' + (active ? '.is-active' : ''), { type: 'button', onclick: () => modal.setRsvp(status) }, [
    m('i.icon.' + icon),
    ' ',
    label,
    count ? m('span.CalendarRsvp-count', num(count)) : null,
  ]);
}

function freqWord(rrule?: string | null): string {
  const m2 = /FREQ=([A-Z]+)/.exec(rrule || '');
  return m2 ? m2[1].toLowerCase() : 'none';
}

/** The description is plain text from the editor; render it escaped with line breaks. */
function safe(text: string): string {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML.replace(/\n/g, '<br>');
}
