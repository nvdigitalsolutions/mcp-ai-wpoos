// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Unit tests for the builder view model (Proposal 180).
 *
 * Run with `node --test tests/builderModel.test.ts` (Node >= 22.18 strips
 * TypeScript natively, so this needs no test runner dependency).
 *
 * Deliberately outside `src/`: tsconfig only includes `src`, and the app
 * does not ship `@types/node`. Keeping the test here lets `tsc --noEmit`
 * type-check the app without a Node type dependency.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  buildViewModel,
  formatValue,
  sourceLabel,
  type BuilderStats,
} from '../src/lib/builderModel.ts';

test('capability_coverage is rendered as percentages, never re-normalised', () => {
  const value = formatValue('capability_coverage', {
    token_usage: 100,
    plan_mode: 0,
    tool_results: 75,
  });
  assert.equal(value.kind, 'coverage');
  if (value.kind !== 'coverage') return;
  assert.deepEqual(
    value.entries.map((entry) => [entry.key, entry.percent]),
    [
      ['token_usage', 100],
      ['plan_mode', 0],
      ['tool_results', 75],
    ],
  );
});

test('a ratio carries both counts and its percentage', () => {
  const value = formatValue('tool_error_rate', { numerator: 9361, denominator: 285094 });
  assert.equal(value.kind, 'ratio');
  if (value.kind !== 'ratio') return;
  assert.equal(value.percent, 3);
  assert.match(value.text, /^3% \(9,361\/285,094\)$/);
});

test('a zero denominator yields 0%, not NaN', () => {
  const value = formatValue('read_edit_ratio', { numerator: 5, denominator: 0 });
  assert.equal(value.kind, 'ratio');
  if (value.kind !== 'ratio') return;
  assert.equal(value.percent, 0);
});

test('counts are sorted, capped at eight, and report the remainder', () => {
  const counts: Record<string, number> = {};
  for (let i = 0; i < 12; i += 1) counts[`t${i}`] = i + 1;

  const value = formatValue('tool_counts', counts);
  assert.equal(value.kind, 'counts');
  if (value.kind !== 'counts') return;

  assert.equal(value.entries.length, 8);
  assert.equal(value.more, 4);
  assert.equal(value.entries[0].key, 't11');
  assert.equal(value.entries[0].count, 12);
});

test('an unknown metric key falls back to its raw name and renders', () => {
  const model = buildViewModel({
    facts: { by_source: { zed: { metrics: { brand_new_metric: 7 } } } },
  });
  assert.equal(model.scopes.length, 1);
  const row = model.scopes[0].metrics[0];
  assert.equal(row.key, 'brand_new_metric');
  assert.equal(row.label, 'brand new metric');
  assert.equal(row.category, 'Other');
  assert.deepEqual(row.value, { kind: 'scalar', text: '7' });
});

test('the union scope comes after every per-source scope', () => {
  const model = buildViewModel({
    facts: {
      by_source: {
        codex: { metrics: { messages_total: 42 } },
        zed: { metrics: { messages_total: 10 } },
      },
      union: { metrics: { messages_total: 52 } },
    },
  });
  assert.deepEqual(
    model.scopes.map((scope) => scope.key),
    ['zed', 'codex', 'union'],
  );
});

test('suppressed rows are carried with their sample size and reason', () => {
  const stats: BuilderStats = {
    facts: { by_source: { zed: { metrics: {} } } },
    suppressed: [
      { key: 'plan_mode_share', source: 'zed', n: 1969, minimum: 20, reason: 'plan_mode_unavailable' },
    ],
    observations: [
      { key: 'explore_first', source: 'zed', statement: 'Exploration precedes…', value: 0.63, threshold: 0.5, n: 1905 },
    ],
  };
  const model = buildViewModel(stats);
  assert.equal(model.suppressed.length, 1);
  assert.equal(model.suppressed[0].label, 'Plan-mode share');
  assert.equal(model.suppressed[0].n, 1969);
  assert.equal(model.observations[0].n, 1905);
});

test('a run with skips is marked partial', () => {
  const model = buildViewModel({
    data_quality: { skips: { too_large: 23 }, unknown_variants: 91 },
  });
  assert.equal(model.partial, true);
  assert.equal(model.unknownVariants, 91);
});

test('missing stats produce an empty model rather than an error', () => {
  const model = buildViewModel(null);
  assert.deepEqual(model.scopes, []);
  assert.deepEqual(model.suppressed, []);
  assert.equal(model.generatedAt, null);
});

test('source labels cover the known kinds', () => {
  assert.equal(sourceLabel('zed'), 'Zed');
  assert.equal(sourceLabel('codex'), 'Codex CLI');
  assert.equal(sourceLabel('claude_code'), 'Claude Code');
  assert.equal(sourceLabel('cursor'), 'cursor');
});
