// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Invoice report model — the order-scoped sibling of the page
// report model (Proposal 186 §7, ecommerce track).
//
// The PDF and DOCX renderers consume the flat `ReportModel`; this module turns
// an order payload into that shape, so an invoice reuses the same renderers
// (and the same table/heading accessibility) with no renderer change.
//
// Amounts are MAJOR units (19.99), never minor units. The model is
// deterministic: `generatedAt` is the issue date (an explicit `generatedAt`
// wins), never the wall clock, so tests and re-renders are stable.
// ---------------------------------------------------------------------------

import type { ReportBlock, ReportModel } from './model';

export interface InvoiceParty {
	name: string;
	email?: string;
	address?: string[];
	taxId?: string;
}

export interface InvoiceLine {
	description: string;
	quantity: number;
	unitPrice: number;
	sku?: string;
}

export interface InvoiceInput {
	/** Human invoice number (`INV-2026-0042`). */
	number: string;
	/** ISO date/time the invoice was issued. */
	issuedAt: string;
	/** ISO 4217 code (`USD`, `LKR`). */
	currency: string;
	/** BCP 47 locale for money formatting; defaults to `en`. */
	locale?: string;
	seller?: InvoiceParty;
	customer?: InvoiceParty;
	lines: InvoiceLine[];
	shipping?: number;
	tax?: number;
	discount?: number;
	/** Order-level fees (Woo's `get_fee_total()`), kept separate from shipping
	 *  so the totals never claim a fee was postage. */
	fees?: number;
	notes?: string;
	/** Overrides the model's generatedAt; defaults to `issuedAt`. */
	generatedAt?: string;
}

const MAX_TEXT = 300;
const MAX_LINES = 100;

const text = (value: unknown): string =>
	typeof value === 'string' ? value.trim().replace(/\s+/g, ' ').slice(0, MAX_TEXT) : '';

const amount = (value: unknown): number => {
	const number = typeof value === 'number' ? value : Number(value);
	if (!Number.isFinite(number)) {
		return 0;
	}
	return Math.round(number * 100) / 100;
};

/** Format a major-unit amount, falling back to a plain code + value. */
export function formatMoney(value: number, currency: string, locale?: string): string {
	try {
		return new Intl.NumberFormat(locale || 'en', {
			style: 'currency',
			currency,
		}).format(value);
	} catch {
		return `${currency} ${value.toFixed(2)}`;
	}
}

/** Address lines as one readable paragraph. */
const addressText = (party?: InvoiceParty): string =>
	(party?.address ?? [])
		.map((line) => text(line))
		.filter(Boolean)
		.join(', ');

/**
 * Build the flat report model for an invoice.
 *
 * Invalid lines (non-positive quantity, non-finite price) are dropped rather
 * than producing a nonsense total; an invoice with no valid lines still builds
 * a valid document with a visible note.
 */
export function buildInvoiceReportModel(input: InvoiceInput): ReportModel {
	const currency = (input.currency || 'USD').toUpperCase().slice(0, 3);
	const locale = input.locale;
	const money = (value: number) => formatMoney(value, currency, locale);

	const lines = (Array.isArray(input.lines) ? input.lines : [])
		.slice(0, MAX_LINES)
		.filter((line) => {
			const quantity = Number(line?.quantity);
			const unitPrice = Number(line?.unitPrice);
			return Number.isFinite(quantity) && quantity > 0 && Number.isFinite(unitPrice);
		})
		.map((line) => ({
			description: text(line?.description) || 'Item',
			quantity: Math.floor(Number(line.quantity)),
			unitPrice: Math.max(0, amount(line.unitPrice)),
			sku: text(line?.sku),
		}));

	const blocks: ReportBlock[] = [];

	if (input.seller?.name) {
		const seller = [text(input.seller.name), addressText(input.seller), input.seller.taxId ? `Tax ID ${text(input.seller.taxId)}` : '']
			.filter(Boolean)
			.join(' | ');
		blocks.push({ kind: 'paragraph', text: seller });
	}

	if (input.customer?.name) {
		const customer = [text(input.customer.name), addressText(input.customer), text(input.customer.email)]
			.filter(Boolean)
			.join(' | ');
		blocks.push({ kind: 'paragraph', text: `Bill to: ${customer}` });
	}

	blocks.push({ kind: 'paragraph', text: `Invoice ${text(input.number)} | Issued ${text(input.issuedAt)}` });

	if (lines.length === 0) {
		blocks.push({ kind: 'note', text: 'This invoice has no line items.' });
	} else {
		blocks.push({
			kind: 'table',
			caption: 'Line items',
			head: ['Description', 'Qty', 'Unit price', 'Amount'],
			rows: lines.map((line) => [
				line.sku ? `${line.description} (${line.sku})` : line.description,
				String(line.quantity),
				line.unitPrice.toFixed(2),
				money(line.unitPrice * line.quantity),
			]),
		});
	}

	const subtotal = amount(lines.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0));
	const discount = Math.max(0, amount(input.discount));
	const shipping = Math.max(0, amount(input.shipping));
	const fees = Math.max(0, amount(input.fees));
	const tax = Math.max(0, amount(input.tax));
	const total = Math.max(0, amount(subtotal - discount + fees + shipping + tax));

	const totals: string[][] = [['Subtotal', money(subtotal)]];
	if (discount > 0) {
		totals.push(['Discount', `-${money(discount)}`]);
	}
	if (fees > 0) {
		totals.push(['Fees', money(fees)]);
	}
	if (shipping > 0) {
		totals.push(['Shipping', money(shipping)]);
	}
	if (tax > 0) {
		totals.push(['Tax', money(tax)]);
	}
	totals.push(['Total', money(total)]);

	blocks.push({
		kind: 'table',
		caption: 'Totals',
		head: ['', 'Amount'],
		rows: totals,
	});

	const notes = text(input.notes);
	if (notes) {
		blocks.push({ kind: 'note', text: notes });
	}

	return {
		title: `Invoice ${text(input.number)}`,
		generatedAt: text(input.generatedAt) || text(input.issuedAt),
		blocks,
	};
}
