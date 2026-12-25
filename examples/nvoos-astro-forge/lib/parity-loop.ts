// SPDX-License-Identifier: MIT
/**
 * @fileoverview The systematic, recursive parity loop (Proposal 230 §3).
 *
 * One fixed cycle, repeated until the math gate is satisfied, no pass improves
 * the score, or the pass cap is hit:
 *
 *   1. MEASURE  — the visual contract (padding/gap/radius/overlay/z-index) on
 *                 both sides, plus an SSIM score per band crop.
 *   2. DIFF     — the math gate: contract findings + bands below SSIM_PASS.
 *   3. TRIAGE   — optional: an injected callback names the next fix (the AI
 *                 editor step; advisory — the math stays the verdict).
 *   4. NARROW   — pass 2+ re-measures only the bands that failed last pass.
 *   5. SCORE    — a single 0-1 score (mean band SSIM ∩ contract pass rate).
 *
 * Every pass writes a `parity-pass-N.json` artifact so the loop is auditable,
 * the way `verify-artifacts` already is. Deterministic: no clock, no random.
 *
 * Browser-free at its core: the measurement is injected so the loop can be
 * unit-tested against synthetic passes, and the real CLI wires Playwright.
 */

import { captureBands } from './review-capture.ts';
import type { CaptureViewport } from './screenshot.ts';
import { ssimPng, SSIM_PASS } from './ssim.ts';

/** One band's measured crop pair and its SSIM verdict. */
export interface BandParityScore {
	name: string;
	viewport: string;
	/** The SSIM score (0-1), or undefined when a crop could not be compared. */
	ssim?: number;
	/** True when the band cleared the SSIM pass bar. */
	pass: boolean;
}

/** One pass's findings shape — the loop's input from a measurement step. */
export interface PassOutcome {
	/** Contract findings (from `checkParity`) or an equivalent list. */
	contractFailures: number;
	/** Per-band SSIM scores for this pass. */
	bands: BandParityScore[];
	/** The bands that failed this pass (the next pass's narrow list). */
	failing: string[];
	/** The pass's aggregate score, 0-1. */
	score: number;
	/** The raw contract findings for this pass (for the triage step). */
	findings?: import('./parity-contract.ts').ParityFinding[];
}

/** One written pass record (serialised to `parity-pass-N.json`). */
export interface PassRecord extends PassOutcome {
	pass: number;
	/** The bands this pass actually measured (narrowed after pass 1). */
	measured: string[];
}

export interface ParityLoopOptions {
	/** The maximum number of passes (default 5). */
	maxPasses?: number;
	/** The SSIM pass bar (default SSIM_PASS, 0.85). */
	simThreshold?: number;
	/** Measure one pass. Receives the narrow band list (undefined on pass 1). */
	measure: ( bands: string[] | undefined, pass: number ) => Promise< PassOutcome >;
	/** Optional triage/apply callback after a failing pass (advisory). */
	onTriage?: ( outcome: PassOutcome, pass: number ) => Promise< void > | void;
}

export interface ParityLoopResult {
	passes: PassRecord[];
	/** The final pass's outcome. */
	final: PassRecord;
	/** True when the final pass's failing list is empty. */
	converged: boolean;
	/** The reason the loop stopped. */
	stop: 'converged' | 'no-delta' | 'max-passes';
}

/**
 * Run the loop: measure → triage → narrow → repeat.
 *
 * Narrowing: pass 1 measures every band; each later pass measures only the
 * bands that failed the previous pass (`undefined` means "all bands"). The
 * loop stops when a pass has no failing bands (converged), when two passes
 * yield the same score with no new pass (no-delta — a fix that did not move
 * the math), or at the pass cap.
 */
export async function runParityLoop( options: ParityLoopOptions ): Promise< ParityLoopResult > {
	const maxPasses = Math.max( 1, options.maxPasses ?? 5 );
	const simThreshold = options.simThreshold ?? SSIM_PASS;
	const passes: PassRecord[] = [];
	let narrower: string[] | undefined;
	let previousScore: number | undefined;
	let stop: ParityLoopResult[ 'stop' ] = 'max-passes';

	for ( let pass = 1; pass <= maxPasses; pass += 1 ) {
		const outcome = await options.measure( narrower, pass );
		const bands = outcome.bands.map( ( band ) => ( {
			...band,
			pass: band.ssim === undefined ? band.pass : band.ssim >= simThreshold,
		} ) );
		const failing = Array.from( new Set( bands.filter( ( band ) => ! band.pass ).map( ( band ) => band.name ) ) );
		const record: PassRecord = {
			...outcome,
			bands,
			failing,
			pass,
			measured: narrower && narrower.length > 0 ? [ ...narrower ] : bands.map( ( band ) => band.name ),
		};
		passes.push( record );

		if ( failing.length === 0 && outcome.contractFailures === 0 ) {
			stop = 'converged';
			break;
		}
		await options.onTriage?.( record, pass );

		if ( previousScore !== undefined && record.score <= previousScore ) {
			// No improvement: a further pass with the same inputs cannot move
			// the math, so stop and report the remaining gap honestly.
			stop = 'no-delta';
			break;
		}
		previousScore = record.score;
		narrower = failing.length > 0 ? failing : undefined;
	}

	return {
		passes,
		final: passes[ passes.length - 1 ],
		converged: stop === 'converged',
		stop,
	};
}

/**
 * Score one band's two PNG crops with SSIM. A missing crop (the band absent on
 * one side, or Playwright unavailable) is `pass: false` with `ssim: undefined`
 * — a missing band is not a pass.
 */
export function scoreBandCrops(
	name: string,
	viewport: string,
	sourcePng: Uint8Array | undefined,
	builtPng: Uint8Array | undefined
): BandParityScore {
	if ( ! sourcePng || ! builtPng ) {
		return { name, viewport, pass: false };
	}
	const result = ssimPng( sourcePng, builtPng );
	if ( ! result ) {
		return { name, viewport, pass: false };
	}
	return { name, viewport, ssim: result.score, pass: result.score >= SSIM_PASS };
}

/**
 * Capture both sides for the band list and turn the crops into SSIM scores.
 * The measurement step the CLI wires into `runParityLoop`.
 */
export async function measureBandSsim( options: {
	distDir: string;
	sourceUrl: string;
	bands: Array< { name: string; selector?: string } >;
	viewports: CaptureViewport[];
} ): Promise< BandParityScore[] > {
	if ( options.bands.length === 0 ) {
		return [];
	}
	const shots = await captureBands( {
		distDir: options.distDir,
		bands: options.bands,
		viewports: options.viewports,
		sourceUrl: options.sourceUrl,
	} ).catch( () => new Map() );
	const scores: BandParityScore[] = [];
	for ( const viewport of options.viewports ) {
		for ( const band of options.bands ) {
			const source = shots.get( `source|${ viewport.name }|${ band.name }` );
			const built = shots.get( `built|${ viewport.name }|${ band.name }` );
			scores.push( scoreBandCrops( band.name, viewport.name, source?.png, built?.png ) );
		}
	}
	return scores;
}

/** The aggregate per-pass score: 60% band SSIM mean, 40% contract pass rate. */
export function passScore( bands: BandParityScore[], contractFailures: number, contractTargets: number ): number {
	const scored = bands.filter( ( band ) => band.ssim !== undefined );
	const meanSsim = scored.length > 0 ? scored.reduce( ( sum, band ) => sum + ( band.ssim ?? 0 ), 0 ) / scored.length : 0;
	const contractRate = contractTargets > 0 ? Math.max( 0, 1 - contractFailures / contractTargets ) : 1;
	return Math.round( ( meanSsim * 0.6 + contractRate * 0.4 ) * 1000 ) / 1000;
}
