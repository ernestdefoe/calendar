import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import { isToday, hourLabel, layoutDay, startOfDay, shortTime, eventOnDay, loc, num, dayNum } from '../../common/dates';
import { type CalEvent } from '../../common/api';
import { chipTitle } from './eventRow';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);
const HOURS = Array.from({ length: 24 }, (_, h) => h);

interface TimeGridAttrs {
  days: Date[];
  events: CalEvent[];
  canCreate: boolean;
  onEvent: (ev: CalEvent) => void;
  onCreate: (start: Date) => void;
}

/**
 * The ISO 8601 week number, read from the row's Wednesday or Thursday: with
 * the week starting on Sunday or Monday, both fall in the ISO week of that
 * row's Monday.
 */
function weekNumber(days: Date[]) {
  const thu = new Date(Date.UTC(days[3].getFullYear(), days[3].getMonth(), days[3].getDate()));
  thu.setUTCDate(thu.getUTCDate() + 3 - ((thu.getUTCDay() + 6) % 7));
  // Week 1 is the week with the year's first Thursday.
  const week = 1 + Math.floor((thu.getTime() - Date.UTC(thu.getUTCFullYear(), 0, 1)) / 604800000);
  return m('span.CalendarTime-week', { title: t('week_number_title', { number: week }) }, t('week_number', { number: num(week) }));
}

/**
 * Shared week/day time grid (1 day = day view, 7 days = week view). Pure
 * presentation; double-click on a column asks CalendarPage to open the create
 * form pre-filled at the clicked time slot.
 */
export default class TimeGrid extends Component {
  view() {
    const { days } = this.attrs as TimeGridAttrs;
    return m('.CalendarTime' + (days.length === 1 ? '.CalendarTime--day' : '.CalendarTime--week'), [
      m('.CalendarTime-head', [
        m('.CalendarTime-gutter', days.length === 7 ? weekNumber(days) : null),
        m(
          '.CalendarTime-heads',
          days.map((d) =>
            m('.CalendarTime-dayhead' + (isToday(d) ? '.is-today' : ''), [
              m('span.CalendarTime-dow', d.toLocaleDateString(loc(), { weekday: 'short' })),
              m('span.CalendarTime-dnum', dayNum(d)),
            ])
          )
        ),
      ]),
      this.allDayRow(days),
      m('.CalendarTime-body', [
        m(
          '.CalendarTime-hours',
          HOURS.map((h) => m('.CalendarTime-hourlabel', h === 0 ? null : m('span', hourLabel(h))))
        ),
        m(
          '.CalendarTime-grid',
          days.map((d) => this.timeColumn(d))
        ),
      ]),
    ]);
  }

  allDayRow(days: Date[]) {
    const a = this.attrs as TimeGridAttrs;
    const has = a.events.some((e) => e.allDay && days.some((d) => eventOnDay(e, d)));
    if (!has) return null;
    return m('.CalendarTime-allday', [
      m('.CalendarTime-gutter.CalendarTime-alldayLabel', t('all_day')),
      m(
        '.CalendarTime-alldayCells',
        days.map((d) =>
          m(
            '.CalendarTime-alldayCell',
            a.events
              .filter((e) => e.allDay && eventOnDay(e, d))
              .map((ev) =>
                m(
                  'button.CalendarChip',
                  {
                    type: 'button',
                    title: chipTitle(ev),
                    style: ev.category ? { '--cal-accent': ev.category.color } : undefined,
                    onclick: () => a.onEvent(ev),
                  },
                  m('span.CalendarChip-title', { dir: 'auto' }, ev.title)
                )
              )
          )
        )
      ),
    ]);
  }

  timeColumn(day: Date) {
    const a = this.attrs as TimeGridAttrs;
    const segs = layoutDay(a.events, day);
    return m(
      '.CalendarTime-col' + (isToday(day) ? '.is-today' : ''),
      {
        ondblclick: a.canCreate ? (e: any) => this.createAt(e, day) : undefined,
      },
      [
        ...HOURS.map((h) => m('.CalendarTime-line', { style: { top: (h / 24) * 100 + '%' } })),
        isToday(day) ? this.nowLine() : null,
        ...segs.map((s: any) =>
          m(
            'button.CalendarTime-event',
            {
              type: 'button',
              style: {
                top: s.top + '%',
                height: s.height + '%',
                left: (s.col / s.cols) * 100 + '%',
                width: 100 / s.cols + '%',
                ...(s.ev.category ? { '--cal-accent': s.ev.category.color } : {}),
              },
              title: chipTitle(s.ev),
              onclick: (e: Event) => {
                e.stopPropagation();
                a.onEvent(s.ev);
              },
            },
            [m('span.CalendarTime-eventTime', shortTime(s.ev.start)), m('span.CalendarTime-eventTitle', s.ev.title)]
          )
        ),
      ]
    );
  }

  nowLine() {
    const now = new Date();
    const pct = ((now.getHours() * 60 + now.getMinutes()) / 1440) * 100;
    return m('.CalendarTime-now', { style: { top: pct + '%' } });
  }

  /** Double-click a time column → open the create form pre-filled at that slot. */
  createAt(e: any, day: Date) {
    const rect = e.currentTarget.getBoundingClientRect();
    const pct = Math.max(0, Math.min(1, (e.clientY - rect.top) / rect.height));
    const slot = Math.round((pct * 1440) / 30) * 30; // snap to 30 min
    const start = startOfDay(day);
    start.setMinutes(Math.min(slot, 23 * 60 + 30));
    (this.attrs as TimeGridAttrs).onCreate(start);
  }
}
