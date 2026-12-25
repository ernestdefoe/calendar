import app from 'flarum/forum/app';
import Modal, { IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import Avatar from 'flarum/common/components/Avatar';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type Mithril from 'mithril';
import { birthdaysOn } from '../../common/api';
import { dateLoc, eventDate } from '../../common/dates';
import { asUser } from '../../common/users';

const t = (k: string): any => app.translator.trans('ernestdefoe-calendar.forum.' + k);

interface BirthdaysAttrs extends IInternalModalAttrs {
  /** "2026-12-25" */
  date: string;
}

/** The members behind a birthday line on the calendar. */
export default class BirthdaysModal extends Modal<BirthdaysAttrs> {
  people: Awaited<ReturnType<typeof birthdaysOn>>['people'] = [];
  more = false;
  loading = true;

  oninit(vnode: Mithril.Vnode<BirthdaysAttrs, this>) {
    super.oninit(vnode);
    this.load();
  }

  load() {
    this.loading = true;
    birthdaysOn(this.attrs.date, this.people.length)
      .then(({ people, more }) => {
        this.people.push(...people);
        this.more = more;
      })
      .catch(() => {
        // Flarum has already shown the error.
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  className() {
    return 'CalendarBirthdays Modal--small';
  }

  title() {
    return ['🎂 ', t('birthdays_title'), this.day()];
  }

  day() {
    const day = eventDate({ allDay: true }, this.attrs.date + 'T00:00:00Z');

    return m('span.CalendarBirthdays-date', day.toLocaleDateString(dateLoc(), { month: 'long', day: 'numeric' }));
  }

  content() {
    return m('.Modal-body', [
      // On a phone the title is a bar of one line, so the date goes under it.
      this.day(),
      m(
        'ul.CalendarBirthdays-list',
        this.people.map((p) => {
          const user = asUser(p.userId, p);

          return m('li', { key: p.userId }, [
            m(Link, { className: 'CalendarBirthdays-user', href: app.route.user(user), onclick: () => app.modal.close() }, [
              m(Avatar, { user, className: 'notranslate' }),
              m('span', user.displayName()),
            ]),
          ]);
        })
      ),
      this.loading
        ? m(LoadingIndicator, { display: 'block' })
        : this.more
          ? m(Button, { className: 'Button Button--block', onclick: () => this.load() }, t('search_more'))
          : null,
    ]);
  }
}
