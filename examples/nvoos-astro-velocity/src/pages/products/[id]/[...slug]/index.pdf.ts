// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview PDF export route — the product spec sheet, sibling to
// index.md (the PDP's share/print artifact).
//
// The same facts the page shows (price, description, variant matrix, POD size
// guide) flattened to report blocks. Published products only — a draft must
// never be downloadable.
// ---------------------------------------------------------------------------

import type { APIRoute } from 'astro';
import { getProduct } from '../../../../lib/commerce/client';
import { isPublished } from '../../../../lib/commerce/publish';
import {
	normalizeProductMedia,
	sanitizeDescription,
} from '../../../../lib/commerce/normalize';
import { textFromHtml } from '../../../../lib/llms';
import { resolveSizeGuideBlock } from '../../../../lib/size-guide/printful';
import { buildProductReportModel } from '../../../../lib/report/product';
import { renderReportPdf } from '../../../../lib/report/pdf';

const notFound = () => new Response('Product not found', { status: 404 });

export const GET: APIRoute = async ({ params, url }) => {
	const id = Number(params.id ?? 0);
	if (!Number.isInteger(id) || id <= 0) {
		return notFound();
	}

	const raw = await getProduct(id, url);
	if (!raw || !isPublished(raw)) {
		return notFound();
	}

	const product = normalizeProductMedia(raw);
	const model = buildProductReportModel(product, {
		descriptionText: textFromHtml(sanitizeDescription(product.description)),
		sizeGuide: resolveSizeGuideBlock(product.sizeGuide),
	});

	try {
		const pdf = await renderReportPdf(model);
		const slug =
			(product.name || 'product')
				.toLowerCase()
				.replace(/[^a-z0-9]+/g, '-')
				.replace(/^-+|-+$/g, '') || 'product';

		return new Response(new Uint8Array(pdf), {
			headers: {
				'Content-Type': 'application/pdf',
				'Content-Disposition': `inline; filename="${slug}.pdf"`,
				'Cache-Control': 'public, max-age=300, s-maxage=300',
				'X-Robots-Tag': 'noindex',
			},
		});
	} catch {
		return new Response('PDF generation failed', { status: 500 });
	}
};
