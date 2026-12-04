// SPDX-License-Identifier: LicenseRef-Proprietary
import { expect, type Page } from '@playwright/test';

/**
 * Shared navigation helpers for the console e2e suite.
 *
 * The console is a hash-router SPA with a persistent chat dock, so "open a
 * page" is never a bare `page.goto`: on first boot the dock covers the content
 * area, and the shell only gives `<main>` a layout box once the dock is
 * closed. Every spec goes through {@link visit} so the suite agrees on what
 * "the page is open" means.
 */

/** The shell's content landmark — mounted on every authenticated route. */
export const MAIN = '#nvoos-console-main-content';

/** The route that renders the chat dock as the page itself. */
export const CHAT_PATH = '/chat';

/** The sidebar's route list (W3C disclosure-navigation pattern). */
const NAV_LIST = 'nav[aria-label="Pages"]';

/** Path portion of a hash route (`#/tools` → `/tools`, `/tools` → `/tools`). */
export function routePath(route: string): string {
  const hash = route.indexOf('#');
  return hash === -1 ? route : route.slice(hash + 1) || '/';
}

/**
 * Normalise the three route spellings the specs use to a hash route.
 *
 * `/#/tools` and `#/tools` both mean `#/tools`; prefixing a route that already
 * has a hash would produce `#/#/tools`, which React Router parses as pathname
 * `/` plus a nested hash — every route would silently render the dashboard.
 */
export function toHashRoute(route: string): string {
  if (route.startsWith('#')) {
    return route;
  }
  const hash = route.indexOf('#');
  if (hash !== -1) {
    return route.slice(hash);
  }
  return `#${route.startsWith('/') ? route : `/${route}`}`;
}

/**
 * Navigate to a hash route and make the page content readable.
 *
 * @param page  Playwright page already carrying an authenticated storage state.
 * @param route Hash route, with or without the leading `#` (`#/tools`).
 */
export async function visit(page: Page, route: string): Promise<void> {
  await page.goto(toHashRoute(route));
  await expect(page.locator(MAIN)).toBeAttached();

  // The chat route turns the dock into the page, so it is left alone.
  if (routePath(route) !== CHAT_PATH) {
    const dockToggle = page.getByRole('button', { name: 'Chat dock', exact: true });
    if ((await dockToggle.getAttribute('aria-pressed')) === 'true') {
      await dockToggle.click();
    }
    await expect(page.locator(MAIN)).toBeVisible();
  }
}

/**
 * Every route the session can actually reach from the sidebar.
 *
 * The sweep tests read the rendered navigation rather than the catalogue: a
 * hidden entry is not a dead link, and capability/feature/endpoint gating is
 * the server's answer, not ours. The catalogue is still asserted separately so
 * a route cannot disappear without a gate to explain it.
 *
 * Sidebar state is expanded first — the collapsed icon rail and a persisted
 * group preference would otherwise hide links a first-time operator sees.
 */
export async function visibleNavPaths(page: Page): Promise<string[]> {
  const nav = page.locator(NAV_LIST);
  await expect(nav).toBeVisible();

  const expand = page.getByRole('button', { name: 'Expand navigation' });
  if (await expand.isVisible()) {
    await expand.click();
  }

  // Groups start collapsed except the workspace; a disclosure toggle only
  // hides its children, so open every one before reading the links.
  const toggles = nav.locator('button.nvoos-console-nav__group-toggle');
  for (let index = 0; index < (await toggles.count()); index += 1) {
    const toggle = toggles.nth(index);
    if ((await toggle.getAttribute('aria-expanded')) === 'false') {
      await toggle.click();
    }
  }

  const hrefs = await nav
    .getByRole('link')
    .evaluateAll((links) => links.map((link) => link.getAttribute('href') ?? ''));

  const paths = hrefs
    .filter((href) => href.startsWith('#'))
    .map((href) => href.slice(1) || '/');

  return Array.from(new Set(paths));
}
