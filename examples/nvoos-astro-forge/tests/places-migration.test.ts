// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Directory Engine → Places migration script.
 *
 * Pins the three promises a migration makes: facts survive, prose does not,
 * and every listing gets a redirect. A regression here republishes scraped
 * copy or silently drops a URL, and neither shows up in a build.
 */

import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

const SCRIPT = fileURLToPath( new URL( '../scripts/migrate-places.mjs', import.meta.url ) );

interface LegacyRecord {
	id: number;
	title: string;
	slug: string;
	content: string;
	meta: Record< string, string[] >;
	categories: string[];
	locations: string[];
	tags: string[];
}

const RECORDS: LegacyRecord[] = [
	{
		id: 1,
		title: 'Full Place',
		slug: 'full-place',
		content: 'Legacy prose that must never be republished.',
		meta: {
			et_location_lat: [ '18.5' ],
			et_location_lng: [ '-77.8' ],
			et_phone: [ '+1 876 555 0000' ],
			et_url: [ 'www.example.com' ],
			address: [ '1 Main Street' ],
			et_full_location: [ 'Negril' ],
			view_count: [ '42' ],
			et_featured: [ '1' ],
			rating_score: [ '85' ],
			reviews_count: [ '12' ],
			rating_distribution: [ '{"5":9,"4":2,"3":1,"2":0,"1":1}' ],
			open_time: [ '9:00 am' ],
			close_time: [ '5:00 pm' ],
		},
		categories: [ 'restaurant' ],
		locations: [ 'negril' ],
		tags: [ 'jerk' ],
	},
	{
		id: 2,
		title: 'Null Island',
		slug: 'null-island',
		content: '',
		meta: {
			et_location_lat: [ '0' ],
			et_location_lng: [ '0' ],
		},
		categories: [],
		locations: [],
		tags: [],
	},
	{
		id: 3,
		title: 'Duplicate Slug',
		slug: 'full-place',
		content: '',
		meta: {},
		categories: [],
		locations: [],
		tags: [],
	},
	{
		id: 4,
		title: '   ',
		slug: 'blank-title',
		content: '',
		meta: {},
		categories: [],
		locations: [],
		tags: [],
	},
];

describe( 'migrate-places', () => {
	let dir: string;
	let input: string;
	let output: string;
	let redirects: string;

	beforeEach( () => {
		dir = mkdtempSync( join( tmpdir(), 'places-migration-' ) );
		input = join( dir, 'export.json' );
		output = join( dir, 'places.json' );
		redirects = join( dir, 'redirects.json' );
		writeFileSync( input, JSON.stringify( RECORDS ) );
	} );

	afterEach( () => {
		rmSync( dir, { recursive: true, force: true } );
	} );

	function run( extra: string[] = [] ): void {
		execFileSync(
			process.execPath,
			[
				SCRIPT,
				'--in',
				input,
				'--out',
				output,
				'--redirects',
				redirects,
				'--origin',
				'https://jamaicas.best',
				'--base',
				'/places',
				'--legacy-base',
				'/attraction',
				...extra,
			],
			{ stdio: 'pipe' }
		);
	}

	function read<T>( path: string ): T {
		return JSON.parse( readFileSync( path, 'utf8' ) ) as T;
	}

	it( 'carries facts and discards the prose', () => {
		run();

		const feed = read< Array< Record< string, any > > >( output );

		expect( feed ).toHaveLength( 2 );
		expect( JSON.stringify( feed ) ).not.toContain( 'Legacy prose' );
		expect( feed.every( ( item ) => item.description === '' ) ).toBe( true );

		const full = feed.find( ( item ) => item.name === 'Full Place' )!;

		expect( full.latitude ).toBe( 18.5 );
		expect( full.longitude ).toBe( -77.8 );
		expect( full.rating ).toBe( 4.25 );
		expect( full.reviews_count ).toBe( 12 );
		expect( full.review_distribution ).toEqual( { 1: 1, 2: 0, 3: 1, 4: 2, 5: 9 } );
		expect( full.hours_text ).toBe( '9:00 am – 5:00 pm' );
		expect( full.website ).toBe( 'https://www.example.com' );
		expect( full.featured ).toBe( true );
		expect( full.views ).toBe( 42 );
		expect( full.legacy_id ).toBe( 1 );
		expect( full.source_url ).toBe( 'https://jamaicas.best/attraction/full-place/' );
		// The redirect map depends on this: without a slug WordPress derives one
		// from the title and /places/<legacy-slug>/ 404s.
		expect( full.slug ).toBe( 'full-place' );
		// A window without days stays a human line; nothing is guessed.
		expect( full.hours_text ).toBe( '9:00 am – 5:00 pm' );
		expect( full.business_hours ).toBeUndefined();
		expect( full.details.legacy_content_chars ).toBeGreaterThan( 0 );
	} );

	it( 'maps serve_day indices to structured hours, 0 meaning every day', () => {
		const withDays = {
			...RECORDS[ 0 ],
			meta: { ...RECORDS[ 0 ].meta, serve_day: [ '1', '2', '3', '4', '5' ] },
		};

		writeFileSync( input, JSON.stringify( [ withDays ] ) );
		run();

		const weekdays = read< Array< Record< string, any > > >( output )[ 0 ];

		expect( Object.keys( weekdays.business_hours ) ).toEqual( [
			'monday',
			'tuesday',
			'wednesday',
			'thursday',
			'friday',
		] );
		expect( weekdays.business_hours.monday ).toBe( '09:00 - 17:00' );
		expect( weekdays.details.serve_day ).toEqual( [ '1', '2', '3', '4', '5' ] );

		const daily = {
			...RECORDS[ 0 ],
			meta: { ...RECORDS[ 0 ].meta, serve_day: [ '0' ] },
		};

		writeFileSync( input, JSON.stringify( [ daily ] ) );
		run();

		const everyDay = read< Array< Record< string, any > > >( output )[ 0 ];

		expect( Object.keys( everyDay.business_hours ) ).toHaveLength( 7 );
	} );

	it( 'rejects the null-island placeholder', () => {
		run();

		const feed = read< Array< Record< string, any > > >( output );
		const island = feed.find( ( item ) => item.name === 'Null Island' )!;

		expect( island.latitude ).toBeUndefined();
		expect( island.longitude ).toBeUndefined();
	} );

	it( 'skips a duplicate slug and a blank title', () => {
		run();

		const feed = read< Array< Record< string, any > > >( output );

		expect( feed.map( ( item ) => item.name ) ).toEqual( [ 'Full Place', 'Null Island' ] );
	} );

	it( 'emits a 301 for every imported place', () => {
		run();

		const map = read< { status: number; rules: Array< Record< string, unknown > > } >( redirects );

		expect( map.status ).toBe( 301 );
		expect( map.rules ).toEqual( [
			{ from: '/attraction/full-place/', to: '/places/full-place/', status: 301 },
			{ from: '/attraction/null-island/', to: '/places/null-island/', status: 301 },
		] );
	} );

	it( 'recovers a URL prefix mangled into a Windows path', () => {
		run( [ '--base', 'C:/Program Files/Git/places' ] );

		const map = read< { rules: Array< Record< string, unknown > > } >( redirects );

		expect( map.rules[ 0 ].to ).toBe( '/places/full-place/' );
	} );
} );
