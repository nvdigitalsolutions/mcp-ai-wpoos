// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Post route shape — pure helpers (Proposal 223 §8b.8).
//
// Mirrors `lib/post-routes.ts` (the forge core copy the scaffold's guard uses).
// Kept pure and dependency-free so the template's unit tests import it directly
// — the manifest read stays at the call site (`resolvePostRouteShape(...)`).
//
// The default post URL is `/posts/<id>/<slug>/`. A site whose source
// permalinks are flat (`/%postname%/` — NUGL's staging.nugl.com and the new
// nugl.com SPA both serve `/<slug>/`) opts into the source's shape:
//
//   nvoos.json: "routes": { "posts": "flat" }   →  post detail at `/<slug>/`
//
// Every URL surface reads this module (route, sitemap, feed, llms.txt,
// redirect map, JSON-LD), so they cannot disagree.
// ---------------------------------------------------------------------------

/** How post detail URLs are shaped. */
export type PostRouteShape = 'id-slug' | 'flat';

/** The default shape — existing profiles keep it. */
export const DEFAULT_POST_ROUTE_SHAPE: PostRouteShape = 'id-slug';

/** A minimal post entry: the two fields the route shape reads. */
export interface PostRouteEntry {
	id: string | number;
	data: { slug?: string };
}

/** Normalize a `routes.posts` value (unknown → the default). */
export function resolvePostRouteShape(value: unknown): PostRouteShape {
	const raw = typeof value === 'string' ? value.trim().toLowerCase() : '';
	return raw === 'flat' ? 'flat' : DEFAULT_POST_ROUTE_SHAPE;
}

/** The slug a post publishes at (falls back to the id — the loader's rule). */
export function postSlugOf(entry: PostRouteEntry): string {
	const slug = entry.data?.slug;
	return slug ? String(slug) : String(entry.id);
}

/** The Astro spread-param for the detail route (`id/slug` or `slug`). */
export function postRouteParts(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return shape === 'flat' ? postSlugOf(entry) : `${entry.id}/${postSlugOf(entry)}`;
}

/** The canonical post detail path (lead + trail slash). */
export function postPath(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return shape === 'flat' ? `/${postSlugOf(entry)}/` : `/posts/${entry.id}/${postSlugOf(entry)}/`;
}

/** The post's markdown variant path (`index.md` beside the HTML). */
export function postMarkdownPath(entry: PostRouteEntry, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	return `${postPath(entry, shape)}index.md`;
}

/**
 * Remap a redirect target into the profile's post route shape.
 *
 * A stored source rule (the WordPress redirect plugin) or an operator rule may
 * carry the DEFAULT shape (`/posts/<id>/<slug>/`). In a `flat` profile that
 * target is a 301 to a 404 (the post is served at `/<slug>/`). Only an EXACT
 * post-detail path is rewritten — anything else is left alone.
 *
 * @param target  The redirect target path.
 * @param shape   The profile's post route shape.
 * @returns The remapped path (the input unchanged for the default shape or a
 *          non-matching target).
 */
export function remapPostRedirectTarget(target: string, shape: PostRouteShape = DEFAULT_POST_ROUTE_SHAPE): string {
	if (shape !== 'flat') {
		return target;
	}
	const match = /^\/posts\/\d+\/([^/]+)\/$/.exec(target);
	return match ? `/${match[1]}/` : target;
}
