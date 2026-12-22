export type Unit = 'd' | 'h' | 'm' | 's';

export const UNITS: Unit[] = ['d', 'h', 'm', 's'];

/**
 * The time left as days, hours, minutes and seconds, and which of them to show:
 * empty units are dropped from the front only. One in the middle stays
 * ("1 day 00 hrs 16 min"), or the clock would jump about and read as 1:16.
 * Seconds always show.
 */
export function timeLeft(ms: number): { unit: Unit; value: number; shown: boolean }[] {
  const secs = Math.max(0, Math.floor(ms / 1000));
  const values = [Math.floor(secs / 86400), Math.floor((secs % 86400) / 3600), Math.floor((secs % 3600) / 60), secs % 60];
  const first = values.findIndex((v) => v > 0);

  return UNITS.map((unit, i) => ({ unit, value: values[i], shown: unit === 's' || (first !== -1 && i >= first) }));
}
