// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the product PDF report model.
//
// The spec sheet must keep the PDP's facts in a stable order (price,
// description, variant matrix, size guide), use real tables, and stamp the
// document language. The route only fetches and renders; this suite pins the
// content contract.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { buildProductReportModel } from '../../src/lib/report/product';
import type { Product, ProductVariant } from '../../src/lib/commerce/types';
import type { SizeGuideSpec } from '../../src/lib/size-guide/spec';

const VARIANTS: ProductVariant[] = [
	{
		id: 1,
		sku: 'TEE-S',
		price: 25,
		oldPrice: null,
		stock: 4,
		attributes: [{ name: 'Size', value: 'S' }],
		image: null,
	},
	{
		id: 2,
		sku: 'TEE-M',
		price: 25,
		oldPrice: null,
		stock: 0,
		attributes: [{ name: 'Size', value: 'M' }],
		image: null,
	},
	{
		id: 3,
		sku: 'TEE-L',
		price: 27,
		oldPrice: null,
		stock: null,
		attributes: [
			{ name: 'Size', value: 'L' },
			{ name: 'Colour', value: 'Oak' },
		],
		image: null,
	},
];

const PRODUCT = {
	id: 9,
	name: 'Organic Tee',
	price: 25,
	oldPrice: null,
	description: '<p>Heavyweight cotton.</p>',
	category: null,
	brand: null,
	colors: [],
	width: 0,
	height: 0,
	depth: 0,
	rating: null,
	isBestseller: false,
	isFeatured: false,
	image: '/media/tee.jpg',
	images: [],
	imageId: null,
	imagesIds: [],
	statuses: [],
	promotion: null,
	createdAt: '',
	updatedAt: '',
	variants: VARIANTS,
} as unknown as Product;

const SIZE_GUIDE: SizeGuideSpec = {
	title: 'Tee measurements',
	columns: ['S', 'M'],
	rows: [{ label: 'Chest (cm)', values: ['88', '92'] }],
	note: 'Measurements may vary by 2 cm.',
};

describe('buildProductReportModel', () => {
	const model = buildProductReportModel(PRODUCT, {
		descriptionText: 'Heavyweight cotton.',
		sizeGuide: SIZE_GUIDE,
		now: new Date('2026-12-04T10:00:00.000Z'),
	});

	it('titles the sheet, stamps the language and keeps a deterministic clock', () => {
		expect(model.title).toBe('Organic Tee');
		expect(model.language).toBe('en');
		expect(model.generatedAt).toBe('2026-12-04T10:00:00.000Z');
	});

	it('starts with the price and the description', () => {
		expect(model.blocks[0]).toEqual({ kind: 'paragraph', text: expect.any(String) });
		expect(
			model.blocks.some(
				(block) => block.kind === 'paragraph' && block.text === 'Heavyweight cotton.'
			)
		).toBe(true);
	});

	it('renders the variant matrix with stock wording', () => {
		const table = model.blocks.find(
			(block) => block.kind === 'table' && block.caption === 'Variants'
		);
		expect(table).toBeDefined();
		if (table?.kind !== 'table') {
			return;
		}
		expect(table.head).toEqual(['Variant', 'SKU', 'Price', 'Stock']);
		expect(table.rows.map((row) => row[0])).toEqual(['S', 'M', 'L / Oak']);
		expect(table.rows.map((row) => row[3])).toEqual(['4', 'Sold out', 'In stock']);
	});

	it('renders the size guide as a table plus its note', () => {
		const heading = model.blocks.find(
			(block) => block.kind === 'heading' && block.text === 'Tee measurements'
		);
		expect(heading).toBeDefined();
		const table = model.blocks.find(
			(block) => block.kind === 'table' && block.head[0] === 'Measurement'
		);
		expect(table).toBeDefined();
		if (table?.kind === 'table') {
			expect(table.head).toEqual(['Measurement', 'S', 'M']);
			expect(table.rows).toEqual([['Chest (cm)', '88', '92']]);
		}
		expect(
			model.blocks.some(
				(block) => block.kind === 'note' && block.text === 'Measurements may vary by 2 cm.'
			)
		).toBe(true);
	});

	it('omits optional sections when the inputs are absent', () => {
		const plain = buildProductReportModel(
			{ ...PRODUCT, variants: undefined },
			{ now: new Date('2026-12-04T10:00:00.000Z') }
		);
		expect(plain.blocks).toEqual([{ kind: 'paragraph', text: expect.any(String) }]);
	});
});
