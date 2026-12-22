import app from 'flarum/forum/app';
import { UNITS, timeLeft, type Unit } from '../common/countdown';
import { num, transNum } from '../common/dates';

/**
 * Live countdowns. The formatter renders `[countdown=…]` as an inert
 * `<span class="CalCountdown" data-deadline="…">label</span>` placeholder (server
 * output is cached, so the clock can't run there). One global 1s ticker scans the
 * DOM and turns every placeholder into a ticking timer — which also covers
 * countdowns rendered anywhere else (e.g. the event detail modal). New posts /
 * modals are picked up on the next tick, so there are no per-component hooks.
 */

const LABELS: Record<Unit, string> = { d: 'cd_days', h: 'cd_hours', m: 'cd_mins', s: 'cd_secs' };

let started = false;

/** Plain-string translation (trans() can return an array; we build innerHTML). */
function tr(key: string): string {
  const r = app.translator.trans('ernestdefoe-calendar.forum.' + key) as any;
  return Array.isArray(r) ? r.join('') : String(r);
}

export function startCountdowns(): void {
  if (started || typeof document === 'undefined') return;
  started = true;
  const tick = () => {
    const nodes = document.querySelectorAll<HTMLElement>('.CalCountdown[data-deadline]');
    for (let i = 0; i < nodes.length; i++) render(nodes[i]);
  };
  tick();
  window.setInterval(tick, 1000);
}

function parseDeadline(raw: string): number | null {
  let ts = Date.parse(raw);
  if (isNaN(ts)) ts = Date.parse(raw.trim().replace(' ', 'T')); // tolerate "Y-M-D H:M"
  return isNaN(ts) ? null : ts;
}

function render(el: HTMLElement): void {
  const deadline = parseDeadline(el.getAttribute('data-deadline') || '');
  if (deadline === null) {
    el.setAttribute('data-state', 'invalid');
    return;
  }

  if (el.getAttribute('data-init') !== '1') init(el);

  const diff = deadline - Date.now();
  if (diff <= 0) {
    setDone(el);
    return;
  }

  // Missing on the first tick, and when a finished countdown gets a later deadline.
  if (!el.querySelector('.CalCountdown-clock')) build(el);

  el.setAttribute('data-state', 'live');
  timeLeft(diff).forEach(({ unit, value, shown }) => setUnit(el, unit, value, shown));
}

function init(el: HTMLElement): void {
  const label = (el.textContent || '').trim();
  el.setAttribute('data-init', '1');
  if (label) el.setAttribute('data-label', label);
}

function build(el: HTMLElement): void {
  const label = el.getAttribute('data-label') || '';
  const unit = (u: Unit) => `<span class="CalCountdown-unit" data-u="${u}"><b class="CalCountdown-num"></b><i class="CalCountdown-lbl"></i></span>`;

  el.innerHTML =
    (label ? `<span class="CalCountdown-caption">${escapeHtml(label)}</span>` : '') +
    `<span class="CalCountdown-clock">${UNITS.map(unit).join('')}</span>`;
}

/** Writes only what changed: most ticks, that is the seconds' digits alone. */
function setUnit(el: HTMLElement, u: Unit, value: number, shown: boolean): void {
  const unit = el.querySelector<HTMLElement>(`.CalCountdown-unit[data-u="${u}"]`);
  if (!unit) return;

  if (unit.hidden === shown) unit.hidden = !shown;

  const [digits, label] = Array.from(unit.children);
  const text = num(value, u === 'd' ? 1 : 2);
  if (digits.textContent === text) return;
  digits.textContent = text;

  // The word follows the number: "1 day", "2 days".
  const word = transNum(LABELS[u], { count: value });
  if (label.textContent !== word) label.textContent = word;
}

function setDone(el: HTMLElement): void {
  if (el.getAttribute('data-state') === 'done') return;
  el.setAttribute('data-state', 'done');
  const label = el.getAttribute('data-label') || '';
  const msg = label ? escapeHtml(label) + ' · ' + tr('cd_here') : tr('cd_live');
  el.innerHTML = '<span class="CalCountdown-done">🎉 ' + msg + '</span>';
}

function escapeHtml(s: string): string {
  const d = document.createElement('div');
  d.textContent = s;
  return d.innerHTML;
}
