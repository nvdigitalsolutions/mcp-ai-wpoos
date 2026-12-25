// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Post route shape — the single source of truth (Proposal 223 §8b.8).
//
// The template's default post URL is `/posts/<id>/<slug>/`. A WordPress source
// whose permalinks are flat (the common `/%postname%/` shape — NUGL's
// staging.nugl.com and the new nugl.com React SPA both serve `/<slug>/`) loses
// every ranked URL when the rebuild moves it: each post becomes a 301.
//
// Proposal 096 §0 (the SEO contract) says preserve the source URL at the URL
// level. So a profile may opt into the SOURCE's shape:
//
//   "routes": { "posts": "flat" }   →  post detail at `/<slug>/`
//
// Everything that spells a post URL reads this module, so the route, the
// sitemap, the feed, llms.txt, the redirect map and the JSON-LD graph agree.
// The default stays `id-slug` — existing profiles are byte-identical.
//
// A flat `/<slug>/` shares the root namespace with pages (`/[slug].astro`) and
// the template's own routes (`/posts/`, `/search/`, …), and Astro's default
// conflict behaviour silently drops one document. `flatPostCollisions()`
// refuses the profile up front with the full list (the directory precedent —
// see `reference/directory-content-hardening.md`).
// ---------------------------------------------------------------------------

/** How post detail URLs are shaped. */
export type PostRouteShape = 'id-slug' | 'flat';

/** The default shape — existing profiles keep it. */
export const DEFAULT_POST_ROUTE_SHAPE: PostRouteShape = 'id-slug';

/** Template routes a flat post slug must never shadow (the reserved list). */
export const RESERVED_FLAT_POST_SLUGS: ReadonlySet<string> = new Set([
	'posts',
	'products',
	'search',
	'sitemap',
	'feed',
	'redirects',
	'robots',
	'llms',
	'og',
	'api',
	'media',
	'404',
	'500',
	'index',
	'page',
	'wp-json',
	'_astro',
	'coming-soon',
	'maintenance',
	'design-audit',
]);

/**
 * Normalize a profile/manifest `routes.posts` value.
 *
 * @param value The raw value (`undefined`, `'id-slug'`, `'flat'`, …).
 * @returns The normalized shape (unknown values fall back to the default).
 */
export function normalizePostRouteShape(value: unknown): PostRouteShape {
	const raw = typeof value === 'string' ? value.trim().toLowerCase() : '';
	return raw === 'flat' ? 'flat' : DEFAULT_POST_ROUTE_SHAPE;
}

/** A minimal post entry: the two fields the route shape reads. */
export interface PostRouteEntry {
	id: string | number;
	data: { slug?: string };
}

/** The slug a post publishes at (falls back to the id — the loader's rule). */
export function postSlugOf(entry: PostRouteEntry): string {
	const slug = entry.data?.slug;
	return slug ? String(slug) : String(entry.id);
}

/**
 * The Astro spread-param string for a post detail route.
 *
 * `<id>/<slug>` for the default shape (the `posts/[...parts]` route), the bare
 * slug for `flat` (the same route mounted at the root).
 *
 * @param entry Post entry (id + data.slug).
 * @param shape The route shape.
 * @returns The `params.parts` value.
 */
export function postRouteParts(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return shape === 'flat' ? postSlugOf(entry) : `${entry.id}/${postSlugOf(entry)}`;
}

/**
 * The canonical post detail path (leading slash, trailing slash).
 *
 * @param entry Post entry (id + data.slug).
 * @param shape The route shape.
 * @returns `/posts/<id>/<slug>/` or `/<slug>/`.
 */
export function postPath(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return shape === 'flat'
		? `/${postSlugOf(entry)}/`
		: `/posts/${entry.id}/${postSlugOf(entry)}/`;
}

/**
 * The post's markdown variant path (`index.md` beside the HTML).
 *
 * @param entry Post entry (id + data.slug).
 * @param shape The route shape.
 * @returns `<post path>index.md`.
 */
export function postMarkdownPath(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return `${postPath(entry, shape)}index.md`;
}

/**
 * Remap a redirect target into the profile's post route shape.
 *
 * A stored source rule or an operator rule may carry the default shape
 * (`/posts/<id>/<slug>/`). In a `flat` profile that target is a 301 to a 404;
 * only an exact post-detail path is rewritten.
 *
 * @param target The redirect target path.
 * @param shape The profile's post route shape.
 * @returns The remapped path (input unchanged for the default shape or a non-match).
 */
export function remapPostRedirectTarget(target: string, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	if (shape !== 'flat') {
		return target;
	}
	const match = /^\/posts\/\d+\/([^/]+)\/$/.exec(target);
	return match ? `/${match[1]}/` : target;
}

/**
 * The post index route — `/posts/` for the default shape, `/` for flat.
 *
 * @param shape The route shape.
 * @returns The index path (leading slash).
 */
export function postIndexPath(shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return shape === 'flat' ? '/' : '/posts/';
}

/** One flat-post collision: a slug that would shadow another route. */
export interface FlatPostCollision {
	slug: string;
	/** `reserved` (a template route) or `page` (a page slug in the same namespace). */
	kind: 'reserved' | 'page';
}

/**
 * The collisions a flat post namespace would create.
 *
 * Returns `[]` for the default shape (no root-namespace sharing). For `flat`,
 * each post slug is checked against:
 *   - the template's reserved routes (`RESERVED_FLAT_POST_SLUGS`),
 *   - every page slug (the `pages` collection — `/about/` would collide),
 *   - another post slug in the same collection (duplicate content on two URLs).
 *
 * @param postSlugs Post slugs (the `posts` collection).
 * @param pageSlugs Page slugs (the `pages` collection, including the front page).
 * @param shape The route shape.
 * @returns Every collision, in input order (empty = safe).
 */
export function flatPostCollisions(
	postSlugs: readonly string[],
	pageSlugs: readonly string[],
	shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE
): FlatPostCollision[] {
	if (shape !== 'flat') {
		return [];
	}
	const pages = new Set(pageSlugs.map((slug) => String(slug).toLowerCase()));
	const seen = new Set<string>();
	const collisions: FlatPostCollision[] = [];
	for (const raw of postSlugs) {
		const slug = String(raw).toLowerCase();
		if (!slug) {
			continue;
		}
		if (RESERVED_FLAT_POST_SLUGS.has(slug)) {
			collisions.push({ slug: raw, kind: 'reserved' });
			continue;
		}
		if (pages.has(slug)) {
			collisions.push({ slug: raw, kind: 'page' });
			continue;
		}
		if (seen.has(slug)) {
			collisions.push({ slug: raw, kind: 'page' });
			continue;
		}
		seen.add(slug);
	}
	return collisions;
}

/**
 * Assert a flat profile is safe, or throw a named error listing every
 * collision (the scaffold / `--check` guard).
 *
 * @param postSlugs Post slugs.
 * @param pageSlugs Page slugs.
 * @param shape The route shape.
 * @throws Error naming every colliding slug.
 */
export function assertFlatPostRoutes(
	postSlugs: readonly string[],
	pageSlugs: readonly string[],
	shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE
): void {
	const collisions = flatPostCollisions(postSlugs, pageSlugs, shape);
	if (collisions.length === 0) {
		return;
	}
	const detail = collisions
		.map((collision) => `/${collision.slug}/ (${collision.kind})`)
		.join(', ');
	throw new Error(
		`routes.posts: "flat" puts post URLs in the root namespace and ${collisions.length} slug(s) collide: ${detail}. Rename the page/route, or exclude the post from the flat set.`
	);
}
