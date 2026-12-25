// SPDX-License-Identifier: MIT
/**
 * @fileoverview The design <-> build CLASS-SET DIFF (Proposal 230 §8 last bullet, §9.6).
 *
 * Missing CHROME/overlay elements (a live-refresh pill, a feed-state line, a
 * per-section disclaimer, the recipes dose calculator) are hard to see in a
 * screenshot because they are SMALL. The class names a page emits are the
 * cheap, deterministic fingerprint of those elements: a class the source
 * design renders somewhere and the build never emits anywhere is a named
 * candidate for a missing element.
 *
 * The source is a client-rendered SPA, so its raw SSR HTML carries only a
 * handful of classes — the design markup exists only after hydration. The
 * measurement pass therefore reads the class lists from the RENDERED DOM
 * (Playwright, the same deterministic capture recipe the parity contract
 * uses), and the pure diff is browser-free and unit-tested.
 *
 * ADVISORY by design: a missing class may be a rebuilt equivalent (the build
 * emits `.story-card` where the design emits `.feed-card`) — the diff names
 * the candidates, a human decides. A class the build adds that the source
 * does not have is reported too (extra), but never as a finding.
 */

import { gateContextOptions } from './gate.ts';
import { loadChromium } from './geometry.ts';
import type { StructuralFinding } from './review.ts';

/** One class token with how many elements carry it. */
export interface ClassCount {
	name: string;
	count: number;
}

/** The source-vs-build class-set diff. */
export interface ClassSetDiff {
	/** Distinct class tokens on the source page. */
	sourceCount: number;
	/** Distinct class tokens on the built page. */
	builtCount: number;
	/** Tokens the source renders and the build never emits (most-used first). */
	missing: ClassCount[];
	/** Tokens the build emits that the source never renders (most-used first). */
	extra: ClassCount[];
}

/**
 * Whether a class token is a real class name (not a template artifact).
 *
 * A static-HTML scan sees literal `${cls}` / `cover-image${isArt ? }` tokens
 * when a server-side template was not evaluated; the rendered DOM never does.
 * Both scans share this guard so a static diff is not polluted by them.
 */
export function isRealClassToken( token: string ): boolean {
	if ( ! token ) {
		return false;
	}
	if ( /[\$\{}()?]/.test( token ) ) {
		return false;
	}
	return /^[A-Za-z_][\w-]*$/.test( token );
}

/** Count the class tokens in an HTML string (static scan, no browser). */
export function classTokensFromHtml( html: string ): Map< string, number > {
	const counts = new Map< string, number >();
	for ( const match of html.matchAll( /class\s*=\s*["']([^"']*)["']/gi ) ) {
		for ( const token of match[ 1 ].split( /\s+/ ) ) {
			if ( ! isRealClassToken( token ) ) {
				continue;
			}
			counts.set( token, ( counts.get( token ) ?? 0 ) + 1 );
		}
	}
	return counts;
}

/** Count the class tokens from per-element class lists (the rendered DOM). */
export function classTokensFromLists( lists: string[][] ): Map< string, number > {
	const counts = new Map< string, number >();
	for ( const list of lists ) {
		for ( const token of list ) {
			if ( ! isRealClassToken( token ) ) {
				continue;
			}
			counts.set( token, ( counts.get( token ) ?? 0 ) + 1 );
		}
	}
	return counts;
}

/**
 * Diff two class-token maps: what the source has and the build lacks, and
 * the reverse. `ignore` is an exact-name allowlist (state classes, hashes,
 * build-only utilities the operator has judged equivalent).
 */
export function diffClassSets(
	source: Map< string, number >,
	built: Map< string, number >,
	options: { ignore?: string[] } = {}
): ClassSetDiff {
	const ignore = new Set( options.ignore ?? [] );
	const missing: ClassCount[] = [];
	const extra: ClassCount[] = [];
	for ( const [ name, count ] of source ) {
		if ( ! built.has( name ) && ! ignore.has( name ) ) {
			missing.push( { name, count } );
		}
	}
	for ( const [ name, count ] of built ) {
		if ( ! source.has( name ) && ! ignore.has( name ) ) {
			extra.push( { name, count } );
		}
	}
	missing.sort( ( a, b ) => b.count - a.count || a.name.localeCompare( b.name ) );
	extra.sort( ( a, b ) => b.count - a.count || a.name.localeCompare( b.name ) );
	return { sourceCount: source.size, builtCount: built.size, missing, extra };
}

/**
 * The structural finding(s) for a class-set diff — one advisory line naming
 * the missing design classes (the built-only extras are never a finding).
 * Empty when nothing is missing.
 */
export function classSetFindings( diff: ClassSetDiff, options: { limit?: number } = {} ): StructuralFinding[] {
	if ( diff.missing.length === 0 ) {
		return [];
	}
	const limit = Number( options.limit ?? 20 );
	const names = diff.missing.slice( 0, limit ).map( ( entry ) => entry.name );
	const more = diff.missing.length - names.length;
	return [ {
		kind: 'class-set-missing',
		severity: 'warn',
		note:
			`design class set: ${ diff.missing.length } source class(es) absent from the build — ${ names.join( ', ' ) }` +
			( more > 0 ? ` (+${ more } more)` : '' ),
	} ];
}

/**
 * Read the class lists off a URL’s RENDERED DOM (Playwright, deterministic
 * settle: animations off, fonts ready, every viewport scrolled through so
 * client-rendered bands exist). Returns the token counts, or `undefined` when
 * the page cannot be loaded (never throws for an unreachable source).
 */
export async function measureRenderedClassTokens( options: {
	url: string;
	viewport?: { width: number; height: number };
	timeout?: number;
} ): Promise< Map< string, number > | undefined > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		const size = options.viewport ?? { width: 1440, height: 900 };
		await page.setViewportSize( size );
		try {
			await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		} catch {
			return undefined;
		}
		await page.addStyleTag( {
			content:
				'*,*::before,*::after{animation:none!important;transition:none!important;' +
				'scroll-behavior:auto!important}html{scroll-behavior:auto!important}',
		} );
		await page.evaluate( async () => {
			const doc = document as Document & { fonts?: { ready: Promise< unknown > } };
			if ( doc.fonts ) {
				await doc.fonts.ready;
			}
			const height = document.body.scrollHeight;
			for ( let y = 0; y < height; y += window.innerHeight ) {
				window.scrollTo( 0, y );
				await new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
			}
			window.scrollTo( 0, 0 );
			await new Promise( ( resolve ) => setTimeout( resolve, 120 ) );
		} );
		const lists = await page.evaluate( () => {
			const out: string[][] = [];
			for ( const el of Array.from( document.querySelectorAll( '[class]' ) ) ) {
				out.push( Array.from( el.classList ) );
			}
			return out;
		} );
		return classTokensFromLists( lists ?? [] );
	} finally {
		await browser.close();
	}
}

/** Measure both sides (rendered) and diff their class sets. */
export async function diffRenderedClassSets( options: {
	sourceUrl: string;
	builtUrl: string;
	viewport?: { width: number; height: number };
	timeout?: number;
	ignore?: string[];
} ): Promise< ClassSetDiff | undefined > {
	const source = await measureRenderedClassTokens( { url: options.sourceUrl, viewport: options.viewport, timeout: options.timeout } );
	if ( ! source ) {
		return undefined;
	}
	const built = await measureRenderedClassTokens( { url: options.builtUrl, viewport: options.viewport, timeout: options.timeout } );
	if ( ! built ) {
		return undefined;
	}
	return diffClassSets( source, built, { ignore: options.ignore } );
}

