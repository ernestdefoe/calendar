import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import Input from 'flarum/common/components/Input';
import extractText from 'flarum/common/utils/extractText';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import CalSkeleton, { measure } from './CalSkeleton';
import MonthGrid from './MonthGrid';
import TimeGrid from './TimeGrid';
import EventListView from './EventListView';
import { hitGroups, hitLink } from './eventRow';
import { searchable } from '../search';
import { layerEvents } from '../layers';
import { listEvents, showEvent, searchEvents, feedUrl, LAYER, type CalEvent, type CalCategory, type EventHit } from '../../common/api';
import { monthMatrix, monthLabel, weekDays, weekRangeLabel, dayTitle, startOfDay, addDays, shiftMonth, monthOf, eventDate } from '../../common/dates';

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
  /** Birthdays and followed calendars, as choices in the filter beside the categories. */
  layers: { slug: string; name: string }[] = [];
  category = '';
  loading = true;

  /** What is typed in the search field; `hits` is null while the calendar shows. */
  query = '';
  hits: EventHit[] | null = null;
  moreHits = false;
  searching = false;
  private searchTimer?: number;
  private searchRun = 0;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.cursor = new Date();
    this.mode = (app.forum.attribute('ernestdefoe-calendar.defaultView') as Mode) || 'month';
    app.setTitle(t('page_title'));

    // /calendar?event=12 — the link a search result and an event's discussion
    // carry here. The calendar opens where the event is, on its next date.
    const id = parseInt(m.route.param('event'), 10);
    if (id) {
      showEvent(id, true)
        .then((ev) => {
          this.cursor = eventDate(ev, ev.start);
          this.openEvent(ev);
        })
        .catch(() => {})
        .finally(() => this.load());
    } else {
      this.load();
    }

    // /calendar?q=quiz — "All events matching" in the forum's search window.
    this.query = m.route.param('q') || '';
    if (searchable(this.query)) this.search();
  }

  onremove(vnode: any) {
    super.onremove(vnode);
    window.clearTimeout(this.searchTimer);
  }

  /** Search as it is typed; emptying the field brings the calendar back. */
  type(query: string) {
    this.query = query;
    window.clearTimeout(this.searchTimer);
    // Kept in the address, so a search can be shared and survives a reload.
    window.history.replaceState(window.history.state, '', app.route('calendar', searchable(query) ? { q: query.trim() } : {}));

    if (searchable(query)) {
      this.searching = true;
      this.searchTimer = window.setTimeout(() => this.search(), 250);
    } else {
      this.searchRun++;
      this.searching = false;
      this.hits = null;
    }
  }

  async search(more = false) {
    const run = ++this.searchRun;
    this.searching = true;

    try {
      // The search is for the forum's own events, whichever layer is shown.
      const category = this.category.startsWith(LAYER) ? '' : this.category;
      const found = await searchEvents(this.query.trim(), 20, more ? this.hits!.length : 0, category);

      if (run === this.searchRun) {
        this.hits = more ? [...this.hits!, ...found.hits] : found.hits;
        this.moreHits = found.more;
      }
    } catch {
      // Flarum has already shown the error; what was on screen stays.
    }

    // Typed on since? Then a newer search is out and still loading.
    if (run === this.searchRun) this.searching = false;
    m.redraw();
  }

  /** After an event, or the category, changed: whatever is on screen. */
  refresh() {
    this.load();
    if (this.hits) this.search();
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
    listEvents(from, to, this.category || undefined, true)
      .then(({ data, categories, layers }) => {
        // The forum's own first: a day in the month has room for only a few.
        this.events = [...data, ...layerEvents(layers!)];
        this.categories = categories;
        this.layers = [
          ...layers!.calendars.map(({ id, name }) => ({ slug: LAYER + id, name })),
          ...(layers!.birthdays ? [{ slug: LAYER + 'birthdays', name: extractText(t('birthdays_title')) }] : []),
        ];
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
    if (this.query) this.type('');
    this.mode = mode;
    this.load();
  }

  openCreate(day?: Date) {
    app.modal.show(() => import('./EventFormModal'), { day, onsave: () => this.refresh() });
  }
  openDay(day: Date) {
    this.cursor = day;
    this.setMode('day');
  }
  openEvent(ev: CalEvent) {
    if (ev.birthdays) {
      app.modal.show(() => import('./BirthdaysModal'), { date: ev.birthdays });
      return;
    }
    app.modal.show(() => import('./EventDetailModal'), { event: ev, onchange: () => this.refresh() });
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
      this.hits ? this.results(this.hits) : this.loading ? m(CalSkeleton) : this.body(),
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

  results(hits: EventHit[]) {
    if (!hits.length) return m('.CalendarPage-empty', { role: 'status' }, t('search_none'));

    const open = async (hit: EventHit) => {
      try {
        this.openEvent(await showEvent(hit.id, true));
      } catch {
        // Flarum has already shown the error (the event was deleted, say).
      }
    };

    return m('.CalendarPage-results', [
      hitGroups(hits).map(({ heading, hits }) => [
        m('h2.CalendarPage-resultsHeading', heading),
        m(
          'ul.CalendarList',
          hits.map((hit) =>
            m(
              'li',
              { key: hit.id },
              hitLink(hit, this.query, () => open(hit))
            )
          )
        ),
      ]),
      this.moreHits
        ? m(
            '.CalendarPage-more',
            Button.component({ className: 'Button', loading: this.searching, onclick: () => this.search(true) }, t('search_more'))
          )
        : null,
    ]);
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
        onDay: (d: Date) => this.openDay(d),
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
    if (this.hits) return extractText(t('search_results', { query: this.query.trim() }));
    if (this.mode === 'month') return monthLabel(this.cursor);
    if (this.mode === 'week') return weekRangeLabel(weekDays(this.cursor, this.weekStart()));
    if (this.mode === 'day') return dayTitle(this.cursor);
    return t('upcoming');
  }

  header() {
    // Already at the top of the sidebar (and the phone header) when moved there.
    const canCreate = app.forum.attribute('canCreateEvent') && !this.sidebarAdd();
    const navable = this.mode !== 'list' && !this.hits;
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
        this.categories.length || this.layers.length
          ? m(
              'select.FormControl.CalendarPage-filter',
              {
                value: this.category,
                'aria-label': t('field_category'),
                onchange: (e: any) => {
                  this.category = e.target.value;
                  this.refresh();
                },
              },
              [
                m('option', { value: '' }, t('filter_all')),
                ...[...this.categories, ...this.layers].map((c) => m('option', { value: c.slug }, c.name)),
              ]
            )
          : null,
        m(Input, {
          className: 'CalendarPage-search',
          type: 'search',
          prefixIcon: 'fas fa-search',
          clearable: true,
          loading: this.searching,
          value: this.query,
          placeholder: extractText(t('search_placeholder')),
          ariaLabel: extractText(t('search_placeholder')),
          onchange: (value: string) => this.type(value),
        }),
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
    'button.Button.CalendarPage-view' + (page.mode === mode && !page.hits ? '.is-active' : ''),
    {
      type: 'button',
      onclick: () => page.setMode(mode),
    },
    label
  );
}
