// SPDX-License-Identifier: MIT
/**
 * @fileoverview Order invoice client (Proposal 186 §7, ecommerce): endpoint
 * construction, document validation, and the not-found / unavailable /
 * malformed split the export routes depend on.
 */

import { describe, expect, it } from 'vitest';

import {
	ORDER_KEY_PATTERN,
	buildOrderInvoiceUrl,
	fetchOrderInvoice,
	loadInvoiceModel,
	orderInvoiceSchema,
	readOrderInvoiceConfig,
	toInvoiceInput,
} from '../../src/lib/commerce/order-invoice';

const DOC = {
	orderId: 42,
	number: 'INV-2026-0042',
	issuedAt: '2026-12-04T00:00:00+00:00',
	status: 'processing',
	currency: 'USD',
	seller: { name: 'NV Digital', address: ['1 Main St', 'Colombo'] },
	customer: { name: 'Ada Lovelace', email: 'ada@example.com', address: ['2 Side St'] },
	lines: [{ description: 'Mug', quantity: 2, unitPrice: 10, sku: 'MUG-1' }],
	discount: 1,
	fees: 0.5,
	shipping: 5,
	tax: 2,
	notes: 'Ring the bell.',
};

const jsonResponse = (body: unknown, status = 200): Response =>
	new Response(JSON.stringify(body), {
		status,
		headers: { 'content-type': 'application/json' },
	});

describe('readOrderInvoiceConfig', () => {
	it('is undefined when unset', () => {
		expect(readOrderInvoiceConfig({})).toBeUndefined();
		expect(readOrderInvoiceConfig({ NVOOS_ORDER_INVOICE_URL: '  ' })).toBeUndefined();
	});

	it('appends the route to a namespace base', () => {
		expect(
			readOrderInvoiceConfig({
				NVOOS_ORDER_INVOICE_URL: 'https://shop.example/wp-json/nvoos-commerce/v1/',
			})
		).toEqual({ endpoint: 'https://shop.example/wp-json/nvoos-commerce/v1/checkout/order' });
	});

	it('accepts a full endpoint', () => {
		expect(
			readOrderInvoiceConfig({
				NVOOS_ORDER_INVOICE_URL: 'https://shop.example/v1/checkout/order',
			})
		).toEqual({ endpoint: 'https://shop.example/v1/checkout/order' });
	});
});

describe('buildOrderInvoiceUrl', () => {
	it('puts the key in the query', () => {
		expect(
			buildOrderInvoiceUrl({ endpoint: 'https://x.test/v1/checkout/order' }, 42, 'wc_order_abc123')
		).toBe('https://x.test/v1/checkout/order/42?key=wc_order_abc123');
	});
});

describe('ORDER_KEY_PATTERN', () => {
	it('accepts the Woo shape only', () => {
		expect(ORDER_KEY_PATTERN.test('wc_order_abc123')).toBe(true);
		expect(ORDER_KEY_PATTERN.test('wc_order_')).toBe(false);
		expect(ORDER_KEY_PATTERN.test('abc123')).toBe(false);
		expect(ORDER_KEY_PATTERN.test('wc_order_ab c')).toBe(false);
	});
});

describe('orderInvoiceSchema', () => {
	it('accepts the bridge document', () => {
		expect(orderInvoiceSchema.safeParse(DOC).success).toBe(true);
	});

	it('rejects a non-3-letter currency and a missing number', () => {
		expect(orderInvoiceSchema.safeParse({ ...DOC, currency: 'US' }).success).toBe(false);
		expect(orderInvoiceSchema.safeParse({ ...DOC, number: '' }).success).toBe(false);
	});
});

describe('toInvoiceInput', () => {
	it('carries fees and the seller/customer blocks', () => {
		const doc = orderInvoiceSchema.parse(DOC);
		expect(toInvoiceInput(doc, 'en-US')).toMatchObject({
			number: 'INV-2026-0042',
			currency: 'USD',
			locale: 'en-US',
			fees: 0.5,
			shipping: 5,
			tax: 2,
			discount: 1,
		});
	});
});

describe('fetchOrderInvoice', () => {
	const config = { endpoint: 'https://x.test/v1/checkout/order' };

	it('reads the document', async () => {
		const result = await fetchOrderInvoice(
			42,
			'wc_order_abc',
			config,
			(async () => jsonResponse(DOC)) as unknown as typeof fetch
		);
		expect(result.ok).toBe(true);
	});

	it('maps 404 and 403 to not-found', async () => {
		for (const status of [404, 403]) {
			const result = await fetchOrderInvoice(
				42,
				'wc_order_abc',
				config,
				(async () => jsonResponse({}, status)) as unknown as typeof fetch
			);
			expect(result).toEqual({ ok: false, reason: 'not-found' });
		}
	});

	it('maps a transport failure and a 5xx to unavailable', async () => {
		const thrown = await fetchOrderInvoice(42, 'wc_order_abc', config, (async () => {
			throw new Error('offline');
		}) as unknown as typeof fetch);
		expect(thrown).toEqual({ ok: false, reason: 'unavailable' });

		const serverError = await fetchOrderInvoice(
			42,
			'wc_order_abc',
			config,
			(async () => jsonResponse({}, 500)) as unknown as typeof fetch
		);
		expect(serverError).toEqual({ ok: false, reason: 'unavailable' });
	});

	it('maps a body that does not match the schema to malformed', async () => {
		const result = await fetchOrderInvoice(
			42,
			'wc_order_abc',
			config,
			(async () => jsonResponse({ orderId: 42 })) as unknown as typeof fetch
		);
		expect(result).toEqual({ ok: false, reason: 'malformed' });
	});
});

describe('loadInvoiceModel', () => {
	const env = { NVOOS_ORDER_INVOICE_URL: 'https://x.test/v1' };

	it('404s when the endpoint is unconfigured', async () => {
		expect(await loadInvoiceModel(42, 'wc_order_abc', {})).toEqual({ ok: false, status: 404 });
	});

	it('builds the report model on success', async () => {
		const result = await loadInvoiceModel(
			42,
			'wc_order_abc',
			env,
			(async () => jsonResponse(DOC)) as unknown as typeof fetch
		);
		expect(result.ok).toBe(true);
		if (result.ok) {
			expect(result.doc.number).toBe('INV-2026-0042');
			expect(result.model.title).toContain('INV-2026-0042');
			const totals = result.model.blocks.find(
				(block) => block.kind === 'table' && block.caption === 'Totals'
			);
			expect(totals).toBeDefined();
		}
	});

	it('maps the failure reasons to route statuses', async () => {
		expect(
			await loadInvoiceModel(
				42,
				'wc_order_abc',
				env,
				(async () => jsonResponse({}, 404)) as unknown as typeof fetch
			)
		).toEqual({ ok: false, status: 404 });

		expect(
			await loadInvoiceModel(
				42,
				'wc_order_abc',
				env,
				(async () => jsonResponse({ orderId: 42 })) as unknown as typeof fetch
			)
		).toEqual({ ok: false, status: 422 });

		expect(
			await loadInvoiceModel(
				42,
				'wc_order_abc',
				env,
				(async () => jsonResponse({}, 503)) as unknown as typeof fetch
			)
		).toEqual({ ok: false, status: 502 });
	});
});
