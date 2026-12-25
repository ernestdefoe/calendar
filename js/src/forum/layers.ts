import { type CalEvent, type Layers, LAYER } from '../common/api';
import { transNum } from '../common/dates';

const BIRTHDAY_COLOR = '#d6336c';

/** What both kinds have in common: nobody answers, edits or exports them. */
const readOnly = {
  id: 0,
  slug: '',
  timezone: 'UTC',
  recurring: false,
  rsvp: { going: 0, interested: 0, mine: null },
  canEdit: false,
  icalUrl: '',
  googleUrl: '',
};

/** Birthdays and followed calendars as events the views can draw, after the forum's own. */
export function layerEvents({ birthdays, followed, calendars }: Layers): CalEvent[] {
  const byId = new Map(calendars.map((c) => [c.id, c]));

  return [
    ...followed.map((ev) => {
      const { name, color } = byId.get(ev.calendarId)!;

      return { ...readOnly, ...ev, calendar: name, category: { id: 0, name, slug: LAYER + ev.calendarId, color, rsvp: false } };
    }),
    ...(birthdays || []).map((b) => ({
      ...readOnly,
      title: '🎂 ' + (b.name ?? transNum('birthdays_count', { count: b.count })),
      start: b.date + 'T00:00:00Z',
      allDay: true,
      birthdays: b.date,
      category: { id: 0, name: '', slug: LAYER + 'birthdays', color: BIRTHDAY_COLOR },
    })),
  ];
}
