// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 216 P0 — computeCartTotals is pure display math.
 * Unit-tested without WooCommerce; the server stays authoritative.
 * 
 * Covers the rule table: subtotal, threshold shipping, percent discount
 * and round2 totals, including zero-preservation.
 */
import { describe, expect, it } from 'vitest';
import { computeCartTotals } from '../../src/lib/commerce/cart-math';
import type { CartLine } from '../../src/lib/store/cart';

const line = (productId: number, price: number, qty: number): CartLine => ({
	productId,
	name: `Product ${productId}`,
	price,
	image: '',
	qty,
});

describe('computeCartTotals', () => {
	it('returns all zeros for an empty cart', () => {
		expect(computeCartTotals([])).toEqual({
			subtotal: 0,
			shipping: 0,
			discount: 0,
			total: 0,
		});
	});

	it('multiplies price by quantity for a single line', () => {
		const totals = computeCartTotals([line(1, 10, 3)]);
		expect(totals.subtotal).toBe(30);
		expect(totals.total).toBe(30);
		expect(totals.shipping).toBe(0);
		expect(totals.discount).toBe(0);
	});

	it('sums multiple lines', () => {
		const totals = computeCartTotals([line(1, 10, 2), line(2, 5, 1)]);
		expect(totals.subtotal).toBe(25);
	});

	it('preserves zeros as numbers, never truthy-zero bugs', () => {
		const totals = computeCartTotals([line(1, 10, 1)]);
		expect(totals.shipping).toBe(0);
		expect(totals.discount).toBe(0);
		expect(typeof totals.total).toBe('number');
	});

	it('applies flat shipping below the threshold', () => {
		const totals = computeCartTotals([line(1, 10, 1)], {
			shippingThreshold: 50,
			shippingFlat: 5,
		});
		expect(totals.shipping).toBe(5);
		expect(totals.total).toBe(15);
	});

	it('does not charge shipping exactly at the threshold', () => {
		const totals = computeCartTotals([line(1, 50, 1)], {
			shippingThreshold: 50,
			shippingFlat: 5,
		});
		expect(totals.shipping).toBe(0);
	});

	it('does not charge shipping above the threshold', () => {
		const totals = computeCartTotals([line(1, 60, 1)], {
			shippingThreshold: 50,
			shippingFlat: 5,
		});
		expect(totals.shipping).toBe(0);
	});

	it('applies a per-line percentage discount', () => {
		const totals = computeCartTotals([line(1, 100, 1)], { discountPercent: 12 });
		expect(totals.discount).toBe(12);
		expect(totals.total).toBe(88);
	});

	it('applies 100% discount cleanly', () => {
		const totals = computeCartTotals([line(1, 20, 2)], { discountPercent: 100 });
		expect(totals.discount).toBe(40);
		expect(totals.total).toBe(0);
	});

	it('combines shipping and discount', () => {
		const totals = computeCartTotals([line(1, 40, 1)], {
			shippingThreshold: 50,
			shippingFlat: 5,
			discountPercent: 10,
		});
		// subtotal 40, shipping 5, discount 4 => total 41
		expect(totals).toEqual({ subtotal: 40, shipping: 5, discount: 4, total: 41 });
	});

	it('stabilises float prices to 2 decimals', () => {
		const totals = computeCartTotals([line(1, 0.1, 1), line(2, 0.2, 1)]);
		expect(totals.subtotal).toBe(0.3);
	});

	it('ignores undefined rules (subtotal + total only)', () => {
		const totals = computeCartTotals([line(1, 10, 2)]);
		expect(totals).toEqual({ subtotal: 20, shipping: 0, discount: 0, total: 20 });
	});

	it('is pure: repeated calls return deep-equal output and do not mutate input', () => {
		const lines = [line(1, 10, 2), line(2, 5, 1)];
		const snapshot = JSON.parse(JSON.stringify(lines));
		const first = computeCartTotals(lines, { shippingThreshold: 50, shippingFlat: 5 });
		const second = computeCartTotals(lines, { shippingThreshold: 50, shippingFlat: 5 });
		expect(first).toEqual(second);
		expect(lines).toEqual(snapshot);
	});

	it('maintains the invariant total === round2(subtotal + shipping - discount)', () => {
		const totals = computeCartTotals([line(1, 33.33, 3)], {
			shippingThreshold: 120,
			shippingFlat: 7.5,
			discountPercent: 15,
		});
		const expected =
			Math.round((totals.subtotal + totals.shipping - totals.discount + Number.EPSILON) * 100) /
			100;
		expect(totals.total).toBe(expected);
	});
});
