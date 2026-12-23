// SPDX-License-Identifier: MIT
/**
 * @fileoverview The `forge verify --feeds` gate (Proposal 223).
 *
 * Pure over the built HTML + the profile's `feeds` block, so it unit-tests
 * without a build. The contract it enforces is what breaks in the wild: the
 * upstream origin must never appear in built HTML, a rendered feed image must
 * sit on an allowlisted host, the route must carry RFC 5861 cache headers,
 * and a feed must never leak into the sitemap / llms.txt / search index.
 */

import type { ForgeFeed } from './types.ts';

export interface FeedFinding {
	code: string;
	severity: 'fail' | 'warn';
	message: string;
}

export interface AuditFeedsOptions {
	/**
	 * Whether a feed route answers. The CLI supplies a live probe; unit tests
	 * pass a stub. Absent → the route-answers check is SKIPPED (never passed).
	 */
	routeStatus?: ( name: string ) => Promise< number > | number;
	/**
	 * The route's `Cache-Control` header (per feed). Absent → the cache-header
	 * check is SKIPPED (never passed).
	 */
	cacheControl?: ( name: string ) => Promise< string | null > | string | null;
	/** The built sitemap text (feed names must not appear). */
	sitemap?: string;
	/** The built llms.txt text (feed names must not appear). */
	llms?: string;
	/**
	 * Same-brand origins the profile declares as CONTENT LINKS (a utility bar's
	 * "Investor relations", a footer's partner link) — never a feed read path.
	 * The upstream-origin check otherwise flags any page that mentions the feed
	 * origin, and a rebuilt site that keeps the source's brand link would fail
	 * a truthful page. Only origins listed here are exempted.
	 */
	allowedLinkOrigins?: string[];
}

/** The upstream origin of a feed (scheme + host), for the leak check. */
function originOf( url: string ): string | null {
	try {
		const parsed = new URL( url );
		return `${ parsed.protocol }//${ parsed.host }`;
	} catch {
		return null;
	}
}

/** All image hosts referenced by a feed's `imageHosts`. */
function imageHostsOf( feed: ForgeFeed ): string[] {
	return ( feed.imageHosts ?? [] ).map( ( host ) => String( host ).trim().toLowerCase() ).filter( Boolean );
}

/**
 * Audit a built site against its declared feeds.
 *
 * `htmlPages` is one HTML string per built page (the CLI reads dist/**\/*.html).
 */
export async function auditFeeds(
	feeds: ForgeFeed[] | undefined,
	htmlPages: string[],
	options: AuditFeedsOptions = {}
): Promise< FeedFinding[] > {
	const findings: FeedFinding[] = [];
	const list = feeds ?? [];
	if ( list.length === 0 ) {
		return findings;
	}

	// A feed is a runtime read path; a built site with no feed route is inert.
	const allowedLinkOrigins = new Set(
		( options.allowedLinkOrigins ?? [] ).map( ( o ) => o.trim().toLowerCase() ).filter( Boolean )
	);
	for ( const feed of list ) {
		const origin = originOf( feed.url );

		// 1. The upstream origin must never appear in built HTML (a page must
		//    never hotlink the upstream; the route is the only fetch path). An
		//    origin the profile declares as a content link (utility bar, partner
		//    link) is exempt — it is navigation, not a feed read.
		if ( origin && ! allowedLinkOrigins.has( origin.toLowerCase() ) ) {
			for ( const html of htmlPages ) {
				if ( html.includes( origin ) ) {
					findings.push( {
						code: 'no-upstream-origin',
						severity: 'fail',
						message: `the feed origin ${ origin } appears in built HTML — the page must read /api/feed/${ feed.name }, never the upstream.`,
					} );
					break;
				}
			}
		}

		// 2. A rendered feed image must sit on an allowlisted host.
		const allowed = new Set( imageHostsOf( feed ) );
		if ( allowed.size > 0 ) {
			const imgSrc = /<img[^>]+src=["']([^"']+)["']/gi;
			for ( const html of htmlPages ) {
				let match: RegExpExecArray | null;
				while ( ( match = imgSrc.exec( html ) ) !== null ) {
					const src = match[ 1 ];
					// Only check images that look like feed images (the card class
					// is the discriminator; a site's own images are not in scope).
					const card = /<article[^>]*class=["'][^"']*feed-card[^"']*["'][^>]*>[\s\S]*?<\/article>/i.exec( html );
					if ( ! card ) {
						continue;
					}
					if ( card[ 0 ].includes( src ) ) {
						let host = '';
						try {
							host = new URL( src, 'https://example.invalid' ).hostname.toLowerCase();
						} catch {
							host = '';
						}
						if ( host !== '' && host !== 'example.invalid' && ! allowed.has( host ) ) {
							findings.push( {
								code: 'image-hosts',
								severity: 'warn',
								message: `a feed card renders an image from "${ host }", which is not in feeds.${ feed.name }.imageHosts — add the host or the card falls back to text.`,
							} );
						}
					}
					break;
				}
			}
		}

		// 3. The route answers (skipped when no probe is supplied).
		if ( options.routeStatus ) {
			const status = await options.routeStatus( feed.name );
			if ( status === 0 || status >= 400 ) {
				findings.push( {
					code: 'route-answers',
					severity: 'fail',
					message: `/api/feed/${ feed.name } answered ${ status || 'unreachable' } — the declared feed route must answer.`,
				} );
			}
		}

		// 4. The cache header carries the RFC 5861 directives.
		if ( options.cacheControl ) {
			const header = await options.cacheControl( feed.name );
			if ( header === null ) {
				findings.push( {
					code: 'cache-header',
					severity: 'warn',
					message: `/api/feed/${ feed.name } carried no Cache-Control header — expected max-age, stale-while-revalidate and stale-if-error.`,
				} );
			} else {
				const lower = header.toLowerCase();
				for ( const directive of [ 'max-age', 'stale-while-revalidate', 'stale-if-error' ] ) {
					if ( ! lower.includes( directive ) ) {
						findings.push( {
							code: 'cache-header',
							severity: 'warn',
							message: `/api/feed/${ feed.name } Cache-Control lacks ${ directive } (got "${ header }").`,
						} );
					}
				}
			}
		}

		// 5. A feed must not leak into the sitemap / llms.txt / search index.
		for ( const [ label, text ] of [
			[ 'sitemap', options.sitemap ],
			[ 'llms.txt', options.llms ],
		] as const ) {
			if ( text && text.includes( `/api/feed/${ feed.name }` ) ) {
				findings.push( {
					code: 'not-a-collection',
					severity: 'fail',
					message: `the ${ label } lists /api/feed/${ feed.name } — a feed is a runtime read, never a content collection.`,
				} );
			}
		}
	}

	return findings;
}
