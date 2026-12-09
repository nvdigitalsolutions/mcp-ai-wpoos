// SPDX-License-Identifier: LicenseRef-Proprietary
import type { Page } from '@playwright/test';
import { test, expect } from './axe-fixture';
import { CHAT_PATH, visit } from './support/console';

/**
 * Accessibility gate G3 — axe on the five shell routes.
 *
 * "Zero serious/critical" is the plan's bar, not "zero violations": axe reports
 * some `minor`/`moderate` findings that are judgement calls (redundant landmark
 * roles, colour-contrast heuristics on generated gradients). Those are still
 * attached in full, so a regression shows up in the artifact even when it does
 * not fail the run.
 *
 * A real violation is fixed in the component. If a genuine exception has to be
 * recorded, it goes here as a per-route fingerprint with a comment — never as a
 * global `disableRules`.
 */

interface ShellRoute {
  path: string;
  label: string;
}

/** The five routes named in Proposal 188 §P3. */
const SHELL_ROUTES: ShellRoute[] = [
  { path: '/', label: 'Dashboard' },
  { path: CHAT_PATH, label: 'Chat' },
  { path: '/tools', label: 'Tools' },
  { path: '/assistants', label: 'Assistants' },
  { path: '/settings', label: 'Settings' },
];

/** `/#/tools` → `tools`; used for attachment names only. */
function slug(path: string): string {
  const trimmed = path.replace(/^\/+|\/+$/g, '');
  return trimmed === '' ? 'dashboard' : trimmed.replace(/\//g, '-');
}

/**
 * Wait until the route has finished its first paint.
 *
 * Route content is a `Suspense` boundary over a lazy page, so a scan that runs
 * too early measures the skeleton rather than the surface. The chat route
 * boots the dock instead, so it waits on the composer; every other route waits
 * for the page skeleton to unmount.
 */
async function settle(page: Page, path: string): Promise<void> {
  if (path === CHAT_PATH) {
    await expect(page.locator('#nvoos-pro-spa-composer-input')).toBeVisible();
  }
  await expect(page.locator('[aria-label="Loading page"]')).toHaveCount(0);
}

test.describe('axe — shell routes', () => {
  for (const route of SHELL_ROUTES) {
    test(`${route.label} has no serious or critical violations`, async (
      { page, makeAxeBuilder },
      testInfo,
    ) => {
      await visit(page, `#${route.path}`);
      await settle(page, route.path);

      const results = await makeAxeBuilder().analyze();

      // Full report first, so a failure ships its own evidence.
      await testInfo.attach(`axe-${slug(route.path)}.json`, {
        body: JSON.stringify(results, null, 2),
        contentType: 'application/json',
      });

      const blocking = results.violations.filter(
        (violation) => violation.impact === 'serious' || violation.impact === 'critical',
      );

      // Rule + every offending selector: a bare rule id does not say where.
      const summary = blocking.map(
        (violation) =>
          `${violation.id} (${violation.impact}) — ${violation.nodes
            .map((node) => node.target.join(' '))
            .join(' | ')}`,
      );

      expect(summary, `${route.label} — serious/critical axe violations`).toEqual([]);
    });
  }
});
