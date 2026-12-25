import app from 'flarum/forum/app';
import { invalidate } from './widgetData';
import type { BasicUser } from './users';

/** A serialized event (mirrors ErnestDefoe\Calendar\Api\EventSerializer). */
export interface CalEvent {
  id: number;
  title: string;
  slug: string;
  description?: string | null;
  /** The description formatted like a post (show endpoint, when the admin turned it on). */
  descriptionHtml?: string | null;
  start: string;
  end?: string | null;
  allDay: boolean;
  timezone: string;
  location?: string | null;
  url?: string | null;
  coverUrl?: string | null;
  rrule?: string | null;
  recurring: boolean;
  occurrence?: string | null;
  category?: CalCategory | null;
  author?: { id: number; username: string; displayName: string; avatarUrl: string } | null;
  /** The "Organized by" name a manager set; null = the author. */
  organizer?: string | null;
  discussionId?: number | null;
  rsvp: { going: number; interested: number; mine: string | null; attendees?: RsvpAttendees };
  canEdit: boolean;
  icalUrl: string;
  googleUrl: string;
  /** From a followed calendar: read-only, with this calendar's name on it. */
  calendar?: string;
  /** Not an event but the birthdays of a day, "2026-12-25". */
  birthdays?: string;
}

/** What the calendar page shows beside the forum's own events (ErnestDefoe\Calendar\Layers). */
export interface Layers {
  /** null when this visitor gets no birthdays at all. */
  birthdays: { date: string; count: number; name: string | null }[] | null;
  followed: (Pick<CalEvent, 'title' | 'description' | 'start' | 'end' | 'allDay' | 'location' | 'url'> & { calendarId: number })[];
  calendars: { id: number; name: string; color: string }[];
}

/** The filter's values for birthdays and followed calendars; no category's slug begins like that. */
export const LAYER = '~';

/**
 * An event as a search result: once, on its next date (or its last, when over).
 * `excerpt` is the part of the description that matched, if any did.
 */
export type EventHit = Pick<CalEvent, 'id' | 'title' | 'start' | 'end' | 'allDay' | 'recurring' | 'location' | 'category'> & {
  past: boolean;
  excerpt: string | null;
};

export interface RsvpAttendee extends BasicUser {
  id: number;
  /** Main WoW character from ernestdefoe/armory, when installed. */
  character?: { name: string; class: string | null; spec: string | null; itemLevel: number | null; level: number | null } | null;
}

export interface RsvpAttendees {
  going: RsvpAttendee[];
  interested: RsvpAttendee[];
}

export interface CalCategory {
  id: number;
  name: string;
  slug: string;
  color: string;
  /** RSVP buttons on (the default) or off for this category's events. */
  rsvp?: boolean;
  goingLabel?: string | null;
  interestedLabel?: string | null;
}

export interface UserActivity {
  userId: number;
  days: Record<string, number>;
  streak: { current: number; longest: number };
  total: number;
  activeDays: number;
  max: number;
}

export interface PulseLeader extends BasicUser {
  userId: number;
  count: number;
}

export interface ForumPulse {
  days: Record<string, number>;
  total: number;
  max: number;
  leaders: PulseLeader[];
  leaderDays: number;
}

export interface Memory {
  id: number;
  title: string;
  slug: string;
  createdAt: string;
  yearsAgo: number;
  commentCount: number;
  participantCount: number;
}

export interface Celebrant extends BasicUser {
  userId: number;
  type: 'birthday' | 'anniversary';
  years?: number;
}

const api = (path: string) => app.forum.attribute('apiUrl') + path;
export const base = () => app.forum.attribute<string>('baseUrl');

export function onThisDay(limit = 6): Promise<Memory[]> {
  return app.request<any>({ method: 'GET', url: api('/calendar/onthisday?limit=' + limit) }).then((r: any) => r.data);
}

export function celebrations(): Promise<Celebrant[]> {
  return app.request<any>({ method: 'GET', url: api('/calendar/celebrations') }).then((r: any) => r.data);
}

/** Absolute URL for a server path the serializer handed us (e.g. an .ics path). */
export const abs = (path: string) => base().replace(/\/$/, '') + '/' + path.replace(/^\//, '');
export const feedUrl = () => abs('calendar/feed.ics');

export function userActivity(userId: number): Promise<UserActivity> {
  return app.request<any>({ method: 'GET', url: api('/calendar/activity/' + userId) }).then((r: any) => r.data);
}

export function forumPulse(opts: { days?: number; leaderDays?: number; limit?: number } = {}): Promise<ForumPulse> {
  const qs = new URLSearchParams();
  if (opts.days) qs.set('days', String(opts.days));
  if (opts.leaderDays) qs.set('leaderDays', String(opts.leaderDays));
  if (opts.limit) qs.set('limit', String(opts.limit));
  const s = qs.toString();
  return app.request<any>({ method: 'GET', url: api('/calendar/pulse' + (s ? '?' + s : '')) }).then((r: any) => r.data);
}

export function listEvents(
  from: Date,
  to: Date,
  category?: string,
  layers = false
): Promise<{ data: CalEvent[]; categories: CalCategory[]; layers?: Layers }> {
  const qs = new URLSearchParams({ from: from.toISOString(), to: to.toISOString() });
  if (category) qs.set('category', category);
  if (layers) qs.set('layers', '1');
  return app.request<any>({ method: 'GET', url: api('/calendar/events?' + qs.toString()) });
}

/** The members whose birthday the calendar shows on `date`, a page at a time. */
export function birthdaysOn(date: string, offset = 0): Promise<{ people: (BasicUser & { userId: number })[]; more: boolean }> {
  return app.request<any>({ method: 'GET', url: api('/calendar/birthdays'), params: { date, offset } }).then((r: any) => r.data);
}

/** One event; with `next`, a repeating one comes on its next date instead of its first. */
export function showEvent(id: number, next = false): Promise<CalEvent> {
  return app.request<any>({ method: 'GET', url: api('/calendar/events/' + id + (next ? '?next=1' : '')) }).then((r: any) => r.data);
}

/** Events matching `q`: coming up first, soonest first, then the ones that are over. */
export function searchEvents(q: string, limit: number, offset = 0, category = ''): Promise<{ hits: EventHit[]; more: boolean }> {
  return app
    .request<any>({
      method: 'GET',
      url: api('/calendar-events'),
      params: { filter: category ? { q, category } : { q }, page: { limit, offset } },
    })
    .then((r: any) => ({ hits: r.data.map((e: any) => ({ ...e.attributes, id: Number(e.id) })), more: !!r.links?.next }));
}

export function saveEvent(attrs: Record<string, unknown>, id?: number): Promise<CalEvent> {
  return app
    .request<any>({ method: id ? 'PATCH' : 'POST', url: api('/calendar/events' + (id ? '/' + id : '')), body: { data: { attributes: attrs } } })
    .then((r: any) => {
      invalidate('events:');
      return r.data;
    });
}

/** Start the comment thread for an event that has none. */
export function startDiscussion(id: number): Promise<CalEvent> {
  return app.request<any>({ method: 'POST', url: api('/calendar/events/' + id + '/discussion') }).then((r: any) => {
    invalidate('events:');
    return r.data;
  });
}

export function deleteEvent(id: number): Promise<unknown> {
  return app.request({ method: 'DELETE', url: api('/calendar/events/' + id) }).then((r) => {
    invalidate('events:');
    return r;
  });
}

export function rsvp(id: number, status: string): Promise<CalEvent['rsvp']> {
  return app.request<any>({ method: 'POST', url: api('/calendar/events/' + id + '/rsvp'), body: { data: { status } } }).then((r: any) => {
    invalidate('events:');
    return r.data;
  });
}

export function listCategories(): Promise<CalCategory[]> {
  return app.request<any>({ method: 'GET', url: api('/calendar/categories') }).then((r: any) => r.data);
}

export function saveCategory(attrs: Record<string, unknown>, id?: number): Promise<CalCategory> {
  return app
    .request<any>({ method: id ? 'PATCH' : 'POST', url: api('/calendar/categories' + (id ? '/' + id : '')), body: { data: { attributes: attrs } } })
    .then((r: any) => r.data);
}

export function deleteCategory(id: number): Promise<unknown> {
  return app.request({ method: 'DELETE', url: api('/calendar/categories/' + id) });
}
