// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the size-guide measurement table.
//
// Pins the parts a PDP and the PDF depend on: a rectangular table, a bounded
// label set, explicit row labels, and no unsafe chart image. A ragged table is
// the failure mode that matters — the last cell silently belongs to the wrong
// size.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { normalizeSizeGuideSpec } from '../../src/lib/size-guide/spec';
import { portableTextToReportBlocks } from '../../src/lib/report/model';

describe('normalizeSizeGuideSpec', () => {
	it('returns null when there is nothing to render', () => {
		expect(normalizeSizeGuideSpec(null)).toBeNull();
		expect(normalizeSizeGuideSpec({ columns: [ 'S', 'M' ], rows: [] })).toBeNull();
		expect(normalizeSizeGuideSpec({ columns: [ 'S' ], rows: [ { label: 'Chest', values: [ '1' ] } ] })).toBeNull();
	});

	it('normalizes the table and defaults the title', () => {
		const spec = normalizeSizeGuideSpec({
			_type: 'sizeGuide',
			columns: [ 'S', 'M', 'L' ],
			rows: [
				{ label: 'Chest (cm)', values: [ '96', '102', '108' ] },
				{ label: 'Length (cm)', values: [ '70', '72', '74' ] },
			],
			note: '  Measure under the arms.  ',
		});

		expect(spec).not.toBeNull();
		expect(spec?.title).toBe('Size guide');
		expect(spec?.columns).toEqual([ 'S', 'M', 'L' ]);
		expect(spec?.rows).toHaveLength(2);
		expect(spec?.note).toBe('Measure under the arms.');
	});

	it('pads a short row and truncates a long one to stay rectangular', () => {
		const spec = normalizeSizeGuideSpec({
			columns: [ 'S', 'M', 'L' ],
			rows: [
				{ label: 'Chest', values: [ '96' ] },
				{ label: 'Length', values: [ '70', '72', '74', 'ignored' ] },
			],
		});

		expect(spec?.rows[0].values).toEqual([ '96', '', '' ]);
		expect(spec?.rows[1].values).toEqual([ '70', '72', '74' ]);
	});

	it('drops rows without a label and columns that are blank', () => {
		const spec = normalizeSizeGuideSpec({
			columns: [ 'S', '', 'M' ],
			rows: [ { label: '   ', values: [ '1', '2', '3' ] }, { label: 'Chest', values: [ '1', '2' ] } ],
		});

		expect(spec?.columns).toEqual([ 'S', 'M' ]);
		expect(spec?.rows).toHaveLength(1);
		expect(spec?.rows[0].values).toEqual([ '1', '2' ]);
	});

	it('keeps a safe chart image and drops an unsafe one', () => {
		const safe = normalizeSizeGuideSpec({
			columns: [ 'S', 'M' ],
			rows: [ { label: 'Chest', values: [ '1', '2' ] } ],
			image: { src: '/media/size-chart.svg', alt: 'How to measure', width: 800, height: 600 },
		});
		expect(safe?.image?.src).toBe('/media/size-chart.svg');
		expect(safe?.image?.width).toBe(800);

		const unsafe = normalizeSizeGuideSpec({
			columns: [ 'S', 'M' ],
			rows: [ { label: 'Chest', values: [ '1', '2' ] } ],
			image: { src: 'javascript:alert(1)', alt: 'x' },
		});
		expect(unsafe?.image).toBeUndefined();
	});

	it('caps the table at 30 rows and 12 columns', () => {
		const columns = Array.from({ length: 20 }, (_, index) => `C${index}`);
		const rows = Array.from({ length: 40 }, (_, index) => ({
			label: `Row ${index}`,
			values: columns.map(() => '1'),
		}));
		const spec = normalizeSizeGuideSpec({ columns, rows });
		expect(spec?.columns).toHaveLength(12);
		expect(spec?.rows).toHaveLength(30);
		expect(spec?.rows[0].values).toHaveLength(12);
	});
});

describe('size guide in the report model', () => {
	it('projects to a table with the size labels as headers', () => {
		const [ table ] = portableTextToReportBlocks([
			{
				_type: 'sizeGuide',
				title: 'Tee measurements',
				columns: [ 'S', 'M' ],
				rows: [ { label: 'Chest (in)', values: [ '38', '40' ] } ],
			},
		]);
		expect(table).toEqual({
			kind: 'table',
			caption: 'Tee measurements',
			head: [ '', 'S', 'M' ],
			rows: [ [ 'Chest (in)', '38', '40' ] ],
		});
	});

	it('degrades to a note when no measurement survives', () => {
		const [ note ] = portableTextToReportBlocks([
			{ _type: 'sizeGuide', columns: [ 'S', 'M' ], rows: [ { label: ' ', values: [ '1', '2' ] } ] },
		]);
		expect(note).toEqual({ kind: 'note', text: '[Size guide omitted: no measurements]' });
	});
});
