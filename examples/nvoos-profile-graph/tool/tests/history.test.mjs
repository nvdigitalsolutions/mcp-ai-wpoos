// SPDX-License-Identifier: MIT
/**
 * @fileoverview History-series tests for Proposal 236: one row per UTC day,
 * newest last, capped, never mutated in place.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { mergeHistory } from '../lib/history.mjs';
import { HISTORY_SCHEMA } from '../lib/schema.mjs';

test('mergeHistory starts a series from nothing', () => {
  assert.deepEqual(mergeHistory(null, null), { schema: HISTORY_SCHEMA, days: [] });
  assert.deepEqual(mergeHistory(undefined, { date: '2027-01-01', stars: 10 }), {
    schema: HISTORY_SCHEMA,
    days: [{ date: '2027-01-01', stars: 10 }],
  });
});

test('mergeHistory replaces the same UTC day instead of appending', () => {
  const first = mergeHistory(null, { date: '2026-12-30', stars: 9 });
  const second = mergeHistory(first, { date: '2026-12-31', stars: 10 });
  const rerun = mergeHistory(second, { date: '2026-12-31', stars: 11 });

  assert.equal(rerun.days.length, 2);
  assert.deepEqual(rerun.days.map((row) => row.date), ['2026-12-30', '2026-12-31']);
  assert.equal(rerun.days[1].stars, 11);
  assert.equal(second.days[1].stars, 10, 'the previous series is not mutated');
});

test('mergeHistory keeps rows sorted and capped, dropping malformed rows', () => {
  const previous = {
    schema: HISTORY_SCHEMA,
    days: [
      { date: '2027-01-05', stars: 12 },
      { date: '2027-01-03', stars: 10 },
      { date: '2027-01-04', stars: 11 },
      { stars: 99 },
      null,
      { date: 42 },
    ],
  };
  const merged = mergeHistory(previous, { date: '2027-01-06', stars: 13 }, { cap: 2 });
  assert.deepEqual(merged.days.map((row) => row.date), ['2027-01-05', '2027-01-06']);
  assert.deepEqual(merged.days.map((row) => row.stars), [12, 13]);

  const backfilled = mergeHistory(
    { schema: HISTORY_SCHEMA, days: [{ date: '2027-01-05', stars: 12 }] },
    { date: '2027-01-04', stars: 11 }
  );
  assert.deepEqual(backfilled.days.map((row) => row.date), ['2027-01-04', '2027-01-05']);
});
