// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins the Proposal 172 composition and brand gates in both directions.
 *
 * Every check is asserted for the defect it exists for AND for the correctly
 * authored profile that must not be flagged: a gate that fires on a clean site
 * is worse than no gate at all.
 */
// ---------------------------------------------------------------------------
// composition.test.ts — the Proposal 172 composition + brand contract gates.
//
// Each check is asserted in both directions: the defect it exists for, and the
// correctly-authored profile that must NOT be flagged. A gate that fires on a
// clean site is worse than no gate.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';

import {
	checkAssetIntegrity,
	checkBandBalance,
	checkLaneGutters,
	checkRhythm,
	checkSameOriginApiAssets,
	checkTokenContract,
	composeReport,
} from '../lib/composition.ts';
import type { ForgeSection, SiteProfile } from '../lib/types.ts';

const section = ( value: Record< string, unknown > ): ForgeSection => value as unknown as ForgeSection;

const tokens = ( roles: Record< string, string > ) => ( {
	semantic: {
		color: Object.fromEntries( Object.entries( roles ).map( ( [ key, value ] ) => [ key, { $value: value } ] ) ),
	},
} );

const COMPLETE = {
	surface: '#ffffff',
	ink: '#2d3748',
	muted: '#69727d',
	accent: '#dd3333',
	'accent-ink': '#ffffff',
	'focus-ring': '#dd3333',
};

describe( 'composition — token contract (Proposal 172 §2.1)', () => {
	it( 'passes a complete semantic layer', () => {
		const findings = checkTokenContract( tokens( COMPLETE ) );
		expect( findings.filter( ( finding ) => finding.severity === 'error' ) ).toEqual( [] );
	} );

	it( 'fails when the accent role is absent — the "green button" defect', () => {
		const { accent, ...rest } = COMPLETE;
		const findings = checkTokenContract( tokens( rest ) );
		const errors = findings.filter( ( finding ) => finding.severity === 'error' );
		expect( errors ).toHaveLength( 1 );
		expect( errors[ 0 ] ).toMatchObject( { code: 'tokens.missing-role', subject: 'accent' } );
	} );

	it( 'fails when the focus ring is absent (WCAG 2.4.11)', () => {
		const { 'focus-ring': ring, ...rest } = COMPLETE;
		const findings = checkTokenContract( tokens( rest ) );
		expect( findings.some( ( finding ) => finding.subject === 'focus-ring' && finding.severity === 'error' ) ).toBe( true );
	} );

	it( 'warns ONCE for the absent optional roles, not once per role', () => {
		const findings = checkTokenContract( tokens( COMPLETE ) );
		expect( findings.filter( ( finding ) => finding.severity === 'error' ) ).toHaveLength( 0 );
		const optional = findings.filter( ( finding ) => finding.code === 'tokens.missing-optional-roles' );
		expect( optional ).toHaveLength( 1 );
		expect( optional[ 0 ].subject ).toContain( 'cta' );
	} );

	it( 'fails when the semantic layer is missing entirely', () => {
		const findings = checkTokenContract( { core: {} } );
		expect( findings[ 0 ] ).toMatchObject( { code: 'tokens.missing-semantic-layer', severity: 'error' } );
	} );

	it( 'rejects a role that is not a colour', () => {
		const findings = checkTokenContract( tokens( { ...COMPLETE, accent: 'var(--brand)' } ) );
		expect( findings.some( ( finding ) => finding.subject === 'accent' ) ).toBe( true );
	} );
} );

describe( 'composition — asset integrity', () => {
	it( 'fails on a dead CMS path, once per URL', () => {
		const html = `
			<img src="https://virtuallysrilanka.com/wp-content/uploads/2017/09/6.png">
			<div style="background-image:url('https://virtuallysrilanka.com/wp-content/uploads/2017/09/6.png')"></div>`;
		const findings = checkAssetIntegrity( [ { file: 'index.html', html } ] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'assets.dead-cms-path', severity: 'error' } );
	} );

	it( 'passes a localized build', () => {
		const html = '<img src="/media/46bb007a0b34-6.webp"><a href="https://virtuallysrilanka.com/">home</a>';
		expect( checkAssetIntegrity( [ { file: 'index.html', html } ] ) ).toEqual( [] );
	} );

	it( 'ignores an <a href> to a wp-content path — a link is not an asset the page loads', () => {
		// The greenbroz.com / old-domain nut: the source figure links its <img>
		// to a full-size file on a third-party host. The <img src> is correctly
		// rewritten to /media/…; the <a href> is an outbound link the localizer
		// never touches. Flagging the href was a false positive.
		const html = `
			<figure class="wp-block-image">
				<a href="https://greenbroz.com/wp-content/uploads/2018/08/215-DT-Machine-Shot2.jpg" target="_blank" rel="noopener noreferrer">
					<img src="/media/2018/08/215-DT-Machine-Shot2.jpg" alt="">
				</a>
			</figure>
			<figure><a href="https://nugl.com/wp-content/uploads/2022/03/Kush-Castle-Cannamation.mp4"><img src="/media/2022/03/poster.png" alt=""></a></figure>`;
		expect( checkAssetIntegrity( [ { file: 'index.html', html } ] ) ).toEqual( [] );
	} );

	it( 'still fails a root-relative wp-content asset in an <img src>', () => {
		const html = '<img src="/wp-content/uploads/2017/09/6.png" alt="x">';
		const findings = checkAssetIntegrity( [ { file: 'index.html', html } ] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ].subject ).toBe( '/wp-content/uploads/2017/09/6.png' );
	} );

	it( 'fails a wp-content image set only in meta og:image / JSON-LD / a link icon', () => {
		const html = [
			'<meta property="og:image" content="https://virtuallysrilanka.com/wp-content/uploads/2017/09/og.png">',
			'<link rel="icon" href="https://virtuallysrilanka.com/wp-content/themes/x/favicon.ico">',
			'<script type="application/ld+json">{"@type":"BlogPosting","image":"https://virtuallysrilanka.com/wp-content/uploads/2017/09/jsonld.png"}</script>',
		].join( '\n' );
		const findings = checkAssetIntegrity( [ { file: 'index.html', html } ] );
		expect( findings.map( ( f ) => f.subject ).sort() ).toEqual( [
			'https://virtuallysrilanka.com/wp-content/themes/x/favicon.ico',
			'https://virtuallysrilanka.com/wp-content/uploads/2017/09/jsonld.png',
			'https://virtuallysrilanka.com/wp-content/uploads/2017/09/og.png',
		] );
	} );
} );

describe( 'composition — same-origin API assets (Proposal 229 §8.45)', () => {
	const doc = ( html: string ) => [ { file: 'shop/index.html', html } ];

	it( 'fails an unknown /api/ image transform with no generated route — the cut-out 404', () => {
		const html =
			'<img src="/api/v1/shop/cutout?src=https%3A%2F%2Fcdn.shopify.com%2Fs%2Ffiles%2Ftee.jpg" alt="">';
		const findings = checkSameOriginApiAssets( doc( html ), { managed: true } );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( {
			code: 'assets.unknown-api-asset',
			severity: 'error',
			subject: '/api/v1/shop/cutout',
		} );
	} );

	it( 'passes the same path once a media endpoint is declared', () => {
		const html =
			'<img src="/api/v1/shop/cutout?src=x.jpg" alt=""><img src="/api/v1/shop/cutout/?src=y.jpg" alt="">';
		expect(
			checkSameOriginApiAssets( doc( html ), { managed: true, mediaEndpoints: [ '/api/v1/shop/cutout' ] } )
		).toEqual( [] );
	} );

	it( 'answers the CSS url() and srcset asset contexts too', () => {
		const css = checkSameOriginApiAssets( doc( '<div style="background-image:url(\'/api/v1/shop/cutout?src=x\')"></div>' ), {
			managed: true,
		} );
		expect( css.map( ( finding ) => finding.subject ) ).toEqual( [ '/api/v1/shop/cutout' ] );

		const srcset = checkSameOriginApiAssets(
			doc( '<img srcset="/api/v1/shop/cutout?src=a 1x, /api/v1/shop/cutout?src=b 2x" alt="">' ),
			{ managed: true }
		);
		expect( srcset ).toHaveLength( 1 );
	} );

	it( 'passes a declared feed route and flags an undeclared one', () => {
		expect(
			checkSameOriginApiAssets( doc( '<img src="/api/feed/wire" alt="">' ), { managed: true, feeds: [ 'wire' ] } )
		).toEqual( [] );
		const findings = checkSameOriginApiAssets( doc( '<img src="/api/feed/section-grow" alt="">' ), {
			managed: true,
			feeds: [ 'wire' ],
		} );
		expect( findings.map( ( finding ) => finding.subject ) ).toEqual( [ '/api/feed/section-grow' ] );
	} );

	it( 'passes forge-owned runtime routes on any tier', () => {
		const html = [
			'<link rel="icon" href="/api/health">',
			'<img src="/api/manage/login" alt="">',
			'<img src="/api/forms/submit" alt="">',
			'<img src="/api/preview" alt="">',
			'<img src="/api/revalidate" alt="">',
		].join( '\n' );
		expect( checkSameOriginApiAssets( doc( html ) ) ).toEqual( [] );
	} );

	it( 'allows the commerce proxy contract only on a managed profile', () => {
		const html = '<img src="/api/products/12/photo.png" alt="">';
		expect( checkSameOriginApiAssets( doc( html ), { managed: true } ) ).toEqual( [] );
		expect( checkSameOriginApiAssets( doc( html ), { managed: false } ) ).toHaveLength( 1 );
		// The prefix match is on a segment boundary — a lookalike is not the contract.
		expect( checkSameOriginApiAssets( doc( '<img src="/api/productsfoo/x.png" alt="">' ), { managed: true } ) ).toHaveLength( 1 );
	} );

	it( 'ignores a fetch in a script and an <a href> link — neither is an asset the page loads', () => {
		const html = [
			'<script>fetch("/api/v1/shop/cutout?src=x"); new URL("/api/v1/shop/cutout", location.href);</script>',
			'<a href="/api/v1/shop/cutout?src=x">quick view</a>',
		].join( '\n' );
		expect( checkSameOriginApiAssets( doc( html ), { managed: true } ) ).toEqual( [] );
	} );

	it( 'skips unexpanded templates and percent-encoded paths', () => {
		const html = '<img src="/api/feed/${name}" alt=""><img src="/api/v1/shop%2Fcutout" alt="">';
		expect( checkSameOriginApiAssets( doc( html ), { managed: true } ) ).toEqual( [] );
	} );

	it( 'reports one finding per unknown path across documents', () => {
		const documents = [
			{ file: 'a/index.html', html: '<img src="/api/v1/shop/cutout?src=1" alt="">' },
			{ file: 'b/index.html', html: '<img src="/api/v1/shop/cutout?src=2" alt="">' },
		];
		expect( checkSameOriginApiAssets( documents, { managed: true } ) ).toHaveLength( 1 );
	} );
} );

describe( 'composition — band balance', () => {
	it( 'warns on a height floor with no vertical intent', () => {
		const findings = checkBandBalance( [ section( { id: 'abc', minHeight: '900px' } ) ] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'band.unbalanced-height', severity: 'warn', subject: 'abc' } );
	} );

	it( 'passes when valign is declared', () => {
		expect( checkBandBalance( [ section( { id: 'abc', minHeight: '900px', valign: 'center' } ) ] ) ).toEqual( [] );
	} );

	it( 'passes when a padding or box is declared', () => {
		expect( checkBandBalance( [ section( { id: 'a', minHeight: '900px', padding: '100px 0' } ) ] ) ).toEqual( [] );
		expect( checkBandBalance( [ section( { id: 'b', minHeight: '900px', box: {} } ) ] ) ).toEqual( [] );
	} );

	it( 'reads a measured floor from bandFacts', () => {
		const findings = checkBandBalance( [ section( { id: 'xyz' } ) ], { xyz: { minHeight: { desktop: '680px' } } } );
		expect( findings ).toHaveLength( 1 );
	} );

	it( 'ignores a band with no floor', () => {
		expect( checkBandBalance( [ section( { id: 'free' } ) ] ) ).toEqual( [] );
	} );
} );

describe( 'composition — rhythm', () => {
	it( 'warns on an off-scale padding', () => {
		const findings = checkRhythm( [ section( { id: 'abc', padding: '38px 0px 38px 0px' } ) ] );
		expect( findings ).toHaveLength( 2 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'rhythm.off-scale', severity: 'warn' } );
	} );

	it( 'passes the 4/8pt half-step and its ±1px tolerance', () => {
		expect( checkRhythm( [ section( { id: 'a', padding: '100px 0px 100px 0px', marginTop: '200px' } ) ] ) ).toEqual( [] );
		expect( checkRhythm( [ section( { id: 'b', padding: '15.5938px' } ) ] ) ).toEqual( [] );
		expect( checkRhythm( [ section( { id: 'c', padding: '3rem' } ) ] ) ).toEqual( [] );
	} );

	it( 'skips values it cannot judge statically', () => {
		expect( checkRhythm( [ section( { id: 'abc', padding: 'clamp(1rem, 4vw, 2rem)' } ) ] ) ).toEqual( [] );
	} );

	it( 'checks every device of a per-device map', () => {
		const findings = checkRhythm( [ section( { id: 'abc', padding: { desktop: '100px', mobile: '32px 24px' } } ) ] );
		expect( findings ).toHaveLength( 0 );
		const off = checkRhythm( [ section( { id: 'abc', padding: { desktop: '100px', mobile: '30px 24px' } } ) ] );
		expect( off ).toHaveLength( 1 );
	} );
} );

describe( 'composition — lane gutters', () => {
	it( 'warns when a painted lane declares no box', () => {
		const findings = checkLaneGutters( [
			section( { id: 'svc', columns: [ { width: 30, bgColor: '#dd3333' }, { width: 30 }, { width: 40 } ] } ),
		] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'band.flush-lane', severity: 'warn', subject: 'svc' } );
	} );

	it( 'passes when the band declares a box', () => {
		expect(
			checkLaneGutters( [
				section( {
					id: 'svc',
					box: { 'elementor-widget-wrap': { base: 'padding:40px' } },
					columns: [ { width: 30, bgImage: '/media/x.png' }, { width: 70 } ],
				} ),
			] )
		).toEqual( [] );
	} );

	it( 'ignores an unpainted multi-column band', () => {
		expect( checkLaneGutters( [ section( { id: 'two', columns: [ { width: 50 }, { width: 50 } ] } ) ] ) ).toEqual( [] );
	} );
} );

describe( 'composition — report', () => {
	const profile = {
		design: {
			sections: [
				{ id: 'hero', minHeight: '900px', valign: 'center', padding: '100px 0' },
				{ id: 'svc', columns: [ { width: 30, bgColor: '#dd3333' }, { width: 70 } ] },
			],
		},
		bandFacts: {},
	} as unknown as SiteProfile;

	it( 'is ok with warnings only', () => {
		const report = composeReport( {
			profile,
			dtcg: tokens( COMPLETE ),
			documents: [ { file: 'index.html', html: '<p>clean</p>' } ],
		} );
		expect( report.ok ).toBe( true );
		expect( report.stats.errors ).toBe( 0 );
		expect( report.stats.warnings ).toBeGreaterThan( 0 );
		expect( report.stats.bands ).toBe( 2 );
	} );

	it( 'is not ok on an error', () => {
		const report = composeReport( {
			profile,
			dtcg: tokens( COMPLETE ),
			documents: [ { file: 'index.html', html: '<img src="/wp-content/uploads/x.png">' } ],
		} );
		expect( report.ok ).toBe( false );
		expect( report.stats.errors ).toBe( 1 );
	} );

	it( 'skips the token check when no document was emitted', () => {
		const report = composeReport( { profile, documents: [ { file: 'index.html', html: '' } ] } );
		expect( report.findings.some( ( finding ) => finding.code.startsWith( 'tokens.' ) ) ).toBe( false );
	} );

	it( 'passes the profile media endpoints and feeds into the same-origin API asset check', () => {
		const html = '<img src="/api/v1/shop/cutout?src=x" alt=""><img src="/api/feed/wire" alt="">';
		const bare = composeReport( {
			profile: { ...profile, deploy: { runtime: 'managed' } } as unknown as SiteProfile,
			dtcg: tokens( COMPLETE ),
			documents: [ { file: 'index.html', html } ],
		} );
		expect( bare.ok ).toBe( false );
		expect( bare.findings.filter( ( finding ) => finding.code === 'assets.unknown-api-asset' ).map( ( finding ) => finding.subject ) ).toEqual( [
			'/api/v1/shop/cutout',
			'/api/feed/wire',
		] );

		const declared = composeReport( {
			profile: {
				...profile,
				deploy: { runtime: 'managed' },
				media: { endpoints: [ { path: '/api/v1/shop/cutout', upstream: 'https://source.test/api/v1/shop/cutout' } ] },
				feeds: [ { name: 'wire', url: 'https://source.test/api/v1/wire' } ],
			} as unknown as SiteProfile,
			dtcg: tokens( COMPLETE ),
			documents: [ { file: 'index.html', html } ],
		} );
		expect( declared.findings.some( ( finding ) => finding.code === 'assets.unknown-api-asset' ) ).toBe( false );
	} );
} );
