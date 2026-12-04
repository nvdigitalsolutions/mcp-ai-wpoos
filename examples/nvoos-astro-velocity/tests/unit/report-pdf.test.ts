// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview End-to-end test that the report renderer emits a PDF.
//
// This is the end-to-end proof for the export: @react-pdf/renderer runs in
// Node (no Chromium), so the same call the endpoint makes is exercised here.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { renderReportPdf } from '../../src/lib/report/pdf';
import type { ReportModel } from '../../src/lib/report/model';

const model: ReportModel = {
	title: 'Quarterly performance',
	generatedAt: '2026-12-04T00:00:00.000Z',
	blocks: [
		{ kind: 'heading', level: 2, text: 'Summary' },
		{ kind: 'paragraph', text: 'Revenue grew 12% against the prior quarter.' },
		{ kind: 'list', ordered: false, items: [ 'North', 'South' ] },
		{
			kind: 'table',
			caption: 'Sessions by month',
			head: [ '', 'Sessions' ],
			rows: [ [ 'Jan', '1200' ], [ 'Feb', '1450' ] ],
		},
		{ kind: 'note', text: '[Live product grid: 3 products]' },
	],
};

describe('renderReportPdf', () => {
	it('returns PDF bytes', async () => {
		const buffer = await renderReportPdf(model);
		expect(buffer.subarray(0, 5).toString('latin1')).toBe('%PDF-');
		expect(buffer.length).toBeGreaterThan(1500);
	});

	it('renders an empty report without throwing', async () => {
		const buffer = await renderReportPdf({
			title: 'Empty',
			generatedAt: '2026-12-04T00:00:00.000Z',
			blocks: [],
		});
		expect(buffer.subarray(0, 5).toString('latin1')).toBe('%PDF-');
	});
});
