// SPDX-License-Identifier: MIT
/**
 * @fileoverview The agent-facing index (Proposal 136 §4.4).
 *
 * The shape is fixed by the llms.txt v2 proposal: an H1, a blockquote summary,
 * then sections of links to markdown variants, with `## Optional` last.
 *
 * This is NOT an SEO feature. Google's changelog (2026-06-15) states llms.txt
 * has no ranking effect in Search; its consumers are coding/chat agents and
 * Chrome Lighthouse's agentic-browsing checks. Everything here is derived from
 * the built collections — no model writes it, and it carries no timestamps, so
 * two builds of the same content produce byte-identical output.
 *
 * NOTE: a `.ts` endpoint has NO frontmatter fence — a leading `---` is a
 * syntax error (Proposal 114 gotcha).
 */
import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import manifest from '../../nvoos.json';
import { composeLlmsTxt } from '../forge/llms.ts';
import { postPath, resolvePostRouteShape } from '../lib/post-routes.ts';
import { categoryArchivePath, categoryPathOf, termKey } from '../lib/category-paths.ts';

export const GET: APIRoute = async ({ site }) => {
	const origin = (site?.origin ?? manifest.url ?? '').replace(/\/+$/, '');
	const postShape = resolvePostRouteShape((manifest as { routes?: { posts?: string } }).routes?.posts);

	const pages = (await getCollection('pages')).map((page) => ({
		path: `/${page.data.slug}/`,
		title: page.data.title ?? page.data.slug,
		note: page.data.seoDescription ?? page.data.excerpt,
	}));
	const posts = (await getCollection('posts')).map((post) => ({
		path: postPath(post, postShape),
		title: post.data.title ?? post.data.slug,
		note: post.data.seoDescription ?? post.data.excerpt,
	}));

	// Extra collections (an arbitrary CPT) are PRIMARY content, so they get
	// their own section rather than being buried under "Optional".
	const CORE_COLLECTIONS = new Set(['posts', 'pages', 'products', 'categories']);
	const loadCollection = getCollection as unknown as (name: string) => Promise<Array<any>>;
	const baseOf = (entry: { slug: string; basePath?: string }) =>
		(entry.basePath ?? `/${entry.slug}`).replace(/\/+$/, '');
	const headingOf = (slug: string) =>
		slug.replace(/[-_]+/g, ' ').trim().replace(/\b\w/g, (first) => first.toUpperCase());
	const extraSections = [];
	for (const collection of manifest.collections.filter((entry) => !CORE_COLLECTIONS.has(entry.slug))) {
		const items = await loadCollection(collection.slug);
		extraSections.push({
			heading: headingOf(collection.slug),
			entries: items.map((item) => ({
				path: `${baseOf(collection)}/${item.id}/${item.data?.slug ?? item.id}/`,
				title: item.data?.title ?? item.data?.slug ?? item.id,
				note: item.data?.seoDescription ?? item.data?.excerpt,
			})),
		});
	}

	// Proposal 223 §8b.10 — editorial section landings `/section/<slug>/`.
	const declaredSections = (manifest as { sections?: Array<{ slug?: string; title?: string; description?: string }> }).sections ?? [];
	if (declaredSections.length > 0) {
		extraSections.push({
			heading: 'Sections',
			entries: declaredSections
				.filter((section) => section?.slug)
				.map((section) => ({
					path: `/section/${section.slug}/`,
					title: section.title ?? headingOf(section.slug ?? ''),
					note: section.description,
				})),
		});
	}

	// Proposal 226 §1.3 — category archives, nested path (parent chain).
	if (manifest.collections.some((collection) => collection.slug === 'categories')) {
		const categories = await (getCollection as unknown as (name: string) => Promise<Array<any>>)('categories');
		const byId = new Map(categories.map((term: any) => [termKey(term), term]));
		const categoryEntries = categories
			.map((term: any) => ({
				path: categoryArchivePath(categoryPathOf(term, byId)),
				title: term.data?.title ?? term.data?.slug ?? '',
			}))
			.filter((entry: { path: string }) => entry.path !== '/category/');
		if (categoryEntries.length > 0) {
			extraSections.push({ heading: 'Categories', entries: categoryEntries });
		}
	}

	const body = composeLlmsTxt({
		name: manifest.name ?? 'Site',
		summary: manifest.seoDescription ?? manifest.name ?? '',
		origin,
		pages,
		posts,
		extraSections,
		// Secondary: an agent can skip these under a short context budget.
		optional: manifest.surfaces?.search === false ? [] : [{ path: '/search/', title: 'Search' }],
	});

	return new Response(body, {
		headers: { 'Content-Type': 'text/plain; charset=utf-8' },
	});
};
