import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.admin.' + k, p);
// Plain-text form, for attributes (aria-label, title).
const tx = (k: string, p: any = {}): string => app.translator.trans('ernestdefoe-calendar.admin.' + k, p, true);

interface Cat {
  id?: number;
  name: string;
  slug?: string;
  color: string;
  rsvp?: boolean;
  goingLabel?: string | null;
  interestedLabel?: string | null;
}

const api = (path: string) => app.forum.attribute('apiUrl') + path;
const PRESETS = ['#3b5bdb', '#e8590c', '#2f9e44', '#9c36b5', '#e03131', '#1098ad', '#f08c00', '#495057'];

// Module-level cache. The admin settings page re-runs customSetting's
// `() => m(CategoryManager)` on every redraw, which remounts this component — so
// fetching in oninit + redrawing would loop forever (perpetual spinner + request
// flood). Caching the loaded categories means a remounted instance shows them
// instantly and never re-fetches, breaking the loop.
let CACHE: Cat[] | null = null;

/**
 * In-place CRUD for event categories, rendered inside the extension's settings
 * page. Talks straight to the JSON API (admin-guarded) so it needs no store
 * models — keeping the extension's footprint small.
 */
export default class CategoryManager extends Component {
  loading = true;
  saving: Record<string | number, boolean> = {};
  cats: Cat[] = [];
  draft: Cat = { name: '', color: PRESETS[0] };

  oninit(vnode: any) {
    super.oninit(vnode);
    if (CACHE) {
      this.cats = CACHE;
      this.loading = false;
    } else {
      this.load();
    }
  }

  load() {
    this.loading = true;
    app
      .request<any>({ method: 'GET', url: api('/calendar/categories') })
      .then((res: any) => {
        this.cats = CACHE = res.data || [];
        this.loading = false;
        m.redraw();
      })
      .catch(() => {
        this.cats = CACHE = [];
        this.loading = false;
        m.redraw();
      });
  }

  view() {
    return m('.CalendarAdmin', [
      m('label.FormLabel', t('categories')),
      m('p.helpText', t('categories_help')),

      this.loading ? m(LoadingIndicator) : m('.CalendarAdmin-categories', [...this.cats.map((c) => this.row(c)), this.newRow()]),
    ]);
  }

  row(c: Cat) {
    // Icon-only buttons: the label is what a screen reader announces and what
    // the tooltip shows (a bare tick did not say "save").
    const save = tx('category_save');
    const del = tx('category_delete');

    return m('.CalendarAdmin-category', { key: c.id }, [
      this.swatch(c),
      m('input.FormControl', { value: c.name, 'aria-label': tx('category_name'), oninput: (e: any) => (c.name = e.target.value) }),
      Button.component({
        className: 'Button Button--icon',
        icon: 'fas fa-check',
        'aria-label': save,
        title: save,
        loading: !!this.saving[c.id!],
        disabled: !c.name.trim(),
        onclick: () => this.save(c),
      }),
      Button.component({
        className: 'Button Button--icon CalendarAdmin-del',
        icon: 'fas fa-trash',
        'aria-label': del,
        title: del,
        onclick: () => this.remove(c),
      }),
      this.rsvpOptions(c),
    ]);
  }

  /**
   * RSVP buttons on or off for the category, and their wording (blank = the default).
   *
   * These save the category themselves, as soon as they change. Sitting under the
   * settings, they looked like part of the page's "Save Changes", which never
   * sends categories: an unticked box was lost on reload (flavour1, d/39 #45).
   */
  rsvpOptions(c: Cat) {
    const on = c.rsvp !== false;
    const autosave = () => c.id && c.name.trim() && this.save(c);
    const label = (key: 'goingLabel' | 'interestedLabel', placeholder: string) =>
      m('input.FormControl', {
        value: c[key] || '',
        placeholder,
        maxlength: 50,
        disabled: !on,
        'aria-label': tx('category_label_aria', { label: placeholder }),
        oninput: (e: any) => (c[key] = e.target.value),
        // change fires once, when the field is left after an edit.
        onchange: autosave,
      });

    return m('.CalendarAdmin-rsvp', [
      m('label.checkbox', [
        m('input', {
          type: 'checkbox',
          checked: on,
          onchange: (e: any) => {
            c.rsvp = e.target.checked;
            autosave();
          },
        }),
        ' ',
        t('category_rsvp'),
      ]),
      label('goingLabel', tx('category_going_label')),
      label('interestedLabel', tx('category_interested_label')),
    ]);
  }

  newRow() {
    const d = this.draft;
    // Keyed like the rows above it — a fragment can't mix keyed + unkeyed
    // children (Mithril throws "all have keys or none"), which crashed the render.
    return m('.CalendarAdmin-category.CalendarAdmin-new', { key: 'new' }, [
      this.swatch(d),
      m('input.FormControl', { value: d.name, placeholder: t('category_add'), oninput: (e: any) => (d.name = e.target.value) }),
      Button.component(
        {
          className: 'Button Button--primary',
          icon: 'fas fa-plus',
          loading: !!this.saving['new'],
          disabled: !d.name.trim(),
          onclick: () => this.create(),
        },
        t('category_add')
      ),
    ]);
  }

  swatch(c: Cat) {
    return m('.CalendarAdmin-swatchWrap', [
      m('span.CalendarAdmin-swatch', { style: { background: c.color } }),
      m('input.CalendarAdmin-color', {
        type: 'color',
        value: c.color,
        'aria-label': tx('category_color'),
        oninput: (e: any) => (c.color = e.target.value),
      }),
      m(
        '.CalendarAdmin-presets',
        PRESETS.map((p) =>
          m('button.CalendarAdmin-preset', {
            type: 'button',
            style: { background: p },
            'aria-label': tx('category_preset', { color: p }),
            title: p,
            onclick: () => (c.color = p),
          })
        )
      ),
    ]);
  }

  save(c: Cat) {
    this.saving[c.id!] = true;
    app
      .request({
        method: 'PATCH',
        url: api('/calendar/categories/' + c.id),
        body: {
          data: {
            attributes: {
              name: c.name,
              color: c.color,
              rsvp: c.rsvp !== false,
              goingLabel: c.goingLabel || '',
              interestedLabel: c.interestedLabel || '',
            },
          },
        },
      })
      .then(() => {
        this.saving[c.id!] = false;
        app.alerts.show({ type: 'success' }, t('category_saved'));
        m.redraw();
      })
      .catch(() => {
        this.saving[c.id!] = false;
        m.redraw();
      });
  }

  create() {
    this.saving['new'] = true;
    app
      .request<any>({
        method: 'POST',
        url: api('/calendar/categories'),
        body: { data: { attributes: { name: this.draft.name, color: this.draft.color } } },
      })
      .then((res: any) => {
        this.cats.push(res.data);
        CACHE = this.cats;
        this.draft = { name: '', color: PRESETS[this.cats.length % PRESETS.length] };
        this.saving['new'] = false;
        m.redraw();
      })
      .catch(() => {
        this.saving['new'] = false;
        m.redraw();
      });
  }

  remove(c: Cat) {
    if (!confirm(t('category_delete_confirm') as any)) return;
    app
      .request({ method: 'DELETE', url: api('/calendar/categories/' + c.id) })
      .then(() => {
        this.cats = CACHE = this.cats.filter((x) => x !== c);
        m.redraw();
      })
      .catch(() => {});
  }
}
