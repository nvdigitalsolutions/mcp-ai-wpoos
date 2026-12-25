// SPDX-License-Identifier: MIT
/**
 * @fileoverview Structural band checks for the visual review (Proposal 228 §3.4).
 *
 * The deterministic, MODEL-FREE half of `forge review`: does the built page
 * carry the bands the design promises, does a band that should show imagery
 * actually show any, and does the heading order hold? On NUGL the design's
 * shop / store / newsletter bands are simply absent and the wire band has no
 * media — a vision model is not needed to say so, and a checklist catches it
 * before a pixel comparison is even run.
 *
 * Two inputs, no browser:
 *   - the expected band inventory: `review.bands[]` on the profile (the
 *     hand-designed page's own list — `bandParity:false` pages have no
 *     `design.outline` to compare against), falling back to `design.outline`
 *     when `bandParity !== false`;
 *   - the built HTML (the rendered page document).
 */

import type { SiteProfile } from './types.ts';
import type { StructuralFinding } from './review.ts';

/** One expected band (the review's own shape, from the profile). */
export interface ExpectedBand {
	name: string;
	selector?: string;
	/** The band must show imagery (image/video) when it renders. */
	media?: boolean;
}

/**
 * The expected band inventory for a profile.
 *
 * Order of preference:
 *   1. `review.bands[]` — the hand-designed page's declared list (authoritative;
 *      `bandParity:false` pages opt out of the outline, so they must say what
 *      they promised);
 *   2. `design.outline` — the vendor-agnostic source outline (when band parity
 *      is on), each entry named by its anchor or `band-<n>`;
 *   3. `design.sections` — the rich Elementor sections (same rule).
 * An empty array means "no expectation" — the caller can still measure the
 * built bands it finds.
 */
export function expectedBands( profile: Pick< SiteProfile, 'review' | 'design' > ): ExpectedBand[] {
	if ( Array.isArray( profile.review?.bands ) && profile.review.bands.length > 0 ) {
		return profile.review.bands.map( ( band ) => ( {
			name: band.name,
			...( band.selector ? { selector: band.selector } : {} ),
			...( band.media ? { media: true } : {} ),
		} ) );
	}
	const bandParity = profile.design?.bandParity !== false;
	if ( ! bandParity ) {
		return [];
	}
	const buckets: Array< { name: string } > = [];
	const outline = Array.isArray( profile.design?.outline ) ? profile.design.outline : [];
	for ( let index = 0; index < outline.length; index++ ) {
		const entry = outline[ index ] as { anchor?: string; id?: string };
		buckets.push( { name: entry.anchor || entry.id || `band-${ index + 1 }` } );
	}
	if ( buckets.length > 0 ) {
		return buckets;
	}
	const sections = Array.isArray( profile.design?.sections ) ? profile.design.sections : [];
	return sections.map( ( section, index ) => ( {
		name: ( section as { anchor?: string; id?: string } ).anchor
			|| ( section as { anchor?: string; id?: string } ).id
			|| `band-${ index + 1 }`,
	} ) );
}

/**
 * Whether the built HTML carries a band matching one expected band.
 *
 * A selector match (when one was declared) is authoritative; otherwise the
 * band NAME (or a slug of it) is looked for in the markup's class list, id,
 * `data-section-id` or `aria-label`. Deliberately loose: a band named `wire`
 * matches `id="wire"`, `class="live-section"` with `id="wire"`, or
 * `aria-label="The world, in motion."` — the names a rebuilt band really
 * carries.
 */
export function bandPresent( html: string, band: ExpectedBand ): boolean {
	const haystack = html.toLowerCase();
	if ( band.selector ) {
		const selector = band.selector.trim();
		if ( matchesSelector( html, selector ) ) {
			return true;
		}
	}
	const name = band.name.trim().toLowerCase();
	if ( ! name ) {
		return false;
	}
	const escaped = name.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	// id, data-section-id, class token, or aria-label/substring.
	const patterns = [
		new RegExp( `(?:id|data-section-id)\\s*=\\s*["']${ escaped }["']`, 'i' ),
		new RegExp( `class\\s*=\\s*["'][^"']*\\b${ escaped }\\b`, 'i' ),
		new RegExp( `aria-label\\s*=\\s*["'][^"']*${ escaped }[^"']*["']`, 'i' ),
	];
	return patterns.some( ( re ) => re.test( haystack ) );
}

/** A minimal class/id/attribute selector match for the built HTML. */
function matchesSelector( html: string, selector: string ): boolean {
	const trimmed = selector.trim();
	if ( ! trimmed ) {
		return false;
	}
	// `.class` → a class token; `#id` → an id attribute.
	if ( trimmed.startsWith( '.' ) && /^\.[\w-]+$/.test( trimmed ) ) {
		const token = trimmed.slice( 1 );
		return new RegExp( `class\\s*=\\s*["'][^"']*\\b${ token }\\b`, 'i' ).test( html );
	}
	if ( trimmed.startsWith( '#' ) && /^#[\w-]+$/.test( trimmed ) ) {
		const id = trimmed.slice( 1 );
		return new RegExp( `id\\s*=\\s*["']${ id }["']`, 'i' ).test( html );
	}
	// Anything more complex falls back to a literal substring probe.
	return html.includes( trimmed );
}

/** The slice of the document a band owns (depth-aware, to the next peer band). */
function bandSlice( html: string, band: ExpectedBand ): string {
	const start = bandStart( html, band );
	if ( start < 0 ) {
		return '';
	}
	// Walk <section> depth from the band's opening tag until the band closes.
	// A nested <section> (the wire's own .feed-list island) stays inside the
	// band; only a sibling <section> ends it. A regex cannot tell those apart.
	const tag = /<(\/?)section\b/gi;
	tag.lastIndex = start;
	let depth = 0;
	let match: RegExpExecArray | null;
	while ( ( match = tag.exec( html ) ) !== null ) {
		if ( match[ 1 ] === '/' ) {
			depth -= 1;
			if ( depth <= 0 ) {
				return html.slice( start, match.index + match[ 0 ].length );
			}
		} else {
			depth += 1;
		}
	}
	return html.slice( start );
}

/** The index of a band's opening tag in the document, or -1. */
function bandStart( html: string, band: ExpectedBand ): number {
	if ( band.selector ) {
		const selector = band.selector.trim();
		if ( selector.startsWith( '#' ) && /^#[\w-]+$/.test( selector ) ) {
			const id = selector.slice( 1 );
			const match = new RegExp( `id\\s*=\\s*["']${ id }["']`, 'i' ).exec( html );
			if ( match ) {
				return match.index;
			}
		}
		if ( selector.startsWith( '.' ) && /^\.[\w-]+$/.test( selector ) ) {
			const token = selector.slice( 1 );
			const match = new RegExp( `class\\s*=\\s*["'][^"']*\\b${ token }\\b[^"']*["']`, 'i' ).exec( html );
			if ( match ) {
				return match.index;
			}
		}
	}
	const escaped = band.name.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	const match = new RegExp(
		`(?:id|data-section-id)\\s*=\\s*["']${ escaped }["']|class\\s*=\\s*["'][^"']*\\b${ escaped }\\b`,
		'i'
	).exec( html );
	return match ? match.index : -1;
}

/** Whether a band's markup carries any image/video/picture/svg media. */
export function bandHasMedia( html: string, band: ExpectedBand ): boolean {
	const slice = bandSlice( html, band );
	if ( ! slice ) {
		return false;
	}
	return /<(?:img|picture|video|iframe)\b/i.test( slice )
		|| /<source\b[^>]*\btype\s*=\s*["']image\//i.test( slice );
}

/**
 * Whether a band renders its content CLIENT-SIDE (a feed island, a hydrated
 * widget) — its raw HTML is an empty container that a script fills in the
 * browser. A media-presence verdict on raw HTML is meaningless for such a band
 * (the wire island fills `.feed-list__items` at runtime), so the structural
 * check defers it to the rendered capture when one exists.
 */
export function bandIsClientRendered( html: string, band: ExpectedBand ): boolean {
	const slice = bandSlice( html, band );
	if ( ! slice ) {
		return false;
	}
	return /\bdata-feed\b|\bdata-feed-items\b|\bfeed-island\b|\bdata-cover-feed\b|\bdata-hydrate\b/i.test( slice );
}

/**
 * The heading hierarchy of a page: a `h3` with no preceding `h2` (or a jump)
 * is a gap. Returns the offending levels in document order.
 */
export function headingOrderGaps( html: string ): Array< { level: number; previous: number } > {
	const levels: number[] = [];
	const re = /<h([1-6])\b/gi;
	let match: RegExpExecArray | null;
	while ( ( match = re.exec( html ) ) !== null ) {
		levels.push( Number( match[ 1 ] ) );
	}
	const gaps: Array< { level: number; previous: number } > = [];
	for ( let i = 0; i < levels.length; i++ ) {
		if ( i === 0 ) {
			continue;
		}
		const prev = levels[ i - 1 ];
		const cur = levels[ i ];
		if ( cur > prev + 1 ) {
			gaps.push( { level: cur, previous: prev } );
		}
	}
	return gaps;
}

/**
 * The deterministic structural findings for a built page.
 *
 * Each finding names the band and the concrete fact, e.g.:
 *   - `band-missing`   \"band 'shop' is not on the built page\"
 *   - `band-no-media`  \"band 'wire' has no image/video (the design shows 3-up image cards)\"
 *   - `heading-order`  \"heading jump h2 → h4\"
 * A `media:true` band that does not render is `band-missing` (not double-reported).
 */
export function structuralFindings( html: string, expected: ExpectedBand[] ): StructuralFinding[] {
	const findings: StructuralFinding[] = [];
	const missing = new Set< string >();
	for ( const band of expected ) {
		if ( ! bandPresent( html, band ) ) {
			missing.add( band.name );
			findings.push( {
				kind: 'band-missing',
				band: band.name,
				severity: 'fail',
				note: `band '${ band.name }' is not on the built page`,
			} );
			continue;
		}
		if ( band.media && ! bandHasMedia( html, band ) && ! bandIsClientRendered( html, band ) ) {
			findings.push( {
				kind: 'band-no-media',
				band: band.name,
				severity: 'fail',
				note: `band '${ band.name }' has no image/video — the design shows imagery`,
			} );
		}
	}
	for ( const gap of headingOrderGaps( html ) ) {
		findings.push( {
			kind: 'heading-order',
			severity: 'warn',
			note: `heading jump h${ gap.previous } → h${ gap.level }`,
		} );
	}
	return findings;
}
