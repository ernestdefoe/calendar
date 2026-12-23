import app from 'flarum/forum/app';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import { onThisDay, type Memory } from '../../common/api';
import { bind } from '../../common/widgetData';
import { transNum } from '../../common/dates';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

/**
 * "On this day" — popular threads from today's date in years past. Self-contained
 * POJO so it works on the stock index, a Bespoke widget, or a Page Builder block.
 * attrs: { title, count }.
 */
const OnThisDayWidget = {
  oninit(this: any, vnode: any) {
    if (!app.forum.attribute('canViewCalendarMemories')) return;

    const count = Math.max(1, Number((vnode.attrs || {}).count) || 6);
    bind<Memory[]>(this, 'memories', 'onthisday:' + count, () => onThisDay(count), []);
  },

  view(this: any, vnode: any) {
    // The server refuses the list as well; wherever it is placed, draw nothing.
    if (!app.forum.attribute('canViewCalendarMemories')) return null;

    const a = vnode.attrs || {};
    const title = a.title || t('memories_title');
    const memories: Memory[] | null = this.memories;

    return m('.CalMemories', [
      m('.CalMemories-head', [m('h4.CalMemories-title', ['🕰️ ', title])]),
      memories === null
        ? m('.CalMemories-loading', m(LoadingIndicator))
        : memories.length === 0
          ? m('p.CalMemories-empty', t('memories_empty'))
          : m(
              'ul.CalMemories-list',
              memories.map((mem) => row(mem))
            ),
    ]);
  },
};

function row(mem: Memory) {
  return m('li.CalMemories-item', [
    m('a.CalMemories-link', { href: app.route('discussion', { id: mem.id + (mem.slug ? '-' + mem.slug : '') }), oncreate: m.route.Link }, mem.title),
    m('span.CalMemories-meta', [
      m('span.CalMemories-years', transNum('memories_years_ago', { years: mem.yearsAgo })),
      ' · ',
      transNum('memories_replies', { count: mem.commentCount }),
    ]),
  ]);
}

export default OnThisDayWidget;
