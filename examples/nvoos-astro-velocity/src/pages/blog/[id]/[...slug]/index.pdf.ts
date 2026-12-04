// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview PDF export route — the post's PDF variant, sibling to index.md
// (Proposal 136 §4.4 export surface).
//
// Portable Text projects structurally; legacy `contentRendered` HTML degrades
// to paragraph blocks. Published posts only — a draft must never be
// downloadable.
// ---------------------------------------------------------------------------

import type { APIRoute } from 'astro';
import { getPost } from '../../../../lib/commerce/client';
import { isPublished } from '../../../../lib/commerce/publish';
import { contentBody } from '../../../../lib/content/render';
import { textFromHtml } from '../../../../lib/llms';
import { buildPlainTextReportModel, buildReportModel } from '../../../../lib/report/model';
import { renderReportPdf } from '../../../../lib/report/pdf';

const notFound = () => new Response('Post not found', { status: 404 });

export const GET: APIRoute = async ({ params, url }) => {
	const id = Number(params.id ?? 0);
	if (!Number.isInteger(id) || id <= 0) {
		return notFound();
	}

	const post = await getPost(id, url);
	if (!post || !isPublished(post)) {
		return notFound();
	}

	const body = contentBody(post);
	const model = body.blocks
		? buildReportModel(post, body.blocks)
		: buildPlainTextReportModel(post, textFromHtml(body.html));

	try {
		const pdf = await renderReportPdf(model);
		const slug =
			(post.slug || 'post')
				.replace(/[^a-z0-9-]+/gi, '-')
				.replace(/^-+|-+$/g, '') || 'post';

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
