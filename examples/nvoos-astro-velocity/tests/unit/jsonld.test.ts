// SPDX-License-Identifier: MIT
import { describe, expect, it } from 'vitest';
import {
	breadcrumbJsonLd,
	jsonLdFor,
	organizationJsonLd,
	productGroupJsonLd,
	productJsonLd,
	variantProductJsonLd,
	webSiteJsonLd,
} from '../../src/lib/seo/jsonld';
import type { Product, ProductVariant } from '../../src/lib/commerce/types';

const site = 'https://store.nvoos.cloud';

const product: Product = {
	id: 1,
	name: 'Aurora 3-Seater Sofa',
	price: 1299,
	oldPrice: 1499,
	description: '<p>Cloud-soft three-seater.</p>',
	category: { id: 1, name: 'Sofas' },
	brand: { id: 1, name: 'NV Home' },
	colors: [],
	width: 210,
	height: 85,
	depth: 95,
	rating: 4.8,
	isBestseller: true,
	isFeatured: true,
	image: '/media/2026/10/aurora.jpg',
	images: [],
	imageId: 11,
	imagesIds: [],
	statuses: [],
	promotion: null,
	createdAt: '2026-09-10 10:00:00',
	updatedAt: '2026-10-20 09:30:00',
};

describe('productJsonLd', () => {
	it('emits Product + Offer with the core fields', () => {
		const json = productJsonLd(product, site, 'USD') as {
			'@type': string;
			name: string;
			offers: { '@type': string; price: string; priceCurrency: string };
			aggregateRating: { '@type': string; ratingValue: string };
		};
		expect(json['@type']).toBe('Product');
		expect(json.name).toBe(product.name);
		expect(json.offers['@type']).toBe('Offer');
		expect(json.offers.price).toBe('1299');
		expect(json.offers.priceCurrency).toBe('USD');
		expect(json.aggregateRating['@type']).toBe('AggregateRating');
	});

	it('strips HTML from the description', () => {
		const json = productJsonLd(product, site, 'USD') as { description: string };
		expect(json.description).not.toContain('<p>');
	});
});

describe('breadcrumbJsonLd', () => {
	it('emits a position-ordered BreadcrumbList', () => {
		const json = breadcrumbJsonLd([
			{ name: 'Home', url: `${site}/` },
			{ name: 'Sofas', url: `${site}/categories/1/sofas/` },
		]) as { itemListElement: Array<{ position: number; name: string }> };
		expect(json.itemListElement).toHaveLength(2);
		expect(json.itemListElement[0].position).toBe(1);
		expect(json.itemListElement[1].name).toBe('Sofas');
	});
});

describe('organization + website', () => {
	it('emit the two site-wide types', () => {
		const org = organizationJsonLd('NV Store', site) as { '@type': string };
		const web = webSiteJsonLd('NV Store', site) as { '@type': string };
		expect(org['@type']).toBe('Organization');
		expect(web['@type']).toBe('WebSite');
	});
});

const VARIANTS: ProductVariant[] = [
	{
		id: 101,
		sku: 'TEE-S-BLK',
		price: 29,
		oldPrice: null,
		stock: 4,
		attributes: [
			{ name: 'Size', value: 'S' },
			{ name: 'Colour', value: 'Black' },
		],
		image: '/media/tee-black.jpg',
	},
	{
		id: 102,
		sku: 'TEE-M-BLK',
		price: 29,
		oldPrice: null,
		// null = Woo is not managing stock for this variation (POD default).
		stock: null,
		attributes: [
			{ name: 'Size', value: 'M' },
			{ name: 'Colour', value: 'Black' },
		],
		image: null,
	},
];

const variableProduct: Product = { ...product, variants: VARIANTS };

describe('productGroupJsonLd', () => {
	it('wraps the variants under a ProductGroup with variesBy', () => {
		const json = productGroupJsonLd(variableProduct, site, 'USD') as {
			'@type': string;
			productGroupID: string;
			variesBy: string[];
			hasVariant: Array<Record<string, unknown>>;
		};

		expect(json['@type']).toBe('ProductGroup');
		expect(json.productGroupID).toBe('1');
		expect(json.variesBy).toEqual([ 'https://schema.org/size', 'https://schema.org/color' ]);
		expect(json.hasVariant).toHaveLength(2);
		expect(json.hasVariant[0]['@type']).toBe('Product');
		expect(json.hasVariant[0].sku).toBe('TEE-S-BLK');
		expect(json.hasVariant[0].size).toBe('S');
		expect(json.hasVariant[0].color).toBe('Black');
	});

	it('names the variant with its identifying values', () => {
		const variant = variantProductJsonLd(VARIANTS[0], variableProduct, `${site}/products/1/`, 'USD');
		expect(variant.name).toBe('Aurora 3-Seater Sofa — S / Black');
	});

	it('treats an untracked stock as InStock, not OutOfStock', () => {
		const json = productGroupJsonLd(variableProduct, site, 'USD') as {
			hasVariant: Array<{ offers: { availability: string } }>;
		};
		expect(json.hasVariant[0].offers.availability).toBe('https://schema.org/InStock');
		expect(json.hasVariant[1].offers.availability).toBe('https://schema.org/InStock');
	});

	it('keeps an unmapped attribute as additionalProperty', () => {
		const v: ProductVariant = {
			...VARIANTS[0],
			attributes: [
				{ name: 'Size', value: 'S' },
				{ name: 'Fit', value: 'Relaxed' },
			],
		};
		const variant = variantProductJsonLd(v, variableProduct, `${site}/products/1/`, 'USD') as {
			additionalProperty: Array<{ name: string; value: string }>;
		};
		expect(variant.additionalProperty).toEqual([
			{ '@type': 'PropertyValue', name: 'Fit', value: 'Relaxed' },
		]);
	});

	it('jsonLdFor selects ProductGroup for variable products and Product otherwise', () => {
		const [ variable ] = jsonLdFor({
			type: 'Product',
			product: variableProduct,
			site,
			currency: 'USD',
			breadcrumb: [],
		}) as Array<{ '@type': string }>;
		expect(variable['@type']).toBe('ProductGroup');

		const [ simple ] = jsonLdFor({
			type: 'Product',
			product,
			site,
			currency: 'USD',
			breadcrumb: [],
		}) as Array<{ '@type': string }>;
		expect(simple['@type']).toBe('Product');
	});

	it('keeps a realistic 48-variant group inside a 48 KB head budget', () => {
		const sizes = [ 'S', 'M', 'L', 'XL', '2XL', '3XL' ];
		const colours = [ 'Black', 'White', 'Navy', 'Sand', 'Olive', 'Burgundy', 'Forest', 'Charcoal' ];
		const variants: ProductVariant[] = Array.from({ length: 48 }, (_, index) => ({
			id: 1000 + index,
			sku: `TEE-${index}`,
			price: 29,
			oldPrice: null,
			stock: null,
			attributes: [
				{ name: 'Size', value: sizes[ index % sizes.length ] },
				{ name: 'Colour', value: colours[ Math.floor( index / sizes.length ) ] },
			],
			image: `/media/tee-${index}.jpg`,
		}));

		const json = productGroupJsonLd({ ...product, variants }, site, 'USD');
		expect(JSON.stringify(json).length).toBeLessThan(48 * 1024);
	});

	it('caps an oversized catalog at 512 variants', () => {
		const variants: ProductVariant[] = Array.from({ length: 600 }, (_, index) => ({
			id: index + 1,
			sku: `SKU-${index}`,
			price: 10,
			oldPrice: null,
			stock: 1,
			attributes: [ { name: 'Size', value: 'M' } ],
			image: null,
		}));

		const json = productGroupJsonLd({ ...product, variants }, site, 'USD') as {
			hasVariant: unknown[];
		};
		expect(json.hasVariant).toHaveLength(512);
	});
});
