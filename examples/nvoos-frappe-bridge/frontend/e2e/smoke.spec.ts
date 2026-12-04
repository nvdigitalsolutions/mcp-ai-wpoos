// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Playwright smoke test for the built bridge bundle.
 *
 * Serves the production build with the harness, then asserts the page boots,
 * sends a turn and renders the reply plus a tool badge.
 */

import { expect, test } from '@playwright/test';

test('boots, sends a turn, and renders the reply and tool badge', async ({ page }) => {
	await page.goto('/nvoos');

	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();
	await page.getByLabel('Message').fill('hi');
	await page.getByRole('button', { name: 'Send' }).click();

	await expect(page.getByText('Harness reply to "hi"')).toBeVisible();
	await expect(page.getByText('web_search')).toBeVisible();

	const html = await page.content();
	expect(html).not.toContain('secret-token');
	expect(html).not.toContain('Authorization');
});
