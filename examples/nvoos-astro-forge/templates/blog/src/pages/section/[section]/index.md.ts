// SPDX-License-Identifier: MIT
/**
 * @fileoverview The markdown variant of a section landing (Proposal 223 §8b.10).
 *
 * The HTML page stays canonical; this is the agent-facing projection beside it
 * (the same contract as the page and post markdown variants).
 */
import type { APIRoute, GetStaticPaths } from 'astro';
import { getCollection } from 'astro:content';
import manifest from '../../../../nvoos.json';
import { postPath, resolvePostRouteShape } from '../../../lib/post-routes.ts';

interface SectionLanding {
	slug: string;
	category: string;
	title?: string;
}

export const getStaticPaths: GetStaticPaths = async () => {
	const declared = ((manifest as { sections?: SectionLanding[] }).sections ?? []).filter(
		(section) => section && section.slug && section.category
	);
	const posts = await getCollection('posts');
	const shape = resolvePostRouteShape((manifest as { routes?: { posts?: string } }).routes?.posts);
	return declared.map((section) => {
		const title = section.title ?? section.slug.replace(/[-_]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
		const items = posts
			.filter((post) => (post.data.categories ?? []).includes(section.category))
			.sort((a, b) => (b.data.date ?? '').localeCompare(a.data.date ?? ''));
		const lines = [
			`# ${title}`,
			'',
			...items.map((post) => `- [${post.data.title}](${postPath(post, shape)})`),
			'',
		];
		return { params: { section: section.slug }, props: { body: lines.join('\n') } };
	});
};

export const GET: APIRoute = ({ props }) => {
	const { body } = props as { body: string };
	return new Response(body, {
		headers: { 'Content-Type': 'text/markdown; charset=utf-8' },
	});
};
