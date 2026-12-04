// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for variant-aware PDP metadata.
//
// A `?variant=` page is a real, self-canonical URL: the title names the
// variant and the social image is the variant's own. Without a variant the
// output must stay byte-identical to the pre-variant builder, so the base
// product URL does not drift.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { metaForProduct } from '../../src/lib/seo/meta';
import type { Product, ProductVariant } from '../../src/lib/commerce/types';

const PRODUCT = {
	id: 3,
	name: 'Halo Lounge Chair',
	price: 799,
	oldPrice: 899,
	description: '<p>Curved lounge chair with wool upholstery.</p>',
	brand: { id: 2, name: 'Craftline' },
	category: { id: 2, name: 'Chairs' },
	image: '/media/2026/10/halo-chair.jpg',
	images: [],
	colors: [],
	variants: [],
} as unknown as Product;

const VARIANT: ProductVariant = {
	id: 302,
	sku: 'HLC-STD-OAK',
	price: 799,
	oldPrice: 899,
	stock: 0,
	attributes: [
		{ name: 'Size', value: 'Standard' },
		{ name: 'Colour', value: 'Oak' },
	],
	image: '/media/2026/10/halo-chair-2.jpg',
};

describe('metaForProduct', () => {
	it('keeps the base canonical and title without a variant', () => {
		const meta = metaForProduct(PRODUCT, 'https://store.test');
		expect(meta.canonical).toBe('https://store.test/products/3/');
		expect(meta.og.url).toBe(meta.canonical);
		expect(meta.title).toContain('Halo Lounge Chair');
		expect(meta.title).not.toContain('Standard');
		expect(meta.og.image).toBe('https://store.test/media/2026/10/halo-chair.jpg');
	});

	it('self-canonicalizes a variant URL and titles the variant', () => {
		const meta = metaForProduct(PRODUCT, 'https://store.test', VARIANT);
		expect(meta.canonical).toBe('https://store.test/products/3/?variant=302');
		expect(meta.og.url).toBe(meta.canonical);
		expect(meta.title).toContain('Halo Lounge Chair');
		expect(meta.title).toContain('Standard / Oak');
		expect(meta.og.image).toBe('https://store.test/media/2026/10/halo-chair-2.jpg');
		expect(meta.twitter.image).toBe('https://store.test/media/2026/10/halo-chair-2.jpg');
	});

	it('falls back to the product image when the variant has none', () => {
		const meta = metaForProduct(PRODUCT, 'https://store.test', { ...VARIANT, image: null });
		expect(meta.og.image).toBe('https://store.test/media/2026/10/halo-chair.jpg');
	});
});
