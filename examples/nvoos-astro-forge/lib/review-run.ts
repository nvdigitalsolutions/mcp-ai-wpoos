// SPDX-License-Identifier: MIT
/**
 * @fileoverview `runReview` — orchestrate the visual review (Proposal 228 §3).
 *
 * Four stages, fail-soft at each (118's contract):
 *   1. structural (no model): expected bands vs the built HTML — missing
 *      bands, no media, heading gaps;
 *   2. capture (Playwright, optional): per-band crops per viewport;
 *   3. rubric (vision, optional): one call per band × viewport → 8 criteria ×
 *      levels 0-3;
 *   4. motion (optional): rest/mid frames + the animation inventory.
 *
 * The deterministic stage always runs; a missing browser or model degrades
 * the report to structural-only rather than failing. Never throws.
 */

import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { existsSync } from 'node:fs';

import type { SiteProfile, ForgeAnimationFact } from './types.ts';
import type { BandReview, MotionVerdict, ReviewReport, StructuralFinding } from './review.ts';
import { buildReviewReport, scoreCriteria } from './review.ts';
import { expectedBands, structuralFindings } from './review-bands.ts';
import { captureBands, captureMotion } from './review-capture.ts';
import { motionVerdict, factsForBand } from './review-motion.ts';
import { resolveVisionConfig, visionRubric, visionCompare, type VisionConfig } from './vision.ts';
import type { CaptureViewport } from './screenshot.ts';

/** The desktop viewport the review defaults to (the 228 default). */
const DEFAULT_VIEWPORT: CaptureViewport = { name: 'desktop', width: 1440, height: 900 };

/** A minimal viewport name → geometry map (keeps the review self-contained). */
const VIEWPORTS: Record<string, CaptureViewport> = {
	desktop: DEFAULT_VIEWPORT,
	tablet: { name: 'tablet', width: 834, height: 1112 },
	mobile: { name: 'mobile', width: 390, height: 844 },
	wide: { name: 'wide', width: 1920, height: 1080 },
};

/** Read the built `index.html` (client/ for a server-output build). */
async function readBuiltHtml( targetDir: string ): Promise<string | undefined> {
	const candidates = [
		join( targetDir, 'dist', 'client', 'index.html' ),
		join( targetDir, 'dist', 'index.html' ),
	];
	for ( const candidate of candidates ) {
		if ( existsSync( candidate ) ) {
			return await readFile( candidate, 'utf8' ).catch( () => undefined );
		}
	}
	return undefined;
}

/** Read a best-effort animation inventory JSON if the operator produced one. */
async function readAnimationInventory( targetDir: string ): Promise<ForgeAnimationFact[]> {
	for ( const candidate of [
		join( targetDir, 'verify-artifacts', 'animations.json' ),
		join( targetDir, 'animations.json' ),
	] ) {
		if ( ! existsSync( candidate ) ) {
			continue;
		}
		try {
			const doc = JSON.parse( await readFile( candidate, 'utf8' ) ) as { facts?: ForgeAnimationFact[] };
			if ( Array.isArray( doc.facts ) ) {
				return doc.facts;
			}
		} catch {
			// ignore a malformed inventory
		}
	}
	return [];
}

export interface RunReviewOptions {
	profile: SiteProfile;
	targetDir: string;
	/** The source URL to compare against (optional). */
	sourceUrl?: string;
	/** Viewport names from the profile or the CLI. */
	viewports?: string[];
	/** Capture + grade motion. */
	motion?: boolean;
	/** A pre-resolved vision config (tests inject one). */
	visionConfig?: VisionConfig | undefined;
	/** Skip Playwright capture (structural-only). */
	noCapture?: boolean;
}

/** The outcome: the report plus the number of bands that were vision-scored. */
export interface RunReviewResult {
	report: ReviewReport;
}

/**
 * Run the review and assemble the report.
 *
 * Structural checks always run. Vision scoring runs per band × viewport when a
 * model is available and a screenshot was captured. Motion runs when asked.
 */
export async function runReview( options: RunReviewOptions ): Promise<RunReviewResult> {
	const { profile, targetDir } = options;
	const html = await readBuiltHtml( targetDir );
	const expected = expectedBands( profile );
	const viewportNames = ( options.viewports && options.viewports.length > 0
		? options.viewports
		: profile.review?.viewports ?? [ 'desktop' ] )
		.filter( ( name ) => Boolean( VIEWPORTS[ name ] ) );
	const viewports = viewportNames.map( ( name ) => VIEWPORTS[ name ] );
	const structural: StructuralFinding[] = html ? structuralFindings( html, expected ) : [];
	const bands: BandReview[] = [];
	let visionUsed = false;

	const config = options.visionConfig !== undefined
		? options.visionConfig
		: await resolveVisionConfig().catch( () => undefined );

	// The band list to score: the expected inventory (or, when none, nothing —
	// a structural-only report is still produced).
	const captureBandList = expected.map( ( band ) => ( { name: band.name, ...( band.selector ? { selector: band.selector } : {} ) } ) );

	let shots = new Map< string, { png: Uint8Array } >();
	if ( ! options.noCapture && captureBandList.length > 0 ) {
		shots = await captureBands( {
			distDir: join( targetDir, 'dist' ),
			bands: captureBandList,
			viewports,
			sourceUrl: options.sourceUrl,
		} ).catch( () => new Map() );
	}

	// A band is \"present\" if structural did not name it missing.
	const missingNames = new Set( structural.filter( ( f ) => f.kind === 'band-missing' ).map( ( f ) => f.band ?? '' ) );

	for ( const viewport of viewports ) {
		for ( const band of captureBandList ) {
			const present = ! missingNames.has( band.name );
			const shot = shots.get( `built|${ viewport.name }|${ band.name }` );
			let criteria: BandReview[ 'criteria' ] = [];
			let summary: string | undefined;
			if ( config && shot ) {
				const outcome = await visionRubric( config, { data: toBase64( shot.png ), mime: 'image/png' }, {
					bandName: band.name,
					viewport: viewport.name,
				} ).catch( () => undefined );
				if ( outcome && outcome.ok ) {
					criteria = outcome.verdict.criteria;
					summary = outcome.verdict.summary;
					visionUsed = true;
				}
			}
			bands.push( {
				name: band.name,
				...( band.selector ? { selector: band.selector } : {} ),
				viewport: viewport.name,
				criteria,
				score: scoreCriteria( criteria ),
				present,
				...( summary ? { summary } : {} ),
			} );
		}
	}

	// Motion (when asked): pair frames against the inventory.
	const motion: MotionVerdict[] = [];
	if ( options.motion && html ) {
		const [ sourceFacts, builtFacts ] = await Promise.all( [
			readAnimationInventory( targetDir ),
			Promise.resolve<ForgeAnimationFact[]>( [] ),
		] );
		let frames = new Map< string, { png: Uint8Array } >();
		if ( ! options.noCapture && captureBandList.length > 0 ) {
			frames = await captureMotion( {
				distDir: join( targetDir, 'dist' ),
				bands: captureBandList,
				viewport: viewports[ 0 ] ?? DEFAULT_VIEWPORT,
				sourceUrl: options.sourceUrl,
			} ).catch( () => new Map() );
		}
		for ( const band of captureBandList ) {
			const verdict = motionVerdict( {
				band: band.name,
				sourceFacts: factsForBand( sourceFacts, band.name ),
				builtFacts,
				builtRest: frames.get( `built|${ band.name }` )?.png,
			} );
			// A band with no source facts and no frame movement is simply static.
			if ( verdict.sourceAnimated || verdict.present || verdict.note ) {
				motion.push( verdict );
			}
		}
	}

	const report = buildReviewReport( {
		site: profile.name ?? 'site',
		viewports: viewportNames,
		bands,
		structural,
		motion,
		visionUsed,
	} );
	return { report };
}

/** Base64-encode a PNG buffer (Node global; no deps). */
function toBase64( bytes: Uint8Array ): string {
	return Buffer.from( bytes ).toString( 'base64' );
}
