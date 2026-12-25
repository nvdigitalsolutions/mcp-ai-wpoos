// SPDX-License-Identifier: MIT
/**
 * @fileoverview The visual-review contract (Proposal 228).
 *
 * Deterministic halves only (no model, no browser): the rubric parser, the
 * score/defect helpers, expected-band matching, structural findings and the
 * motion verdict. The NUGL acceptance case is encoded as a fixture: the
 * design's shop / store / newsletter bands are absent and the wire band has
 * no media.
 */

import { describe, expect, it } from 'vitest';

import {
	parseRubricVerdict,
	REVIEW_CRITERIA,
	RUBRIC_PROMPT,
} from '../lib/vision.ts';
import {
	buildReviewReport,
	missingCriteria,
	namedDefects,
	regressions,
	reportScore,
	scoreCriteria,
	worstBand,
	type BandReview,
} from '../lib/review.ts';
import {
	bandHasMedia,
	bandPresent,
	expectedBands,
	headingOrderGaps,
	structuralFindings,
} from '../lib/review-bands.ts';
import { frameDelta, motionVerdict } from '../lib/review-motion.ts';

describe( 'RUBRIC_PROMPT / parseRubricVerdict', () => {
	it( 'names every criterion in the prompt', () => {
		for ( const criterion of REVIEW_CRITERIA ) {
			expect( RUBRIC_PROMPT ).toContain( criterion );
		}
		expect( REVIEW_CRITERIA ).toHaveLength( 8 );
	} );

	it( 'parses a strict JSON verdict and derives the score', () => {
		const verdict = parseRubricVerdict(
			JSON.stringify( {
				criteria: [
					{ criterion: 'media', level: 0, note: 'text-only cards' },
					{ criterion: 'layout', level: 3 },
					{ criterion: 'colour', level: 2 },
				],
			} )
		);
		expect( verdict.criteria ).toHaveLength( 3 );
		expect( verdict.score ).toBeCloseTo( ( 0 + 3 + 2 ) / ( 3 * 3 ), 5 );
	} );

	it( 'drops a criterion outside the closed list and a non-numeric level', () => {
		const verdict = parseRubricVerdict(
			JSON.stringify( {
				criteria: [
					{ criterion: 'vibes', level: 3 },
					{ criterion: 'layout', level: 'nope' },
					{ criterion: 'media', level: 1 },
				],
			} )
		);
		expect( verdict.criteria.map( ( c ) => c.criterion ) ).toEqual( [ 'media' ] );
	} );

	it( 'clamps a level to 0-3', () => {
		const verdict = parseRubricVerdict( JSON.stringify( { criteria: [ { criterion: 'media', level: 9 } ] } ) );
		expect( verdict.criteria[ 0 ].level ).toBe( 3 );
	} );

	it( 'treats a prose answer as no criteria (never a guessed pass)', () => {
		const verdict = parseRubricVerdict( 'The page looks great overall.' );
		expect( verdict.criteria ).toHaveLength( 0 );
		expect( verdict.score ).toBe( 0 );
	} );
} );

describe( 'score helpers', () => {
	const band = ( name: string, levels: number[], viewport = 'desktop' ): BandReview => ( {
		name,
		viewport,
		present: true,
		criteria: levels.map( ( level, i ) => ( { criterion: REVIEW_CRITERIA[ i ] ?? 'layout', level } as BandReview[ 'criteria' ][ number ] ) ),
		score: scoreCriteria( levels.map( ( level, i ) => ( { criterion: REVIEW_CRITERIA[ i ] ?? 'layout', level } as BandReview[ 'criteria' ][ number ] ) ) ),
	} );

	it( 'names a media=0 defect first', () => {
		const defects = namedDefects(
			band( 'wire', [ 3, 0, 3, 3, 3, 3, 3, 3 ] )
		);
		expect( defects[ 0 ] ).toContain( 'media 0' );
		expect( defects[ 0 ] ).toContain( "band 'wire'" );
	} );

	it( 'reports the missing criteria in a partial verdict', () => {
		const criteria = [ { criterion: 'media' as const, level: 3 as const } ];
		expect( missingCriteria( criteria ) ).toHaveLength( 7 );
	} );

	it( 'finds the worst band and the mean score', () => {
		const bands = [ band( 'cover', [ 3, 3, 3, 3, 3, 3, 3, 3 ] ), band( 'wire', [ 1, 0, 1, 1, 1, 1, 1, 1 ] ) ];
		expect( worstBand( bands )?.name ).toBe( 'wire' );
		// cover = 24/24 = 1.0; wire = 7/24 = 0.2917 → mean 0.6458.
		expect( reportScore( bands ) ).toBeCloseTo( ( 1 + 7 / 24 ) / 2, 3 );
	} );

	it( 'names a regression when a band falls below the threshold', () => {
		const previous = { bands: [ band( 'wire', [ 3, 3, 3, 3, 3, 3, 3, 3 ] ) ] };
		const current = [ band( 'wire', [ 1, 1, 1, 1, 1, 1, 1, 1 ] ) ];
		expect( regressions( previous, current, 0.7 ) ).toHaveLength( 1 );
		expect( regressions( previous, current, 0.7 )[ 0 ] ).toContain( 'wire|desktop' );
	} );
} );

describe( 'expectedBands + structural findings', () => {
	const profile = {
		review: {
			bands: [
				{ name: 'cover', selector: '.cover', media: true },
				{ name: 'wire', selector: '#wire', media: true },
				{ name: 'archive', selector: '.home-archive', media: true },
				{ name: 'newsletter', selector: '.newsletter-band' },
			],
		},
	};

	const nuglLikeHtml = `
		<section class="cover cover-wire"><div class="cover__content"><h2 class="cover__title">Headline</h2><img src="/cover.jpg" alt="cover"></div></section>
		<section class="live-section" id="wire"><header><h2>Wire</h2></header><div class="wire__card"><p>text only</p></div></section>
		<section class="home-archive"><h2>Archive</h2><img src="/a.png" alt="a"></section>
	`;

	it( 'reads the expected inventory from review.bands', () => {
		expect( expectedBands( profile ).map( ( b ) => b.name ) ).toEqual( [ 'cover', 'wire', 'archive', 'newsletter' ] );
	} );

	it( 'falls back to design.outline when no review.bands is declared', () => {
		const fromOutline = expectedBands( {
			design: { bandParity: true, outline: [ { id: 'a', anchor: 'hero' }, { id: 'b' } ], sections: [] },
		} as never );
		expect( fromOutline.map( ( b ) => b.name ) ).toEqual( [ 'hero', 'b' ] );
	} );

	it( 'NUGL: names the missing shop/store/newsletter bands and wire has no media', () => {
		const findings = structuralFindings( nuglLikeHtml, [
			{ name: 'cover', selector: '.cover', media: true },
			{ name: 'wire', selector: '#wire', media: true },
			{ name: 'newsletter', selector: '.newsletter-band' },
		] );
		const missing = findings.filter( ( f ) => f.kind === 'band-missing' ).map( ( f ) => f.band );
		expect( missing ).toContain( 'newsletter' );
		const noMedia = findings.find( ( f ) => f.kind === 'band-no-media' );
		expect( noMedia?.band ).toBe( 'wire' );
		expect( findings.find( ( f ) => f.kind === 'band-no-media' )?.note ).toContain( 'no image/video' );
	} );

	it( 'bandPresent catches a class, an id, or an aria-label', () => {
		expect( bandPresent( nuglLikeHtml, { name: 'cover', selector: '.cover' } ) ).toBe( true );
		expect( bandPresent( nuglLikeHtml, { name: 'wire', selector: '#wire' } ) ).toBe( true );
		expect( bandPresent( '<div class="home-archive"><h2>x</h2></div>', { name: 'archive' } ) ).toBe( true );
		expect( bandPresent( nuglLikeHtml, { name: 'newsletter', selector: '.newsletter-band' } ) ).toBe( false );
	} );

	it( 'bandHasMedia distinguishes a text-only wire from an image archive', () => {
		expect( bandHasMedia( nuglLikeHtml, { name: 'wire', selector: '#wire' } ) ).toBe( false );
		expect( bandHasMedia( nuglLikeHtml, { name: 'archive', selector: '.home-archive' } ) ).toBe( true );
	} );

	it( 'reports a heading jump (h2 → h4)', () => {
		const gaps = headingOrderGaps( '<h1>x</h1><h2>y</h2><h4>z</h4>' );
		expect( gaps ).toEqual( [ { level: 4, previous: 2 } ] );
	} );

	it( 'defers the media verdict for a band hydrated client-side (feed island)', () => {
		const islandHtml = `
			<section class="cover cover-wire" data-cover-feed="wire"><div class="cover__content"><h2>x</h2></div></section>
			<section class="live-section" id="wire"><section class="feed-list feed-island" data-feed="wire"><div data-feed-items></div></section></section>
		`;
		const findings = structuralFindings( islandHtml, [
			{ name: 'cover', selector: '.cover', media: true },
			{ name: 'wire', selector: '#wire', media: true },
		] );
		// Neither island band is flagged no-media from raw HTML.
		expect( findings.filter( ( f ) => f.kind === 'band-no-media' ) ).toHaveLength( 0 );
	} );
} );

describe( 'motion verdict', () => {
	const png = ( bytes: number[] ) => new Uint8Array( bytes );

	it( 'flags a band that animates in the source and is static in the build', () => {
		const verdict = motionVerdict( {
			band: 'cover',
			sourceFacts: [ { kind: 'css-keyframes', name: 'reveal', bandId: 'cover' } as never ],
		} );
		expect( verdict.sourceAnimated ).toBe( true );
		expect( verdict.present ).toBe( false );
		expect( verdict.note ).toContain( 'source animates this band; the build is static' );
	} );

	it( 'measures a frame delta (nothing moving yields 0)', () => {
		expect( frameDelta( png( [ 1, 2, 3 ] ), png( [ 1, 2, 3 ] ) ) ).toBe( 0 );
		expect( frameDelta( png( [ 1, 2, 3 ] ), png( [ 1, 2, 4 ] ) ) ).toBeGreaterThan( 0 );
	} );

	it( 'flags a reduced-motion capture that still animates', () => {
		const verdict = motionVerdict( {
			band: 'cover',
			sourceFacts: [],
			builtRest: png( [ 1, 1, 1 ] ),
			builtMid: png( [ 1, 1, 2 ] ),
			reducedRest: png( [ 1, 1, 1 ] ),
			reducedMotion: png( [ 1, 1, 3 ] ),
		} );
		expect( verdict.reducedMotionOk ).toBe( false );
		expect( verdict.note ).toContain( 'WCAG 2.2.2' );
	} );
} );

describe( 'buildReviewReport', () => {
	it( 'assembles the shape with score, worst and visionUsed', () => {
		const report = buildReviewReport( {
			site: 'NUGL',
			viewports: [ 'desktop' ],
			bands: [],
			structural: [ { kind: 'band-missing', band: 'shop', severity: 'fail', note: "band 'shop' is not on the built page" } ],
			motion: [],
			visionUsed: false,
			generatedAt: '2026-12-23T00:00:00.000Z',
		} );
		expect( report.site ).toBe( 'NUGL' );
		expect( report.score ).toBeNull();
		expect( report.structural[ 0 ].kind ).toBe( 'band-missing' );
	} );
} );
