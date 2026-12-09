// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Bench-only browser checks (Proposal 187, V3).
 *
 * These run against a real Frappe site (`PLAYWRIGHT_BENCH_URL`, default
 * `http://localhost:8090`) with the seeded fixture target, so they assert the
 * properties the static harness cannot: the CSRF header the SPA really sends,
 * the absence of the seeded credential in any response body, and zero serious
 * or critical axe violations on the page.
 */

import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

test('posts with the CSRF token and leaks no credential', async ({ page }) => {
	const bodies: string[] = [];
	const consoleText: string[] = [];
	page.on('console', (message) => consoleText.push(message.text()));
	page.on('response', async (response) => {
		const type = response.headers()['content-type'] || '';
		if (!type.includes('application/json')) {
			return;
		}
		try {
			bodies.push(await response.text());
		} catch {
			// A body that was already consumed (redirect/navigation) is not evidence.
		}
	});

	await page.goto('/nvoos');
	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();

	const chatRequest = page.waitForRequest(
		(request) =>
			request.url().includes('nvoos_bridge.api.chat') && request.method() === 'POST'
	);
	await page.getByLabel('Message').fill('csrf check');
	await page.getByRole('button', { name: 'Send' }).click();

	const request = await chatRequest;
	const headers = await request.allHeaders();
	expect(headers['x-frappe-csrf-token']).toBeTruthy();

	await expect(page.getByText('Fixture reply')).toBeVisible();

	const html = await page.content();
	expect(html).not.toContain('Authorization');

	const credential = process.env.PLAYWRIGHT_BENCH_CREDENTIAL || '';
	if (credential) {
		expect(html, 'page HTML must not contain the seeded credential').not.toContain(credential);
		for (const body of bodies) {
			expect(body, 'a JSON response body must not contain the seeded credential').not.toContain(
				credential
			);
		}
		for (const line of consoleText) {
			expect(line, 'the browser console must not contain the seeded credential').not.toContain(
				credential
			);
		}
	}
});

test('a forced transport error shows the retry banner, not a stack trace', async ({ page }) => {
	await page.route('**/api/method/nvoos_bridge.api.chat', (route) =>
		route.fulfill({
			status: 502,
			contentType: 'application/json',
			body: JSON.stringify({
				message: {
					success: false,
					error: {
						code: 'upstream_error',
						message: 'The NV oOS target returned an error.',
						status: 502,
					},
				},
			}),
		})
	);

	await page.goto('/nvoos');
	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();

	await page.getByLabel('Message').fill('please fail');
	await page.getByRole('button', { name: 'Send' }).click();

	await expect(page.getByRole('button', { name: 'Retry' })).toBeVisible();
	await expect(page.getByText('upstream_error')).toBeVisible();

	const html = await page.content();
	expect(html).not.toMatch(/Traceback|WP_Error|at Object\./);
});

test('reaches the composer and sends by keyboard', async ({ page }) => {
	await page.goto('/nvoos');
	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();

	const message = page.getByLabel('Message');
	let focused = false;
	for (let presses = 0; presses < 25 && !focused; presses += 1) {
		await page.keyboard.press('Tab');
		focused = await message.evaluate((element) => element === document.activeElement);
	}
	expect(focused, 'Message must be reachable with Tab').toBe(true);

	await page.keyboard.type('keyboard turn');
	await page.keyboard.press('Enter');
	await expect(page.getByText('Fixture reply')).toBeVisible();
});

test('has no serious or critical axe violations', async ({ page }) => {
	await page.goto('/nvoos');
	await expect(page.getByText(/Fixture Assistant/)).toBeVisible();

	const results = await new AxeBuilder({ page }).analyze();
	const blocking = results.violations
		.filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
		.map((violation) => ({
			id: violation.id,
			impact: violation.impact,
			nodes: violation.nodes.map((node) => node.target.join(' ')),
		}));

	expect(
		blocking,
		`axe serious/critical: ${JSON.stringify(blocking, null, 2)}`
	).toEqual([]);
});
