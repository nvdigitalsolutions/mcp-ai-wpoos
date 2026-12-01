// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Service-fee model tests.
 *
 * Purchase mode: the platform fee is collected on top-up and inference is
 * billed at upstream cost. Usage mode is the legacy per-request markup.
 */

import { describe, expect, it } from 'vitest';
import { computeBilling } from '../src/billing';
import { computeTopupTotals, serviceFeeMode, serviceFeeRate } from '../src/utils';
import type { Env } from '../src/types';

function env(overrides: Record<string, string>): Env {
	return overrides as unknown as Env;
}

describe('service-fee mode', () => {
	it('defaults to usage mode for backwards compatibility', () => {
		expect(serviceFeeMode({})).toBe('usage');
		expect(serviceFeeMode({ SERVICE_FEE_MODE: 'PURCHASE' })).toBe('purchase');
	});

	it('falls back to 7% when no rate is configured', () => {
		expect(serviceFeeRate({})).toBe(0.07);
		expect(serviceFeeRate({ SERVICE_FEE_RATE: '0.09', MARKUP_RATE: '0.07' })).toBe(0.09);
		expect(serviceFeeRate({ MARKUP_RATE: '0.05' })).toBe(0.05);
	});
});

describe('computeBilling', () => {
	it('does not mark up inference in purchase mode', () => {
		const pricing = computeBilling(
			env({ SERVICE_FEE_MODE: 'purchase', SERVICE_FEE_RATE: '0.07', MARKUP_RATE: '0' }),
			0.000149
		);
		expect(pricing.wholesale_micro_usd).toBe(149);
		expect(pricing.fee_micro_usd).toBe(0);
		expect(pricing.total_micro_usd).toBe(149);
	});

	it('keeps the metered markup in usage mode', () => {
		const pricing = computeBilling(env({ SERVICE_FEE_MODE: 'usage', MARKUP_RATE: '0.07' }), 0.000149);
		expect(pricing.wholesale_micro_usd).toBe(149);
		expect(pricing.fee_micro_usd).toBe(10);
		expect(pricing.total_micro_usd).toBe(159);
	});
});

	describe('computeTopupTotals', () => {
	it('grosses up one all-in fee so the platform nets 7% on a $25 top-up', () => {
		const totals = computeTopupTotals(
			{
				SERVICE_FEE_MODE: 'purchase',
				SERVICE_FEE_RATE: '0.07',
				STRIPE_FEE_PERCENT: '0.029',
				STRIPE_FEE_FIXED_USD: '0.30',
			},
			25
		);

		// total = (25 * 1.07 + 0.30) / (1 - 0.029) = 27.8578... -> 27.86.
		// processor = 27.86 * 0.029 + 0.30 = 1.10794 -> 1.11.
		// service = 2.86 - 1.11 = 1.75 (exactly 7% of the credit).
		expect(totals.credit_micro_usd).toBe(25_000_000);
		expect(totals.service_fee_micro_usd).toBe(1_750_000);
		expect(totals.processor_fee_micro_usd).toBe(1_110_000);
		expect(totals.total_micro_usd).toBe(27_860_000);
	});

	it('keeps the split internally consistent', () => {
		const totals = computeTopupTotals(
			{
				SERVICE_FEE_MODE: 'purchase',
				SERVICE_FEE_RATE: '0.07',
				STRIPE_FEE_PERCENT: '0.029',
				STRIPE_FEE_FIXED_USD: '0.30',
			},
			100
		);

		expect(
			totals.credit_micro_usd +
				totals.service_fee_micro_usd +
				totals.processor_fee_micro_usd
		).toBe(totals.total_micro_usd);
		// (100 * 1.07 + 0.30) / 0.971 = 110.5046 -> 110.50; service = 7.00.
		expect(totals.service_fee_micro_usd).toBe(7_000_000);
	});

	it('leaves the service fee at zero in usage mode', () => {
		const totals = computeTopupTotals(
			{
				SERVICE_FEE_MODE: 'usage',
				MARKUP_RATE: '0.07',
				STRIPE_FEE_PERCENT: '0.029',
				STRIPE_FEE_FIXED_USD: '0.30',
			},
			25
		);

		// 25 * 0.029 + 0.30 = 1.025 -> 1.03.
		expect(totals.service_fee_micro_usd).toBe(0);
		expect(totals.processor_fee_micro_usd).toBe(1_030_000);
		expect(totals.total_micro_usd).toBe(26_030_000);
	});
});
