// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins the browser-backed classification decisions (Proposal 172 Phase 3b).
 *
 * The browser orchestration itself is exercised by running the CLI against a
 * real build; these tests pin the DECISIONS, which is where a gate goes wrong:
 * the WCAG size threshold, the dead-space rule, and refusing to judge geometry
 * when the stylesheet never applied.
 */
// ---------------------------------------------------------------------------
// rendered-audit.test.ts — the browser-backed classification (Proposal 172 Phase 3b).
//
// The browser orchestration is exercised by running the CLI against a real
// build; these tests pin the DECISIONS, which is where a gate goes wrong: the
// WCAG size threshold, the dead-space rule, and — most importantly — refusing to
// judge geometry when the stylesheet never applied.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';

import {
	auditRendered,
	checkRenderedBalance,
	checkRenderedContrast,
	checkStylesheetApplied,
	requiredContrast,
} from '../lib/rendered-audit.ts';
import type { ContrastSample, RenderedBand, StylesheetState } from '../lib/rendered-audit.ts';

const APPLIED: StylesheetState = { sheets: 3, forgeInk: '#2d3748', links: 1 };

const sample = ( overrides: Partial< ContrastSample > = {} ): ContrastSample => ( {
	band: 'b1',
	tag: 'p',
	text: 'copy',
	color: '#7a7a7a',
	background: '#ffffff',
	sizePx: 17,
	weight: 400,
	...overrides,
} );

const band = ( overrides: Partial< RenderedBand > = {} ): RenderedBand => ( {
	id: 'b1',
	height: 900,
	topGap: 0,
	bottomGap: 285,
	...overrides,
} );

describe( 'rendered audit — WCAG thresholds (2.2 SC 1.4.3)', () => {
	it( 'requires 4.5:1 for normal text', () => {
		expect( requiredContrast( 16, 400 ) ).toBe( 4.5 );
		expect( requiredContrast( 23.9, 400 ) ).toBe( 4.5 );
	} );

	it( 'requires 3:1 for large text (>=24px, or >=18.66px bold)', () => {
		expect( requiredContrast( 24, 400 ) ).toBe( 3 );
		expect( requiredContrast( 18.66, 700 ) ).toBe( 3 );
		expect( requiredContrast( 42, 700 ) ).toBe( 3 );
	} );
} );

describe( 'rendered audit — stylesheet applied', () => {
	it( 'passes when the token block resolved', () => {
		expect( checkStylesheetApplied( APPLIED ) ).toEqual( [] );
	} );

	it( 'fails when --forge-ink does not resolve', () => {
		const findings = checkStylesheetApplied( { ...APPLIED, forgeInk: '' } );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'render.css-not-applied', severity: 'error' } );
	} );

	it( 'fails when links exist but no rules are readable', () => {
		const findings = checkStylesheetApplied( { sheets: 0, forgeInk: '#000', links: 2 } );
		expect( findings[ 0 ] ).toMatchObject( { code: 'render.stylesheet-blocked', severity: 'error' } );
	} );
} );

describe( 'rendered audit — live balance', () => {
	it( 'reports a top-aligned band with dead space below', () => {
		const findings = checkRenderedBalance( [ band() ] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'render.unbalanced-band', severity: 'warn', subject: 'b1' } );
		expect( findings[ 0 ].message ).toContain( 'below' );
	} );

	it( 'passes a balanced band', () => {
		expect( checkRenderedBalance( [ band( { topGap: 142, bottomGap: 142 } ) ] ) ).toEqual( [] );
	} );

	it( 'ignores dead space under the floor', () => {
		expect( checkRenderedBalance( [ band( { bottomGap: 40 } ) ] ) ).toEqual( [] );
	} );

	it( 'reports a bottom-aligned band too', () => {
		const findings = checkRenderedBalance( [ band( { topGap: 300, bottomGap: 2 } ) ] );
		expect( findings[ 0 ].message ).toContain( 'above' );
	} );
} );

describe( 'rendered audit — element-surface contrast', () => {
	it( 'fails the measured 4.10-4.29:1 grey on white', () => {
		const findings = checkRenderedContrast( [ sample() ] );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ] ).toMatchObject( { code: 'render.contrast', severity: 'error' } );
	} );

	it( 'passes the pinned ink on white', () => {
		expect( checkRenderedContrast( [ sample( { color: '#2d3748' } ) ] ) ).toEqual( [] );
	} );

	it( 'passes the same grey when it is LARGE text (3:1)', () => {
		expect( checkRenderedContrast( [ sample( { sizePx: 30 } ) ] ) ).toEqual( [] );
	} );

	it( 'judges the element surface, not the band surface', () => {
		// #2d3748 on a dark card is 1.75:1 — the regression that made the
		// band-type guard conservative. The element-surface sample catches it.
		const findings = checkRenderedContrast( [ sample( { color: '#2d3748', background: '#4a4a4a' } ) ] );
		expect( findings ).toHaveLength( 1 );
	} );

	it( 'collapses duplicates per band, colour and background', () => {
		const findings = checkRenderedContrast( [ sample(), sample( { text: 'another' } ), sample( { tag: 'li' } ) ] );
		expect( findings ).toHaveLength( 1 );
	} );

	it( 'keeps distinct bands separate', () => {
		const findings = checkRenderedContrast( [ sample(), sample( { band: 'b2' } ) ] );
		expect( findings ).toHaveLength( 2 );
	} );
} );

describe( 'rendered audit — the guard that matters', () => {
	it( 'reports the stylesheet findings and NOT the geometry/contrast noise', () => {
		const findings = auditRendered( {
			stylesheets: { sheets: 0, forgeInk: '', links: 1 },
			bands: [ band() ],
			contrast: [ sample() ],
		} );
		// Both style findings are real (no readable rules AND no token block); what
		// must NOT appear is a geometry or contrast verdict measured on a
		// default-styled page.
		expect( findings.every( ( finding ) => finding.code.startsWith( 'render.css' ) || finding.code === 'render.stylesheet-blocked' ) ).toBe( true );
		expect( findings.some( ( finding ) => finding.code === 'render.unbalanced-band' ) ).toBe( false );
		expect( findings.some( ( finding ) => finding.code === 'render.contrast' ) ).toBe( false );
	} );

	it( 'runs both checks when the stylesheet applied', () => {
		const findings = auditRendered( { stylesheets: APPLIED, bands: [ band() ], contrast: [ sample() ] } );
		expect( findings.map( ( finding ) => finding.code ) ).toEqual( [ 'render.unbalanced-band', 'render.contrast' ] );
	} );
} );
