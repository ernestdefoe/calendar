import Model from 'flarum/common/Model';

/** A calendar of another site whose events show on this one (ErnestDefoe\Calendar\Follow\FollowedCalendar). */
export default class FollowedCalendar extends Model {
  name = Model.attribute<string>('name');
  url = Model.attribute<string>('url');
  color = Model.attribute<string>('color');
  isEnabled = Model.attribute<boolean>('isEnabled');
  state = Model.attribute<'waiting' | 'updating' | 'failed' | 'updated'>('state');
  /** Why the last update failed: "no_answer", "status:404". */
  error = Model.attribute<string | null>('error');
  eventCount = Model.attribute<number>('eventCount');
  skippedCount = Model.attribute<number>('skippedCount');
  updatedAt = Model.attribute('updatedAt', Model.transformDate);
  nextAt = Model.attribute('nextAt', Model.transformDate);
}
