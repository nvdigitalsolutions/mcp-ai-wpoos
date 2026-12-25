// SPDX-License-Identifier: MIT
import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import manifest from '../../nvoos.json';
import { postPath, resolvePostRouteShape } from '../lib/post-routes.ts';
import { categoryArchivePath, categoryPathOf, termKey } from '../lib/category-paths.ts';
import { LATEST_PAGE_SIZE, latestPagePath } from '../lib/latest-paths.ts';
import { SHOP_PAGE_SIZE, shopPagePath } from '../lib/shop-paths.ts';
import { isDesignedShop } from '../lib/shop-loader.ts';
import { pageCount } from '../lib/pagination.ts';

/** @fileoverview /sitemap.xml — every generated URL, self-referential (never the WP origin).
 * Prerendered in both render modes.
 *
 * Proposal 131 §2.4: entries the source marks `noindex` are excluded (a
 * noindex URL in the sitemap is a Search Console error), `<lastmod>` carries
 * the source's `modified_gmt`, and image URLs ride the image extension.
 */
export const prerender = true;

/** A W3C datetime; WP `_gmt` fields omit the zone but are UTC. */
function isoUtc(value?: string): string | undefined {
	if (!value) {
		return undefined;
	}
	const trimmed = value.trim();
	if (!trimmed) {
		return undefined;
	}
	const candidate = /Z|[+-]\d{2}:?\d{2}$/i.test(trimmed) ? trimmed : `${trimmed}Z`;
	const parsed = new Date(candidate);
	return Number.isNaN(parsed.getTime()) ? undefined : parsed.toISOString();
}

/** Escape the five XML entities in a URL or text node. */
function xml(value: string): string {
	return value
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&apos;');
}

interface Entry {
	loc: string;
	lastmod?: string;
	image?: string;
}

export const GET: APIRoute = async ({ site }) => {
	const posts = await getCollection('posts');
	const pages = await getCollection('pages');
	// The products pages are pruned by the scaffold when the profile has no
	// products collection — mirror that here so the endpoint never references
	// an undefined collection. `astro check` types getCollection against the
	// declared collections, so the cast documents that products exists only
	// in storefront scaffolds (the manifest gate keeps the call unreachable
	// otherwise; id/slug are common to every collection shape).
	const hasProducts = manifest.collections.some((collection) => collection.slug === 'products');
	const products = hasProducts ? await getCollection('products' as 'posts') : [];
	const frontPageSlug = manifest.frontPage;
	const postShape = resolvePostRouteShape((manifest as { routes?: { posts?: string } }).routes?.posts);

	// Extra collections (an arbitrary CPT: portfolio, case-studies, …). The
	// scaffold generates a /<slug>/ route pair for each, so their URLs belong in
	// the map — otherwise a CPT is published but unindexable.
	const CORE_COLLECTIONS = new Set( [ 'posts', 'pages', 'products', 'categories' ] );
	const loadCollection = getCollection as unknown as ( name: string ) => Promise< Array< any > >;
	const extraCollections = manifest.collections.filter( ( collection ) => ! CORE_COLLECTIONS.has( collection.slug ) );
	const baseOf = ( collection: { slug: string; basePath?: string } ) =>
		( collection.basePath ?? `/${ collection.slug }` ).replace( /\/+$/, '' );
	const extraEntries: Array<{ slug: string; base: string; canonicalPath?: string; items: Array< any > }> = [];
	for ( const collection of extraCollections ) {
		extraEntries.push( {
			slug: collection.slug,
			base: baseOf( collection ),
			// `canonicalPath: 'slug'` collections are served at /<base>/<slug>/ — the
			// same rule `redirects.json.ts` already applies. Carried here so the map
			// advertises the URL the route actually renders.
			canonicalPath: ( collection as { canonicalPath?: string } ).canonicalPath,
			items: await loadCollection( collection.slug ),
		} );
	}

	/** `noindex` in the source's robots directive keeps a URL out of the map. */
	const indexable = (seo: { robots?: string } | undefined) => !(seo?.robots ?? '').toLowerCase().includes('noindex');

	const entries: Entry[] = [];
	const push = (path: string, data: { modified?: string; featuredImage?: string; seo?: { robots?: string } }) => {
		if (!site || !indexable(data.seo)) {
			return;
		}
		entries.push({
			loc: new URL(path, site).href,
			lastmod: isoUtc(data.modified),
			image: data.featuredImage,
		});
	};

	if (site) {
		entries.push({ loc: new URL('/', site).href });
		// A collection INDEX is advertised only when it has entries: an empty
		// `/posts/` is a thin page Search Console reports as "crawled — currently
		// not indexed" (krishandramikasavethe.world ships a pages-only site).
		// Proposal 227 §A — with `routes.latest` the index lives at `/latest/`
		// (+ `/latest/page/N/`), so the map lists those and never the old
		// `/posts/` (which 301s to `/latest/`).
		if (posts.length > 0) {
			if ( ( manifest as { routes?: { latest?: boolean } } ).routes?.latest === true ) {
				for ( let page = 1; page <= pageCount( posts.length, LATEST_PAGE_SIZE ); page += 1 ) {
					entries.push( { loc: new URL( latestPagePath( page ), site ).href } );
				}
			} else {
				entries.push({ loc: new URL('/posts/', site).href });
			}
		}
		if (hasProducts && products.length > 0) {
			entries.push({ loc: new URL('/products/', site).href });
		}
		// Proposal 229 §8.31 — the shop index is a real route; the designed site
		// paginates it 24 per page (/shop/, /shop/page/N/). List every page so a
		// crawler can reach them (self-canonical each).
		if (hasProducts && products.length > 0) {
			const shopPages = isDesignedShop(manifest) ? pageCount(products.length, SHOP_PAGE_SIZE) : 1;
			for (let page = 1; page <= shopPages; page += 1) {
				entries.push({ loc: new URL(shopPagePath(page), site).href });
			}
		}
		for ( const group of extraEntries ) {
			if ( group.items.length > 0 ) {
				entries.push( { loc: new URL( `${ group.base }/`, site ).href } );
			}
		}
	}
	for (const post of posts) {
		push(postPath(post, postShape), post.data);
	}
	// Proposal 223 §8b.10 — editorial section landings `/section/<slug>/`.
	for ( const section of ( ( manifest as { sections?: Array< { slug?: string } > } ).sections ?? [] ) ) {
		if ( section?.slug ) {
			push( `/section/${ section.slug }/`, {} );
		}
	}
	// Proposal 226 §1.3 — category archives, nested path (parent chain).
	if ( manifest.collections.some( ( collection ) => collection.slug === 'categories' ) ) {
		const categories = await ( getCollection as unknown as ( name: string ) => Promise< Array< any > > )( 'categories' );
		const byId = new Map( categories.map( ( term: any ) => [ termKey( term ), term ] ) );
		for ( const term of categories ) {
			const path = categoryPathOf( term, byId );
			if ( path ) {
				push( categoryArchivePath( path ), {} );
			}
		}
	}
	for (const product of products) {
		push(`/products/${product.id}/${product.data.slug}/`, product.data);
	}
	for (const page of pages) {
		if (page.data.slug !== frontPageSlug) {
			push(`/${page.data.slug}/`, page.data);
		}
	}
	for ( const group of extraEntries ) {
		for ( const item of group.items ) {
			// A `canonicalPath: 'slug'` collection (the ECA directory) has ONE URL per
			// record: /<base>/<slug>/. An /<base>/<id>/<slug>/ entry here pointed
			// crawlers at a URL the slug-only route could not serve (2026-11-30).
			const path =
				group.canonicalPath === 'slug'
					? `${ group.base }/${ item.data?.slug ?? item.id }/`
					: `${ group.base }/${ item.id }/${ item.data?.slug ?? item.id }/`;
			push( path, item.data ?? {} );
		}
	}

	const body = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
${entries
	.map((entry) =>
		[
			'\t<url>',
			`\t\t<loc>${xml(entry.loc)}</loc>`,
			entry.lastmod ? `\t\t<lastmod>${entry.lastmod}</lastmod>` : '',
			entry.image
				? `\t\t<image:image><image:loc>${xml(entry.image)}</image:loc></image:image>`
				: '',
			'\t</url>',
		]
			.filter(Boolean)
			.join('\n')
	)
	.join('\n')}
</urlset>
`;
	return new Response(body, { headers: { 'content-type': 'application/xml; charset=utf-8' } });
};
