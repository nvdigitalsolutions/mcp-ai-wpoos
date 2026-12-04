// SPDX-License-Identifier: MIT
/**
 * @fileoverview Report DOCX renderer (Proposal 186 W4): the outline mapping and
 * a real OOXML ZIP container.
 */
import { describe, expect, it } from 'vitest';

import type { ReportModel } from '../../src/lib/report/model';
import { docxOutline, renderReportDocx } from '../../src/lib/report/docx';

const MODEL: ReportModel = {
	title: 'Annual Report',
	generatedAt: '2026-12-04T00:00:00.000Z',
	language: 'en',
	blocks: [
		{ kind: 'heading', level: 2, text: 'Revenue' },
		{ kind: 'paragraph', text: 'A strong year.' },
		{ kind: 'list', ordered: false, items: ['One', 'Two'] },
		{ kind: 'list', ordered: true, items: ['First', 'Second'] },
		{
			kind: 'table',
			caption: 'Sales',
			head: ['Region', 'Q1'],
			rows: [['North', '10']],
		},
		{ kind: 'note', text: 'Provisional.' },
	],
};

describe('docxOutline', () => {
	it('starts with the title and the generation stamp', () => {
		const outline = docxOutline(MODEL);
		expect(outline.blocks[0]).toEqual({ kind: 'heading', level: 1, text: 'Annual Report' });
		expect(outline.blocks[1]).toEqual({
			kind: 'paragraph',
			text: 'Generated 2026-12-04T00:00:00.000Z',
		});
		expect(outline.language).toBe('en');
	});

	it('preserves every report block kind', () => {
		const kinds = docxOutline(MODEL).blocks.slice(2).map((block) => block.kind);
		expect(kinds).toEqual(['heading', 'paragraph', 'list', 'list', 'table', 'note']);
	});

	it('keeps heading levels and table captions', () => {
		const blocks = docxOutline(MODEL).blocks;
		expect(blocks[2]).toEqual({ kind: 'heading', level: 2, text: 'Revenue' });
		const table = blocks.find((block) => block.kind === 'table');
		expect(table).toMatchObject({ caption: 'Sales', head: ['Region', 'Q1'] });
	});

	it('omits language when the model has none', () => {
		const outline = docxOutline({ title: 'T', generatedAt: 'now', blocks: [] });
		expect(outline).not.toHaveProperty('language');
	});
});

describe('renderReportDocx', () => {
	it('returns a real OOXML ZIP container', async () => {
		const docx = await renderReportDocx(MODEL);
		expect(docx).toBeInstanceOf(Uint8Array);
		// Every OOXML package is a ZIP: PK\x03\x04.
		expect(Array.from(docx.slice(0, 4))).toEqual([0x50, 0x4b, 0x03, 0x04]);
		expect(docx.byteLength).toBeGreaterThan(1000);
	});

	it('still produces a valid file for an empty model', async () => {
		const docx = await renderReportDocx({
			title: 'Empty',
			generatedAt: 'now',
			blocks: [],
		});
		expect(Array.from(docx.slice(0, 4))).toEqual([0x50, 0x4b, 0x03, 0x04]);
	});
});
