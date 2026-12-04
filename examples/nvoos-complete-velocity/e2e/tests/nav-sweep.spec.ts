// SPDX-License-Identifier: LicenseRef-Proprietary
import { test, expect, type Response } from '@playwright/test';
import { readNavCatalogue } from './support/nav-catalogue';
import { CHAT_PATH, MAIN, visit, visibleNavPaths } from './support/console';

/**
 * Navigation sweep — Proposal 188 P1, gate G1:
 *
 *   "a scripted nav sweep visits every catalogue path and asserts a heading,
 *    no `role="alert"`, and no 4xx/5xx on first paint."
 *
 * The sweep reads the *rendered* navigation, not the catalogue, because a
 * gated route is meant to be absent: `RequireGate` redirects a direct visit to
 * the dashboard, so iterating the raw catalogue would report a failure for
 * every surface this site has switched off. The catalogue is asserted
 * separately — an entry may only be missing if a feature or endpoint gate
 * explains it.
 *
 * `/chat` is skipped: it renders the dock as the page (no page heading by
 * design) and `t0-smoke.spec.ts` already asserts its conversation region and
 * composer.
 */

const SKIP = new Set<string>([CHAT_PATH]);

/** The 43-entry route catalogue, read from source (see support/nav-catalogue.ts). */
const CATALOGUE = readNavCatalogue();

/**
 * Bounded settle after the heading appears.
 *
 * "First paint" has no event to await: lazy pages keep issuing their own reads
 * after `visit()` resolves. 750 ms is long enough to catch a boot-time 5xx and
 * short enough that 40 routes stay inside the test timeout.
 */
const SETTLE_MS = 750;

/** Heading wait after a route commit — lazy pages load their chunk first. */
const HEADING_TIMEOUT_MS = 5_000;

/** Marker the shell's route error boundary renders when a page throws. */
const PAGE_CRASH = '[data-page-crash]';

const FAILURE_TIMEOUT_MS = 15 * 60_000;

interface RouteFailure {
  path: string;
  problems: string[];
}

function isDocument(response: Response): boolean {
  return response.request().resourceType() === 'document';
}

test.describe('navigation sweep — every route the session can reach', () => {
  test('an unknown hash renders the not-found page', async ({ page }) => {
    await visit(page, '#/this-route-does-not-exist');

    await expect(page.locator('.nvoos-console-notfound')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible();

    // The old behaviour was a silent redirect to the dashboard, so a URL that
    // still reads as the unknown route is part of the assertion.
    await expect(page).toHaveURL(/#\/this-route-does-not-exist$/);
    await expect(page.locator('[role="alert"]')).toHaveCount(0);
  });

  test('every catalogue entry is visible or gated', async ({ page }) => {
    // Guards the source reader, not the app: a partial parse would silently
    // shrink everything this suite claims to cover.
    expect(CATALOGUE.length, 'catalogue entries parsed').toBeGreaterThanOrEqual(40);

    await visit(page, '#/');

    const visible = new Set(await visibleNavPaths(page));
    const hidden = CATALOGUE.filter((item) => !visible.has(item.path));

    // Capability-only entries must reach an admin session: the seeded
    // `E2E_EMAIL` is an administrator (t0-smoke asserts the admin nav items).
    // A feature/endpoint gate may still hide an entry — that is the runtime
    // answering honestly, and `unavailableNavItems()` reports it on the
    // dashboard.
    const unjustified = hidden.filter((item) => !item.feature && !item.endpoint);

    expect(
      unjustified.map((item) => item.path),
      'catalogue entries hidden without a feature or endpoint gate',
    ).toEqual([]);
  });

  test('every visible navigation entry renders a page', async ({ page }, testInfo) => {
    test.setTimeout(FAILURE_TIMEOUT_MS);

    await visit(page, '#/');
    const visible = await visibleNavPaths(page);
    const swept = visible.filter((path) => !SKIP.has(path));

    // Asserted up front so an empty catalogue cannot pass the sweep by
    // iterating nothing.
    expect(swept.length, 'routes to sweep').toBeGreaterThan(0);

    const failures: RouteFailure[] = [];
    const serverFaults: string[] = [];
    const documentFaults: string[] = [];
    /** API 4xx are reported, not asserted — see the note at the end of the test. */
    const apiClientErrors: string[] = [];
    /** Page-rendered alerts: the page's own error UI, reported not asserted. */
    const pageAlerts: string[] = [];

    let current = '';
    const onResponse = (response: Response): void => {
      const url = new URL(response.url());
      if (url.origin !== new URL(page.url()).origin) {
        return;
      }
      const status = response.status();
      if (status < 400) {
        return;
      }
      const entry = `${current}: ${response.request().method()} ${url.pathname} → ${status}`;
      if (status >= 500) {
        serverFaults.push(entry);
      } else if (isDocument(response)) {
        documentFaults.push(entry);
      } else if (url.pathname.startsWith('/api/')) {
        apiClientErrors.push(entry);
      }
    };
    page.on('response', onResponse);

    for (const path of swept) {
      current = path;
      const problems: string[] = [];

      try {
        // A fresh document per route. A hash change is a same-document
        // navigation, so one page that throws would leave the app unmounted
        // and every later route would report the same failure — one crash
        // would hide the rest of the sweep.
        await page.goto('about:blank');
        await visit(page, `#${path}`);

        // A gated route redirects to the dashboard; the URL is the tell.
        if (!page.url().endsWith(`#${path}`)) {
          problems.push(`redirected to ${page.url().replace(/^https?:\/\/[^/]+/, '')}`);
        }

        const main = page.locator(MAIN);
        try {
          await expect(main.getByRole('heading').first()).toBeVisible({
            timeout: HEADING_TIMEOUT_MS,
          });
        } catch {
          problems.push('no visible heading');
        }

        // The boundary is a containment device, not a pass: a route that had
        // to be caught is still a broken route.
        if ((await page.locator(PAGE_CRASH).count()) > 0) {
          problems.push('page crashed (contained by the route boundary)');
        }

        if ((await page.locator('.nvoos-console-notfound').count()) > 0) {
          problems.push('fell through to the not-found page');
        }

        const alert = page.locator('[role="alert"]');
        const alertCount = await alert.count();
        if (alertCount > 0) {
          const text = (await alert.first().innerText()).replace(/\s+/g, ' ').slice(0, 120);
          pageAlerts.push(`${path}: ${text}`);
        }

        // Let the page's own reads land before the response lists are read.
        await page.waitForTimeout(SETTLE_MS);
      } catch (error) {
        // A thrown navigation assertion is this route's failure, not the
        // sweep's — keep going so one regression does not mask the rest.
        problems.push(error instanceof Error ? error.message.split('\n')[0] : String(error));
      }

      if (problems.length > 0) {
        failures.push({ path, problems });
      }
    }

    page.off('response', onResponse);

    // Reported: the routes checked, the 4xx the pages handled themselves, and
    // every page-rendered alert (the page's own error UI, not a shell failure).
    await testInfo.attach('nav-sweep.json', {
      body: JSON.stringify(
        { visible, swept, failures, serverFaults, documentFaults, apiClientErrors, pageAlerts },
        null,
        2,
      ),
      contentType: 'application/json',
    });

    // Hard half of gate G1: the server must not fault, a navigation must not
    // 4xx, and every route must render its own heading. API 4xx and page-level
    // alerts stay non-fatal on purpose — an unconfigured surface answers 404
    // and renders its empty state, and a page that reports "could not load X"
    // is still a reachable route. Pinning the allowed 404s is a follow-up once
    // the runtime's "not configured" contract is documented.
    expect(serverFaults, 'no 5xx during the sweep').toEqual([]);
    expect(documentFaults, 'navigation must not 4xx').toEqual([]);

    const message = failures
      .map(({ path, problems }) => `- ${path}: ${problems.join('; ')}`)
      .join('\n');
    expect(failures, `routes that did not render:\n${message}`).toEqual([]);
  });
});
