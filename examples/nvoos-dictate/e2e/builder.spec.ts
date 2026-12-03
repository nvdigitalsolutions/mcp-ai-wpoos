// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Builder Profile panel (Proposal 180).
 *
 * Tauri IPC is not available under plain Playwright, so this spec installs a
 * minimal `__TAURI_INTERNALS__` mock before the app loads. The mock returns a
 * fixture `stats.json` shaped exactly like the engine's output, which is the
 * point: the panel is a pure consumer of that contract.
 */

import { expect, test, type Page } from '@playwright/test';

const FIXTURE_STATS = {
  contract: 'nvoos.builder.stats/1',
  metrics_version: '1',
  generated_at: '2026-12-03T13:22:50Z',
  range: { since: '2026-01-14', until: '2026-12-03' },
  data_quality: { sessions_total: 30, sessions_analyzed: 30, skips: {}, unknown_variants: 0 },
  facts: {
    by_source: {
      zed: {
        capability_coverage: { token_usage: 1, plan_mode: 0 },
        metrics: {
          sessions_total: 30,
          messages_total: 300,
          tool_counts: { read_file: 50, terminal: 40, edit_file: 10 },
          capability_coverage: { token_usage: 100, plan_mode: 0 },
          tool_error_rate: { numerator: 1, denominator: 10 },
        },
      },
    },
    union: { metrics: { sessions_total: 30, messages_total: 300 } },
  },
  suppressed: [
    { key: 'plan_mode_share', source: 'zed', n: 30, minimum: 20, reason: 'plan_mode_unavailable' },
  ],
  observations: [
    { key: 'explore_first', source: 'zed', statement: 'Exploration precedes the first edit in 63% of sessions (N = 30, scope: zed).', value: 0.63, threshold: 0.5, n: 30 },
  ],
};

const FIXTURE_SUMMARY = {
  out_dir: 'C:/reports/builder/20261203T132250Z',
  elapsed_ms: 84200,
  sessions_analyzed: 30,
  sessions_total: 30,
  sources: [
    { kind: 'zed', label: 'Zed', path: 'C:/Zed/threads/threads.db', status: 'ok', records: 30, analyzed: 30 },
  ],
  artifacts: ['report.md', 'profile.html', 'stats.json', 'run.json', 'stats.schema.json'],
  partial: false,
  narrative: null,
  narrative_text: null,
  stats: FIXTURE_STATS,
};

async function mockBackend(page: Page) {
  await page.addInitScript(() => {
    const params = new URLSearchParams(window.location.search);
    const mode = params.get('builder') ?? 'ok';
    const stats = {
      contract: 'nvoos.builder.stats/1',
      metrics_version: '1',
      generated_at: '2026-12-03T13:22:50Z',
      range: { since: '2026-01-14', until: '2026-12-03' },
      data_quality: { sessions_total: 30, sessions_analyzed: 30, skips: {}, unknown_variants: 0 },
      facts: {
        by_source: {
          zed: {
            capability_coverage: { token_usage: 1, plan_mode: 0 },
            metrics: {
              sessions_total: 30,
              messages_total: 300,
              tool_counts: { read_file: 50, terminal: 40, edit_file: 10 },
              capability_coverage: { token_usage: 100, plan_mode: 0 },
              tool_error_rate: { numerator: 1, denominator: 10 },
            },
          },
        },
        union: { metrics: { sessions_total: 30, messages_total: 300 } },
      },
      suppressed: [
        { key: 'plan_mode_share', source: 'zed', n: 30, minimum: 20, reason: 'plan_mode_unavailable' },
      ],
      observations: [
        { key: 'explore_first', source: 'zed', statement: 'Exploration precedes the first edit in 63% of sessions (N = 30, scope: zed).', value: 0.63, threshold: 0.5, n: 30 },
      ],
    };

    const summary = {
      out_dir: 'C:/reports/builder/20261203T132250Z',
      elapsed_ms: 84200,
      sessions_analyzed: 30,
      sessions_total: 30,
      sources: [
        { kind: 'zed', label: 'Zed', path: 'C:/Zed/threads/threads.db', status: 'ok', records: 30, analyzed: 30 },
      ],
      artifacts: ['report.md', 'profile.html', 'stats.json', 'run.json', 'stats.schema.json'],
      partial: false,
      narrative: null,
      narrative_text: null,
      stats,
    };

    const settings = {
      builder: {
        sources: ['zed'],
        include_subagents: false,
        narrative_enabled: false,
        provider: 'ollama',
        model: '',
        allow_remote: false,
        out_dir: null,
        last_report: null,
      },
    };

    let nextCallback = 1;

    (window as unknown as Record<string, unknown>).__TAURI_INTERNALS__ = {
      transformCallback: () => nextCallback++,
      unregisterCallback: () => undefined,
      convertFileSrc: (path: string) => path,
      invoke: async (cmd: string, args: Record<string, unknown>) => {
        switch (cmd) {
          case 'builder_available':
            return true;
          case 'builder_sources':
            return [
              { kind: 'zed', label: 'Zed', path: 'C:/Zed/threads/threads.db', status: 'ok', records: 30, analyzed: 0 },
              { kind: 'codex', label: 'Codex CLI', path: null, status: 'no_store', records: 0, analyzed: 0 },
            ];
          case 'builder_load':
            throw 'no previous report';
          case 'builder_run':
            if (mode === 'cancel') {
              await new Promise((resolve) => setTimeout(resolve, 300));
              throw 'cancelled';
            }
            return summary;
          case 'builder_cancel':
            return true;
          case 'builder_open':
          case 'builder_purge':
            return null;
          case 'get_settings':
            return settings;
          case 'update_settings':
            return (args.settings as unknown) ?? settings;
          case 'get_status':
            return {
              version: '0.5.0',
              meeting_recording: false,
              engine: null,
              model: null,
              vision_running: false,
              gestures_running: false,
              agent_running: false,
            };
          case 'plugin:event|listen':
            return 1;
          case 'plugin:event|unlisten':
            return null;
          default:
            throw new Error(`unmocked command: ${cmd}`);
        }
      },
    };
  });
}

test('the Builder tab renders a report from the stats contract', async ({ page }) => {
  await mockBackend(page);
  await page.goto('/');

  await page.getByRole('button', { name: 'Builder' }).click();
  await expect(page.getByRole('heading', { name: 'Builder profile' })).toBeVisible();

  // A source with no store is shown with its reason, not omitted.
  await expect(page.getByText('not found on this machine')).toBeVisible();

  await page.getByRole('button', { name: 'Generate report' }).click();

  await expect(
    page.getByRole('heading', { name: /Report — 30 of 30 sessions analysed/ }),
  ).toBeVisible();

  // The table is a real table with a caption, and capability coverage is
  // rendered as 100% (not 1%, and not 0.75%).
  const table = page.getByRole('table').first();
  await expect(table.locator('caption')).toContainText('metrics');
  await expect(page.getByText('100%', { exact: false }).first()).toBeVisible();

  // A ratio shows both counts.
  await expect(page.getByText('10% (1/10)')).toBeVisible();

  // Suppressed metrics are surfaced with their sample size.
  await page.getByText(/Suppressed metrics \(1\)/).click();
  await expect(page.getByRole('row', { name: /Plan-mode share/ })).toBeVisible();
  await expect(page.getByText('plan_mode_unavailable')).toBeVisible();
});

test('the panel reaches a report by keyboard only', async ({ page }) => {
  await mockBackend(page);
  await page.goto('/');

  await page.getByRole('button', { name: 'Builder' }).focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: 'Builder profile' })).toBeVisible();

  await page.getByRole('button', { name: 'Generate report' }).focus();
  await page.keyboard.press('Enter');

  await expect(
    page.getByRole('heading', { name: /Report — 30 of 30 sessions analysed/ }),
  ).toBeVisible();
  // Focus moves to the results heading so keyboard users are not stranded.
  await expect(page.locator('#builder-results-heading')).toBeFocused();
});

test('cancelling reports that nothing was written', async ({ page }) => {
  await mockBackend(page);
  await page.goto('/?builder=cancel');

  await page.getByRole('button', { name: 'Builder' }).click();
  await page.getByRole('button', { name: 'Generate report' }).click();

  await expect(page.getByText('Cancelled — nothing was written.')).toBeVisible();
});
