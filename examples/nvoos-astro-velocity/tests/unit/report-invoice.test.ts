// SPDX-License-Identifier: MIT
/**
 * @fileoverview Invoice report model (Proposal 186 §7): totals, line rows,
 * currency formatting, invalid-line handling and deterministic timestamps.
 */

import { describe, expect, it } from 'vitest';

import type { ReportBlock } from '../../src/lib/report/model';
import { buildInvoiceReportModel, formatMoney } from '../../src/lib/report/invoice';

const BASE = {
	number: 'INV-2026-0042',
	issuedAt: '2026-12-04T00:00:00.000Z',
	currency: 'USD',
	locale: 'en-US',
};

function table(model: ReturnType<typeof buildInvoiceReportModel>, caption: string) {
	return model.blocks.find(
		(block): block is Extract<ReportBlock, { kind: 'table' }> =>
			block.kind === 'table' && block.caption === caption
	);
}

describe('formatMoney', () => {
	it('formats a known currency with its locale symbol', () => {
		expect(formatMoney(24.5, 'USD', 'en-US')).toBe('$24.50');
	});

	it('falls back to a code + value for an unknown currency', () => {
		expect(formatMoney(12, 'NOTACURRENCY', 'en-US')).toBe('NOTACURRENCY 12.00');
	});
});

describe('buildInvoiceReportModel', () => {
	it('builds line-item and totals tables', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			lines: [
				{ description: 'Mug', quantity: 2, unitPrice: 10 },
				{ description: 'Tee', quantity: 1, unitPrice: 4.5 },
			],
			discount: 1.5,
			shipping: 5,
			tax: 2,
		});

		const lines = table(model, 'Line items');
		expect(lines?.rows).toEqual([
			['Mug', '2', '10.00', '$20.00'],
			['Tee', '1', '4.50', '$4.50'],
		]);

		const totals = table(model, 'Totals');
		expect(totals?.rows).toEqual([
			['Subtotal', '$24.50'],
			['Discount', '-$1.50'],
			['Shipping', '$5.00'],
			['Tax', '$2.00'],
			['Total', '$30.00'],
		]);
	});

	it('includes the seller, customer and invoice stamp', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			seller: { name: 'NV Digital', address: ['1 Main St', 'Colombo'] },
			customer: { name: 'Ada', email: 'ada@example.com' },
			lines: [{ description: 'Mug', quantity: 1, unitPrice: 10 }],
		});

		const paragraphs = model.blocks
			.filter((block) => block.kind === 'paragraph')
			.map((block) => (block as Extract<ReportBlock, { kind: 'paragraph' }>).text);
		expect(paragraphs).toContain('NV Digital | 1 Main St, Colombo');
		expect(paragraphs).toContain('Bill to: Ada | ada@example.com');
		expect(paragraphs).toContain('Invoice INV-2026-0042 | Issued 2026-12-04T00:00:00.000Z');
	});

	it('keeps order fees separate from shipping and reconciles the total', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			lines: [{ description: 'Mug', quantity: 2, unitPrice: 10 }],
			discount: 2,
			fees: 1.5,
			shipping: 5,
			tax: 2,
		});

		expect(table(model, 'Totals')?.rows).toEqual([
			['Subtotal', '$20.00'],
			['Discount', '-$2.00'],
			['Fees', '$1.50'],
			['Shipping', '$5.00'],
			['Tax', '$2.00'],
			['Total', '$26.50'],
		]);
	});

	it('drops non-positive quantities and non-finite prices', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			lines: [
				{ description: 'Good', quantity: 2, unitPrice: 3 },
				{ description: 'Zero', quantity: 0, unitPrice: 3 },
				{ description: 'NaN', quantity: 1, unitPrice: Number.NaN },
			],
		});

		expect(table(model, 'Line items')?.rows).toEqual([['Good', '2', '3.00', '$6.00']]);
	});

	it('renders a visible note when there are no valid lines', () => {
		const model = buildInvoiceReportModel({ ...BASE, lines: [] });

		expect(table(model, 'Line items')).toBeUndefined();
		expect(
			model.blocks.some((block) => block.kind === 'note' && block.text.includes('no line items'))
		).toBe(true);
		expect(table(model, 'Totals')?.rows).toEqual([
			['Subtotal', '$0.00'],
			['Total', '$0.00'],
		]);
	});

	it('is deterministic: generatedAt defaults to the issue date', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			lines: [{ description: 'Mug', quantity: 1, unitPrice: 10 }],
		});

		expect(model.generatedAt).toBe(BASE.issuedAt);
		expect(buildInvoiceReportModel({ ...BASE, lines: [] })).toEqual(
			buildInvoiceReportModel({ ...BASE, lines: [] })
		);
	});

	it('honours an explicit generatedAt', () => {
		const model = buildInvoiceReportModel({
			...BASE,
			generatedAt: '2027-01-01T00:00:00.000Z',
			lines: [],
		});

		expect(model.generatedAt).toBe('2027-01-01T00:00:00.000Z');
	});
});
