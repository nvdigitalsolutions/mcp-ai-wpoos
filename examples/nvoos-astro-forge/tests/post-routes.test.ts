// SPDX-License-Identifier: MIT
/**
 * @fileoverview Post route shape (Proposal 223 §8b.8).
 *
 * The default stays `id-slug` (`/posts/<id>/<slug>/`). `flat` serves `/<slug>/`
 * — the source's own permalink shape, so a ranked URL is preserved instead of
 * 301'd (096 §0). The flat namespace shares the root with pages and template
 * routes, so `flatPostCollisions` refuses a profile with the full list.
 */

import { describe, expect, it } from 'vitest';

import {
	DEFAULT_POST_ROUTE_SHAPE,
	RESERVED_FLAT_POST_SLUGS,
	assertFlatPostRoutes,
	flatPostCollisions,
	normalizePostRouteShape,
	postMarkdownPath,
	postPath,
	postRouteParts,
	remapPostRedirectTarget,
} from '../lib/post-routes.ts';
import {
	postPath as templatePostPath,
	postRouteParts as templatePostRouteParts,
	postMarkdownPath as templatePostMarkdownPath,
	remapPostRedirectTarget as templateRemapPostRedirectTarget,
	resolvePostRouteShape,
} from '../templates/blog/src/lib/post-routes.ts';

const POST = { id: 42, data: { slug: 'hello-world' } };

describe('post-routes — shape normalization', () => {
	it('defaults to id-slug and accepts flat', () => {
		expect(DEFAULT_POST_ROUTE_SHAPE).toBe('id-slug');
		expect(normalizePostRouteShape(undefined)).toBe('id-slug');
		expect(normalizePostRouteShape('id-slug')).toBe('id-slug');
		expect(normalizePostRouteShape('flat')).toBe('flat');
		expect(normalizePostRouteShape('FLAT')).toBe('flat');
		expect(normalizePostRouteShape('nonsense')).toBe('id-slug');
	});
});

describe('post-routes — paths', () => {
	it('id-slug keeps the template routes', () => {
		expect(postPath(POST)).toBe('/posts/42/hello-world/');
		expect(postRouteParts(POST)).toBe('42/hello-world');
		expect(postMarkdownPath(POST)).toBe('/posts/42/hello-world/index.md');
	});

	it('flat serves the source shape (096 §0)', () => {
		expect(postPath(POST, 'flat')).toBe('/hello-world/');
		expect(postRouteParts(POST, 'flat')).toBe('hello-world');
		expect(postMarkdownPath(POST, 'flat')).toBe('/hello-world/index.md');
	});

	it('falls back to the id when a slug is missing', () => {
		expect(postPath({ id: 7, data: {} }, 'flat')).toBe('/7/');
	});
});

describe('post-routes — flat namespace guard', () => {
	it('no collisions for the default shape (even with a page clash)', () => {
		expect(flatPostCollisions(['about'], ['about'])).toEqual([]);
		expect(flatPostCollisions(['about'], ['about'], 'id-slug')).toEqual([]);
	});

	it('flags a page slug, a reserved route and a duplicate post slug', () => {
		const collisions = flatPostCollisions(
			['about', 'posts', 'hello', 'hello'],
			['about', 'contact'],
			'flat'
		);
		expect(collisions).toEqual([
			{ slug: 'about', kind: 'page' },
			{ slug: 'posts', kind: 'reserved' },
			{ slug: 'hello', kind: 'page' }, // duplicate within the post list
		]);
		expect(RESERVED_FLAT_POST_SLUGS.has('search')).toBe(true);
	});

	it('a safe flat set produces no collisions', () => {
		expect(flatPostCollisions(['hello', 'world'], ['about'], 'flat')).toEqual([]);
	});

	it('assertFlatPostRoutes throws the full list, never silent', () => {
		expect(() => assertFlatPostRoutes(['hello'], ['about'], 'flat')).not.toThrow();
		expect(() => assertFlatPostRoutes(['about'], ['about'], 'flat')).toThrow(
			/\/about\/ \(page\)/
		);
	});
});

describe('post-routes — redirect target remap', () => {
	it('leaves the default shape alone', () => {
		expect(remapPostRedirectTarget('/posts/1/hello/')).toBe('/posts/1/hello/');
	});

	it('maps an id-slug target to the flat path in flat mode', () => {
		expect(remapPostRedirectTarget('/posts/1/fjord-merino-sweater/', 'flat')).toBe('/fjord-merino-sweater/');
		expect(remapPostRedirectTarget('/legacy/', 'flat')).toBe('/legacy/');
		expect(remapPostRedirectTarget('/products/1/x/', 'flat')).toBe('/products/1/x/');
	});

	it('the template copy matches', () => {
		expect(templateRemapPostRedirectTarget('/posts/1/hello/', 'flat')).toBe('/hello/');
		expect(templateRemapPostRedirectTarget('/posts/1/hello/')).toBe('/posts/1/hello/');
	});
});

describe('post-routes — template copy matches the forge core', () => {
	it('the template helpers agree with lib/post-routes.ts', () => {
		expect(resolvePostRouteShape('flat')).toBe('flat');
		expect(templatePostPath(POST, 'flat')).toBe(postPath(POST, 'flat'));
		expect(templatePostPath(POST)).toBe(postPath(POST));
		expect(templatePostRouteParts(POST, 'flat')).toBe(postRouteParts(POST, 'flat'));
		expect(templatePostMarkdownPath(POST, 'flat')).toBe(postMarkdownPath(POST, 'flat'));
	});
});
