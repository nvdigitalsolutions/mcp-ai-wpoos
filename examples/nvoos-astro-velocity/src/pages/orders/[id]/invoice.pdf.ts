// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview /orders/{id}/invoice.pdf — the order-scoped PDF invoice
// (Proposal 186 §7, ecommerce track).
//
// Authorization is the ORDER KEY in the query string, never the id alone — the
// same capability Woo uses in its order-received/order-pay URLs. A bad id, a
// bad key and an unknown order all answer the same 404.
//
// The document is per-customer data: `private, no-store` (never an edge cache)
// and `X-Robots-Tag: noindex` (never indexed even if a key leaks into a
// referrer).
import type { APIRoute } from 'astro';
import { ORDER_KEY_PATTERN, loadInvoiceModel } from '../../../lib/commerce/order-invoice';
import { PDF_CONTENT_TYPE } from '../../../lib/report/mime';
import { renderReportPdf } from '../../../lib/report/pdf';

export const prerender = false;

const notFound = () => new Response('Order not found', { status: 404 });

/** A filename from the invoice number, never from raw order data. */
const safeStem = (value: string): string =>
	value
		.toLowerCase()
		.replace(/[^a-z0-9-]+/g, '-')
		.replace(/^-+|-+$/g, '')
		.slice(0, 60) || 'invoice';

export const GET: APIRoute = async ({ params, url }) => {
	const rawId = params.id ?? '';
	if (!/^\d{1,12}$/.test(rawId)) {
		return notFound();
	}

	const key = url.searchParams.get('key') ?? '';
	if (!ORDER_KEY_PATTERN.test(key)) {
		return notFound();
	}

	const loaded = await loadInvoiceModel(Number(rawId), key, process.env);
	if (!loaded.ok) {
		if (loaded.status === 404) {
			return notFound();
		}
		return new Response(
			loaded.status === 422 ? 'Order data unavailable' : 'Invoice service unavailable',
			{ status: loaded.status, headers: { 'cache-control': 'no-store' } }
		);
	}

	try {
		const pdf = await renderReportPdf(loaded.model);
		return new Response(new Uint8Array(pdf), {
			headers: {
				'Content-Type': PDF_CONTENT_TYPE,
				'Content-Disposition': `inline; filename="${safeStem(loaded.doc.number)}.pdf"`,
				'Cache-Control': 'private, no-store',
				'X-Robots-Tag': 'noindex',
			},
		});
	} catch {
		console.error('[invoice] pdf generation failed');
		return new Response('Invoice generation failed', { status: 500 });
	}
};
