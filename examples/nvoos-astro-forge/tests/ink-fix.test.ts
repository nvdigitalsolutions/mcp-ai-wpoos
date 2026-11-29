// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins the measure -> fix decisions of the element-surface ink loop.
 *
 * Which role a failing element belongs to, which compliant ink is chosen (brand
 * ink before black/white), and that the profile is cloned rather than mutated.
 */
// ---------------------------------------------------------------------------
// ink-fix.test.ts — the measure→fix loop for element-surface contrast
// (Proposal 172 §4).
//
// Pins the repair DECISIONS: which role a failing element belongs to, which
// compliant ink is chosen (brand ink first, then black/white), and that the
// profile is cloned rather than mutated.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';

import { applyInkRepairs, planInkRepairs, suggestInk } from '../lib/ink-fix.ts';
import type { ContrastSample } from '../lib/rendered-audit.ts';
import type { SiteProfile } from '../lib/types.ts';

const sample = ( overrides: Partial< ContrastSample > = {} ): ContrastSample => ( {
	band: 'svc',
	tag: 'p',
	text: 'copy',
	color: '#7a7a7a',
	background: '#f7fafc',
	sizePx: 17,
	weight: 400,
	className: '',
	...overrides,
} );

const profile = (): SiteProfile =>
	( {
		design: {
			tokens: { ink: '#2d3748' },
			sections: [ { id: 'svc' }, { id: 'other' } ],
		},
	} as unknown as SiteProfile );

describe( 'ink fix — suggestInk', () => {
	it( 'prefers the brand ink when it passes', () => {
		expect( suggestInk( '#f7fafc', 4.5, '#2d3748' ) ).toBe( '#2d3748' );
	} );

	it( 'ignores a brand ink that does not pass', () => {
		expect( suggestInk( '#4a4a4a', 4.5, '#2d3748' ) ).toBe( '#ffffff' );
	} );

	it( 'falls back to black/white, whichever wins', () => {
		expect( suggestInk( '#ffffff', 4.5 ) ).toBe( '#111111' );
		expect( suggestInk( '#000000', 4.5 ) ).toBe( '#ffffff' );
	} );

	it( 'picks whichever polarity clears the threshold', () => {
		// #767676 is 4.54:1 with white and 4.14:1 with the near-black #111111, so
		// white is the only compliant option — the fallback is a real measurement,
		// not a guess.
		expect( suggestInk( '#767676', 4.5 ) ).toBe( '#ffffff' );
	} );

	it( 'says nothing when the surface cannot support the requirement at all', () => {
		// AAA (7:1) is unreachable on a mid-grey with either polarity.
		expect( suggestInk( '#767676', 7 ) ).toBeUndefined();
	} );
} );

describe( 'ink fix — planInkRepairs', () => {
	it( 'plans one repair for a failing body sample', () => {
		const repairs = planInkRepairs( [ sample() ], '#2d3748' );
		expect( repairs ).toHaveLength( 1 );
		expect( repairs[ 0 ] ).toMatchObject( { band: 'svc', role: 'body', to: '#2d3748' } );
	} );

	it( 'recognises a kicker by its class', () => {
		const repairs = planInkRepairs( [ sample( { className: 'ds-eyebrow' } ) ], '#2d3748' );
		expect( repairs[ 0 ].role ).toBe( 'eyebrow' );
	} );

	it( 'keeps body and kicker as separate repairs in one band', () => {
		const repairs = planInkRepairs( [ sample(), sample( { className: 'ds-eyebrow', sizePx: 14 } ) ], '#2d3748' );
		expect( repairs.map( ( repair ) => repair.role ).sort() ).toEqual( [ 'body', 'eyebrow' ] );
	} );

	it( 'picks the WORST failing sample per band and role', () => {
		const repairs = planInkRepairs( [ sample(), sample( { color: '#9a9a9a' } ) ], '#2d3748' );
		expect( repairs ).toHaveLength( 1 );
		expect( repairs[ 0 ].from ).toBe( '#9a9a9a' );
	} );

	it( 'skips passing samples and photo surfaces', () => {
		expect( planInkRepairs( [ sample( { color: '#2d3748' } ) ], '#2d3748' ) ).toEqual( [] );
		expect( planInkRepairs( [ sample( { photo: true } ) ], '#2d3748' ) ).toEqual( [] );
	} );

	it( 'judges large text at 3:1', () => {
		expect( planInkRepairs( [ sample( { sizePx: 30 } ) ], '#2d3748' ) ).toEqual( [] );
	} );
} );

describe( 'ink fix — applyInkRepairs', () => {
	it( 'writes body and eyebrow pins and records the measurement', () => {
		const repairs = planInkRepairs(
			[ sample(), sample( { className: 'ds-eyebrow', sizePx: 14 } ) ],
			'#2d3748'
		);
		const { profile: patched, pins } = applyInkRepairs( profile(), repairs );
		const sections = patched.design?.sections ?? [];
		expect( sections.find( ( section ) => section.id === 'svc' )?.type?.body?.color ).toBe( '#2d3748' );
		expect( sections.find( ( section ) => section.id === 'svc' )?.type?.eyebrow?.color ).toBe( '#2d3748' );
		expect( pins ).toHaveLength( 2 );
		expect( pins[ 0 ].path ).toMatch( /^sections\.svc\.type\./ );
		expect( pins[ 0 ].why ).toContain( 'below AA' );
	} );

	it( 'does not mutate the original profile', () => {
		const original = profile();
		applyInkRepairs( original, planInkRepairs( [ sample() ], '#2d3748' ) );
		expect( original.design?.sections?.[ 0 ].type ).toBeUndefined();
		expect( original.pins ).toBeUndefined();
	} );

	it( 'ignores a band that is not in the profile', () => {
		const { pins } = applyInkRepairs( profile(), [
			{ band: 'missing', role: 'body', from: '#7a7a7a', to: '#2d3748', background: '#f7fafc', ratio: 4.29 },
		] );
		expect( pins ).toEqual( [] );
	} );
} );
