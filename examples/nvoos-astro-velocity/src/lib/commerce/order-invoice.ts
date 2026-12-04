// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Order invoice client — the ORDER-scoped sibling of the page
// report surface (Proposal 186 §7, ecommerce track).
//
// The storefront never reads WooCommerce directly. One key-gated bridge route
// (`GET …/checkout/order/{id}?key=wc_order_…`) returns the invoice document,
// and the order key is the capability — the same secret Woo puts in its own
// order-received/order-pay URLs. Nothing here caches: an invoice is
// per-customer data.
//
// Everything except `fetchOrderInvoice` is pure, so the mapping into the
// shared report model is unit-tested without a backend.
// ---------------------------------------------------------------------------

import { z } from 'zod';
import { buildInvoiceReportModel, type InvoiceInput } from '../report/invoice';
import type { ReportModel } from '../report/model';

const partySchema = z.object({
	name: z.string(),
	email: z.string().optional(),
	address: z.array(z.string()).optional(),
	taxId: z.string().optional(),
});

export const orderInvoiceSchema = z.object({
	orderId: z.number().int().positive(),
	number: z.string().min(1),
	issuedAt: z.string().min(1),
	status: z.string().optional(),
	currency: z.string().length(3),
	seller: partySchema.optional(),
	customer: partySchema.optional(),
	lines: z.array(
		z.object({
			description: z.string(),
			quantity: z.number(),
			unitPrice: z.number(),
			sku: z.string().optional(),
		})
	),
	discount: z.number().optional(),
	fees: z.number().optional(),
	shipping: z.number().optional(),
	tax: z.number().optional(),
	notes: z.string().optional(),
});

export type OrderInvoice = z.infer<typeof orderInvoiceSchema>;

/** Accepted order-key shape — the same guard the thanks route uses. */
export const ORDER_KEY_PATTERN = /^wc_order_[A-Za-z0-9]+$/;

export interface OrderInvoiceConfig {
	/** Absolute endpoint, always ending in `/checkout/order`. */
	endpoint: string;
}

/**
 * The invoice endpoint an operator configured, or nothing.
 *
 * `NVOOS_ORDER_INVOICE_URL` accepts either the bridge REST namespace or the
 * full `/checkout/order` path, so an operator can paste whichever their
 * dashboard shows. The host belongs in configuration, never in `src/` — the
 * contract gate enforces that split (and scripts/serve.mjs owns the proxy).
 */
export function readOrderInvoiceConfig(
	env: Record<string, string | undefined>
): OrderInvoiceConfig | undefined {
	const raw = (env.NVOOS_ORDER_INVOICE_URL ?? '').trim();
	if (raw === '') {
		return undefined;
	}
	const base = raw.replace(/\/+$/, '');
	return {
		endpoint: base.endsWith('/checkout/order') ? base : `${base}/checkout/order`,
	};
}

/** `…/checkout/order/42?key=wc_order_…` */
export function buildOrderInvoiceUrl(
	config: OrderInvoiceConfig,
	orderId: number,
	orderKey: string
): string {
	const params = new URLSearchParams({ key: orderKey });
	return `${config.endpoint}/${orderId}?${params.toString()}`;
}

/** The bridge document as the shared report-model input. */
export function toInvoiceInput(doc: OrderInvoice, locale?: string): InvoiceInput {
	return {
		number: doc.number,
		issuedAt: doc.issuedAt,
		currency: doc.currency,
		locale,
		seller: doc.seller,
		customer: doc.customer,
		lines: doc.lines,
		shipping: doc.shipping,
		tax: doc.tax,
		discount: doc.discount,
		fees: doc.fees,
		notes: doc.notes,
	};
}

export type OrderInvoiceResult =
	| { ok: true; data: OrderInvoice }
	| { ok: false; reason: 'not-found' | 'unavailable' | 'malformed' };

/**
 * Read one invoice. Never throws — the route maps the reason to a status.
 *
 * A 404/403 from the bridge is `not-found` (the bridge deliberately answers
 * the same 404 for a wrong key), a network error or 5xx is `unavailable`, and a
 * body that does not match the schema is `malformed` rather than a partial
 * invoice.
 */
export async function fetchOrderInvoice(
	orderId: number,
	orderKey: string,
	config: OrderInvoiceConfig,
	fetchImpl: typeof fetch = fetch
): Promise<OrderInvoiceResult> {
	let response: Response;
	try {
		response = await fetchImpl(buildOrderInvoiceUrl(config, orderId, orderKey), {
			headers: { accept: 'application/json' },
			signal: AbortSignal.timeout(5000),
		});
	} catch {
		return { ok: false, reason: 'unavailable' };
	}

	if (response.status === 404 || response.status === 403) {
		return { ok: false, reason: 'not-found' };
	}
	if (!response.ok) {
		return { ok: false, reason: 'unavailable' };
	}

	const payload = await response.json().catch(() => null);
	const parsed = orderInvoiceSchema.safeParse(payload);
	if (!parsed.success) {
		return { ok: false, reason: 'malformed' };
	}
	return { ok: true, data: parsed.data };
}

/**
 * Read one order and build its report model — the two export routes' shared
 * body.
 *
 * 404 for every "not yours / not here" outcome (including an unconfigured
 * endpoint: the surface should not advertise that it exists), 502 when the
 * bridge is configured but unreachable, 422 when it answered with a body we
 * cannot trust.
 */
export async function loadInvoiceModel(
	orderId: number,
	orderKey: string,
	env: Record<string, string | undefined>,
	fetchImpl: typeof fetch = fetch
): Promise<
	| { ok: true; model: ReportModel; doc: OrderInvoice }
	| { ok: false; status: 404 | 422 | 502 }
> {
	const config = readOrderInvoiceConfig(env);
	if (!config) {
		return { ok: false, status: 404 };
	}

	const result = await fetchOrderInvoice(orderId, orderKey, config, fetchImpl);
	if (!result.ok) {
		if (result.reason === 'not-found') {
			return { ok: false, status: 404 };
		}
		return { ok: false, status: result.reason === 'malformed' ? 422 : 502 };
	}

	return {
		ok: true,
		doc: result.data,
		model: buildInvoiceReportModel(toInvoiceInput(result.data)),
	};
}
