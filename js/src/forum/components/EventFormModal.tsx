import app from 'flarum/forum/app';
import Modal, { IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import CalendarDateInput from './CalendarDateInput';
import { saveEvent, listCategories, type CalEvent, type CalCategory } from '../../common/api';
import { toLocalInput, eventDate } from '../../common/dates';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);
// The admin can switch the location field off; it is then neither shown nor sent.
const locationOn = () => app.forum.attribute('ernestdefoe-calendar.locationMode') !== 'off';

interface FormAttrs extends IInternalModalAttrs {
  event?: CalEvent;
  day?: Date;
  onsave?: (ev: CalEvent) => void;
}

/** Create / edit an event. Pass `attrs.event` to edit; `attrs.onsave(ev)` fires on success. */
export default class EventFormModal extends Modal<FormAttrs> {
  data!: Record<string, any>;
  categories: CalCategory[] = [];
  uploading = false;
  // "Choose from my uploads": the member's own fof/upload images.
  browsing = false;
  uploads: { url: string; name: string }[] | null = null;
  uploadsNext: string | null = null;
  uploadsError = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    const ev: CalEvent | undefined = this.attrs.event;
    // Default start: a clicked day/slot if provided, else the next whole hour.
    /*
     * 🚨 A bare 'YYYY-MM-DD' string is parsed as UTC midnight by the spec, which
     * is the PREVIOUS day for anybody west of UTC. The month grid passes a real
     * Date so this is safe today, but a caller passing a date string would seed
     * the form a day out with nothing to show for it.
     */
    const now = this.attrs.day ? asLocalDate(this.attrs.day) : new Date();
    if (!this.attrs.day) {
      now.setMinutes(0, 0, 0);
      now.setHours(now.getHours() + 1);
    }
    const later = new Date(now.getTime() + 60 * 60 * 1000);

    this.data = ev
      ? {
          title: ev.title,
          description: ev.description || '',
          // eventDate: an all-day date read locally loaded a day early west
          // of Greenwich, and saving moved the event back a day each time.
          start: toLocalInput(eventDate(ev, ev.start)),
          end: ev.end ? toLocalInput(eventDate(ev, ev.end)) : '',
          allDay: ev.allDay,
          timezone: ev.timezone || guessTz(),
          location: ev.location || '',
          url: ev.url || '',
          coverUrl: ev.coverUrl || '',
          categoryId: ev.category?.id || '',
          organizerName: ev.organizer || '',
          repeat: freqOf(ev.rrule),
        }
      : {
          title: '',
          description: '',
          start: toLocalInput(now),
          end: toLocalInput(later),
          allDay: false,
          timezone: guessTz(),
          location: '',
          url: '',
          coverUrl: '',
          categoryId: '',
          organizerName: '',
          repeat: '',
        };

    listCategories()
      .then((c) => {
        this.categories = c;
        m.redraw();
      })
      .catch(() => {});
  }

  className() {
    return 'CalendarEventModal Modal--medium';
  }
  title() {
    return this.attrs.event ? t('edit_event') : t('add_event');
  }

  content() {
    const d = this.data;
    const field = (label: string, input: any) => m('.CalendarForm-field', [m('label.CalendarForm-label', label), input]);

    // Flarum 2's Modal does NOT wrap content() in a form (unlike 1.x), so we must
    // render our own <form> — otherwise the type="submit" button submits nothing
    // and "create" appears to do nothing.
    return m(
      '.Modal-body.CalendarForm',
      m('form.CalendarForm-form', { onsubmit: (e: Event) => this.onsubmit(e) }, [
        m('input.FormControl.CalendarForm-titleInput', {
          value: d.title,
          placeholder: t('field_title'),
          required: true,
          autofocus: true,
          oninput: (e: any) => (d.title = e.target.value),
        }),

        // ---- When ----
        m('.CalendarForm-section', [
          m('.CalendarForm-sectionTitle', [m('i.icon.fas.fa-clock'), ' ', t('section_when')]),
          m('label.CalendarForm-toggle', [
            m('input', {
              type: 'checkbox',
              checked: d.allDay,
              // 🚨 Switching All-day on must clear the time from the STORED value,
              // not just from what the inputs display. It used to set the flag
              // alone: the fields showed a bare date while d.start still held
              // '…T12:00' and d.end '…T10:00', so an end that looked equal to the
              // start was still an hour earlier underneath. Reported by ClaudiusH
              // as "on the UI the timestamp is removed, but internally still kept".
              onchange: (e: any) => {
                d.allDay = e.target.checked;
                if (d.allDay) {
                  d.start = d.start.slice(0, 10) + 'T00:00';
                  d.end = d.end ? d.end.slice(0, 10) + 'T00:00' : '';
                }
              },
            }),
            m('span.CalendarForm-toggleTrack'),
            m('span.CalendarForm-toggleLabel', t('field_all_day')),
          ]),
          m('.CalendarForm-grid', [
            field(
              t('field_start'),
              m(CalendarDateInput, {
                value: d.start,
                allDay: d.allDay,
                weekStart: weekStart(),
                label: t('field_start'),
                onchange: (v: string) => (d.start = v),
              })
            ),
            field(
              t('field_end'),
              m(CalendarDateInput, {
                value: d.end,
                allDay: d.allDay,
                weekStart: weekStart(),
                label: t('field_end'),
                optional: true,
                onchange: (v: string) => (d.end = v),
              })
            ),
          ]),
          field(
            t('field_repeat'),
            m('select.FormControl', { value: d.repeat, onchange: (e: any) => (d.repeat = e.target.value) }, [
              m('option', { value: '' }, t('repeat_none')),
              m('option', { value: 'DAILY' }, t('repeat_daily')),
              m('option', { value: 'WEEKLY' }, t('repeat_weekly')),
              m('option', { value: 'MONTHLY' }, t('repeat_monthly')),
              m('option', { value: 'YEARLY' }, t('repeat_yearly')),
            ])
          ),
        ]),

        // ---- Details ----
        m('.CalendarForm-section', [
          m('.CalendarForm-sectionTitle', [m('i.icon.fas.fa-circle-info'), ' ', t('section_details')]),
          locationOn()
            ? field(
                t('field_location'),
                m('input.FormControl', {
                  value: d.location,
                  placeholder: app.translator.trans('ernestdefoe-calendar.forum.location_placeholder', {}, true),
                  oninput: (e: any) => (d.location = e.target.value),
                })
              )
            : null,
          field(
            t('field_category'),
            // 🚨 `selected` on the options, not `value` on the select: the
            // categories arrive after the form opens, and Mithril sets a
            // select's value BEFORE it adds the options — so editing an event
            // showed "—" and saving wiped its category. Reported by RelicSystem.
            m('select.FormControl', { onchange: (e: any) => (d.categoryId = e.target.value) }, [
              m('option', { value: '', selected: !d.categoryId }, '—'),
              ...this.categories.map((c) => m('option', { value: c.id, selected: String(c.id) === String(d.categoryId) }, c.name)),
            ])
          ),
          field(t('field_url'), m('input.FormControl', { value: d.url, placeholder: 'https://…', oninput: (e: any) => (d.url = e.target.value) })),
          this.coverField(),
          field(t('field_description'), [
            m('textarea.FormControl', {
              rows: app.forum.attribute('ernestdefoe-calendar.formatDescriptions') ? 6 : 4,
              value: d.description,
              placeholder: t('field_description'),
              oninput: (e: any) => (d.description = e.target.value),
            }),
            app.forum.attribute('ernestdefoe-calendar.formatDescriptions') ? m('.helpText.CalendarForm-help', t('description_formatted')) : null,
          ]),
          // Calendar managers can name who runs the event (a club, or the
          // member it's for when someone else posted it).
          app.forum.attribute('canManageCalendar')
            ? field(t('field_organizer'), [
                m('input.FormControl', {
                  value: d.organizerName,
                  maxlength: 100,
                  placeholder: t('field_organizer_placeholder'),
                  oninput: (e: any) => (d.organizerName = e.target.value),
                }),
                m('.helpText.CalendarForm-help', t('field_organizer_help')),
              ])
            : null,
        ]),

        // ---- Actions ----
        m('.CalendarForm-actions', [
          Button.component({ className: 'Button', type: 'button', onclick: () => app.modal.close() }, t('cancel')),
          Button.component({ type: 'submit', className: 'Button Button--primary', icon: 'fas fa-check', loading: this.loading }, t('save')),
        ]),
      ])
    );
  }

  /**
   * Cover image control. With FoF Upload enabled (and the actor permitted), this
   * shows a real file picker; either way a plain URL field remains so covers work
   * without any extra extension installed.
   */
  coverField() {
    const d = this.data;
    const canUpload = !!app.forum.attribute('calendarCoverUploads');

    return m('.Form-group', [
      m('label', t('field_cover')),
      d.coverUrl
        ? m('.CalendarForm-cover', { style: { backgroundImage: `url("${String(d.coverUrl).replace(/"/g, '%22')}")` } }, [
            m(
              'button.Button.Button--icon.CalendarForm-coverRemove',
              { type: 'button', title: t('cover_remove'), onclick: () => (d.coverUrl = '') },
              m('i.fas.fa-times')
            ),
          ])
        : null,
      m('.CalendarForm-coverControls', [
        canUpload
          ? m('label.Button.CalendarForm-upload' + (this.uploading ? '.disabled' : ''), [
              m('i.Button-icon.fas.fa-upload'),
              m('span.Button-label', this.uploading ? t('cover_uploading') : t('cover_upload')),
              m('input', { type: 'file', accept: 'image/*', disabled: this.uploading, onchange: (e: any) => this.uploadCover(e) }),
            ])
          : null,
        canUpload
          ? m(
              'button.Button.CalendarForm-browse',
              { type: 'button', 'aria-expanded': this.browsing ? 'true' : 'false', onclick: () => this.toggleBrowse() },
              [m('i.Button-icon.fas.fa-images'), m('span.Button-label', this.browsing ? t('cover_browse_close') : t('cover_browse'))]
            )
          : null,
        m('input.FormControl', {
          value: d.coverUrl,
          placeholder: canUpload ? t('cover_or_url') : 'https://…/cover.jpg',
          oninput: (e: any) => (d.coverUrl = e.target.value),
        }),
      ]),
      this.browsing ? this.uploadsPanel() : null,
    ]);
  }

  uploadsPanel() {
    const list = this.uploads;
    if (this.uploadsError) return m('.CalendarForm-uploads', m('p.CalendarForm-uploadsNote', t('cover_browse_error')));
    if (!list) return m('.CalendarForm-uploads', m(LoadingIndicator, { size: 'small' }));

    return m('.CalendarForm-uploads', [
      list.length
        ? m(
            '.CalendarForm-uploadsGrid',
            list.map((f) =>
              m(
                'button.CalendarForm-uploadsItem' + (f.url === this.data.coverUrl ? '.is-active' : ''),
                {
                  key: f.url,
                  type: 'button',
                  title: f.name,
                  'aria-label': f.name,
                  onclick: () => {
                    this.data.coverUrl = f.url;
                    this.browsing = false;
                  },
                },
                m('img', { src: f.url, alt: '', loading: 'lazy' })
              )
            )
          )
        : this.uploadsNext
          ? null
          : m('p.CalendarForm-uploadsNote', t('cover_browse_empty')),
      this.uploadsNext
        ? Button.component(
            { className: 'Button Button--link', type: 'button', onclick: () => this.loadUploads(this.uploadsNext!) },
            t('cover_browse_more')
          )
        : null,
    ]);
  }

  toggleBrowse() {
    this.browsing = !this.browsing;
    if (this.browsing && !this.uploads) {
      this.loadUploads(app.forum.attribute('apiUrl') + '/fof/uploads?filter[user]=' + app.session.user!.id());
    }
  }

  /** One page of the member's fof/upload files; only images are offered. */
  loadUploads(url: string) {
    this.uploadsNext = null;
    this.uploadsError = false;
    app
      .request<any>({ method: 'GET', url, errorHandler: () => {} })
      .then(
        (res: any) => {
          const images = (res?.data || [])
            .map((f: any) => f.attributes || {})
            .filter((a: any) => String(a.type || '').startsWith('image/') && a.url)
            .map((a: any) => ({ url: a.url, name: a.baseName || '' }));
          this.uploads = [...(this.uploads || []), ...images];
          this.uploadsNext = res?.links?.next || null;
        },
        () => (this.uploadsError = true)
      )
      .then(() => m.redraw());
  }

  uploadCover(e: any) {
    const file = e.target?.files?.[0];
    if (!file) return;
    this.uploading = true;
    m.redraw();

    const body = new FormData();
    body.append('files[]', file);

    // Use Flarum's app.request rather than a raw fetch: it attaches the CSRF
    // token and sends cookies for us, and Mithril passes a FormData body through
    // untouched (no JSON encoding, browser sets the multipart boundary). We
    // suppress the generic request-error alert (errorHandler) and surface our own
    // cover-specific one instead; the two-arg then() keeps the cleanup running on
    // both success and failure.
    app
      .request<any>({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/fof/upload',
        body,
        errorHandler: () => {},
      })
      .then(
        (res: any) => {
          const f = res?.data?.[0]?.attributes || {};
          const url = f.url || f.relativeUrl || f.uploadUrl;
          if (url) this.data.coverUrl = url;
          else app.alerts.show({ type: 'error' }, t('cover_error'));
        },
        () => app.alerts.show({ type: 'error' }, t('cover_error'))
      )
      .then(() => {
        this.uploading = false;
        m.redraw();
      });
  }

  onsubmit(e: Event) {
    e.preventDefault();
    this.loading = true;
    const d = this.data;
    const attrs: Record<string, unknown> = {
      title: d.title,
      description: d.description,
      start: localToIso(d.start, d.allDay),
      end: d.end ? localToIso(d.end, d.allDay) : null,
      allDay: d.allDay,
      timezone: d.timezone,
      ...(locationOn() ? { location: d.location } : {}),
      url: d.url,
      coverUrl: d.coverUrl,
      categoryId: d.categoryId || null,
      ...(app.forum.attribute('canManageCalendar') ? { organizerName: d.organizerName } : {}),
      rrule: d.repeat ? 'FREQ=' + d.repeat : null,
    };

    saveEvent(attrs, this.attrs.event?.id)
      .then((ev) => {
        this.attrs.onsave?.(ev);
        app.modal.close();
        app.alerts.show({ type: 'success' }, t('saved'));
      })
      .catch(() => {
        this.loading = false;
        app.alerts.show({ type: 'error' }, t('save_error'));
        m.redraw();
      });
  }
}

function guessTz(): string {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
  } catch (e) {
    return 'UTC';
  }
}
function freqOf(rrule?: string | null): string {
  const m2 = /FREQ=([A-Z]+)/.exec(rrule || '');
  return m2 ? m2[1] : '';
}
/** A Date is used as-is; a 'YYYY-MM-DD' string is read as a LOCAL date. */
function asLocalDate(value: any): Date {
  if (value instanceof Date) return new Date(value.getTime());

  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value));
  if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));

  return new Date(value);
}

/**
 * A datetime-local string is local wall time → ISO (UTC).
 *
 * 🚨 An all-day event is a DATE, not an instant, and must never be run through
 * the reader's offset. It used to be: the oninput handlers append 'T00:00', and
 * `new Date('2026-12-29T00:00')` is parsed as LOCAL midnight while
 * `new Date('2026-12-29')` is parsed as UTC midnight — a difference the
 * ECMAScript spec requires. So a start that had been seeded from a clicked day
 * and an end the user had retyped were converted by two different rules, and
 * east of UTC the end landed an hour BEFORE the start. The server then refused
 * it with "The end must be after the start" on two dates that were the same
 * day, which is exactly what it looked like: nonsense.
 *
 * Pinning the date part to UTC midnight makes both ends of an all-day event
 * the same kind of value, and stops an all-day event drifting a day for
 * readers in another timezone.
 */
function localToIso(val: string, allDay: boolean): string {
  if (allDay) {
    return new Date(val.slice(0, 10) + 'T00:00:00Z').toISOString();
  }

  return new Date(val).toISOString();
}

/** The admin's first day of the week (0 = Sunday), for the date picker. */
function weekStart(): number {
  return app.forum.attribute<number>('ernestdefoe-calendar.weekStartsOn');
}
