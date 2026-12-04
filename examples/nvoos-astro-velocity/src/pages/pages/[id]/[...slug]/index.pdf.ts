// SPDX-License-Identifier: MIT
// @fileoverview PDF export route — the PDF variant of a CMS page, sibling to
// index.md (Proposal 136 §4.4 export surface).
//
// A report is a page document: the same Portable Text that renders the web
// page is converted to the flat report model and rendered to PDF. Charts and
// calendars become tables. Published pages only — a draft must never be
// downloadable.
import type { APIRoute } from 'astro';
import { getPage } from '../../../../lib/commerce/client';
import { isPublished } from '../../../../lib/commerce/publish';
import { contentBody } from '../../../../lib/content/render';
import { textFromHtml } from '../../../../lib/llms';
import { buildPlainTextReportModel, buildReportModel } from '../../../../lib/report/model';
import { renderReportPdf } from '../../../../lib/report/pdf';

const notFound = () => new Response('Page not found', { status: 404 });

export const GET: APIRoute = async ({ params, url }) => {
	const id = Number(params.id ?? 0);
	if (!Number.isInteger(id) || id <= 0) {
		return notFound();
	}

	const page = await getPage(id, url);
	if (!page || !isPublished(page)) {
		return notFound();
	}

	const body = contentBody(page);
	const model = body.blocks
		? buildReportModel(page, body.blocks)
		: buildPlainTextReportModel(page, textFromHtml(body.html));

	try {
		const pdf = await renderReportPdf(model);
		const slug =
			(page.slug || 'report')
				.replace(/[^a-z0-9-]+/gi, '-')
				.replace(/^-+|-+$/g, '') || 'report';

		return new Response(new Uint8Array(pdf), {
			headers: {
				'Content-Type': 'application/pdf',
				'Content-Disposition': `inline; filename="${slug}.pdf"`,
				// Same window as the page's own route cache; the render is
				// deterministic for identical content + day.
				'Cache-Control': 'public, max-age=300, s-maxage=300',
				'X-Robots-Tag': 'noindex',
			},
		});
	} catch {
		return new Response('PDF generation failed', { status: 500 });
	}
};
