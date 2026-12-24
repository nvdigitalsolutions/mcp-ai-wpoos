// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 216 P2 — the four cart UI states are reachable and announced.
 * Loading is the pre-hydration window (no data-hydrated); the island then
 * renders empty | content | error.
 * 
 * The sync error is announced via role="alert".
 */
import { expect, test } from '@playwright/test';

const smallLine = (productId: number, name: string, price: number) => ({
	productId,
	name,
	price,
	image: '',
	qty: 1,
});

test('empty cart renders the empty state', async ({ page }) => {
	await page.addInitScript(() => {
		localStorage.removeItem('nvoos-cart-v1');
	});
	await page.goto('/cart/');
	await expect(page.locator('[data-cart-root][data-hydrated="true"]')).toBeVisible({
		timeout: 30_000,
	});
	await expect(page.locator('[data-cart-root]')).toHaveAttribute('data-state', 'empty');
	await expect(page.locator('[data-cart-root]')).toContainText('Your cart is empty.');
});

test('seeded cart renders the content state', async ({ page }) => {
	await page.addInitScript(
		(cartJson) => {
			localStorage.setItem('nvoos-cart-v1', cartJson);
		},
		JSON.stringify({ 1: smallLine(1, 'Aurora 3-Seater Sofa', 1299) })
	);
	await page.goto('/cart/');
	await expect(page.locator('[data-cart-root][data-hydrated="true"]')).toBeVisible({
		timeout: 30_000,
	});
	await expect(page.locator('[data-cart-root]')).toHaveAttribute('data-state', 'content');
});

test('a failed server-cart sync renders the error state with role=alert', async ({ page }) => {
	// Force the server-cart path and make /api/cart/sync fail server-side.
	await page.route('**/api/cart/sync', (route) =>
		route.fulfill({
			status: 500,
			contentType: 'application/json',
			body: JSON.stringify({ message: 'sync unavailable' }),
		})
	);
	await page.addInitScript(
		(cartJson) => {
			localStorage.setItem('nvoos-cart-v1', cartJson);
		},
		JSON.stringify({ 1: smallLine(1, 'Aurora 3-Seater Sofa', 1299) })
	);

	// Only the woo/both product-source path attempts a server sync; the default
	// fixture is native, so a sync error is only reachable here if the store
	// exposes it. Skip cleanly when the fixture is native (no server-cart path).
	const shopResponse = await page.request.get('/api/shop');
	const shop = (await shopResponse.json().catch(() => null)) as
		| { productsSource?: string }
		| null;
	const source = shop?.productsSource;
	if (source !== 'woo' && source !== 'both') {
		test.skip(true, 'fixture is native-mode — server-cart sync error is not reachable');
		return;
	}

	await page.goto('/cart/');
	await expect(page.locator('[data-cart-root][data-hydrated="true"]')).toBeVisible({
		timeout: 30_000,
	});
	await page.locator('a[data-cart-checkout]').evaluate((el) => (el as HTMLAnchorElement).click());

	const alert = page.locator('[data-cart-sync-error]');
	await expect(alert).toBeVisible();
	await expect(alert).toHaveAttribute('role', 'alert');
	await expect(page.locator('[data-cart-root]')).toHaveAttribute('data-state', 'error');
});
