// SPDX-License-Identifier: MIT
/**
 * @fileoverview Rendered body ink beats the declared role.
 *
 * The design extraction reads CSS declarations; the browser reads what paints.
 * virtuallyjamaica: declared `text` #2a2a2a, rendered body #626262 (ΔE00 18.79).
 * `ink` is body copy, so the measurement wins — but an explicit operator pin
 * always wins, and `accent-ink` is never touched (it is contrast-derived).
 */

import { readFile } from 'node:fs/promises';

import { describe, expect, it } from 'vitest';

import { mergeTokens, renderTokenBlock } from '../lib/scaffold.ts';
import type { ForgeColorModes, ForgeDesign } from '../lib/types.ts';

const design = {
	palette: { roles: { text: '#2a2a2a', accent: '#fe6c61' }, unassigned: [] },
	typography: { scalePx: [] },
	ctaStyle: {},
	spacing: { scalePx: [] },
	radii: { valuesPx: [] },
} as unknown as ForgeDesign;

const colors: ForgeColorModes = {
	light: { body: { background: '#ffffff', text: '#626262' } },
	dark: { body: { background: '#ffffff', text: '#626262' } },
};

describe( 'mergeTokens — rendered body ink', () => {
	it( 'prefers the measured body colour over the declared role', () => {
		const tokens = mergeTokens( design, undefined, colors );
		expect( tokens.ink ).toBe( '#626262' );
	} );

	it( 'leaves accent-ink contrast-derived (never follows the body ink)', () => {
		const tokens = mergeTokens( design, undefined, colors );
		expect( tokens[ 'accent-ink' ] ).toBeDefined();
		expect( tokens[ 'accent-ink' ] ).not.toBe( '#626262' );
	} );

	it( 'keeps the declared ink when no colour baseline exists', () => {
		expect( mergeTokens( design ).ink ).toBe( '#2a2a2a' );
	} );

	it( 'lets an explicit operator override win', () => {
		expect( mergeTokens( design, { ink: '#111111' }, colors ).ink ).toBe( '#111111' );
	} );

	it( 'accepts the legacy flat baseline shape', () => {
		const flat = { body: { background: '#ffffff', text: '#626262' } } as unknown as ForgeColorModes;
		expect( mergeTokens( design, undefined, flat ).ink ).toBe( '#626262' );
	} );

	it( 'ignores an unmeasurable (transparent) body surface', () => {
		const transparent: ForgeColorModes = {
			light: { body: { background: '#ffffff', text: 'transparent' } },
		};
		expect( mergeTokens( design, undefined, transparent ).ink ).toBe( '#2a2a2a' );
	} );
} );

describe( 'renderTokenBlock — the raised surface', () => {
	it( 'emits a card token derived from the surface and the ink', () => {
		// A card painted with the page token is invisible on a page that IS that
		// token (ECA: surface #f7fafc, panel #f7fafc — 1.00:1). Deriving it from
		// the measured pair means the step is always AWAY from the canvas: deeper
		// on a light page, lighter on a dark one, with no scheme media query.
		const block = renderTokenBlock();
		expect( block ).toContain( '--forge-card:' );
		expect( block ).toContain( 'color-mix(in srgb, var(--forge-surface), var(--forge-ink) 5%)' );
	} );

	it( 'lets a profile override the elevated surface', () => {
		const block = renderTokenBlock( { card: '#ffffff' } );
		expect( block ).toContain( '--forge-card: #ffffff;' );
	} );
} );

describe( 'renderTokenBlock — the template contract', () => {
	it( 're-emits every token the template ships in its FORGE:tokens span', async () => {
		// The span is REPLACED rather than merged into, so a token the template
		// declares but DEFAULT_TOKENS omits disappears on the first apply.
		// --forge-cta did exactly that: every generated directory lost it, the
		// places sheet fell through to its hardcoded fallback, and the directory
		// CTAs rendered teal beside an azure site sheet.
		const css = await readFile(
			new URL( '../templates/blog/src/styles/global.css', import.meta.url ),
			'utf8'
		);
		const start = css.indexOf( '/* FORGE:tokens */' );
		const end = css.indexOf( '/* FORGE:tokens-end */' );
		expect( start ).toBeGreaterThan( -1 );
		expect( end ).toBeGreaterThan( start );

		const declared = [ ...css.slice( start, end ).matchAll( /--forge-([a-z0-9-]+)s*:/gi ) ].map(
			( match ) => match[ 1 ]
		);
		const emitted = new Set(
			[ ...renderTokenBlock().matchAll( /--forge-([a-z0-9-]+)s*:/g ) ].map( ( match ) => match[ 1 ] )
		);

		expect( [ ...new Set( declared ) ].filter( ( name ) => ! emitted.has( name ) ) ).toEqual( [] );
	} );
} );
