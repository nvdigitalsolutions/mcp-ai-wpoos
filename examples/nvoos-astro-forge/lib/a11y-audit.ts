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
	options: { serverRendered?: boolean } = {}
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
		},
	};
}
