// SPDX-License-Identifier: MIT
/**
 * @fileoverview The design <-> build class-set diff (Proposal 230 §9.6) — the
 * browser-free half: token extraction, the diff, and the structural finding.
 */

import { describe, expect, it } from 'vitest';

import {
	classSetFindings,
	classTokensFromHtml,
	classTokensFromLists,
	diffClassSets,
	isRealClassToken,
} from '../lib/class-set-diff.ts';

describe( 'class-set-diff — token extraction', () => {
	it( 'drops template artifacts (a static scan of an unrendered template)', () => {
		expect( isRealClassToken( 'story-card' ) ).toBe( true );
		expect( isRealClassToken( '${cls}' ) ).toBe( false );
		expect( isRealClassToken( 'cover-image${isArt' ) ).toBe( false );
		expect( isRealClassToken( '' ) ).toBe( false );
		expect( isRealClassToken( '1st' ) ).toBe( false );
	} );

	it( 'counts class tokens from HTML (multiset)', () => {
		const counts = classTokensFromHtml(
			'<div class="a b"><span class="a ${x}"><i class="a"></i></div>'
		);
		expect( counts.get( 'a' ) ).toBe( 3 );
		expect( counts.get( 'b' ) ).toBe( 1 );
		expect( counts.has( '${x}' ) ).toBe( false );
	} );

	it( 'counts class tokens from element class lists (the rendered DOM)', () => {
		const counts = classTokensFromLists( [ [ 'a', 'b' ], [ 'a' ] ] );
		expect( counts.get( 'a' ) ).toBe( 2 );
		expect( counts.get( 'b' ) ).toBe( 1 );
	} );
} );

describe( 'class-set-diff — the diff', () => {
	const source = new Map( [
		[ 'rail-section', 4 ],
		[ 'card-excerpt', 12 ],
		[ 'feed-card', 3 ],
	] );
	const built = new Map( [
		[ 'home-archive', 1 ],
		[ 'story-card', 6 ],
		[ 'feed-card', 12 ],
	] );

	it( 'names the source-only classes as missing, most-used first', () => {
		const diff = diffClassSets( source, built );
		expect( diff.missing.map( ( m ) => m.name ) ).toEqual( [ 'card-excerpt', 'rail-section' ] );
		expect( diff.missing[ 0 ].count ).toBe( 12 );
		expect( diff.extra.map( ( e ) => e.name ) ).toEqual( [ 'story-card', 'home-archive' ] );
		expect( diff.sourceCount ).toBe( 3 );
		expect( diff.builtCount ).toBe( 3 );
	} );

	it( 'honours the ignore allowlist on both sides', () => {
		const diff = diffClassSets( source, built, { ignore: [ 'card-excerpt', 'story-card' ] } );
		expect( diff.missing.map( ( m ) => m.name ) ).toEqual( [ 'rail-section' ] );
		expect( diff.extra.map( ( e ) => e.name ) ).toEqual( [ 'home-archive' ] );
	} );
} );

describe( 'class-set-diff — the structural finding', () => {
	it( 'emits nothing when the build emits every source class', () => {
		const same = new Map( [ [ 'a', 1 ] ] );
		expect( classSetFindings( diffClassSets( same, same ) ) ).toEqual( [] );
	} );

	it( 'emits ONE advisory finding naming the missing classes and the overflow', () => {
		const source = new Map( [ [ 'a', 1 ], [ 'b', 1 ], [ 'c', 1 ] ] );
		const built = new Map<string, number>();
		const findings = classSetFindings( diffClassSets( source, built ), { limit: 2 } );
		expect( findings ).toHaveLength( 1 );
		expect( findings[ 0 ].kind ).toBe( 'class-set-missing' );
		expect( findings[ 0 ].severity ).toBe( 'warn' );
		expect( findings[ 0 ].note ).toContain( '3 source class(es)' );
		expect( findings[ 0 ].note ).toContain( 'a, b' );
		expect( findings[ 0 ].note ).toContain( '(+1 more)' );
	} );
} );
