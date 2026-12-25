// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 — live third-party feeds, profile validation.
 *
 * The forge's content layer is build-time (posts, pages, products). A feed is
 * the opposite: a third-party URL whose content changes faster than a build,
 * so it is read through a generated runtime route (`/api/feed/<name>`) on the
 * managed tier and NEVER enters a content collection.
 *
 * Decisions worth keeping:
 *
 *   NEAREST-TIER RULE      A feed needs a Node process, so a `feeds` block on a
 *                          static profile fails closed at scaffold — a
 *                          half-scaffolded project whose route 404s is worse
 *                          than an error.
 *   NAMED ERRORS           An empty name, a slash in a name, a non-https URL
 *                          or a TTL outside the band is a named error, never a
 *                          silent default. The profile is operator data.
 *   PROJECTION, NOT BODY   `fields` / `topics` / `maxItems` bound what leaves
 *                          the process: the envelope is an allowlist, never the
 *                          raw upstream body.
 *   SSRF BY CONSTRUCTION   The URL is validated with the forge's own
 *                          `assertSafeHttpUrl` at scaffold time; the emitted
 *                          route holds the URL as a constant and re-checks
 *                          `https:` at runtime. A feed target is never a query
 *                          parameter or a header.
 */

import type { ForgeFeed, SiteProfile } from './types.ts';
import { assertSafeHttpUrl } from './ssrf.ts';

/** The resolved feed after defaults + validation. */
export interface ResolvedFeed {
	name: string;
	url: string;
	ttl: number;
	fields?: string[];
	shape: 'envelope' | 'opaque';
	maxItems: number;
	imageHosts?: string[];
	topics?: string[];
	title?: string;
	/**
	 * Envelope keys copied from the upstream body into the route's `meta` block
	 * (the keys the viewer needs that are NOT per-item — the front-pages
	 * `countries`/total). Absent → no `meta` block; the envelope is unchanged.
	 */
	meta?: string[];
	/** `island` (default) or `ssr` (a generated /feeds/<name>/ page). */
	render: 'island' | 'ssr';
	snapshot?: boolean;
}

export const FEED_DEFAULTS = {
	ttl: 300,
	maxItems: 120,
	/** The band a TTL may take: 30 s (a live wire) to 24 h (a slow calendar). */
	ttlMin: 30,
	ttlMax: 86400,
	/** The band `maxItems` may take. */
	maxItemsMin: 1,
	maxItemsMax: 500,
} as const;

/** Route prefix for a feed: `/api/feed/<name>`. */
export const FEED_ROUTE_PREFIX = '/api/feed';

/**
 * Validate + resolve every declared feed. Throws a NAMED error on the first
 * problem, in profile order — the scaffold runs this before any write.
 *
 * `options.allowLoopback` is the CLI-only local-dev exemption
 * (`NVOOS_FORGE_ALLOW_LOOPBACK=1`) that admits a loopback feed URL — the
 * hermetic fixture / `astro dev` case. It never admits a non-loopback private
 * range, and the MCP surface never sets it.
 */
export function normalizeForgeFeeds(
	profile: SiteProfile,
	managed: boolean,
	options: { allowLoopback?: boolean } = {}
): ResolvedFeed[] {
	const raw = profile.feeds;
	if ( ! raw || raw.length === 0 ) {
		return [];
	}
	if ( ! managed ) {
		throw new Error(
			'feeds require deploy.runtime: "managed" — a static build has no runtime to read a live feed (Proposal 223).'
		);
	}
	const seen = new Set< string >();
	return raw.map( ( feed, index ) => resolveFeed( feed, index, seen, options ) );
}

/** Resolve one feed (exported for the unit tests). */
export function resolveFeed(
	feed: ForgeFeed,
	index = 0,
	seen = new Set< string >(),
	options: { allowLoopback?: boolean } = {}
): ResolvedFeed {
	const where = `feeds[${ index }]`;
	const name = ( feed?.name ?? '' ).trim();
	if ( name === '' ) {
		throw new Error( `${ where }.name is required — it is the route slug (/api/feed/<name>).` );
	}
	if ( ! /^[a-z0-9][a-z0-9-]*$/.test( name ) ) {
		throw new Error( `${ where }.name "${ name }" must be lowercase letters, digits or hyphens.` );
	}
	if ( seen.has( name ) ) {
		throw new Error( `${ where }.name "${ name }" is declared twice.` );
	}
	seen.add( name );

	const rawUrl = ( feed?.url ?? '' ).trim();
	if ( rawUrl === '' ) {
		throw new Error( `${ where }.url is required — an absolute https URL (Proposal 223).` );
	}
	let parsed: URL;
	try {
		parsed = assertSafeHttpUrl( rawUrl, { allowLoopback: options.allowLoopback === true } );
	} catch ( error ) {
		throw new Error( `${ where }.url is not a safe feed URL: ${ ( error as Error ).message }` );
	}
	if ( parsed.protocol !== 'https:' && ! ( options.allowLoopback === true && parsed.hostname === '127.0.0.1' ) ) {
		throw new Error( `${ where }.url must be https (got ${ parsed.protocol }) — the route never fetches plaintext.` );
	}

	const ttl = feed?.ttl ?? FEED_DEFAULTS.ttl;
	if ( ! Number.isFinite( ttl ) || ttl < FEED_DEFAULTS.ttlMin || ttl > FEED_DEFAULTS.ttlMax ) {
		throw new Error(
			`${ where }.ttl must be between ${ FEED_DEFAULTS.ttlMin } and ${ FEED_DEFAULTS.ttlMax } seconds (got ${ ttl }).`
		);
	}
	const maxItems = feed?.maxItems ?? FEED_DEFAULTS.maxItems;
	if ( ! Number.isFinite( maxItems ) || maxItems < FEED_DEFAULTS.maxItemsMin || maxItems > FEED_DEFAULTS.maxItemsMax ) {
		throw new Error(
			`${ where }.maxItems must be between ${ FEED_DEFAULTS.maxItemsMin } and ${ FEED_DEFAULTS.maxItemsMax } (got ${ maxItems }).`
		);
	}
	const shape = feed?.shape ?? 'envelope';
	if ( 'envelope' !== shape && 'opaque' !== shape ) {
		throw new Error( `${ where }.shape must be "envelope" or "opaque" (got ${ String( shape ) }).` );
	}
	const imageHosts = ( feed?.imageHosts ?? [] )
		.map( ( host ) => String( host ).trim().toLowerCase() )
		.filter( ( host ) => host !== '' );
	for ( const host of imageHosts ) {
		// A host, not a URL: no scheme, no path. The CSP `img-src` list is a host
		// allowlist and a value with a slash would be silently ignored there.
		if ( /[/:]/.test( host ) ) {
			throw new Error( `${ where }.imageHosts entry "${ host }" must be a hostname (no scheme or path).` );
		}
	}

	const meta = ( feed?.meta ?? [] ).map( ( key ) => String( key ).trim() ).filter( ( key ) => key !== '' );
	for ( const key of meta ) {
		// Envelope keys are a projection allowlist: a plain identifier, never a path.
		if ( ! /^[a-z_][a-z0-9_]*$/i.test( key ) ) {
			throw new Error( `${ where }.meta entry "${ key }" must be a top-level envelope key (letters, digits, underscore).` );
		}
	}

	return {
		name,
		url: rawUrl,
		ttl,
		fields: feed?.fields && feed.fields.length > 0 ? feed.fields.map( String ) : undefined,
		shape,
		maxItems,
		imageHosts: imageHosts.length > 0 ? imageHosts : undefined,
		topics: feed?.topics && feed.topics.length > 0 ? feed.topics.map( String ) : undefined,
		title: feed?.title ? String( feed.title ) : undefined,
		meta: meta.length > 0 ? meta : undefined,
		render: resolveRender( feed?.render ),
		snapshot: feed?.snapshot === true ? true : undefined,
	};
}

function resolveRender( value: unknown ): 'island' | 'ssr' {
	if ( value === undefined || value === '' ) {
		return 'island';
	}
	if ( value === 'island' || value === 'ssr' ) {
		return value;
	}
	throw new Error( `feeds.render must be "island" or "ssr" (got ${ JSON.stringify( value ) }).` );
}

/** The route path a feed is served at. */
export function feedRoutePath( name: string ): string {
	return `${ FEED_ROUTE_PREFIX }/${ name }`;
}

/** Whether any declared feed has a snapshot (drives the zero-state write). */
export function feedsWithSnapshot( feeds: ResolvedFeed[] ): ResolvedFeed[] {
	return feeds.filter( ( feed ) => feed.snapshot === true );
}
