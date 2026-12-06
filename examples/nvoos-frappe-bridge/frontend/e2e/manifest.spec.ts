// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Manifest gating in the UI (Proposal 187, V3).
 *
 * The bridge passes the upstream manifest through; these specs flip the
 * harness's `/__config` switchboard to prove the UI reacts to it. The upstream
 * manifest itself is validated over HTTP by the V2 acceptance suite.
 */

import { expect, test } from '@playwright/test';

test.afterAll(async ({ request }) => {
	await request.post('/__config', {
		data: { assistants: 1, media: false, chat: true },
	});
});

test('assistant selector appears only above one assistant', async ({ page, request }) => {
	await request.post('/__config', { data: { assistants: 1 } });
	await page.goto('/nvoos');
	await expect(page.getByText('Assistant: Fixture Assistant')).toBeVisible();
	await expect(page.getByLabel('Assistant')).toHaveCount(0);

	await request.post('/__config', { data: { assistants: 2 } });
	await page.reload();

	const selector = page.getByLabel('Assistant');
	await expect(selector).toBeVisible();
	await expect(selector.locator('option')).toHaveCount(2);
});

test('composer is disabled when the manifest has no chat endpoint', async ({
	page,
	request,
}) => {
	await request.post('/__config', { data: { chat: false } });
	await page.goto('/nvoos');
	await expect(page.getByRole('button', { name: 'Send' })).toBeDisabled();

	await request.post('/__config', { data: { chat: true } });
});
