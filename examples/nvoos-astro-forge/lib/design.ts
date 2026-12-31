// SPDX-License-Identifier: MIT
/**
 * @fileoverview The forge design-import module (Proposal 114 P1/P5).
 *
 * The extraction half of the rebuild pipeline: a deterministic, static,
 * WordPress-mode analyzer that turns a source site's HTML + same-origin CSS
 * into a `ForgeDesign` — palette roles with confidence + an unassigned pool
 * (098's fail-loud discipline), typography, spacing/radii/shadow rhythm,
 * component vocabulary, a concept summary, and the mandatory adaptation
 * brief. Never a clone: no source CSS, markup, copy, or assets are emitted —
 * token data + prose only (098 §3.2 contract).
 *
 * The same heuristics also analyze a BUILT site's CSS bundle, which is what
 * `forge verify` diffs against the stored source design for the
 * language-parity score (114 §3.6). Pure where possible; the fetch step is
 * bounded (homepage + ≤6 same-origin stylesheets) and SSRF-guarded by the
 * caller (assertSafeHttpUrl / isFetchAllowed before this module is reached).
 *
 * Node type-stripping safe: no enums, no namespaces, no parameter properties.
 */

import { Parser, DomHandler } from 'htmlparser2';
import { createRequire } from 'node:module';

import { expandHex, hexToRgb, hslToHex, rgbToHex } from './color.ts';
import { contrastRatio, relativeLuminance } from './contrast.ts';
import { assertSafeHttpUrl } from './ssrf.ts';
import { stripAdminChrome } from './admin-chrome.ts';
import { extractBandsFromHtml } from './bands.ts';
import { extractElementCss } from './element-css.ts';
import type { BandCandidate } from './bands.ts';
import { scopedPaddingOf } from './scoped-css.ts';
import { containerRows, isCardContainer, isContainerNode } from './semantic.ts';
import type { ComparisonRow, ForgeChrome, ForgeChromeAction, ForgeChromeGeometry, ForgeChromeStyle, ForgeDesign, ForgeMark, ForgeMeasuredHeaderAction, ForgeSection, ForgeSectionColumn, ForgeStickyHeader, ParallaxPiece, ResponsiveLength, ScrollBehaviorEntry, ScrollBehaviorPass } from './types.ts';

const nodeRequire = createRequire( import.meta.url );

/** Bounded fetch input: the homepage HTML plus same-origin CSS bodies. */
export interface DesignFetchInput {
	url: string;
	html: string;
	css: string[];
	/**
	 * Keep bands that state no fact.
	 *
	 * The band list is normally filtered to the bands that STATE something — an
	 * empty band is not a design fact. The per-PAGE pass needs every band instead:
	 * it merges facts onto an already-measured section list by id, and a band the
	 * extractor drops can never be matched (eca.directory's about-us keeps 4
	 * bands but the extractor named 2, 2026-11-25).
	 */
	includeBare?: boolean;
	/**
	 * The DESIGN-ORIGIN subset of `css` — theme, uploads (the builder's
	 * generated kit/post sheets), inline `<style>` and core. Plugin sheets are
	 * omitted: a plugin's widget UI is not the site's design language, and one
	 * chat/consent/CMP stylesheet can outvote the whole theme on palette and
	 * type (eca.directory's NV oOS chat sheet turned `text` into
	 * Catppuccin's `#cdd6f4` against an Elementor kit of #747474). Design
	 * facts read this first; `css` stays the full, document-ordered cascade.
	 */
	designCss?: string[];
	/**
	 * The inline `<style>` blocks that can carry design facts. WordPress prints
	 * plugin widget CSS inline with the plugin handle and no URL, so a block
	 * scoped entirely to one component (the NV oOS chat widget paints
	 * `font-family:"star"` and a Catppuccin palette) is excluded here.
	 */
	inlineCss?: string[];
	/** Logo-variant dominant colors by absolute src (the contrast-based
	 * logo assignment, 124 §1) — absent when the assets were not fetched. */
	logoColors?: Record<string, string[]>;
}

export type RoleConfidence = 'high' | 'medium' | 'low';

// -- color helpers -----------------------------------------------------------

const HEX_RE = /#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})\b/gi;
const RGB_RE = /rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*[\d.]+)?\s*\)/gi;
const HSL_RE = /hsla?\(\s*([\d.]+)\s*,\s*([\d.]+)%\s*,\s*([\d.]+)%(?:\s*,\s*[\d.]+)?\s*\)/gi;
const CSS_VAR_RE = /(--[\w-]+)\s*:\s*([^;}]+)/g;
const COLOR_VALUE_RE = /^(?:#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})\b|rgba?\(|hsla?\()/i;

/** CSS custom properties whose names hint at a semantic palette role (098 analyzer parity). */
const VAR_ROLE_HINTS: Record<string, RegExp> = {
	'accent-ink': /(?:accent|primary)[-_]?(?:text|ink)\b|on-(?:accent|primary)/i,
	accent: /(?:^|[-_])(?:accent|primary|brand)(?=$|[-_](?!text|ink|on))|highlight/i,
	surface: /background|surface|bg\b|canvas/i,
	text: /(?<![-_](?:primary|secondary|accent|on|danger|success|warning|info))[-_]text(?:$|[-_])|foreground|content[-_]?text|body[-_]?text|text[-_]?color|(?:^|[-_])ink(?:$|[-_])/i,
	'field.border': /border|stroke|outline/i,
};

/** Elementor global-color names (the common page-builder var surface). */
const ELEMENTOR_ROLE_NAMES: Record<string, string> = {
	primary: 'accent',
	secondary: 'accent-alt',
	text: 'text',
	accent: 'accent',
};

// The stylesheet cap keeps hostile sources from ballooning the analysis, but
// it must be generous enough to reach the theme's CUSTOMIZER file — the
// override sheet that carries the real body/header/footer facts (jayainc's
// `uploads/phlox-pro/custom.css` sat at index 7 and a 6-cap silently dropped
// the site's entire typography/chrome truth). The cumulative byte cap below
// still bounds the total payload.
const MAX_STYLESHEETS = 40;
const MAX_CSS_TOTAL_BYTES = 3 * 1024 * 1024;
const MAX_HTML_BYTES = 2 * 1024 * 1024;
// The per-file cap must hold a full theme sheet (jayainc's main.css is
// ~886KB) — a 512KB cut lands mid-@media block and the dangling brace
// swallows every stylesheet fetched after it.
const MAX_CSS_BYTES = 2 * 1024 * 1024;

/**
 * Stylesheets only an AUTHENTICATED session receives.
 *
 * The gate logs the forge in, and WordPress answers a logged-in page with its
 * own UI assets: the admin toolbar's sheet, dashicons, Elementor's notes
 * module and editor themes, WooCommerce's store-visibility badge CSS. They are
 * not the site's design — harvesting them made eca.directory resolve `text` to
 * Catppuccin's `#cdd6f4` (an admin sheet) on a page whose copy is dark ink on
 * white. An anonymous visitor never receives these, so skipping them cannot
 * change a public-site analysis.
 */
const ADMIN_ONLY_STYLESHEET = /\/(?:admin-bar|dashicons|coming-soon|theme-light|theme-dark)(?:\.min)?\.css$|\/modules\/notes(?:\.min)?\.css$/i;

/**
 * A stylesheet that carries SITE design (as opposed to a plugin's own widget
 * UI): the active theme, the builder's generated sheets under uploads, the
 * core reset, or an inline `<style>` block.
 */
const DESIGN_STYLESHEET = /^\/wp-content\/(?:themes|uploads)\//i;

/** A selector that styles the document or a theme-level landmark. */
const DOCUMENT_SCOPED_SELECTOR =
	/^(?:html|body|:root|\*|h[1-6]\b|p\b|a\b|img\b|ul\b|ol\b|li\b|blockquote\b|table\b|input\b|button\b|select\b|textarea\b|\.site-|\.entry-|\.elementor-kit|\.wp-block-|#content\b|#page\b|#main\b)/i;

/**
 * An inline block that styles ONE widget and nothing else — a plugin's UI
 * theme, never the site's. Its values must not reach the palette or the type
 * pairing (eca.directory: the chat widget contributed `text` #111827 and a
 * `"star"` body face against a kit of #747474 / Inter).
 */
function isComponentScopedCss( cssText: string ): boolean {
	const rules = topLevelRules( cssText ).filter( ( rule ) => rule.selector.trim() && ! rule.selector.trim().startsWith( '@' ) );
	if ( rules.length < 3 ) {
		return false;
	}
	return ! rules.some( ( rule ) => DOCUMENT_SCOPED_SELECTOR.test( rule.selector.trim() ) );
}

// -- logo color extraction (124 §1) -------------------------------------------

/** The site's logo candidate imgs — class/id carries a logo/brand marker
 * (custom-logo, aux-logo-image1/2, brand-*, …), never content images whose
 * FILENAME merely mentions a logo. Deduplicated, bounded. */
export function logoCandidates( html: string ): string[] {
	const srcs: string[] = [];
	for ( const match of html.matchAll( /<img[^>]*>/gi ) ) {
		const src = /src=["']([^"']+)["']/i.exec( match[ 0 ] )?.[ 1 ];
		if ( ! src ) {
			continue;
		}
		const cls = /class=["']([^"']+)["']/i.exec( match[ 0 ] )?.[ 1 ] ?? '';
		const id = /id=["']([^"']+)["']/i.exec( match[ 0 ] )?.[ 1 ] ?? '';
		if ( ! /(?:^|\s)(?:[a-z-]*logo[a-z-]*|brand)(?:\s|$)/i.test( ` ${ cls } ${ id } ` ) ) {
			continue;
		}
		srcs.push( src );
	}
	return [ ...new Set( srcs ) ].slice( 0, 6 );
}

/** Frequency-ranked fill colors of an SVG logo (text parse, no deps). */
export function svgFillsOf( svg: string ): string[] {
	const counts = new Map<string, number>();
	const valueRe = /(?:fill|stop-color)\s*=\s*["']([^"']+)["']/gi;
	for ( const match of svg.matchAll( valueRe ) ) {
		const value = ( match[ 1 ] ?? '' ).trim().toLowerCase();
		if ( value === 'none' || value === 'transparent' || value.startsWith( 'url(' ) ) {
			continue;
		}
		const hex = normalizeColor( value );
		if ( hex && hex !== 'transparent' ) {
			counts.set( hex, ( counts.get( hex ) ?? 0 ) + 1 );
		}
	}
	return [ ...counts.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] ).slice( 0, 4 ).map( ( [ hex ] ) => hex );
}

/** Dominant colors of a raster logo — sharp when resolvable (the forge dev
 * toolchain ships it; the published CLI degrades to the filename heuristic). */
async function rasterLogoColors( bytes: Uint8Array ): Promise<string[] | undefined> {
	let sharp: { default?: unknown } | undefined;
	try {
		sharp = nodeRequire( 'sharp' ) as { default?: unknown } | undefined;
	} catch {
		return undefined;
	}
	const impl = ( ( sharp?.default ?? sharp ) as ( input: Buffer ) => {
		resize: ( w: number, h: number, opts: Record<string, unknown> ) => unknown;
	} );
	if ( typeof impl !== 'function' ) {
		return undefined;
	}
	try {
		const pipeline = impl( Buffer.from( bytes ) ).resize( 24, 24, { fit: 'inside' } ) as {
			ensureAlpha: () => { raw: () => { toBuffer: ( opts: { resolveWithObject: true } ) => Promise<{ data: Buffer; info: { channels: number } }> } };
		};
		const { data } = await pipeline.ensureAlpha().raw().toBuffer( { resolveWithObject: true } );
		const counts = new Map<string, number>();
		for ( let index = 0; index + 3 < data.length; index += 4 ) {
			if ( data[ index + 3 ] < 128 ) {
				continue;
			}
			const key = `${ data[ index ] >> 4 }-${ data[ index + 1 ] >> 4 }-${ data[ index + 2 ] >> 4 }`;
			counts.set( key, ( counts.get( key ) ?? 0 ) + 1 );
		}
		return [ ...counts.entries() ]
			.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
			.slice( 0, 3 )
			.map( ( [ key ] ) => {
				const [ r, g, b ] = key.split( '-' ).map( ( part ) => ( parseInt( part, 10 ) << 4 ) + 8 );
				return rgbToHex( r, g, b );
			} );
	} catch {
		return undefined;
	}
}

/** Filename-hint fallback colors (wht/white/light → white, dark/black →
 * near-black) — exact colors always come from the fetched asset itself. */
export function heuristicLogoColors( src: string ): string[] | undefined {
	const stem = decodeURIComponent( ( src.split( '?' )[ 0 ].split( '/' ).pop() ?? '' ).toLowerCase() ).replace( /\.[a-z0-9]+$/, '' );
	if ( /(?:^|[-_])(?:wht|white|light)(?:[-_]|$)/.test( stem ) ) {
		return [ '#ffffff' ];
	}
	if ( /(?:^|[-_])(?:dark|black)(?:[-_]|$)/.test( stem ) ) {
		return [ '#101010' ];
	}
	return undefined;
}

/** Is this img a site-logo candidate (class/id carries a logo/brand marker)?
 * Content images whose FILENAME merely mentions a logo never qualify. */
export function isLogoImg( node: { attribs?: Record<string, string> } ): boolean {
	if ( ! node.attribs?.src ) {
		return false;
	}
	const cls = node.attribs?.class ?? '';
	const id = node.attribs?.id ?? '';
	return /(?:^|\s)(?:[a-z-]*logo[a-z-]*|brand)(?:\s|$)/i.test( ` ${ cls } ${ id } ` );
}

/** The color stops of a surface (flat → itself; gradients → their stops) —
 * a logo variant must clear EVERY stop (worst-case scoring, 124 §1). */
function surfaceStops( surface: string | undefined ): string[] {
	if ( ! surface ) {
		return [];
	}
	const stops: string[] = [];
	for ( const match of surface.matchAll( HEX_RE ) ) {
		const hex = expandHex( match[ 0 ] ).toLowerCase();
		if ( ! stops.includes( hex ) ) {
			stops.push( hex );
		}
	}
	for ( const match of surface.matchAll( RGB_RE ) ) {
		const hex = rgbToHex( parseInt( match[ 1 ], 10 ), parseInt( match[ 2 ], 10 ), parseInt( match[ 3 ], 10 ) );
		if ( ! stops.includes( hex ) ) {
			stops.push( hex );
		}
	}
	if ( stops.length === 0 ) {
		const flat = normalizeColor( surface );
		if ( flat && flat !== 'transparent' ) {
			stops.push( flat );
		}
	}
	return stops.slice( 0, 4 );
}

/** Worst-case WCAG contrast of a candidate against the surface stops. */
function logoContrastScore( colors: string[], surface: string | undefined ): number | undefined {
	const stops = surfaceStops( surface );
	if ( stops.length === 0 ) {
		return undefined;
	}
	let worst = Infinity;
	for ( const color of colors ) {
		for ( const stop of stops ) {
			const ratio = contrastRatio( color, stop );
			if ( ratio !== undefined ) {
				worst = Math.min( worst, ratio );
			}
		}
	}
	return worst === Infinity ? undefined : worst;
}

/** Pick the best-contrast logo variant for a surface (WCAG 1.4.11 non-text
 * contrast — 3:1 minimum, max wins). Exact colors come from the fetched
 * assets (logoColors, keyed by ABSOLUTE src); the filename heuristic
 * stands in when the asset was not fetched. Ties keep pool order (footer
 * DOM candidates first for footers). Undefined when no variant scores. */
export function pickLogoVariant<T extends { attribs?: Record<string, string> | undefined }>(
	pool: T[],
	surface: string | undefined,
	logoColors: Record<string, string[]> | undefined,
	baseUrl: string
): T | undefined {
	let best: T | undefined;
	let bestScore = -Infinity;
	for ( const candidate of pool ) {
		const src = candidate.attribs?.src;
		if ( ! src ) {
			continue;
		}
		let absolute = src;
		try {
			absolute = new URL( src, baseUrl ).href;
		} catch {
			// Keep the raw src — the lookup falls back to it below.
		}
		const colors = logoColors?.[ absolute ] ?? logoColors?.[ src ] ?? heuristicLogoColors( src );
		if ( ! colors || colors.length === 0 ) {
			continue;
		}
		const score = logoContrastScore( colors, surface );
		if ( score !== undefined && score > bestScore ) {
			best = candidate;
			bestScore = score;
		}
	}
	return best;
}

/** Expand a short hex (#abc → #aabbcc); alpha is dropped. */
function hueOf( hex: string ): number {
	const [ r, g, b ] = hexToRgb( hex ).map( ( channel ) => channel / 255 );
	const max = Math.max( r, g, b );
	const min = Math.min( r, g, b );
	const delta = max - min;
	if ( delta === 0 ) {
		return 0;
	}
	let hue: number;
	if ( max === r ) hue = ( ( g - b ) / delta ) % 6;
	else if ( max === g ) hue = ( b - r ) / delta + 2;
	else hue = ( r - g ) / delta + 4;
	return Math.round( hue * 60 );
}

function saturationOf( hex: string ): number {
	const [ r, g, b ] = hexToRgb( hex ).map( ( channel ) => channel / 255 );
	const max = Math.max( r, g, b );
	const min = Math.min( r, g, b );
	return max === 0 ? 0 : Math.round( ( ( max - min ) / max ) * 100 );
}

/** Perceived lightness 0–100 (the WCAG luminance, scaled). */
export function lightnessOf( hex: string ): number {
	const [ r, g, b ] = hexToRgb( hex ).map( ( c ) => {
		const s = c / 255;
		return s <= 0.04045 ? s / 12.92 : Math.pow( ( s + 0.055 ) / 1.055, 2.4 );
	} );
	return Math.round( ( 0.2126 * r + 0.7152 * g + 0.0722 * b ) * 100 );
}

/** HSL (h 0–360, s 0–100, l 0–100) of a hex colour. */
function hslOf( hex: string ): [ number, number, number ] {
	const [ r, g, b ] = hexToRgb( hex ).map( ( channel ) => channel / 255 );
	const max = Math.max( r, g, b );
	const min = Math.min( r, g, b );
	const l = ( max + min ) / 2;
	if ( max === min ) {
		return [ 0, 0, l * 100 ];
	}
	const d = max - min;
	const s = l > 0.5 ? d / ( 2 - max - min ) : d / ( max + min );
	let h: number;
	if ( max === r ) {
		h = ( g - b ) / d + ( g < b ? 6 : 0 );
	} else if ( max === g ) {
		h = ( b - r ) / d + 2;
	} else {
		h = ( r - g ) / d + 4;
	}
	return [ h * 60, s * 100, l * 100 ];
}

/**
 * Darken a colour by deltaL points of HSL lightness — the Proposal 172 §5
 * Phase 1 accent-hover derivation. Returns a lowercase hex, or undefined
 * when the value is not a parseable colour.
 */
function darkenHex( value: string, deltaL: number ): string | undefined {
	const hex = normalizeColor( value );
	if ( ! hex ) {
		return undefined;
	}
	const [ h, s, l ] = hslOf( hex );
	return hslToHex( h, s, Math.max( 0, l - deltaL ) ).toLowerCase();
}

/** ΔE on hex colors via CIE76 RGB distance, normalized 0–1 (identical → 0). */
export function colorDistance( a: string, b: string ): number {
	const [ r1, g1, b1 ] = hexToRgb( a );
	const [ r2, g2, b2 ] = hexToRgb( b );
	const d = Math.sqrt( ( r1 - r2 ) ** 2 + ( g1 - g2 ) ** 2 + ( b1 - b2 ) ** 2 );
	return Math.min( 1, d / ( Math.sqrt( 3 ) * 255 ) );
}

// -- fetch (bounded, static) -------------------------------------------------

/** Parse the homepage HTML for same-origin stylesheet links (cap enforced). */
export function stylesheetLinks( html: string, baseUrl: string ): string[] {
	const links: string[] = [];
	for ( const match of html.matchAll( /<link[^>]+rel=["']?stylesheet["']?[^>]*>/gi ) ) {
		const href = /href=["']([^"']+)["']/i.exec( match[ 0 ] )?.[ 1 ];
		if ( ! href ) {
			continue;
		}
		try {
			const absolute = new URL( href, baseUrl ).href;
			if ( new URL( absolute ).hostname === new URL( baseUrl ).hostname ) {
				links.push( absolute );
			}
		} catch {
			// Unparseable href — skip.
		}
	}
	return [ ...new Set( links ) ].slice( 0, MAX_STYLESHEETS );
}

/**
 * Fetch the homepage + bounded same-origin stylesheets for a site URL.
 * The caller has already passed the URL through the SSRF guard + registry
 * policy; this function re-asserts the literal-range rejection and enforces
 * size caps so a hostile source cannot balloon the analysis. `allowLoopback`
 * is the CLI-only local-dev opt-in (NVOOS_FORGE_ALLOW_LOOPBACK) — the MCP
 * surface never sets it.
 */
export async function fetchDesignInput(
	url: string,
	fetchImpl: typeof fetch = fetch,
	options: { allowLoopback?: boolean } = {}
): Promise<DesignFetchInput> {
	assertSafeHttpUrl( url, options );
	const base = url.replace( /\/+$/, '' );
	const home = await fetchImpl( base, { redirect: 'follow', signal: AbortSignal.timeout( 20_000 ) } );
	if ( ! home.ok ) {
		throw new Error( `Design fetch failed: ${ home.status } ${ home.statusText } for ${ base }` );
	}
	// The gate analyses a LOGGED-IN page: strip the admin toolbar before any
	// design fact is read from it (the chrome pass read WPCode's "Header (0)"
	// admin link as the site nav — see lib/admin-chrome.ts). The head stays:
	// the favicon/icon stylesheets live there.
	const html = stripAdminChrome( await home.text() ).slice( 0, MAX_HTML_BYTES );
	const css: string[] = [];
	const designCss: string[] = [];
	const inlineCss: string[] = [];
	// Collect stylesheets in DOCUMENT order — inline <style> blocks
	// interleave with the linked sheets at their printed positions (WP
	// prints the inline blocks after the links; an inline 16px nav rule
	// must cascade AFTER the linked 0.875em rule, as the browser sees it).
	let cssTotalBytes = 0;
	const tagRe = /<link[^>]+rel=["']?stylesheet["']?[^>]*>|<style[^>]*>[\s\S]*?<\/style>/gi;
	for ( const match of html.matchAll( tagRe ) ) {
		const tag = match[ 0 ];
		if ( tag.startsWith( '<style' ) ) {
			const body = tag.replace( /^<style[^>]*>|<\/style>$/gi, '' ).slice( 0, MAX_CSS_BYTES );
			css.push( body );
			if ( ! isComponentScopedCss( body ) ) {
				inlineCss.push( body );
			}
			continue;
		}
		if ( cssTotalBytes >= MAX_CSS_TOTAL_BYTES ) {
			continue;
		}
		const href = /href=["']([^"']+)["']/i.exec( tag )?.[ 1 ];
		if ( ! href ) {
			continue;
		}
		let absolute: string;
		try {
			absolute = new URL( href, base ).href;
			if ( new URL( absolute ).hostname !== new URL( base ).hostname ) {
				continue;
			}
			if ( ADMIN_ONLY_STYLESHEET.test( new URL( absolute ).pathname ) ) {
				continue;
			}
		} catch {
			continue;
		}
		try {
			const res = await fetchImpl( absolute, { redirect: 'follow', signal: AbortSignal.timeout( 15_000 ) } );
			if ( res.ok ) {
				const body = ( await res.text() ).slice( 0, MAX_CSS_BYTES );
				css.push( body );
				cssTotalBytes += body.length;
				if ( DESIGN_STYLESHEET.test( new URL( absolute ).pathname ) ) {
					designCss.push( body );
				}
			}
		} catch {
			// A missing stylesheet is never fatal — the remaining signals stand.
		}
	}
	// The logo variant pool (124 §1): fetch each candidate and extract its
	// dominant colors (SVG fills — a text parse; rasters via sharp when
	// available) so the chrome pass can assign variants to surfaces by
	// WCAG 1.4.11 contrast. Bounded, fail-soft — a missing asset never
	// fails the analysis; the filename heuristics stand in.
	const logoColors: Record<string, string[]> = {};
	for ( const src of logoCandidates( html ) ) {
		let absolute: string;
		try {
			absolute = new URL( src, base ).href;
			if ( new URL( absolute ).hostname !== new URL( base ).hostname ) {
				continue;
			}
		} catch {
			continue;
		}
		try {
			const res = await fetchImpl( absolute, { redirect: 'follow', signal: AbortSignal.timeout( 10_000 ) } );
			if ( ! res.ok ) {
				continue;
			}
			const bytes = new Uint8Array( await res.arrayBuffer() );
			if ( bytes.byteLength > 256 * 1024 ) {
				continue;
			}
			const text = new TextDecoder().decode( bytes.slice( 0, 2048 ) );
			const colors = /<svg/i.test( text ) ? svgFillsOf( new TextDecoder().decode( bytes ) ) : await rasterLogoColors( bytes );
			if ( colors && colors.length > 0 ) {
				logoColors[ absolute ] = colors;
			}
		} catch {
			// A missing logo asset is never fatal — the heuristics stand.
		}
	}
	return { url: base, html, css, designCss, inlineCss, logoColors };
}

// -- analysis ----------------------------------------------------------------

/** Deterministic concept summary from the confident roles + type pairing. */
function conceptFor( roles: Record<string, string>, displayFamily?: string, bodyFamily?: string ): string {
	const accent = roles.accent;
	const warmth = accent ? ( hueOf( accent ) > 210 || ( hueOf( accent ) >= 150 && hueOf( accent ) <= 210 ) ? 'cool' : hueOf( accent ) < 60 || hueOf( accent ) >= 300 ? 'warm' : 'neutral' ) : 'neutral';
	const pair = displayFamily && bodyFamily ? `${ displayFamily.toLowerCase() } display / ${ bodyFamily.toLowerCase() } body` : 'single-family type';
	return `${ warmth } accent over light neutrals, ${ pair }, compact spacing rhythm.`;
}

/** Frequency-ranked color map from arbitrary CSS text. */
function colorFrequencies( cssText: string ): Map<string, number> {
	const counts = new Map<string, number>();
	const bump = ( value: string ) => {
		counts.set( value, ( counts.get( value ) ?? 0 ) + 1 );
	};
	for ( const match of cssText.matchAll( HEX_RE ) ) {
		bump( expandHex( match[ 0 ] ).toLowerCase() );
	}
	for ( const match of cssText.matchAll( RGB_RE ) ) {
		bump( rgbToHex( Number( match[ 1 ] ), Number( match[ 2 ] ), Number( match[ 3 ] ) ).toLowerCase() );
	}
	for ( const match of cssText.matchAll( HSL_RE ) ) {
		bump( hslToHex( Number( match[ 1 ] ), Number( match[ 2 ] ), Number( match[ 3 ] ) ).toLowerCase() );
	}
	return counts;
}

/** Ranked font families from CSS (font-family declarations + font-* custom properties — the forge/Elementor typography-token layers). */
function familyFrequencies( cssText: string ): Array<{ family: string; weight: number }> {
	const counts = new Map<string, number>();
	const bump = ( raw: string ) => {
		const first = raw.split( ',' )[ 0 ].trim().replace( /^["']|["']$/g, '' ).toLowerCase();
		// Generic/system families are stack fallbacks, not design choices.
		if ( ! first || GENERIC_FAMILIES.has( first ) || first.startsWith( 'var(' ) || ICON_FAMILY.test( first ) || CODE_FAMILY.test( first ) ) {
			return;
		}
		counts.set( first, ( counts.get( first ) ?? 0 ) + 1 );
	};
	for ( const match of cssText.matchAll( /font-family\s*:\s*([^;}]+)/gi ) ) {
		bump( match[ 1 ] );
	}
	// Font values carried by typography custom properties. Accept the
	// `*-font-family` convention, the Gutenberg `--wp--preset--font-family--*`
	// form, and the template's own `--forge-font` / `--forge-font-display`
	// tokens — but NOT a sibling face token: `--…-font-weight: normal` once put
	// the keyword `normal` into the pairing, and the rebuild then requested a
	// Google family literally named "normal" (eca.directory, 2026-11-23).
	for ( const match of cssText.matchAll( /(--[\w-]*font-family(?:--[\w-]+)?|--[\w-]*font(?:-(?:display|body|ui|accent|mono|heading))?)\s*:\s*([^;}]+)/gi ) ) {
		bump( match[ 2 ] );
	}
	return [ ...counts.entries() ]
		.map( ( [ family, weight ] ) => ( { family, weight } ) )
		.sort( ( a, b ) => b.weight - a.weight );
}

/** Stack fallbacks that never count as the design's type pairing. */
const GENERIC_FAMILIES = new Set( [
	'inherit',
	'initial',
	'unset',
	// Weight/style keywords are not families either — a `font-weight` token
	// read as a family must not become a Google Fonts request.
	'normal',
	'bold',
	'bolder',
	'lighter',
	'italic',
	'oblique',
	'small-caps',
	'ui-monospace',
	'ui-sans-serif',
	'ui-serif',
	'system-ui',
	'-apple-system',
	'sans-serif',
	'serif',
	'monospace',
	'cursive',
	'fantasy',
] );

/**
 * An icon/glyph font is never a typeface.
 *
 * Flatsome ships `fl-icons` (it ranked high enough to become monicarajiv's
 * accent face); Kadence ships the WooCommerce rating font literally named
 * `star` (eca.directory read it as the BODY face, which would have loaded a
 * non-existent Google family and rendered the whole site in the fallback).
 * `^star` is anchored on purpose — a real family such as "Starlight" stays.
 */
const ICON_FAMILY = /(?:^star(?:[-_]|$)|icon|awesome|dashicons|glyph|symbol)/i;

/**
 * A CODE face (a theme's `<code>`/`<pre>` stack) is not a design type
 * pairing — Kadence ships `"Courier 10 Pitch",Courier,monospace`, and it
 * became eca.directory's accent face. Marketing sources rarely pick a
 * monospace accent, and the generic `monospace` keyword is already a
 * `GENERIC_FAMILIES` member.
 */
const CODE_FAMILY =
	/^(?:courier(?: new| 10 pitch)?|monaco|menlo|consolas|andale mono|dejavu sans mono|liberation mono|lucida console|source code pro|fira code|jetbrains mono|inconsolata|sfmono-regular|roboto mono|ibm plex mono)$/i;

/** Sorted numeric values extracted from px declarations (font-size/margin/…). */
function pxValues( cssText: string, patterns: Array<{ pattern: RegExp; pxPerUnit?: number }> ): number[] {
	const values = new Set<number>();
	for ( const { pattern, pxPerUnit } of patterns ) {
		for ( const match of cssText.matchAll( pattern ) ) {
			const raw = parseFloat( match[ 1 ] );
			const value = pxPerUnit ? raw * pxPerUnit : raw;
			if ( Number.isFinite( value ) && value > 0 && value <= 160 ) {
				values.add( Math.round( value * 10 ) / 10 );
			}
		}
	}
	return [ ...values ].sort( ( a, b ) => a - b );
}

// The forge's scale/spacing tokens are custom properties
// (--forge-scale-h1: 40px) — px signals live in the var VALUES, not in
// font-size/margin declarations, so both declaration and token forms count.
// rem/em sizes normalize to px at the 16px root (the industry default) so
// display sizes (jayainc's 4.5rem hero = 72px) enter the scale.
const FONT_SCALE_PATTERNS: Array<{ pattern: RegExp; pxPerUnit?: number }> = [
	{ pattern: /font-size\s*:\s*([\d.]+)px/gi },
	{ pattern: /font-size\s*:\s*([\d.]+)r?em/gi, pxPerUnit: 16 },
	{ pattern: /--[\w-]*scale[\w-]*\s*:\s*([\d.]+)px/gi },
];
const SPACE_PATTERNS: Array<{ pattern: RegExp }> = [
	{ pattern: /(?:margin|padding|gap)\s*(?:-\w+)?\s*:\s*([\d.]+)px/gi },
	{ pattern: /--[\w-]*spac[\w-]*\s*:\s*([\d.]+)px/gi },
];
const RADIUS_PATTERNS: Array<{ pattern: RegExp }> = [ { pattern: /border-radius\s*:\s*([\d.]+)px/gi } ];

/**
 * Trim a step ladder to at most `max` steps while keeping BOTH ends — the
 * small reading sizes AND the display sizes (a naive head-slice drops the
 * hero size, which is the one the design system needs most).
 */
function trimLadder( values: number[], max: number ): number[] {
	if ( values.length <= max ) {
		return values;
	}
	return [ ...values.slice( 0, Math.max( 2, max - 6 ) ), ...values.slice( -6 ) ];
}

// The type-scale bands (117 §5 + jayainc): a dense builder harvest yields
// 50+ font sizes — the ladder must keep a REPRESENTATIVE of each band, not
// a raw bottom/top slice (the 4/6 split dropped the entire reading band:
// body became 64px on a 52-value harvest). Bands, not positions.
const SCALE_BANDS = {
	small: [ 0, 12 ],
	body: [ 13, 20 ],
	card: [ 24, 34 ],
	section: [ 36, 60 ],
	hero: [ 60, 100 ],
} as const;

function bandValues( values: number[], lo: number, hi: number ): number[] {
	return values.filter( ( value ) => value >= lo && value <= hi );
}

/** The first (smallest) value in the band — the body/small reading size. */
function firstInBand( values: number[], lo: number, hi: number ): number | undefined {
	return bandValues( values, lo, hi )[ 0 ];
}

/** The value closest to the band center — the band representative. */
function centerOfBand( values: number[], lo: number, hi: number ): number | undefined {
	const band = bandValues( values, lo, hi );
	if ( band.length === 0 ) {
		return undefined;
	}
	const center = ( lo + hi ) / 2;
	return band.reduce( ( best, value ) => ( Math.abs( value - center ) < Math.abs( best - center ) ? value : best ) );
}

/** The smallest value strictly above `min` and at most `hi` (a step above). */
function nextStep( values: number[], min: number, hi: number ): number | undefined {
	return values.filter( ( value ) => value > min && value <= hi ).sort( ( a, b ) => a - b )[ 0 ];
}

/**
 * Trim the FONT-size ladder band-aware (jayainc: 52 harvested sizes): the
 * first small steps, the body size, a card-title representative, a section-
 * title representative, the hero representative and the largest display
 * value. The token ranking below reads the same bands off this ladder.
 */
function trimScaleLadder( values: number[] ): number[] {
	if ( values.length <= 10 ) {
		return values;
	}
	const picked = new Set<number>();
	for ( const value of bandValues( values, SCALE_BANDS.small[ 0 ], SCALE_BANDS.small[ 1 ] ).slice( 0, 3 ) ) {
		picked.add( value );
	}
	const body = firstInBand( values, SCALE_BANDS.body[ 0 ], SCALE_BANDS.body[ 1 ] );
	if ( body !== undefined ) {
		picked.add( body );
	}
	const card = centerOfBand( values, SCALE_BANDS.card[ 0 ], SCALE_BANDS.card[ 1 ] );
	if ( card !== undefined ) {
		picked.add( card );
	}
	const section = centerOfBand( values, SCALE_BANDS.section[ 0 ], SCALE_BANDS.section[ 1 ] );
	if ( section !== undefined ) {
		picked.add( section );
	}
	const hero = centerOfBand( values, SCALE_BANDS.hero[ 0 ], SCALE_BANDS.hero[ 1 ] );
	if ( hero !== undefined ) {
		picked.add( hero );
	}
	// The largest display value (banner-size) keeps the full range in the
	// parity fingerprint even when it sits above the hero band.
	const largest = values[ values.length - 1 ];
	picked.add( largest );
	return [ ...picked ].sort( ( a, b ) => a - b );
}

// The spacing rhythm bands (jayainc: a 46-value margin/padding harvest).
// Same disease as the type scale: a bottom/top slice kept [0,1,2,3] +
// [101,104,125,130,140,150] — the actual layout rhythm (4-96px) vanished
// and space-4 baked as 104px. Bands, not positions.
const SPACE_BANDS = {
	xs: [ 2, 6 ],
	sm: [ 8, 12 ],
	md: [ 14, 20 ],
	lg: [ 24, 40 ],
	xl: [ 48, 96 ],
} as const;

function trimSpaceLadder( values: number[] ): number[] {
	if ( values.length <= 10 ) {
		return values;
	}
	const picked = new Set<number>();
	const hairline = firstInBand( values, 1, 3 );
	if ( hairline !== undefined ) {
		picked.add( hairline );
	}
	for ( const [ lo, hi ] of Object.values( SPACE_BANDS ) ) {
		const representative = centerOfBand( values, lo, hi );
		if ( representative !== undefined ) {
			picked.add( representative );
		}
	}
	picked.add( values[ values.length - 1 ] );
	return [ ...picked ].sort( ( a, b ) => a - b );
}

/** Elementor's untouched default primaries — when the var role is one of
 * these, the builder was never customized and the theme's own CTA color is
 * the brand's real accent (jayainc: --e-global-color-primary stays #6ec1e4
 * while every button is #fccd0f). */
const DEFAULT_BUILDER_PRIMARIES = new Set( [ '#6ec1e4', '#61ce70', '#4054b2' ] );

/**
 * The dominant button/CTA background color from the CSS — the color the
 * user actually sees on every call-to-action. Neutral/transparent values
 * are skipped; the most frequent saturated CTA color wins.
 */
function dominantCtaColor( cssText: string ): string | undefined {
	const counts = new Map<string, number>();
	for ( const rule of topLevelRules( cssText ) ) {
		const selector = rule.selector;
		if ( ! /button|\.btn\b|cta|aux-call|aux-ac|pricing/i.test( selector ) ) {
			continue;
		}
		const color = rule.body.match( BG_COLOR_RE );
		if ( ! color ) {
			continue;
		}
		const value = normalizeColor( color[ 1 ].trim() );
		if ( ! value || value === 'transparent' ) {
			continue;
		}
		const saturation = saturationOf( value );
		const lightness = lightnessOf( value );
		if ( saturation < 40 || lightness < 25 || lightness > 80 ) {
			continue;
		}
		counts.set( value, ( counts.get( value ) ?? 0 ) + 1 );
	}
	let best: string | undefined;
	let bestCount = 0;
	for ( const [ value, count ] of counts ) {
		if ( count > bestCount ) {
			best = value;
			bestCount = count;
		}
	}
	return best;
}

/** Keep the raw value when normalization would flatten it (gradients, and
 * rgba()/hsla() WITH alpha — e.g. the translucent navy footer bar); normalize
 * flat hex/named/rgb colors so palette math stays comparable. */
function bgForCss( value: string ): string | undefined {
	const trimmed = value.trim();
	if ( trimmed.includes( 'gradient' ) || /^(rgba|hsla)\(\s*[^)]+,\s*[\d.]+\s*\)\s*$/i.test( trimmed ) ) {
		return trimmed;
	}
	return normalizeColor( trimmed );
}

interface ResolvedElementStyle {
	/** The effective background (gradient ALWAYS beats flat color) — the
	 * cascade winner per property, raw where bgForCss keeps it raw. */
	fill?: string;
	/** The anchored `color:` cascade winner (text ink, alpha preserved). */
	ink?: string;
	padding?: string;
	radius?: string;
	weight?: string;
	size?: string;
	transform?: string;
	letterSpacing?: string;
}

interface ResolveElementOptions {
	/** When true, the FILL only considers rules whose selector ENDS on one of
	 * the element's own tokens (the rule styling the element itself, not a
	 * descendant rule that merely mentions it) — the header/footer strips
	 * resolve their own background this way (jayainc's `.site-header-section
	 * .aux-button` gradient must never leak onto the header). */
	terminalFill?: boolean;
}

/**
 * Is a `background-image` gradient a SURFACE or an OVERLAY?
 *
 * Elementor paints every button twice: `background-color: #8764a0` (the real
 * pill) plus `background-image: linear-gradient(0deg, rgba(0,0,0,.35),
 * transparent 75%)` (its hover shade). Treating the gradient as the fill
 * shipped a see-through header pill with a 35%-black veil
 * (eca.directory, 2026-11-23). A gradient is a surface only when every stop is
 * opaque — or when it is a photo, which always paints.
 */
function gradientPaintsSurface( value: string ): boolean {
	if ( /url\(/i.test( value ) ) {
		return true;
	}
	// `transparent` is the giveaway stop in every builder shade overlay.
	if ( /\btransparent\b/i.test( value ) ) {
		return false;
	}
	const stops = value.match( /rgba?\([^)]+\)|#[0-9a-f]{3,8}\b/gi ) ?? [];
	return stops.every( ( stop ) => {
		const rgba = /rgba?\(([^)]+)\)/i.exec( stop );
		if ( rgba ) {
			const parts = rgba[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() ).filter( Boolean );
			return parts.length < 4 || Number( parts[ 3 ] ) >= 0.95;
		}
		const hex = /^#([0-9a-f]{4}|[0-9a-f]{8})$/i.exec( stop );
		if ( hex ) {
			const alpha =
				hex[ 1 ].length === 4
					? parseInt( hex[ 1 ][ 3 ] + hex[ 1 ][ 3 ], 16 ) / 255
					: parseInt( hex[ 1 ].slice( 6, 8 ), 16 ) / 255;
			return alpha >= 0.95;
		}
		return true;
	} );
}

/**
 * The specificity-approximated cascade shared by the CTA harvest and the
 * chrome typography pass: per property, the rule whose selector matches the
 * MOST of the element's tokens wins (`own * 1e6 + context * 1e8 + ruleIndex`,
 * ties by source order). Ancestor-context matches outweigh own matches —
 * scoped rules like `.site-header-section .aux-button` are the element's
 * real rules and must beat the generic `.aux-button`/size-ladder rules. The
 * frequency schemes this replaces let base rules out-vote the real
 * size/pill/ink rules. The FILL prefers an OPAQUE gradient: a gradient
 * background-image is the effective paint over any flat background-color
 * (jayainc's yellow call button; flat hover/outline colors lose). A
 * TRANSLUCENT gradient is an overlay over the colour, so the colour wins —
 * see `gradientPaintsSurface`.
 * Pseudo-state rules (`:hover` etc.) are skipped — the rebuild targets the
 * resting design.
 */
function resolveElementRules( classes: string[], cssText: string, extra: string[] = [], options: ResolveElementOptions = {} ): ResolvedElementStyle {
	const out: ResolvedElementStyle = {};
	const tokens = [ ...classes, ...extra ].filter( Boolean );
	const own = classes.filter( Boolean );
	if ( tokens.length === 0 ) {
		return out;
	}
	interface Best {
		own: boolean;
		spec: number;
		important: boolean;
	}
	// Own-match precedence: a rule matching NONE of the element's own tokens
	// can only ever INHERIT (the header's `.aux-header-light { color: #fff }`
	// feeds the call button nothing — its real ink comes from a rule matching
	// its own classes). Any own-match candidate beats any context-only
	// candidate for the same property. `!important` beats everything except
	// another `!important` (the customizer's white-topbar rule outranks the
	// theme's yellow icon rules exactly as the browser honors it).
	const better = ( own: boolean, spec: number, important: boolean, best: Best | undefined ): boolean => {
		if ( ! best ) {
			return true;
		}
		if ( important && ! best.important ) {
			return true;
		}
		if ( ! important && best.important ) {
			return false;
		}
		if ( own && ! best.own ) {
			return true;
		}
		if ( ! own && best.own ) {
			return false;
		}
		return spec >= best.spec;
	};
	let gradient: string | undefined;
	let gradientBest: Best | undefined;
	let color: string | undefined;
	let colorBest: Best | undefined;
	let ink: string | undefined;
	let inkBest: Best | undefined;
	const specs: Record<Exclude<keyof ResolvedElementStyle, 'fill' | 'ink'>, { value?: string; best?: Best }> = {
		padding: {},
		radius: {},
		weight: {},
		size: {},
		transform: {},
		letterSpacing: {},
	};
	let ruleIndex = 0;
	for ( const rule of topLevelRules( cssText ) ) {
		const selector = rule.selector;
		// Pseudo-states AND state CLASSES skip — the rebuild targets the
		// resting design (jayainc's nav: an !important `.aux-hover` rule
		// would otherwise out-cascade the resting white).
		if ( /:(?:hover|focus|active|visited|disabled)|\b(?:aux-)?hover\b/i.test( selector ) ) {
			ruleIndex++;
			continue;
		}
		const matchCount = tokens.filter( ( token ) => selector.includes( token ) ).length;
		if ( matchCount === 0 ) {
			ruleIndex++;
			continue;
		}
		// A rule scoped to a DIFFERENT Elementor element must not contribute at
		// all. `selector.includes(token)` is per-token, so
		// `.elementor-86 .elementor-element.elementor-element-424e0cff
		//   .elementor-button` “matched” the SIBLING pill through the header
		// class alone and its colour leaked onto both header CTAs
		// (eca.directory: the accent “Try Demo” and the dark “Sign In” both came
		// back #27104a, 2026-11-23). Any `elementor-element-<id>` in the selector
		// that this element does not carry means the rule belongs elsewhere.
		const foreignScope = ( selector.match( /elementor-element-[0-9a-f]{4,}/g ) ?? [] ).some(
			( scope ) => ! tokens.includes( scope )
		);
		if ( foreignScope ) {
			ruleIndex++;
			continue;
		}
		const ownMatches = own.filter( ( token ) => selector.includes( token ) ).length;
		const contextMatches = matchCount - ownMatches;
		const spec = ownMatches * 1000000 + contextMatches * 100000000 + ruleIndex;
		const hasOwn = ownMatches > 0;
		const body = rule.body;
		// Per-declaration !important: the flag belongs to the property, not
		// the whole rule (a rule may pin its background while its color is
		// a normal declaration).
		const imp = ( match: RegExpExecArray | null | undefined | RegExpMatchArray ): boolean => Boolean( match && match[ 2 ] );
		// The terminal rule (selector ENDS on an own token) styles the
		// element itself — the descendant rules below must never supply the
		// element-level FILL. Ink/typography still flow from descendant
		// rules (`.aux-top-header a { color: #fff }` IS the topbar's ink).
		const trimmed = selector.trim();
		const terminal = own.some( ( token ) => trimmed.endsWith( token ) );
		const fillEligible = ! options.terminalFill || terminal;
		if ( fillEligible ) {
			const gradientMatch = body.match( BG_GRADIENT_RE );
			if ( gradientMatch && better( hasOwn, spec, imp( gradientMatch ), gradientBest ) ) {
				gradient = resolveCssVars( gradientMatch[ 1 ].trim(), cssText );
				gradientBest = { own: hasOwn, spec, important: imp( gradientMatch ) };
			}
			const colorMatch = body.match( BG_COLOR_RE );
			if ( colorMatch ) {
				// Resolve a builder var first: Elementor paints a button with
				// `background-color: var( --e-global-color-primary )`, and
				// `normalizeColor` rejects `var(...)`, so the element's own FILL was
				// dropped whenever the theme used its global palette
				// (eca.directory's header pills, 2026-11-23).
				const value = bgForCss( resolveCssVars( colorMatch[ 1 ].trim(), cssText ) );
				// A residual `var(` means the token is not in the harvested CSS (the
				// Elementor kit typography lives in a stylesheet the harvest may not
				// fetch). Emitting it would make the rebuild's declaration invalid —
				// no spec is better than a dead one.
				if ( value && value !== 'transparent' && ! /\bvar\(/i.test( value ) && better( hasOwn, spec, imp( colorMatch ), colorBest ) ) {
					color = value;
					colorBest = { own: hasOwn, spec, important: imp( colorMatch ) };
				}
			}
		}
		const inkMatch = body.match( /(?:^|;)\s*color\s*:\s*([^;!]+)(\s*!\s*important)?/i );
		if ( inkMatch ) {
			// Alpha-preserving: rgba(255,255,255,0.7) stays raw — the 70%
			// translucency IS the source's look (the copyright bar ink).
			const value = bgForCss( resolveCssVars( inkMatch[ 1 ].trim(), cssText ) );
			if ( value && value !== 'transparent' && ! /\bvar\(/i.test( value ) && better( hasOwn, spec, imp( inkMatch ), inkBest ) ) {
				ink = value;
				inkBest = { own: hasOwn, spec, important: imp( inkMatch ) };
			}
		}
		for ( const key of Object.keys( specs ) as Array<keyof typeof specs> ) {
			const regex = PROP_RE[ key ];
			const match = body.match( regex );
			const value = match ? match[ 1 ].trim() : undefined;
			// Same rule as the fill/ink: an unresolved builder var is a dead
			// declaration in the rebuild, not a fact.
			if ( value && ! /\bvar\(/i.test( value ) && better( hasOwn, spec, imp( match ), specs[ key ].best ) ) {
				specs[ key ] = { value, best: { own: hasOwn, spec, important: imp( match ) } };
			}
		}
		ruleIndex++;
	}
	out.fill = gradient && gradientPaintsSurface( gradient ) ? gradient : color ?? gradient;
	if ( ink ) {
		out.ink = ink;
	}
	// Collapse symmetric 4-value paddings (14px 43px 14px 43px → 14px 43px).
	if ( specs.padding.value ) {
		specs.padding.value = specs.padding.value.replace( /^(\S+\s+\S+)\s+\1$/, '$1' );
	}
	for ( const key of Object.keys( specs ) as Array<keyof typeof specs> ) {
		if ( specs[ key ].value ) {
			out[ key ] = specs[ key ].value;
		}
	}
	return out;
}

const PROP_RE: Record<'padding' | 'radius' | 'weight' | 'size' | 'transform' | 'letterSpacing', RegExp> = {
	padding: /(?:^|;)\s*padding\s*:\s*([^;!]+)(\s*!\s*important)?/i,
	radius: /(?:^|;)\s*border-radius\s*:\s*([^;!]+)(\s*!\s*important)?/i,
	weight: /(?:^|;)\s*font-weight\s*:\s*([^;!]+)(\s*!\s*important)?/i,
	size: /(?:^|;)\s*font-size\s*:\s*([^;!]+)(\s*!\s*important)?/i,
	transform: /(?:^|;)\s*text-transform\s*:\s*([^;!]+)(\s*!\s*important)?/i,
	letterSpacing: /(?:^|;)\s*letter-spacing\s*:\s*([^;!]+)(\s*!\s*important)?/i,
};

/** The last body/html-selector rule's declaration for `prop` (cascade-
 * ordered — later rules win). The source's ACTUAL body font/size, as opposed
 * to the banded content scale (jayainc: `body { font-family: Rubik;
 * font-weight: 300 }` while its content widgets run 13px). */
function rootRuleFact( cssText: string, tag: 'body' | 'html', prop: string ): string | undefined {
	let best: string | undefined;
	let bestSpec = -1;
	let ruleIndex = 0;
	// The FIRST selector of a rule list must target the element ITSELF — the
	// bare tag, or the tag with state classes (`body.woocommerce`). A
	// descendant rule is not a body fact: Kadence's
	// `body.woocommerce … .star-rating { font-family:"star" }` is the rating
	// icon font, and accepting it made "star" the site's BODY face
	// (eca.directory, 2026-11-23).
	const ownTarget = new RegExp( `^${ tag }(?:[.#][\\w-]+)*$` );
	const ownHtmlBody = /^html\s+body(?:[.#][\w-]+)*$/;
	for ( const rule of topLevelRules( cssText ) ) {
		const selector = rule.selector.trim().toLowerCase();
		const first = selector.split( ',' )[ 0 ].trim();
		const isTarget = ownTarget.test( first ) || ( tag === 'body' && ownHtmlBody.test( first ) );
		if ( isTarget ) {
			const match = rule.body.match( new RegExp( '(?:^|;)\\s*' + prop + '\\s*:\\s*([^;!]+)', 'i' ) );
			const value = match ? match[ 1 ].trim() : '';
			// A var() reference carries no fact (the rebuilt token layer's
			// `body { font-family: var(--forge-font) }` must not pollute the
			// source analysis — and neither must it when scoring the built).
			if ( value && ! value.startsWith( 'var(' ) && ruleIndex >= bestSpec ) {
				best = value;
				bestSpec = ruleIndex;
			}
		}
		ruleIndex++;
	}
	return best;
}

/** The NAVIGATION rule’s declaration for `prop` — the source’s UI face.
 * Flatsome (and most builders) set the menu link typography on its own
 * selector, so a site can carry a third family that is neither the body
 * nor the heading face: monicarajiv’s menu titles are Montserrat while
 * body copy is Lato and headings Karma, and the two-role harvest saw
 * only Lato + Karma. Without it the rebuilt nav inherits the body face. */
/** Every rule, INCLUDING those nested inside `@media`/`@supports` blocks.
 * `topLevelRules` stops at an at-rule’s opening brace, so a builder that
 * sets its nav typography inside a breakpoint block (Flatsome does) is
 * invisible to a top-level scan — the menu face was never found and the
 * rebuilt nav fell back to the body family. */
function nestedRules( cssText: string, depth = 0 ): Array<{ selector: string; body: string }> {
	const out: Array<{ selector: string; body: string }> = [];
	for ( const rule of topLevelRules( cssText ) ) {
		if ( rule.selector.trim().startsWith( '@' ) && depth < 3 ) {
			out.push( ...nestedRules( rule.body, depth + 1 ) );
		} else {
			out.push( rule );
		}
	}
	return out;
}

function navRuleFact( cssText: string, prop: string ): string | undefined {
	let best: string | undefined;
	let bestSpec = -1;
	let ruleIndex = 0;
	for ( const rule of nestedRules( cssText ) ) {
		const selector = rule.selector.trim().toLowerCase();
		// A MENU rule: `.nav`, `.menu-item`, `.header-top`, `.topbar` — but
		// not a generic `a` rule, which is the body face again.
		const isNav = /\b(nav|menu|topbar|header-top)\b/.test( selector ) && ! /\.nav-(?:shell|toggle|bars)/.test( selector );
		if ( isNav ) {
			const match = rule.body.match( new RegExp( '(?:^|;)\\s*' + prop + '\\s*:\\s*([^;!]+)', 'i' ) );
			const value = match ? match[ 1 ].trim() : '';
			if ( value && ! value.startsWith( 'var(' ) && ruleIndex >= bestSpec ) {
				best = value;
				bestSpec = ruleIndex;
			}
		}
		ruleIndex++;
	}
	return best;
}

function bodyRuleFact( cssText: string, prop: string ): string | undefined {
	return rootRuleFact( cssText, 'body', prop );
}

/** The h1-h6 family rule's declaration for `prop` — the source's heading
 * (display) font (jayainc: `h1, h2, h3, h4, h5, h6 { font-family: Rubik;
 * font-weight: 500 }` in the customizer sheet, cascade-ordered). */
function headingRuleFact( cssText: string, prop: string ): string | undefined {
	let best: string | undefined;
	let bestSpec = -1;
	let ruleIndex = 0;
	for ( const rule of topLevelRules( cssText ) ) {
		const selector = rule.selector.trim().toLowerCase();
		const isHeading = /^h1\b/.test( selector ) && /h2\b/.test( selector ) && /h3\b/.test( selector );
		if ( isHeading ) {
			const match = rule.body.match( new RegExp( '(?:^|;)\\s*' + prop + '\\s*:\\s*([^;!]+)', 'i' ) );
			const value = match ? match[ 1 ].trim() : '';
			if ( value && ! value.startsWith( 'var(' ) && ruleIndex >= bestSpec ) {
				best = value;
				bestSpec = ruleIndex;
			}
		}
		ruleIndex++;
	}
	return best;
}

/**
 * Resolve the source's CHROME font-size as a px fact. The body rule often
 * declares a relative value (`body { font-size: 100% }`) — relative to the
 * html root rule, not to the rebuilt content body (jayainc: 100% of 16px =
 * 16px chrome over a 13px content body).
 */
function chromeSizeFrom( cssText: string ): string | undefined {
	const htmlSize = rootRuleFact( cssText, 'html', 'font-size' );
	const bodySize = rootRuleFact( cssText, 'body', 'font-size' );
	const pxOf = ( value: string | undefined ): number | undefined => {
		const match = /^([\d.]+)px$/i.exec( ( value ?? '' ).trim() );
		return match ? Number( match[ 1 ] ) : undefined;
	};
	if ( bodySize ) {
		const px = pxOf( bodySize );
		if ( px !== undefined ) {
			return `${ px }px`;
		}
		const base = pxOf( htmlSize ) ?? 16;
		const pct = /^([\d.]+)%$/i.exec( bodySize.trim() );
		if ( pct ) {
			return `${ Math.round( ( Number( pct[ 1 ] ) / 100 ) * base ) }px`;
		}
		// `rem` resolves against the html root rule, exactly like the percent and
		// `em` branches. Matched BEFORE them because `1.125rem` ends in "em": the
		// `em` pattern is anchored, so it quietly declined the value and the chain
		// fell through to the element resolution this function exists to avoid
		// (monicarajiv declares `body { font-size: 1.125rem }` — 2026-11-21).
		const rem = /^([\d.]+)rem$/i.exec( bodySize.trim() );
		if ( rem ) {
			return `${ Math.round( Number( rem[ 1 ] ) * base ) }px`;
		}
		const em = /^([\d.]+)em$/i.exec( bodySize.trim() );
		if ( em ) {
			return `${ Math.round( Number( em[ 1 ] ) * base ) }px`;
		}
	}
	const htmlPx = pxOf( htmlSize );
	return htmlPx !== undefined ? `${ htmlPx }px` : undefined;
}

/**
 * The element-based CTA metrics: walk the rendered homepage for ACTUAL
 * button elements (button-ish classes), resolve each one's background,
 * padding and border-radius through the CSS, and return the values
 * covering the most elements. Element coverage beats rule frequency —
 * the source's every button wears `aux-mikado-yellow` (the yellow
 * gradient) while the accent-colored rules outnumber it in the raw CSS
 * (jayainc: rule-frequency picked the cyan accent for buttons).
 */
function dominantCtaFillFromHtml( input: DesignFetchInput ): { fill: string; padding?: string; radius?: string } | undefined {
	const handler = new DomHandler( undefined, {} );
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( input.html );
	parser.end();
	const root = handler.root as unknown as HNodeLike;
	const cssText = input.css.join( '\n' );
	const votes = new Map<string, number>();
	const padVotes = new Map<string, number>();
	const radiusVotes = new Map<string, number>();
	const bump = ( map: Map<string, number>, value: string ): void => {
		map.set( value, ( map.get( value ) ?? 0 ) + 1 );
	};
	const walk = ( node: HNodeLike ): void => {
		if ( node.type === 'tag' && ( node.name === 'a' || node.name === 'button' ) ) {
			const classes = tagClasses( node ).split( /\s+/ ).filter( Boolean );
			if ( ! classes.some( ( cls ) => /button|btn|cta|aux-ac|aux-call|pricing/i.test( cls ) ) ) {
				for ( const child of childNodes( node ) ) {
					walk( child );
				}
				return;
			}
			// The shared cascade resolution (specificity-approximated, gradient
			// fill always beats flat) — the cascade winner per element feeds the
			// votes directly, base-rule noise never reaches them.
			const resolved = resolveElementRules( classes, cssText );
			if ( resolved.fill ) {
				bump( votes, resolved.fill );
			}
			if ( resolved.padding ) {
				bump( padVotes, resolved.padding );
			}
			if ( resolved.radius ) {
				bump( radiusVotes, resolved.radius );
			}
		}
		for ( const child of childNodes( node ) ) {
			walk( child );
		}
	};
	walk( root );
	const top = ( map: Map<string, number> ): string | undefined => {
		let best: string | undefined;
		let bestCount = 0;
		for ( const [ value, count ] of map ) {
			if ( count > bestCount ) {
				best = value;
				bestCount = count;
			}
		}
		return best;
	};
	const fill = top( votes );
	if ( ! fill ) {
		return undefined;
	}
	return { fill, padding: top( padVotes ), radius: top( radiusVotes ) };
}

function componentVocabulary( html: string ): Record<string, number> {
	const vocabulary: Record<string, number> = {};
	const hints: Record<string, RegExp> = {
		header: /\b(?:site-)?header\b/i,
		footer: /\b(?:site-)?footer\b/i,
		button: /\bbtn\b|button/i,
		card: /\bcard\b/i,
		nav: /\bnav(?:bar|igation)?\b/i,
		badge: /\bbadge\b/i,
		form: /\bform\b|contact[-_]?form/i,
		input: /\binput\b|text[-_]?field/i,
		hero: /\bhero\b/i,
		feature: /\bfeature\b|icon[-_]?box/i,
		testimonial: /\btestimonial/i,
		gallery: /\bgallery\b/i,
	};
	const classes = html.match( /class=["']([^"']+)["']/gi ) ?? [];
	const joined = classes.join( ' ' );
	for ( const [ name, regex ] of Object.entries( hints ) ) {
		const matches = joined.match( new RegExp( regex.source, 'gi' ) ) ?? [];
		if ( matches.length > 0 ) {
			vocabulary[ name ] = matches.length;
		}
	}
	return vocabulary;
}

/**
 * Analyze fetched input into a `ForgeDesign` (static, deterministic). Role
 * assignment follows the fail-loud discipline: CSS-var-backed roles earn
 * high confidence, frequency/saturation heuristics medium, and everything
 * else lands in the unassigned pool.
 */
// ---------------------------------------------------------------------------
// Section-background pass (117 §2) — the per-band theming data.
//
// The design-rebuild applies ONE flat theme; real Elementor pages alternate
// dark photo heros, navy bands, and gray/white bands (jayainc's rhythm). The
// section pass recovers that: it walks the RAW rendered homepage for
// top-level Elementor sections (elementor-element-<id>), then pulls each
// id's background-image / background (gradient) / background-color / overlay /
// padding out of the same-origin CSS bodies (Elementor emits them as
// `.elementor-element-<id>` rules, never inline). The scaffold bakes the
// results into sections.generated.ts keyed by id — the classifier carries the
// SAME id on each rebuilt section, so the renderer re-applies the source
// band theming positionally without any markup copying.
// ---------------------------------------------------------------------------

type HNodeLike = {
	type?: string;
	name?: string;
	attribs?: Record< string, string >;
	children?: HNodeLike[];
	/** The containing node (htmlparser2/domhandler sets it). */
	parent?: HNodeLike;
	/** Source offset (htmlparser2 withStartIndices) — position scoping. */
	startIndex?: number;
};

const RULE_RE = /([^{}]+)\{([^{}]*)\}/g;

/**
 * Split CSS into TOP-LEVEL rules (comments and quoted strings inert, parens
 * tracked, nested blocks counted by depth). The flat RULE_RE can desync on
 * `@media`/`@supports` blocks AND on braces inside url(data:…) payloads —
 * both silently swallow the rules that follow them (jayainc: an svg data
 * URI in an early sheet ate every later `body { font-family }` rule and the
 * customizer's navy-header overrides). Media bodies keep their nested text
 * — element-token matching never hits a media selector, so the inner rules
 * stay inert.
 */
function topLevelRules( cssText: string ): Array<{ selector: string; body: string }> {
	const rules: Array<{ selector: string; body: string }> = [];
	let depth = 0;
	let paren = 0;
	let selector = '';
	let body = '';
	let inComment = false;
	let inString: string | undefined;
	for ( let i = 0; i < cssText.length; i++ ) {
		const c = cssText[ i ];
		const next = cssText[ i + 1 ];
		if ( inComment ) {
			if ( c === '*' && next === '/' ) {
				inComment = false;
				i++;
			}
			continue;
		}
		if ( c === '/' && next === '*' ) {
			inComment = true;
			i++;
			continue;
		}
		if ( inString ) {
			// Strings are inert STRUCTURALLY, but their bytes accumulate (the
			// property regexes read them: `font-family: "Rubik"`).
			if ( c === '\\' && next ) {
				if ( depth === 0 ) {
					selector += c + next;
				} else {
					body += c + next;
				}
				i++;
				continue;
			}
			if ( c === inString ) {
				inString = undefined;
			}
		} else if ( paren === 0 && ( c === '"' || c === "'" ) ) {
			// Quotes only open strings OUTSIDE url(...) — unquoted data URIs
			// carry apostrophes that must never start a string (jayainc's svg
			// payloads swallowed every rule after them).
			inString = c;
		} else {
			if ( c === '(' ) {
				paren++;
			}
			if ( c === ')' ) {
				paren = Math.max( 0, paren - 1 );
			}
			// Braces inside parens (url(data:…) payloads) are value bytes,
			// not structure.
			if ( c === '{' && paren === 0 ) {
				if ( depth === 0 ) {
					selector = selector.trim();
					body = '';
					depth = 1;
				} else {
					depth++;
					body += c;
				}
				continue;
			}
			if ( c === '}' && paren === 0 ) {
				depth--;
				if ( depth === 0 ) {
					rules.push( { selector, body } );
					selector = '';
				} else {
					body += c;
				}
				continue;
			}
		}
		if ( depth === 0 ) {
			selector += c;
		} else {
			body += c;
		}
	}
	return rules;
}
const BG_GRADIENT_RE = /background-image\s*:\s*((?:repeating-)?(?:linear|radial|conic)-gradient\([^;]+)(\s*!\s*important)?/i;
const BG_IMAGE_RE = /background-image\s*:\s*url\(["']?([^"')]+)["']?\)/i;
// The image's BOX. Elementor always declares these beside the URL; without them
// the rebuild paints the image at native scale (a dot pattern becomes a
// checkerboard over the whole band).
const BG_SIZE_RE = /background-size\s*:\s*([^;!]+)/i;
const BG_REPEAT_RE = /background-repeat\s*:\s*([^;!]+)/i;
const BG_POSITION_RE = /background-position\s*:\s*([^;!]+)/i;
const BG_COLOR_RE = /background-color\s*:\s*([^;!]+)(\s*!\s*important)?/i;
const PADDING_RE = /padding\s*:\s*([^;!]+)/i;
const SECTION_ID_RE = /elementor-element-([0-9a-f]{4,})/;

/**
 * The element tokens that paint a background PHOTO.
 *
 * A container-mode lane usually paints its picture on a CHILD — an inner
 * `e-con`, or an absolutely-positioned spacer — so the lane's own
 * `elementor-element-<id>` has no rule and a split detector that reads the lane
 * alone sees no media column (eca.directory's about-us hero + "Why … makes a
 * difference", 2026-11-25).
 */
function paintedElementTokens( cssText: string ): Set< string > {
	const out = new Set< string >();
	for ( const rule of topLevelRules( cssText ) ) {
		if ( ! /background(?:-image)?\s*:[^;}]*url\(/i.test( rule.body ) ) {
			continue;
		}
		for ( const token of rule.selector.matchAll( /elementor-element-([0-9a-f]{4,})/gi ) ) {
			out.add( `elementor-element-${ token[ 1 ].toLowerCase() }` );
		}
	}
	return out;
}

/** A band needs at least this many marks before it reads as a logo wall. */
const MARK_STRIP_MIN = 3;

/** Never carry more marks than a wall can render. */
const MARK_STRIP_MAX = 24;

/** A `url(…)` capture → an absolute http(s) src, or undefined. */
function markSrc( value: string | undefined ): string | undefined {
	if ( ! value ) {
		return undefined;
	}
	const url = value.trim().replace( /^['"]|['"]$/g, '' );
	return /^https?:\/\//i.test( url ) ? url : undefined;
}

/**
 * The band's MARK STRIP — a logo wall / partner row (see `ForgeSection.logos`).
 *
 * Collects both `<img>` marks and `background-image` slides. The second form is
 * the one that matters: a builder's image carousel publishes each logo as a
 * `<div style="background-image:url(…)">`, so a classifier reading `<img>` sees
 * nothing, and the inline `style` that carries the URL never survives
 * sanitisation — the fact has to be recorded here, against the RAW source HTML.
 *
 * A band that carries prose is not a mark strip (a services band's copy panel
 * sits beside a photo column), so prose disqualifies the whole band. Fewer than
 * three marks is a lone illustration, not a wall.
 */
function markStripOf( section: HNodeLike ): ForgeMark[] | undefined {
	const marks: ForgeMark[] = [];
	const seen = new Set< string >();
	let prose = false;

	const add = ( src: string | undefined, alt?: string ): void => {
		const url = markSrc( src );
		if ( ! url || seen.has( url ) || marks.length >= MARK_STRIP_MAX ) {
			return;
		}
		seen.add( url );
		marks.push( alt ? { src: url, alt } : { src: url } );
	};

	const visit = ( node: HNodeLike ): void => {
		for ( const child of childNodes( node ) ) {
			if ( child.type !== 'tag' ) {
				continue;
			}
			if ( child.name === 'p' && nodeText( child ).trim() ) {
				prose = true;
				return;
			}
			if ( child.name === 'img' ) {
				add( child.attribs?.src ?? child.attribs?.[ 'data-src' ], child.attribs?.alt );
			}
			const style = child.attribs?.style;
			if ( style ) {
				for ( const match of style.matchAll( /background-image\s*:\s*url\(([^)]+)\)/gi ) ) {
					add( match[ 1 ] );
				}
			}
			visit( child );
		}
	};
	visit( section );

	return prose || marks.length < MARK_STRIP_MIN ? undefined : marks;
}

/** A comparison matrix never carries more of either. */
const COMPARISON_MAX_COLUMNS = 8;
const COMPARISON_MAX_ROWS = 24;

/** Every class token in a subtree (a cell's mark lives on an `<i>`/`<svg>` deep inside). */
function classTokens( node: HNodeLike ): string[] {
	const out: string[] = [];
	const visit = ( current: HNodeLike ): void => {
		if ( current.attribs?.class ) {
			out.push( ...current.attribs.class.split( /\s+/ ).filter( Boolean ) );
		}
		for ( const child of childNodes( current ) ) {
			if ( child.type === 'tag' ) {
				visit( child );
			}
		}
	};
	visit( node );
	return out;
}

/**
 * The band's COMPARISON MATRIX — role columns against feature rows (see
 * `ForgeSection.comparison`).
 *
 * The build-time classifier can NEVER see this: a builder publishes each check
 * and cross as an `<svg>`, and `sanitizeHtml` strips every `<svg>` before
 * classification runs (eca.directory's "Compare User Roles": 52 SVGs raw, 0
 * sanitised). The fact is therefore recorded at ANALYZE time against the raw
 * HTML, and as TEXT (`✓` / `✗`), so nothing downstream depends on an icon font.
 *
 * The structural contract, checked strictly because a false positive invents a
 * table the source does not have:
 *   - a container of ≥3 sibling ROW containers, every row with the SAME ≥3 cells;
 *   - row 0 is the header: an empty first cell, then one text label per column;
 *   - every body row: a text LABEL in cell 0, then icon-only value cells;
 *   - every value cell carries exactly one recognised mark and no text.
 *
 * A cell that carries both text and a mark is not a value cell — that is a
 * feature list with ticks, not a matrix.
 */
export function comparisonOf( section: HNodeLike ): ForgeSection[ 'comparison' ] | undefined {
	const MARK_CHECK = /(?:^|[\s-])(?:check|checkmark|check-circle|circle-check)(?:$|[\s-])/i;
	const MARK_CROSS = /(?:^|[\s-])(?:times|times-circle|circle-xmark|xmark|close|cross)(?:$|[\s-])/i;
	const tagChildren = ( node: HNodeLike ): HNodeLike[] =>
		childNodes( node ).filter( ( child ) => child.type === 'tag' );
	const markOf = ( cell: HNodeLike ): '✓' | '✗' | undefined => {
		if ( nodeText( cell ).trim() ) {
			return undefined;
		}
		const tokens = classTokens( cell ).join( ' ' );
		// A cell carrying BOTH is ambiguous (a minus next to a check) — refuse it.
		const check = MARK_CHECK.test( tokens );
		const cross = MARK_CROSS.test( tokens );
		if ( check === cross ) {
			return undefined;
		}
		return check ? '✓' : '✗';
	};

	let found: ForgeSection[ 'comparison' ] | undefined;
	const visit = ( node: HNodeLike ): void => {
		if ( found ) {
			return;
		}
		const rows = tagChildren( node );
		const width = rows[ 0 ] ? tagChildren( rows[ 0 ] ).length : 0;
		if (
			rows.length >= 3 &&
			rows.length <= COMPARISON_MAX_ROWS + 1 &&
			width >= 3 &&
			width <= COMPARISON_MAX_COLUMNS + 1 &&
			rows.every( ( row ) => tagChildren( row ).length === width )
		) {
			const header = tagChildren( rows[ 0 ] );
			const columns = header.slice( 1 ).map( ( cell ) => nodeText( cell ).trim().replace( /\s+/g, ' ' ) );
			const leadEmpty = nodeText( header[ 0 ] ).trim() === '';
			if ( leadEmpty && columns.every( Boolean ) ) {
				const body: ComparisonRow[] = [];
				let valid = true;
				for ( const row of rows.slice( 1 ) ) {
					const cells = tagChildren( row );
					const label = nodeText( cells[ 0 ] ).trim().replace( /\s+/g, ' ' );
					const values = cells.slice( 1 ).map( markOf );
					if ( ! label || values.some( ( value ) => ! value ) ) {
						valid = false;
						break;
					}
					body.push( { label, values: values as string[] } );
				}
				if ( valid && body.length >= 2 ) {
					const caption = comparisonCaption( section, node );
					found = {
						columns: columns as string[],
						rows: body,
						...( caption ? { caption } : {} ),
						...( hiddenAt( node ).length > 0 ? { hiddenAt: hiddenAt( node ) } : {} ),
					};
					return;
				}
			}
		}
		for ( const child of rows ) {
			visit( child );
		}
	};
	visit( section );
	return found;
}

/**
 * The devices a source container is HIDDEN at.
 *
 * A builder hides whole sub-trees per device (`elementor-hidden-mobile`), and
 * the sanitizer keeps the class while the vendor stylesheet that gave it meaning
 * never ships — so the rebuild rendered content the source hides. eca.directory's
 * "Compare User Roles" matrix is `elementor-hidden-mobile`: the source shows a
 * 3-column table on desktop and NOTHING on a phone, and the rebuild showed a
 * squeezed table at 390px.
 *
 * Only the two ends the template renders are reported. The extra Elementor
 * breakpoints collapse onto them (their `_extra` ranges sit inside the template's
 * tablet/mobile buckets, so hiding at the bucket end over-hides a narrow band —
 * recorded rather than guessed at a range the template cannot express).
 */
function hiddenAt( node: HNodeLike ): Array< 'tablet' | 'mobile' > {
	const classes = ( node.attribs?.class ?? '' ).split( /\s+/ ).filter( Boolean );
	const devices: Array< 'tablet' | 'mobile' > = [];
	if ( classes.includes( 'elementor-hidden-tablet' ) || classes.includes( 'elementor-hidden-tablet_extra' ) ) {
		devices.push( 'tablet' );
	}
	if (
		classes.includes( 'elementor-hidden-mobile' ) ||
		classes.includes( 'elementor-hidden-phone' ) ||
		classes.includes( 'elementor-hidden-mobile_extra' )
	) {
		devices.push( 'mobile' );
	}
	return devices;
}

/**
 * The matrix's own heading, from the container that holds it.
 *
 * A builder puts the label (`Compare User Roles`) in a heading widget beside the
 * grid, so it never reaches the classifier's slots — and without it the rebuilt
 * table has no caption and its label rides the band as loose body copy.
 */
function comparisonCaption( section: HNodeLike, grid: HNodeLike ): string | undefined {
	const headings = ( node: HNodeLike, skip: HNodeLike ): string[] => {
		const out: string[] = [];
		const walk = ( current: HNodeLike ): void => {
			if ( current === skip || out.length > 0 ) {
				return;
			}
			if ( current.type === 'tag' && /^h[1-6]$/i.test( current.name ?? '' ) ) {
				const text = nodeText( current ).trim().replace( /\s+/g, ' ' );
				if ( text && text.length <= 80 ) {
					out.push( text );
				}
				return;
			}
			for ( const child of childNodes( current ) ) {
				if ( child.type === 'tag' ) {
					walk( child );
				}
			}
		};
		walk( node );
		return out;
	};
	// The NEAREST ancestor that carries a heading which is not inside the grid.
	// A builder nests the label in a widget wrapper beside the grid, and the band
	// itself may carry other headings (the phase cards), so distance matters:
	// walking from the band would caption the matrix "Phase 1".
	let node: HNodeLike | undefined = grid.parent ?? undefined;
	for ( let depth = 0; node && depth < 4 && node !== section.parent; depth++, node = node.parent ?? undefined ) {
		const found = headings( node, grid );
		if ( found.length > 0 ) {
			return found[ found.length - 1 ];
		}
	}
	return undefined;
}

/**
 * Resolve `var(--token[, fallback])` against the source's own custom-property
 * declarations. Elementor paints a coloured panel with
 * `background-color: var(--e-global-color-accent)`, which means nothing in the
 * rebuild (the vendor stylesheet never ships) — the literal has to be baked.
 * One level is enough for a builder's global colours; anything still unresolved
 * is left verbatim so the caller can reject it.
 */
function resolveCssVars( value: string, cssText: string ): string {
	if ( ! /var\(/i.test( value ) ) {
		return value;
	}
	return value.replace(
		/var\(\s*(--[a-zA-Z0-9-]+)\s*(?:,\s*([^()]+?))?\s*\)/g,
		( whole: string, name: string, fallback?: string ) => {
			const escaped = name.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
			const declared = new RegExp( `${ escaped }\\s*:\\s*([^;}]+)`, 'i' ).exec( cssText );
			const resolved = declared?.[ 1 ]?.trim();
			if ( resolved && ! /var\(/i.test( resolved ) ) {
				return resolved;
			}
			return fallback ? fallback.trim() : whole;
		}
	);
}

/**
 * The legible foreground for a painted surface (white or near-black).
 *
 * Exported because the geometry pass derives the same fact for sub-pages
 * (see `measureBandFacts`): one ink rule, so the band audit compares like
 * with like.
 */
export function inkForSurface( bg: string ): string {
	const white = contrast( '#ffffff', bg );
	const dark = contrast( '#111111', bg );
	return ( white ?? 0 ) >= ( dark ?? 0 ) ? '#ffffff' : '#111111';
}

/**
 * A column's own painted SURFACE (see `ForgeSectionColumn.bgColor`).
 *
 * Two places carry it, and both must be read:
 *
 *  - the COLUMN itself (an inline `style`, or a rule scoped to its own
 *    `elementor-element-<id>`);
 *  - the WRAPPER one level in — Elementor paints
 *    `.elementor-widget-wrap.elementor-element-populated` and scopes the rule to
 *    THAT element's id (virtuallysrilanka's red and black panels live here, not
 *    on the column).
 *
 * A gradient is a surface too, but it is emitted as the flat `bgColor` the
 * source's own rule declares beside it; the classifier has no gradient channel
 * per column. Undefined when the column paints nothing.
 */
function columnSurfaceOf(
	column: HNodeLike,
	rules: Array<{ selector: string; body: string }>
): { bgColor?: string; bgImage?: string } | undefined {
	const read = ( node: HNodeLike ): { bgColor?: string; bgImage?: string } | undefined => {
		const classes = sectionClasses( node );
		const id = classes.map( ( c ) => SECTION_ID_RE.exec( c ) ).find( Boolean )?.[ 1 ];
		let color = inlineStyle( node, 'background-color', BG_COLOR_RE );
		let image = inlineStyle( node, 'background-image', BG_IMAGE_RE );
		if ( id && ( ! color || ! image ) ) {
			for ( const rule of rules ) {
				if ( ! rule.selector.includes( `elementor-element-${ id }` ) ) {
					continue;
				}
				if ( ! image ) {
					const found = rule.body.match( BG_IMAGE_RE );
					if ( found ) {
						image = found[ 1 ].trim();
					}
				}
				if ( ! color ) {
					const found = rule.body.match( BG_COLOR_RE );
					if ( found ) {
						color = found[ 1 ].trim();
					}
				}
			}
		}
		const surface: { bgColor?: string; bgImage?: string } = {};
		const trimmed = color?.trim();
		if ( trimmed && ! /^(?:transparent|rgba\(\s*0,\s*0,\s*0,\s*0\s*\)|none)$/i.test( trimmed ) ) {
			surface.bgColor = trimmed;
		}
		if ( image ) {
			surface.bgImage = image;
		}
		return Object.keys( surface ).length > 0 ? surface : undefined;
	};

	const own = read( column );
	if ( own ) {
		return own;
	}
	const populated =
		collectNodes( column, ( n ) => n.type === 'tag' && sectionClasses( n ).includes( 'elementor-element-populated' ) )[ 0 ] ??
		collectNodes( column, ( n ) => n.type === 'tag' && sectionClasses( n ).includes( 'elementor-widget-wrap' ) )[ 0 ];
	return populated ? read( populated ) : undefined;
}

/** One top-level column's responsive facts (124 §6) — Elementor's per-device
 * width/order/visibility classes. Undefined when the column carries none. */
function columnFactsOf( node: HNodeLike ): ForgeSectionColumn | undefined {
	const classes = sectionClasses( node );
	const facts: ForgeSectionColumn = {};
	const width = classes.map( ( c ) => /^elementor-col-(\d+)$/.exec( c ) ).find( Boolean );
	if ( width ) {
		facts.width = parseInt( width[ 1 ], 10 );
	}
	const tablet = classes.map( ( c ) => /^elementor-md-(\d+)$/.exec( c ) ).find( Boolean );
	if ( tablet ) {
		facts.widthTablet = parseInt( tablet[ 1 ], 10 );
	}
	const mobile = classes.map( ( c ) => /^elementor-sm-(\d+)$/.exec( c ) ).find( Boolean );
	if ( mobile ) {
		facts.widthMobile = parseInt( mobile[ 1 ], 10 );
	}
	if ( classes.includes( 'elementor-reverse-mobile' ) || classes.includes( 'elementor-reverse-phone' ) ) {
		facts.reverseMobile = true;
	}
	if ( classes.includes( 'elementor-reverse-tablet' ) ) {
		facts.reverseTablet = true;
	}
	if ( classes.includes( 'elementor-hidden-mobile' ) || classes.includes( 'elementor-hidden-phone' ) ) {
		facts.hiddenMobile = true;
	}
	if ( classes.includes( 'elementor-hidden-tablet' ) ) {
		facts.hiddenTablet = true;
	}
	if ( classes.includes( 'elementor-hidden-desktop' ) ) {
		facts.hiddenDesktop = true;
	}
	return Object.keys( facts ).length > 0 ? facts : undefined;
}

/**
 * The LANE facts of a container-mode band.
 *
 * Elementor 4's container model has no `.elementor-column` at all: a row of
 * cards is a group of sibling `e-con` elements, so the legacy read above finds
 * no container and the band records NO lane facts. That silently disabled the
 * whole per-device lane contract (visibility, width overrides) on every
 * container-built site — eca.directory among them.
 *
 * The lane set is the band's biggest card row (a card = a heading plus a list);
 * when nothing is card-shaped the biggest sibling row is still the row the
 * source lays out as lanes. Lanes are returned in DOCUMENT order, which is the
 * order the classifier emits the rebuilt cards in — that is what lets the
 * renderer address lane *i* as the grid's *i*-th child without ever reordering.
 *
 * EXPLICIT ONLY. An implicit `--width` is the desktop split, and applying it as
 * a per-device override squeezes the rebuilt grid (the 3589820 lane drift:
 * 286/954 -> 273/907). A lane set is a fact only when the source STATES a
 * per-device intent: a `elementor-hidden-*` class (still in the DOM) or a
 * media-scoped `--width` on the lane's own `elementor-element-<id>` selector.
 */
function containerLaneFactsOf(
	section: HNodeLike,
	rules: Array<{ selector: string; body: string; media?: string }>
): ForgeSectionColumn[] | undefined {
	type SemanticNode = Parameters< typeof containerRows >[ 0 ];
	const seeds = containerRows( section as unknown as SemanticNode ) as unknown as HNodeLike[][];
	// `containerRows` groups siblings by SHAPE, and a lane carrying a per-device
	// class (`elementor-hidden-mobile`) has a different shape from its peers — so
	// the hidden lane is split out of its own row and the lane set loses exactly
	// the lane the fact is about. Re-group the parent with the responsive
	// vocabulary normalised away. Local on purpose: `containerShape` is shared
	// with the card/comparison readers, and changing it would relayout bands that
	// are already verified byte-identical.
	const normalisedShape = ( node: HNodeLike ): string =>
		sectionClasses( node )
			.filter(
				( token ) =>
					! /^elementor-element-/.test( token ) &&
					! /^elementor-(?:hidden|reverse|col-|md-|sm-|widget-)/.test( token )
			)
			.join( ' ' );
	const rows: HNodeLike[][] = [];
	const seenParents = new Set< HNodeLike >();
	for ( const seed of seeds ) {
		const parent = seed[ 0 ]?.parent;
		if ( ! parent || seenParents.has( parent ) ) {
			rows.push( seed );
			continue;
		}
		seenParents.add( parent );
		const groups = new Map< string, HNodeLike[] >();
		for ( const child of parent.children ?? [] ) {
			if ( child.type !== 'tag' || ! isContainerNode( child as unknown as SemanticNode ) ) {
				continue;
			}
			const shape = normalisedShape( child );
			if ( shape === '' ) {
				continue;
			}
			groups.set( shape, [ ...( groups.get( shape ) ?? [] ), child ] );
		}
		for ( const group of groups.values() ) {
			if ( group.length >= 2 ) {
				rows.push( group );
			}
		}
	}
	const cardRows = rows.filter( ( row ) =>
		row.every( ( node ) => isCardContainer( node as unknown as SemanticNode ) )
	);
	const pool = cardRows.length > 0 ? cardRows : rows;
	const lanes = pool.reduce< HNodeLike[] >( ( best, row ) => ( row.length > best.length ? row : best ), [] );
	if ( lanes.length < 2 ) {
		return undefined;
	}
	const widthAt = ( widths: ReturnType< typeof responsiveLength >, device: 'tablet' | 'mobile' ): number | undefined => {
		const value = widths && typeof widths === 'object' ? widths[ device ] : undefined;
		const match = value ? /^(\d+(?:\.\d+)?)%$/.exec( value.trim() ) : null;
		return match ? parseFloat( match[ 1 ] ) : undefined;
	};
	const facts = lanes.map( ( lane ) => {
		const fact: ForgeSectionColumn = {};
		for ( const device of hiddenAt( lane ) ) {
			if ( device === 'mobile' ) {
				fact.hiddenMobile = true;
			} else {
				fact.hiddenTablet = true;
			}
		}
		const id = sectionClasses( lane )
			.map( ( token ) => SECTION_ID_RE.exec( token ) )
			.find( Boolean )?.[ 1 ];
		if ( id ) {
			// Elementor's container width is a `--width` custom property, re-declared
			// inside the breakpoint's media block (never an inline style).
			const widths = responsiveLength( rules, `elementor-element-${ id }`, '--width' );
			const tablet = widthAt( widths, 'tablet' );
			const mobile = widthAt( widths, 'mobile' );
			if ( tablet !== undefined ) {
				fact.widthTablet = tablet;
			}
			if ( mobile !== undefined ) {
				fact.widthMobile = mobile;
			}
		}
		return fact;
	} );
	if (
		! facts.some(
			( fact ) =>
				fact.hiddenMobile ||
				fact.hiddenTablet ||
				fact.widthTablet !== undefined ||
				fact.widthMobile !== undefined
		)
	) {
		return undefined;
	}
	return facts;
}

/** Elementor's column-gap class → the side padding it adds to the column
 * (the container's inner gutter — `gap-wider` = 30px, the default 10px). */
const ELEMENTOR_COLUMN_GAPS: Record<string, string> = {
	narrow: '5px',
	default: '10px',
	extended: '15px',
	wide: '20px',
	wider: '30px',
};

/** The Elementor boxed-container default when the stylesheets carry no
 * explicit rule (frontend.min.css: `.elementor-section.elementor-section-
 * boxed > .elementor-container { max-width: 1140px }`). */
const ELEMENTOR_BOXED_MEASURE = '1140px';

function childNodes( node: HNodeLike | undefined ): HNodeLike[] {
	return node?.children ?? [];
}

function sectionClasses( node: HNodeLike ): string[] {
	return ( node.attribs?.class ?? '' ).split( /\s+/ ).filter( Boolean );
}

/**
 * The device buckets the template renders — its own breakpoints (1025 desktop,
 * 768 tablet). Elementor scopes a rule to a device RANGE with max-width, so the
 * same property can carry three different values.
 */
type DeviceBucket = 'desktop' | 'tablet' | 'mobile';

/** Map an `@media` condition onto the template's bucket, or undefined if it is
 * outside the ranges the rebuild renders. */
function mediaBucket( media: string ): DeviceBucket | undefined {
	const max = /max-width\s*:\s*(\d+(?:\.\d+)?)px/i.exec( media );
	if ( max ) {
		const width = Number( max[ 1 ] );
		if ( width <= 767 ) {
			return 'mobile';
		}
		if ( width <= 1024 ) {
			return 'tablet';
		}
		return undefined;
	}
	const min = /min-width\s*:\s*(\d+(?:\.\d+)?)px/i.exec( media );
	if ( min ) {
		const width = Number( min[ 1 ] );
		if ( width >= 1025 ) {
			return 'desktop';
		}
		if ( width >= 768 ) {
			return 'tablet';
		}
	}
	return undefined;
}

/**
 * Every rule, flattened with the media condition that guards it. `topLevelRules`
 * keeps a media body as inert nested text (so element-token matching cannot hit
 * a media selector); this recursion is what makes those rules readable.
 */
function rulesInMedia( cssText: string ): Array<{ selector: string; body: string; media?: string }> {
	const out: Array<{ selector: string; body: string; media?: string }> = [];
	for ( const rule of topLevelRules( cssText ) ) {
		const selector = rule.selector.trim();
		if ( ! selector.startsWith( '@media' ) ) {
			out.push( { selector, body: rule.body } );
			continue;
		}
		for ( const inner of topLevelRules( rule.body ) ) {
			out.push( { selector: inner.selector.trim(), body: inner.body, media: selector } );
		}
	}
	return out;
}

/**
 * A property the source scopes per device. Returns a device map ONLY when the
 * scoped declarations actually differ — a single value stays a string, so the
 * common case is unchanged.
 *
 * This is the class of fact the flat "first top-level match wins" read loses: a
 * band declared flush on desktop but pulled on tablet/mobile read as "no pull"
 * (or as whichever single value an operator then pinned by hand).
 */
function responsiveLength(
	rules: Array<{ selector: string; body: string; media?: string }>,
	token: string,
	property: string
): ResponsiveLength | undefined {
	const pattern = new RegExp( `${ property }\\s*:\\s*([^;!]+)`, 'i' );
	const values: Partial< Record< DeviceBucket, string > > = {};
	let sawMedia = false;
	for ( const rule of rules ) {
		if ( ! rule.selector.includes( token ) ) {
			continue;
		}
		const match = pattern.exec( rule.body );
		if ( ! match ) {
			continue;
		}
		const value = match[ 1 ].trim();
		if ( ! value ) {
			continue;
		}
		if ( rule.media ) {
			const bucket = mediaBucket( rule.media );
			if ( ! bucket ) {
				continue;
			}
			sawMedia = true;
			values[ bucket ] = value;
			continue;
		}
		if ( ! values.desktop ) {
			values.desktop = value;
		}
	}
	if ( ! sawMedia ) {
		return undefined;
	}
	const declared = [ values.desktop, values.tablet, values.mobile ].filter( Boolean ) as string[];
	if ( declared.length === 0 ) {
		return undefined;
	}
	// A media rule that merely repeats the desktop value is not a scope.
	// (A scope with no desktop value at all — tablet-only — still is.)
	const repeatsDesktop = values.desktop !== undefined && declared.every( ( value ) => value === values.desktop );
	return repeatsDesktop ? undefined : values;
}

/**
 * A top-level band node: Elementor's legacy `.elementor-top-section` or the
 * current flexbox-container `.e-parent` (≥3.16, the default since 3.19). Both
 * wrap exactly the page's band list; `.elementor-section` / `.e-child` inside
 * them are a band's content.
 */
function isTopLevelBandClasses( classes: string[] ): boolean {
	return classes.includes( 'elementor-top-section' ) || classes.includes( 'e-parent' );
}

function allSectionNodes( node: HNodeLike, out: HNodeLike[], insideChrome = false ): void {
	for ( const child of childNodes( node ) ) {
		const chrome = insideChrome || isChromeContainer( child );
		// TOP-level sections only (124 §6) — inner sections are a column's
		// content, never a band; their elementor-element ids must not leak
		// into the band facts (an inner section's margin is a widget-level
		// spacing fact, not a band pull).
		if ( ! chrome && child.type === 'tag' && isTopLevelBandClasses( sectionClasses( child ) ) ) {
			out.push( child );
		} else {
			allSectionNodes( child, out, chrome );
		}
	}
}

/**
 * A node that belongs to the site CHROME, not the page content.
 *
 * Elementor renders its `header.elementor-location-header` and
 * `footer.elementor-location-footer` templates INTO the homepage, but they are
 * not part of the page's content — the REST `content.rendered` the build uses
 * excludes them. Counting those bands as content bands meant the profile
 * carried 9 bands where the build renders 7, so every POSITIONAL audit (band
 * flow, per-band text, geometry) compared band N against band N+2 and failed
 * wholesale (eca.directory, 2026-11-23: 9/9 bands failed text at 0–2%).
 * `analyzeChrome` owns the chrome; a band inside it is never a content band.
 */
function isChromeContainer( node: HNodeLike ): boolean {
	if ( node.type !== 'tag' ) {
		return false;
	}
	if ( node.name === 'header' || node.name === 'footer' ) {
		return true;
	}
	return sectionClasses( node ).some(
		( name ) => name === 'elementor-location-header' || name === 'elementor-location-footer'
	);
}

function inlineStyle( node: HNodeLike, name: string, regex: RegExp ): string | undefined {
	const style = node.attribs?.style;
	if ( ! style ) {
		return undefined;
	}
	const parts = style.split( ';' ).map( ( part ) => part.trim() ).filter( Boolean );
	for ( const part of parts ) {
		if ( part.toLowerCase().startsWith( name ) ) {
			const match = regex.exec( part );
			if ( match ) {
				return match[ 1 ].trim();
			}
		}
	}
	return undefined;
}

/**
 * Extract the ordered source-section backgrounds from the fetched homepage
 * + stylesheets. Deterministic; an empty html yields an empty list.
 */
/**
 * The COMPARISON MATRIX per section id, from the raw html (see
 * `ForgeSection.comparison`).
 *
 * Kept separate from `analyzeSections` because the band MODEL a profile uses is
 * decided LATER: a builder page whose section pass keeps fewer bands than the
 * vendor-agnostic outline falls back to the outline (eca.directory is exactly
 * that case, `bandSource: outline`), and the outline bands carry no comparison
 * of their own. Recording by ID lets either model pick the fact up.
 */
export function comparisonFactsById( html: string ): Record< string, NonNullable< ForgeSection[ 'comparison' ] > > {
	const out: Record< string, NonNullable< ForgeSection[ 'comparison' ] > > = {};
	if ( ! html.trim() ) {
		return out;
	}
	const handler = new DomHandler( undefined, {} );
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( html );
	parser.end();
	const sections: HNodeLike[] = [];
	allSectionNodes( handler.root as unknown as HNodeLike, sections );
	for ( const section of sections ) {
		const idMatch = sectionClasses( section )
			.map( ( className ) => SECTION_ID_RE.exec( className ) )
			.find( Boolean );
		const id = idMatch?.[ 1 ];
		if ( ! id || out[ id ] ) {
			continue;
		}
		const comparison = comparisonOf( section );
		if ( comparison ) {
			out[ id ] = comparison;
		}
	}
	return out;
}

export function analyzeSections( input: DesignFetchInput ): ForgeSection[] {
	const handler = new DomHandler( undefined, {} );
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( input.html );
	parser.end();

	const sections: HNodeLike[] = [];
	allSectionNodes( handler.root as unknown as HNodeLike, sections );

	const cssText = input.css.join( '\n' );
	// Every rule with the media condition guarding it — the per-section pass
	// below reads top-level rules only, so device-scoped overrides were invisible.
	const scopedRules = rulesInMedia( cssText );
	// Which element tokens paint a photo — see `paintedElementTokens`. Read once
	// per page: the split detector asks per band whether a LANE's subtree paints.
	const paintedBoxes = paintedElementTokens( cssText );
	const facts: ForgeSection[] = [];
	for ( const section of sections ) {
		const classes = sectionClasses( section );
		const idMatch = classes.map( ( c ) => SECTION_ID_RE.exec( c ) ).find( Boolean );
		if ( ! idMatch ) {
			continue;
		}
		const id = idMatch[ 1 ];
		const fact: ForgeSection = { id };
		// The section's own HTML id is the source anchor (#about, #contact…)
		// the chrome nav links to — the renderer re-applies it per section.
		if ( section.attribs?.id ) {
			fact.anchor = section.attribs.id;
		}
		// A nav anchor can sit on an INNER section instead of the band
		// (125 §6 — jayainc's #products lives on the inner section inside
		// the products band): adopt the first descendant id that reads as
		// a nav target (plain lowercase slug, not an internal/auto id).
		if ( ! fact.anchor ) {
			const stack: HNodeLike[] = [ section ];
			let adopted: string | undefined;
			while ( stack.length > 0 && ! adopted ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					const candidate = child.attribs?.id;
					if ( candidate && /^[a-z][a-z0-9-]{1,31}$/.test( candidate ) && ! /^(?:elementor|aux-|df_|nvoos)/.test( candidate ) ) {
						adopted = candidate;
						break;
					}
					stack.push( child );
				}
			}
			if ( adopted ) {
				fact.anchor = adopted;
			}
		}
		// Inline styles (rare for Elementor, but cheap to honor).
		const inlineGradient = inlineStyle( section, 'background-image', BG_GRADIENT_RE );
		if ( inlineGradient ) {
			fact.bgGradient = inlineGradient;
		} else {
			const inlineImage = inlineStyle( section, 'background-image', BG_IMAGE_RE );
			if ( inlineImage ) {
				fact.bgImage = inlineImage;
			}
		}
		const inlineColor = inlineStyle( section, 'background-color', BG_COLOR_RE );
		if ( inlineColor ) {
			fact.bgColor = inlineColor;
		}
		// The box can sit inline too (a hand-built band), so read it before the
		// stylesheet pass and let the pass fill only what is missing.
		fact.bgSize = inlineStyle( section, 'background-size', BG_SIZE_RE );
		fact.bgRepeat = inlineStyle( section, 'background-repeat', BG_REPEAT_RE );
		fact.bgPosition = inlineStyle( section, 'background-position', BG_POSITION_RE );
		// Same-origin CSS rules scoped to this section's id.
		for ( const rule of topLevelRules( cssText ) ) {
			const selector = rule.selector;
			const body = rule.body;
			if ( ! selector.includes( `elementor-element-${ id }` ) ) {
				continue;
			}
			const gradient = body.match( BG_GRADIENT_RE );
			// A photo beats a gradient: Elementor layers decoration gradients on
			// child/overlay selectors of the same id — the section's own photo
			// must never be cleared by one (jayainc's hero).
			if ( gradient && ! fact.bgGradient && ! fact.bgImage ) {
				fact.bgGradient = gradient[ 1 ].trim();
			}
			const image = body.match( BG_IMAGE_RE );
			if ( image && ! fact.bgImage ) {
				fact.bgImage = image[ 1 ].trim();
			}
			// The box rides the SAME rule as the image (Elementor's background layer
			// pseudo-element); a band that declares no box keeps the renderer's
			// default rather than a fabricated value.
			const size = body.match( BG_SIZE_RE );
			if ( size && ! fact.bgSize ) {
				fact.bgSize = size[ 1 ].trim();
			}
			const repeat = body.match( BG_REPEAT_RE );
			if ( repeat && ! fact.bgRepeat ) {
				fact.bgRepeat = repeat[ 1 ].trim();
			}
			const position = body.match( BG_POSITION_RE );
			if ( position && ! fact.bgPosition ) {
				fact.bgPosition = position[ 1 ].trim();
			}
			// The LAYER. Elementor fades a band image through `--overlay-opacity` on
			// the element and may blend the `::before` layer over the band colour.
			// Without both, the image paints at full strength over the copy.
			const layerOpacity = body.match( /--overlay-opacity\s*:\s*([\d.]+)/i );
			if ( layerOpacity && fact.bgLayerOpacity === undefined ) {
				const value = parseFloat( layerOpacity[ 1 ] );
				if ( Number.isFinite( value ) && value >= 0 && value < 1 ) {
					fact.bgLayerOpacity = value;
				}
			}
			const blend = selector.includes( '::before' ) ? body.match( /mix-blend-mode\s*:\s*([a-z-]+)/i ) : null;
			if ( blend && ! fact.bgBlendMode ) {
				fact.bgBlendMode = blend[ 1 ].trim();
			}
			const color = body.match( BG_COLOR_RE );
			// The overlay rule's color belongs to the overlay layer — it must
			// never become the band's own background color.
			if ( selector.includes( 'background-overlay' ) ) {
				if ( color && ! fact.overlay ) {
					fact.overlay = color[ 1 ].trim();
				}
			} else if ( color && ! fact.bgColor ) {
				// Elementor names its palette through a global var; the rebuild never
				// ships that stylesheet, so an unresolved token is not a fact. The
				// stats band's dark purple is exactly this case.
				const resolved = resolveCssVars( color[ 1 ].trim(), cssText );
				if ( /^(?:#[0-9a-f]{3,8}|rgba?|hsla?)/i.test( resolved ) ) {
					fact.bgColor = resolved;
				}
			}
			const padding = body.match( PADDING_RE );
			if ( padding && ! fact.padding ) {
				fact.padding = padding[ 1 ].trim();
			}
			// Section-level pull/overlap facts (124 §4): negative margins are
			// the source pulling a band up/down over its neighbor; z-index
			// is the stacking cue that makes the overlap render.
			const marginTop = body.match( /margin-top\s*:\s*([^;!]+)/i );
			if ( marginTop && ! fact.marginTop ) {
				const value = marginTop[ 1 ].trim();
				if ( value && ! /^0(?:px|%|em|rem)?$/.test( value ) ) {
					fact.marginTop = value;
				}
			}
			const marginBottom = body.match( /margin-bottom\s*:\s*([^;!]+)/i );
			if ( marginBottom && ! fact.marginBottom ) {
				const value = marginBottom[ 1 ].trim();
				if ( value && ! /^0(?:px|%|em|rem)?$/.test( value ) ) {
					fact.marginBottom = value;
				}
			}
			const zIndex = body.match( /z-index\s*:\s*([^;!]+)/i );
			if ( zIndex && ! fact.zIndex ) {
				fact.zIndex = zIndex[ 1 ].trim();
			}
		}
		// Device-scoped pulls (Elementor's responsive cascade): a band can be
		// flush on desktop and pulled on tablet/mobile. Capture the map instead
		// of one value — the flat read above cannot see inside `@media`.
		const scopedToken = `elementor-element-${ id }`;
		const scopedMarginTop = responsiveLength( scopedRules, scopedToken, 'margin-top' );
		if ( scopedMarginTop ) {
			fact.marginTop = scopedMarginTop;
		}
		const scopedMarginBottom = responsiveLength( scopedRules, scopedToken, 'margin-bottom' );
		if ( scopedMarginBottom ) {
			fact.marginBottom = scopedMarginBottom;
		}
		// The top-level column responsive facts (124 §6) — the container's
		// DIRECT column children (inner-section columns nest deeper and are
		// not this band's grid). Widths + per-device order/visibility are
		// the rebuild's relayout input across device types.
		const container = childNodes( section ).find(
			( child ) => child.type === 'tag' && sectionClasses( child ).includes( 'elementor-container' )
		);
		if ( container ) {
			// Parsed once per band for the per-column surface read (a column panel
			// is measured against the same stylesheet the band facts came from).
			const columnRules = topLevelRules( cssText );
			const columns = childNodes( container )
				.filter( ( child ) => child.type === 'tag' && sectionClasses( child ).includes( 'elementor-column' ) )
				.map( ( column ) => {
					const facts = columnFactsOf( column ) ?? {};
					const surface = columnSurfaceOf( column, columnRules );
					if ( ! surface ) {
						return facts;
					}
					// Bake the literal: `var(--e-global-color-accent)` names a stylesheet
					// the rebuild never ships. An UNRESOLVABLE token is not a fact — drop it
					// rather than emit CSS the rebuild cannot evaluate.
					if ( surface.bgColor ) {
						const resolved = resolveCssVars( surface.bgColor, cssText );
						if ( /^(?:#[0-9a-f]{3,8}|rgba?|hsla?)/i.test( resolved ) ) {
							surface.bgColor = resolved;
						} else {
							delete surface.bgColor;
						}
					}
					return Object.keys( surface ).length > 0 ? { ...facts, ...surface } : facts;
				} )
				// A column with no width fact and no surface is not a fact at all.
				.filter( ( column ) => Object.keys( column ).length > 0 );
			if ( columns.length >= 2 || columns.some( ( column ) => column.widthTablet || column.widthMobile || column.reverseMobile || column.reverseTablet || column.hiddenMobile || column.hiddenTablet || column.hiddenDesktop ) ) {
				fact.columns = columns;
				// Exactly ONE coloured column and no photo column = the source sets the
				// band's content on a single slab (virtuallysrilanka's "How it Works":
				// four icon items on a #dd3333 panel). Baked to a literal — the source's
				// own `var(--e-global-color-accent)` names a stylesheet the rebuild
				// never ships. Two or more DIFFERENT surfaces are per-column panels,
				// which the flat rebuilt markup cannot address; left to the geometry
				// pass rather than painted wrongly.
				const panelColumns = columns.filter( ( column ) => column.bgColor );
				const photoColumns = columns.filter( ( column ) => column.bgImage );
				if ( panelColumns.length === 1 && photoColumns.length === 0 ) {
					const bg = resolveCssVars( panelColumns[ 0 ].bgColor as string, cssText );
					if ( /^(?:#[0-9a-f]{3,8}|rgba?|hsla?)/i.test( bg ) ) {
						fact.panel = { bg, ink: inkForSurface( bg ) };
					}
				}
			}
		}
		// Container-mode bands (`e-con`) have no `.elementor-container`, so the
		// legacy read above sees nothing and the per-device contract goes dark.
		// Their lanes are the sibling `e-con` row (see `containerLaneFactsOf`).
		if ( ! fact.columns ) {
			const lanes = containerLaneFactsOf( section, scopedRules );
			if ( lanes ) {
				fact.columns = lanes;
			}
		}
		// A band whose colour is declared through Elementor's global palette
		// (`background-color: var(--e-global-color-secondary)`) can sit inside a
		// block the top-level rule scan drops — the token still resolves, so read
		// it from the raw sheet as a last resort. Without the colour the band's ink
		// assumes a surface that is never painted (white text on white, 2026-11-25).
		if ( ! fact.bgColor ) {
			const fallback = new RegExp(
				`elementor-element-${ id }[^{}]*\\{[^{}]*background-color\\s*:\\s*([^;}]+)`,
				'i'
			).exec( cssText );
			if ( fallback ) {
				const resolved = resolveCssVars( fallback[ 1 ].trim(), cssText );
				if ( /^(?:#[0-9a-f]{3,8}|rgba?|hsla?)/i.test( resolved ) ) {
					fact.bgColor = resolved;
				}
			}
		}
		// The band's MARK STRIP (a logo wall / partner row). A builder
		// carousel publishes each logo as a `background-image` DIV, so the
		// build-time classifier — which reads `<img>` only, on HTML the
		// sanitizer has already stripped `style` from — saw an empty band.
		const logos = markStripOf( section );
		if ( logos ) {
			fact.logos = logos;
		}
		// The band's COMPARISON MATRIX (see `comparisonOf`). Recorded here, against
		// the RAW html, because the check/cross marks are `<svg>` — and sanitisation
		// strips every one of them before the build-time classifier runs.
		const comparison = comparisonOf( section );
		if ( comparison ) {
			fact.comparison = comparison;
			// The generic channel (see `ForgeSection.structure`): one slot for every
			// measured structure, so the next detector needs no profile plumbing.
			fact.structure = [ { type: 'comparison', data: comparison } ];
		}
		// The boxed container's measure + column gap (124 §3): boxed sections
		// constrain their CONTENT (the band bg stays full-width) — the rebuilt
		// band's inner column must re-measure to the source's container width
		// (jayainc: 1140px + the gap-wider 30px gutter), never the site measure.
		if ( classes.includes( 'elementor-section-boxed' ) ) {
			fact.measure = ELEMENTOR_BOXED_MEASURE;
			// Resolve the effective container width: the theme's canonical
			// --container-max-width declaration (Elementor/Phlox emit it per
			// breakpoint; jayainc: 1140/1024/767 — the desktop value is the
			// boxed truth) wins. Only when absent, fall back to the
			// stylesheet ladder — a numeric max-width on a .elementor-container
			// rule, boxed-scoped rules over generic ones. A raw sheet rule can
			// belong to a different template (jayainc's sheets carry a 1900px
			// one the live site never renders) — the var is the ground truth.
			let resolved: string | undefined;
			const containerVar = cssText.match( /--container-max-width\s*:\s*(\d+(?:\.\d+)?(?:px|rem|em|vw|%))/ );
			if ( containerVar ) {
				resolved = containerVar[ 1 ];
			}
			if ( ! resolved ) {
				for ( const rule of topLevelRules( cssText ) ) {
					if ( ! /\.elementor-container/.test( rule.selector ) ) {
						continue;
					}
					const width = rule.body.match( /max-width\s*:\s*(\d+(?:\.\d+)?(?:px|rem|em|vw|%))/i );
					if ( ! width ) {
						continue;
					}
					if ( /section-boxed/.test( rule.selector ) ) {
						resolved = width[ 1 ];
						break;
					}
					if ( ! resolved ) {
						resolved = width[ 1 ];
					}
				}
			}
			if ( resolved ) {
				fact.measure = resolved;
			}
			const container = childNodes( section ).find(
				( child ) => child.type === 'tag' && sectionClasses( child ).includes( 'elementor-container' )
			);
			const gapClass = container
				? sectionClasses( container ).map( ( c ) => /^elementor-column-gap-(\w+)$/.exec( c ) ).find( Boolean )
				: undefined;
			const gap = gapClass ? ELEMENTOR_COLUMN_GAPS[ gapClass[ 1 ] ] : undefined;
			if ( gap ) {
				fact.paddingX = gap;
			}
		}
		// ---- 125 §1: the split-hero layout + collage/typography facts ----
		// The source's two-column hero bands (a copy column beside a media
		// collage column) rebuild as a split hero — jayainc's about band.
		// Widget ids are collected from the DOM because Elementor scopes the
		// widget VALUE rules to the widget id, never the section id.
		const hasWidget = ( node: HNodeLike, pattern: RegExp ): boolean => {
			const stack: HNodeLike[] = [ node ];
			while ( stack.length > 0 ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type === 'tag' && sectionClasses( child ).some( ( cls ) => pattern.test( cls ) ) ) {
						return true;
					}
					stack.push( child );
				}
			}
			return false;
		};
		const collectWidgetIds = ( node: HNodeLike, pattern: RegExp, out: string[] ): void => {
			for ( const child of childNodes( node ) ) {
				if ( child.type === 'tag' && sectionClasses( child ).some( ( cls ) => pattern.test( cls ) ) ) {
					const widgetId = elementIdOf( tagClasses( child ) );
					if ( widgetId && ! out.includes( widgetId ) ) {
						out.push( widgetId );
					}
				}
				collectWidgetIds( child, pattern, out );
			}
		};
		const COPY_WIDGET_RE = /^elementor-widget-(?:heading|text-editor|button|aux_modern_heading|aux_button|aux_text)$/;
		const MEDIA_WIDGET_RE = /^elementor-widget-(?:aux_image|image)$/;
		// Elementor 3.16+ flexbox containers replaced the
		// `.elementor-container > .elementor-column` pair with
		// `.e-con-inner > .e-con.e-child`; the widget vocabulary is unchanged,
		// so only the two wrappers need a second name. A container-only source
		// (eca.directory) never split a two-column hero without this.
		const isColumnNode = ( node: HNodeLike ): boolean => {
			const classes = sectionClasses( node );
			return classes.includes( 'elementor-column' ) || classes.includes( 'e-child' );
		};
		const findWrapped = ( node: HNodeLike, names: string[] ): HNodeLike | undefined => {
			// BREADTH-FIRST, over the whole band. Elementor nests the row one level
			// down (`… .e-con-boxed.e-child > .e-con-inner`), so a direct-children
			// read found nothing and the band never split (eca.directory's about-us
			// hero, 2026-11-25). The shallowest match is the band's own row.
			const queue: HNodeLike[] = [ node ];
			while ( queue.length > 0 ) {
				const current = queue.shift() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type !== 'tag' ) {
						continue;
					}
					if ( sectionClasses( child ).some( ( name ) => names.includes( name ) ) ) {
						return child;
					}
					queue.push( child );
				}
			}
			return undefined;
		};
		const findWidgetNode = ( node: HNodeLike, pattern: RegExp ): HNodeLike | undefined => {
			const queue: HNodeLike[] = [ node ];
			while ( queue.length > 0 ) {
				const current = queue.shift() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type === 'tag' && sectionClasses( child ).some( ( cls ) => pattern.test( cls ) ) ) {
						return child;
					}
					queue.push( child );
				}
			}
			return undefined;
		};
		// A container hero often uses an icon-box as its copy unit instead of a
		// heading + text pair; it is copy only when it actually carries a title
		// (an image-only icon-box is media).
		const isCopyColumn = ( column: HNodeLike ): boolean => {
			if ( hasWidget( column, COPY_WIDGET_RE ) ) {
				return true;
			}
			const box = findWidgetNode( column, /^elementor-widget-icon-box$/ );
			return Boolean( box && findWidgetNode( box, /^elementor-icon-box-title$/ ) );
		};
		const splitContainer =
			findWrapped( section, [ 'elementor-container' ] ) ??
			findWrapped( section, [ 'e-con-inner' ] ) ??
			// A container can place its `.e-child` lanes directly in the band.
			( childNodes( section ).some( ( child ) => child.type === 'tag' && isColumnNode( child ) ) ? section : undefined );
		const domColumns = splitContainer
			? childNodes( splitContainer ).filter( ( child ) => child.type === 'tag' && isColumnNode( child ) )
			: [];
		const copyColumn = domColumns.find(
			( column ) => isCopyColumn( column ) && ! hasWidget( column, MEDIA_WIDGET_RE ) && ! hasWidget( column, /aux-simple-shape/ )
		);
		// A container lane can carry the photo on its own background instead of
		// an image widget; that is still the media column.
		const hasColumnPhoto = ( node: HNodeLike ): boolean =>
			/background(?:-image)?\s*:[^;"']*url\(/i.test( node.attribs?.style ?? '' );
		// …and Elementor often paints it on a CHILD instead (`5a4bb73b` under the
		// lane, a spacer, an inner `e-con`), so read the whole subtree against the
		// page's photo rules. Without this no lane ever looked like media.
		const subtreePaintsPhoto = ( node: HNodeLike ): boolean => {
			// The lane ITSELF may be the painted box (about-us's hero media lane).
			if ( sectionClasses( node ).some( ( cls ) => paintedBoxes.has( cls ) ) ) {
				return true;
			}
			const stack: HNodeLike[] = [ node ];
			while ( stack.length > 0 ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type !== 'tag' ) {
						continue;
					}
					if ( sectionClasses( child ).some( ( cls ) => paintedBoxes.has( cls ) ) ) {
						return true;
					}
					stack.push( child );
				}
			}
			return false;
		};
		const isMediaColumn = ( column: HNodeLike ): boolean =>
			hasWidget( column, MEDIA_WIDGET_RE ) ||
			hasWidget( column, /aux-simple-shape/ ) ||
			hasColumnPhoto( column ) ||
			subtreePaintsPhoto( column );
		const mediaColumn = domColumns.find( ( column ) => isMediaColumn( column ) && ! isCopyColumn( column ) );
		const hasImageSrc = ( node: HNodeLike ): boolean => {
			const stack: HNodeLike[] = [ node ];
			while ( stack.length > 0 ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type === 'tag' && child.name === 'img' && child.attribs?.src ) {
						return true;
					}
					stack.push( child );
				}
			}
			return false;
		};
		const mediaColumnReal =
			mediaColumn &&
			( hasImageSrc( mediaColumn ) ||
				hasWidget( mediaColumn, /aux-simple-shape/ ) ||
				hasColumnPhoto( mediaColumn ) ||
				subtreePaintsPhoto( mediaColumn ) );
		// A photo-background hero never splits: the band itself IS the media
		// (jayainc's hero carries an empty aux_image shell in its second
		// column — a builder leftover, not content). A FADED band image is a
		// decorative LAYER, not a photo (`bgLayerOpacity` marks the `::before`
		// that carries it) — eca.directory's hero keeps a 5%-opacity dot pattern
		// over its two-column row and must still split.
		if ( ( ! fact.bgImage || fact.bgLayerOpacity !== undefined ) && domColumns.length === 2 && copyColumn && mediaColumnReal ) {
			fact.layout = 'split';
			// Which way round the source puts them — see `ForgeSection.mediaSide`.
			fact.mediaSide = domColumns.indexOf( mediaColumn as HNodeLike ) < domColumns.indexOf( copyColumn ) ? 'left' : 'right';
			// The body paragraphs sit in sub-columns (jayainc: two side-by-side).
			// Legacy nests `.elementor-inner-section > .elementor-container >
			// .elementor-column`; containers nest `.e-con.e-child > .e-con-inner >
			// .e-con.e-child`. Breadth-first so the shallowest match wins.
			const innerColumns = ( () => {
				const queue: HNodeLike[] = [ copyColumn ];
				while ( queue.length > 0 ) {
					const current = queue.shift() as HNodeLike;
					for ( const child of childNodes( current ) ) {
						if ( child.type !== 'tag' ) {
							continue;
						}
						const classes = sectionClasses( child );
						if ( classes.includes( 'elementor-inner-section' ) ) {
							const innerContainer = findWrapped( child, [ 'elementor-container' ] );
							return innerContainer
								? childNodes( innerContainer ).filter( ( node ) => node.type === 'tag' && isColumnNode( node ) )
								: [];
						}
						if ( classes.includes( 'e-con-inner' ) ) {
							return childNodes( child ).filter( ( node ) => node.type === 'tag' && isColumnNode( node ) );
						}
						queue.push( child );
					}
				}
				return [];
			} )();
			if ( innerColumns.length >= 2 ) {
				fact.bodyColumns = innerColumns.length;
			}
		}
		const headingIds: string[] = [];
		const shapeIds: string[] = [];
		const imageIds: string[] = [];
		collectWidgetIds( section, /^elementor-widget-(?:aux_modern_heading|heading)$/, headingIds );
		collectWidgetIds( section, /^elementor-widget-(?:aux_simple_shape|simple_shape)$/, shapeIds );
		collectWidgetIds( section, MEDIA_WIDGET_RE, imageIds );
		// The heading facts (125 §1/§7) apply to any band with a modern-
		// heading widget — the split hero's copy column AND single-column
		// heading bands (jayainc's centered "Other Featured Products" +
		// the hero's own 72px title + divider).
		if ( fact.layout === 'split' || headingIds.length > 0 ) {
			for ( const rule of topLevelRules( cssText ) ) {
				const scopedToSection = rule.selector.includes( `elementor-element-${ id }` );
				const scopedToWidget =
					headingIds.some( ( widgetId ) => rule.selector.includes( `elementor-element-${ widgetId }` ) ) ||
					shapeIds.some( ( widgetId ) => rule.selector.includes( `elementor-element-${ widgetId }` ) ) ||
					imageIds.some( ( widgetId ) => rule.selector.includes( `elementor-element-${ widgetId }` ) );
				if ( ! scopedToSection && ! scopedToWidget ) {
					continue;
				}
				const body = rule.body;
				if ( ! fact.titleDivider && /\.aux-modern-heading-divider/.test( rule.selector ) ) {
					const width = body.match( /width\s*:\s*([^;!]+)/i );
					const height = body.match( /height\s*:\s*([^;!]+)/i );
					const background = body.match( /background-color\s*:\s*([^;!]+)/i );
					const shadow = body.match( /box-shadow\s*:\s*([^;!]+)/i );
					if ( width && height && background ) {
						fact.titleDivider = {
							width: width[ 1 ].trim(),
							height: height[ 1 ].trim(),
							background: background[ 1 ].trim(),
							shadow: shadow?.[ 1 ]?.trim(),
						};
					}
				}
				if ( ! fact.titleAlign && /\.aux-widget-inner/.test( rule.selector ) && /text-align\s*:\s*center/i.test( body ) ) {
					fact.titleAlign = 'center';
				}
				if ( ! fact.titleStyle && /\.aux-modern-heading-primary/.test( rule.selector ) ) {
					const size = body.match( /font-size\s*:\s*([^;!]+)/i );
					const weight = body.match( /font-weight\s*:\s*([^;!]+)/i );
					const lineHeight = body.match( /line-height\s*:\s*([^;!]+)/i );
					const letterSpacing = body.match( /letter-spacing\s*:\s*([^;!]+)/i );
					if ( size || weight || lineHeight || letterSpacing ) {
						fact.titleStyle = {
							size: size?.[ 1 ]?.trim(),
							weight: weight?.[ 1 ]?.trim(),
							lineHeight: lineHeight?.[ 1 ]?.trim(),
							letterSpacing: letterSpacing?.[ 1 ]?.trim(),
						};
					}
				}
				if ( ! fact.mediaShape && /\.aux-the-shape/.test( rule.selector ) ) {
					const width = body.match( /width\s*:\s*([^;!]+)/i );
					const height = body.match( /height\s*:\s*([^;!]+)/i );
					const gradient = body.match( BG_GRADIENT_RE );
					const color = body.match( BG_COLOR_RE );
					const radius = body.match( /border-radius\s*:\s*([^;!]+)/i );
					if ( width && height && ( gradient || color ) ) {
						fact.mediaShape = {
							width: width[ 1 ].trim(),
							height: height[ 1 ].trim(),
							background: ( gradient ?? color )?.[ 1 ]?.trim() ?? '',
							radius: radius?.[ 1 ]?.trim(),
						};
					}
				}
				for ( const widgetId of imageIds ) {
					if ( ! rule.selector.includes( `elementor-element-${ widgetId }` ) ) {
						continue;
					}
					if ( ! fact.mediaOffsets ) {
						fact.mediaOffsets = imageIds.map( () => ( {} ) );
					}
					const entry = fact.mediaOffsets[ imageIds.indexOf( widgetId ) ];
					if ( /\.aux-media-image/.test( rule.selector ) ) {
						const shadow = body.match( /box-shadow\s*:\s*([^;!]+)/i );
						if ( shadow && ! entry.shadow ) {
							entry.shadow = shadow[ 1 ].trim();
						}
					} else if ( /position\s*:\s*absolute/i.test( body ) ) {
						const top = body.match( /top\s*:\s*([^;!]+)/i );
						const right = body.match( /right\s*:\s*([^;!]+)/i );
						const bottom = body.match( /bottom\s*:\s*([^;!]+)/i );
						const left = body.match( /left\s*:\s*([^;!]+)/i );
						if ( top ) {
							entry.top = top[ 1 ].trim();
						}
						if ( right ) {
							entry.right = right[ 1 ].trim();
						}
						if ( bottom ) {
							entry.bottom = bottom[ 1 ].trim();
						}
						if ( left ) {
							entry.left = left[ 1 ].trim();
						}
					}
				}
			}
			// Drop the offsets list when nothing is absolutely positioned.
			if ( fact.mediaOffsets && ! fact.mediaOffsets.some( ( entry ) => entry.top || entry.right || entry.bottom || entry.left ) ) {
				delete fact.mediaOffsets;
			}
		}
		// ---- 125 §4: the flipbook catalog (the dflip shortcode) ----
		// The catalog's PDF source lives ONLY in the widget's script — the
		// sanitizer strips scripts, so the classifier never sees it. This raw
		// pass captures it as a band fact and the rebuild renders a titled
		// open-catalogue CTA (jayainc's FIORI catalog below the logos band).
		const dfBook = ( () => {
			const stack: HNodeLike[] = [ section ];
			while ( stack.length > 0 ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					if ( child.type === 'tag' && sectionClasses( child ).some( ( cls ) => /^_?df_book$/.test( cls ) || cls === 'df-lite' ) ) {
						return child;
					}
					stack.push( child );
				}
			}
			return undefined;
		} )();
		if ( dfBook ) {
			let source: string | undefined;
			const stack: HNodeLike[] = [ section ];
			while ( stack.length > 0 && ! source ) {
				const current = stack.pop() as HNodeLike;
				for ( const child of childNodes( current ) ) {
					// htmlparser2 v12 emits script/style nodes with type 'script'/
					// 'style' (not 'tag') — match on the name, not the type.
					if ( child.name === 'script' && sectionClasses( child ).includes( 'df-shortcode-script' ) ) {
						const text = ( child.children ?? [] ).map( ( node ) => ( node as { data?: string } ).data ?? '' ).join( '' );
						const payload = /window\.option_df_\d+\s*=\s*(\{[\s\S]*?\})\s*;/.exec( text );
						if ( payload ) {
							try {
								const parsed = JSON.parse( payload[ 1 ] ) as { source?: string };
								if ( parsed.source ) {
									source = parsed.source;
								}
							} catch {
								// Malformed payload — the CTA stays absent.
							}
						}
					}
					stack.push( child );
				}
			}
			if ( source ) {
				const title = dfBook.attribs?.[ 'data-title' ];
				fact.catalog = { source, ...( title ? { title } : {} ) };
			}
		}
		// A background-color alongside a photo is an UNDERLAY — Elementor
		// paints it beneath the (opaque) image, so the source renders it
		// invisibly (jayainc's hero: rgba(8,26,67,0.9) under jaya-3-1.jpg).
		// Storing it as the band color makes the rebuilt hero paint the tint
		// OVER the photo — the opposite of the source. Drop it.
		//
		// EXCEPT on a LAYER band: the image there is a `::before` at partial
		// opacity, so the colour is the BASE the layer sits on, not an underlay.
		// eca.directory's stats band is 20% halftone over #27104A; dropping the
		// colour left white text on white (2026-11-25).
		if ( fact.bgImage && fact.bgLayerOpacity === undefined ) {
			delete fact.bgColor;
		}
		if ( input.includeBare || fact.bgImage || fact.bgGradient || fact.bgColor || fact.overlay || fact.measure || fact.paddingX || fact.marginTop || fact.marginBottom || fact.zIndex || fact.columns || fact.layout || fact.titleDivider || fact.titleStyle || fact.titleAlign || fact.mediaShape || fact.mediaOffsets || fact.bodyColumns || fact.catalog || fact.logos || fact.comparison || fact.panel ) {
			facts.push( fact );
		}
	}
	// Vendor-agnostic fallback (Proposal 137). The pass above understands ONLY
	// Elementor: a WPBakery/Divi/Bricks/Gutenberg/Flatsome/plain-HTML site
	// yielded zero bands, losing its design structure entirely
	// (virtuallyjamaica.com, 2026-11-09 — WPBakery + Brando). Those bands go to
	// `design.outline`, NOT to `sections`: `sections` drives rendering and the
	// band-flow gate would (correctly) fail for bands the renderer cannot emit.

	return facts;
}

/**
 * The band outline for builders the rich Elementor extractor does not cover.
 * Returns `{}` when Elementor produced sections (they are authoritative) or
 * when no bands were detected — keeping the profile clean.
 */
export function bandOutline( input: DesignFetchInput ): {
	outline?: import( './bands.ts' ).BandCandidate[];
	builder?: string;
} {
	const detected = extractBandsFromHtml( input.html );
	if ( detected.bands.length === 0 ) {
		return {};
	}
	// `builder` is the tech that was fingerprinted; `bands[].via` is the layer
	// that produced the boundaries (they differ when a theme rewrites the
	// builder's row wrapper away — Brando keeps wpb_column, drops vc_row).
	//
	// Prefer the ADAPTER when a real builder produced the bands: the fingerprint
	// pass records the FIRST adapter mentioned anywhere in the document, and a
	// Flatsome page usually carries a stray `wp-block-*` class, so `builder`
	// came out as `gutenberg` while every band was segmented by `flatsome`.
	// Builder utilities are keyed by this id, so the mislabel silently produced
	// the wrong table (`text-center` inert on every Flatsome band).
	const structural =
		detected.adapter && detected.adapter !== 'semantic' && detected.adapter !== 'visual'
			? detected.adapter
			: detected.builder;
	return { outline: detected.bands, builder: structural ?? detected.builder };
}

/**
 * What a DESIGN REFRESH silently dropped.
 *
 * `analyze --design` replaces `profile.design` wholesale, so any fact this run
 * failed to extract disappears with no trace: virtuallyjamaica's `#wifi` anchor
 * and its entire `chrome` block vanished that way (2026-11-11), and the loss
 * surfaced later as a parity failure with nothing pointing at the cause.
 *
 * Reported, never merged. A dropped fact is sometimes a REAL source change —
 * that same run showed the site's copyright line had genuinely been removed —
 * so re-instating it silently would make the profile wrong in the other
 * direction. Only the operator can tell the two apart, and `profile.pins` is how
 * they keep a fact deliberately.
 */
export function diffDesignFacts( before: ForgeDesign | undefined, after: ForgeDesign | undefined ): string[] {
	const dropped: string[] = [];
	// The BAND MODEL decides where every section fact comes from, and a refresh
	// can flip it (the Elementor section pass keeps only bands that STATE a fact,
	// so a page whose sections carry fewer facts than the vendor-agnostic outline
	// silently switches to `outline`). The outline bands carry no
	// `bgColor`/`bgGradient`, so the flip repaints every band transparent —
	// eca.directory's phased-delivery gradient, the point of an earlier fix,
	// vanished that way with no warning at all (2026-11-25).
	if ( before?.bandSource && after?.bandSource && before.bandSource !== after.bandSource ) {
		dropped.push( `band model ${ before.bandSource } → ${ after.bandSource }` );
	}
	const afterById = new Map( ( after?.sections ?? [] ).map( ( section ) => [ section.id, section ] ) );
	for ( const section of before?.sections ?? [] ) {
		if ( ! section.id ) {
			continue;
		}
		const next = afterById.get( section.id );
		if ( ! next ) {
			dropped.push( `section ${ section.id }${ section.anchor ? ` (${ section.anchor })` : '' }` );
			continue;
		}
		if ( section.anchor && section.anchor !== next.anchor ) {
			dropped.push( `section ${ section.id }'s anchor "${ section.anchor }"` );
		}
		// A band SURFACE is the most expensive fact to lose: it decides the theme,
		// the ink and the contrast audit. Named per band so the loss is attributable.
		for ( const key of [ 'bgColor', 'bgGradient', 'bgImage', 'overlay', 'panel' ] as const ) {
			if ( section[ key ] !== undefined && next[ key ] === undefined ) {
				dropped.push( `section ${ section.id }'s ${ key }` );
			}
		}
	}
	// Chrome facts only: a palette or typography role that shifts is a source
	// change the operator expects, not a silent loss.
	const beforeChrome = ( before?.chrome ?? {} ) as Record< string, unknown >;
	const afterChrome = ( after?.chrome ?? {} ) as Record< string, unknown >;
	for ( const key of Object.keys( beforeChrome ) ) {
		if ( beforeChrome[ key ] !== undefined && afterChrome[ key ] === undefined ) {
			dropped.push( `chrome.${ key }` );
		}
	}
	return dropped;
}

/**
 * Promote outline bands into the renderable band model. The two band shapes
 * carry the same background facts, so the mapping is a field copy — the
 * renderer then themes them positionally (`bandSource: 'outline'`).
 *
 * A vendor DOM id (`domId`) becomes the band's anchor when the source exposes
 * no nav anchor: Flatsome's `section_150552065` is the ONLY handle its scoped
 * CSS and the browser give a band, and without it `--geometry`, `--text` and
 * the band-colour regions measured nothing at all (monicarajiv.com,
 * 2026-11-11 — it used to take an operator pin per band).
 */
export function promoteOutlineBands( bands?: BandCandidate[] ): ForgeSection[] {
	return ( bands ?? [] ).map( ( band ) => ( {
		// The vendor's addressable id when it has one (see `vendorId`): it is
		// what the source CSS/browser can select, so geometry and colour
		// measurement resolve instead of reporting 0 of N bands.
		id: band.vendorId ?? band.id,
		...( band.vendorId ? { vendorId: band.vendorId } : {} ),
		anchor: band.anchor ?? band.domId,
		bgColor: band.bgColor,
		bgImage: band.bgImage,
		bgGradient: band.bgGradient,
		measure: band.measure,
		paddingX: band.paddingX,
		columns: band.columns?.map( ( column ) => ( { width: column.width } ) ),
	} ) );
}

/**
 * The bands a build can render: the Elementor sections when present, else the
 * promoted outline. Profiles analyzed before the promotion still carry
 * `sections: []` + an outline, so every consumer goes through this.
 */
export function renderableBands(
	design?: { sections?: ForgeSection[]; outline?: BandCandidate[] } | null
): ForgeSection[] {
	if ( design?.sections && design.sections.length > 0 ) {
		return design.sections;
	}
	return promoteOutlineBands( design?.outline );
}

/** The last color value of a gradient expression (the band's dominant end). */
function lastColorOf( gradient: string | undefined ): string | undefined {
	if ( ! gradient ) {
		return undefined;
	}
	const colors = gradient.match( /(?:rgba?|hsla?)\([^)]+\)|#[0-9a-f]{3,8}\b/gi );
	return colors?.[ colors.length - 1 ];
}

/** A gradient’s colors in source order. */
function gradientColorList( gradient: string | undefined ): string[] {
	if ( ! gradient ) {
		return [];
	}
	return gradient.match( /(?:rgba?|hsla?)\([^)]+\)|#[0-9a-f]{3,8}\b/gi ) ?? [];
}

/**
 * The color a band’s CONTENT sits on.
 *
 * A builder gradient can sweep from light to dark under a heading that sits at
 * the TOP (the band’s padding puts the content there). jayainc’s products band
 * is `linear-gradient(180deg, #ffffff 6%, #04132b 100%)` whose heading measures
 * `rgb(36, 36, 36)` on the white top — classifying by the terminal navy painted
 * it white-on-white. A VERTICAL linear gradient therefore resolves to its TOP
 * stop (`to bottom`/`180deg` → first, `to top`/`0deg` → last), while anything
 * without a single content side (horizontal/diagonal, radial, conic, or a
 * non-linear gradient) keeps the terminal-stop heuristic.
 */
function contentSideColor( gradient: string | undefined ): string | undefined {
	const colors = gradientColorList( gradient );
	if ( colors.length === 0 ) {
		return undefined;
	}
	if ( /^linear-gradient\(/i.test( gradient ?? '' ) ) {
		const head = /^linear-gradient\(\s*([^,]+),/i.exec( gradient ?? '' )?.[ 1 ]?.trim() ?? '';
		const angle = /^(?:in\s+\S+\s+)?(-?(?:\d*\.)?\d+)deg$/i.exec( head )?.[ 1 ];
		const normalized = angle !== undefined ? ( ( Number( angle ) % 360 ) + 360 ) % 360 : undefined;
		// No explicit direction is the CSS default, `to bottom`.
		const noDirection = head.length > 0 && ! /^(?:to\s+|in\s+|-?(?:\d*\.)?\d+deg\b)/i.test( head );
		if ( /^to\s+bottom$/i.test( head ) || noDirection || ( normalized !== undefined && Math.abs( normalized - 180 ) < 0.5 ) ) {
			return colors[ 0 ];
		}
	}
	return colors[ colors.length - 1 ];
}

/** Normalize an rgb()/hex color to #rrggbb for the luminance math. */
function toHex( color: string | undefined ): string | undefined {
	if ( ! color ) {
		return undefined;
	}
	const rgb = /rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)/i.exec( color );
	if ( rgb ) {
		return '#' + [ 1, 2, 3 ].map( ( i ) => ( +rgb[ i ] ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
	}
	return /^#[0-9a-f]{3,8}$/i.test( color.trim() ) ? color.trim() : undefined;
}

/**
 * Resolve a source section's rebuild theme: hero (photo background), dark
 * (navy/black bands), alt (gray bands), light (white/near-white). Baked into
 * sections.generated.ts at scaffold; the renderer wraps each rebuilt section.
 *
 * The colour comes from the gradient stop the CONTENT sits on (see
 * `contentSideColor`), not blindly from the terminal stop — a white→navy sweep
 * with a dark heading on its white top is a LIGHT band.
 */
export function resolveSectionTheme( section: ForgeSection ): 'hero' | 'dark' | 'alt' | 'light' {
	if ( section.bgImage ) {
		return 'hero';
	}
	const candidate = toHex(
		( section.bgGradient ? contentSideColor( section.bgGradient ) : undefined ) ?? section.bgColor
	);
	const lum = candidate ? relativeLuminance( candidate ) : undefined;
	if ( lum !== undefined ) {
		if ( lum < 0.3 ) {
			return 'dark';
		}
		if ( lum > 0.85 ) {
			return 'light';
		}
	}
	return 'alt';
}

// ---------------------------------------------------------------------------
// Site-chrome pass (120 §2) — the header/footer facts.
//
// The page content rebuilds through the semantic pipeline, but the header/
// footer come from theme templates the REST content never carries — so the
// rebuilt site lost the source's chrome entirely (jayainc: top contact
// strip, logo + tagline, anchor nav, CALL US, the footer contact columns).
// This pass extracts the chrome FACTS from the raw rendered homepage —
// topbar lines, logo, tagline, nav items, the tel: button, footer blocks,
// copyright — and the template rebuilds them with its own components.
// Facts only, never markup.
// ---------------------------------------------------------------------------

function findFirstNode( node: HNodeLike, predicate: ( node: HNodeLike ) => boolean ): HNodeLike | undefined {
	if ( predicate( node ) ) {
		return node;
	}
	for ( const child of childNodes( node ) ) {
		const found = findFirstNode( child, predicate );
		if ( found ) {
			return found;
		}
	}
	return undefined;
}

function collectNodes( node: HNodeLike, predicate: ( node: HNodeLike ) => boolean, out: HNodeLike[] = [] ): HNodeLike[] {
	if ( predicate( node ) ) {
		out.push( node );
	}
	for ( const child of childNodes( node ) ) {
		collectNodes( child, predicate, out );
	}
	return out;
}

/**
 * Pick the SITE chrome node among hint matches. Stray mid-document matches
 * must not win: jayainc renders a post's `<footer class="entry-meta">`
 * BEFORE the real `<footer id="sitefooter">`. Preference order: a node
 * whose class/id matches the site pattern, else the last match (the site
 * chrome closes the document).
 */
function findSiteNode( root: HNodeLike, hint: ( node: HNodeLike ) => boolean, sitePattern: RegExp ): HNodeLike | undefined {
	const candidates = collectNodes( root, hint );
	if ( candidates.length === 0 ) {
		return undefined;
	}
	const site = candidates.find( ( node ) => sitePattern.test( tagClasses( node ) + ' ' + ( node.attribs?.id ?? '' ) ) );
	return site ?? candidates[ candidates.length - 1 ];
}

function nodeText( node: HNodeLike | undefined ): string {
	if ( ! node ) {
		return '';
	}
	return ( node.type === 'text' ? ( ( node as unknown as { data?: string } ).data ?? '' ) : childNodes( node ).map( nodeText ).join( ' ' ) ).replace( /\s+/g, ' ' ).trim();
}

function tagClasses( node: HNodeLike ): string {
	return node.attribs?.class ?? '';
}

function paragraphNodesOf( node: HNodeLike ): HNodeLike[] {
	return collectNodes( node, ( n ) => n.type === 'tag' && n.name === 'p' );
}

/**
 * Reconcile the harvested chrome with the MEASURED sticky header.
 *
 * `analyzeChrome` resolves colours from the source's stylesheet because the
 * homepage HTML alone cannot tell which rule wins. For the header that is not
 * good enough: Brando declares a red `.navbar` background that a more specific
 * transparent header variation overrides, so the harvest picks the red the
 * source never paints. The browser measurement is the tie-breaker.
 *
 * Two facts are taken from the measurement:
 *
 *  1. The RESTING background. Absent `restBg` means the header is fully
 *     transparent — it floats over the hero — so `headerBg` is CLEARED rather
 *     than left at a stylesheet guess, and `headerTransparent` records why.
 *  2. The CHROME ink. The source keeps the container at the body ink while its
 *     nav links paint their own colour; `restInk` is that container colour, and
 *     `chrome.navInk` (unchanged) stays the link colour.
 *
 * PINNING is not the only reason to reconcile: a header that is merely OUT OF
 * FLOW at rest (`position: absolute` / `fixed`) also floats over the first band.
 * For those, only the RESTING facts are taken — the pinned ones describe a
 * transition that never happens.
 *
 * Pure, so the reconcile is testable without a browser.
 */
export function applyMeasuredHeader(
	chrome: ForgeChrome | undefined,
	sticky: ForgeStickyHeader | undefined
): void {
	if ( ! chrome || ! sticky ) {
		return;
	}
	const floats = sticky.position === 'absolute' || sticky.position === 'fixed';
	// A header that neither pins nor floats is outside this contract: its
	// resting background is the harvest's, not the measurement's.
	if ( ! sticky.sticky && ! floats ) {
		return;
	}
	if ( sticky.restBg ) {
		chrome.headerBg = sticky.restBg;
		delete chrome.headerTransparent;
	} else {
		// A transparent resting header paints nothing — the strip belongs to the
		// band behind it. This now covers the OVERLAY case too: virtuallysrilanka's
		// header is `position:absolute` over a red hero, so the rebuild must lift
		// the header out of the flow (`.site-header--overlay`) instead of leaving
		// white-on-white chrome on the page background.
		delete chrome.headerBg;
		chrome.headerTransparent = true;
	}
	if ( sticky.restInk ) {
		chrome.headerInk = sticky.restInk;
	}
}

/**
 * Replace the harvested header pills with the BROWSER's computed facts.
 *
 * Matched by visible text, so a re-ordered header still lands each fact on the
 * right control; a pill the harvest missed entirely is CREATED from the
 * measurement. A measured pill with no fill/ink keeps the harvest's (absence is
 * not a fact). Returns whether anything was applied.
 *
 * Pure, so the overlay is testable without a browser.
 */
export function applyMeasuredHeaderActions(
	chrome: ForgeChrome | undefined,
	measured: ForgeMeasuredHeaderAction[] | undefined
): boolean {
	if ( ! chrome || ! measured || measured.length === 0 ) {
		return false;
	}
	const actions = chrome.headerActions ?? [];
	let applied = false;
	for ( const fact of measured ) {
		const text = fact.text.trim();
		if ( ! text ) {
			continue;
		}
		const existing = actions.find( ( action ) => ( action.text ?? action.label ?? '' ).trim() === text );
		if ( existing ) {
			if ( fact.fill && existing.fill !== fact.fill ) {
				existing.fill = fact.fill;
				applied = true;
			}
			if ( fact.ink && existing.ink !== fact.ink ) {
				existing.ink = fact.ink;
				applied = true;
			}
			if ( fact.style && Object.keys( fact.style ).length > 0 ) {
				existing.style = { ...existing.style, ...fact.style };
				applied = true;
			}
			if ( fact.hideMobile !== undefined && existing.hideMobile !== fact.hideMobile ) {
				existing.hideMobile = fact.hideMobile;
				applied = true;
			}
			continue;
		}
		actions.push( {
			label: text,
			text,
			href: fact.href ?? '',
			...( fact.fill ? { fill: fact.fill } : {} ),
			...( fact.ink ? { ink: fact.ink } : {} ),
			...( fact.hideMobile ? { hideMobile: true } : {} ),
			...( fact.style ? { style: fact.style } : {} ),
		} );
		applied = true;
	}
	if ( applied ) {
		chrome.headerActions = actions;
	}
	return applied;
}

/**
 * Replace the nav's static type guess with the browser's computed truth.
 *
 * `chrome.navStyle` is resolved from the stylesheet by `lib/design.ts`, which
 * reads a relative `font-size` against the 16px root and leaves `em` tracking
 * unresolved — so a menu defined as `.888em` was recorded as `16px` and its
 * `.02em` tracking as `em`, and every forged page rendered the menu one step
 * too large (monicarajiv, 2026-11-21). `measureChromeGeometry` reads the LINK's
 * computed style instead, which needs no resolution at all.
 *
 * Measured REPLACES the guess wholesale: a half-merged object would pin the
 * wrong size beside the right tracking. `navInk` and the family role are
 * separate facts and are left alone (`navFamily` is promoted to
 * `design.typography.ui` by `analyze`).
 *
 * Pure, so the overlay is testable without a browser.
 */
export function applyMeasuredNavStyle(
	chrome: ForgeChrome | undefined,
	geometry: ForgeChromeGeometry | undefined
): boolean {
	const measured = geometry?.navStyle;
	if ( ! chrome || ! measured || Object.keys( measured ).length === 0 ) {
		return false;
	}
	chrome.navStyle = { ...measured };
	return true;
}

/**
 * Replace the chrome size guess with the copyright's computed truth.
 *
 * `analyze` resolves `chrome.chromeSize` from the stylesheet (`chromeSizeFrom`),
 * which reads DECLARATIONS: monicarajiv declares `body { font-size: 1.125rem }`,
 * which is not a resolvable px/em/percent value, so the chain fell through to the
 * element resolution and the rebuilt footer bar painted 18px where the source's
 * `.copyright-footer` paints 15.984px (measured 2026-11-21).
 *
 * `measureChromeGeometry` reads the copyright node's computed style, which needs
 * no resolution. Measured wins when present; an absent fact keeps the guess so
 * profiles measured before `chromeSize` existed still render.
 *
 * Pure, so the overlay is testable without a browser.
 */
export function applyMeasuredChromeSize(
	chrome: ForgeChrome | undefined,
	geometry: ForgeChromeGeometry | undefined
): boolean {
	const measured = geometry?.chromeSize;
	if ( ! chrome || typeof measured !== 'string' || ! /^\d+(\.\d+)?px$/.test( measured ) ) {
		return false;
	}
	if ( chrome.chromeSize === measured ) {
		return false;
	}
	chrome.chromeSize = measured;
	return true;
}

/**
 * The tokens that name a theme / colour-mode CONTROL (not a layout class).
 * Deliberately narrow: `.theme-header` or a `color-mode-banner` must not be
 * mistaken for a toggle.
 */
const THEME_TOGGLE_TOKEN = /(theme[-_]?(toggle|switch)|dark[-_]?mode|darkmode|(?:color|colour)[-_]?(?:mode|scheme)[-_]?(?:toggle|switch)|scheme[-_]?toggle)/i;
const THEME_TOGGLE_LABEL = /(?:(?:dark|light)\s*(?:mode|theme))|(?:theme\s*(?:toggle|switch|mode))|(?:colou?r\s*scheme)/i;

/**
 * Does the source expose a theme / colour-mode control?
 *
 * The template renders one UNCONDITIONALLY, which is an addition the source may
 * not have — virtuallyjamaica (a 2018 Brando theme with no dark mode at all)
 * showed a stray `light` button floating in its header. A site that really has a
 * toggle keeps it: `[data-theme-toggle]`, `.dark-mode-toggle`, a
 * `[aria-label="Dark mode"]` button, the WP Dark Mode plugin switch, a
 * "Colour scheme" menu item.
 *
 * Pure, so the heuristic is testable without a browser.
 */
export function sourceHasThemeToggle( html: string ): boolean {
	if ( ! html ) {
		return false;
	}
	// Cheap reject before parsing: most pages never mention a toggle at all.
	if ( ! /toggle|dark[-_ ]?mode|colou?r[-_ ]?(mode|scheme)/i.test( html ) ) {
		return false;
	}
	const handler = new DomHandler();
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( html );
	parser.end();
	const root: HNodeLike = {
		type: 'tag',
		name: 'root',
		attribs: {},
		children: ( handler.dom ?? [] ) as HNodeLike[],
	};
	const CONTROLS = new Set( [ 'button', 'a', 'label', 'input', 'span', 'i' ] );
	for ( const node of collectNodes( root, ( candidate ) => candidate.type === 'tag' ) ) {
		const attribs = node.attribs ?? {};
		if ( 'data-theme-toggle' in attribs || 'data-theme-switch' in attribs ) {
			return true;
		}
		const naming = `${ attribs.class ?? '' } ${ attribs.id ?? '' }`;
		if ( THEME_TOGGLE_TOKEN.test( naming ) ) {
			return true;
		}
		const label = `${ attribs[ 'aria-label' ] ?? '' } ${ attribs.title ?? '' }`;
		if ( THEME_TOGGLE_LABEL.test( label ) ) {
			return true;
		}
		// A text-labelled control (`<button>Dark mode</button>`): only on an
		// interactive tag, and only when the whole label is short — never a
		// paragraph that happens to mention dark mode.
		if ( CONTROLS.has( node.name ?? '' ) ) {
			const text = nodeText( node );
			if ( text.length > 0 && text.length <= 32 && THEME_TOGGLE_LABEL.test( text ) ) {
				return true;
			}
		}
	}
	return false;
}

/** The header/footer facts of the rendered homepage, or undefined. */
export function analyzeChrome( input: DesignFetchInput ): ForgeChrome | undefined {
	const handler = new DomHandler( undefined, { withStartIndices: true } );
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( input.html );
	parser.end();
	const root = handler.root as unknown as HNodeLike;

	const headerHint = ( n: HNodeLike ): boolean =>
		n.type === 'tag' &&
		// The top contact strip (#top-header) is a SIBLING of the header — a
		// loose header id/class match grabs it and empties logo/tagline/nav.
		!/top-header|topbar|top-bar/i.test( tagClasses( n ) + ' ' + ( n.attribs?.id ?? '' ) ) &&
		( n.name === 'header' || /site-header|masthead|master-header/i.test( tagClasses( n ) ) || /(^|-)header($|-)/i.test( n.attribs?.id ?? '' ) );
	const footerHint = ( n: HNodeLike ): boolean =>
		n.type === 'tag' &&
		( n.name === 'footer' || /site-footer|colophon/i.test( tagClasses( n ) ) || /footer/i.test( n.attribs?.id ?? '' ) );
	const headerNode = findSiteNode( root, headerHint, /site-header|masthead|master-header/i );
	const footerNode = findSiteNode( root, footerHint, /site-footer|sitefooter|colophon/i );
	if ( ! headerNode && ! footerNode ) {
		return undefined;
	}

	const chrome: ForgeChrome = {};
	const cssText = input.css.length > 0 ? input.css.join( '\n' ) : '';
	// The element's own tokens (classes + #id — many chrome rules are id-scoped:
	// #site-header, #top-header) and the ancestor context tokens (header
	// classes for nav/call links — `.site-header-section .aux-item-content`
	// must beat the unrelated `.mm-footer .aux-item-content`).
	const nodeTokens = ( node: HNodeLike | undefined ): string[] => {
		const tokens = ( node?.attribs?.class ?? '' ).split( /\s+/ ).filter( Boolean );
		if ( node?.attribs?.id ) {
			tokens.push( `#${ node.attribs.id }` );
		}
		return tokens;
	};
	const resolveStyle = ( node: HNodeLike | undefined, context: Array<HNodeLike | undefined> = [] ): ResolvedElementStyle => {
		return resolveElementRules( nodeTokens( node ), cssText, context.flatMap( nodeTokens ) );
	};
	// Element-level backgrounds resolve against TERMINAL rules only (the rule
	// styling the strip itself — a descendant rule's gradient must never leak
	// onto the header, as jayainc's `.site-header-section .aux-button` would).
	const resolveElementFill = ( node: HNodeLike | undefined ): ResolvedElementStyle => {
		return resolveElementRules( nodeTokens( node ), cssText, [], { terminalFill: true } );
	};
	const pickTextStyle = ( resolved: ResolvedElementStyle ): ForgeChromeStyle | undefined => {
		const style: ForgeChromeStyle = {};
		if ( resolved.weight ) {
			style.weight = resolved.weight;
		}
		if ( resolved.size ) {
			style.size = resolved.size;
		}
		if ( resolved.transform ) {
			style.transform = resolved.transform;
		}
		if ( resolved.letterSpacing && ! /^(0|0px|normal)$/i.test( resolved.letterSpacing ) ) {
			style.letterSpacing = resolved.letterSpacing;
		}
		return Object.keys( style ).length > 0 ? style : undefined;
	};
	if ( headerNode ) {
		// 1. The top contact strip — a top-header/topbar element ANYWHERE in
		//    the document (jayainc's sits as a SIBLING above the header).
		const topbar = findFirstNode( root, ( n ) => n.type === 'tag' && /top-header|topbar|top-bar/i.test( tagClasses( n ) + ' ' + ( n.attribs?.id ?? '' ) ) );
		const topbarLines = ( topbar ? paragraphNodesOf( topbar ).map( nodeText ) : [] ).filter( ( text ) => text.length > 0 ).slice( 0, 3 );
		if ( topbarLines.length > 0 ) {
			chrome.topbar = topbarLines;
		}
		// The top strip's own colors (jayainc: the navy #04132b strip with
		// white text — the rebuilt default surface-alt/muted would drift).
		const topbarResolved = resolveElementFill( topbar );
		if ( topbarResolved.fill ) {
			chrome.topbarBg = topbarResolved.fill;
		}
		if ( topbarResolved.ink ) {
			chrome.topbarInk = topbarResolved.ink;
		}

		// 2. The logo — assigned by WCAG 1.4.11 non-text contrast (124 §1):
		//    each variant's dominant colors (fetched SVG fills / raster
		//    sampling / filename hints) score against the header's actual
		//    background; the best-contrast variant wins. jayainc ships a
		//    white svg + a navy "blue" svg — the white one reads on the
		//    navy header, the navy one does not (1.07:1). Without a
		//    resolvable surface, the old variant preference stands in.
		const imgs = collectNodes( headerNode, ( n ) => n.type === 'tag' && n.name === 'img' && Boolean( n.attribs?.src ) );
		const logoPool = imgs.filter( ( img ) => isLogoImg( img ) );
		// The header surface resolves NOW (the 4c pass runs after the logo
		// pick — resolve it early for the contrast assignment; the later
		// pass re-resolves and owns chrome.headerBg).
		const headerSurface = chrome.headerBg ?? resolveElementFill( headerNode ).fill ?? chrome.topbarBg;
		const picked = pickLogoVariant( logoPool.length > 0 ? logoPool : imgs, headerSurface, input.logoColors, input.url );
		const logoImg = picked ?? imgs.find( ( img ) => tagClasses( img ).split( /\s+/ ).some( ( c ) => /image2$|logo2$|(?:blue|dark|color)/i.test( c ) ) ) ?? imgs[ 0 ];
		if ( logoImg ) {
			chrome.logo = { src: logoImg.attribs?.src, alt: logoImg.attribs?.alt };
		}

		// 3. The tagline — the longest header paragraph (≤140 chars) that is
		//    not a topbar line (the source's site description under the brand).
		const headerParagraphs = paragraphNodesOf( headerNode )
			.map( nodeText )
			.filter( ( text ) => text.length > 0 && ! topbarLines.includes( text ) );
		const tagline = headerParagraphs.filter( ( text ) => text.length <= 140 ).sort( ( a, b ) => b.length - a.length )[ 0 ];
		if ( tagline ) {
			chrome.tagline = tagline;
		}

		// 4. The nav — labeled links (the logo link carries no text and
		//    drops out); '#' (scroll-top) normalizes to '/'.
		const navNode = findFirstNode( headerNode, ( n ) => n.type === 'tag' && n.name === 'nav' ) ?? headerNode;
		const nav: Array<{ label: string; href: string }> = [];
		for ( const link of collectNodes( navNode, ( n ) => n.type === 'tag' && n.name === 'a' && Boolean( n.attribs?.href ) ) ) {
			const label = nodeText( link );
			const href = ( link.attribs?.href ?? '' ).trim();
			if ( ! label || href.startsWith( 'javascript:' ) || href.startsWith( 'tel:' ) || href.startsWith( 'mailto:' ) ) {
				continue;
			}
			nav.push( { label, href: href === '#' ? '/' : href } );
			if ( nav.length >= 8 ) {
				break;
			}
		}
		if ( nav.length > 0 ) {
			chrome.nav = nav;
		}

		// 4b. The nav link typography — the first labeled link's classes
		// resolve through the CSS (the source nav is often uppercase at the
		// chrome size: jayainc's 400/16px/uppercase white on the navy header).
		const navLinkNode = collectNodes( navNode, ( n ) => n.type === 'tag' && n.name === 'a' && Boolean( n.attribs?.href ) ).find( ( link ) => {
			const label = nodeText( link );
			const href = ( link.attribs?.href ?? '' ).trim();
			return Boolean( label ) && ! href.startsWith( 'tel:' ) && ! href.startsWith( 'mailto:' );
		} );
		const navResolved = resolveStyle( navLinkNode, [ headerNode ] );
		const navStyle = pickTextStyle( navResolved );
		if ( navStyle ) {
			// The harvest reads DECLARATIONS, so a builder typography token arrives
			// unresolved (`var( --e-global-typography-…-font-size )`) and the rebuild
			// emits a value the browser cannot use (eca.directory's nav had no size,
			// weight or casing). Resolve against the same CSS before baking.
			chrome.navStyle = Object.fromEntries(
				Object.entries( navStyle ).map( ( [ key, value ] ) => [
					key,
					typeof value === 'string' ? resolveCssVars( value, cssText ) : value,
				] )
			) as ForgeChromeStyle;
		}
		if ( navResolved.ink ) {
			chrome.navInk = navResolved.ink;
			// The nav link color doubles as the header text color (the brand
			// block/tagline inherit it on dark headers).
			chrome.headerInk = navResolved.ink;
		}

		// 4d. The mobile nav disclosure. A builder hides its nav behind a button at
		//     narrow widths — Bootstrap's `navbar-toggle`, Auxin's `aux-menu-toggle`,
		//     a `[data-toggle="collapse"]` control. The rebuild has to ship one too,
		//     or the nav collapses into a wrapped stack instead of a menu
		//     (virtuallyjamaica renders 6 links over 3 rows at 390px).
		//     Presence is a markup fact; the per-viewport visibility that decides
		//     WHERE it collapses is measured by `measureNavToggle`.
		const TOGGLE_CLASS = /(?:^|\s)(?:navbar-toggle|menu-toggle|nav-toggle|mobile-toggle|hamburger|burger|aux-menu-toggle|toggle-menu)(?:\s|$)/i;
		const toggleNode = collectNodes( headerNode, ( n ) => n.type === 'tag' ).find( ( n ) => {
			if ( ! n.name || ! [ 'button', 'a', 'div', 'span' ].includes( n.name ) ) {
				return false;
			}
			const attrs = n.attribs ?? {};
			const classes = tagClasses( n );
			// A real control, not a decorative span: a <button>, an accessible-toggle
			// attribute, or the builder's own hamburger class on an interactive tag.
			const declared =
				attrs[ 'aria-expanded' ] !== undefined ||
				Boolean( attrs[ 'data-toggle' ] || attrs[ 'data-bs-toggle' ] );
			return declared || ( n.name === 'button' && TOGGLE_CLASS.test( classes ) ) || ( n.name !== 'div' && n.name !== 'span' && TOGGLE_CLASS.test( classes ) );
		} );
		if ( toggleNode ) {
			// The accessible name: `aria-label` first, then the visible text, then a
			// screen-reader-only span (Bootstrap's "Toggle navigation" is visible
			// text in BS3 and an sr-only span in BS4/5).
			const label =
				( toggleNode.attribs?.[ 'aria-label' ] ?? '' ).trim() ||
				nodeText( toggleNode ).replace( /\s+/g, ' ' ).trim() ||
				'Menu';
			chrome.navToggle = { label: label.slice( 0, 40 ) };
		}

		// 4c. The header's own background — many one-pagers run a dark
		// header (jayainc: navy #04132b) the default white chrome must not
		// paint over.
		const headerResolved = resolveElementFill( headerNode );
		if ( headerResolved.fill ) {
			chrome.headerBg = headerResolved.fill;
		}
		if ( headerResolved.ink ) {
			chrome.headerInk = chrome.headerInk ?? headerResolved.ink;
		}

		// 5. The call button (the tel: link) — plus its real colors AND shape:
		//    the link's classes resolve through the source CSS via the shared
		//    specificity cascade (jayainc's CALL US: the yellow gradient,
		//    DARK #242424 ink — a base white `color:` rule must not win —
		//    uppercase, 14px 43px, pill radius).
		const callLink = findFirstNode( headerNode, ( n ) => n.type === 'tag' && n.name === 'a' && ( n.attribs?.href ?? '' ).startsWith( 'tel:' ) );
		if ( callLink ) {
			const call: NonNullable<ForgeChrome[ 'call' ]> = { label: nodeText( callLink ) || 'Call', href: callLink.attribs?.href ?? '' };
			const callResolved = resolveStyle( callLink, [ headerNode ] );
			if ( callResolved.fill ) {
				call.bg = callResolved.fill;
			}
			if ( callResolved.ink ) {
				call.ink = callResolved.ink;
			}
			const callStyle: ForgeChromeStyle = {};
			if ( callResolved.padding ) {
				callStyle.padding = callResolved.padding;
			}
			if ( callResolved.radius ) {
				callStyle.radius = callResolved.radius;
			}
			if ( callResolved.weight ) {
				callStyle.weight = callResolved.weight;
			}
			if ( callResolved.size ) {
				callStyle.size = callResolved.size;
			}
			if ( callResolved.transform ) {
				callStyle.transform = callResolved.transform;
			}
			if ( Object.keys( callStyle ).length > 0 ) {
				call.style = callStyle;
			}
			chrome.call = call;
		}

		// 5b. Header CTA PILLS — a labelled button in the header (“Try Demo”,
		//     “Sign In”). They are not nav links and they are not icon links, so a
		//     rebuild that only knew those two shapes dropped the source's primary
		//     conversion controls entirely (eca.directory, 2026-11-23). The pill's
		//     own fill, ink and box come from the shared cascade.
		//
		//     Each pill resolves with its enclosing WIDGET in context: Elementor
		//     scopes a button's colour to `.elementor-element-<widget id>`, and
		//     without that token both pills resolved the same generic button rule
		//     (eca.directory's accent “Try Demo” and dark “Sign In” both came back
		//     #27104a).
		const enclosingWidget = ( node: HNodeLike ): HNodeLike | undefined => {
			let current = node.parent;
			for ( let depth = 0; current && depth < 10; depth++ ) {
				if ( elementIdOf( tagClasses( current ) ) ) {
					return current;
				}
				current = current.parent;
			}
			return undefined;
		};
		const pillNodes = collectNodes(
			headerNode,
			( n ) =>
				n.type === 'tag' &&
				n.name === 'a' &&
				/(?:^|\s)(?:elementor-button|button|btn)(?:\s|$)/.test( tagClasses( n ) ) &&
				Boolean( nodeText( n ).trim() )
		).slice( 0, 2 );
		if ( pillNodes.length > 0 ) {
			const actions: ForgeChromeAction[] = [];
			for ( const pill of pillNodes ) {
				const text = nodeText( pill ).trim();
				if ( ! text || actions.some( ( action ) => action.text === text ) ) {
					continue;
				}
				const resolved = resolveStyle( pill, [ headerNode, enclosingWidget( pill ) ] );
				const action: ForgeChromeAction = { label: text, text, href: pill.attribs?.href ?? '' };
				if ( resolved.fill ) {
					action.fill = resolveCssVars( resolved.fill, cssText );
				}
				if ( resolved.ink ) {
					action.ink = resolveCssVars( resolved.ink, cssText );
				}
				const pillStyle: ForgeChromeStyle = {};
				if ( resolved.padding ) {
					pillStyle.padding = resolved.padding;
				}
				if ( resolved.radius ) {
					pillStyle.radius = resolved.radius;
				}
				if ( resolved.size ) {
					pillStyle.size = resolved.size;
				}
				if ( resolved.weight ) {
					pillStyle.weight = resolved.weight;
				}
				if ( Object.keys( pillStyle ).length > 0 ) {
					action.style = pillStyle;
				}
				actions.push( action );
			}
			if ( actions.length > 0 ) {
				chrome.headerActions = actions;
			}
		}
	}

	if ( footerNode ) {
		// 6. The footer blocks — the intro paragraphs, then each heading with
		//    its following item lines (jayainc: blurb, Products list, the
		//    Contact table). Position-scoped between consecutive headings.
		//    The columns usually live in a footer-widget ASIDE next to the
		//    footer element (jayainc's <aside class="subfooter">) — the
		//    <footer> itself is often just the copyright line, so both
		//    scopes merge for the blocks (the copyright below stays strict
		//    to the footer element).
		const scopes: HNodeLike[] = [ footerNode ];
		const widgetAside = findFirstNode( root, ( n ) =>
			n.type === 'tag' && n.name === 'aside' && /subfooter|sub-footer|footer-widget|footbar/i.test( tagClasses( n ) + ' ' + ( n.attribs?.id ?? '' ) )
		);
		// The footer logo NODE — the block-association check below needs its column
		// ancestry, while `footerImg` itself is scoped to the aside branch.
		let footerLogoNode: HNodeLike | undefined;
		if ( widgetAside ) {
			scopes.push( widgetAside );
			// The footer brand logo — the variant pool spans header + footer
			// scopes and the contrast against the footer surface decides
			// (jayainc: the white PNG in the first footer widget; on a
			// dark footer the white variants win, a dark variant on a light
			// footer). Footer-DOM candidates break ties.
			const footerImgs = collectNodes( widgetAside, ( n ) => n.type === 'tag' && n.name === 'img' && Boolean( n.attribs?.src ) );
			const headerLogoImgs = headerNode
				? collectNodes( headerNode, ( n ) => n.type === 'tag' && n.name === 'img' && Boolean( n.attribs?.src ) ).filter( ( img ) => isLogoImg( img ) )
				: [];
			const footerPool = [ ...footerImgs, ...headerLogoImgs ];
			const asideClasses = ( widgetAside.attribs?.class ?? '' ).split( /\s+/ ).filter( Boolean );
			if ( asideClasses.length > 0 && input.css.length > 0 ) {
				const rules = topLevelRules( input.css.join( '\n' ) );
				// Prefer the rule whose selector ENDS on the aside's class (the
				// rule styling the aside itself, not a descendant rule that
				// merely mentions the class) — cascade-ordered, last wins.
				const terminal = rules.filter( ( rule ) => asideClasses.some( ( cls ) => new RegExp( '\\.' + cls + '\\s*$' ).test( rule.selector.trim() ) ) );
				// The :before overlay paints ON TOP of the flat base — include
				// the aside's pseudo-element rules in the bg pool (jayainc's
				// navy subfooter tint lives in `.aux-subfooter:before`).
				const overlayRules = rules.filter( ( rule ) => asideClasses.some( ( cls ) => new RegExp( '\\.' + cls + '\\s*:?(:?before|after)\\s*$' ).test( rule.selector.trim() ) ) );
				const pool = terminal.length > 0 ? [ ...terminal, ...overlayRules ] : rules.filter( ( rule ) => asideClasses.some( ( cls ) => rule.selector.includes( cls ) ) );
				const inkRules = terminal.length > 0 ? rules.filter( ( rule ) => asideClasses.some( ( cls ) => rule.selector.includes( cls ) ) ) : pool;
				let flatBg: string | undefined;
				let overlayBg: string | undefined;
				for ( const rule of pool ) {
					const isOverlay = /:(:)?(?:before|after)/.test( rule.selector );
					if ( /:(:)?(?:hover|focus|active|visited)/.test( rule.selector ) ) {
						continue; // Pseudo-states are not the resting fill.
					}
					const gradient = rule.body.match( BG_GRADIENT_RE );
					const color = rule.body.match( BG_COLOR_RE );
					const value = gradient ? gradient[ 1 ].trim() : color ? normalizeColor( color[ 1 ].trim() ) : undefined;
					if ( ! value || value === 'transparent' ) {
						continue;
					}
					if ( isOverlay ) {
						// The :before overlay paints ON TOP of the flat base — a
						// gradient overlay (jayainc's navy subfooter tint) is the
						// effective fill; a gradient always beats a flat overlay.
						if ( gradient || ! overlayBg ) {
							overlayBg = value;
						}
					} else {
						flatBg = value;
					}
				}
				const effectiveFooterBg = overlayBg ?? flatBg;
				if ( effectiveFooterBg ) {
					chrome.footerBg = effectiveFooterBg;
				}
				// The subfooter text color (the source paints white text on
				// the dark footer) — the descendant `color:` rule, never a
				// background-color (the 123 ink-regex discipline). The
				// SHALLOWEST selector wins (`.aux-subfooter p` is the
				// footer's base text; `.… .social-list li a` colors only
				// its links); ties → later rule wins.
				let footerInk: string | undefined;
				let inkDepth = Infinity;
				for ( const rule of inkRules ) {
					if ( /:(:)?(?:before|after|hover|focus|active|visited)/.test( rule.selector ) ) {
						continue;
					}
					const ink = rule.body.match( /(?:^|;)\s*color\s*:\s*([^;!]+)/i );
					if ( ! ink ) {
						continue;
					}
					const value = normalizeColor( ink[ 1 ].trim() );
					if ( ! value || value === 'transparent' ) {
						continue;
					}
					const parts = rule.selector.trim().split( /\s+/ );
					const depth = parts.length - 1;
					if ( depth <= inkDepth ) {
						footerInk = value;
						inkDepth = depth;
					}
				}
				if ( footerInk ) {
					chrome.footerInk = footerInk;
				}
			}
			// The contrast assignment needs the resolved surface — resolve it
			// first, then pick the footer variant against it.
			const footerSurface = chrome.footerBg ?? chrome.footerBarBg;
			const picked = pickLogoVariant( footerPool, footerSurface, input.logoColors, input.url );
			const footerImg = picked ?? footerImgs[ 0 ];
			if ( footerImg ) {
				footerLogoNode = footerImg;
				chrome.footerLogo = { src: footerImg.attribs?.src, alt: footerImg.attribs?.alt };
			}
		}
		// A builder that keeps the footer mark INSIDE the <footer> and outside a
		// footer-widget ASIDE never populated the pool above, so the rebuild had
		// no footer logo at all (virtuallysrilanka's Kadence `.footer-widget1`).
		// Scan the footer element itself: a logo/brand marker on the class, alt or
		// FILENAME is the brand here, not a content image — the site-wide
		// `isLogoImg` filename ban exists to keep the variant pool honest, and it
		// is too strict for a region that is small and semantically the footer.
		if ( ! chrome.footerLogo && ! widgetAside ) {
			const inMediaWidget = ( node: HNodeLike ): boolean => {
				let current = node.parent;
				while ( current && current !== footerNode ) {
					if ( /widget_media|media_image|site-info/i.test( current.attribs?.class ?? '' ) ) {
						return true;
					}
					current = current.parent;
				}
				return false;
			};
			const footerImgs = collectNodes( footerNode, ( n ) => n.type === 'tag' && n.name === 'img' && Boolean( n.attribs?.src ) );
			const brandImgs = footerImgs.filter( ( img ) => {
				if ( isLogoImg( img ) ) {
					return true;
				}
				return /logo|brand|wordmark/i.test( `${ img.attribs?.alt ?? '' } ${ img.attribs?.src ?? '' }` );
			} );
			// A partner/logo WALL is not the brand: a media widget wins, and a lone
			// hinted image is unambiguous on its own.
			const brandImg = brandImgs.find( inMediaWidget ) ?? ( brandImgs.length === 1 ? brandImgs[ 0 ] : undefined );
			if ( brandImg ) {
				footerLogoNode = brandImg;
				chrome.footerLogo = { src: brandImg.attribs?.src, alt: brandImg.attribs?.alt };
			}
		}
		const blocks: Array<{ title?: string; items: string[] }> = [];
		// The nodes behind the FIRST block — the brand column when the source
		// renders its logo above the intro copy. Kept for the logo association below.
		let firstBlockNodes: HNodeLike[] = [];
		const byPosition = ( a: HNodeLike, b: HNodeLike ): number => ( a.startIndex ?? 0 ) - ( b.startIndex ?? 0 );
		const headings = scopes
			.flatMap( ( scope ) => collectNodes( scope, ( n ) => n.type === 'tag' && /^h[3-6]$/.test( n.name ?? '' ) ) )
			.sort( byPosition );
		const paragraphs = scopes.flatMap( ( scope ) => paragraphNodesOf( scope ) ).sort( byPosition );
		const itemNodes = scopes
			.flatMap( ( scope ) => collectNodes( scope, ( n ) => n.type === 'tag' && ( n.name === 'li' || n.name === 'tr' || n.name === 'p' ) ) )
			.sort( byPosition );
		if ( headings.length === 0 ) {
			firstBlockNodes = paragraphs.filter( ( node ) => nodeText( node ).length > 0 ).slice( 0, 4 );
			const items = firstBlockNodes.map( nodeText );
			if ( items.length > 0 ) {
				blocks.push( { items } );
			} else {
				firstBlockNodes = [];
			}
		} else {
			const firstHeadingIndex = headings[ 0 ].startIndex ?? Number.POSITIVE_INFINITY;
			firstBlockNodes = paragraphs
				.filter( ( p ) => ( p.startIndex ?? 0 ) < firstHeadingIndex && nodeText( p ).length > 0 )
				.slice( 0, 2 );
			const intro = firstBlockNodes.map( nodeText );
			if ( intro.length > 0 ) {
				blocks.push( { items: intro } );
			} else {
				firstBlockNodes = [];
			}
			headings.slice( 0, 4 ).forEach( ( heading, index ) => {
				const nextIndex = headings[ index + 1 ]?.startIndex ?? Number.POSITIVE_INFINITY;
				const items: string[] = [];
				for ( const itemNode of itemNodes ) {
					const position = itemNode.startIndex ?? 0;
					if ( position <= ( heading.startIndex ?? 0 ) || position >= nextIndex ) {
						continue;
					}
					const text = nodeText( itemNode );
					if ( text && ! items.includes( text ) ) {
						items.push( text );
					}
					if ( items.length >= 8 ) {
						break;
					}
				}
				blocks.push( { title: nodeText( heading ), items } );
			} );
		}
		if ( blocks.length > 0 ) {
			chrome.footerBlocks = blocks;
		}

		// The LINKS the footer LINES carry. A builder publishes the © statement
		// as ONE line with only the credit anchored (virtuallysrilanka:
		// `… IS POWERED BY <a class="gray-text" href="http://www.nvdigitalsolutions.com/">NV
		// DIGITAL SOLUTIONS.</a>`). Flattening the line to its text printed the
		// credit as dead copy and the rebuild could not tell it had been a link.
		// Recorded as a lookup so a footer line stays a plain string.
		const footerLines = blocks.flatMap( ( block ) => block.items );
		if ( footerLines.length > 0 ) {
			const footerLinks: Array<{ text: string; href: string }> = [];
			for ( const scope of scopes ) {
				const anchors = collectNodes( scope, ( n ) => {
					if ( n.type !== 'tag' || n.name !== 'a' ) {
						return false;
					}
					const href = ( n.attribs?.href ?? '' ).trim();
					// A fragment is an in-page jump, not a link the line carries.
					return href.length > 0 && ! href.startsWith( '#' );
				} );
				for ( const anchor of anchors ) {
					const href = ( anchor.attribs?.href ?? '' ).trim();
					const text = nodeText( anchor );
					if ( ! text || text.length > 120 ) {
						continue;
					}
					// Only an anchor INSIDE a captured line — a footer nav or utility
					// link is its own element, not a suffix of a sentence.
					if ( ! footerLines.some( ( line ) => line.includes( text ) ) ) {
						continue;
					}
					if ( footerLinks.some( ( link ) => link.text === text && link.href === href ) ) {
						continue;
					}
					footerLinks.push( { text, href } );
				}
			}
			if ( footerLinks.length > 0 ) {
				chrome.footerLinks = footerLinks;
			}
		}

		// Where the logo SITS. A builder renders it as the first widget of the
		// brand column, directly above the intro copy (jayainc's subfooter: logo
		// y=5803, paragraph y=5900, the same `.aux-widget-area`). A standalone
		// logo above the grid gave it a section of its own, so record the column
		// association rather than guessing at render time.
		if ( chrome.footerLogo && footerLogoNode && firstBlockNodes.length > 0 ) {
			const columnOf = ( node: HNodeLike | undefined ): HNodeLike | undefined => {
				let current = node?.parent;
				while ( current ) {
					const classes = current.attribs?.class ?? '';
					if ( /widget-area|elementor-column|vc_column|wpb_column|aux-col|footer-col|(?:^|\s)column(?:\s|$)/i.test( classes ) ) {
						return current;
					}
					current = current.parent;
				}
				return undefined;
			};
			const logoColumn = columnOf( footerLogoNode );
			if (
				logoColumn &&
				logoColumn === columnOf( firstBlockNodes[ 0 ] ) &&
				( footerLogoNode.startIndex ?? 0 ) <= ( firstBlockNodes[ 0 ].startIndex ?? 0 )
			) {
				chrome.footerLogo = { ...chrome.footerLogo, blockIndex: 0 };
			}
		}

		// 7. The copyright line (the small/.copyright element — conservative,
		//    no prose fallback).
		const copyright = findFirstNode( footerNode, ( n ) =>
			n.type === 'tag' && ( n.name === 'small' || /copyright/i.test( tagClasses( n ) ) || /copyright/i.test( n.attribs?.id ?? '' ) )
		);
		const copyrightText = nodeText( copyright );
		if ( copyrightText ) {
			chrome.copyright = copyrightText;
		}
		// The ink resolution prefers the CLASSCED container (`.aux-copyright`
		// carries the source's translucent-white rule) over the classless
		// <small> it wraps.
		const copyrightBox = findFirstNode( footerNode, ( n ) =>
			n.type === 'tag' && ( /copyright/i.test( tagClasses( n ) ) || /copyright/i.test( n.attribs?.id ?? '' ) )
		);

		// 7b. The footer element's OWN colors — the copyright bar (jayainc:
		// a translucent navy rgba(8,26,67,0.9) strip BELOW the light-gray
		// subfooter aside, translucent-white text). The footer element and
		// the widget aside are two different strips on many Phlox sites.
		// The bar INK belongs to the copyright node (its own rule carries
		// the translucent white — the footer element's base color is a gray
		// the bar must not inherit).
		const footerBarResolved = resolveElementFill( footerNode );
		if ( footerBarResolved.fill ) {
			chrome.footerBarBg = footerBarResolved.fill;
		}
		const copyrightResolved = resolveStyle( copyrightBox ?? copyright, [ footerNode ] );
		if ( copyrightResolved.ink ) {
			chrome.footerBarInk = copyrightResolved.ink;
		} else if ( footerBarResolved.ink ) {
			chrome.footerBarInk = footerBarResolved.ink;
		}

		// 7c. The footer column heading typography (jayainc: 500/29px/
		// capitalize — the rebuilt display-font 18px default drifts).
		if ( headings.length > 0 ) {
			const headingResolved = resolveStyle( headings[ 0 ], [ footerNode, widgetAside ] );
			const headingStyle = pickTextStyle( headingResolved );
			if ( headingStyle ) {
				chrome.footerHeadingStyle = headingStyle;
			}
		}
	}

	// 8. The favicon — the first <link rel="icon"> (or apple-touch-icon)
	//    href, resolved absolute. The rebuilt layout had no icon (a
	//    404 on /favicon.ico) while the source ships one.
	const iconLink = findFirstNode( root, ( n ) =>
		n.type === 'tag' &&
		n.name === 'link' &&
		Boolean( n.attribs?.href ) &&
		/(?:^|\s)(?:icon|shortcut icon|apple-touch-icon)(?:\s|$)/i.test( n.attribs?.rel ?? '' )
	);
	if ( iconLink ) {
		try {
			chrome.favicon = new URL( iconLink.attribs?.href ?? '', input.url ).href;
		} catch {
			// Unparseable href — skip.
		}
	}

	// 8b. The source icon-font stylesheet (the icons CSS link — jayainc's
	// auxin-icon.css). The rebuild's icon markers carry the source glyph
	// classes; this sheet (the customer's own asset) draws the real glyphs.
	// Matched by the stylesheet id/href naming convention (icon/awesome/
	// fontello/icomoon), never the favicon's `rel=icon`.
	const iconCssLink = findFirstNode( root, ( n ) => {
		if ( n.type !== 'tag' || n.name !== 'link' || ! n.attribs?.href ) {
			return false;
		}
		if ( ! /(?:^|\s)stylesheet(?:\s|$)/i.test( n.attribs?.rel ?? '' ) ) {
			return false;
		}
		const id = n.attribs?.id ?? '';
		const basename = ( n.attribs?.href ?? '' ).split( '?' )[ 0 ].split( '/' ).pop() ?? '';
		return /(?:icon|awesome|fontello|icomoon)/i.test( `${ id } ${ basename }` );
	} );
	if ( iconCssLink ) {
		try {
			chrome.iconCss = new URL( iconCssLink.attribs?.href ?? '', input.url ).href;
		} catch {
			// Unparseable href — skip.
		}
	}
	// The brand-icon sheet (FontAwesome) — the footer's `fab fa-*` glyphs. A
	// theme icon font (et-line-icons) and FontAwesome are different sheets, and
	// the footer's unknown networks carry the source's own glyph classes.
	const socialIconCssLink = findFirstNode( root, ( n ) => {
		if ( n.type !== 'tag' || n.name !== 'link' || ! n.attribs?.href ) {
			return false;
		}
		if ( ! /(?:^|\s)stylesheet(?:\s|$)/i.test( n.attribs?.rel ?? '' ) ) {
			return false;
		}
		const id = n.attribs?.id ?? '';
		const basename = ( n.attribs?.href ?? '' ).split( '?' )[ 0 ].split( '/' ).pop() ?? '';
		return /(?:font[\s-]?awesome|brands)/i.test( `${ id } ${ basename }` );
	} );
	if ( socialIconCssLink ) {
		try {
			const socialIconCss = new URL( socialIconCssLink.attribs?.href ?? '', input.url ).href;
			// Never emit the same sheet twice when FontAwesome is the site's only
			// icon font (it already rides as `iconCss`).
			if ( socialIconCss !== chrome.iconCss ) {
				chrome.socialIconCss = socialIconCss;
			}
		} catch {
			// Unparseable href — skip.
		}
	}

	// 9. The chrome base font-size — header/topbar/footer run at the source's
	// chrome size (jayainc: 16px), NOT the content body scale (13px). The
	// body/html rules are the authoritative source (relative values resolve
	// against the html root rule, never the rebuilt body); the element
	// resolutions only fill in when those rules are absent (descendant
	// font-size rules pollute the header element's own resolution).
	if ( cssText.length > 0 ) {
		const chromeSize = chromeSizeFrom( cssText ) ?? resolveStyle( headerNode ).size ?? resolveStyle( footerNode ).size;
		if ( chromeSize ) {
			chrome.chromeSize = chromeSize;
		}
	}

	// 10. Does the source expose a theme / colour-mode control? The template
	// renders one unconditionally, which is an ADDITION — a stray `light` button
	// in the header of a site with no dark mode at all.
	if ( sourceHasThemeToggle( input.html ) ) {
		chrome.themeToggle = true;
	}

	if ( Object.keys( chrome ).length === 0 ) {
		return undefined;
	}
	return chrome;
}

// ---------------------------------------------------------------------------
// Scroll-behavior pass (Proposal 121) — the per-element behavior walk.
//
// The rebuild was static while the source moves: Phlox's
// aux-appear-watch-animation reveals (32 on jayainc's home), the
// aux-parallax-section hero column, the aux-logo-sticky header, and
// Elementor Motion Effects (data-settings motion_fx JSON). This pass walks
// EVERY element (the owner's loop idea) and classifies each one's scroll
// behavior into a tiny vocabulary — sticky / reveal (once) / parallax
// (continuous) — keyed by the SAME elementor-element-<id> the sections pass
// uses. Facts only: the template rebuilds the motion with its own
// CSS-native @supports runtime, never the vendor's JS.
// ---------------------------------------------------------------------------

/** The aux-appear effect class → canonical effect (name-mapped, 116-style). */
const REVEAL_EFFECTS: Array<{ pattern: RegExp; effect: NonNullable<ScrollBehaviorEntry[ 'effect' ]> }> = [
	{ pattern: /fade-in-up|fadeup|fadeInUp/i, effect: 'fade-up' },
	{ pattern: /fade-in-down|fadedown|fadeInDown/i, effect: 'fade-down' },
	{ pattern: /fade-in-left|fadeleft|fadeInLeft/i, effect: 'fade-left' },
	{ pattern: /fade-in-right|faderight|fadeInRight/i, effect: 'fade-right' },
	{ pattern: /scale-up|scaleup|zoom-in|zoomIn/i, effect: 'scale-up' },
	{ pattern: /blur|blurin/i, effect: 'blur' },
];

const STICKY_CLASS_RE = /(?:^|\s)(elementor-sticky|aux-top-sticky|aux-logo-sticky)(?:\s|$)/;
const APPEAR_CLASS_RE = /(?:^|\s)aux-appear-watch-animation(?:\s|$)/;
// Phlox's MOVING piece. `aux-parallax-section` is deliberately NOT a motion
// signal: it is a container marker the theme only activates when it contains
// `aux-parallax-piece` targets (AvertaParallaxBox's `init` returns when the
// target count is 0). Treating the container as parallax made every second
// band drift (jayainc: 24 markers, 2 real pieces).
const PIECE_CLASS_RE = /(?:^|\s)(?:aux-parallax-piece|parallax-item|js-parallax|rellax)(?:\s|$)/;
const PIECE_DEPTH_ATTRS = [ 'data-parallax-depth', 'data-parallax-speed', 'data-rellax-speed', 'data-scroll-speed', 'data-depth' ];
const TRANSLATE_KEYS = [ 'translateY', 'translateX' ];

/** Decode the &quot;/&#39; entities Elementor writes into data-settings. */
function decodeEntities( value: string ): string {
	return value.replace( /&quot;/g, '"' ).replace( /&#0?39;/g, "'" ).replace( /&amp;/g, '&' );
}

/** Parse the data-settings motion_fx JSON into a tolerant record. */
function motionFxSettings( node: HNodeLike ): Record<string, unknown> | undefined {
	const raw = node.attribs?.[ 'data-settings' ];
	if ( ! raw ) {
		return undefined;
	}
	try {
		const parsed = JSON.parse( decodeEntities( raw ) );
		return typeof parsed === 'object' && parsed !== null ? ( parsed as Record<string, unknown> ) : undefined;
	} catch {
		return undefined;
	}
}

function motionFxValue( settings: Record<string, unknown> | undefined, key: string ): unknown {
	return settings?.[ key ];
}

/** A finite number from an attribute/JSON value, or undefined. */
function numberOf( value: unknown ): number | undefined {
	if ( typeof value === 'number' ) {
		return Number.isFinite( value ) ? value : undefined;
	}
	if ( typeof value === 'string' && value.trim() !== '' ) {
		const parsed = Number.parseFloat( value );
		return Number.isFinite( parsed ) ? parsed : undefined;
	}
	return undefined;
}

/** Extract the source element id (elementor-element-<id>) from a class list. */
function elementIdOf( classes: string ): string | undefined {
	return classes.split( /\s+/ ).map( ( cls ) => SECTION_ID_RE.exec( cls ) ).find( Boolean )?.[ 1 ];
}

/**
 * One moving piece's facts (Phlox `aux-parallax-piece` / Elementor motion_fx /
 * the generic `data-parallax-*` conventions). The src + image ordinal are
 * filled in by the walk when it reaches the piece's `<img>`.
 */
function parallaxPieceOf( node: HNodeLike, settings: Record<string, unknown> | undefined, classes: string ): ParallaxPiece | undefined {
	const attrs = node.attribs ?? {};
	const hasPieceClass = PIECE_CLASS_RE.test( classes );
	let depth: number | undefined;
	for ( const key of PIECE_DEPTH_ATTRS ) {
		depth = numberOf( attrs[ key ] );
		if ( depth !== undefined ) {
			break;
		}
	}
	const scrolling = motionFxValue( settings, 'motion_fx_motion_fx_scrolling' ) === 'yes';
	const translate = TRANSLATE_KEYS.some( ( key ) => motionFxValue( settings, `motion_fx_${ key }_effect` ) === 'yes' );
	const motionPiece = settings !== undefined && scrolling && translate;
	if ( ! hasPieceClass && depth === undefined && ! motionPiece ) {
		return undefined;
	}

	const piece: ParallaxPiece = {};
	const id = elementIdOf( classes ) ?? attrs[ 'data-id' ];
	if ( id ) {
		piece.id = id;
	}
	if ( attrs[ 'data-parallax-type' ] === 'background' || attrs[ 'data-parallax-type' ] === 'position' ) {
		piece.type = attrs[ 'data-parallax-type' ];
	}
	// Axis: the generic conventions only ever declare the ODD case. Vertical is
	// what the renderer assumes, so a `y` spelling is a no-op either way.
	const axisAttr = attrs[ 'data-parallax-axis' ] ?? attrs[ 'data-scroll-axis' ];
	if ( axisAttr === 'x' || axisAttr === 'horizontal' ) {
		piece.axis = 'x';
	} else if ( attrs[ 'data-rellax-horizontal' ] !== undefined || attrs[ 'data-parallax-horizontal' ] !== undefined ) {
		piece.axis = 'x';
	}
	if ( depth !== undefined ) {
		piece.depth = depth;
	}
	const origin = attrs[ 'data-parallax-origin' ];
	if ( origin === 'top' || origin === 'bottom' || origin === 'middle' ) {
		piece.origin = origin;
	} else if ( depth !== undefined ) {
		// AvertaParallaxBox's default when a depth exists but no origin does.
		piece.origin = 'top';
	}
	const off = numberOf( attrs[ 'data-parallax-off' ] );
	if ( off !== undefined ) {
		piece.off = off;
	}

	if ( motionPiece ) {
		// Which axis the source actually drives. translateY wins when BOTH are
		// enabled: the vertical reading is the common one, and keeping it first
		// leaves every pre-existing site's generated output byte-identical.
		const axisKey = motionFxValue( settings, 'motion_fx_translateY_effect' ) === 'yes' ? 'translateY' : 'translateX';
		if ( axisKey === 'translateX' ) {
			piece.axis = 'x';
		}
		const direction = motionFxValue( settings, `motion_fx_${ axisKey }_direction` );
		piece.direction = direction === 'negative' ? 'negative' : 'positive';
		const speedEntry = motionFxValue( settings, `motion_fx_${ axisKey }_speed` ) as { size?: unknown } | undefined;
		const speed = numberOf( speedEntry?.size );
		if ( speed !== undefined && speed > 0 ) {
			piece.speed = speed;
		}
		const rangeEntry = motionFxValue( settings, `motion_fx_${ axisKey }_affectedRange` ) as { sizes?: { start?: unknown; end?: unknown } } | undefined;
		const start = numberOf( rangeEntry?.sizes?.start );
		const end = numberOf( rangeEntry?.sizes?.end );
		if ( start !== undefined || end !== undefined ) {
			piece.range = { ...( start !== undefined ? { start } : {} ), ...( end !== undefined ? { end } : {} ) };
		}
		const devices = motionFxValue( settings, 'motion_fx_devices' );
		if ( Array.isArray( devices ) ) {
			const list = devices.filter( ( device ): device is string => typeof device === 'string' );
			if ( list.length > 0 ) {
				piece.devices = list;
			}
		}
	}

	return piece;
}

/**
 * The per-element scroll-behavior classification (121 §2.2). Deterministic;
 * an empty html yields an empty pass.
 *
 * The walk classifies EVERY element, but rolls the facts up to the nearest
 * `elementor-top-section` — the renderer only wraps top-level bands. Inner
 * sections (Elementor's `elementor-section elementor-inner-section`) are
 * LAYOUT inside a band; treating them as bands detached jayainc's collage
 * pieces from the section the renderer actually rebuilds.
 */
export function analyzeScrollBehavior( input: DesignFetchInput ): ScrollBehaviorPass {
	const handler = new DomHandler( undefined, {} );
	const parser = new Parser( handler, { lowerCaseTags: true, lowerCaseAttributeNames: true } );
	parser.write( input.html );
	parser.end();
	const root = handler.root as unknown as HNodeLike;
	const cssText = input.css.join( '\n' );
	const rules = topLevelRules( cssText );

	const pass: ScrollBehaviorPass = { headerSticky: false, entries: [] };
	const seen = new Set<string>();
	const push = ( entry: ScrollBehaviorEntry ): void => {
		const key = `${ entry.kind }:${ entry.id ?? '' }:${ entry.effect ?? '' }`;
		if ( seen.has( key ) ) {
			return;
		}
		seen.add( key );
		pass.entries.push( entry );
	};

	// One parallax entry per band; pieces append in source order. A band that
	// already has a reveal entry keeps it — the renderer mounts all behaviors.
	const parallaxById = new Map<string, ScrollBehaviorEntry>();
	const parallaxFor = ( id: string ): ScrollBehaviorEntry => {
		let entry = parallaxById.get( id );
		if ( ! entry ) {
			entry = { id, kind: 'parallax' };
			parallaxById.set( id, entry );
			pass.entries.push( entry );
		}
		return entry;
	};

	const headerNode = findFirstNode( root, ( n ) => n.type === 'tag' && ( n.name === 'header' || /site-header|master-header/i.test( tagClasses( n ) + ' ' + ( n.attribs?.id ?? '' ) ) ) );

	// The band stack: top-level sections are the roll-up target; a standalone
	// `elementor-section` (no `elementor-top-section` ancestor) is the fallback.
	interface SectionFrame {
		id: string;
		top: boolean;
	}
	const sectionStack: SectionFrame[] = [];
	const bandIdOf = (): string | undefined => {
		for ( let i = sectionStack.length - 1; i >= 0; i-- ) {
			if ( sectionStack[ i ].top ) {
				return sectionStack[ i ].id;
			}
		}
		return sectionStack[ sectionStack.length - 1 ]?.id;
	};

	// The piece context carries the source element's facts down to its <img>,
	// which is where the media ordinal and src are observable.
	interface PieceContext {
		bandId: string;
		piece: ParallaxPiece;
	}
	let pieceContext: PieceContext | undefined;
	const imageCounts = new Map<string, number>();

	const walk = ( node: HNodeLike ): void => {
		let pushedFrame = false;
		const outerPiece = pieceContext;
		if ( node.type === 'tag' ) {
			const classes = tagClasses( node );
			const id = elementIdOf( classes );
			const classList = sectionClasses( node );
			const isTopSection = isTopLevelBandClasses( classList );
			const isSection = classList.includes( 'elementor-section' );
			if ( ( isTopSection || isSection ) && id ) {
				sectionStack.push( { id, top: isTopSection } );
				pushedFrame = true;
			}
			const sectionId = bandIdOf() ?? id;
			const settings = motionFxSettings( node );
			const scrolling = motionFxValue( settings, 'motion_fx_motion_fx_scrolling' ) === 'yes';
			const hasMotionKeys = settings !== undefined && Object.keys( settings ).some( ( key ) => /^motion_fx_(translate|rotate|scale|opacity|blur)[xy]?_effect$/i.test( key ) );

			// 1. Sticky — the Elementor sticky class, a sticky header class, or
			//    a sticky/fixed CSS rule scoped to the element's own id.
			if ( STICKY_CLASS_RE.test( classes ) ) {
				const insideHeader = headerNode !== undefined && findFirstNode( headerNode, ( n ) => n === node ) !== undefined;
				if ( insideHeader || /aux-logo-sticky|aux-top-sticky/i.test( classes ) ) {
					pass.headerSticky = true;
				} else if ( sectionId ) {
					push( { id: sectionId, kind: 'sticky' } );
				}
			} else if ( id ) {
				for ( const rule of rules ) {
					if ( ! rule.selector.includes( `elementor-element-${ id }` ) ) {
						continue;
					}
					if ( /position\s*:\s*(sticky|fixed)/i.test( rule.body ) ) {
						push( { id: sectionId, kind: 'sticky' } );
					}
					break;
				}
			}

			// 2. Parallax — a real MOVING PIECE (Phlox piece/depth attrs,
			//    Elementor scrolling motion), or a fixed-attachment background
			//    rule. A bare `aux-parallax-section` container is not motion.
			const piece = parallaxPieceOf( node, settings, classes );
			if ( piece && sectionId ) {
				const entry = parallaxFor( sectionId );
				entry.pieces = [ ...( entry.pieces ?? [] ), piece ];
				if ( piece.speed !== undefined ) {
					entry.speed = Math.max( entry.speed ?? 1, piece.speed );
				}
				pieceContext = { bandId: sectionId, piece };
			} else if ( id ) {
				for ( const rule of rules ) {
					if ( ! rule.selector.includes( `elementor-element-${ id }` ) ) {
						continue;
					}
					if ( /background-attachment\s*:\s*fixed/i.test( rule.body ) ) {
						parallaxFor( sectionId ?? id );
					}
					break;
				}
			}

			// 3. Reveal — the theme's appear-watch system, Elementor's
			//    invisible marker (entrance-animated elements), or the
			//    generic AOS/wow/animate conventions.
			const hasAppear = APPEAR_CLASS_RE.test( classes );
			const hasEntrance = settings !== undefined && ! scrolling && hasMotionKeys;
			const hasGenericReveal = /data-aos|\bwow\b|animate__animated/i.test( classes + ' ' + ( node.attribs?.[ 'data-aos' ] ?? '' ) );
			if ( hasAppear || hasEntrance || hasGenericReveal || /(?:^|\s)elementor-invisible(?:\s|$)/.test( classes ) ) {
				if ( sectionId ) {
					const effect = REVEAL_EFFECTS.find( ( entry ) => entry.pattern.test( classes ) )?.effect ?? 'fade';
					push( { id: sectionId, kind: 'reveal', effect } );
				}
			}

			// The piece's media identity: the FIRST <img> under the piece, plus
			// its ordinal among the band's images in document order.
			if ( node.name === 'img' ) {
				const bandId = bandIdOf() ?? pieceContext?.bandId;
				if ( bandId ) {
					const ordinal = imageCounts.get( bandId ) ?? 0;
					if ( pieceContext && pieceContext.bandId === bandId && pieceContext.piece.src === undefined ) {
						const src = node.attribs?.src ?? node.attribs?.[ 'data-src' ];
						if ( src ) {
							pieceContext.piece.src = src;
							pieceContext.piece.index = ordinal;
						}
					}
					imageCounts.set( bandId, ordinal + 1 );
				}
			}
		}
		for ( const child of childNodes( node ) ) {
			walk( child );
		}
		pieceContext = outerPiece;
		if ( pushedFrame ) {
			sectionStack.pop();
		}
	};
	walk( root );
	return pass.entries.length === 0 && ! pass.headerSticky
		? { headerSticky: false, entries: [] }
		: pass;
}

export function analyzeDesignInput( input: DesignFetchInput ): ForgeDesign {
	const cssText = input.css.join( '\n' );
	// The site's OWN sheets carry the design language; the full cascade is the
	// fallback for a source whose design lives in a plugin (a builder-only
	// theme). See `DesignFetchInput.designCss` / `inlineCss`.
	const designSheets = [ ...( input.designCss ?? [] ), ...( input.inlineCss ?? [] ) ];
	const designText = designSheets.length > 0 ? designSheets.join( '\n' ) : cssText;
	const roles: Record< string, string > = {};
	const confidence: Record<string, RoleConfidence> = {};
	const varHits: Record<string, { value: string; role: string }> = {};
	let designCtaStyle: { padding?: string; radius?: string } | undefined;

	const collectRoles = ( source: string ): void => {
		for ( const match of source.matchAll( CSS_VAR_RE ) ) {
			const name = match[ 1 ];
			const raw = match[ 2 ].trim();
			if ( ! COLOR_VALUE_RE.test( raw ) ) {
				continue;
			}
			const value = normalizeColor( raw );
			if ( ! value ) {
				continue;
			}
			let role: string | undefined;
			// Elementor globals first (--e-global-color-primary → accent).
			const elementor = /^--e-global-color-([\w-]+)$/i.exec( name );
			if ( elementor ) {
				role = ELEMENTOR_ROLE_NAMES[ elementor[ 1 ].toLowerCase() ] ?? `custom-${ elementor[ 1 ].toLowerCase() }`;
			} else {
				for ( const [ candidate, regex ] of Object.entries( VAR_ROLE_HINTS ) ) {
					if ( regex.test( name ) ) {
						role = candidate;
						break;
					}
				}
			}
			if ( role && ! roles[ role ] ) {
				roles[ role ] = value;
				confidence[ role ] = 'high';
				varHits[ role ] = { value, role };
			}
		}
	};

	// 1. CSS custom properties with role hints — the highest-quality signal.
	//    DESIGN-ORIGIN sheets only: a plugin's UI theme must not fill a role the
	//    site left unset (that is how a chat widget's `--…-color-surface`
	//    recoloured a purple/white brand). Plugin sheets are read only when the
	//    site's own sheets yielded NO roles at all (a builder-only theme).
	collectRoles( designText );
	if ( Object.keys( roles ).length === 0 && designText !== cssText ) {
		collectRoles( cssText );
	}

	// 1b. The untouched-builder-default override: when the var role is one
	// of the builder's stock primaries, the theme was never customized and
	// the dominant CTA color IS the brand accent (jayainc: the global
	// primary stays #6ec1e4 while every button renders #fccd0f).
	if ( roles.accent && DEFAULT_BUILDER_PRIMARIES.has( roles.accent ) ) {
		const cta = dominantCtaColor( designText ) ?? dominantCtaColor( cssText );
		if ( cta && cta !== roles.accent ) {
			roles.accent = cta;
			confidence.accent = 'high';
			varHits.accent = { value: cta, role: 'accent' };
		}
	}

	// 1c. The CTA role — the fill the source's actual BUTTON elements wear
	// (element coverage beats rule frequency: jayainc's buttons are all
	// mikado-yellow while the accent-colored rules outnumber them in the
	// raw CSS). Separate from `accent`, which stays the text-accent.
	// The button metrics (padding/radius) ride along — the rebuilt
	// .ds-button must wear the source's own shape (jayainc: 14px 43px
	// pill, not the template's 8px 16px square).
	if ( input.html ) {
		const ctaMetrics = dominantCtaFillFromHtml( input );
		if ( ctaMetrics ) {
			roles.cta = ctaMetrics.fill;
			confidence.cta = 'high';
			designCtaStyle = {
				padding: ctaMetrics.padding,
				// A pill (1600px) is a pill — cap so the token stays sane.
				radius: ctaMetrics.radius ? ( parseFloat( ctaMetrics.radius ) > 999 ? '999px' : ctaMetrics.radius ) : undefined,
			};
		}
	}

	// 2. Frequency + saturation heuristics fill the confident gaps.
	const frequencies = colorFrequencies( designText );
	if ( frequencies.size === 0 && designText !== cssText ) {
		for ( const [ value, count ] of colorFrequencies( cssText ) ) {
			frequencies.set( value, count );
		}
	}
	const ranked = [ ...frequencies.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] );
	const unassigned: string[] = [];
	const seen = new Set( Object.values( roles ) );
	const saturated = ranked.filter( ( [ value ] ) => saturationOf( value ) >= 45 && lightnessOf( value ) > 20 && lightnessOf( value ) < 85 );
	const neutrals = ranked.filter( ( [ value ] ) => saturationOf( value ) < 12 );
	if ( ! roles.accent && saturated.length > 0 ) {
		roles.accent = saturated[ 0 ][ 0 ];
		confidence.accent = 'medium';
		seen.add( roles.accent );
	}
	if ( ! roles.text && neutrals.length > 0 ) {
		const bodyGray = neutrals.find( ( [ value ] ) => lightnessOf( value ) <= 70 && lightnessOf( value ) >= 15 );
		if ( bodyGray ) {
			roles.text = bodyGray[ 0 ];
			confidence.text = 'medium';
			seen.add( roles.text );
		}
	}
	if ( ! roles.surface ) {
		const light = neutrals.find( ( [ value ] ) => lightnessOf( value ) >= 95 );
		roles.surface = light ? light[ 0 ] : '#ffffff';
		confidence.surface = light ? 'medium' : 'low';
		seen.add( roles.surface );
	}
	if ( ! roles[ 'field.border' ] && neutrals.length > 0 ) {
		const border = neutrals.find( ( [ value ] ) => lightnessOf( value ) >= 70 && lightnessOf( value ) <= 92 );
		if ( border ) {
			roles[ 'field.border' ] = border[ 0 ];
			confidence[ 'field.border' ] = 'medium';
			seen.add( roles[ 'field.border' ] );
		}
	}
	for ( const [ value ] of ranked ) {
		if ( unassigned.length >= 12 || seen.has( value ) ) {
			continue;
		}
		unassigned.push( value );
		seen.add( value );
	}

	// 3. Typography, spacing, radii, shadows.
	// @font-face blocks are load evidence, not usage — they inflate
	// local google-fonts sheets (roboto.css carries ~5 faces) and flip the
	// ranking away from the families elements actually wear.
	const cssForFamilies = designText.replace( /@font-face\s*\{[^{}]*\}/gi, '' );
	const families = familyFrequencies( cssForFamilies ).map( ( entry ) => entry.family );
	// The body-selector rule is the authoritative body family (later rules
	// win) — the frequency ranking miscounts builder-default families that
	// sit unused in Elementor's typography tokens (jayainc: `roboto` is a
	// token-layer leftover while the body really renders Rubik). The
	// h1-h6 rule is the authoritative DISPLAY family the same way.
	const bodyRuleFamily = ( bodyRuleFact( designText, 'font-family' ) ?? bodyRuleFact( cssText, 'font-family' ) )?.split( ',' )[ 0 ].trim().replace( /^["']|["']$/g, '' ).toLowerCase();
	const headingRuleFamily = ( headingRuleFact( designText, 'font-family' ) ?? headingRuleFact( cssText, 'font-family' ) )?.split( ',' )[ 0 ].trim().replace( /^["']|["']$/g, '' ).toLowerCase();
	const bodyFamily = bodyRuleFamily && ! GENERIC_FAMILIES.has( bodyRuleFamily ) ? bodyRuleFamily : families[ 1 ];
	const headingFamily = headingRuleFamily && ! GENERIC_FAMILIES.has( headingRuleFamily ) ? headingRuleFamily : undefined;
	const displayFamily = headingFamily ?? ( families[ 0 ] && families[ 0 ] !== bodyFamily ? families[ 0 ] : families.find( ( family ) => family !== bodyFamily ) ?? bodyFamily );
	// The UI face (nav links). Only a MENU rule counts, and a family already
	// serving body or display is not a third role — the nav simply uses it.
	const navFamilies = families.filter( ( family ) => family !== bodyFamily && family !== displayFamily );
	const navRuleFamily = ( navRuleFact( designText, 'font-family' ) ?? navRuleFact( cssText, 'font-family' ) )?.split( ',' )[ 0 ].trim().replace( /^["']|["']$/g, '' ).toLowerCase();
	const uiFamily =
		navRuleFamily && ! GENERIC_FAMILIES.has( navRuleFamily ) && navRuleFamily !== bodyFamily && navRuleFamily !== displayFamily
			? navRuleFamily
			: undefined;
	// The ACCENT face: the family the source uses on a marked heading but not on
	// the body, the display role or the menu (monicarajiv: Dancing Script on
	// `h3.alt-font`). A CLASS carries it, so it becomes a token the builder’s
	// own utility can point at — a per-level fact cannot, because a band can
	// hold a Dancing Script `h3.alt-font` beside a Karma `h3`.
	// An ICON font is never a typeface (see `ICON_FAMILY`) — `familyFrequencies`
	// already drops them, so this list is typefaces only.
	const accentFamily = families.find(
		( family ) => family !== bodyFamily && family !== displayFamily && family !== uiFamily && ! ICON_FAMILY.test( family )
	);
	const bodyWeight = bodyRuleFact( designText, 'font-weight' ) ?? bodyRuleFact( cssText, 'font-weight' );
	const designScale = trimScaleLadder( pxValues( designText, FONT_SCALE_PATTERNS ) );
	const scale = designScale.length > 0 ? designScale : trimScaleLadder( pxValues( cssText, FONT_SCALE_PATTERNS ) );
	const designSpacing = trimSpaceLadder( pxValues( designText, SPACE_PATTERNS ) );
	const spacing = designSpacing.length > 0 ? designSpacing : trimSpaceLadder( pxValues( cssText, SPACE_PATTERNS ) );
	const designRadii = trimLadder( pxValues( designText, RADIUS_PATTERNS ), 8 );
	const radii = designRadii.length > 0 ? designRadii : trimLadder( pxValues( cssText, RADIUS_PATTERNS ), 8 );
	const shadows = ( cssText.match( /box-shadow\s*:/gi ) ?? [] ).length;

	// The section-background pass (117 §2) — the per-band theming data the
	// scaffold bakes into sections.generated.ts. Elementor is authoritative
	// when present. When it is not (WPBakery, Divi, Bricks, Gutenberg,
	// Flatsome, plain HTML), the vendor-agnostic OUTLINE becomes the band
	// model instead: without this the rebuild has no band surfaces at all and
	// renders template defaults (virtuallyjamaica.com's red #dd3333 hero came
	// out #f5f5f4, 2026-11-09). The renderer maps outline bands positionally,
	// which `bandSource` tells it to do.
	const elementorSections = input.html ? analyzeSections( input ) : undefined;
	const comparisonById = input.html ? comparisonFactsById( input.html ) : {};
	const outline = input.html ? bandOutline( input ) : {};
	const outlineBands = promoteOutlineBands( outline.outline );
	// A TRUNCATED Elementor list is worse than the outline: the renderer themes
	// positionally, so a 2-of-9 list mis-themes every band after the second and
	// the geometry/text passes measure nothing past it. The section pass keeps
	// only bands that STATE a fact, and an Elementor container page is mostly
	// transparent, unpadded bands (eca.directory: 2 kept of 9). Use it only when
	// it covers the whole band list; otherwise keep the vendor-agnostic outline.
	const useElementorSections =
		elementorSections !== undefined &&
		elementorSections.length > 0 &&
		( outlineBands.length === 0 || elementorSections.length >= outlineBands.length );
	const sections = ( useElementorSections ? elementorSections : outlineBands ).map( ( section ) => {
		// The comparison matrix is recorded per ID so it reaches BOTH band models
		// (see `comparisonFactsById`) — the outline bands never see it otherwise.
		const comparison = section.id ? comparisonById[ section.id ] : undefined;
		return comparison && ! section.comparison ? { ...section, comparison } : section;
	} );
	const bandSource = useElementorSections
		? 'sections'
		: sections.length > 0
			? 'outline'
			: undefined;

	return {
		mode: 'rebuild',
		source: { url: input.url, analyzedAt: new Date().toISOString() },
		concept: conceptFor( roles, displayFamily, bodyFamily ),
		palette: { roles, unassigned, confidence },
		typography: {
			display: displayFamily,
			body: bodyFamily,
			// A THIRD family only when the source really wears one (a menu face);
			// absent → the nav keeps the body family, as before.
			...( uiFamily ? { ui: uiFamily } : {} ),
			...( accentFamily ? { accent: accentFamily } : {} ),
			scalePx: scale.length > 0 ? scale : [ 14, 16, 20, 28, 40 ],
			bodyWeight,
		},
		spacing: { scalePx: spacing.length > 0 ? spacing : [ 4, 8, 16, 24, 48 ] },
		radii: { valuesPx: radii },
		shadows: { count: shadows },
		components: componentVocabulary( input.html ),
		modes: { dark: 'auto', contrast: 'auto' },
		// The section-background pass (117 §2) — the per-band theming data the
		// scaffold bakes into sections.generated.ts. Elementor sections win;
		// otherwise the promoted outline bands (above) drive rendering.
		sections,
		bandSource,
		// Proposal 137 — the vendor-agnostic band OUTLINE. Kept for provenance
		// (adapter, `via`, measured columns) even when it also became
		// `sections`; absent for Elementor sites.
		...( input.html ? outline : {} ),
		chrome: input.html ? analyzeChrome( input ) : undefined,
		behavior: input.html ? analyzeScrollBehavior( input ) : undefined,
		// The builder's PER-ELEMENT rules recovered from its own <style> blocks
		// (lib/element-css.ts): the layout the class conventions cannot express —
		// gap heights, column padding, element widths. Without them the rebuild
		// re-derives the box and loses it.
		elementCss: input.html ? extractElementCss( input.html ) : undefined,
		ctaStyle: designCtaStyle,
		adaptation: {
			keep: [
				'The palette roles, type pairing, and spacing rhythm — the design language, not the pixels.',
				'Component vocabulary hints (buttons, cards, nav) as a checklist, not as markup.',
			],
			replace: [
				'All copy, imagery, logos, and distinctive artwork with the customer\'s own content.',
				'Fonts with licensed equivalents unless the source font is verifiably self-hostable.',
			],
			remix: [
				'Shift the accent hue by roughly 10 degrees and pick the customer\'s own brand neutrals — visibly theirs, not a copy.',
				'Let the customer\'s real content (products, posts, pages) drive the layout; apply the language to it.',
			],
			licensingNote:
				'Inspired-by analysis: no source CSS, HTML, copy, or assets were copied. Verify the source license before any closer adaptation.',
			attribution: [ `Source: ${ input.url }` ],
		},
	};
}

/** Normalize a CSS color value to lowercase hex; undefined when unparseable. */
/** The CSS named colors themes actually use for buttons (white/black and
 * friends) — the chrome ink extraction reads `color: white` declarations. */
const NAMED_COLORS: Record<string, string> = {
	white: '#ffffff',
	black: '#000000',
	red: '#ff0000',
	green: '#008000',
	blue: '#0000ff',
	yellow: '#ffff00',
	orange: '#ffa500',
	gray: '#808080',
	grey: '#808080',
	silver: '#c0c0c0',
	gold: '#ffd700',
};

export function normalizeColor( value: string ): string | undefined {
	const trimmed = value.trim();
	const named = NAMED_COLORS[ trimmed.toLowerCase() ];
	if ( named ) {
		return named;
	}
	let hex = /^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.exec( trimmed )?.[ 0 ];
	if ( hex ) {
		return expandHex( hex ).toLowerCase();
	}
	const rgb = /^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i.exec( trimmed );
	if ( rgb ) {
		return rgbToHex( Number( rgb[ 1 ] ), Number( rgb[ 2 ] ), Number( rgb[ 3 ] ) ).toLowerCase();
	}
	const hsl = /^hsla?\(\s*([\d.]+)\s*,\s*([\d.]+)%\s*,\s*([\d.]+)%/i.exec( trimmed );
	if ( hsl ) {
		return hslToHex( Number( hsl[ 1 ] ), Number( hsl[ 2 ] ), Number( hsl[ 3 ] ) ).toLowerCase();
	}
	return undefined;
}

// -- token mapping (114 §3.3) -------------------------------------------------

/** Analyze a built site's CSS bundle — the verify-side extraction (no HTML). */
export function analyzeBuiltCss( css: string, url: string ): ForgeDesign {
	return analyzeDesignInput( { url, html: '', css: [ css ] } );
}

/**
 * Derive the flat `--forge-*` token overrides from a design block (the
 * tokens_apply v2 mapping). Accent-ink is luminance-derived (white/black),
 * the text role lands on ink, and muted picks a mid-gray from the
 * unassigned pool — the contrast gate then audits every rendered pair.
 */
export function designToTokens( design: ForgeDesign ): Record<string, string> {
	const tokens: Record<string, string> = {};
	const { roles } = design.palette;
	if ( roles.accent ) {
		tokens.accent = roles.accent;
		// Accent ink by contrast, not by a lightness threshold: whichever of
		// white/black renders better against THIS accent wins (the audit then
		// confirms the result — for #6ec1e4 black is the only AA option).
		const whiteRatio = contrast( '#ffffff', roles.accent ) ?? 0;
		const blackRatio = contrast( '#111111', roles.accent ) ?? 0;
		tokens[ 'accent-ink' ] = whiteRatio >= blackRatio ? '#ffffff' : '#111111';
		// The keyboard FOCUS indicator is the accent unless the source states its
		// own. Leaving it unset hands focus styling to the UA default, which on a
		// dark brand surface can be invisible (WCAG 2.4.11 / 1.4.11).
		tokens[ 'focus-ring' ] = roles[ 'focus-ring' ] ?? roles.accent;
		if ( ! roles[ 'accent-hover' ] ) {
			// Proposal 172 §5 Phase 1 (the remaining derivation): a hover tint of the
			// accent, 8% L in HSL — visible but quiet. The composition token contract
			// counts an absent accent-hover as a missing optional role, and the DTCG
			// semantic layer is the machine-readable design contract importers bind.
			const hover = darkenHex( roles.accent, 8 );
			if ( hover ) {
				tokens[ 'accent-hover' ] = hover;
			}
		}
	}
	if ( roles[ 'accent-hover' ] ) {
		// A source that states a hover tint keeps it (and profile.tokens still wins).
		tokens[ 'accent-hover' ] = roles[ 'accent-hover' ];
	}
	if ( roles.text ) {
		tokens.ink = roles.text;
	}
	if ( roles.surface ) {
		tokens.surface = roles.surface;
	}
	if ( roles[ 'field.border' ] ) {
		// The functional border role feeds line-strong (the 3:1-audited input
		// border token, mirroring the ADS line-strong additive) — decorative
		// hairlines keep the template default line.
		tokens[ 'line-strong' ] = roles[ 'field.border' ];
	}
	if ( roles.cta ) {
		// The CTA fill (121 §5): the actual button background the source
		// wears — often distinct from the text accent (jayainc: yellow
		// buttons, cyan accents). cta-ink by contrast, like accent-ink;
		// a gradient's dominant END color drives the ink decision.
		tokens.cta = roles.cta;
		const ctaHex = normalizeColor( roles.cta ) ?? ( roles.cta.includes( 'gradient' ) ? normalizeColor( lastColorOf( roles.cta ) ?? '' ) : undefined );
		if ( ctaHex ) {
			const whiteRatio = contrast( '#ffffff', ctaHex ) ?? 0;
			const blackRatio = contrast( '#111111', ctaHex ) ?? 0;
			tokens[ 'cta-ink' ] = whiteRatio >= blackRatio ? '#ffffff' : '#111111';
		}
	}
	// The source button shape (121 §5) — padding + radius ride the same
	// harvest so the rebuilt buttons match the source's (jayainc: the
	// 14px 43px pill, not the template default).
	if ( design.ctaStyle?.padding ) {
		tokens[ 'cta-pad' ] = design.ctaStyle.padding;
	}
	if ( design.ctaStyle?.radius ) {
		tokens[ 'cta-radius' ] = design.ctaStyle.radius;
	}
	const grays = design.palette.unassigned.filter( ( value ) => {
		const hex = normalizeColor( value );
		return hex !== undefined && saturationOf( hex ) < 12;
	} );
	const muted = grays.find( ( value ) => lightnessOf( value ) >= 35 && lightnessOf( value ) <= 65 );
	if ( muted ) {
		tokens.muted = muted;
	}
	if ( design.typography.display ) {
		tokens[ 'font-display' ] = `'${ design.typography.display }', ${ DEFAULT_FONT_STACK }`;
	}
	if ( design.typography.accent ) {
		// The class-driven accent face (`alt-font`). Falls back to the display
		// face in the stylesheet, so an absent token is inert.
		tokens[ 'font-accent' ] = `'${ design.typography.accent }', ${ DEFAULT_FONT_STACK }`;
	}
	if ( design.typography.ui ) {
		// The nav/menu face, when the source wears a distinct one. It falls back
		// to the body face in the stylesheet, so an absent token is inert.
		tokens[ 'font-ui' ] = `'${ design.typography.ui }', ${ DEFAULT_FONT_STACK }`;
	}
	if ( design.typography.body ) {
		// Always emit the body font — even when body === display the body
		// token must not fall through to the system stack (a single-family
		// source like jayainc renders BOTH roles in Rubik).
		tokens.font = `'${ design.typography.body }', ${ DEFAULT_FONT_STACK }`;
	}
	if ( design.typography.bodyWeight ) {
		// The source body's real weight (jayainc: 300 — the rebuilt 400
		// default reads visibly bolder than the source everywhere).
		tokens[ 'body-weight' ] = design.typography.bodyWeight;
	}
	const scale = design.typography.scalePx;
	if ( scale.length > 0 ) {
		// Banded ranking (117 §5 + jayainc's dense harvest): the top-down
		// ranking pinned h1 to the largest harvested value — a 52-value
		// builder harvest made that a 128px banner and body text 64px.
		// Read each band off the ladder instead: body/small from the reading
		// band (first in band — the source's actual body size), headings
		// from their band centers (representatives, dense-ladder-safe).
		// The micro-text band centers on 10px — a first-value pick lands on
		// 8px (a hidden/micro element size) and makes every scale-small
		// consumer unreadable (jayainc's topbar rendered at 8px).
		const small = centerOfBand( scale, 8, 12 ) ?? firstInBand( scale, SCALE_BANDS.small[ 0 ], SCALE_BANDS.small[ 1 ] ) ?? scale[ 0 ];
		const body =
			( typeof design.typography.bodyPx === 'number' && design.typography.bodyPx >= 10 && design.typography.bodyPx <= 28
				? design.typography.bodyPx
				: undefined ) ??
			firstInBand( scale, SCALE_BANDS.body[ 0 ], SCALE_BANDS.body[ 1 ] ) ??
			firstInBand( scale, 13, 24 ) ??
			16;
		const h3 = centerOfBand( scale, SCALE_BANDS.card[ 0 ], SCALE_BANDS.card[ 1 ] ) ?? nextStep( scale, body + 6, 40 ) ?? body + 8;
		const h2 = centerOfBand( scale, SCALE_BANDS.section[ 0 ], SCALE_BANDS.section[ 1 ] ) ?? nextStep( scale, h3 + 8, 76 ) ?? h3 + 12;
		const h1 = centerOfBand( scale, SCALE_BANDS.hero[ 0 ], SCALE_BANDS.hero[ 1 ] ) ?? nextStep( scale, h2 + 12, 128 ) ?? scale[ scale.length - 1 ];
		tokens[ 'scale-h1' ] = `${ h1 }px`;
		tokens[ 'scale-h2' ] = `${ h2 }px`;
		tokens[ 'scale-h3' ] = `${ h3 }px`;
		tokens[ 'scale-body' ] = `${ body }px`;
		tokens[ 'scale-small' ] = `${ small }px`;
	}
	const space = design.spacing.scalePx;
	if ( space.length > 0 ) {
		// Banded spacing (jayainc's 46-value harvest): the bottom/top slice
		// baked space-4 as 104px. Read each rhythm band off the ladder —
		// xs/sm/md/lg/xl representatives — so the rebuilt rhythm stays a
		// rhythm.
		const xs = centerOfBand( space, SPACE_BANDS.xs[ 0 ], SPACE_BANDS.xs[ 1 ] ) ?? firstInBand( space, 2, 8 ) ?? space[ 0 ];
		const sm = centerOfBand( space, SPACE_BANDS.sm[ 0 ], SPACE_BANDS.sm[ 1 ] ) ?? nextStep( space, xs, 14 ) ?? xs + 4;
		const md = centerOfBand( space, SPACE_BANDS.md[ 0 ], SPACE_BANDS.md[ 1 ] ) ?? nextStep( space, sm + 4, 22 ) ?? sm + 8;
		const lg = centerOfBand( space, SPACE_BANDS.lg[ 0 ], SPACE_BANDS.lg[ 1 ] ) ?? nextStep( space, md + 8, 44 ) ?? md + 12;
		const xl = centerOfBand( space, SPACE_BANDS.xl[ 0 ], SPACE_BANDS.xl[ 1 ] ) ?? nextStep( space, lg + 12, 100 ) ?? lg + 20;
		tokens[ 'space-1' ] = `${ xs }px`;
		tokens[ 'space-2' ] = `${ sm }px`;
		tokens[ 'space-3' ] = `${ md }px`;
		tokens[ 'space-4' ] = `${ lg }px`;
		tokens[ 'space-5' ] = `${ xl }px`;
	}
	const radii = design.radii.valuesPx;
	if ( radii.length > 0 ) {
		tokens.radius = `${ radii[ 0 ] }px`;
		tokens[ 'radius-lg' ] = `${ radii[ Math.min( radii.length - 1, 1 ) ] ?? radii[ 0 ] }px`;
	}
	return tokens;
}

export const DEFAULT_FONT_STACK = "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif";

// -- adaptation + contrast fixes (114 §3.5) ----------------------------------

/** One suggested token substitution from the design's own unassigned pool. */
export interface ContrastFix {
	/** The token key that fails (e.g. 'ink'). */
	token: string;
	/** The failing pair label. */
	label: string;
	ratio: number;
	/** Replacement value from the unassigned pool (undefined when none fits). */
	suggested?: string;
	/** Contrast the suggestion would render. */
	suggestedRatio?: number;
}

/**
 * For each failing rendered pair, find the best replacement for the
 * foreground from the design's unassigned pool — the source's own palette
 * fixes its own contrast (114 §3.5; the #7a7a7a → #444444 class of fix).
 */
export function suggestContrastFixes(
	design: ForgeDesign,
	failures: Array<{ token: string; label: string; ratio: number; background: string; required: number }>
): ContrastFix[] {
	const pool = design.palette.unassigned
		.map( normalizeColor )
		.filter( ( value ): value is string => value !== undefined );
	return failures.map( ( failure ) => {
		let best: string | undefined;
		let bestRatio = 0;
		let bestDistance = Number.POSITIVE_INFINITY;
		for ( const candidate of pool ) {
			const ratio = contrast( candidate, failure.background );
			if ( ratio === undefined || ratio < failure.required ) {
				continue;
			}
			const distance = colorDistance( candidate, failure.background );
			if ( ratio > bestRatio || ( ratio === bestRatio && distance < bestDistance ) ) {
				best = candidate;
				bestRatio = ratio;
				bestDistance = distance;
			}
		}
		return {
			token: failure.token,
			label: failure.label,
			ratio: failure.ratio,
			suggested: best,
			suggestedRatio: best ? bestRatio : undefined,
		};
	} );
}

/** WCAG contrast between two hex colors (undefined when unparseable). */
export function contrast( fg: string, bg: string ): number | undefined {
	const l1 = luminance( fg );
	const l2 = luminance( bg );
	if ( l1 === undefined || l2 === undefined ) {
		return undefined;
	}
	const [ light, dark ] = l1 >= l2 ? [ l1, l2 ] : [ l2, l1 ];
	return ( light + 0.05 ) / ( dark + 0.05 );
}

function luminance( hex: string ): number | undefined {
	const normalized = normalizeColor( hex );
	if ( ! normalized ) {
		return undefined;
	}
	const [ r, g, b ] = hexToRgb( normalized ).map( ( c ) => {
		const s = c / 255;
		return s <= 0.04045 ? s / 12.92 : Math.pow( ( s + 0.055 ) / 1.055, 2.4 );
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

// -- parity scoring (114 §3.6, forge verify) ---------------------------------

export interface ParityMetrics {
	roleDistance: number;
	familyOverlap: number;
	scaleOverlap: number;
	spacingOverlap: number;
	conceptMatch: number;
}

export interface ParityReport {
	source: { url: string; analyzedAt: string };
	target: { url: string; analyzedAt: string };
	metrics: ParityMetrics;
	/** 0–1 language-parity score (1 = identical language, 0 = unrelated). */
	score: number;
	pass: boolean;
	threshold: number;
}

function overlap( a: number[], b: number[] ): number {
	if ( a.length === 0 || b.length === 0 ) {
		return 0;
	}
	const setA = new Set( a.map( Math.round ) );
	const setB = new Set( b.map( Math.round ) );
	const intersection = [ ...setA ].filter( ( value ) => setB.has( value ) ).length;
	return intersection / Math.max( setA.size, setB.size );
}

/** Compare two family lists (first-name match on lowercase). */
function familyOverlapOf( a: Array<string | undefined>, b: Array<string | undefined> ): number {
	const setA = new Set( a.filter( ( value ): value is string => Boolean( value ) ).map( ( value ) => value.toLowerCase().split( ' ' )[ 0 ] ) );
	const setB = new Set( b.filter( ( value ): value is string => Boolean( value ) ).map( ( value ) => value.toLowerCase().split( ' ' )[ 0 ] ) );
	if ( setA.size === 0 || setB.size === 0 ) {
		return 0;
	}
	const intersection = [ ...setA ].filter( ( value ) => setB.has( value ) ).length;
	return intersection / Math.max( setA.size, setB.size );
}

/**
 * The language-parity score: how faithfully the built site's design
 * language carries the source's. Deliberately NOT pixel parity — role
 * distance, family/scale/spacing overlap, and the deterministic concept
 * signature only (114 §3.6). Thresholds are per-invocation, default 0.6.
 */
export function scoreParity( source: ForgeDesign, target: ForgeDesign, threshold: number = 0.6 ): ParityReport {
	const roles = [ 'accent', 'text', 'surface', 'field.border' ];
	const distances: number[] = [];
	for ( const role of roles ) {
		const a = source.palette.roles[ role ];
		const b = target.palette.roles[ role ];
		if ( a && b ) {
			distances.push( colorDistance( a, b ) );
		} else if ( a || b ) {
			distances.push( 1 ); // role present on one side only — full distance.
		}
	}
	const roleDistance = distances.length > 0 ? distances.reduce( ( sum, value ) => sum + value, 0 ) / distances.length : 1;
	const familyOverlap = familyOverlapOf(
		[ source.typography.display, source.typography.body ],
		[ target.typography.display, target.typography.body ]
	);
	const scaleOverlap = overlap( source.typography.scalePx, target.typography.scalePx );
	const spacingOverlap = overlap( source.spacing.scalePx, target.spacing.scalePx );
	const conceptMatch = conceptSignature( source ) === conceptSignature( target ) ? 1 : 0;

	const score =
		( 1 - roleDistance ) * 0.45 +
		familyOverlap * 0.2 +
		scaleOverlap * 0.15 +
		spacingOverlap * 0.1 +
		conceptMatch * 0.1;
	return {
		source: source.source,
		target: target.source,
		metrics: { roleDistance, familyOverlap, scaleOverlap, spacingOverlap, conceptMatch },
		score: Math.round( score * 1000 ) / 1000,
		pass: score >= threshold,
		threshold,
	};
}

// -- band continuity (124 §7) -------------------------------------------------

/** One adjacent-band transition seam — the source's own hard cut, or the
 * symptom of a band the rebuild dropped/mis-analyzed. */
export interface BandSeam {
	fromId?: string;
	toId?: string;
	/** The edge colors that failed to meet. */
	fromEdge?: string;
	toEdge?: string;
	/** CIE76 ΔE between the two edge colors (0 = identical). */
	distance: number;
}

/** Color tokens of a gradient/color string, in declaration order. */
function gradientStops( value: string | undefined ): string[] {
	if ( ! value ) {
		return [];
	}
	const stops: string[] = [];
	const re = /#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})\b|rgba?\([^)]*\)/gi;
	for ( const match of value.matchAll( re ) ) {
		const hex = normalizeColor( match[ 0 ] );
		if ( hex ) {
			stops.push( hex );
		}
	}
	return stops;
}

/** A band's visual edges (the colors its top/bottom meet its neighbors
 * with): the gradient's first/last stops, or the flat color both ways.
 * Photo-only bands (bgImage without a color) have no comparable edges. */
export function bandEdgeColors( section: ForgeSection ): { start?: string; end?: string } {
	const stops = gradientStops( section.bgGradient );
	if ( stops.length >= 2 ) {
		return { start: stops[ 0 ], end: stops[ stops.length - 1 ] };
	}
	if ( stops.length === 1 ) {
		return { start: stops[ 0 ], end: stops[ 0 ] };
	}
	if ( section.bgColor && section.bgColor !== 'transparent' ) {
		const color = normalizeColor( section.bgColor );
		if ( color ) {
			return { start: color, end: color };
		}
	}
	return {};
}

/** Raw CIE76 ΔE (0–441) between two hex colors. */
function rawDeltaE( a: string, b: string ): number | undefined {
	try {
		const [ r1, g1, b1 ] = hexToRgb( a );
		const [ r2, g2, b2 ] = hexToRgb( b );
		return Math.sqrt( ( r1 - r2 ) ** 2 + ( g1 - g2 ) ** 2 + ( b1 - b2 ) ** 2 );
	} catch {
		return undefined;
	}
}

/** The source's adjacent-band transition report: seams where band N's end
 * color does not meet band N+1's start color (ΔE > 25 — a visible hard
 * cut). Photo bands and unparseable colors are never compared. The seams
 * are the source's OWN cuts — the verify gate treats any built/source
 * MISMATCH of this signature as the defect, never the cuts themselves. */
export function analyzeBandContinuity( sections: ForgeSection[] ): BandSeam[] {
	const seams: BandSeam[] = [];
	for ( let index = 1; index < sections.length; index++ ) {
		const previous = bandEdgeColors( sections[ index - 1 ] );
		const next = bandEdgeColors( sections[ index ] );
		if ( ! previous.end || ! next.start ) {
			continue;
		}
		const distance = rawDeltaE( previous.end, next.start );
		if ( distance === undefined ) {
			continue;
		}
		if ( distance > 25 ) {
			seams.push( {
				fromId: sections[ index - 1 ].id,
				toId: sections[ index ].id,
				fromEdge: previous.end,
				toEdge: next.start,
				distance: Math.round( distance ),
			} );
		}
	}
	return seams;
}

/** One built band wrap (the DesignRenderer marks each wrap with its source
 * section id — the verify gate matches on it). */
export interface BuiltBand {
	id?: string;
	bg?: string;
	bgImage?: string;
	padding?: string;
}

/** Extract the built page's band wraps from its HTML (static or server
 * output). The wrap's inline style carries the baked theme background. */
export function builtBandsOf( html: string ): BuiltBand[] {
	const bands: BuiltBand[] = [];
	const seen = new Set<string>();
	const scopedPadding = scopedPaddingOf( html );
	// Attribute ORDER is not part of the contract. The renderer emits
	// `data-section="<kind>" data-section-id="<id>" id=… class=… style=…`, so a
	// positional regex that expects `data-section-id` immediately after `<div`
	// silently matches NOTHING and every band is reported as dropped. Match the
	// tag, then read its attributes independently. The FIRST tag per id wins:
	// the outermost wrapper carries the background, and nested elements repeat
	// the id.
	//
	// The tag NAME is not part of the contract either: the renderer emits a
	// `<div>` wrapper, but a RAW band keeps the source's own element (an
	// Elementor band is a `<section>`). Matching only `div` reported every raw
	// band as dropped while its box geometry and colour both passed.
	for ( const match of html.matchAll( /<(?:div|section|article|main)\b[^>]*>/gi ) ) {
		const attributes = match[ 0 ];
		const id = /\bdata-section-id="([^"]*)"/i.exec( attributes )?.[ 1 ];
		if ( ! id || seen.has( id ) ) {
			continue;
		}
		seen.add( id );
		const style = /\bstyle="([^"]*)"/i.exec( attributes )?.[ 1 ] ?? '';
		const bg = /(?:^|;)background:\s*([^";]+)/i.exec( style )?.[ 1 ];
		const bgImage = /(?:^|;)background-image:\s*url\(['"]?([^'"\)]+)['"]?\)/i.exec( style )?.[ 1 ];
		const padding = /(?:^|;)padding:\s*([^";]+)/i.exec( style )?.[ 1 ];
		bands.push( {
			id,
			bg: bg?.trim(),
			bgImage: bgImage?.trim(),
			padding: padding?.trim() ?? scopedPadding.get( id ),
		} );
	}
	return bands;
}

/** The band-flow verify gate: every source band with visual facts must
 * render in the built page carrying the baked background (a dropped band
 * is exactly the failure the source's continuous flow depends on). */
export interface BandFlowReport {
	/** Source bands (with band facts) missing from the built page. */
	dropped: string[];
	/** Bands whose built background/padding differs from the baked theme. */
	mismatched: Array<{ id: string; expected: string; actual?: string }>;
	/** The source's own adjacent-band seams (informational). */
	seams: BandSeam[];
}

function normalizeBg( value: string | undefined ): string {
	return ( value ?? '' ).replace( /\s+/g, ' ' ).trim().toLowerCase();
}

/** A band padding as comparable text — a device-scoped map compares on its
 * desktop value, which is what the unqueried built rule carries. */
function paddingText( value: ForgeSection[ 'padding' ] ): string {
	return typeof value === 'string' ? value : ( value?.desktop ?? '' );
}

export function verifyBandFlow(
	sourceSections: ForgeSection[],
	builtHtml: string,
	localizedMedia?: Map<string, string>
): BandFlowReport {
	const builtById = new Map( builtBandsOf( builtHtml ).filter( ( band ) => band.id ).map( ( band ) => [ band.id as string, band ] ) );
	const dropped: string[] = [];
	const mismatched: BandFlowReport[ 'mismatched' ] = [];
	// A localized build renders `/media/<hash>-<slug>.<ext>` in place of the
	// source's absolute URL (Proposal 139). The localizer's report is that
	// URL -> path map, so a mirrored image still satisfies the declared fact.
	const sameImage = ( expected: string, actual?: string ): boolean =>
		actual === expected || ( actual !== undefined && localizedMedia?.get( expected ) === actual );
	for ( const section of sourceSections ) {
		if ( ! section.id ) {
			continue;
		}
		const expectedBg = section.bgGradient ?? ( section.bgColor && section.bgColor !== 'transparent' ? normalizeColor( section.bgColor ) : undefined );
		const expectedImage = section.bgImage;
		const expectedPadding = paddingText( section.padding );
		if ( ! expectedBg && ! expectedImage && ! expectedPadding ) {
			continue; // No visual band facts — nothing to gate.
		}
		const band = builtById.get( section.id );
		if ( ! band ) {
			dropped.push( section.id );
			continue;
		}
		if ( expectedBg && normalizeBg( band.bg ) !== normalizeBg( expectedBg ) ) {
			mismatched.push( { id: section.id, expected: expectedBg, actual: band.bg } );
		}
		if ( expectedImage && ! sameImage( expectedImage, band.bgImage ) ) {
			mismatched.push( { id: section.id, expected: expectedImage, actual: band.bgImage } );
		}
		if ( expectedPadding && ( band.padding ?? '' ).replace( /\s+/g, ' ' ).trim() !== expectedPadding.replace( /\s+/g, ' ' ).trim() ) {
			mismatched.push( { id: section.id, expected: expectedPadding, actual: band.padding } );
		}
	}
	return { dropped, mismatched, seams: analyzeBandContinuity( sourceSections ) };
}

/** Deterministic concept signature: accent hue bucket + the sorted type pair (order-independent). */
function conceptSignature( design: ForgeDesign ): string {
	const accent = design.palette.roles.accent;
	const hue = accent ? hueOf( accent ) : -1;
	const bucket = hue < 0 ? 'none' : hue > 210 || ( hue >= 150 && hue <= 210 ) ? 'cool' : hue < 60 || hue >= 300 ? 'warm' : 'neutral';
	const pair = [ design.typography.display ?? '', design.typography.body ?? '' ]
		.map( ( family ) => family.toLowerCase() )
		.filter( Boolean )
		.sort()
		.join( '+' );
	return `${ bucket }:${ pair || 'none' }`;
}
