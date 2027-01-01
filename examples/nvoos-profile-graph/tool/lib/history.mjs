// SPDX-License-Identifier: MIT
/**
 * @fileoverview Merges the daily snapshot into the history series (sparklines).
 *
 * Invariant: one row per UTC date, newest last, capped — rerunning the builder
 * on the same day replaces that day's row rather than appending a duplicate.
 * Pure function: no IO, so it is trivially testable.
 */

import { HISTORY_SCHEMA } from './schema.mjs';

export function mergeHistory(previous, snapshot, { cap = 180 } = {}) {
  const days = new Map();
  if (previous && Array.isArray(previous.days)) {
    for (const row of previous.days) {
      if (row && typeof row.date === 'string') days.set(row.date, { ...row });
    }
  }
  if (snapshot && typeof snapshot.date === 'string') {
    days.set(snapshot.date, { ...snapshot });
  }
  const ordered = [...days.values()].sort((a, b) => (a.date < b.date ? -1 : 1)).slice(-cap);
  return { schema: HISTORY_SCHEMA, days: ordered };
}
