import type { CalEvent } from './api';
import app from 'flarum/common/app';
import * as cal from './calendarSystem';
import type { CalendarSystem } from './calendarSystem';

let SYSTEMS: { main: CalendarSystem; second: CalendarSystem | null } | null = null;

/** Astrolabe's calendar system for this page, or null while Astrolabe is not enabled. */
function astrolabeSystems(): { main: CalendarSystem; second: CalendarSystem | null } | null {
  try {
    if ((app as any).forum?.attribute('ernestdefoe-astrolabe.calendar') === undefined) return null;

    // The registry hands back the module's exports: the API itself, or under
    // `default` depending on how Astrolabe's bundle exports it.
    const mod = (globalThis as any).flarum?.reg?.get?.('ernestdefoe-astrolabe', 'common/api');
    const api = mod?.default ?? mod;
    const active = api?.active?.();
    if (!active?.main) return null;

    const lang = forumLang();
    const main = cal.usable(lang, active.main);
    const second = active.second ? cal.usable(lang, active.second) : null;

    return { main, second: second && second.calendar !== main.calendar ? second : null };
  } catch (e) {
    return null; // Astrolabe changed its API: Calendar's own settings still work
  }
}

/** The forum's language, as Intl spells it ("pt_BR" → "pt-BR"), or undefined. */
function forumLang(): string | undefined {
  try {
    const l = (app as any)?.data?.locale || (app as any)?.translator?.locale;

    return typeof l === 'string' && l ? cal.baseLocale(l) : undefined;
  } catch (e) {
    return undefined;
  }
}

/**
 * The calendar system and numerals the admin chose for Calendar's dates, and
 * the optional second calendar shown beside them; each as this browser can
 * render it (calendarSystem.usable falls back to Gregorian / Latin quietly).
 */
export function systems(): { main: CalendarSystem; second: CalendarSystem | null } {
  if (SYSTEMS) return SYSTEMS;

  const attr = (key: string) => {
    try {
      return (app as any).forum?.attribute('ernestdefoe-calendar.' + key);
    } catch (e) {
      return undefined;
    }
  };
  const lang = forumLang();

  // ernestdefoe/astrolabe sets the calendar for the whole forum (and lets
  // members choose their own): while it is enabled Calendar follows it, so the
  // page never shows two calendars. Its choice comes already resolved per
  // member and checked against the browser; Calendar's own settings return
  // when it is disabled.
  const astrolabe = astrolabeSystems();
  if (astrolabe) {
    SYSTEMS = astrolabe;

    return SYSTEMS;
  }

  const main = cal.usable(lang, { calendar: attr('calendarSystem'), numerals: attr('numerals') });
  const wantedSecond = attr('secondCalendar');
  const second = wantedSecond && wantedSecond !== 'none' ? cal.usable(lang, { calendar: wantedSecond, numerals: main.numerals }) : null;

  // Shown beside the main date only when it really differs from it.
  SYSTEMS = { main, second: second && second.calendar !== main.calendar ? second : null };

  return SYSTEMS;
}

/**
 * The locale to format dates and times in.
 *
 * 🚨 Flarum's locale, NOT the browser's. Every call here used to pass
 * `undefined`, which means "whatever the visitor's browser is set to" — so a
 * German forum read by somebody whose browser is en-US showed
 * "Aug 31 – Sep 6, 2026", "MON"/"TUE" and "1 AM", while every translated string
 * around it was in German. Reported by ClaudiusH.
 *
 * Passing the forum's locale also fixes the 24-hour clock for free: `hour:
 * 'numeric'` is 12-hour in en and 24-hour in de, because that is what those
 * locales mean. There is nothing to configure.
 *
 * Falls back to `undefined` (the old behaviour) if the locale cannot be read,
 * so this can never be worse than it was.
 */
export function loc(): string | undefined {
  const lang = forumLang();

  // The calendar is always named: left to the locale, Persian ("fa") headed a
  // grid with Solar Hijri months whatever the admin chose.
  return lang ? cal.localeTag(lang, systems().main) : undefined;
}

/**
 * The forum's locale with the Gregorian calendar, in the chosen numerals: for
 * things that are Gregorian whatever the calendar, such as a birthday's month
 * (stored as MM-DD), so January is never labelled with another calendar's month.
 */
export function gregLoc(): string | undefined {
  const lang = forumLang();

  return lang ? cal.localeTag(lang, { calendar: 'gregory', numerals: systems().main.numerals }) : undefined;
}

const NF: Record<string, Intl.NumberFormat> = {};

/**
 * A number in the forum's own numerals: "۱۲" in Persian, "١٢" in Arabic,
 * "1,234" / "1.234" by locale. Day numbers, counts and countdown digits used
 * to be printed raw, so a Persian forum showed Western digits on the grid
 * beside Persian ones in every Intl-formatted date (ClaudiusH, #11).
 * `minDigits` zero-pads (countdown "05"). One cached formatter per locale.
 */
export function num(n: number, minDigits = 1): string {
  const l = loc();
  const k = (l || '') + '|' + minDigits;
  try {
    const f = NF[k] || (NF[k] = new Intl.NumberFormat(l, { minimumIntegerDigits: minDigits }));

    return f.format(n);
  } catch (e) {
    return String(n).padStart(minDigits, '0');
  }
}

/**
 * A `forum.*` string that depends on a number. The number is passed as a number,
 * so the string can pick a plural form ("{count, plural, one {…} other {…}}"),
 * and any number the string prints comes out in the forum's own numerals.
 */
export function transNum(key: string, params: Record<string, number>): string {
  const parts = app.translator.trans('ernestdefoe-calendar.forum.' + key, params) as unknown;

  return (Array.isArray(parts) ? parts : [parts]).map((p) => (typeof p === 'number' ? num(p) : String(p))).join('');
}

/**
 * The locale to format DATES in: the forum's, unless the admin chose a day or
 * month order. Intl cannot be told an order, but the region decides it — so
 * the forum's language with a GB region reads "31 December 2026" and with a US
 * region "December 31, 2026". Languages that are day-first everywhere simply
 * stay as they are. Times keep loc(): the order setting must not flip the
 * 12/24-hour clock.
 */
export function dateLoc(): string | undefined {
  let order: unknown;
  try {
    order = (app as any).forum?.attribute('ernestdefoe-calendar.dateOrder');
  } catch (e) {
    return loc();
  }
  if (order !== 'dmy' && order !== 'mdy') return loc();

  const lang = (forumLang() || (typeof navigator !== 'undefined' && navigator.language) || 'en').split('-')[0];

  return cal.localeTag(lang + (order === 'dmy' ? '-GB' : '-US'), systems().main);
}

/** A 6×7 grid of Dates covering the month that holds `d`, in the chosen calendar, padded to whole weeks. */
export function monthMatrix(d: Date, weekStartsOn = 0): Date[] {
  return cal.monthMatrix(d, systems().main.calendar, weekStartsOn);
}

/** Midnight of the first day of the chosen calendar's month that holds `d`. */
export function monthOf(d: Date): Date {
  return cal.monthStart(d, systems().main.calendar);
}

/** The first day of the month `delta` months from the one holding `d`. */
export function shiftMonth(d: Date, delta: number): Date {
  return cal.addMonths(d, delta, systems().main.calendar);
}

/** Whether two days fall in the same month of the chosen calendar. */
export function sameMonth(a: Date, b: Date): boolean {
  return cal.sameMonth(a, b, systems().main.calendar);
}

/** The day's number within its month, in the chosen calendar and numerals. */
export function dayNum(d: Date): string {
  return num(cal.dayParts(d, systems().main.calendar).day);
}

export function sameDay(a: Date, b: Date): boolean {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}

export function isToday(d: Date): boolean {
  return sameDay(d, new Date());
}

/** Localised weekday short names, ordered from the configured first day. */
export function weekdayNames(weekStartsOn = 0, style: 'short' | 'narrow' = 'short'): string[] {
  // 🚨 This used to be a hardcoded English array, under a docblock that said
  // "localised". Derived from real dates instead: 2023-01-01 was a Sunday, so
  // adding 0..6 days walks Sun→Sat and Intl names them in the forum's locale.
  const base = Array.from({ length: 7 }, (_, i) => new Date(2023, 0, 1 + i).toLocaleDateString(loc(), { weekday: style }));

  return [...base.slice(weekStartsOn), ...base.slice(0, weekStartsOn)];
}

/** "Aban 1405" / "November 2026": the month holding `d`, with the second calendar's months beside it. */
export function monthLabel(d: Date): string {
  const first = monthOf(d);
  const main = first.toLocaleDateString(loc(), { month: 'long', year: 'numeric' });
  const last = addDays(shiftMonth(first, 1), -1);

  return withSecond(main, first, last, { month: 'long', year: 'numeric' });
}

/**
 * `label` followed by the same span in the second calendar, if the admin chose
 * one: "29 Aban 1405 | November 20, 2026".
 */
export function withSecond(label: string, a: Date, b: Date | null, opts: Intl.DateTimeFormatOptions): string {
  const second = systems().second;
  if (!second) return label;

  // Each half in its own bidi isolate: a Persian month beside a Gregorian one
  // would otherwise be reordered into "۱۴۰۵ ۲۰۲۶ آذر | …" on either page direction.
  return '\u2068' + label + '\u2069 | \u2068' + dateRange(a, b || a, opts, cal.localeTag(forumLang(), second)) + '\u2069';
}

// ---- week / day helpers ----

export function startOfDay(d: Date): Date {
  const x = new Date(d);
  x.setHours(0, 0, 0, 0);
  return x;
}

export function addDays(d: Date, n: number): Date {
  const x = new Date(d);
  x.setDate(x.getDate() + n);
  return x;
}

/** Midnight of the first day of the week containing `d`. */
export function startOfWeek(d: Date, weekStartsOn = 0): Date {
  const x = startOfDay(d);
  const shift = (x.getDay() - weekStartsOn + 7) % 7;
  x.setDate(x.getDate() - shift);
  return x;
}

/** The 7 Dates of the week containing `d`, ordered from the configured first day. */
export function weekDays(d: Date, weekStartsOn = 0): Date[] {
  const s = startOfWeek(d, weekStartsOn);
  return Array.from({ length: 7 }, (_, i) => addDays(s, i));
}

/** "Mon, June 7, 2026" — full label for the day view. */
export function dayTitle(d: Date): string {
  const label = d.toLocaleDateString(dateLoc(), { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });

  return withSecond(label, d, null, { month: 'long', day: 'numeric', year: 'numeric' });
}

/** "Jun 1 – 7, 2026" / "Jun 29 – Jul 5, 2026" — label for the week view. */
export function weekRangeLabel(days: Date[]): string {
  const a = days[0];
  const b = days[6];

  // 🚨 Localising the month NAME is not enough — the ORDER is locale-specific
  // too. Hand-building "Aug 31 – Sep 6, 2026" gives a German reader
  // "Aug. 31 – Sep. 6, 2026" when they should see "31. Aug – 6. Sep 2026".
  // formatRange() knows the right order, the right separator and when to elide
  // a repeated month or year, in every locale. It is ES2021 and present in
  // every browser Flarum 2 supports; the hand-built form stays as a fallback
  // for anything exotic rather than throwing.
  const opts: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' };

  return withSecond(dateRange(a, b, opts), a, b, opts);
}

/**
 * A date range formatted for the reader's locale, falling back to a plain
 * "a – b" if the engine has no formatRange.
 */
export function dateRange(a: Date, b: Date, opts: Intl.DateTimeFormatOptions, locale = dateLoc()): string {
  if (sameDay(a, b)) return a.toLocaleDateString(locale, opts);

  try {
    const fmt: any = new Intl.DateTimeFormat(locale, opts);
    if (typeof fmt.formatRange === 'function') return fmt.formatRange(a, b);

    return `${fmt.format(a)} – ${fmt.format(b)}`;
  } catch (e) {
    return `${a.toLocaleDateString(locale, opts)} – ${b.toLocaleDateString(locale, opts)}`;
  }
}

/** "8 AM", "12 PM" — left-gutter labels for the time grid. */
export function hourLabel(h: number): string {
  return new Date(2000, 0, 1, h).toLocaleTimeString(loc(), { hour: 'numeric' });
}

export interface TimedSegment {
  ev: CalEvent;
  top: number; // % from top of the day (0–100)
  height: number; // % of the day
  col: number; // overlap column index
  cols: number; // total columns in this overlap cluster
}

/**
 * Lay out the timed (non-all-day) events that touch `day` into a set of
 * positioned segments, splitting overlapping events into side-by-side columns.
 */
export function layoutDay(events: CalEvent[], day: Date): TimedSegment[] {
  const dayStart = startOfDay(day).getTime();
  const dayEnd = dayStart + 86400000;

  const segs = events
    .filter((e) => !e.allDay)
    .map((e) => {
      const s = new Date(e.start).getTime();
      const en = e.end ? new Date(e.end).getTime() : s + 3600000; // default 1h
      return { e, s, en };
    })
    .filter((x) => x.en > dayStart && x.s < dayEnd)
    .map((x) => {
      const s = Math.max(x.s, dayStart);
      const en = Math.min(x.en, dayEnd);
      return {
        ev: x.e,
        startMs: s,
        endMs: Math.max(en, s + 1),
        top: ((s - dayStart) / 86400000) * 100,
        height: Math.max(((en - s) / 86400000) * 100, 1.6),
        col: 0,
        cols: 1,
      };
    })
    .sort((a, b) => a.startMs - b.startMs || b.endMs - a.endMs);

  // Group into overlap clusters, then assign columns greedily within each.
  let cluster: typeof segs = [];
  let clusterEnd = -Infinity;
  const flush = () => {
    const colEnds: number[] = [];
    for (const it of cluster) {
      let placed = false;
      for (let c = 0; c < colEnds.length; c++) {
        if (colEnds[c] <= it.startMs) {
          it.col = c;
          colEnds[c] = it.endMs;
          placed = true;
          break;
        }
      }
      if (!placed) {
        it.col = colEnds.length;
        colEnds.push(it.endMs);
      }
    }
    cluster.forEach((it) => (it.cols = colEnds.length));
    cluster = [];
    clusterEnd = -Infinity;
  };

  for (const s of segs) {
    if (cluster.length && s.startMs >= clusterEnd) flush();
    cluster.push(s);
    clusterEnd = Math.max(clusterEnd, s.endMs);
  }
  if (cluster.length) flush();

  return segs.map(({ ev, top, height, col, cols }) => ({ ev, top, height, col, cols }));
}

/**
 * An event's start or end as a Date to read with local getters. An all-day
 * event's dates are stored as those dates at UTC midnight, so they are taken
 * in UTC — read locally they land a day early anywhere west of Greenwich
 * (a 20 September event showed as the 19th on the date tile and the grid).
 */
export function eventDate(ev: Pick<CalEvent, 'allDay'>, iso: string): Date {
  const d = new Date(iso);

  return ev.allDay ? new Date(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) : d;
}

/** When an event stops being current: an all-day event runs to the end of its last day. */
export function endsAt(ev: CalEvent): number {
  const end = eventDate(ev, ev.end || ev.start);

  return ev.allDay ? end.getTime() + 86400000 : end.getTime();
}

/** Does an event (with absolute start/end) touch the given calendar day? */
export function eventOnDay(ev: CalEvent, day: Date): boolean {
  const s = eventDate(ev, ev.start);
  const e = ev.end ? eventDate(ev, ev.end) : s;
  const dayStart = new Date(day.getFullYear(), day.getMonth(), day.getDate());
  const dayEnd = new Date(dayStart);
  dayEnd.setDate(dayEnd.getDate() + 1);
  return s < dayEnd && e >= dayStart;
}

/** Human-friendly date/time range for an event; `withYear` names the year when it isn't this one. */
export function formatRange(ev: Pick<CalEvent, 'start' | 'end' | 'allDay'>, withYear = false): string {
  const s = eventDate(ev, ev.start);
  const e = ev.end ? eventDate(ev, ev.end) : null;
  const dOpts: Intl.DateTimeFormatOptions = { weekday: 'short', month: 'short', day: 'numeric' };
  const tOpts: Intl.DateTimeFormatOptions = { hour: 'numeric', minute: '2-digit' };
  if (withYear && s.getFullYear() !== new Date().getFullYear()) dOpts.year = 'numeric';

  if (ev.allDay) {
    // Locale-ordered, for the same reason as weekRangeLabel.
    if (e && !sameDay(s, e)) return dateRange(s, e, dOpts);
    return s.toLocaleDateString(dateLoc(), { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
  }

  const date = s.toLocaleDateString(dateLoc(), dOpts);
  const startT = s.toLocaleTimeString(loc(), tOpts);
  if (!e) return `${date}, ${startT}`;
  if (sameDay(s, e)) return `${date}, ${startT} – ${e.toLocaleTimeString(loc(), tOpts)}`;
  return `${date}, ${startT} – ${e.toLocaleDateString(dateLoc(), dOpts)}, ${e.toLocaleTimeString(loc(), tOpts)}`;
}

/** An event's dates and times, followed by its dates in the second calendar, if the admin chose one. */
export function formatRangeWithSecond(ev: CalEvent): string {
  const s = eventDate(ev, ev.start);
  const e = ev.end ? eventDate(ev, ev.end) : null;

  return withSecond(formatRange(ev), s, e, { month: 'long', day: 'numeric', year: 'numeric' });
}

export function shortTime(iso: string): string {
  return new Date(iso).toLocaleTimeString(loc(), { hour: 'numeric', minute: '2-digit' });
}

/** Format a Date for a datetime-local input value (local wall time). */
export function toLocalInput(d: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
