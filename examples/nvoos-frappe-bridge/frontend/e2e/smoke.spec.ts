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

/**
 * The harness echoes the prompt; the bench fixture returns a fixed reply. The
 * flow is identical, so the only project-specific value is the reply text.
 */
function expectedReply(project: string, message: string): string {
	return project === 'bench' ? 'Fixture reply' : `Harness reply to "${message}"`;
}

test('boots, sends a turn, and renders the reply and tool badge', async ({
	page,
}, testInfo) => {
	await page.goto('/nvoos');

	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();
	await expect(page.getByText('openai · gpt-4o-mini')).toBeVisible();

	await page.getByLabel('Message').fill('hi');
	await page.getByRole('button', { name: 'Send' }).click();

	await expect(page.getByText(expectedReply(testInfo.project.name, 'hi'))).toBeVisible();
	await expect(page.getByText('web_search')).toBeVisible();

	// The transcript is a named live region (WCAG 2.2 SC 4.1.3, ARIA23).
	const log = page.getByRole('log', { name: 'Conversation' });
	await expect(log).toBeVisible();
	await expect(log).toHaveAttribute('aria-live', 'polite');

	const html = await page.content();
	expect(html).not.toContain('secret-token');
	expect(html).not.toContain('Authorization');
});

test('keeps conversations across a reload and starts a new one', async ({
	page,
}, testInfo) => {
	await page.goto('/nvoos');

	const reply = expectedReply(testInfo.project.name, 'remember me');
	await page.getByLabel('Message').fill('remember me');
	await page.getByRole('button', { name: 'Send' }).click();
	await expect(page.getByText(reply)).toBeVisible();

	await page.reload();

	// Restored from localStorage, and listed for switching back.
	await expect(page.getByText(reply)).toBeVisible();

	// The user shell lists conversations in a rail; the manager shell uses a
	// compact select. Both expose the same behaviour, so pick by presence.
	const rail = page.getByRole('complementary', { name: 'Conversations' });
	const select = page.getByRole('combobox', { name: 'Conversation' });
	const hasRail = (await rail.count()) > 0;

	if (hasRail) {
		await expect(rail.getByRole('button', { name: /^remember me/ })).toBeVisible();
	} else {
		await expect(select.locator('option', { hasText: 'remember me' })).toHaveCount(1);
	}

	await page.getByRole('button', { name: /^New( chat)?$/ }).click();
	await expect(page.getByText(reply)).toHaveCount(0);

	// Switching back restores the first conversation.
	if (hasRail) {
		await rail.getByRole('button', { name: /^remember me/ }).click();
	} else {
		await select.selectOption({ label: 'remember me' });
	}
	await expect(page.getByText(reply)).toBeVisible();
});
