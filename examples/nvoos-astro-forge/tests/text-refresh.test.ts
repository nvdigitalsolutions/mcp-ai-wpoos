// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins `refreshTextBaseline` — the per-band baseline refresh used
 * by `forge text`.
 *
 * Invariant: the refreshed baseline is extracted from the document the BUILD
 * renders (the materialized page), with the analyze-time ids and anchors, and a
 * document that yields no band text can never replace a real baseline. Getting
 * this wrong silently switches the per-band text gate off, which is the exact
 * failure mode the gate exists to prevent.
 */

import { describe, expect, it } from 'vitest';

import { refreshTextBaseline } from '../lib/text-refresh.ts';

/** Two addressable bands plus chrome the extractor should ignore per band. */
const DOC = `<!doctype html><html><body>
	<header><a href="/">nav word</a></header>
	<section id="hero"><h1>Welcome to the studio</h1><p>We build things.</p></section>
	<section id="contact"><h2>Contact us</h2><p>Tell us about your venue.</p></section>
	<footer>copyright notice</footer>
</body></html>`;

function profileWith( text: { id: string; text: string }[] ) {
	return {
		url: 'https://example.test',
		design: {
			sections: [
				{ id: 'hero', anchor: 'hero' },
				{ id: 'contact', anchor: 'contact' },
				{ id: 'missing', anchor: 'nowhere' },
			],
		},
		text: {
			capturedAt: '2026-01-01T00:00:00.000Z',
			url: 'https://example.test',
			page: 'stale page',
			sections: text,
			skipped: [],
		},
	} as unknown as Parameters< typeof refreshTextBaseline >[ 0 ];
}

describe( 'refreshTextBaseline', () => {
	it( 'replaces a stale band from the document and reports the movement', () => {
		const result = refreshTextBaseline(
			profileWith( [
				{ id: 'hero', text: 'welcome to the studio we build things' },
				{ id: 'contact', text: 'old copy that the site replaced' },
			] ),
			DOC,
			{ capturedAt: '2026-02-02T00:00:00.000Z', source: 'materialized' }
		);

		const byId = new Map( result.bands.map( ( band ) => [ band.id, band ] ) );
		// Identical copy keeps everything it had (lengths can differ by the
		// extractor's punctuation folding; the coverage is the invariant).
		expect( byId.get( 'hero' )?.coverage ).toBe( 1 );

		// The rewritten band is the point of the command: near-zero carry-over,
		// yet its text is now the document's own.
		expect( byId.get( 'contact' )?.coverage ).toBeLessThan( 0.2 );
		const contact = result.text.sections.find( ( section ) => section.id === 'contact' );
		expect( contact?.text ).toContain( 'tell us about your venue' );

		expect( result.text.capturedAt ).toBe( '2026-02-02T00:00:00.000Z' );
		expect( result.text.source ).toBe( 'materialized' );
		expect( result.missing ).toEqual( [ 'missing' ] );
		expect( result.empty ).toBe( false );
	} );

	it( 'never reports a band as deducible when its node is absent', () => {
		const result = refreshTextBaseline( profileWith( [] ), DOC );
		expect( result.missing ).toContain( 'missing' );
		// An absent band is skipped by the gate, not failed on invented text.
		expect( result.bands.some( ( band ) => band.id === 'missing' ) ).toBe( false );
	} );

	it( 'flags an EMPTY extraction so the caller can refuse to write', () => {
		const result = refreshTextBaseline( profileWith( [] ), '<html><body><p>no ids</p></body></html>' );
		expect( result.text.sections ).toEqual( [] );
		expect( result.empty ).toBe( true );
	} );

	it( 'reports baseline ids the profile no longer declares as dropped', () => {
		const result = refreshTextBaseline(
			profileWith( [
				{ id: 'hero', text: 'welcome to the studio we build things' },
				{ id: 'retired-band', text: 'gone from the design block' },
			] ),
			DOC
		);
		expect( result.dropped ).toEqual( [ 'retired-band' ] );
		// A dropped id is reported, never carried into the new baseline.
		expect( result.text.sections.some( ( section ) => section.id === 'retired-band' ) ).toBe( false );
	} );
} );
