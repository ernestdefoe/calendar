import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';
import CategoryManager from './components/CategoryManager';
import FollowedCalendars from './components/FollowedCalendars';
import FollowedCalendar from './models/FollowedCalendar';
import { hasFofWidgets } from '../common/registerFofWidget';
import { birthdaysExtension } from '../common/birthdays';
import { CALENDARS, NUMERALS } from '../common/calendarSystem';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import Link from 'flarum/common/components/Link';

declare const m: any;
declare const flarum: any;
const t = (k: string) => app.translator.trans('ernestdefoe-calendar.admin.' + k);

/**
 * `{ id: label }` for a store type, for a multi-select's options. The label
 * is read with `label`, because models name it differently.
 *
 * 🚨 2.3.0 called `model.name()` on groups, and a Group has no name() — it
 * has nameSingular()/namePlural(). The throw took the whole Calendar settings
 * page down with it. Reported by jslirola on discuss.flarum.org.
 */
function options(type: string, label: (model: any) => string, keep: (model: any) => boolean = () => true): Record<string, string> {
  const out: Record<string, string> = {};
  app.store
    .all(type)
    .filter(keep)
    .forEach((model: any) => (out[model.id()] = label(model)));
  return out;
}

/**
 * The ids saved in a list setting, as strings. Reads a JSON list, and also a
 * single id or a comma-separated string, so a value saved by hand or by an
 * older build still shows ticked instead of crashing the page.
 */
function savedIds(raw: string | null | undefined): string[] {
  let v: any = raw;
  try {
    v = JSON.parse(String(raw ?? ''));
  } catch (e) {
    // not JSON: a bare "4,5" — split it below
  }
  const list = Array.isArray(v) ? v : String(v ?? '').split(',');
  return list.map((x: any) => String(x).trim()).filter((x: string) => x && x !== 'null');
}

/**
 * A ticked list for "these groups" / "these tags" settings. Core's
 * multi-select is a dropdown, which reads as pick-one (RelicSystem,
 * discuss.flarum.org/d/39377/56); a row of checkboxes says "pick any".
 * Called with `this` = the settings page, so Save and dirty-tracking work
 * through its own setting stream. Saved as a JSON list, like before.
 */
function checkboxList(key: string, label: any, help: any, opts: () => Record<string, string>) {
  const id = key.replace(/\W/g, '-');

  return function (this: any) {
    const stream = this.setting(key, '[]');
    const selected = savedIds(stream());
    const set = (v: string, on: boolean) => stream(JSON.stringify(on ? [...selected, v] : selected.filter((x) => x !== v)));

    // Plain `label.checkbox` rows, as core draws its radio settings; core's
    // Checkbox component is a ✕/✓ toggle, which reads as on/off, not pick-any.
    return m('.Form-group.CalCheckList', { role: 'group', 'aria-labelledby': id }, [
      m('label', { id }, label),
      m('.helpText', help),
      m(
        '.CalCheckList-items',
        Object.entries(opts()).map(([value, name]) =>
          m('label.checkbox', { key: value }, [
            m('input', { type: 'checkbox', checked: selected.includes(value), onchange: (e: any) => set(value, e.target.checked) }),
            ' ',
            name,
          ])
        )
      ),
    ]);
  };
}

/*
 * With fof/forum-widgets-core enabled, its widget manager decides where each
 * calendar widget goes (or whether it shows at all), and the sidebar mounts
 * these toggles drive stand aside — so a toggle there would do nothing.
 */
const unlessWidgetCore = (config: any) => (hasFofWidgets() ? null : config);

// Groups are in the admin payload; tags are not, so ask for them once.
let tagsRequested = false;
function tagOptions(): Record<string, string> {
  if (!('flarum-tags' in flarum.extensions)) return {};
  if (!tagsRequested && !app.store.all('tags').length) {
    tagsRequested = true;
    app.store.find('tags').then(() => m.redraw());
  }
  return options('tags', (tag: any) => tag.name());
}

export default [
  new Extend.Store().add('followed-calendars', FollowedCalendar),

  new Extend.Admin()
    .setting(() => ({
      setting: 'ernestdefoe-calendar.default_view',
      type: 'select',
      label: t('default_view'),
      options: { month: t('view_month_opt'), week: t('view_week_opt'), day: t('view_day_opt'), list: t('view_list_opt') },
      default: 'month',
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.week_starts_on',
      type: 'select',
      label: t('week_starts_on'),
      options: { '0': t('week_sunday'), '1': t('week_monday') },
      default: '0',
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.date_order',
      type: 'select',
      label: t('date_order'),
      help: t('date_order_help'),
      options: { auto: t('date_order_auto'), dmy: t('date_order_dmy'), mdy: t('date_order_mdy') },
      default: 'auto',
    }))
    // While Astrolabe is enabled it sets the calendar for the whole forum and
    // Calendar follows it: these three settings give way to a notice saying
    // so. Their values are kept, so Calendar picks them up again without it.
    .customSetting(() =>
      astrolabeOn()
        ? m('.Form-group.CalendarAdmin-astrolabe', [
            m('p.helpText', t('astrolabe_notice')),
            m(Link, { className: 'Button', href: app.route('extension', { id: 'ernestdefoe-astrolabe' }) }, t('astrolabe_open')),
          ])
        : null
    )
    .setting(() =>
      astrolabeOn()
        ? null
        : {
            setting: 'ernestdefoe-calendar.calendar_system',
            type: 'select',
            label: t('calendar_system'),
            help: t('calendar_system_help'),
            options: calendarOptions(),
          }
    )
    .setting(() =>
      astrolabeOn()
        ? null
        : {
            setting: 'ernestdefoe-calendar.numerals',
            type: 'select',
            label: t('numerals'),
            help: t('numerals_help'),
            options: Object.fromEntries(NUMERALS.map((n) => [n, String(t('numerals_' + n))])),
          }
    )
    .setting(() =>
      astrolabeOn()
        ? null
        : {
            setting: 'ernestdefoe-calendar.second_calendar',
            type: 'select',
            label: t('second_calendar'),
            help: t('second_calendar_help'),
            options: { none: t('second_calendar_none'), ...calendarOptions() },
          }
    )
    .setting(() => ({
      setting: 'ernestdefoe-calendar.location_mode',
      type: 'select',
      label: t('location_mode'),
      help: t('location_mode_help'),
      options: {
        google: t('location_google'),
        apple: t('location_apple'),
        osm: t('location_osm'),
        text: t('location_text'),
        off: t('location_off'),
      },
      default: 'google',
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.event_discussions',
      type: 'boolean',
      label: t('event_discussions'),
      help: t('event_discussions_help'),
      default: false,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.event_discussion_author',
      type: 'text',
      label: t('event_discussion_author'),
      help: t('event_discussion_author_help'),
      placeholder: t('event_discussion_author_placeholder'),
    }))
    .setting(() =>
      'flarum-tags' in (flarum?.extensions ?? {})
        ? checkboxList('ernestdefoe-calendar.event_discussion_tags', t('event_discussion_tags'), t('event_discussion_tags_help'), tagOptions)
        : null
    )
    .setting(() => ({
      setting: 'ernestdefoe-calendar.hide_nav_link',
      type: 'boolean',
      label: t('hide_nav_link'),
      help: t('hide_nav_link_help'),
      default: false,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.sidebar_add_event',
      type: 'boolean',
      label: t('sidebar_add_event'),
      help: t('sidebar_add_event_help'),
      default: false,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.show_subscribe',
      type: 'boolean',
      label: t('show_subscribe'),
      help: t('show_subscribe_help'),
      default: true,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.show_export_buttons',
      type: 'boolean',
      label: t('show_export_buttons'),
      default: true,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.show_countdown',
      type: 'boolean',
      label: t('show_countdown'),
      default: true,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.rsvp_enabled',
      type: 'boolean',
      label: t('rsvp_enabled'),
      help: t('rsvp_enabled_help'),
      default: true,
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.format_descriptions',
      type: 'boolean',
      label: t('format_descriptions'),
      help: t('format_descriptions_help'),
      default: false,
    }))
    .setting(() =>
      unlessWidgetCore({
        setting: 'ernestdefoe-calendar.show_index_widget',
        type: 'boolean',
        label: t('show_index_widget'),
        default: true,
      })
    )
    .setting(() => ({
      setting: 'ernestdefoe-calendar.index_widget_count',
      type: 'number',
      label: t('index_widget_count'),
      default: 5,
    }))
    .setting(() =>
      unlessWidgetCore({
        setting: 'ernestdefoe-calendar.show_pulse_widget',
        type: 'boolean',
        label: t('show_pulse_widget'),
        help: t('show_pulse_widget_help'),
        default: true,
      })
    )
    .setting(() =>
      // Guests and Members are not stored as memberships, so they cannot be
      // matched — and leaving out every member would empty the pulse anyway.
      checkboxList('ernestdefoe-calendar.pulse_exclude_groups', t('pulse_exclude_groups'), t('pulse_exclude_groups_help'), () =>
        options(
          'groups',
          (g: any) => g.namePlural(),
          (g: any) => !['2', '3'].includes(g.id())
        )
      )
    )
    .setting(() => ({
      setting: 'ernestdefoe-calendar.pulse_exclude_users',
      type: 'text',
      label: t('pulse_exclude_users'),
      help: t('pulse_exclude_users_help'),
      placeholder: 'newsbot, rss-feed',
    }))
    .setting(() => ({
      setting: 'ernestdefoe-calendar.show_profile_heatmap',
      type: 'boolean',
      label: t('show_profile_heatmap'),
      default: true,
    }))
    .setting(() =>
      unlessWidgetCore({
        setting: 'ernestdefoe-calendar.show_memories_widget',
        type: 'boolean',
        label: t('show_memories_widget'),
        default: true,
      })
    )
    .setting(() =>
      'flarum-tags' in (flarum?.extensions ?? {})
        ? checkboxList('ernestdefoe-calendar.onthisday_exclude_tags', t('onthisday_exclude_tags'), t('onthisday_exclude_tags_help'), tagOptions)
        : null
    )
    .setting(() =>
      unlessWidgetCore({
        setting: 'ernestdefoe-calendar.show_celebrations_widget',
        type: 'boolean',
        label: t('show_celebrations_widget'),
        default: true,
      })
    )
    .setting(() => ({
      setting: 'ernestdefoe-calendar.calendar_birthdays',
      type: 'boolean',
      label: t('calendar_birthdays'),
      help: t(birthdaysExtension() ? 'calendar_birthdays_help_extension' : 'calendar_birthdays_help'),
    }))
    // Only while that extension is on, and birthdays are on in the calendar:
    // `this` is the settings page, so it comes and goes with the switch above.
    .setting(() =>
      birthdaysExtension()
        ? function (this: any) {
            return boolval(this.setting('ernestdefoe-calendar.calendar_birthdays')())
              ? this.buildSettingComponent({
                  setting: 'ernestdefoe-calendar.hide_birthdays_link',
                  type: 'boolean',
                  label: t('hide_birthdays_link'),
                  help: t('hide_birthdays_link_help'),
                })
              : null;
          }
        : null
    )
    // All three start at Everyone, who had these widgets before there was a permission.
    .permission(() => ({ icon: 'fas fa-heart-pulse', label: t('permission_pulse'), permission: 'calendar.viewPulse', allowGuest: true }), 'view')
    .permission(
      () => ({ icon: 'fas fa-clock-rotate-left', label: t('permission_memories'), permission: 'calendar.viewMemories', allowGuest: true }),
      'view'
    )
    .permission(
      () => ({ icon: 'fas fa-cake-candles', label: t('permission_celebrations'), permission: 'calendar.viewCelebrations', allowGuest: true }),
      'view'
    )
    .permission(() => ({ icon: 'fas fa-calendar-plus', label: t('permission_create'), permission: 'calendar.create' }), 'start')
    .permission(() => ({ icon: 'fas fa-calendar-check', label: t('permission_manage'), permission: 'calendar.manage' }), 'moderate')
    // Custom component (category CRUD) on the same settings page — the Flarum 2
    // declarative replacement for app.extensionData.for(...).registerSetting().
    .customSetting(() => m(CategoryManager), -10)
    .customSetting(() => m(FollowedCalendars), -11),
];

/** A switch's value: saved ones come as "1" and "0", one just clicked as a boolean. */
function boolval(value: any): boolean {
  return !!value && value !== '0';
}

/** The calendar systems, by their Intl names, labelled in the admin's language. */
function calendarOptions(): Record<string, string> {
  return Object.fromEntries(CALENDARS.map((c) => [c, String(t('calendar_' + c.replace('-', '_')))]));
}

/** Whether ernestdefoe/astrolabe, which sets the calendar forum-wide, is enabled. */
function astrolabeOn(): boolean {
  return isExtensionEnabled('ernestdefoe-astrolabe');
}
