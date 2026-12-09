// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the Printful → `sizeGuide` mapper.
//
// The fixture is Printful's documented v2 response (three tables: garment,
// body and international conversion). The mapper must pick the garment table
// by default, flatten min/max ranges, accept the legacy `{ result }` wrapper,
// and return null rather than an empty table.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	printfulText,
	resolveSizeGuideBlock,
	sizeGuideBlockFromPrintful,
} from '../../src/lib/size-guide/printful';

const TABLE_PRODUCT_MEASURE = {
	type: 'product_measure',
	unit: 'inches',
	description:
		'<p>Measurements are provided by our suppliers. Product measurements may vary by up to 2&quot; (5 cm).</p>',
	image_url: 'https://files.example.test/product-measure.png',
	image_description: '<h6><strong>A Length</strong></h6><p>Top of the tee to the hem.</p>',
	measurements: [
		{
			type_label: 'Length',
			values: [
				{ size: 'S', value: '25.2' },
				{ size: 'M', value: '26' },
				{ size: 'L', value: '26.7' },
			],
		},
		{
			type_label: 'Width',
			values: [
				{ size: 'S', value: '16.1' },
				{ size: 'M', value: '17.3' },
				{ size: 'L', value: '18.5' },
			],
		},
	],
};

const TABLE_MEASURE_YOURSELF = {
	type: 'measure_yourself',
	unit: 'inches',
	description: '<p>Measure yourself.</p>',
	measurements: [
		{
			type_label: 'Chest',
			values: [
				{ size: 'S', min_value: '34', max_value: '37' },
				{ size: 'M', min_value: '36', max_value: '39' },
				{ size: 'L', min_value: '39', max_value: '42' },
			],
		},
	],
};

const TABLE_INTERNATIONAL = {
	type: 'international',
	unit: 'none',
	measurements: [
		{
			type_label: 'US size',
			values: [
				{ size: 'S', min_value: '6', max_value: '8' },
				{ size: 'M', min_value: '10', max_value: '12' },
				{ size: 'L', min_value: '14', max_value: '16' },
			],
		},
	],
};

const V2_BODY = {
	data: {
		product_id: 561,
		available_sizes: ['S', 'M', 'L'],
		size_tables: [TABLE_MEASURE_YOURSELF, TABLE_PRODUCT_MEASURE, TABLE_INTERNATIONAL],
	},
};

describe('printfulText', () => {
	it('strips tags, decodes entities and collapses whitespace', () => {
		expect(printfulText('<p>A&amp;B&nbsp; <strong>chart</strong></p>')).toBe('A&B chart');
		expect(printfulText(null)).toBe('');
	});
});

describe('resolveSizeGuideBlock', () => {
	it('maps a raw Printful body', () => {
		const block = resolveSizeGuideBlock(V2_BODY);
		expect(block?._type).toBe('sizeGuide');
		expect(block?.rows[0].label).toBe('Length (in)');
	});

	it('passes an authored block through the same bounds', () => {
		const block = resolveSizeGuideBlock({
			_type: 'sizeGuide',
			columns: ['S', 'M'],
			rows: [{ label: 'Chest (cm)', values: ['88', '92'] }],
		});
		expect(block?.columns).toEqual(['S', 'M']);
		expect(block?.rows[0].values).toEqual(['88', '92']);
	});

	it('returns null for a payload with neither shape', () => {
		expect(resolveSizeGuideBlock({ nothing: true })).toBeNull();
		expect(resolveSizeGuideBlock('size guide')).toBeNull();
	});
});

describe('sizeGuideBlockFromPrintful', () => {
	it('picks the garment table by default and flattens its rows', () => {
		const block = sizeGuideBlockFromPrintful(V2_BODY);
		expect(block).not.toBeNull();
		expect(block?._type).toBe('sizeGuide');
		expect(block?.title).toBe('Size guide');
		expect(block?.columns).toEqual(['S', 'M', 'L']);
		expect(block?.rows.map((row) => row.label)).toEqual(['Length (in)', 'Width (in)']);
		expect(block?.rows[0].values).toEqual(['25.2', '26', '26.7']);
		expect(block?.note).toContain('Measurements are provided by our suppliers');
		expect(block?.image?.src).toBe('https://files.example.test/product-measure.png');
		expect(block?.image?.alt).toBe('A Length Top of the tee to the hem.');
	});

	it('formats min/max ranges with an en dash', () => {
		const block = sizeGuideBlockFromPrintful(V2_BODY, { type: 'measure_yourself' });
		expect(block?.rows[0].label).toBe('Chest (in)');
		expect(block?.rows[0].values).toEqual(['34\u201337', '36\u201339', '39\u201342']);
	});

	it('omits the unit suffix for international conversion tables', () => {
		const block = sizeGuideBlockFromPrintful(V2_BODY, { type: 'international' });
		expect(block?.rows[0].label).toBe('US size');
		expect(block?.rows[0].values).toEqual(['6\u20138', '10\u201312', '14\u201316']);
	});

	it('accepts the legacy { result } wrapper', () => {
		const block = sizeGuideBlockFromPrintful({ code: 200, result: V2_BODY.data });
		expect(block?.rows[0].label).toBe('Length (in)');
	});

	it('honours a title override', () => {
		const block = sizeGuideBlockFromPrintful(V2_BODY, { title: 'Tee measurements' });
		expect(block?.title).toBe('Tee measurements');
	});

	it('returns null for a missing, empty or malformed payload', () => {
		expect(sizeGuideBlockFromPrintful(null)).toBeNull();
		expect(sizeGuideBlockFromPrintful({})).toBeNull();
		expect(sizeGuideBlockFromPrintful({ data: { size_tables: [] } })).toBeNull();
		expect(
			sizeGuideBlockFromPrintful({
				data: {
					available_sizes: ['S', 'M'],
					size_tables: [{ type: 'product_measure', unit: 'cm', measurements: [] }],
				},
			})
		).toBeNull();
	});

	it('returns null when the requested table type is absent', () => {
		const body = {
			data: { available_sizes: ['S', 'M'], size_tables: [TABLE_PRODUCT_MEASURE] },
		};
		expect(sizeGuideBlockFromPrintful(body, { type: 'international' })).toBeNull();
	});
});
