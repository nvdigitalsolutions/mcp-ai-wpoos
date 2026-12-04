// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Playwright smoke tests for the built bridge bundle.
 *
 * Serves the production build with the harness, then asserts the page boots,
 * announces the transcript as a live log, sends a turn, renders the reply and
 * tool badge, survives a reload, and can start a second conversation.
 */

import { expect, test } from '@playwright/test';

test('boots, sends a turn, and renders the reply and tool badge', async ({ page }) => {
	await page.goto('/nvoos');

	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();
	await expect(page.getByText('openai · gpt-4o-mini')).toBeVisible();

	await page.getByLabel('Message').fill('hi');
	await page.getByRole('button', { name: 'Send' }).click();

	await expect(page.getByText('Harness reply to "hi"')).toBeVisible();
	await expect(page.getByText('web_search')).toBeVisible();

	// The transcript is a named live region (WCAG 2.2 SC 4.1.3, ARIA23).
	const log = page.getByRole('log', { name: 'Conversation' });
	await expect(log).toBeVisible();
	await expect(log).toHaveAttribute('aria-live', 'polite');

	const html = await page.content();
	expect(html).not.toContain('secret-token');
	expect(html).not.toContain('Authorization');
});

test('keeps conversations across a reload and starts a new one', async ({ page }) => {
	await page.goto('/nvoos');

	await page.getByLabel('Message').fill('remember me');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText('Harness reply to "remember me"')).toBeVisible();

	await page.reload();

	// Restored from localStorage, and the rail lists the conversation.
	await expect(page.getByText('Harness reply to "remember me"')).toBeVisible();
	const rail = page.getByRole('complementary', { name: 'Conversations' });
	await expect(rail.getByRole('button', { name: /^remember me/ })).toBeVisible();

	await page.getByRole('button', { name: 'New chat' }).click();
	await expect(page.getByText('Harness reply to "remember me"')).toHaveCount(0);

	// Switching back restores the first conversation.
	await rail.getByRole('button', { name: /^remember me/ }).click();
	await expect(page.getByText('Harness reply to "remember me"')).toBeVisible();
});
