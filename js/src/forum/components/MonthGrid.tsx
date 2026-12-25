import Component from 'flarum/common/Component';
import {
  monthMatrix,
  weekdayNames,
  eventOnDay,
  isToday,
  shortTime,
  sameDay,
  sameMonth,
  dayTitle,
  formatRange,
  dayNum,
  transNum,
} from '../../common/dates';
import { type CalEvent } from '../../common/api';
import { chipTitle, source } from './eventRow';
import { measure } from './CalSkeleton';
import app from 'flarum/forum/app';

declare const m: any;
const addLabel = () => app.translator.trans('ernestdefoe-calendar.forum.add_event');
/** Lines a day has room for. */
const FITS = 4;
const noneLabel = () => app.translator.trans('ernestdefoe-calendar.forum.no_events_day');

interface MonthGridAttrs {
  /** The first day of the month shown, in the chosen calendar. */
  month: Date;
  weekStart: number;
  events: CalEvent[];
  canCreate: boolean;
  onEvent: (ev: CalEvent) => void;
  onCreate: (day: Date) => void;
  /** Show everything on a day that has more than fits. */
  onDay: (day: Date) => void;
}

/**
 * Month-grid view. Pure presentation driven by attrs; CalendarPage owns the
 * state (cursor/events) and the modal callbacks.
 */
export default class MonthGrid extends Component {
  /** The day whose events the phone agenda lists. */
  selected: Date | null = null;

  view() {
    const a = this.attrs as MonthGridAttrs;
    const cells = monthMatrix(a.month, a.weekStart);

    // Today when it is in this month, otherwise the 1st — kept across redraws
    // until the reader taps another day or changes month.
    if (!this.selected || !sameMonth(this.selected, a.month)) {
      const today = new Date();
      this.selected = sameMonth(today, a.month) ? today : a.month;
    }

    return [
      m('.CalendarGrid', measure('grid'), [
        m(
          '.CalendarGrid-weekdays',
          weekdayNames(a.weekStart).map((d: string) => m('span', d))
        ),
        m(
          '.CalendarGrid-days',
          cells.map((day: Date) => this.dayCell(day))
        ),
      ]),
      this.agenda(),
    ];
  }

  /**
   * Phones only (CSS). A seventh of a phone is ~50px, which fits no title —
   * every chip read "[t…" and the month looked empty. There the chips become
   * dots, and the tapped day's events are listed here, under the grid.
   */
  agenda() {
    const a = this.attrs as MonthGridAttrs;
    const day = this.selected!;
    const events = a.events.filter((e) => eventOnDay(e, day));

    return m('.CalendarGrid-agenda', [
      m('h4.CalendarGrid-agendaTitle', dayTitle(day)),
      events.length
        ? m(
            'ul.CalendarList',
            events.map((ev) =>
              m('li.CalendarList-item', { style: ev.category ? { '--cal-accent': ev.category.color } : undefined, onclick: () => a.onEvent(ev) }, [
                m('span.CalendarGrid-agendaDot'),
                m('.CalendarList-body', [m('span.CalendarList-name', ev.title), m('span.CalendarList-meta', formatRange(ev)), source(ev)]),
              ])
            )
          )
        : m(
            'p.CalendarGrid-agendaEmpty',
            a.canCreate ? m('button.Button.Button--link', { type: 'button', onclick: () => a.onCreate(day) }, addLabel()) : noneLabel()
          ),
    ]);
  }

  dayCell(day: Date) {
    const a = this.attrs as MonthGridAttrs;
    const inMonth = sameMonth(day, a.month);
    const all = a.events.filter((e) => eventOnDay(e, day));
    // The last line says how many more there are, when not all of them fit.
    const dayEvents = all.length > FITS ? all.slice(0, FITS - 1) : all;
    const more = all.length - dayEvents.length;
    return m(
      '.CalendarGrid-cell' + (inMonth ? '' : '.is-out') + (isToday(day) ? '.is-today' : '') + (sameDay(day, this.selected!) ? '.is-selected' : ''),
      {
        onclick: () => (this.selected = day),
        ondblclick: a.canCreate ? () => a.onCreate(day) : undefined,
      },
      [
        m('span.CalendarGrid-num', dayNum(day)),
        m('.CalendarGrid-events', [
          dayEvents.map((ev) =>
            m(
              'button.CalendarChip',
              {
                type: 'button',
                title: chipTitle(ev),
                style: ev.category ? { '--cal-accent': ev.category.color } : undefined,
                onclick: (e: Event) => {
                  e.stopPropagation();
                  a.onEvent(ev);
                },
              },
              [ev.allDay ? null : m('span.CalendarChip-time', shortTime(ev.start)), m('span.CalendarChip-title', { dir: 'auto' }, ev.title)]
            )
          ),
          more
            ? m(
                'button.CalendarGrid-more',
                {
                  type: 'button',
                  onclick: (e: Event) => {
                    e.stopPropagation();
                    a.onDay(day);
                  },
                },
                transNum('more_events', { count: more })
              )
            : null,
        ]),
      ]
    );
  }
}
