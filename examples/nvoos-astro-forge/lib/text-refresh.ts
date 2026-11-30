// SPDX-License-Identifier: MIT
/**
 * @fileoverview Refresh the per-band text baseline from a site's OWN
 * materialized page, instead of re-reading the live source.
 *
 * WHY: `analyze --text` records the baseline from the live source. A forged site
 * that later outlives (or diverges from) its CMS keeps rendering its
 * MATERIALIZED copy; when that copy is deliberately rewritten, the recorded
 * baseline becomes a record of text that no longer exists anywhere. Every band
 * then fails the text gate on copy the rebuild is rendering correctly —
 * virtuallysrilanka `#contact` measured 5.4 % coverage against a baseline whose
 * copy the site had already replaced (2026-11-30).
 *
 * The tempting fix is to re-analyze from the live URL, but that is the WRONG
 * source: it would re-import the copy someone intentionally moved away from. The
 * baseline must come from the same document the build renders.
 *
 * WHAT: re-extract per-band text with the SAME extractor `analyze --text` uses
 * (`textBaselineFromHtml`, so ids/anchors/normalisation cannot drift), and
 * report how much of the baseline being REPLACED the new text keeps. Never
 * fetches anything: the caller names the document, so a refresh can never
 * silently pick up a different site.
 */

import { compareText, textBaselineFromHtml } from './text-parity.ts';
import type { ForgeTextBaseline, SiteProfile } from './types.ts';

/** One band's movement between the old and refreshed baseline. */
export interface TextRefreshBand {
	id: string;
	/** Characters in the baseline being replaced (0 when it had none). */
	before: number;
	/** Characters extracted from the supplied document. */
	after: number;
	/** How much of the OLD baseline the new text keeps (1 = identical). */
	coverage: number;
}

export interface TextRefreshResult {
	text: ForgeTextBaseline;
	bands: TextRefreshBand[];
	/** Ids the profile declares that the document yielded no text for. */
	missing: string[];
	/** Ids the old baseline carried that the profile no longer declares. */
	dropped: string[];
	/**
	 * True when the profile declares bands but the document yielded none. The
	 * caller must refuse to write: replacing a real baseline with an empty one
	 * would turn the gate off instead of fixing it.
	 */
	empty: boolean;
}

export interface TextRefreshOptions {
	/** Include `<img alt>` text, mirroring `analyze --text --text-alt`. */
	includeAlt?: boolean;
	/** Override the capture timestamp (tests pin it). */
	capturedAt?: string;
	/** Where the document came from (`materialized`, `html-file`, …). */
	source?: string;
}

/**
 * Recompute `profile.text` from one HTML document.
 *
 * Band ids and anchors come from `profile.design.sections`, exactly as the
 * analyze path builds them, so the refreshed sections are addressable by the
 * per-band audit without any extra mapping.
 */
export function refreshTextBaseline(
	profile: Pick< SiteProfile, 'url' | 'design' | 'text' >,
	html: string,
	options: TextRefreshOptions = {}
): TextRefreshResult {
	const bands = profile.design?.sections ?? [];
	const ids = bands.map( ( section ) => section.id ).filter( ( id ): id is string => Boolean( id ) );
	const selectors = Object.fromEntries(
		bands
			.filter( ( section ) => section.id && section.anchor )
			.map( ( section ) => [ section.id, section.anchor as string ] )
	);

	const text = textBaselineFromHtml( html, {
		url: profile.url,
		ids,
		selectors,
		includeAlt: options.includeAlt === true,
		capturedAt: options.capturedAt,
		source: options.source,
	} );

	const previous = new Map( ( profile.text?.sections ?? [] ).map( ( section ) => [ section.id, section.text ] ) );
	const fresh = new Map( text.sections.map( ( section ) => [ section.id, section.text ] ) );

	const movements: TextRefreshBand[] = [];
	for ( const id of ids ) {
		const next = fresh.get( id );
		if ( next === undefined ) {
			continue;
		}
		const before = previous.get( id ) ?? '';
		movements.push( {
			id,
			before: before.length,
			after: next.length,
			coverage: before.length === 0 ? 0 : compareText( before, next ).coverage,
		} );
	}

	return {
		text,
		bands: movements,
		missing: text.skipped.slice(),
		dropped: [ ...previous.keys() ].filter( ( id ) => ! ids.includes( id ) ),
		empty: ids.length > 0 && text.sections.length === 0,
	};
}
