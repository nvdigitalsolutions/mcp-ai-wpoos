// SPDX-License-Identifier: MIT
/**
 * @fileoverview Visual review contract — the report shape + scoring (Proposal 228).
 *
 * The NUGL deploy (226) passed every deterministic gate while looking nothing
 * like `nugl.com`. This module is the DATA CONTRACT for `forge review`: a
 * per-band × per-viewport matrix of rubric scores, the deterministic structural
 * findings, and the motion verdict — assembled from capture + vision by the
 * `lib/review-*.ts` helpers.
 *
 * Zero dependencies, Node type-stripping safe. Pure types + pure functions:
 * the orchestration and Playwright capture live elsewhere, so the contract is
 * unit-testable without a browser or a model.
 */

import { REVIEW_CRITERIA, type RubricCriterionScore } from './vision.ts';

/** A per-criterion score, with the rubric criterion closed to the 8 names. */
export type CriterionScore = RubricCriterionScore;

/** One band's rubric verdict at one viewport. */
export interface BandReview {
	/** Human band name (\"cover\", \"wire\", \"archive\", \"newsletter\"). */
	name: string;
	/** The CSS selector the band was captured on (when known). */
	selector?: string;
	/** The named geometry viewport (\"desktop\", \"mobile\", …). */
	viewport: string;
	/** One score per criterion (may be empty when vision did not run). */
	criteria: CriterionScore[];
	/** `sum(level)/(3×count)` — 0 when no criterion was measured. */
	score: number;
	/** True when the band was found in the built markup. */
	present: boolean;
	/** One-line model summary, when the model gave one. */
	summary?: string;
}

/** A deterministic, model-free finding (missing band, no media, heading gap). */
export interface StructuralFinding {
	/** `band-missing` | `band-no-media` | `band-extra` | `heading-order` | … */
	kind: string;
	/** The band (or page) the finding names. */
	band?: string;
	/** `fail` | `warn` | `info`. */
	severity: 'fail' | 'warn' | 'info';
	/** One concrete line (\"band 'shop' is not on the built page\"). */
	note: string;
}

/** The motion verdict for one band (Proposal 228 §3.3). */
export interface MotionVerdict {
	/** The band name. */
	band: string;
	/** Does the source animate this band? */
	sourceAnimated: boolean;
	/** Does the build animate it at all (fact or frame delta)? */
	present: boolean;
	/** `prefers-reduced-motion` capture is static (WCAG 2.2.2). */
	reducedMotionOk: boolean;
	/** 0-1, how close the built motion frame is to the source frame. */
	delta?: number;
	/** The source effect names that were compared (when known). */
	effects?: string[];
	/** A named defect line, when there is one. */
	note?: string;
}

/** The report `forge review` writes to `review.json`. */
export interface ReviewReport {
	/** Site name (profile). */
	site: string;
	/** ISO timestamp. */
	generatedAt: string;
	/** The viewports that were captured. */
	viewports: string[];
	/** The per-band × per-viewport matrix. */
	bands: BandReview[];
	/** Deterministic findings (no model). */
	structural: StructuralFinding[];
	/** Per-band motion verdicts (empty when `--motion` was not run). */
	motion: MotionVerdict[];
	/** The overall score (mean of band scores), null when nothing scored. */
	score: number | null;
	/** The worst band (name + score) — the first thing to read. */
	worst?: { name: string; score: number };
	/** True when a model evaluated the bands (else structural only). */
	visionUsed: boolean;
}

/**
 * The score of a criterion list: `sum(level)/(3×count)`.
 *
 * Discrete levels 0-3; an empty list is 0 (not 1) so \"unmeasured\" never looks
 * like a pass.
 */
export function scoreCriteria( criteria: CriterionScore[] ): number {
	if ( criteria.length === 0 ) {
		return 0;
	}
	return criteria.reduce( ( sum, c ) => sum + c.level, 0 ) / ( 3 * criteria.length );
}

/**
 * The criterion names a verdict MISSED (fewer than the 8 rubric criteria).
 *
 * Used to warn that a model answered partially — a missing criterion cannot
 * be averaged away silently (the score above is computed from the levels that
 * WERE answered).
 */
export function missingCriteria( criteria: CriterionScore[] ): string[] {
	const seen = new Set( criteria.map( ( c ) => c.criterion ) );
	return REVIEW_CRITERIA.filter( ( name ) => ! seen.has( name ) );
}

/**
 * The named defects a band review carries.
 *
 * A `0`/`1` on a criterion is a defect line; `media 0` and `components 0` are
 * the whole-band misses (a band that shows no imagery / no design component)
 * and rank first. Ordered by severity then criterion order so the reader gets
 * the worst line first.
 */
export function namedDefects( band: BandReview ): string[] {
	const priority = [ 'media', 'components', 'layout', 'typography', 'colour', 'spacing', 'content', 'motion' ];
	const defects = band.criteria
		.filter( ( c ) => c.level <= 1 )
		.sort( ( a, b ) => priority.indexOf( a.criterion ) - priority.indexOf( b.criterion ) );
	return defects.map( ( c ) => {
		const note = c.note ? ` — ${ c.note }` : '';
		return `band '${ band.name }'`
			+ ( band.viewport ? ` [${ band.viewport }]` : '' )
			+ `: ${ c.criterion } ${ c.level }${ note }`;
	} );
}

/**
 * The worst band across the matrix (lowest score; ties break on name).
 *
 * Returns undefined when nothing scored.
 */
export function worstBand( bands: BandReview[] ): { name: string; score: number } | undefined {
	const scored = bands.filter( ( b ) => b.criteria.length > 0 );
	if ( scored.length === 0 ) {
		return undefined;
	}
	const worst = scored.reduce( ( min, b ) => ( b.score < min.score ? b : min ), scored[ 0 ] );
	return { name: worst.name, score: worst.score };
}

/**
 * The overall report score — the mean of the band scores that were measured.
 *
 * `null` when no band scored (structural-only or a skipped model).
 */
export function reportScore( bands: BandReview[] ): number | null {
	const scored = bands.filter( ( b ) => b.criteria.length > 0 );
	if ( scored.length === 0 ) {
		return null;
	}
	return scored.reduce( ( sum, b ) => sum + b.score, 0 ) / scored.length;
}

/**
 * Regressions against a previous `review.json` (VRT golden practice, 228 §2.7).
 *
 * A band that WAS >= the threshold and is now below it is a regression; a band
 * that is new (not in the baseline) or still below is not. Returns the names.
 */
export function regressions(
	previous: Pick< ReviewReport, 'bands' >[] | Pick< ReviewReport, 'bands' > | undefined,
	current: BandReview[],
	threshold: number
): string[] {
	if ( ! previous ) {
		return [];
	}
	const flat = Array.isArray( previous ) ? previous : [ previous ];
	const baseline = new Map< string, number >();
	for ( const report of flat ) {
		for ( const band of report?.bands ?? [] ) {
			const key = `${ band.name }|${ band.viewport }`;
			const prev = baseline.get( key );
			// Keep the best previous score for the key.
			baseline.set( key, typeof prev === 'number' ? Math.max( prev, band.score ) : band.score );
		}
	}
	const out: string[] = [];
	for ( const band of current ) {
		const key = `${ band.name }|${ band.viewport }`;
		const prev = baseline.get( key );
		if ( typeof prev === 'number' && prev >= threshold && band.score < threshold ) {
			out.push( `${ key } (was ${ prev.toFixed( 2 ) }, now ${ band.score.toFixed( 2 ) })` );
		}
	}
	return out;
}

/**
 * Build the report from the collected pieces (keeps the shape in one place).
 */
export function buildReviewReport( input: {
	site: string;
	viewports: string[];
	bands: BandReview[];
	structural: StructuralFinding[];
	motion: MotionVerdict[];
	visionUsed: boolean;
	generatedAt?: string;
} ): ReviewReport {
	const score = reportScore( input.bands );
	const worst = worstBand( input.bands );
	return {
		site: input.site,
		generatedAt: input.generatedAt ?? new Date().toISOString(),
		viewports: input.viewports,
		bands: input.bands,
		structural: input.structural,
		motion: input.motion,
		score,
		...( worst ? { worst } : {} ),
		visionUsed: input.visionUsed,
	};
}
