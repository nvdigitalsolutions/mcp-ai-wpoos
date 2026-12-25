// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 226 §1.3 — the category archive path + subtree helpers.
 *
 * A WordPress category is a term (id/slug/parent); the archive URL carries the
 * whole parent chain and the page filters the whole subtree. These tests pin
 * the pure helpers both the route and the sitemap share.
 */

import { describe, expect, it } from 'vitest';

import {
	categoryArchivePath,
	categoryPagePath,
	categoryPathOf,
	paginate,
	postInSubtree,
	subtreeIds,
	termKey,
} from '../templates/blog/src/lib/category-paths.ts';

const term = (id: number, slug: string, parent = 0) => ({
	id,
	data: { slug, title: slug, parent },
});

const terms = [
	term(1, 'business'),
	term(2, 'economics', 1),
	term(3, 'culture'),
	term(4, 'science', 3),
	term(5, 'business'),
];

describe( 'categoryPathOf', () => {
	it( 'joins the whole parent chain', () => {
		const byId = new Map(terms.map((t) => [termKey(t), t]));
		expect(categoryPathOf(terms[0], byId)).toBe('business');
		expect(categoryPathOf(terms[1], byId)).toBe('business/economics');
		expect(categoryPathOf(terms[3], byId)).toBe('culture/science');
	} );

	it( 'stops a cyclic parent instead of looping', () => {
		const a = { id: 1, data: { slug: 'a', parent: 2 } };
		const b = { id: 2, data: { slug: 'b', parent: 1 } };
		const byId = new Map([[termKey(a), a], [termKey(b), b]]);
		expect(categoryPathOf(a, byId)).toBe('b/a');
	} );
} );

describe( 'subtreeIds', () => {
	it( 'includes the term and its descendants only', () => {
		expect(subtreeIds(terms[0], terms)).toEqual(new Set(['1', '2']));
		expect(subtreeIds(terms[2], terms)).toEqual(new Set(['3', '4']));
		expect(subtreeIds(terms[1], terms)).toEqual(new Set(['2']));
	} );
} );

describe( 'postInSubtree', () => {
	it( 'matches a post carrying any category slug in the subtree', () => {
		const slugs = new Set(['business', 'economics']);
		expect(postInSubtree(['economics'], slugs)).toBe(true);
		expect(postInSubtree(['culture'], slugs)).toBe(false);
		expect(postInSubtree(undefined, slugs)).toBe(false);
	} );
} );

describe( 'categoryArchivePath + categoryPagePath', () => {
	it( 'builds the archive and the nested page paths', () => {
		expect(categoryArchivePath('business/economics')).toBe('/category/business/economics/');
		expect(categoryArchivePath('/business/')).toBe('/category/business/');
		expect(categoryArchivePath('')).toBe('/category/');
		expect(categoryPagePath('business/economics', 1)).toBe('/category/business/economics/');
		expect(categoryPagePath('business/economics', 3)).toBe('/category/business/economics/page/3/');
	} );
} );

describe( 'paginate', () => {
	it( 'splits into pages and always yields at least one', () => {
		expect(paginate([1, 2, 3, 4, 5], 2)).toEqual([[1, 2], [3, 4], [5]]);
		expect(paginate([], 12)).toEqual([[]]);
		expect(paginate([1], 0)).toEqual([[1]]);
	} );
} );
