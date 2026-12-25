import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import { endsAt, eventDate } from '../../common/dates';
import { eventRow } from './eventRow';
import { type CalEvent } from '../../common/api';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

/**
 * Upcoming-events list view. Pure presentation: receives the already-loaded
 * events + an onEvent callback; holds no state of its own.
 *
 * attrs: { events: CalEvent[], onEvent: (ev: CalEvent) => void }
 */
export default class EventListView extends Component {
  view() {
    const { events, onEvent } = this.attrs as { events: CalEvent[]; onEvent: (ev: CalEvent) => void };
    const now = Date.now();
    const startsAt = (e: CalEvent) => eventDate(e, e.start).getTime();
    // Birthdays and followed calendars come after the forum's own, so in order here.
    const upcoming = events.filter((e) => endsAt(e) >= now).sort((a, b) => startsAt(a) - startsAt(b));
    if (!upcoming.length) return m('.CalendarPage-empty', t('no_events'));

    return m(
      'ul.CalendarList',
      upcoming.map((ev) => m('li.CalendarList-item', { onclick: () => onEvent(ev) }, eventRow(ev)))
    );
  }
}
