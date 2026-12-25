import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import humanTime from 'flarum/common/helpers/humanTime';
import type FollowedCalendar from '../models/FollowedCalendar';
import swatch, { PRESETS } from './swatch';

const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.admin.' + k, p);
const tx = (k: string, p: any = {}): string => app.translator.trans('ernestdefoe-calendar.admin.' + k, p, true);

const TYPE = 'followed-calendars';

interface Draft {
  name: string;
  url: string;
  color: string;
}

/** Each new one in the next color, beginning with teal. */
const blank = (n = 0): Draft => ({ name: '', url: '', color: PRESETS[(5 + n) % PRESETS.length] });

/*
 * Kept outside the component: the settings page mounts it again on each redraw,
 * and with a list of its own it would load and redraw forever (see CategoryManager).
 */
const list = {
  loaded: false,
  asked: false,
  mounted: 0,
  timer: 0,
  busy: new Set<string>(),
  drafts: new Map<string, Draft>(),
  fresh: blank(),
};

const all = () => app.store.all<FollowedCalendar>(TYPE).sort((a, b) => Number(a.id()) - Number(b.id()));
// humanTime() is for the past: it calls any later time "a few seconds ago".
const when = (date: Date) => date.toLocaleString(app.data.locale.replace('_', '-'), { dateStyle: 'medium', timeStyle: 'short' });
const isRunning = (c: FollowedCalendar) => c.isEnabled() && ['waiting', 'updating'].includes(c.state());

async function load() {
  list.asked = true;
  try {
    await app.store.find(TYPE);
  } catch {
    // Flarum has already shown the error.
  }
  if (!list.loaded) list.fresh = blank(all().length);
  list.loaded = true;
  watch();
  m.redraw();
}

/** While one is being updated, look again until it's done; not on another page or in a hidden tab. */
function watch() {
  window.clearTimeout(list.timer);
  if (!all().some(isRunning)) return;

  list.timer = window.setTimeout(() => {
    if (!list.mounted) list.asked = false;
    else if (document.hidden) watch();
    else load();
  }, 4000);
}

/** Runs one request of a row, with its buttons busy meanwhile. */
async function run(key: string, request: () => Promise<unknown>): Promise<boolean> {
  list.busy.add(key);
  try {
    await request();
    return true;
  } catch {
    // Flarum has already shown the error; what was typed stays.
    return false;
  } finally {
    list.busy.delete(key);
    watch();
    m.redraw();
  }
}

/** The calendars of other sites whose events show on this one: add, change, update, remove. */
export default class FollowedCalendars extends Component {
  oninit(vnode: any) {
    super.oninit(vnode);
    list.mounted++;
    if (!list.asked) load();
  }

  onremove(vnode: any) {
    super.onremove(vnode);
    list.mounted--;
  }

  view() {
    return m('.CalendarAdmin.CalendarFollow', [
      m('label.FormLabel', t('follow')),
      m('p.helpText', t('follow_help')),
      list.loaded ? m('.CalendarAdmin-categories', [...all().map((c) => this.row(c)), this.newRow()]) : m(LoadingIndicator),
    ]);
  }

  row(c: FollowedCalendar) {
    const id = c.id()!;
    const saved = { name: c.name(), url: c.url(), color: c.color() };
    if (!list.drafts.has(id)) list.drafts.set(id, saved);
    const draft = list.drafts.get(id)!;
    const isDirty = JSON.stringify(draft) !== JSON.stringify(saved);

    return m('.CalendarAdmin-category.CalendarFollow-row', { key: id }, [
      this.fields(draft),
      m(
        Button,
        {
          className: 'Button Button--primary',
          loading: list.busy.has(id) && isDirty,
          disabled: !isDirty || !draft.name.trim() || !draft.url.trim(),
          onclick: async () => {
            // Read again from what was saved: a webcal:// address comes back as https://.
            if (await run(id, () => c.save({ ...draft }))) list.drafts.delete(id);
          },
        },
        t('follow_save')
      ),
      this.controls(c, id),
    ]);
  }

  /** Under the fields: on or off, how the last update went, update now, remove. */
  controls(c: FollowedCalendar, id: string) {
    const isBusy = list.busy.has(id);
    const save = (attributes: Record<string, unknown>) => run(id, () => c.save(attributes));

    return m('.CalendarFollow-line', [
      m('label.checkbox', [
        m('input', { type: 'checkbox', checked: c.isEnabled(), disabled: isBusy, onchange: (e: any) => save({ isEnabled: e.target.checked }) }),
        ' ',
        t('follow_enabled'),
      ]),
      m('.CalendarFollow-status', { role: 'status', className: c.isEnabled() && c.state() === 'failed' ? 'is-failed' : '' }, this.status(c)),
      m('.CalendarFollow-buttons', [
        m(
          Button,
          {
            className: 'Button',
            icon: 'fas fa-rotate',
            disabled: !c.isEnabled() || isBusy || isRunning(c),
            onclick: () =>
              run(id, () =>
                app
                  .request({ method: 'POST', url: `${app.forum.attribute('apiUrl')}/${TYPE}/${id}/refresh` })
                  .then((r: any) => app.store.pushPayload(r))
              ),
          },
          t('follow_update')
        ),
        m(Button, {
          className: 'Button Button--icon CalendarAdmin-del',
          icon: 'fas fa-trash',
          'aria-label': tx('follow_remove', { calendar: c.name() }),
          title: tx('follow_remove', { calendar: c.name() }),
          disabled: isBusy,
          onclick: () => {
            if (confirm(tx('follow_remove_confirm', { calendar: c.name() }))) run(id, () => c.delete());
          },
        }),
      ]),
    ]);
  }

  /** The last update, how many events there are, and why it failed. */
  status(c: FollowedCalendar) {
    if (!c.isEnabled()) return t('follow_off');
    if (c.state() === 'waiting') return t('follow_waiting');
    if (c.state() === 'updating') return t('follow_updating');

    const updated = c.updatedAt();
    const count = updated
      ? [
          t('follow_updated', { time: humanTime(updated) }),
          ' · ',
          t('follow_events', { count: c.eventCount() }),
          c.skippedCount() ? [' · ', t('follow_skipped', { count: c.skippedCount() })] : null,
        ]
      : null;
    if (c.state() !== 'failed') return count;

    const [reason, status] = String(c.error()).split(':');

    return [
      m('strong', t('follow_error_' + reason, { status })),
      ' ',
      t('follow_retry', { time: when(c.nextAt()!) }),
      count ? m('.CalendarFollow-kept', [t('follow_kept'), ' ', count]) : null,
    ];
  }

  newRow() {
    const draft = list.fresh;

    return m('.CalendarAdmin-category.CalendarAdmin-new.CalendarFollow-row', { key: 'new' }, [
      this.fields(draft),
      m(
        Button,
        {
          className: 'Button Button--primary',
          icon: 'fas fa-plus',
          loading: list.busy.has('new'),
          disabled: !draft.name.trim() || !draft.url.trim(),
          onclick: async () => {
            if (await run('new', () => app.store.createRecord(TYPE).save({ ...draft }))) list.fresh = blank(all().length);
          },
        },
        t('follow_add')
      ),
    ]);
  }

  fields(draft: Draft) {
    const field = (key: 'name' | 'url', more: object) =>
      m('input.FormControl', {
        value: draft[key],
        placeholder: tx('follow_' + key),
        'aria-label': tx('follow_' + key),
        oninput: (e: any) => (draft[key] = e.target.value),
        ...more,
      });

    return [
      swatch(draft),
      field('name', { className: 'CalendarFollow-name', maxlength: 100 }),
      field('url', { className: 'CalendarFollow-url', dir: 'ltr', inputmode: 'url', autocapitalize: 'off', spellcheck: false, maxlength: 2000 }),
    ];
  }
}
