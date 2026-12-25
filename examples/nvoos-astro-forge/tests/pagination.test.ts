// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 227 — the paging helpers.
 *
 * The archive index (`/latest`), the section landings (`/section/<slug>/`) and
 * the category archives all paginate the SAME way: 12 per page, crawlable
 * path-based pages, self-canonical, a count line in the header. These tests pin
 * the shared definitions so the routes cannot drift.
 */

import { describe, expect, it } from 'vitest';

import { countLine, pageCount, pagedPath, paginate } from '../templates/blog/src/lib/pagination.ts';
import { LATEST_PAGE_SIZE, latestPagePath, latestTitle } from '../templates/blog/src/lib/latest-paths.ts';
import { sectionPagePath, SECTION_PAGE_SIZE } from '../templates/blog/src/lib/section-paths.ts';
import { SHOP_PAGE_SIZE, shopPagePath, shopTitle } from '../templates/blog/src/lib/shop-paths.ts';

describe( 'pagination helpers (Proposal 227)', () => {
	it( 'splits into pages of 12 with at least one page even when empty', () => {
		expect( paginate( [], 12 ) ).toEqual( [ [] ] );
		expect( paginate( Array.from( { length: 13 }, ( _, i ) => i ), 12 ).map( ( p ) => p.length ) ).toEqual( [ 12, 1 ] );
		expect( pageCount( 537, 12 ) ).toBe( 45 ); // the design: "537 stories · page 1 of 45"
		expect( pageCount( 0, 12 ) ).toBe( 1 );
	} );

	it( 'builds path-based page URLs (page 1 is the base, later pages nested)', () => {
		expect( pagedPath( '/latest', 1 ) ).toBe( '/latest/' );
		expect( pagedPath( '/latest', 2 ) ).toBe( '/latest/page/2/' );
		expect( pagedPath( '/latest/', 2 ) ).toBe( '/latest/page/2/' );
		expect( latestPagePath( 1 ) ).toBe( '/latest/' );
		expect( latestPagePath( 3 ) ).toBe( '/latest/page/3/' );
		expect( sectionPagePath( 'business', 1 ) ).toBe( '/section/business/' );
		expect( sectionPagePath( 'business', 2 ) ).toBe( '/section/business/page/2/' );
	} );

	it( 'formats the design count line exactly', () => {
		expect( countLine( 537, 1, 45 ) ).toBe( '537 stories · page 1 of 45' );
		expect( countLine( 149, 1, 13 ) ).toBe( '149 stories · page 1 of 13' );
		expect( countLine( 109, 1, 10 ) ).toBe( '109 stories · page 1 of 10' );
		// thousands separator + custom noun
		expect( countLine( 1200, 2, 100 ) ).toBe( '1,200 stories · page 2 of 100' );
	} );

	it( 'names the archive index like the design', () => {
		expect( latestTitle( 1 ) ).toBe( 'All original stories.' );
		expect( latestTitle( 2 ) ).toBe( 'All original stories. (page 2)' );
		expect( LATEST_PAGE_SIZE ).toBe( 12 );
		expect( SECTION_PAGE_SIZE ).toBe( 12 );
	} );
} );

describe( 'shop pagination (Proposal 229 §8.29)', () => {
	it( 'pages 24 per page like the design (pageSize: 24)', () => {
		expect( SHOP_PAGE_SIZE ).toBe( 24 );
		expect( pageCount( 155, SHOP_PAGE_SIZE ) ).toBe( 7 ); // 155 -> 6 full pages + 1
		expect( paginate( Array.from( { length: 155 }, ( _, i ) => i ), SHOP_PAGE_SIZE ).map( ( p ) => p.length ) )
			.toEqual( [ 24, 24, 24, 24, 24, 24, 11 ] );
	} );

	it( 'builds crawlable path-based shop page URLs', () => {
		expect( shopPagePath( 1 ) ).toBe( '/shop/' );
		expect( shopPagePath( 2 ) ).toBe( '/shop/page/2/' );
		expect( shopPagePath( 7 ) ).toBe( '/shop/page/7/' );
	} );

	it( 'names the shop page title like the archive', () => {
		expect( shopTitle( 1 ) ).toBe( 'The Shop' );
		expect( shopTitle( 2 ) ).toBe( 'The Shop (page 2)' );
	} );
} );
