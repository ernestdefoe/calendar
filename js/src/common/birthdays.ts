declare const flarum: any;

/**
 * Whether datlechin/flarum-birthdays is enabled on the forum. Members enter
 * their birthday there then, and Calendar shows those instead of its own.
 */
export function birthdaysExtension(): boolean {
  return 'datlechin-birthdays' in (flarum?.extensions ?? {});
}
