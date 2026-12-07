// SPDX-License-Identifier: MIT
/**
 * @fileoverview Commerce globals placeholder for the forged storefront.
 *
 * The forge rewrites this file at scaffold time from the site profile:
 * `mode: 'handoff'` keeps WooCommerce's cart, `mode: 'on-site'` emits the
 * forged cart and checkout. Edits here are overwritten on the next scaffold.
 */
export const commerce = {
	mode: 'handoff' as 'on-site' | 'handoff',
	cartUrl: '/cart/',
	checkoutUrl: '/checkout/',
	supportUrl: '/contact/',
	currency: 'USD',
} as const;
