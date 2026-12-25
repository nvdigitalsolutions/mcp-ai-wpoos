// SPDX-License-Identifier: MIT
/**
 * @fileoverview Motion verdict for the visual review (Proposal 228 §3.3).
 *
 * The deterministic animation inventory (`lib/animations.ts`) answers "does
 * the build carry the same animation FACTS as the source". It cannot answer
 * "does the band look like it moves the same way". This module pairs a
 * rest frame with a mid-motion frame (a PNG byte-comparison as a coarse
 * "did anything move" probe) and combines it with the animation inventory:
 *
 *   - source animated + built static  → a named defect
 *   - source + built both animate     → measured (delta)
 *   - reduced-motion capture NOT static → a WCAG 2.2.2 defect
 *
 * Pure: takes frames as `{ png: Uint8Array }` and facts; no browser.
 */

import type { ForgeAnimationFact } from './types.ts';
import type { MotionVerdict } from './review.ts';

/** The animation facts that belong to a band (by bandId or selector match). */
export function factsForBand( facts: ForgeAnimationFact[], band: string ): ForgeAnimationFact[] {
	const needle = band.trim().toLowerCase();
	if ( ! needle ) {
		return [];
	}
	return facts.filter( ( fact ) => {
		const id = ( fact.bandId ?? '' ).toLowerCase();
		const selector = ( fact.selector ?? '' ).toLowerCase();
		const name = ( fact.name ?? '' ).toLowerCase();
		return id.includes( needle ) || selector.includes( needle ) || name.includes( needle );
	} );
}

/**
 * A coarse "did the frame change" probe: two PNG buffers differ when their
 * byte lengths differ or their bytes differ beyond a small floor.
 *
 * Not a pixel-metric (that is `--pixel`'s job) — this only separates "static"
 * from "moved at all", which is all the presence check needs.
 */
export function frameDelta( source: Uint8Array | undefined, built: Uint8Array | undefined ): number | undefined {
	if ( ! source || ! built ) {
		return undefined;
	}
	if ( source.length === 0 || built.length === 0 ) {
		return undefined;
	}
	const lengthDelta = Math.abs( source.length - built.length ) / Math.max( source.length, built.length );
	const min = Math.min( source.length, built.length );
	let differing = 0;
	for ( let i = 0; i < min; i++ ) {
		if ( source[ i ] !== built[ i ] ) {
			differing++;
		}
	}
	const byteDelta = differing / Math.max( min, 1 );
	// 0-1, higher = more different. The length term keeps a same-byte-prefix
	// re-encode visible.
	return Math.min( 1, Math.max( lengthDelta, byteDelta ) );
}

/**
 * The motion verdict for one band.
 *
 * @param options.band            The band name.
 * @param options.sourceFacts     The source's animation facts (from `analyze --animations`).
 * @param options.builtFacts      The build's measured facts (best-effort).
 * @param options.sourceRest      The source rest frame (before motion).
 * @param options.sourceMid       The source mid-motion frame.
 * @param options.builtRest       The build rest frame.
 * @param options.builtMid        The build mid-motion frame.
 * @param options.reducedMotion   A `prefers-reduced-motion` capture of the built band (optional).
 * @param options.reducedRest     The matching rest frame to compare against.
 */
export function motionVerdict( options: {
	band: string;
	sourceFacts?: ForgeAnimationFact[];
	builtFacts?: ForgeAnimationFact[];
	sourceRest?: Uint8Array;
	sourceMid?: Uint8Array;
	builtRest?: Uint8Array;
	builtMid?: Uint8Array;
	reducedMotion?: Uint8Array;
	reducedRest?: Uint8Array;
} ): MotionVerdict {
	const sourceBandFacts = factsForBand( options.sourceFacts ?? [], options.band );
	const builtBandFacts = factsForBand( options.builtFacts ?? [], options.band );
	const sourceFrameDelta = frameDelta( options.sourceRest, options.sourceMid );
	const builtFrameDelta = frameDelta( options.builtRest, options.builtMid );
	const sourceAnimated = sourceBandFacts.length > 0 || ( sourceFrameDelta ?? 0 ) > 0.01;
	const present =
		builtBandFacts.length > 0
		|| ( builtFrameDelta ?? 0 ) > 0.01
		|| ( sourceAnimated && builtBandFacts.length > 0 );
	// A reduced-motion capture that differs from the rest frame is a violation.
	const reducedMotionOk = options.reducedMotion
		? ( ( frameDelta( options.reducedRest, options.reducedMotion ) ?? 0 ) <= 0.01 )
		: true;
	const delta =
		sourceFrameDelta !== undefined && builtFrameDelta !== undefined
			? Math.abs( sourceFrameDelta - builtFrameDelta )
			: undefined;
	let note: string | undefined;
	if ( ! reducedMotionOk ) {
		note = `band '${ options.band }': reduced-motion capture still animates (WCAG 2.2.2)`;
	} else if ( sourceAnimated && ! present ) {
		note = `band '${ options.band }': the source animates this band; the build is static`;
	} else if ( ! sourceAnimated && present && builtBandFacts.length > 0 ) {
		note = `band '${ options.band }': the build animates this band; the source is static`;
	}
	return {
		band: options.band,
		sourceAnimated,
		present,
		reducedMotionOk,
		...( delta !== undefined ? { delta } : {} ),
		...( sourceBandFacts.length > 0 ? { effects: sourceBandFacts.map( ( f ) => f.name ) } : {} ),
		...( note ? { note } : {} ),
	};
}

/** A named motion defect line, when the verdict has one. */
export function motionDefects( verdicts: MotionVerdict[] ): string[] {
	return verdicts
		.filter( ( v ) => v.note )
		.map( ( v ) => v.note as string );
}
