// SPDX-License-Identifier: MIT
/**
 * @fileoverview cart-math.ts — derived cart totals for DISPLAY only (Proposal 216 P0).
 * 
 * The cart island's totals are computed from line items on every render and
 * never persisted. Totals stored alongside items drift and resist testing;
 * derived totals are pure and auditable. The SERVER remains authoritative:
 * the bridge Store API cart (`/cart/sync`) and the checkout draft order
 * (`GET /checkout` + `expected_total` 409 drift) own the money that is
 * actually charged. This module exists so the UI can show a correct,
 * testable subtotal/shipping/discount/total before it hands off.
 * 
 * Rules (all inputs are major units, same shape as `formatPrice`):
 *   subtotal = Σ price × qty
 *   shipping = (non-empty && threshold > 0 && subtotal < threshold) ? flat : 0
 *   discount = Σ (price × qty × discountPercent/100) when discountPercent > 0
 *   total    = round2(subtotal + shipping − discount)
 * 
 * Every field is a number and zeros are preserved — display code formats them;
 * it never branches on truthiness.
 * 
 */

import type { CartLine } from '../store/cart';

/** Shop-level cart rules. All optional — a missing rule contributes 0. */
export interface CartRules {
	/** Free shipping at/above this subtotal (major units). 0/undefined = no rule. */
	shippingThreshold?: number;
	/** Flat shipping cost applied below the threshold (major units). */
	shippingFlat?: number;
	/** Per-line percentage discount applied when > 0 (0..100). */
	discountPercent?: number;
}

/** Derived totals. Every field is a number; zeros are preserved. */
export interface CartTotals {
	subtotal: number;
	shipping: number;
	discount: number;
	total: number;
}

/** Round to 2 decimals with an epsilon nudge so money display is stable. */
function round2(value: number): number {
	return Math.round((value + Number.EPSILON) * 100) / 100;
}

/** Pure. Derive cart totals from the line items. Never mutates `lines`. */
export function computeCartTotals(lines: CartLine[], rules: CartRules = {}): CartTotals {
	if (lines.length === 0) {
		return { subtotal: 0, shipping: 0, discount: 0, total: 0 };
	}

	let subtotal = 0;
	for (const line of lines) {
		subtotal += line.price * line.qty;
	}
	subtotal = round2(subtotal);

	const threshold = rules.shippingThreshold ?? 0;
	const flat = rules.shippingFlat ?? 0;
	const shipping =
		threshold > 0 && subtotal < threshold ? round2(flat) : 0;

	const percent = rules.discountPercent ?? 0;
	const discount =
		percent > 0
			? round2(lines.reduce((sum, line) => sum + (line.price * line.qty * percent) / 100, 0))
			: 0;

	const total = round2(subtotal + shipping - discount);

	return { subtotal, shipping, discount, total };
}
