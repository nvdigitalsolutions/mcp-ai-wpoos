// SPDX-License-Identifier: MIT
/**
 * @fileoverview The feed band composition MODEL (lib/feed-band-model.ts).
 *
 * The model is a pure mirror of the design's React composer `Sa` (`ln`/`on`/
 * `cn`). These tests pin the algorithm's PROOF BY NUMBERS: a newest-first wire
 * of one topic interleaves to span topics; the band kinds come from the six-
 * item window; the flat variant is cols=1; the section lead band is first.
 */

import { describe, expect, it } from 'vitest';
import {
	composeBands,
	composeFeed,
	columnsForWidth,
	firstPerTopic,
	interleaveByTopic,
	radarSplit,
	selectWireItems,
	visibleCount,
} from '../lib/feed-band-model.ts';
import type { FeedItem } from '../lib/feed-band-model.ts';

const item = ( over: Partial< FeedItem > ): FeedItem => ( { category: 'ai', title: 'x', ...over } );

const wire = (): FeedItem[] => {
	// newest-first: 12 AI (no image) then balanced topics.
	const out: FeedItem[] = [];
	for ( let i = 0; i < 12; i++ ) {
		out.push( item( { category: 'ai', publisher_url: `https://ai/${ i }` } ) );
	}
	const cats = [ 'cannabis', 'crypto', 'market', 'psychedelics' ];
	for ( let i = 0; i < 24; i++ ) {
		const category = cats[ i % cats.length ];
		out.push( item( { category, publisher_url: `https://${ category }/${ i }`, image_url: i % 3 === 0 ? `https://img/${ i }.jpg` : null } ) );
	}
	return out;
};

describe( 'feed band model — selection (ln / on / cn)', () => {
	it( 'interleaveByTopic round-robins by category', () => {
		const list = [ item( { category: 'a', publisher_url: 'a1' } ), item( { category: 'b', publisher_url: 'b1' } ), item( { category: 'a', publisher_url: 'a2' } ), item( { category: 'b', publisher_url: 'b2' } ) ];
		const out = interleaveByTopic( list ).map( ( i ) => i.publisher_url );
		expect( out ).toEqual( [ 'a1', 'b1', 'a2', 'b2' ] );
	} );

	it( 'firstPerTopic takes one per category (the radar)', () => {
		const list = [ item( { category: 'a', publisher_url: 'a1' } ), item( { category: 'a', publisher_url: 'a2' } ), item( { category: 'b', publisher_url: 'b1' } ) ];
		expect( firstPerTopic( list ).map( ( i ) => i.publisher_url ) ).toEqual( [ 'a1', 'b1' ] );
	} );

	it( 'radarSplit pins the first-per-topic publishers when excludeCover', () => {
		const list = wire();
		const { radar, news } = radarSplit( list, true );
		expect( radar.length ).toBeLessThanOrEqual( 13 );
		expect( news.length ).toBeGreaterThan( 0 );
		// none of the pinned radar keys repeat in news
		const pinned = new Set( firstPerTopic( list ).map( ( i ) => i.publisher_url ) );
		expect( news.every( ( i ) => ! pinned.has( i.publisher_url ) ) ).toBe( true );
	} );

	it( 'selectWireItems interleaved spreads the 12 over topics', () => {
		const selected = selectWireItems( wire(), 'interleaved', true ).slice( 0, 12 );
		const cats = new Set( selected.map( ( i ) => i.category ) );
		expect( cats.size ).toBeGreaterThan( 1 );
		expect( selected.some( ( i ) => i.image_url ) ).toBe( true );
	} );

	it( 'selectWireItems latest keeps the raw newest-first order', () => {
		const list = wire();
		expect( selectWireItems( list, 'latest', true )[ 0 ] ).toBe( list[ 0 ] );
	} );

	it( 'selectWireItems radar is one-per-topic', () => {
		const radar = selectWireItems( wire(), 'radar', true );
		expect( radar.length ).toBe( new Set( wire().map( ( i ) => i.category ) ).size );
	} );
} );

describe( 'feed band model — composition (Sa / pi)', () => {
	it( 'cols=1 returns ONE flat band (no pairing)', () => {
		const bands = composeBands( wire().slice( 0, 5 ), 1 );
		expect( bands.length ).toBe( 1 );
		expect( bands[ 0 ].kind ).toBe( 'flat' );
		expect( bands[ 0 ].cols.length ).toBe( 5 );
	} );

	it( 'an all-text window is a text band, one item per column', () => {
		const bands = composeBands( Array.from( { length: 6 }, ( _, i ) => item( { publisher_url: `t/${ i }` } ) ), 3 );
		expect( bands[ 0 ].kind ).toBe( 'text' );
		expect( bands[ 0 ].cols.length ).toBe( 3 );
		expect( bands[ 0 ].cols.every( ( c ) => c.length === 1 ) ).toBe( true );
	} );

	it( 'a mixed window leads with an image and pairs text items', () => {
		const items: FeedItem[] = Array.from( { length: 6 }, ( _, i ) => item( { publisher_url: `m/${ i }`, image_url: i === 0 ? `https://img/${ i }.jpg` : null } ) );
		const bands = composeBands( items, 3 );
		expect( bands[ 0 ].kind ).toBe( 'mixed' );
		// col 0 is the image item; a later col is a pair of two text items
		expect( bands[ 0 ].cols[ 0 ][ 0 ].image_url ).toBeTruthy();
		expect( bands[ 0 ].cols.some( ( c ) => c.length === 2 ) ).toBe( true );
	} );

	it( 'a section lead band is first, then composeBands on the rest', () => {
		const bands = composeFeed( { items: wire(), cols: 3, selection: 'latest', leadCount: 4 } );
		expect( bands[ 0 ].cols.length ).toBe( 4 );
		expect( bands[ 0 ].cols.every( ( c ) => c.length === 1 ) ).toBe( true );
		expect( bands.length ).toBeGreaterThan( 1 );
	} );

	it( 'the responsive columns are 3 / 2 / 1 (<=680 / <=900)', () => {
		expect( columnsForWidth( 1440 ) ).toBe( 3 );
		expect( columnsForWidth( 800 ) ).toBe( 2 );
		expect( columnsForWidth( 480 ) ).toBe( 1 );
	} );

	it( 'the visible count defaults to 12, 4 on a single column', () => {
		expect( visibleCount( 3 ) ).toBe( 12 );
		expect( visibleCount( 1 ) ).toBe( 4 );
		// the /news full page is always 12 (d)
		expect( visibleCount( 1, true ) ).toBe( 12 );
	} );
} );
