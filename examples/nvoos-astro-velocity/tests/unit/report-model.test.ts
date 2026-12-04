// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the PDF report model's conversion rules.
//
// The PDF itself is covered by report-pdf.test.ts; this suite pins the
// conversion rules a reader sees: headings and paragraphs project, charts and
// calendars become tables, and live blocks degrade to a note instead of
// silently disappearing.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	buildReportModel,
	plainTextToReportBlocks,
	portableTextToReportBlocks,
} from '../../src/lib/report/model';
import type { PortableTextBlock } from '../../src/lib/content/portable-text';

const paragraph = (text: string, style: 'normal' | 'h2' | 'h3' = 'normal'): PortableTextBlock => ({
	_type: 'block',
	style,
	markDefs: [],
	children: [{ _type: 'span', text, marks: [] }],
});

describe('portableTextToReportBlocks', () => {
	it('projects standard blocks, keeping heading level', () => {
		const blocks = portableTextToReportBlocks([
			paragraph('Summary', 'h2'),
			paragraph('Sales were up.'),
			paragraph('Detail', 'h3'),
		]);
		expect(blocks).toEqual([
			{ kind: 'heading', level: 2, text: 'Summary' },
			{ kind: 'paragraph', text: 'Sales were up.' },
			{ kind: 'heading', level: 3, text: 'Detail' },
		]);
	});

	it('joins inline spans and drops marks', () => {
		const blocks = portableTextToReportBlocks([
			{
				_type: 'block',
				style: 'normal',
				markDefs: [],
				children: [
					{ _type: 'span', text: 'Hello', marks: ['strong'] },
					{ _type: 'span', text: 'world', marks: [] },
				],
			},
		]);
		expect(blocks).toEqual([{ kind: 'paragraph', text: 'Hello world' }]);
	});

	it('renders a comparison as a table', () => {
		const [ table ] = portableTextToReportBlocks([
			{
				_type: 'comparison',
				caption: 'Plans',
				columns: [ 'Draft', 'Published' ],
				rows: [ { label: 'Indexed', values: [ 'No', 'Yes' ] } ],
			},
		]);
		expect(table).toEqual({
			kind: 'table',
			caption: 'Plans',
			head: [ '', 'Draft', 'Published' ],
			rows: [ [ 'Indexed', 'No', 'Yes' ] ],
		});
	});

	it('renders a chart as a label/series table', () => {
		const [ table ] = portableTextToReportBlocks([
			{
				_type: 'chart',
				type: 'column',
				title: 'Sessions',
				labels: [ 'Jan', 'Feb' ],
				values: [ 1.2, 1.25 ],
			},
		]);
		expect(table.kind).toBe('table');
		if (table.kind === 'table') {
			expect(table.caption).toBe('Sessions');
			expect(table.head).toEqual([ '', 'Value' ]);
			expect(table.rows).toEqual([
				[ 'Jan', '1.2' ],
				[ 'Feb', '1.25' ],
			]);
		}
	});

	it('renders a calendar as an event table', () => {
		const [ table ] = portableTextToReportBlocks([
			{
				_type: 'calendar',
				title: 'December',
				month: '2026-12',
				events: [
					{
						date: '2026-12-05',
						start: '09:00',
						end: '10:30',
						title: 'Clinic',
						location: 'Room 1',
						status: 'full',
					},
				],
			},
		]);
		expect(table.kind).toBe('table');
		if (table.kind === 'table') {
			expect(table.head).toEqual([ 'Date', 'Time', 'Event', 'Location', 'Status' ]);
			expect(table.rows[0]).toEqual([ '2026-12-05', '09:00–10:30', 'Clinic', 'Room 1', 'full' ]);
		}
	});

	it('recurses into tabs and keeps the tab titles as headings', () => {
		const blocks = portableTextToReportBlocks([
			{
				_type: 'tabs',
				tabs: [
					{ title: 'Render', blocks: [ paragraph('Nested content') ] },
					{ title: 'Data', blocks: [ paragraph('More') ] },
				],
			},
		]);
		expect(blocks).toEqual([
			{ kind: 'heading', level: 3, text: 'Render' },
			{ kind: 'paragraph', text: 'Nested content' },
			{ kind: 'heading', level: 3, text: 'Data' },
			{ kind: 'paragraph', text: 'More' },
		]);
	});

	it('keeps non-renderable blocks visible as notes', () => {
		const blocks = portableTextToReportBlocks([
			{ _type: 'productGrid', ids: [ 1, 2, 3 ] },
			{ _type: 'diagram', source: 'flowchart TD\nA --> B' },
			{ _type: 'gallery', items: [ { src: '/a.jpg', alt: 'A' } ] },
		]);
		expect(blocks[0]).toEqual({ kind: 'note', text: '[Live product grid: 3 products]' });
		expect(blocks[1]).toEqual({ kind: 'note', text: '[Diagram — see the web version]' });
		expect(blocks[2]).toEqual({ kind: 'note', text: '[Gallery: 1 images]' });
	});
});

describe('plainTextToReportBlocks', () => {
	it('splits paragraphs on blank lines', () => {
		expect(plainTextToReportBlocks('One\n\nTwo   with  spaces\n\n')).toEqual([
			{ kind: 'paragraph', text: 'One' },
			{ kind: 'paragraph', text: 'Two with spaces' },
		]);
	});
});

describe('buildReportModel', () => {
	it('carries the title and a deterministic timestamp', () => {
		const model = buildReportModel(
			{ title: '  Quarterly report  ' },
			[ paragraph('Body') ],
			new Date('2026-12-04T10:00:00Z')
		);
		expect(model.title).toBe('Quarterly report');
		expect(model.generatedAt).toBe('2026-12-04T10:00:00.000Z');
		expect(model.blocks).toHaveLength(1);
	});
});
