import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import CalSkeleton, { measure } from './CalSkeleton';
import MonthGrid from './MonthGrid';
import TimeGrid from './TimeGrid';
import EventListView from './EventListView';
import { listEvents, showEvent, feedUrl, type CalEvent, type CalCategory } from '../../common/api';
import { monthMatrix, monthLabel, weekDays, weekRangeLabel, dayTitle, startOfDay, addDays, shiftMonth, monthOf } from '../../common/dates';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

type Mode = 'month' | 'week' | 'day' | 'list';

/**
 * Calendar page — the coordinator. Owns state (mode, cursor, events, category)
 * and data-fetch; delegates rendering of each view to a dedicated POJO
 * component (MonthGrid / TimeGrid / EventListView).
 */
export default class CalendarPage extends Page {
  mode: Mode = 'month';
  cursor!: Date; // the focused reference date for all views
  events: CalEvent[] = [];
  categories: CalCategory[] = [];
  category = '';
  loading = true;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.cursor = new Date();
    this.mode = (app.forum.attribute('ernestdefoe-calendar.defaultView') as Mode) || 'month';
    app.setTitle(t('page_title'));
    this.load();

    // /calendar?event=12 — the link an event's discussion carries back here.
    const id = parseInt(m.route.param('event'), 10);
    if (id) {
      showEvent(id)
        .then((ev) => this.openEvent(ev))
        .catch(() => {});
    }
  }

  weekStart(): number {
    return (app.forum.attribute('ernestdefoe-calendar.weekStartsOn') as number) || 0;
  }

  range(): { from: Date; to: Date } {
    if (this.mode === 'month') {
      const cells = monthMatrix(this.cursor, this.weekStart());
      const to = new Date(cells[41]);
      to.setHours(23, 59, 59);
      return { from: cells[0], to };
    }
    if (this.mode === 'week') {
      const days = weekDays(this.cursor, this.weekStart());
      return { from: days[0], to: addDays(days[6], 1) };
    }
    if (this.mode === 'day') {
      const from = startOfDay(this.cursor);
      return { from, to: addDays(from, 1) };
    }
    // list
    const from = startOfDay(new Date());
    const to = new Date(from);
    to.setMonth(to.getMonth() + 12);
    return { from, to };
  }

  load() {
    this.loading = true;
    const { from, to } = this.range();
    listEvents(from, to, this.category || undefined)
      .then((res) => {
        this.events = res.data;
        this.categories = res.categories;
        this.loading = false;
        m.redraw();
      })
      .catch(() => {
        this.loading = false;
        m.redraw();
      });
  }

  step(delta: number) {
    // Months of the chosen calendar: a Persian forum steps Aban → Azar.
    if (this.mode === 'month') this.cursor = shiftMonth(this.cursor, delta);
    else if (this.mode === 'week') this.cursor = addDays(this.cursor, 7 * delta);
    else if (this.mode === 'day') this.cursor = addDays(this.cursor, delta);
    this.load();
  }

  goToday() {
    this.cursor = new Date();
    this.load();
  }

  setMode(mode: Mode) {
    this.mode = mode;
    this.load();
  }

  openCreate(day?: Date) {
    app.modal.show(() => import('./EventFormModal'), { day, onsave: () => this.load() });
  }
  openEvent(ev: CalEvent) {
    app.modal.show(() => import('./EventDetailModal'), { event: ev, onchange: () => this.load() });
  }

  view() {
    /*
     * Inside core's PageStructure with the index sidebar, like every other
     * forum page. Without it the calendar had no navigation at all — and on a
     * phone, where the sidebar collapses into the "All Discussions ▾"
     * switcher at the top, there was no way back to the rest of the forum.
     */
    return m(PageStructure, { className: 'CalendarPage', sidebar: () => m(IndexSidebar, { calendarAddEvent: this.sidebarAdd() }) }, [
      this.header(),
      this.loading ? m(CalSkeleton) : this.body(),
    ]);
  }

  /**
   * With the admin's option on, "Add event" sits at the top of the sidebar in
   * place of "Start a Discussion" (index.ts swaps it), for members who can add
   * events. Returns the action for the sidebar, or undefined to leave it be.
   */
  sidebarAdd(): (() => void) | undefined {
    const on = app.forum.attribute('ernestdefoe-calendar.sidebarAddEvent') && app.forum.attribute('canCreateEvent');

    return on ? () => this.openCreate() : undefined;
  }

  /** Render the active view via its dedicated component. */
  body() {
    const canCreate = !!app.forum.attribute('canCreateEvent');
    const onEvent = (ev: CalEvent) => this.openEvent(ev);
    const onCreate = (d: Date) => this.openCreate(d);

    if (this.mode === 'month') {
      return m(MonthGrid, {
        month: monthOf(this.cursor),
        weekStart: this.weekStart(),
        events: this.events,
        canCreate,
        onEvent,
        onCreate,
      });
    }
    if (this.mode === 'week') {
      return m(TimeGrid, { days: weekDays(this.cursor, this.weekStart()), events: this.events, canCreate, onEvent, onCreate });
    }
    if (this.mode === 'day') {
      return m(TimeGrid, { days: [startOfDay(this.cursor)], events: this.events, canCreate, onEvent, onCreate });
    }
    return m(EventListView, { events: this.events, onEvent });
  }

  title(): string {
    if (this.mode === 'month') return monthLabel(this.cursor);
    if (this.mode === 'week') return weekRangeLabel(weekDays(this.cursor, this.weekStart()));
    if (this.mode === 'day') return dayTitle(this.cursor);
    return t('upcoming');
  }

  header() {
    // Already at the top of the sidebar (and the phone header) when moved there.
    const canCreate = app.forum.attribute('canCreateEvent') && !this.sidebarAdd();
    const navable = this.mode !== 'list';
    return m('.CalendarPage-header', [
      m('.CalendarPage-titlebar', [
        m('h1.CalendarPage-title', this.title()),
        navable
          ? m('.CalendarPage-nav', [
              Button.component({ className: 'Button Button--icon', icon: 'fas fa-chevron-left', onclick: () => this.step(-1) }),
              Button.component({ className: 'Button', onclick: () => this.goToday() }, t('today')),
              Button.component({ className: 'Button Button--icon', icon: 'fas fa-chevron-right', onclick: () => this.step(1) }),
            ])
          : null,
      ]),
      m('.CalendarPage-tools', [
        m('.CalendarPage-views', [
          tab(this, 'month', t('view_month')),
          tab(this, 'week', t('view_week')),
          tab(this, 'day', t('view_day')),
          tab(this, 'list', t('view_list')),
        ]),
        this.categories.length
          ? m(
              'select.FormControl.CalendarPage-filter',
              {
                value: this.category,
                'aria-label': t('field_category'),
                onchange: (e: any) => {
                  this.category = e.target.value;
                  this.load();
                },
              },
              [m('option', { value: '' }, t('filter_all')), ...this.categories.map((c) => m('option', { value: c.slug }, c.name))]
            )
          : null,
        app.forum.attribute('ernestdefoe-calendar.showSubscribe') !== false
          ? m('a.Button.Button--icon.CalendarPage-subscribe', { href: feedUrl(), title: t('subscribe') as string }, [m('i.Button-icon.fas.fa-rss')])
          : null,
        canCreate
          ? Button.component({ className: 'Button Button--primary', icon: 'fas fa-plus', onclick: () => this.openCreate() }, t('add_event'))
          : null,
      ]),
    ]);
  }
}

function tab(page: CalendarPage, mode: Mode, label: string) {
  return m(
    'button.Button.CalendarPage-view' + (page.mode === mode ? '.is-active' : ''),
    {
      type: 'button',
      onclick: () => page.setMode(mode),
    },
    label
  );
}
