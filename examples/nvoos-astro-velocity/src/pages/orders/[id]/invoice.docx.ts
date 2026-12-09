// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview /orders/{id}/invoice.docx — the Word variant of the same
// order invoice, a sibling of invoice.pdf (Proposal 186 W4).
//
// Same authorization (the order key), same 404 discipline, same `private,
// no-store`; the only difference is a download disposition — an invoice is
// something a customer files, so Word is an attachment, not an inline preview.
import type { APIRoute } from 'astro';
import { ORDER_KEY_PATTERN, loadInvoiceModel } from '../../../lib/commerce/order-invoice';
import { DOCX_CONTENT_TYPE } from '../../../lib/report/mime';
import { renderReportDocx } from '../../../lib/report/docx';

export const prerender = false;

const notFound = () => new Response('Order not found', { status: 404 });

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
		const docx = await renderReportDocx(loaded.model);
		return new Response(docx, {
			headers: {
				'Content-Type': DOCX_CONTENT_TYPE,
				'Content-Disposition': `attachment; filename="${safeStem(loaded.doc.number)}.docx"`,
				'Cache-Control': 'private, no-store',
				'X-Robots-Tag': 'noindex',
			},
		});
	} catch {
		console.error('[invoice] docx generation failed');
		return new Response('Invoice generation failed', { status: 500 });
	}
};
