// SPDX-License-Identifier: MIT
/**
 * @fileoverview The landmark, heading and image-alt gate that runs on EVERY page.
 *
 * The a11y work on eca.directory (2026-11-29) was done with a throwaway script
 * in `tmp/` that inspected seven hand-picked files. That is why the lesson never
 * travelled: the next forged site started from zero, and a page nobody listed
 * was never checked at all. `axe-core` in the e2e suite only ever ran on the
 * home page, with a browser.
 *
 * This pass is the browser-free half: it renders nothing and downloads nothing,
 * so it can run in `verify --minimal` — the blocking CI step — over every HTML
 * file the build emitted. It answers the questions a screen reader asks first:
 * is there one main landmark, does the heading order descend without gaps, is
 * every image described, is every nav named, is the document's language set.
 *
 * Deliberately narrow. It checks STRUCTURE, not colour: contrast needs the
 * rendered surface (see `reference/hand-deploy-and-verification.md` §4), so
 * guessing it here would recreate the 4.10:1 → 1.75:1 regression. And it is
 * advisory by default because the fleet predates the contract — one green
 * cycle per site, then `--strict-a11y` promotes it to a blocker.
 */

// The crawler fetches operator-supplied URLs, so it borrows the forge's SSRF
// guard rather than trusting `--a11y-url`: an audit run must not become an
// internal-network prober.
import { assertSafeHttpUrl } from './ssrf.ts';

/** One page's structural facts, as the screen-reader-first pass sees them. */
export interface A11yPageFacts {
	/** Dist-relative path, normalised: `/about-us/` rather than `/about-us/index.html`. */
	page: string;
	/** The `<html lang>` value, or null when absent. */
	lang: string | null;
	mains: number;
	h1s: number;
	navs: number;
	/** `<nav>` tags with neither `aria-label` nor `aria-labelledby`. */
	unlabeledNavs: number;
	/** Heading descents that skip a level, e.g. `h2→h4`. */
	headingSkips: string[];
	/** A fragment link whose text says "skip" and whose target id exists. */
	skipLink: boolean;
	/** `<img>` tags with no `alt` attribute at all (an empty alt IS described). */
	imagesMissingAlt: number;
	/** A few offending `<img>` tags, for the console line. */
	imagesMissingAltSample: string[];
}

	/** The fleet-wide verdict. */
export interface A11yAuditReport {
	pages: A11yPageFacts[];
	/** Conditions that break the document for assistive tech. */
	errors: string[];
	/** Best-practice gaps; never blocking on their own. */
	warnings: string[];
	summary: {
		pages: number;
		errors: number;
		warnings: number;
		pass: boolean;
		/**
		 * The build is `output: 'server'`, so only PRERENDERED documents were
		 * auditable — the on-demand routes (most of an ECA-shaped site) were
		 * never rendered and therefore never checked. Carried in the report so a
		 * green line can never read as "every page is accessible": Astro 7 stops
		 * prerendering `getStaticPaths` pages in server mode, so a managed site's
		 * HTML on disk is a handful of shells.
		 */
		serverRendered: boolean;
		/** How many of `pages` came from a URL rather than from disk. */
		fromUrls?: number;
		/** URLs that could not be audited. Operational, never an a11y defect. */
		failures?: UrlAuditFailure[];
	};
}

/**
 * Strip the parts of a document that never render, so a scan cannot be fooled
 * by a JSON-LD blob that quotes `<img>`, or by a `<template>` the client fills.
 */
function scannable( html: string ): string {
	return html
		.replace( /<!--[\s\S]*?-->/g, '' )
		.replace( /<script\b[^>]*>[\s\S]*?<\/script>/gi, '' )
		.replace( /<style\b[^>]*>[\s\S]*?<\/style>/gi, '' )
		.replace( /<template\b[^>]*>[\s\S]*?<\/template>/gi, '' );
}

/** `/about-us/index.html` → `/about-us/`; `/index.html` → `/`; `/404.html` → `/404.html`. */
export function normalisePagePath( relPath: string ): string {
	const normalised = relPath.replace( /\\/g, '/' );
	// Only an index file collapses to a directory route. A `404.html` is served
	// at `/404.html`, and appending a slash would invent a route that never exists.
	const isIndex = /index\.html?$/i.test( normalised );
	const withoutIndex = normalised.replace( /index\.html?$/i, '' );
	const rooted = withoutIndex.startsWith( '/' ) ? withoutIndex : `/${ withoutIndex }`;
	if ( ! isIndex ) {
		return rooted;
	}
	return rooted.endsWith( '/' ) ? rooted : `${ rooted }/`;
}

/**
 * Does the tag carry an `alt` ATTRIBUTE at all?
 *
 * A bare `alt` (no `=`) is a PRESENT attribute whose value is the empty string:
 * HTML5 reads `<img alt>` and `<img alt="">` identically, and both are the
 * correct marking for a decorative image. Astro's `<Image>` component serialises
 * an empty `alt` that way (it spreads `alt: ''` through `<img {...attributes}>`),
 * so treating a valueless `alt` as missing flagged every decorative image on a
 * forged site (eca.directory's /select-list/, 2026-11-30) — a false positive,
 * and a gate that cries wolf teaches operators to ignore it.
 *
 * The `\s` guard is what keeps `data-alt=` and `image-alt=` out of the match.
 */
function hasAltAttribute( tag: string ): boolean {
	return /\salt(?=[\s=>/])/i.test( tag );
}

/** Read one built page. Pure: the caller owns the filesystem. */
export function auditPageHtml( relPath: string, html: string ): A11yPageFacts {
	const text = scannable( html );
	const page = normalisePagePath( relPath );

	const htmlTag = /<html\b[^>]*>/i.exec( text )?.[ 0 ] ?? '';
	const langMatch = /\slang\s*=\s*["']?([A-Za-z][A-Za-z0-9-]*)/i.exec( htmlTag );
	const lang = langMatch ? langMatch[ 1 ] : null;

	const mains = ( text.match( /<main\b/gi ) ?? [] ).length;

	const navTags = text.match( /<nav\b[^>]*>/gi ) ?? [];
	const unlabeledNavs = navTags.filter(
		( tag ) => ! /\saria-label\s*=/i.test( tag ) && ! /\saria-labelledby\s*=/i.test( tag )
	).length;

	const levels = [ ...text.matchAll( /<h([1-6])\b/gi ) ].map( ( match ) => Number( match[ 1 ] ) );
	const headingSkips: string[] = [];
	for ( let index = 1; index < levels.length; index += 1 ) {
		if ( levels[ index ] > levels[ index - 1 ] + 1 ) {
			headingSkips.push( `h${ levels[ index - 1 ] }→h${ levels[ index ] }` );
		}
	}
	const h1s = levels.filter( ( level ) => level === 1 ).length;

	const images = text.match( /<img\b[^>]*>/gi ) ?? [];
	const missingAlt = images.filter( ( tag ) => ! hasAltAttribute( tag ) );

	// A skip link only counts when its target is real. A `href="#main"` with no
	// `id="main"` is a dead control, which is worse than no control.
	const skipTargets = [ ...text.matchAll( /<a\b[^>]*href\s*=\s*["']#([^"']+)["'][^>]*>([\s\S]{0,120}?)<\/a>/gi ) ]
		.filter( ( match ) => /\bskip\b/i.test( match[ 2 ].replace( /<[^>]*>/g, ' ' ) ) )
		.map( ( match ) => match[ 1 ] );
	const skipLink = skipTargets.some(
		( target ) => new RegExp( `\\sid\\s*=\\s*["']${ target.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) }["']` ).test( text )
	);

	return {
		page,
		lang,
		mains,
		h1s,
		navs: navTags.length,
		unlabeledNavs,
		headingSkips,
		skipLink,
		imagesMissingAlt: missingAlt.length,
		imagesMissingAltSample: missingAlt.slice( 0, 3 ).map( ( tag ) => tag.slice( 0, 120 ) ),
	};
}

/**
 * Score the whole build.
 *
 * Errors are reserved for conditions that genuinely break navigation for
 * assistive technology. Everything else is a warning, so a fleet site that
 * predates the contract does not start failing another site's deploy.
 */
export function auditA11yPages(
	pages: Array<{ path: string; html: string }>,
	options: { serverRendered?: boolean; fromUrls?: number; failures?: UrlAuditFailure[] } = {}
): A11yAuditReport {
	const facts = pages.map( ( entry ) => auditPageHtml( entry.path, entry.html ) );
	const errors: string[] = [];
	const warnings: string[] = [];

	for ( const page of facts ) {
		if ( page.lang === null ) {
			errors.push( `${ page.page }: the <html> tag has no lang attribute` );
		}
		if ( page.mains !== 1 ) {
			errors.push(
				page.mains === 0
					? `${ page.page }: no <main> landmark`
					: `${ page.page }: ${ page.mains } <main> landmarks — a reader is offered ${ page.mains } "main" regions`
			);
		}
		if ( page.headingSkips.length > 0 ) {
			errors.push( `${ page.page }: heading order skips ${ page.headingSkips.join( ', ' ) }` );
		}
		if ( page.imagesMissingAlt > 0 ) {
			errors.push(
				`${ page.page }: ${ page.imagesMissingAlt } <img> without an alt attribute (use alt="" if decorative)`
			);
		}
		// One unnamed nav is tolerable (it is the only landmark of its type); a
		// second makes them indistinguishable in a landmark list.
		if ( page.unlabeledNavs > 1 || ( page.unlabeledNavs === 1 && page.navs > 1 ) ) {
			errors.push( `${ page.page }: ${ page.unlabeledNavs } of ${ page.navs } <nav> landmarks have no accessible name` );
		}

		if ( ! page.skipLink ) {
			warnings.push( `${ page.page }: no working skip link (WCAG 2.4.1 bypass blocks)` );
		}
		if ( page.h1s === 0 ) {
			warnings.push( `${ page.page }: no <h1>` );
		} else if ( page.h1s > 1 ) {
			warnings.push( `${ page.page }: ${ page.h1s } <h1> elements` );
		}
		if ( page.unlabeledNavs === 1 && page.navs === 1 ) {
			warnings.push( `${ page.page }: the single <nav> has no accessible name` );
		}
	}

	return {
		pages: facts,
		errors,
		warnings,
		summary: {
			pages: facts.length,
			errors: errors.length,
			warnings: warnings.length,
			pass: errors.length === 0,
			serverRendered: options.serverRendered === true,
			fromUrls: options.fromUrls ?? 0,
			failures: options.failures ?? [],
		},
	};
}

// ---------------------------------------------------------------------------
// Rendered pages — auditing what an SSR build actually serves.
//
// A managed site is `output: 'server'`, so almost none of its pages exist on
// disk: Astro 7 stopped prerendering `getStaticPaths` pages in server mode and
// ECA's build holds five shells. The gate above is pure, so the same audit runs
// against fetched HTML — no browser, no Playwright, and therefore usable in the
// blocking CI step.
//
// The crawl rules follow the widely used a11y-CI convention (pa11y-ci and the
// WCAG-EM sampling guidance): a site with more than a handful of routes is
// crawled from its sitemap, the list is CAPPED, and paths that are destructive,
// authenticated or parameterised are excluded — an automated sweep must never
// POST to /logout or enumerate a faceted search (2026-11-30).
// ---------------------------------------------------------------------------

/** A URL that could not be audited, with the reason. Never a gate failure. */
export interface UrlAuditFailure {
	url: string;
	reason: string;
}

/**
 * Path fragments a sitemap crawl must not follow. Deliberately conservative:
 * a false exclusion only reduces coverage and is reported; a false inclusion
 * can sign a visitor out or hammer a faceted endpoint.
 */
export const CRAWL_DENY = [
	'/logout',
	'/log-out',
	'/signout',
	'/sign-out',
	'/wp-login',
	'/wp-admin',
	'/checkout',
	'/cart',
	'/my-account',
	'/preview',
	'/search',
] as const;

/** True when a crawler may request this URL. Explicit URLs bypass this. */
export function isCrawlablePath( url: string ): boolean {
	let parsed: URL;
	try {
		parsed = new URL( url );
	} catch {
		return false;
	}
	if ( parsed.protocol !== 'http:' && parsed.protocol !== 'https:' ) {
		return false;
	}
	// A query string is an unbounded surface: `?page=1…n`, `?filter=…`.
	if ( parsed.search ) {
		return false;
	}
	const path = parsed.pathname.toLowerCase();
	return ! CRAWL_DENY.some( ( fragment ) => path === fragment || path.startsWith( `${ fragment }/` ) );
}

/**
 * The `<loc>` URLs of a sitemap (or sitemap index). Pure.
 *
 * A sitemap INDEX points at other sitemaps; those entries end in `.xml` and are
 * skipped here — pass each child sitemap to this function, or to
 * `--a11y-sitemap`, rather than recursing automatically. That keeps the run
 * bounded and the URL list reproducible.
 */
export function parseSitemapUrls(
	xml: string,
	options: { origin?: string; limit?: number; crawlableOnly?: boolean } = {}
): string[] {
	const origin = options.origin;
	const limit = Number.isFinite( options.limit ) && Number( options.limit ) > 0 ? Number( options.limit ) : 50;
	const crawlableOnly = options.crawlableOnly === true;
	const seen = new Set< string >();
	const urls: string[] = [];

	for ( const match of xml.matchAll( /<loc>\s*([\s\S]*?)\s*<\/loc>/gi ) ) {
		const raw = match[ 1 ]
			.replace( /<!\[CDATA\[|\]\]>/g, '' )
			.replace( /&amp;/g, '&' )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.trim();
		if ( ! raw ) {
			continue;
		}
		let absolute = raw;
		if ( origin ) {
			try {
				absolute = new URL( raw, origin ).toString();
			} catch {
				continue;
			}
		}
		// A child sitemap, not a page.
		if ( /\.xml(\.gz)?$/i.test( new URL( absolute ).pathname ) ) {
			continue;
		}
		if ( crawlableOnly && ! isCrawlablePath( absolute ) ) {
			continue;
		}
		if ( seen.has( absolute ) ) {
			continue;
		}
		seen.add( absolute );
		urls.push( absolute );
		if ( urls.length >= limit ) {
			break;
		}
	}

	return urls;
}

/** What a fetch pass produced. */
export interface FetchAuditResult {
	pages: Array< { path: string; html: string } >;
	failures: UrlAuditFailure[];
}

export interface FetchAuditOptions {
	/** Injectable for tests; defaults to the global `fetch`. */
	fetchImpl?: typeof fetch;
	timeoutMs?: number;
	/** Parallel requests. Keep it small: this signs and hammers a live site. */
	concurrency?: number;
	/** Permit loopback/private hosts (a local reproduction). */
	allowLoopback?: boolean;
	userAgent?: string;
}

/**
 * Fetch each URL and return audit-ready documents.
 *
 * Failures are RETURNED, never thrown: an unreachable URL is an operational
 * problem, not an accessibility defect, and a run that treats a 502 as a broken
 * page teaches people to disable the gate. Each request is:
 *   - validated against the forge's SSRF guard (loopback needs an opt-in),
 *   - timed out,
 *   - required to be `text/html` and `ok`, and
 *   - keyed by its FINAL pathname, so a redirect does not double-report.
 */
export async function fetchAuditPages(
	urls: string[],
	options: FetchAuditOptions = {}
): Promise< FetchAuditResult > {
	const fetchImpl = options.fetchImpl ?? fetch;
	const timeoutMs = Number( options.timeoutMs ?? 15000 );
	const concurrency = Math.max( 1, Math.min( 12, Number( options.concurrency ?? 4 ) ) );
	const userAgent = options.userAgent ?? 'nvoos-forge-a11y/1.0 (+https://nvoos.pro)';

	const unique = [ ...new Set( urls.filter( ( url ) => typeof url === 'string' && url.trim() ) ) ];
	const pages: FetchAuditResult[ 'pages' ] = [];
	const failures: UrlAuditFailure[] = [];

	let cursor = 0;
	const worker = async (): Promise< void > => {
		for ( ; ; ) {
			const index = cursor++;
			if ( index >= unique.length ) {
				return;
			}
			const url = unique[ index ];
			let parsed: URL;
			try {
				parsed = assertSafeHttpUrl( url, { allowLoopback: options.allowLoopback === true } );
			} catch ( error ) {
				failures.push( { url, reason: error instanceof Error ? error.message : String( error ) } );
				continue;
			}
			try {
				const response = await fetchImpl( parsed.toString(), {
					headers: { accept: 'text/html,application/xhtml+xml', 'user-agent': userAgent },
					redirect: 'follow',
					signal: AbortSignal.timeout( timeoutMs ),
				} );
				const type = response.headers.get( 'content-type' ) ?? '';
				if ( ! response.ok ) {
					await response.body?.cancel();
					failures.push( { url, reason: `HTTP ${ response.status }` } );
					continue;
				}
				if ( ! /text\/html|application\/xhtml\+xml/i.test( type ) ) {
					await response.body?.cancel();
					failures.push( { url, reason: `not HTML (${ type || 'no content-type' })` } );
					continue;
				}
				const html = await response.text();
				pages.push( { path: new URL( response.url || parsed.toString() ).pathname || '/', html } );
			} catch ( error ) {
				const name = error instanceof Error && error.name ? error.name : '';
				failures.push( {
					url,
					reason: name === 'TimeoutError' ? `timed out after ${ timeoutMs }ms` : error instanceof Error ? error.message : String( error ),
				} );
			}
		}
	};

	await Promise.all( Array.from( { length: Math.min( concurrency, unique.length ) }, worker ) );
	return { pages, failures };
}
