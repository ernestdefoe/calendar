import app from 'flarum/forum/app';
import Link from 'flarum/common/components/Link';
import { formatRange, loc, eventDate, dayNum } from '../../common/dates';
import type { CalEvent, EventHit } from '../../common/api';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

/** An event as a row: its date tile, title, date and place. Shared by the list view and search results. */
export function eventRow(
  ev: Pick<CalEvent, 'title' | 'start' | 'end' | 'allDay' | 'location' | 'category' | 'calendar'> & { excerpt?: string | null },
  query = ''
) {
  const start = eventDate(ev, ev.start);

  return [
    m('span.CalendarList-date', { style: ev.category ? { '--cal-accent': ev.category.color } : undefined }, [
      m('span.CalendarList-mon', start.toLocaleDateString(loc(), { month: 'short' })),
      m('span.CalendarList-day', dayNum(start)),
    ]),
    m('span.CalendarList-body', [
      m('span.CalendarList-name', mark(ev.title, query)),
      m('span.CalendarList-meta', formatRange(ev, !!query)),
      ev.location ? m('span.CalendarList-loc', [m('i.icon.fas.fa-location-dot'), ' ', mark(ev.location, query)]) : null,
      source(ev),
      ev.excerpt ? m('span.CalendarList-excerpt', mark(ev.excerpt, query)) : null,
    ]),
  ];
}

/** Which followed calendar an event is from, under its date. */
export function source(ev: Pick<CalEvent, 'calendar'>) {
  return ev.calendar ? m('span.CalendarList-source', [m('i.icon.fas.fa-rss', { 'aria-hidden': 'true' }), ' ', ev.calendar]) : null;
}

/** An event's name in full where there is little room for it, with its followed calendar. */
export function chipTitle(ev: Pick<CalEvent, 'title' | 'calendar'>): string {
  return ev.calendar ? `${ev.title} (${ev.calendar})` : ev.title;
}

/**
 * A search result, as a link to the event on the calendar. `open`, when given,
 * takes a plain click instead (the calendar page opens the event over the
 * results); a click meant for a new tab still follows the link.
 */
export function hitLink(hit: EventHit, query: string, open?: () => void) {
  return m(
    Link,
    {
      className: 'CalendarList-item' + (hit.past ? ' is-past' : ''),
      href: app.route('calendar', { event: hit.id }),
      // Followed again from the same address, it still opens the event.
      force: true,
      onclick: open
        ? (e: MouseEvent) => {
            if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            open();
          }
        : undefined,
    },
    eventRow(hit, query)
  );
}

/** Results under "Upcoming" and "Past"; the server already sorts them that way. */
export function hitGroups(hits: EventHit[]): { heading: any; hits: EventHit[] }[] {
  return [
    { heading: t('search_upcoming'), hits: hits.filter((hit) => !hit.past) },
    { heading: t('search_past'), hits: hits.filter((hit) => hit.past) },
  ].filter((group) => group.hits.length);
}

/** `text` with the words of the search in bold. Vnodes, never HTML. */
function mark(text: string, query: string) {
  const words = query.split(/[^\p{L}\p{N}\p{M}_]+/u).filter(Boolean);
  if (!words.length) return text;

  // split() with a group keeps what matched, at the odd places.
  return text.split(new RegExp('(' + words.join('|') + ')', 'giu')).map((part, i) => (i % 2 ? m('mark', part) : part));
}
