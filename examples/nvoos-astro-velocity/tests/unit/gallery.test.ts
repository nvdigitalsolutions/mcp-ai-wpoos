// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// gallery.test.ts — the gallery contract without a gallery library.
//
// Pins the parts the zero-JS `:target` viewer depends on: a stable anchor, a
// bounded item list, no unsafe asset URLs, and labels that tell a screen
// reader the position and total.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { galleryAnchor, normalizeGallerySpec } from '../../src/lib/gallery/spec';

describe('normalizeGallerySpec', () => {
	it('returns null when there is nothing to render', () => {
		expect(normalizeGallerySpec(null)).toBeNull();
		expect(normalizeGallerySpec({ items: [] })).toBeNull();
		expect(normalizeGallerySpec({ items: [{ src: 'javascript:alert(1)', alt: 'x' }] })).toBeNull();
	});

	it('normalizes items and assigns positional ids', () => {
		const spec = normalizeGallerySpec({
			_type: 'gallery',
			_key: 'Demo Gallery',
			title: '  Plates  ',
			columns: 2,
			items: [
				{ src: '/media/gallery/01.svg', alt: 'One', width: 800, height: 600 },
				{ src: 'https://cdn.example.com/two.jpg', alt: '', caption: 'Two' },
			],
		});

		expect(spec).not.toBeNull();
		expect(spec?.anchor).toBe('gallery-demo-gallery');
		expect(spec?.title).toBe('Plates');
		expect(spec?.columns).toBe(2);
		expect(spec?.items.map((item) => item.id)).toEqual([
			'gallery-demo-gallery-1',
			'gallery-demo-gallery-2',
		]);
		expect(spec?.items[0].width).toBe(800);
		expect(spec?.items[1].alt).toBe('');
	});

	it('drops unsafe or malformed sources and missing alt', () => {
		const spec = normalizeGallerySpec({
			items: [
				{ src: '//evil.example/x.jpg', alt: 'protocol-relative' },
				{ src: 'data:image/svg+xml,<svg/>', alt: 'data uri' },
				{ src: '/ok.jpg' },
				{ src: '/media/gallery/03.svg', alt: 'kept' },
			],
		});

		expect(spec?.items).toHaveLength(1);
		expect(spec?.items[0].src).toBe('/media/gallery/03.svg');
	});

	it('caps the grid at 24 items', () => {
		const items = Array.from({ length: 30 }, (_, index) => ({
			src: `/media/${index}.jpg`,
			alt: `Image ${index}`,
		}));
		expect(normalizeGallerySpec({ items })?.items).toHaveLength(24);
	});

	it('falls back to three columns for an unknown value', () => {
		expect(normalizeGallerySpec({ items: [{ src: '/a.jpg', alt: 'a' }], columns: 9 })?.columns).toBe(3);
		expect(normalizeGallerySpec({ items: [{ src: '/a.jpg', alt: 'a' }], columns: 4 })?.columns).toBe(4);
	});

	it('labels each image with its position, total and caption', () => {
		const spec = normalizeGallerySpec({
			items: [
				{ src: '/a.jpg', alt: 'a', caption: 'First plate' },
				{ src: '/b.jpg', alt: 'b' },
				{ src: '/c.jpg', alt: 'c' },
			],
		});

		expect(spec?.items.map((item) => item.label)).toEqual([
			'Image 1 of 3: First plate',
			'Image 2 of 3',
			'Image 3 of 3',
		]);
	});

	it('derives a stable hash anchor when no _key is given', () => {
		const payload = { items: [{ src: '/a.jpg', alt: 'a' }] };
		expect(galleryAnchor(payload)).toBe(galleryAnchor(payload));
		expect(galleryAnchor(payload)).toMatch(/^gallery-[a-z0-9]+$/);
		expect(galleryAnchor({ ...payload, _key: 'Other' })).toBe('gallery-other');
	});
});

describe('gallery responsive images', () => {
	it('keeps a well-formed srcset and sizes hint', () => {
		const spec = normalizeGallerySpec({
			items: [
				{
					src: '/media/tee.jpg',
					alt: 'Tee',
					srcset: '/media/tee-480.jpg 480w, /media/tee-960.jpg 960w',
					sizes: '(max-width: 640px) 50vw, 33vw',
				},
			],
		});

		expect(spec?.items[0].srcset).toBe('/media/tee-480.jpg 480w, /media/tee-960.jpg 960w');
		expect(spec?.items[0].sizes).toBe('(max-width: 640px) 50vw, 33vw');
	});

	it('drops an unsafe candidate but keeps the rest of the set', () => {
		const spec = normalizeGallerySpec({
			items: [
				{
					src: '/a.jpg',
					alt: 'a',
					srcset: 'javascript:alert(1) 1x, //evil.example/x.jpg 2x, /a-960.jpg 960w',
				},
			],
		});

		expect(spec?.items[0].srcset).toBe('/a-960.jpg 960w');
	});

	it('drops malformed descriptors and the whole set when nothing survives', () => {
		const bad = normalizeGallerySpec({
			items: [{ src: '/a.jpg', alt: 'a', srcset: '/a-480.jpg 480px, /a-960.jpg wide' }],
		});
		expect(bad?.items[0].srcset).toBeUndefined();

		const mixed = normalizeGallerySpec({
			items: [{ src: '/a.jpg', alt: 'a', srcset: '/a-480.jpg 480px, /a-960.jpg 960w' }],
		});
		expect(mixed?.items[0].srcset).toBe('/a-960.jpg 960w');
	});

	it('rejects a sizes hint carrying markup delimiters', () => {
		const spec = normalizeGallerySpec({
			items: [{ src: '/a.jpg', alt: 'a', srcset: '/a.jpg 100w', sizes: '100vw" onerror="alert(1)' }],
		});
		expect(spec?.items[0].sizes).toBeUndefined();
	});

	it('leaves srcset and sizes absent when the author supplies neither', () => {
		const spec = normalizeGallerySpec({ items: [{ src: '/a.jpg', alt: 'a' }] });
		expect(spec?.items[0].srcset).toBeUndefined();
		expect(spec?.items[0].sizes).toBeUndefined();
	});
});
