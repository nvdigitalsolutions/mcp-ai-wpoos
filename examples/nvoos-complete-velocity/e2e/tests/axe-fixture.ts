// SPDX-License-Identifier: LicenseRef-Proprietary
import AxeBuilder from '@axe-core/playwright';
import { test as base } from '@playwright/test';

/**
 * axe fixture — Proposal 188 P3 / gate G3.
 *
 * The tag set is WCAG 2.0 and 2.1 A + AA (`wcag2a|wcag2aa|wcag21a|wcag21aa`),
 * which is the conformance level the console claims. WCAG 2.2-only rules
 * (target size, focus appearance) are tagged `wcag22*` and are deliberately not
 * asserted here: they are audited separately from the icon-only button
 * inventory, where a false positive would otherwise block the whole shell.
 *
 * Rules are never disabled globally. If a live run finds a real violation the
 * fix belongs in the component; a true-positive exception is recorded per
 * route with a comment and a fingerprint assertion, not a blanket
 * `disableRules`.
 */
export const AXE_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] as const;

/** Fixture shape added to `@playwright/test`'s base test. */
export interface AxeFixtures {
  /**
   * Build a scanner bound to the current page.
   *
   * Called as `await makeAxeBuilder().analyze()` so a test can add
   * `include`/`exclude` for a single surface without affecting the rest.
   */
  makeAxeBuilder: () => AxeBuilder;
}

export const test = base.extend<AxeFixtures>({
  makeAxeBuilder: async ({ page }, use) => {
    await use(() => new AxeBuilder({ page }).withTags([...AXE_TAGS]));
  },
});

export { expect } from '@playwright/test';
