// SPDX-License-Identifier: MIT
/**
 * @fileoverview Turns rendered contrast findings into profile pins (Proposal 172 §4).
 *
 * The measure -> propose -> pin loop: the rendered audit sees the surface each
 * element actually paints on, this module picks a compliant ink (brand ink
 * first, then black/white) and writes it back as a `sections[].type.*.color`
 * pin with the measurement recorded. Pure: the CLI owns all I/O.
 */
// ---------------------------------------------------------------------------
// ink-fix.ts — turn rendered contrast findings into PROFILE PINS (Proposal 172 §4).
//
// The rendered audit can see the surface each element actually paints on; the
// scaffold cannot, which is why `readableBandType` stays conservative. This
// module closes the loop: measure -> propose a compliant ink -> write it back as
// a `sections[].type.*.color` pin, with the measurement recorded in `pins[]`.
//
// It replaces the hand edit that fixed virtuallysrilanka's 4.10:1 body copy:
// `#7a7a7a` on `#f7fafc` -> the profile's own pinned ink `#2d3748` (11.44:1).
//
// Pure: no I/O. The CLI owns reading and writing the profile.
// ---------------------------------------------------------------------------

import { contrastRatio } from './contrast.ts';
import type { ContrastSample } from './rendered-audit.ts';
import { requiredContrast } from './rendered-audit.ts';
import type { ForgeSection, SiteProfile } from './types.ts';

/** The two roles a repair can write. A heading pin is deliberately out of scope. */
export type InkRole = 'body' | 'eyebrow';

export interface InkRepair {
	/** `data-section-id` of the band. */
	band: string;
	role: InkRole;
	/** The colour that failed. */
	from: string;
	/** The colour that clears the threshold. */
	to: string;
	/** The surface the element actually renders on. */
	background: string;
	/** The failing ratio, for the pin's `why`. */
	ratio: number;
}

const BLACK = '#111111';
const WHITE = '#ffffff';

/**
 * The best compliant ink for a surface.
 *
 * Prefers the site's own text role when it passes, so a repair stays on brand;
 * otherwise falls back to whichever of black/white wins, and returns undefined
 * when even that cannot reach the threshold (a mid-grey surface — the honest
 * answer is that no ink fixes it, the surface must change).
 */
export function suggestInk( background: string, required: number, preferredInk?: string ): string | undefined {
	if ( preferredInk ) {
		const ratio = contrastRatio( preferredInk, background );
		if ( ratio !== undefined && ratio >= required ) {
			return preferredInk;
		}
	}
	const black = contrastRatio( BLACK, background ) ?? 0;
	const white = contrastRatio( WHITE, background ) ?? 0;
	const best = black >= white ? BLACK : WHITE;
	return Math.max( black, white ) >= required ? best : undefined;
}

const roleOf = ( sample: ContrastSample ): InkRole => ( /ds-eyebrow/.test( sample.className ?? '' ) ? 'eyebrow' : 'body' );

/**
 * One repair per (band, role), chosen from the WORST failing sample — fixing the
 * worst necessarily fixes the rest on the same surface, and a per-element list
 * would be noise.
 */
export function planInkRepairs( samples: ReadonlyArray< ContrastSample >, preferredInk?: string ): InkRepair[] {
	const worst = new Map< string, { sample: ContrastSample; ratio: number; required: number } >();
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
		const key = `${ sample.band }|${ roleOf( sample ) }`;
		const prior = worst.get( key );
		if ( ! prior || ratio < prior.ratio ) {
			worst.set( key, { sample, ratio, required } );
		}
	}

	const repairs: InkRepair[] = [];
	for ( const { sample, ratio, required } of worst.values() ) {
		const to = suggestInk( sample.background, required, preferredInk );
		if ( ! to || to.toLowerCase() === sample.color.toLowerCase() ) {
			continue;
		}
		repairs.push( {
			band: sample.band,
			role: roleOf( sample ),
			from: sample.color,
			to,
			background: sample.background,
			ratio,
		} );
	}
	return repairs;
}

export interface InkPin {
	path: string;
	value: string;
	why: string;
}

/**
 * Apply the repairs to a DEEP CLONE of the profile and return the pins that
 * explain them. The original is never mutated: the caller decides whether to
 * write, and a `--fix-dry-run` can show the plan without touching disk.
 */
export function applyInkRepairs(
	profile: SiteProfile,
	repairs: ReadonlyArray< InkRepair >
): { profile: SiteProfile; pins: InkPin[] } {
	const clone = structuredClone( profile ) as SiteProfile;
	const sections = ( clone.design?.sections ?? [] ) as ForgeSection[];
	const pins: InkPin[] = [];

	for ( const repair of repairs ) {
		const section = sections.find( ( candidate ) => candidate.id === repair.band );
		if ( ! section ) {
			continue;
		}
		const type = ( section.type ??= {} );
		if ( repair.role === 'eyebrow' ) {
			type.eyebrow = { ...( type.eyebrow ?? {} ), color: repair.to };
		} else {
			type.body = { ...( type.body ?? {} ), color: repair.to };
		}
		pins.push( {
			path: `sections.${ repair.band }.type.${ repair.role }.color`,
			value: repair.to,
			why: `Measured ${ repair.from } at ${ repair.ratio.toFixed( 2 ) }:1 on ${ repair.background } (below AA); ${ repair.to } clears the threshold on that surface.`,
		} );
	}

	if ( pins.length > 0 ) {
		clone.pins = [ ...( clone.pins ?? [] ), ...pins ];
	}
	return { profile: clone, pins };
}
