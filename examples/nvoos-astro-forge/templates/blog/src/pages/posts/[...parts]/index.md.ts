// SPDX-License-Identifier: MIT
/**
 * @fileoverview The markdown variant of a post (Proposal 136 §4.4). The HTML page stays canonical.
 *
 * No frontmatter fence: a `.ts` endpoint with a leading `---` is a syntax error.
 */
import type { APIRoute, GetStaticPaths } from 'astro';
import { getCollection } from 'astro:content';
import { markdownFromHtml, markdownFromSource } from '../../../forge/llms.ts';
import manifest from '../../../../nvoos.json';
import { postRouteParts, resolvePostRouteShape } from '../../../lib/post-routes.ts';

export const getStaticPaths: GetStaticPaths = async () => {
	// The URL shape (Proposal 223 §8b.8) must match the HTML route exactly,
	// or the `.md` variant lands on a different path than `rel=alternate`.
	const shape = resolvePostRouteShape((manifest as { routes?: { posts?: string } }).routes?.posts);
	if (shape === 'flat') {
		// The `[slug]/index.md.ts` endpoint serves flat posts.
		return [];
	}
	const posts = await getCollection('posts');
	// Astro 7 spread params are flat slash-joined strings, not arrays.
	// Both bodies are read HERE (server context) and passed as plain strings —
	// getStaticPaths props are serialized and the store's `rendered` object does
	// not survive the trip.
	return posts.map((post) => ({
		params: { parts: postRouteParts(post, shape) },
		// `rendered.html` is a sanitized body (WordPress, or a materialized
		// `<id>.html`). A local MDX post has none: its glob `body` is the SOURCE,
		// which is projected to markdown instead of shipped raw.
		props: { body: post.rendered?.html, source: post.body },
	}));
};

export const GET: APIRoute = ({ props }) => {
	const { body, source } = props as { body?: string; source?: string };
	const markdown =
		typeof body === 'string' && body.trim() !== '' ? markdownFromHtml(body) : markdownFromSource(source ?? '');
	return new Response(markdown, {
		headers: { 'Content-Type': 'text/markdown; charset=utf-8' },
	});
};
