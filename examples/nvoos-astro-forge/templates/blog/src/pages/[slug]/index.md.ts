// SPDX-License-Identifier: MIT
/**
 * @fileoverview The markdown variant of a page (Proposal 136 §4.4).
 *
 * The llms.txt v2 proposal asks for a clean markdown version at the same URL
 * with `.md` appended; for a directory-style URL that is `index.md`. The HTML
 * stays canonical — `rel=canonical` still points at it, and Base.astro emits
 * `rel="alternate" type="text/markdown"` to this route.
 *
 * No frontmatter fence: a `.ts` endpoint with a leading `---` is a syntax error.
 */
import type { APIRoute, GetStaticPaths } from 'astro';
import { getCollection } from 'astro:content';
import manifest from '../../../nvoos.json';
import { markdownFromHtml, markdownFromSource } from '../../forge/llms.ts';
import { resolvePostRouteShape } from '../../lib/post-routes.ts';

export const getStaticPaths: GetStaticPaths = async () => {
	const pages = await getCollection('pages');
	// The static front page renders at `/` (index.astro), so its own slug must NOT
	// emit a route here: `/<frontPage>/` produced a directory holding only
	// `index.md`, which the static host answered with 403 (no index.html) — and a
	// second URL for the same content (krishandramikasavethe.world, 2026-11-19).
	// `[slug].astro` filters the same way for the HTML route.
	const pagePaths = pages
		.filter((page) => page.data.slug !== manifest.frontPage)
		.map((page) => ({
			params: { slug: page.data.slug },
			// A local MDX page carries a SOURCE body rather than `rendered.html`;
			// it is projected to markdown instead of shipped raw.
			props: { body: page.rendered?.html, source: page.body },
		}));

	// A flat post profile (`routes.posts: "flat"`, Proposal 223 §8b.8) serves the
	// post markdown at `/<slug>/index.md` too. The scaffold refuses a slug that
	// collides with a page, so the two sets are disjoint.
	const shape = resolvePostRouteShape((manifest as { routes?: { posts?: string } }).routes?.posts);
	if (shape !== 'flat') {
		return pagePaths;
	}
	const pageSlugs = new Set(pages.map((page) => page.data.slug));
	const posts = (await getCollection('posts')).filter((post) => !pageSlugs.has(post.data.slug));
	return [
		...pagePaths,
		...posts.map((post) => ({
			params: { slug: post.data.slug },
			props: { body: post.rendered?.html, source: post.body },
		})),
	];
};

export const GET: APIRoute = ({ props }) => {
	const { body, source } = props as { body?: string; source?: string };
	const markdown =
		typeof body === 'string' && body.trim() !== '' ? markdownFromHtml(body) : markdownFromSource(source ?? '');
	return new Response(markdown, {
		headers: { 'Content-Type': 'text/markdown; charset=utf-8' },
	});
};
