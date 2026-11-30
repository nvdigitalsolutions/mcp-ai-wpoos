// SPDX-License-Identifier: MIT
/**
 * @fileoverview Classifies what a RENDERED forged page actually does (Proposal 172).
 *
 * The browser-backed half of the compose gate: it catches a stylesheet that
 * never applied, live dead space under a min-height floor, and element-surface
 * contrast. It refuses to judge geometry when the cascade has not taken effect,
 * because a default-styled page otherwise reads as a correctly declared one.
 */
// ---------------------------------------------------------------------------
// rendered-audit.ts — the browser-backed half of Proposal 172's compose gate.
//
// `composition.ts` is deterministic and browser-free, so it can only check what
// the PROFILE declares. This module classifies what the RENDERED PAGE actually
// does, which is the only way to catch three classes of defect:
//
//   1. CSS never applied     — a deploy whose external bundle 404s or has not
//                              applied renders default-styled, and every
//                              "declared" fact looks satisfied while the page is
//                              wrong. (This exact false reading cost an hour on
//                              virtuallysrilanka, 2026-11-29: `justify-content`
//                              read `flow-start` while the rule was correct.)
//   2. Live dead space       — a `min-height` floor with top-aligned content
//                              leaves the remainder under the copy. Only a
//                              rendered measurement can see how much.
//   3. Element-surface ink   — the same `#7a7a7a` is 4.10:1 on white and 1.75:1
//                              on a dark card. `bandSurface()` cannot answer
//                              which, so the band-type guard cannot use the true
//                              WCAG threshold. Measuring each element's OWN
//                              effective background makes it answerable.
//
// The browser orchestration stays in `scripts/forge.mjs` (it owns Playwright and
// the static server); everything here is pure so it can be asserted in tests.
// ---------------------------------------------------------------------------

import { contrastRatio } from './contrast.ts';
import type { CompositionFinding } from './composition.ts';

/** One band as the browser measured it, in CSS pixels. */
export interface RenderedBand {
	/** `data-section-id` (or the fallback selector text). */
	id: string;
	/** The band's own height. */
	height: number;
	/** Distance from the band's top to the top of its first child box. */
	topGap: number;
	/** Distance from the bottom of its last child box to the band's bottom. */
	bottomGap: number;
}

/** One text element and the surface it actually renders on. */
export interface ContrastSample {
	band: string;
	tag: string;
	/** First few words, for the report. */
	text: string;
	color: string;
	background: string;
	sizePx: number;
	weight: number;
	/** The element's class list — how a repair knows a kicker from body copy. */
	className?: string;
	/**
	 * The surface behind the text is a PHOTO (a `background-image`), so no
	 * contrast verdict is possible from computed styles alone. Skipped rather than
	 * guessed: virtuallysrilanka's contact band paints a full-bleed photo, and
	 * treating it as the page's near-white background produced two false 1.05:1
	 * "failures" on perfectly legible white copy.
	 */
	photo?: boolean;
}

/** What the page reported about its own stylesheets. */
export interface StylesheetState {
	/** `document.styleSheets.length`. */
	sheets: number;
	/** Resolved `--forge-ink` on `:root`; empty string when the bundle is absent. */
	forgeInk: string;
	/** Number of `<link rel=stylesheet>` elements. */
	links: number;
}

/** WCAG 2.2 SC 1.4.3: 3:1 for large text, 4.5:1 otherwise. */
export function requiredContrast( sizePx: number, weight: number ): number {
	const large = sizePx >= 24 || ( sizePx >= 18.66 && weight >= 700 );
	return large ? 3 : 4.5;
}

/**
 * Has the template's stylesheet applied?
 *
 * The `--forge-ink` custom property is defined by the generated token block at
 * the top of `global.css`. When it resolves, the bundle is live; when it is
 * empty the page is default-styled and EVERY other rendered measurement is
 * meaningless — so callers must abort rather than report.
 */
export function checkStylesheetApplied( state: StylesheetState ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	if ( state.links > 0 && state.sheets === 0 ) {
		findings.push( {
			code: 'render.stylesheet-blocked',
			severity: 'error',
			subject: 'document.styleSheets',
			message: `${ state.links } stylesheet link(s) but no readable rules — the CSS was blocked or 404'd. Every rendered measurement below is invalid.`,
		} );
	}
	if ( ! state.forgeInk ) {
		findings.push( {
			code: 'render.css-not-applied',
			severity: 'error',
			subject: '--forge-ink',
			message:
				'`--forge-ink` does not resolve on :root — the template stylesheet has not applied. Measure only after the build id AND the external bundle have loaded.',
		} );
	}
	return findings;
}

/** Dead space tolerated before a band is reported, in CSS pixels. */
export const DEAD_SPACE_FLOOR = 48;
/** A band this close to an edge is aligned to it, not balanced. */
export const EDGE_TOLERANCE = 16;

/**
 * Live balance. A balanced band splits its leftover height; a top-aligned band
 * dumps all of it under the copy — the signature defect this gate exists for
 * (virtuallysrilanka shipped 170-330px on five bands).
 */
export function checkRenderedBalance( bands: ReadonlyArray< RenderedBand > ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	for ( const band of bands ) {
		const dead = Math.max( band.topGap, band.bottomGap );
		const nearEdge = Math.min( band.topGap, band.bottomGap );
		if ( dead <= DEAD_SPACE_FLOOR || nearEdge > EDGE_TOLERANCE ) {
			continue;
		}
		const side = band.topGap < band.bottomGap ? 'below' : 'above';
		findings.push( {
			code: 'render.unbalanced-band',
			severity: 'warn',
			subject: band.id,
			message: `Band \`${ band.id }\` leaves ${ Math.round( dead ) }px of dead space ${ side } its content (top ${ Math.round(
				band.topGap
			) } / bottom ${ Math.round( band.bottomGap ) }) — declare \`valign\` or a matching padding.`,
		} );
	}
	return findings;
}

/**
 * Element-surface contrast. Each sample is judged against the background it
 * actually paints over, at the threshold its own size earns.
 *
 * Duplicates are collapsed per (band, colour, background) so a list of eight
 * paragraphs on one surface yields one finding, not eight.
 */
export function checkRenderedContrast( samples: ReadonlyArray< ContrastSample > ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	const seen = new Set< string >();
	for ( const sample of samples ) {
		if ( sample.photo ) {
			continue;
		}
		const ratio = contrastRatio( sample.color, sample.background );
		if ( ratio === undefined ) {
			continue;
		}
		const required = requiredContrast( sample.sizePx, sample.weight );
		if ( ratio >= required ) {
			continue;
		}
		const key = `${ sample.band }|${ sample.color }|${ sample.background }|${ required }`;
		if ( seen.has( key ) ) {
			continue;
		}
		seen.add( key );
		findings.push( {
			code: 'render.contrast',
			severity: 'error',
			subject: sample.band,
			message: `${ sample.tag } "${ sample.text }" is ${ ratio.toFixed(
				2
			) }:1 (${ sample.color } on ${ sample.background }) at ${ Math.round(
				sample.sizePx
			) }px — below the ${ required }:1 AA minimum for ${ required === 3 ? 'large' : 'normal' } text.`,
		} );
	}
	return findings;
}

export interface RenderedAuditInput {
	stylesheets: StylesheetState;
	bands: ReadonlyArray< RenderedBand >;
	contrast: ReadonlyArray< ContrastSample >;
}

/**
 * Run the rendered checks. When the stylesheet did not apply, the geometry and
 * contrast samples are REPORTED AS INVALID rather than evaluated — a
 * default-styled page fails everything and would bury the real cause.
 */
export function auditRendered( input: RenderedAuditInput ): CompositionFinding[] {
	const style = checkStylesheetApplied( input.stylesheets );
	if ( style.some( ( finding ) => finding.code === 'render.css-not-applied' ) ) {
		return style;
	}
	return [ ...style, ...checkRenderedBalance( input.bands ), ...checkRenderedContrast( input.contrast ) ];
}
