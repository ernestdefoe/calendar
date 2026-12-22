import { test } from 'node:test';
import assert from 'node:assert/strict';
import { timeLeft } from '../src/common/countdown.ts';

const SEC = 1000;
const MIN = 60 * SEC;
const HOUR = 60 * MIN;
const DAY = 24 * HOUR;

/** The units on show, e.g. "1d 0h 16m 5s". */
const shown = (ms: number) =>
  timeLeft(ms)
    .filter((u) => u.shown)
    .map((u) => u.value + u.unit)
    .join(' ');

test('empty units are left out from the front', () => {
  assert.equal(shown(93 * SEC), '1m 33s');
  assert.equal(shown(2 * HOUR + 3 * MIN + 4 * SEC), '2h 3m 4s');
  assert.equal(shown(12 * DAY + 5 * HOUR + 6 * MIN + 7 * SEC), '12d 5h 6m 7s');
});

test('an empty unit after a shown one stays', () => {
  assert.equal(shown(DAY + 16 * MIN + 5 * SEC), '1d 0h 16m 5s');
  assert.equal(shown(2 * DAY), '2d 0h 0m 0s');
  assert.equal(shown(HOUR), '1h 0m 0s');
});

test('each crossing drops exactly the unit that ran out', () => {
  assert.equal(shown(DAY), '1d 0h 0m 0s');
  assert.equal(shown(DAY - SEC), '23h 59m 59s');
  assert.equal(shown(HOUR), '1h 0m 0s');
  assert.equal(shown(HOUR - SEC), '59m 59s');
  assert.equal(shown(MIN), '1m 0s');
  assert.equal(shown(MIN - SEC), '59s');
});

test('seconds always show', () => {
  assert.equal(shown(SEC), '1s');
  assert.equal(shown(SEC - 1), '0s');
  assert.equal(shown(0), '0s');
  assert.equal(shown(-5 * SEC), '0s');
});
