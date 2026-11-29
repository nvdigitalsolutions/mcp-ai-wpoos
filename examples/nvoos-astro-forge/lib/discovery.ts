// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site_analyze: one command turns a WordPress URL into a draft site profile (Proposal 096 §1, tools/discover).
 *
 * The forge CLI is operator-run, so this module does what an operator would
 * do by hand — politely: root doc, post types, one count request per
 * candidate collection, the front-page slug, and a wc/v3 auth probe. It
 * never writes anything; the draft profile lands on stdout or a file.
 */

import { WpClient } from './wp-client.ts';
import { applyDesignPins } from './pins.ts';
import { mergeTrackingDraft } from './tracking.ts';
import type { SiteProfile, WpCollection } from './types.ts';

/** System/auth slugs that never belong in a generated frontend. */
export const DEFAULT_JUNK_SLUGS = [
	'checkout',
	'cart',
	'my-account',
	'my-account-2',
	'lost-password',
	'login',
	'login-customizer',
	'thankyou',
	'order-received',
	'refund',
	'test',
];

/** Junk-slug prefixes (manage-profile-2, manage-profile-4, …). */
export const DEFAULT_JUNK_PREFIXES = ['manage-profile'];

export interface CollectionAnalysis {
	slug: string;
	restBase: string;
	kind: 'post' | 'page' | 'product';
	source?: 'wp' | 'payload';
	count: number;
	/** The collection would be optional — the source may be absent on some sites. */
	optional: boolean;
}

export interface DiscoveryReport {
	name: string;
	description: string;
	url: string;
	/** Post types exposed over wp/v2, with their rest bases. */
	postTypes: Record<string, { restBase: string; name: string }>;
	/** Content collections worth wiring, with counts. */
	collections: CollectionAnalysis[];
	/** The WordPress static front page slug, when show_on_front === 'page'. */
	frontPageSlug?: string;
	/** Page slugs matched by the junk heuristics. */
	junkPages: string[];
	/** wp/v2 is locked down (404/403) — no content is reachable. */
	lockedDown: boolean;
	/** wc/v3 namespace is advertised. */
	woocommerce: boolean;
	/** wc/v3 products answered 200 unauthenticated (prices available without keys). */
	wooPublic: boolean;
	/** Recognized SEO-plugin namespaces (rankmath, yoast, …). */
	seoPlugins: string[];
}

/** Standard field pruning per kind — the anti-N+1 discipline.
 * Posts/pages carry the optional SEO-meta fields (Rank Math + Yoast) —
 * absent plugins/fields are tolerated by the loader (106 §1.2). The Rank
 * Math extras (canonical/robots/social) feed the 131 SEO head pass. */
const SEO_FIELDS = [
	'rank_math_title',
	'rank_math_description',
	'rank_math_canonical_url',
	'rank_math_robots',
	'rank_math_facebook_title',
	'rank_math_facebook_description',
	'rank_math_facebook_image',
	'rank_math_twitter_title',
	'rank_math_twitter_description',
	'rank_math_twitter_image',
	'yoast_head_json',
];

const FIELDS: Record<CollectionAnalysis['kind'], string[]> = {
	post: [
		'id', 'date_gmt', 'modified_gmt', 'title', 'slug', 'link', 'content', 'excerpt',
		...SEO_FIELDS,
	],
	page: [
		'id', 'date_gmt', 'modified_gmt', 'title', 'slug', 'link', 'content', 'excerpt',
		...SEO_FIELDS,
	],
	product: [
		'id',
		'name',
		'slug',
		'permalink',
		'date_created_gmt',
		'date_modified_gmt',
		'description',
		'short_description',
		'price',
		'regular_price',
		'sale_price',
		'stock_status',
		'sku',
		'images',
		'categories',
	],
};

const KNOWN_SEO_NAMESPACES = ['rankmath', 'yoast', 'aioseo', 'wpseo'];

/** Analyze a WordPress URL — polite, read-only, ~6 requests. */
export async function analyzeSite(client: WpClient): Promise<DiscoveryReport> {
	const root = await client.root();
	const report: DiscoveryReport = {
		name: root.name,
		description: root.description,
		url: root.url,
		postTypes: {},
		collections: [],
		junkPages: [],
		lockedDown: false,
		woocommerce: root.namespaces?.some((ns) => ns.startsWith('wc/')) ?? false,
		wooPublic: false,
		seoPlugins: [...new Set(
			(root.namespaces ?? [])
				.map((ns) => ns.split('/').slice(0, 2).join('/'))
				.filter((ns) => KNOWN_SEO_NAMESPACES.some((known) => ns.toLowerCase().startsWith(known)))
		)],
	};

	// Post types — capability discovery, not content.
	try {
		const types = await client.postTypes();
		report.postTypes = Object.fromEntries(
			Object.entries(types)
				.filter(([, value]) => value.rest_base)
				.map(([key, value]) => [key, { restBase: value.rest_base as string, name: value.name ?? key }])
		);
	} catch (error) {
		if (isNotFound(error)) {
			report.lockedDown = true;
			return report;
		}
		throw error;
	}

	// Candidate collections: the standard three, plus any CPT with a rest base.
	const candidates: Array<{
		slug: string;
		restBase: string;
		kind: CollectionAnalysis['kind'];
		source?: 'wp' | 'payload';
	}> = [];
	if (report.postTypes.post) {
		candidates.push({ slug: 'posts', restBase: `wp/v2/${report.postTypes.post.restBase}`, kind: 'post' });
	}
	if (report.postTypes.page) {
		candidates.push({ slug: 'pages', restBase: `wp/v2/${report.postTypes.page.restBase}`, kind: 'page' });
	}
	if (report.postTypes.product) {
		candidates.push({
			slug: 'products',
			restBase: report.woocommerce ? 'wc/v3/products' : `wp/v2/${report.postTypes.product.restBase}`,
			kind: 'product',
		});
	} else if (report.woocommerce === false && root.namespaces?.some((ns) => ns.startsWith('nvoos-commerce'))) {
		// The nvoos-astro-bridge envelope is the only product surface.
		candidates.push({
			slug: 'products',
			restBase: 'nvoos-commerce/v1/products',
			kind: 'product',
			source: 'payload',
		});
	}

	for (const candidate of candidates) {
		try {
			if (candidate.source === 'payload') {
				// Envelope pagination: totalDocs lives in the body, no headers.
				const { body } = await client.get<{ totalDocs?: number }>(candidate.restBase, {
					page: '1',
					limit: '1',
				});
				const count = Number(body.totalDocs ?? 0);
				report.collections.push({ ...candidate, count, optional: count === 0 });
				continue;
			}
			const { headers } = await client.get(candidate.restBase, { page: '1', per_page: '1' });
			const count = Number(headers.get('x-wp-total') ?? '0');
			report.collections.push({ ...candidate, count, optional: count === 0 });
			if (candidate.slug === 'products' && candidate.restBase.startsWith('wc/')) {
				report.wooPublic = true;
			}
		} catch (error) {
			// Auth-required wc/v3: count through the public wp/v2 CPT instead.
			// The profile still prefers wc/v3 (env consumer keys) for prices.
			if (
				candidate.slug === 'products' &&
				candidate.restBase.startsWith('wc/') &&
				isAuthError(error) &&
				report.postTypes.product
			) {
				try {
					const fallback = `wp/v2/${report.postTypes.product.restBase}`;
					const { headers } = await client.get(fallback, { page: '1', per_page: '1' });
					const count = Number(headers.get('x-wp-total') ?? '0');
					report.collections.push({ ...candidate, count, optional: count === 0 });
				} catch (fallbackError) {
					if (isNotFound(fallbackError)) {
						report.collections.push({ ...candidate, count: 0, optional: true });
					} else {
						throw fallbackError;
					}
				}
				continue;
			}
			if (isNotFound(error)) {
				report.collections.push({ ...candidate, count: 0, optional: true });
			} else {
				throw error;
			}
		}
	}

	// Front page: show_on_front === 'page' + page_on_front → slug lookup.
	if (root.show_on_front === 'page' && typeof root.page_on_front === 'number') {
		try {
			const { body } = await client.get<{ slug?: string }>(`wp/v2/pages/${root.page_on_front}`, {
				_fields: 'slug',
			});
			if (body.slug) {
				report.frontPageSlug = body.slug;
			}
		} catch {
			// Front-page slug is a bonus — never fatal.
		}
	}

	// Junk pages: match the page collection against the heuristics.
	const pages = report.collections.find((c) => c.kind === 'page');
	if (pages) {
		try {
			const { body } = await client.get<Array<{ slug?: string }>>(pages.restBase, {
				per_page: '100',
				page: '1',
				_fields: 'slug',
			});
			report.junkPages = (Array.isArray(body) ? body : [])
				.map((page) => page.slug ?? '')
				.filter((slug) => isJunkSlug(slug));
		} catch {
			// Junk detection is a bonus — never fatal.
		}
	}

	// Woo auth probe folded into the count pass: wc/v3 answering 200 means
	// prices work without consumer keys (wooPublic).
	return report;
}

/** Convert a discovery report into a draft site profile. */
export function profileFromDiscovery(report: DiscoveryReport): SiteProfile {
	const collections: WpCollection[] = report.collections.map((analysis) => ({
		slug: analysis.slug,
		restBase: analysis.restBase,
		fields: FIELDS[analysis.kind],
		embed: analysis.kind !== 'product',
		kind: analysis.kind,
		source: analysis.source,
		authMode: analysis.kind === 'product' && analysis.restBase.startsWith('wc/') ? 'wc-consumer' : undefined,
		// Proposal 131 — wc/v3 carries no SEO fields; read them from the product
		// CPT over wp/v2 in ONE sidecar request (id-keyed merge).
		seoFrom:
			analysis.kind === 'product' && analysis.restBase.startsWith('wc/') && report.postTypes.product
				? `wp/v2/${report.postTypes.product.restBase}`
				: undefined,
		optional: analysis.optional,
		exclude: analysis.kind === 'page' && report.junkPages.length > 0 ? report.junkPages : undefined,
	}));

	return {
		url: report.url,
		name: report.name,
		frontPage: report.frontPageSlug,
		collections,
	};
}

/**
 * Merge a fresh discovery draft into an existing profile (Proposal 118 §3).
 * The operator's hand-tuned fields survive — collections (excludes, fields,
 * caps), frontPage, tokens, forms — while the ANALYZED blocks (design,
 * vocabulary, inventory, wireframes) refresh from the new run. Missing
 * fields fill from the draft. This is the default `analyze --write`
 * behavior; `--fresh` bypasses it.
 *
 * Operator design pins (`existing.pins`, see `lib/pins.ts`) are re-applied
 * over the refreshed design so a regenerate cannot silently drop a
 * hand-tuned fact.
 */
/**
 * Is this a real design analysis (rather than the `{ chrome }` stub the
 * nav-toggle measurement writes)? A genuine block carries the `mode`
 * discriminator; fixtures and older profiles may carry bands only.
 */
function isAnalyzedDesign( design: NonNullable< SiteProfile[ 'design' ] > ): boolean {
	return Boolean( design.mode ) || ( design.sections?.length ?? 0 ) > 0 || ( design.outline?.length ?? 0 ) > 0;
}

export function mergeProfileDraft( existing: SiteProfile, fresh: SiteProfile ): SiteProfile {
	const merged: SiteProfile = { ...existing };
	merged.url = existing.url || fresh.url;
	merged.name = existing.name ?? fresh.name;
	// Only a REAL analysis replaces the design block. The nav-toggle measurement
	// writes `{ chrome: { navToggle } }` when no `--design` pass ran, and a stub
	// like that must never clobber an analyzed design (2026-11-11: a plain
	// `analyze --geometry --write` left the profile with `design: { chrome }`).
	if ( fresh.design && isAnalyzedDesign( fresh.design ) ) {
		const withPins = applyDesignPins( fresh.design, existing.pins ) ?? fresh.design;
		const design = withPins;
		// A MEASUREMENT outlives a harvest-only refresh. `--design` without
		// `--geometry` re-harvests the chrome from CSS and carries no geometry, so
		// the measured facts (menu type, chrome size) were silently downgraded to
		// unresolved builder vars — eca.directory's nav became
		// `var( --e-global-typography-…-font-size )` on the second pass. Carry the
		// previous measurement; `reconcileHeader` re-derives the styles from it.
		if ( ! design.chrome?.geometry && existing.design?.chrome?.geometry ) {
			design.chrome = { ...design.chrome, geometry: existing.design.chrome.geometry };
		}
		// Band SURFACES outlive a refresh that changed the BAND MODEL. The outline
		// model derives its bands from the vendor's row wrappers and carries the
		// backgrounds it can read from CSS; the section model reads them per
		// `elementor-element-*` rule. When the model flips, the surviving list
		// silently loses `bgColor`/`bgGradient` per band — eca.directory's
		// phased-delivery gradient went that way, and nothing warned (2026-11-25).
		// A surface the source genuinely removed still disappears: only bands whose
		// ID survives AND whose new section states no surface are carried forward,
		// and `diffDesignFacts` reports every carry-forward as a drop the operator
		// can confirm against the live site.
		if (
			existing.design?.bandSource &&
			design.bandSource &&
			existing.design.bandSource !== design.bandSource &&
			( existing.design.sections?.length ?? 0 ) > 0
		) {
			const priorById = new Map( ( existing.design.sections ?? [] ).map( ( section ) => [ section.id, section ] ) );
			design.sections = ( design.sections ?? [] ).map( ( section ) => {
				const prior = section.id ? priorById.get( section.id ) : undefined;
				if ( ! prior ) {
					return section;
				}
				const carried: typeof section = { ...section };
				for ( const key of [ 'bgColor', 'bgGradient', 'bgImage', 'overlay', 'panel' ] as const ) {
					if ( carried[ key ] === undefined && prior[ key ] !== undefined ) {
						( carried as Record< string, unknown > )[ key ] = prior[ key ];
					}
				}
				return carried;
			} );
		}
		merged.design = design;
		// A pass that finds NO bands must not erase bands the last good pass
		// measured. A gated source (Elementor coming-soon) yields a block that
		// still carries `mode` but zero sections, so `isAnalyzedDesign` alone
		// would let it through and silently drop every measured band. Keep the
		// sections; the operator can force a clean draft with `--fresh`.
		const priorSections = existing.design?.sections ?? [];
		if ( ( merged.design.sections?.length ?? 0 ) === 0 && priorSections.length > 0 ) {
			merged.design = { ...merged.design, sections: priorSections };
		}
	} else if ( fresh.design?.chrome && existing.design?.chrome ) {
		// A `--geometry` run measures CHROME facts (the top strip, the mobile menu,
		// the nav disclosure) but carries no design block, so the merge kept the
		// EXISTING chrome and every fresh chrome measurement was dropped. Those are
		// measurements, not editorial: take them, and leave the harvest-only fields
		// (`headerBg`, `navInk`…) alone because they are not in a geometry stub.
		const chrome = { ...existing.design.chrome, ...fresh.design.chrome };
		// `navToggle` is BOTH a measured fact (`visible`) and a harvested one
		// (`label`): replacing the object wholesale dropped the label.
		if ( existing.design.chrome.navToggle || fresh.design.chrome.navToggle ) {
			chrome.navToggle = { ...existing.design.chrome.navToggle, ...fresh.design.chrome.navToggle };
		}
		merged.design = { ...existing.design, chrome };
	}
	if ( fresh.vocabulary ) {
		merged.vocabulary = fresh.vocabulary;
	}
	if ( fresh.inventory ) {
		merged.inventory = fresh.inventory;
	}
	if ( fresh.wireframes ) {
		merged.wireframes = fresh.wireframes;
	}
	if ( fresh.geometry ) {
		merged.geometry = fresh.geometry;
	}
	// Per-page band facts are measured facts too — a re-analysis with --pages
	// refreshes them wholesale (the front page's own facts are `geometry`).
	if ( fresh.pageBands ) {
		merged.pageBands = fresh.pageBands;
	}
	// The measured band presentation facts (container width + typography). Like
	// geometry they describe the SOURCE, so a re-analysis refreshes them whole; an
	// operator pin on `design.sections[].type` still wins at scaffold time.
	if ( fresh.bandFacts ) {
		merged.bandFacts = fresh.bandFacts;
	}
	// The body background is a measured source fact too (a builder paints it, and
	// transparent bands + inter-band margins show it).
	if ( fresh.pageBackground ) {
		merged.pageBackground = fresh.pageBackground;
	}
	// The measured sticky-header behaviour — also a source fact, refreshed on
	// re-analysis (an operator pin on `design.behavior` still drives the classes).
	if ( fresh.stickyHeader ) {
		merged.stickyHeader = fresh.stickyHeader;
	}
	// The header pills' computed paint — a measured source fact like the sticky
	// header. A `--geometry` re-forge refreshes it; `reconcileHeader` re-applies
	// it to the design block that actually ships.
	if ( fresh.chromeActions ) {
		merged.chromeActions = fresh.chromeActions;
	}
	// The animated-effect inventory (142) is a source fact too. Only a draft
	// that MEASURED it replaces the stored one; a `--geometry` run must not wipe
	// a previous `--animations` inventory.
	if ( fresh.animations ) {
		merged.animations = fresh.animations;
	}
	if ( fresh.pageAnimations && Object.keys( fresh.pageAnimations ).length > 0 ) {
		merged.pageAnimations = fresh.pageAnimations;
	}
	if ( fresh.text ) {
		// The content baseline refreshes wholesale: it describes the SOURCE, and
		// a re-analysis is exactly when the source's words may have changed.
		merged.text = fresh.text;
	}
	if ( fresh.colors ) {
		merged.colors = fresh.colors;
	}
	if ( ( existing.collections ?? [] ).length === 0 ) {
		merged.collections = fresh.collections;
	}
	if ( ! existing.frontPage && fresh.frontPage ) {
		merged.frontPage = fresh.frontPage;
	}
	if ( ! existing.forms && fresh.forms ) {
		merged.forms = fresh.forms;
	}
	if ( fresh.tracking ) {
		// Operator decisions survive: enabled flags, the consent block and the
		// delivery/ecommerce choices are never overwritten by a re-analysis.
		merged.tracking = mergeTrackingDraft( existing.tracking, fresh.tracking );
	}
	return merged;
}

/** Render the human-readable discovery summary. */
export function renderReport(report: DiscoveryReport): string {
	const lines: string[] = [];
	lines.push(`${report.name} — ${report.url}`);
	if (report.description) {
		lines.push(`  ${report.description}`);
	}
	if (report.lockedDown) {
		lines.push('  ! wp/v2 is locked down (REST disabled or protected) — no content is reachable.');
		return lines.join('\n');
	}
	lines.push(
		report.woocommerce
			? report.wooPublic
				? '  WooCommerce: wc/v3 public (prices available without credentials)'
				: '  WooCommerce: wc/v3 present but requires consumer keys (prices need WP_WC_CONSUMER_KEY/_SECRET in .env)'
			: '  WooCommerce: not detected'
	);
	for (const plugin of report.seoPlugins) {
		lines.push(`  SEO plugin: ${plugin}`);
	}
	if (report.frontPageSlug) {
		lines.push(`  Front page: /${report.frontPageSlug}/ (static front page → renders at /)`);
	}
	for (const collection of report.collections) {
		lines.push(
			`  ${collection.slug} (${collection.restBase}): ${collection.count} entries${collection.optional ? ' — marked optional' : ''}`
		);
	}
	if (report.junkPages.length > 0) {
		lines.push(`  Excluded junk pages: ${report.junkPages.join(', ')}`);
	}
	return lines.join('\n');
}

function isNotFound(error: unknown): boolean {
	return (
		typeof error === 'object' &&
		error !== null &&
		'code' in error &&
		((error as { code: string }).code === 'wp_not_found')
	);
}

function isAuthError(error: unknown): boolean {
	return (
		typeof error === 'object' &&
		error !== null &&
		'code' in error &&
		((error as { code: string }).code === 'wp_auth_required')
	);
}

function isJunkSlug(slug: string): boolean {
	if (DEFAULT_JUNK_SLUGS.includes(slug)) {
		return true;
	}
	return DEFAULT_JUNK_PREFIXES.some((prefix) => slug.startsWith(prefix));
}
