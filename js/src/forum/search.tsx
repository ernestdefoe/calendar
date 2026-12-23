import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import GlobalSearch from 'flarum/forum/components/GlobalSearch';
import type { GlobalSearchSource } from 'flarum/forum/components/GlobalSearch';
import SearchManager from 'flarum/common/SearchManager';
import LinkButton from 'flarum/common/components/LinkButton';
import extractText from 'flarum/common/utils/extractText';
import { hitGroups, hitLink } from './components/eventRow';
import { searchEvents, type EventHit } from '../common/api';

declare const m: any;
const t = (k: string, p?: any): any => app.translator.trans('ernestdefoe-calendar.forum.' + k, p);

/** Long enough to search for, by the forum's own rule. */
export const searchable = (query: string): boolean => query.trim().length >= SearchManager.minSearchLength();

/**
 * The "Events" tab of the forum's search window. The server only returns
 * events the visitor may see, in the order they are shown.
 */
class EventsSearchSource implements GlobalSearchSource {
  resource = 'calendar-events';

  private results = new Map<string, EventHit[]>();

  title(): string {
    return extractText(t('search_tab'));
  }

  isCached(query: string): boolean {
    return this.results.has(query.toLowerCase());
  }

  async search(query: string, limit: number): Promise<void> {
    try {
      this.results.set(query.toLowerCase(), (await searchEvents(query, limit)).hits);
    } catch (e) {
      // Flarum has shown the error; left uncached, typing on asks again.
    }
  }

  view(query: string): any[] {
    return hitGroups(this.results.get(query.toLowerCase()) || []).flatMap(({ heading, hits }) => [
      m('li.Dropdown-header', heading),
      ...hits.map((hit) => m('li.CalendarSearchResult', { 'data-index': this.resource + hit.id }, hitLink(hit, query))),
    ]);
  }

  /** "Upcoming" and "Past" take the place of core's one heading. */
  customGrouping(): boolean {
    return true;
  }

  fullPage(query: string): any {
    return m('li', m(LinkButton, { icon: 'fas fa-search', href: app.route('calendar', { q: query }) }, t('search_all', { query })));
  }

  /** Never asked: a result without data-id is followed by its own link. */
  gotoItem(): null {
    return null;
  }
}

export default function registerSearch(): void {
  extend(GlobalSearch.prototype, 'sourceItems', function (items: any) {
    if (app.forum.attribute('canViewForum')) items.add('calendar-events', new EventsSearchSource(), -5);
  });

  // Opened from the calendar, the window starts on its own tab. It is a lazy
  // chunk, so it is extended by path.
  override('flarum/common/components/SearchModal', 'defaultActiveSource', function (original: any) {
    return app.current.get('routeName') === 'calendar' ? 'calendar-events' : original();
  });
}
