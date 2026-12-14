// SPDX-License-Identifier: MIT
/**
 * @fileoverview The `nvoos-places/v1` normaliser.
 *
 * Fixtures are shaped like the records measured on two real sources:
 *
 *   PLACES_POST   a toolkit-native place — `_place_*` meta, taxonomies,
 *                 structured hours. The happy path.
 *   LEGACY_POST   a decade-old directory row — a JSON `_place_details` blob
 *                 with `et_*` keys, a 0–100 `rating_score`, a prose hours
 *                 line, and no location taxonomy. The case a migration
 *                 actually meets.
 *   THIN_POST     name + address only. Every absent fact must stay empty or
 *                 be recorded in `inferred[]`; nothing is guessed.
 *
 * A green run here means the format survives real data, not a happy path.
 */

import { describe, expect, it } from 'vitest';

import {
	bookingDeepLink,
	buildPlaceFacets,
	buildProviderLinks,
	encodePlaceHours,
	filterPlaces,
	formatHoursLine,
	googleMapsUrl,
	hasProviderLinks,
	normalizeBasePath,
	normalizePlace,
	openingHoursSpecification,
	osmEmbedUrl,
	parseBusinessHours,
	parseClock,
	placeItemListLd,
	placeLandings,
	placeMapView,
	placeOpenState,
	placeOpenSummary,
	placePriceRange,
	placeRatingLabel,
	placeReviewBars,
	placeSchemaType,
	placesHtmlDecode,
	placesPlainText,
	PLACES_DAY_ORDER,
	PLACES_DEFAULTS,
	sortPlaces,
	ubereatsDeepLink,
} from '../lib/places.ts';
import type { PlacesRecord } from '../lib/places.ts';

const ORIGIN = 'https://cms.jamaicasbest.test';
const CTX = {
	origin: ORIGIN,
	restBase: 'wp/v2/mcp_ai_place',
	terms: {
		types: [
			{ id: 11, name: 'Restaurant', slug: 'restaurant' },
			{ id: 12, name: 'Hotel', slug: 'hotel' },
		],
		locations: [
			{ id: 21, name: 'Negril', slug: 'negril' },
			{ id: 22, name: 'Montego Bay', slug: 'montego-bay' },
		],
		tags: [ { id: 31, name: 'Live Music', slug: 'live-music' } ],
	},
};

/** A toolkit-native place: structured meta, taxonomies, object hours. */
const PLACES_POST = {
	id: 501,
	slug: 'ricks-cafe',
	date_gmt: '2026-01-10T10:00:00',
	modified_gmt: '2026-02-01T10:00:00',
	title: { rendered: 'Rick&#8217;s Caf&#233; &amp; Bar' },
	content: { rendered: '<p>Sunset bar on the <strong>West End</strong> cliffs.</p><script>alert(1)</script>' },
	excerpt: { rendered: 'Sunset bar on the cliffs.' },
	featured_media: 42,
	mcp_ai_place_type: [ 11 ],
	mcp_ai_place_location: [ 21 ],
	mcp_ai_place_tag: [ 31 ],
	meta: {
		_place_address: 'West End Road, Negril, Jamaica',
		_place_address_components: {
			street: 'West End Road',
			city: 'Negril',
			state: 'Westmoreland',
			country: 'JM',
			postal_code: 'NG1',
		},
		_place_latitude: '18.364123',
		_place_longitude: '-78.351987',
		_place_phone: '+1 876-957-0380',
		_place_email: 'hello@ricks.test',
		_place_website: 'rickscafe.test',
		_place_rating: 4.5,
		_place_price_level: '2',
		_place_business_hours: {
			Monday: '09:00 - 22:00',
			Tuesday: [ '09:00', '22:00' ],
			Wednesday: { open: '9am', close: '10pm' },
			Thursday: 'closed',
			Friday: '24 hours',
		},
		_place_amenities: 'Ocean view, Live music, Free Wi-Fi',
		_place_gallery: [
			'https://cms.jamaicasbest.test/uploads/a.jpg',
			'//cms.jamaicasbest.test/uploads/b.jpg',
			'https://cms.jamaicasbest.test/uploads/a.jpg',
		],
		_place_facebook: 'facebook.com/rickscafe',
		_place_instagram: 'https://instagram.com/rickscafe',
		_place_tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-g147312-d1234567-Reviews-Ricks_Cafe.html',
		_place_details: {
			featured: true,
			views: '1,204',
			reviews_count: 18,
			criteria: { food: 4.5, service: 4.2, value: '4' },
			serveDays: 'mon,tue,wed,thu,fri',
			legacyId: '88',
		},
	},
};

/** A legacy directory row: `et_*` meta inside a JSON details blob. */
const LEGACY_POST = {
	id: 77,
	slug: 'legacy-beach-bar',
	date: '2023-05-01T12:00:00',
	title: 'Legacy Beach Bar',
	content: 'A beach bar. <em>Family run.</em>',
	mcp_ai_place_type: [],
	mcp_ai_place_location: [],
	meta: {
		_place_details:
			'{"et_full_location":"Norman Manley Blvd, Negril","et_location_lat":"18.2841","et_location_lng":"-78.3452",' +
			'"et_phone":"+1 876 555 0100","et_emailaddress":"bar@legacy.test","et_url":"legacybeachbar.test",' +
			'"et_twitter_url":"twitter.com/legacybar","et_google_url":"https://maps.google.com/?cid=99",' +
			'"rating_score":"85","reviews_count":"12","view_count":"640","et_featured":"1",' +
			'"et_claimable":"yes","et_claim_approve":"1","serve_time":"Mon - Sun: 10:00 - 20:00",' +
			'"serve_day":"mon,tue,wed,thu,fri,sat,sun","et_video":"youtube.com/watch?v=abc",' +
			'"criteria":{"food":4,"drinks":5},"et_gallery":"https://cdn.test/one.jpg, https://cdn.test/two.jpg"}',
		multi_reviews_count: '12',
	},
};

/** Name + address only. */
const THIN_POST = {
	id: 9,
	slug: 'thin-place',
	title: 'Thin Place',
	content: '',
	meta: { _place_address: 'Somewhere, Jamaica' },
};

function minimal( overrides: Partial< PlacesRecord > ): PlacesRecord {
	const record = normalizePlace( THIN_POST, CTX );
	return { ...record, ...overrides };
}

describe( 'parseClock', () => {
	it( 'normalises the clock shapes a legacy CMS stores', () => {
		expect( parseClock( '09:00' ) ).toBe( '09:00' );
		expect( parseClock( '9:00' ) ).toBe( '09:00' );
		expect( parseClock( '09:00:00' ) ).toBe( '09:00' );
		expect( parseClock( '9.30 pm' ) ).toBe( '21:30' );
		expect( parseClock( '9am' ) ).toBe( '09:00' );
		expect( parseClock( '12am' ) ).toBe( '00:00' );
		expect( parseClock( '12pm' ) ).toBe( '12:00' );
	} );

	it( 'rejects anything it cannot honestly read', () => {
		expect( parseClock( '' ) ).toBeNull();
		expect( parseClock( null ) ).toBeNull();
		expect( parseClock( '25:00' ) ).toBeNull();
		expect( parseClock( '09:75' ) ).toBeNull();
		expect( parseClock( 'sunrise' ) ).toBeNull();
	} );
} );

describe( 'parseBusinessHours', () => {
	it( 'reads an object of day → value', () => {
		const hours = parseBusinessHours( PLACES_POST.meta._place_business_hours );
		expect( hours.map( ( entry ) => entry.day ) ).toEqual( [
			'Monday',
			'Tuesday',
			'Wednesday',
			'Thursday',
			'Friday',
		] );
		expect( hours[ 0 ] ).toMatchObject( { open: '09:00', close: '22:00', closed: false } );
		expect( hours[ 1 ] ).toMatchObject( { open: '09:00', close: '22:00', closed: false } );
		expect( hours[ 2 ] ).toMatchObject( { open: '09:00', close: '22:00', closed: false } );
		expect( hours[ 3 ] ).toMatchObject( { closed: true } );
		expect( hours[ 4 ] ).toMatchObject( { open: '00:00', close: '23:59', closed: false } );
	} );

	it( 'reads an array of day rows', () => {
		const hours = parseBusinessHours( [
			{ day: 'Monday', open: '10:00', close: '18:00' },
			{ day: 'Sunday', closed: true },
		] );
		expect( hours ).toHaveLength( 2 );
		expect( hours[ 1 ] ).toMatchObject( { day: 'Sunday', closed: true } );
	} );

	it( 'expands the legacy "Mon - Sun: 10:00 - 20:00" line across the range', () => {
		const hours = parseBusinessHours( 'Mon - Sun: 10:00 - 20:00' );
		expect( hours ).toHaveLength( 7 );
		expect( hours.map( ( entry ) => entry.open ) ).toEqual( PLACES_DAY_ORDER.map( () => '10:00' ) );
		expect( hours.map( ( entry ) => entry.close ) ).toEqual( PLACES_DAY_ORDER.map( () => '20:00' ) );
	} );

	it( 'expands a short weekday range', () => {
		const hours = parseBusinessHours( 'Mon-Fri 9-5' );
		expect( hours.map( ( entry ) => entry.day ) ).toEqual( [
			'Monday',
			'Tuesday',
			'Wednesday',
			'Thursday',
			'Friday',
		] );
	} );

	it( 'returns nothing rather than guessing for unknown prose', () => {
		expect( parseBusinessHours( 'by appointment' ) ).toEqual( [] );
		expect( parseBusinessHours( undefined ) ).toEqual( [] );
	} );
} );

describe( 'normalizePlace — toolkit-native', () => {
	const record = normalizePlace( PLACES_POST, CTX );

	it( 'decodes entities and strips scripts', () => {
		expect( record.title ).toBe( 'Rick\u2019s Caf\u00e9 & Bar' );
		expect( record.descriptionText ).not.toContain( 'alert' );
		expect( record.descriptionText ).toBe( 'Sunset bar on the West End cliffs.' );
		expect( record.summary ).toBe( 'Sunset bar on the cliffs.' );
	} );

	it( 'builds the public URL from the configured base path', () => {
		expect( record.url ).toBe( 'https://cms.jamaicasbest.test/places/ricks-cafe/' );
		expect( normalizePlace( PLACES_POST, { ...CTX, publicOrigin: 'https://jamaicas.best' } ).url ).toBe(
			'https://jamaicas.best/places/ricks-cafe/',
		);
	} );

	it( 'reads meta, components and taxonomy', () => {
		expect( record.address ).toBe( 'West End Road, Negril, Jamaica' );
		expect( record.addressComponents ).toEqual( {
			street: 'West End Road',
			city: 'Negril',
			state: 'Westmoreland',
			country: 'JM',
			postalCode: 'NG1',
		} );
		expect( record.coordinates ).toEqual( { lat: 18.364123, lng: -78.351987 } );
		expect( record.phone ).toBe( '+1 876-957-0380' );
		expect( record.email ).toBe( 'hello@ricks.test' );
		expect( record.website ).toBe( 'https://rickscafe.test' );
		expect( record.rating ).toBe( 4.5 );
		expect( record.priceLevel ).toBe( 2 );
		expect( record.categories ).toEqual( [ { id: 11, name: 'Restaurant', slug: 'restaurant' } ] );
		expect( record.locations ).toEqual( [ { id: 21, name: 'Negril', slug: 'negril' } ] );
		expect( record.tags ).toEqual( [ { id: 31, name: 'Live Music', slug: 'live-music' } ] );
	} );

	it( 'normalises hours, including a closed day and 24 hours', () => {
		expect( record.hours ).toHaveLength( 5 );
		expect( record.hours[ 3 ] ).toMatchObject( { day: 'Thursday', closed: true } );
		expect( record.hours[ 4 ] ).toMatchObject( { day: 'Friday', open: '00:00', close: '23:59' } );
	} );

	it( 'splits amenities and de-duplicates gallery URLs', () => {
		expect( record.amenities ).toEqual( [ 'Ocean view', 'Live music', 'Free Wi-Fi' ] );
		expect( record.gallery ).toEqual( [
			'https://cms.jamaicasbest.test/uploads/a.jpg',
			'https://cms.jamaicasbest.test/uploads/b.jpg',
		] );
	} );

	it( 'keeps socials absolute', () => {
		expect( record.socials.facebook ).toBe( 'https://facebook.com/rickscafe' );
		expect( record.socials.instagram ).toBe( 'https://instagram.com/rickscafe' );
		expect( record.socials.tripadvisor ).toContain( 'tripadvisor.com' );
	} );

	it( 'reads numbers stored as strings, and the details block', () => {
		expect( record.details.views ).toBe( 1204 );
		expect( record.details.reviewsCount ).toBe( 18 );
		expect( record.details.featured ).toBe( true );
		expect( record.details.legacyId ).toBe( 88 );
		expect( record.details.criteria ).toEqual( { food: 4.5, service: 4.2, value: 4 } );
		expect( record.details.serveDays ).toBe( 'mon,tue,wed,thu,fri' );
	} );

	it( 'asserts nothing silently', () => {
		expect( record.inferred ).toEqual( [] );
	} );
} );

describe( 'normalizePlace — legacy directory row', () => {
	const record = normalizePlace( LEGACY_POST, { ...CTX, config: { hideLocations: true } } );

	it( 'reads the `et_*` keys out of a JSON details blob', () => {
		expect( record.title ).toBe( 'Legacy Beach Bar' );
		expect( record.descriptionText ).toBe( 'A beach bar. Family run.' );
		expect( record.address ).toBe( 'Norman Manley Blvd, Negril' );
		expect( record.coordinates ).toEqual( { lat: 18.2841, lng: -78.3452 } );
		expect( record.phone ).toBe( '+1 876 555 0100' );
		expect( record.email ).toBe( 'bar@legacy.test' );
		expect( record.website ).toBe( 'https://legacybeachbar.test' );
		expect( record.socials.twitter ).toBe( 'https://twitter.com/legacybar' );
		expect( record.socials.google ).toBe( 'https://maps.google.com/?cid=99' );
	} );

	it( 'converts a 0–100 legacy score into stars', () => {
		expect( record.rating ).toBe( 4.25 );
	} );

	it( 'parses the prose hours line and records the derivation', () => {
		expect( record.hours ).toHaveLength( 7 );
		expect( record.hours[ 0 ] ).toMatchObject( { open: '10:00', close: '20:00' } );
		expect( record.inferred ).toContainEqual( {
			field: 'hours',
			value: 'Mon - Sun: 10:00 - 20:00',
			rule: 'legacy-hours-line',
		} );
	} );

	it( 'keeps legacy counters, criteria and claim state', () => {
		expect( record.details.views ).toBe( 640 );
		expect( record.details.reviewsCount ).toBe( 12 );
		expect( record.details.featured ).toBe( true );
		expect( record.details.criteria ).toEqual( { food: 4, drinks: 5 } );
		expect( record.claim ).toEqual( { claimable: true, approved: true } );
		expect( record.details.serveDays ).toBe( 'mon,tue,wed,thu,fri,sat,sun' );
		expect( record.details.video ).toBe( 'https://youtube.com/watch?v=abc' );
		expect( record.gallery ).toEqual( [ 'https://cdn.test/one.jpg', 'https://cdn.test/two.jpg' ] );
	} );
} );

describe( 'normalizePlace — thin row', () => {
	const record = normalizePlace( THIN_POST, CTX );

	it( 'never replaces an unknown with a guessed value', () => {
		expect( record.rating ).toBeNull();
		expect( record.coordinates ).toBeNull();
		expect( record.hours ).toEqual( [] );
		expect( record.gallery ).toEqual( [] );
		expect( record.website ).toBeNull();
		expect( record.priceLevel ).toBeNull();
	} );

	it( 'records the unknowns it noticed', () => {
		expect( record.inferred ).toContainEqual( { field: 'coordinates', value: 'unknown', rule: 'no-coordinates' } );
		expect( record.inferred ).toContainEqual( { field: 'rating', value: 'unrated', rule: 'no-rating' } );
	} );

	it( 'treats a listing with no claim flags as claimable', () => {
		expect( record.claim ).toEqual( { claimable: true, approved: false } );
	} );

	it( 'uses the loader-resolved featured image when no gallery exists', () => {
		const featured = normalizePlace(
			{ ...THIN_POST, featuredImage: 'https://cdn.test/featured.jpg' },
			CTX,
		);
		expect( featured.gallery ).toEqual( [ 'https://cdn.test/featured.jpg' ] );
	} );
} );

describe( 'buildPlaceFacets', () => {
	it( 'counts each facet and orders by count then label', () => {
		const records = [
			normalizePlace( PLACES_POST, CTX ),
			normalizePlace( LEGACY_POST, CTX ),
			minimal( {
				categories: [
					{ id: 11, name: 'Restaurant', slug: 'restaurant' },
					{ id: 12, name: 'Hotel', slug: 'hotel' },
				],
				locations: [ { id: 21, name: 'Negril', slug: 'negril' } ],
			} ),
		];
		const facets = buildPlaceFacets( records );
		expect( facets.category ).toEqual( [
			{ value: 'restaurant', label: 'Restaurant', count: 2 },
			{ value: 'hotel', label: 'Hotel', count: 1 },
		] );
		expect( facets.location ).toEqual( [ { value: 'negril', label: 'Negril', count: 2 } ] );
		expect( facets.tag ).toEqual( [ { value: 'live-music', label: 'Live Music', count: 1 } ] );
	} );
} );

describe( 'filterPlaces + sortPlaces', () => {
	const a = minimal( {
		title: 'Alpha',
		rating: 4.8,
		details: { ...normalizePlace( THIN_POST, CTX ).details, featured: false, views: 10, reviewsCount: 2 },
		categories: [ { id: 11, name: 'Restaurant', slug: 'restaurant' } ],
		locations: [ { id: 21, name: 'Negril', slug: 'negril' } ],
		date: '2026-01-01T00:00:00',
	} );
	const b = minimal( {
		title: 'Bravo',
		rating: 4.1,
		details: { ...normalizePlace( THIN_POST, CTX ).details, featured: true, views: 900, reviewsCount: 50 },
		categories: [ { id: 12, name: 'Hotel', slug: 'hotel' } ],
		locations: [ { id: 22, name: 'Montego Bay', slug: 'montego-bay' } ],
		date: '2026-02-01T00:00:00',
	} );
	const c = minimal( {
		title: 'Charlie',
		rating: null,
		details: { ...normalizePlace( THIN_POST, CTX ).details, featured: false, views: 5, reviewsCount: 0 },
		categories: [
			{ id: 11, name: 'Restaurant', slug: 'restaurant' },
			{ id: 12, name: 'Hotel', slug: 'hotel' },
		],
		locations: [ { id: 21, name: 'Negril', slug: 'negril' } ],
		date: '2025-12-01T00:00:00',
	} );

	it( 'treats values within one field as OR and fields as AND', () => {
		expect( filterPlaces( [ a, b, c ], { category: [ 'restaurant' ] } ).map( ( r ) => r.title ) ).toEqual( [
			'Alpha',
			'Charlie',
		] );
		expect(
			filterPlaces( [ a, b, c ], { category: [ 'restaurant' ], location: [ 'negril' ] } ).map( ( r ) => r.title ),
		).toEqual( [ 'Alpha', 'Charlie' ] );
		expect(
			filterPlaces( [ a, b, c ], { category: [ 'restaurant', 'hotel' ], location: [ 'montego-bay' ] } ).map(
				( r ) => r.title,
			),
		).toEqual( [ 'Bravo' ] );
	} );

	it( 'filters on free text, featured and minimum rating', () => {
		expect( filterPlaces( [ a, b, c ], { q: 'charlie' } ).map( ( r ) => r.title ) ).toEqual( [ 'Charlie' ] );
		expect( filterPlaces( [ a, b, c ], { featuredOnly: true } ).map( ( r ) => r.title ) ).toEqual( [ 'Bravo' ] );
		expect( filterPlaces( [ a, b, c ], { minRating: 4.5 } ).map( ( r ) => r.title ) ).toEqual( [ 'Alpha' ] );
	} );

	it( 'sorts without mutating the source array', () => {
		const source = [ a, b, c ];
		expect( sortPlaces( source, 'rating' ).map( ( r ) => r.title ) ).toEqual( [ 'Alpha', 'Bravo', 'Charlie' ] );
		expect( sortPlaces( source, 'latest' ).map( ( r ) => r.title ) ).toEqual( [ 'Bravo', 'Alpha', 'Charlie' ] );
		expect( sortPlaces( source, 'name' ).map( ( r ) => r.title ) ).toEqual( [ 'Alpha', 'Bravo', 'Charlie' ] );
		expect( sortPlaces( source, 'featured' ).map( ( r ) => r.title ) ).toEqual( [ 'Bravo', 'Alpha', 'Charlie' ] );
		expect( source.map( ( r ) => r.title ) ).toEqual( [ 'Alpha', 'Bravo', 'Charlie' ] );
	} );
} );

describe( 'placeLandings', () => {
	const records = [
		normalizePlace( PLACES_POST, CTX ),
		minimal( {
			categories: [ { id: 12, name: 'Hotel', slug: 'hotel' } ],
			locations: [ { id: 22, name: 'Montego Bay', slug: 'montego-bay' } ],
		} ),
	];

	it( 'emits one landing per non-empty facet', () => {
		expect( placeLandings( records ) ).toEqual( [
			{ kind: 'category', slug: 'hotel', label: 'Hotel', path: '/what-to-do/hotel/', count: 1, indexable: false },
			{ kind: 'category', slug: 'restaurant', label: 'Restaurant', path: '/what-to-do/restaurant/', count: 1, indexable: false },
			{ kind: 'location', slug: 'montego-bay', label: 'Montego Bay', path: '/where-to-go/montego-bay/', count: 1, indexable: false },
			{ kind: 'location', slug: 'negril', label: 'Negril', path: '/where-to-go/negril/', count: 1, indexable: false },
		] );
	} );

	it( 'indexes a landing only when it clears the floor', () => {
		// Default floor: 5. A one-place facet is published but not indexable.
		expect( placeLandings( records )[ 0 ].indexable ).toBe( false );
		expect( placeLandings( records, { minLandingCount: 1 } ).every( ( landing ) => landing.indexable ) ).toBe( true );
		expect( placeLandings( records, { minLandingCount: 2 } ).every( ( landing ) => ! landing.indexable ) ).toBe( true );
	} );

	it( 'falls back to the default floor for an invalid value', () => {
		for ( const minLandingCount of [ Number.NaN, Number.POSITIVE_INFINITY, -1 ] ) {
			expect( placeLandings( records, { minLandingCount } )[ 0 ].indexable ).toBe( false );
		}
		// 0 is a real floor: an operator may opt every non-empty landing in.
		expect( placeLandings( records, { minLandingCount: 0 } )[ 0 ].indexable ).toBe( true );
	} );

	it( 'honours base paths and hideLocations', () => {
		const landings = placeLandings( records, {
			categoryBasePath: '/eat/',
			locationBasePath: '/island/',
			hideLocations: true,
		} );
		expect( landings.every( ( landing ) => landing.kind === 'category' ) ).toBe( true );
		expect( landings[ 0 ].path ).toBe( '/eat/hotel/' );
	} );
} );

describe( 'formatHoursLine', () => {
	it( 'collapses a uniform week and lists a mixed one', () => {
		const week = parseBusinessHours( 'Mon - Sun: 09:00 - 22:00' );
		expect( formatHoursLine( week ) ).toBe( 'Mon \u2013 Sun: 09:00 \u2013 22:00' );
		const mixed = parseBusinessHours( { Monday: '09:00 - 17:00', Tuesday: 'closed' } );
		expect( formatHoursLine( mixed ) ).toBe( 'Mon 09:00\u201317:00' );
	} );

	it( 'says so instead of inventing hours', () => {
		expect( formatHoursLine( [] ) ).toBe( 'Hours to be confirmed' );
		expect( formatHoursLine( parseBusinessHours( 'closed' ) ) ).toBe( 'Hours to be confirmed' );
	} );
} );

describe( 'placeOpenState', () => {
	const week = parseBusinessHours( {
		Monday: '09:00 - 22:00',
		Tuesday: '20:00 - 02:00',
		Wednesday: 'closed',
		Thursday: '24 hours',
		Friday: '09:00 - 17:00',
	} );
	const at = ( iso: string ) => new Date( iso );

	it( 'refuses to guess without a time zone or hours', () => {
		expect( placeOpenState( week, at( '2026-01-05T17:00:00Z' ) ) ).toEqual( {
			state: 'unknown',
			closesAt: null,
			opensAt: null,
			opensInDays: null,
		} );
		expect( placeOpenState( week, at( '2026-01-05T17:00:00Z' ), 'Not/AZone' ).state ).toBe( 'unknown' );
		expect( placeOpenState( [], at( '2026-01-05T17:00:00Z' ), 'America/Jamaica' ).state ).toBe( 'unknown' );
	} );

	it( 'reads the wall clock in the listing time zone', () => {
		// 17:00 UTC is 12:00 in Kingston (UTC-5, no DST).
		expect( placeOpenState( week, at( '2026-01-05T17:00:00Z' ), 'America/Jamaica' ) ).toEqual( {
			state: 'open',
			closesAt: '22:00',
			opensAt: null,
			opensInDays: null,
		} );
	} );

	it( 'says when a closed place opens next', () => {
		const before = placeOpenState( week, at( '2026-01-05T12:00:00Z' ), 'America/Jamaica' );
		expect( before ).toMatchObject( { state: 'closed', opensAt: '09:00', opensInDays: 0 } );
		const after = placeOpenState( week, at( '2026-01-06T04:00:00Z' ), 'America/Jamaica' );
		expect( after ).toMatchObject( { state: 'closed', opensAt: '20:00', opensInDays: 1 } );
	} );

	it( 'carries an overnight session into the next morning', () => {
		const overnight = parseBusinessHours( { Monday: '20:00 - 02:00', Tuesday: '20:00 - 02:00' } );
		// Tuesday 01:00 in Kingston is still Monday's 20:00–02:00 session.
		expect( placeOpenState( overnight, at( '2026-01-06T06:00:00Z' ), 'America/Jamaica' ) ).toEqual( {
			state: 'open',
			closesAt: '02:00',
			opensAt: null,
			opensInDays: null,
		} );
	} );

	it( 'lets a 24-hour day override an overnight spill', () => {
		const overlapping = parseBusinessHours( {
			Monday: '20:00 - 03:00',
			Tuesday: '00:00 - 23:59',
		} );
		// Tuesday 01:00: Monday spills to 03:00, but Tuesday never closes.
		expect( placeOpenState( overlapping, at( '2026-01-06T06:00:00Z' ), 'America/Jamaica' ) ).toEqual( {
			state: 'open',
			closesAt: null,
			opensAt: null,
			opensInDays: null,
		} );
	} );

	it( 'treats a closed day and 24 hours as facts', () => {
		const closed = placeOpenState( week, at( '2026-01-07T17:00:00Z' ), 'America/Jamaica' );
		expect( closed.state ).toBe( 'closed' );
		expect( placeOpenState( week, at( '2026-01-08T17:00:00Z' ), 'America/Jamaica' ) ).toEqual( {
			state: 'open',
			closesAt: null,
			opensAt: null,
			opensInDays: null,
		} );
	} );

	it( 'is unknown, not closed, when the week has no entry for today', () => {
		const mondayOnly = parseBusinessHours( { Monday: '09:00 - 17:00' } );
		expect( placeOpenState( mondayOnly, at( '2026-01-06T17:00:00Z' ), 'America/Jamaica' ).state ).toBe( 'unknown' );
	} );
} );

describe( 'placeOpenSummary', () => {
	const week = parseBusinessHours( {
		Monday: '09:00 - 22:00',
		Tuesday: '20:00 - 02:00',
		Wednesday: 'closed',
		Thursday: '24 hours',
		Friday: '09:00 - 17:00',
	} );
	const at = ( iso: string ) => new Date( iso );

	it( 'renders the open and next-opening states', () => {
		expect( placeOpenSummary( placeOpenState( week, at( '2026-01-05T17:00:00Z' ), 'America/Jamaica' ) ) ).toBe(
			'Open now · Closes 22:00',
		);
		expect( placeOpenSummary( placeOpenState( week, at( '2026-01-08T17:00:00Z' ), 'America/Jamaica' ) ) ).toBe(
			'Open now · Open 24 hours',
		);
		expect( placeOpenSummary( placeOpenState( week, at( '2026-01-05T12:00:00Z' ), 'America/Jamaica' ) ) ).toBe(
			'Closed · Opens 09:00',
		);
		expect( placeOpenSummary( placeOpenState( week, at( '2026-01-06T04:00:00Z' ), 'America/Jamaica' ) ) ).toBe(
			'Closed · Opens tomorrow 20:00',
		);
	} );

	it( 'counts further openings in days', () => {
		const gap = parseBusinessHours( {
			Monday: 'closed',
			Tuesday: 'closed',
			Wednesday: '09:00 - 17:00',
		} );
		expect( placeOpenSummary( placeOpenState( gap, at( '2026-01-05T17:00:00Z' ), 'America/Jamaica' ) ) ).toBe(
			'Closed · Opens in 2 days 09:00',
		);
	} );

	it( 'says nothing without a trustworthy state', () => {
		expect( placeOpenSummary( placeOpenState( week, at( '2026-01-05T17:00:00Z' ) ) ) ).toBe( '' );
	} );
} );

describe( 'encodePlaceHours', () => {
	it( 'serialises a fixed seven-day slot list for the client', () => {
		const hours = parseBusinessHours( {
			Monday: '09:00 - 22:00',
			Wednesday: 'closed',
			Thursday: '24 hours',
		} );
		expect( encodePlaceHours( hours ) ).toBe( '09:00-22:00,,closed,00:00-23:59,,,' );
		expect( encodePlaceHours( [] ) ).toBe( ',,,,,,' );
	} );
} );

describe( 'openingHoursSpecification', () => {
	it( "groups a shared window and uses Google's closed-day form", () => {
		const spec = openingHoursSpecification(
			parseBusinessHours( {
				Monday: '09:00 - 17:00',
				Tuesday: '09:00 - 17:00',
				Wednesday: 'closed',
				Thursday: '24 hours',
			} ),
		);
		expect( spec ).toEqual( [
			{
				'@type': 'OpeningHoursSpecification',
				dayOfWeek: [ 'https://schema.org/Monday', 'https://schema.org/Tuesday' ],
				opens: '09:00',
				closes: '17:00',
			},
			{
				'@type': 'OpeningHoursSpecification',
				dayOfWeek: [ 'https://schema.org/Wednesday' ],
				opens: '00:00',
				closes: '00:00',
			},
			{
				'@type': 'OpeningHoursSpecification',
				dayOfWeek: [ 'https://schema.org/Thursday' ],
				opens: '00:00',
				closes: '23:59',
			},
		] );
	} );

	it( 'omits a day whose hours are unknown', () => {
		expect(
			openingHoursSpecification( [ { day: 'Friday', open: null, close: null, closed: false, raw: '' } ] ),
		).toEqual( [] );
	} );
} );

describe( 'review distribution', () => {
	it( 'normalises per-star counts and rejects ambiguous arrays', () => {
		const record = normalizePlace(
			{
				...PLACES_POST,
				meta: {
					...PLACES_POST.meta,
					_place_review_distribution: { 5: 8, 4: 2, 3: 0, 2: 1, 1: 1, 9: 99 },
				},
			},
			CTX,
		);
		expect( record.details.reviewDistribution ).toEqual( { 1: 1, 2: 1, 3: 0, 4: 2, 5: 8 } );

		const ambiguous = normalizePlace(
			{ ...PLACES_POST, meta: { ...PLACES_POST.meta, _place_review_distribution: [ 1, 2, 3, 4, 5 ] } },
			CTX,
		);
		expect( ambiguous.details.reviewDistribution ).toBeNull();
	} );

	it( 'renders 5→1 rows with percentages', () => {
		expect( placeReviewBars( { 1: 1, 2: 1, 3: 0, 4: 2, 5: 8 } ) ).toEqual( [
			{ stars: 5, count: 8, percent: 66.7 },
			{ stars: 4, count: 2, percent: 16.7 },
			{ stars: 3, count: 0, percent: 0 },
			{ stars: 2, count: 1, percent: 8.3 },
			{ stars: 1, count: 1, percent: 8.3 },
		] );
		expect( placeReviewBars( null ) ).toBeNull();
		expect( placeReviewBars( { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 } ) ).toBeNull();
	} );
} );

describe( 'placeMapView', () => {
	const at = ( title: string, lat: number, lng: number ) =>
		minimal( { title, coordinates: { lat, lng } } );

	it( 'projects records into a fixed tile grid with percentage markers', () => {
		const map = placeMapView( [ at( 'A', 18.34, -78.35 ), at( 'B', 18.28, -78.34 ) ] );
		expect( map ).not.toBeNull();
		expect( map!.tiles.length ).toBe( 8 );
		expect( map!.markers.length ).toBe( 2 );
		for ( const marker of map!.markers ) {
			expect( marker.left ).toBeGreaterThanOrEqual( 0 );
			expect( marker.left ).toBeLessThanOrEqual( 100 );
			expect( marker.top ).toBeGreaterThanOrEqual( 0 );
			expect( marker.top ).toBeLessThanOrEqual( 100 );
		}
		expect( map!.attribution ).toContain( 'OpenStreetMap' );
		expect( map!.tiles[ 0 ].url ).toContain( 'tile.openstreetmap.org' );
	} );

	it( 'returns null without usable coordinates', () => {
		expect( placeMapView( [] ) ).toBeNull();
		expect( placeMapView( [ minimal( {} ) ] ) ).toBeNull();
		expect( placeMapView( [ at( 'Bad', 99, 0 ) ] ) ).toBeNull();
	} );

	it( 'honours a custom tile template and drops unsafe ones', () => {
		const custom = placeMapView( [ at( 'A', 18.34, -78.35 ) ], {
			tileUrl: 'https://tiles.example.test/{s}/{z}/{x}/{y}.png',
			attribution: 'Example tiles',
		} );
		expect( custom!.tiles[ 0 ].url ).toContain( 'tiles.example.test' );
		expect( custom!.attribution ).toBe( 'Example tiles' );

		const unsafe = placeMapView( [ at( 'A', 18.34, -78.35 ) ], { tileUrl: 'javascript:alert(1)' } );
		expect( unsafe!.tiles[ 0 ].url ).toContain( 'tile.openstreetmap.org' );
		expect( unsafe!.attribution ).toContain( 'OpenStreetMap' );
	} );

	it( 'uses a street-level zoom for a single record', () => {
		const map = placeMapView( [ at( 'A', 18.34, -78.35 ) ] );
		expect( map!.zoom ).toBe( 14 );
	} );
} );

describe( 'placePriceRange', () => {
	it( 'renders $ … $$$$ and refuses an out-of-range level', () => {
		expect( placePriceRange( 1 ) ).toBe( '$' );
		expect( placePriceRange( 4 ) ).toBe( '$$$$' );
		expect( placePriceRange( 0 ) ).toBeNull();
		expect( placePriceRange( null ) ).toBeNull();
		expect( placePriceRange( 9 ) ).toBe( '$$$$' );
	} );
} );

describe( 'placeSchemaType', () => {
	it( 'maps the category vocabulary to the most specific schema.org type', () => {
		expect( placeSchemaType( 'restaurant', null ) ).toBe( 'Restaurant' );
		expect( placeSchemaType( 'hotels', null ) ).toBe( 'LodgingBusiness' );
		expect( placeSchemaType( 'cafe', null ) ).toBe( 'CafeOrCoffeeShop' );
		expect( placeSchemaType( 'bar-club', null ) ).toBe( 'BarOrPub' );
		expect( placeSchemaType( 'spa', null ) ).toBe( 'HealthAndBeautyBusiness' );
		expect( placeSchemaType( 'duty-free', null ) ).toBe( 'Store' );
		expect( placeSchemaType( 'tourist-spot', null ) ).toBe( 'TouristAttraction' );
	} );

	it( 'falls back to the type text, then the configured default', () => {
		expect( placeSchemaType( '', 'Beach bar' ) ).toBe( 'BarOrPub' );
		expect( placeSchemaType( 'misc', 'unknown' ) ).toBe( PLACES_DEFAULTS.defaultSchemaType );
		expect( placeSchemaType( 'misc', null, { defaultSchemaType: 'LocalBusiness' } ) ).toBe( 'LocalBusiness' );
	} );

	it( 'lets the profile override the vocabulary', () => {
		expect( placeSchemaType( 'restaurant', null, { schemaTypes: { restaurant: 'FastFoodRestaurant' } } ) ).toBe(
			'FastFoodRestaurant',
		);
	} );
} );

describe( 'maps', () => {
	it( 'builds an OpenStreetMap embed without an API key', () => {
		const url = osmEmbedUrl( { lat: 18.364123, lng: -78.351987 } );
		expect( url ).toContain( 'openstreetmap.org/export/embed.html' );
		expect( url ).toContain( 'layer=mapnik' );
		expect( url ).toContain( 'marker=18.364123%2C-78.351987' );
		expect( url ).not.toContain( 'google' );
	} );

	it( 'builds a directions link, and a search link without coordinates', () => {
		expect( googleMapsUrl( { lat: 18.36, lng: -78.35 }, 'Rick\'s Cafe' ) ).toBe(
			'https://www.google.com/maps/dir/?api=1&destination=18.36%2C-78.35',
		);
		expect( googleMapsUrl( null, 'Rick\'s Cafe' ) ).toBe(
			'https://www.google.com/maps/search/?api=1&query=Rick\'s%20Cafe',
		);
	} );
} );

describe( 'normalizeBasePath', () => {
	it( 'adds a leading slash and trims trailing ones', () => {
		expect( normalizeBasePath( 'places', '/places' ) ).toBe( '/places' );
		expect( normalizeBasePath( '/places/', '/places' ) ).toBe( '/places' );
		expect( normalizeBasePath( '  /eat//  ', '/places' ) ).toBe( '/eat' );
		expect( normalizeBasePath( undefined, '/what-to-do' ) ).toBe( '/what-to-do' );
		expect( normalizeBasePath( '', '/what-to-do' ) ).toBe( '/what-to-do' );
	} );
} );

describe( 'text helpers', () => {
	it( 'decodes the entities WordPress renders', () => {
		expect( placesHtmlDecode( 'Rick&#8217;s &amp; &#8220;Bar&#8221;' ) ).toBe( 'Rick\u2019s & \u201cBar\u201d' );
		expect( placesHtmlDecode( 'A&nbsp;B' ) ).toBe( 'A B' );
	} );

	it( 'strips scripts, styles and tags', () => {
		expect(
			placesPlainText( '<style>p{}</style><p>Hello <strong>world</strong></p><script>x()</script>' ),
		).toBe( 'Hello world' );
	} );
} );

describe( 'partner deep links', () => {
	const bookingConfig = {
		providers: {
			booking: {
				affiliateId: '7938332',
				label: 'jamaicasbest',
				currency: 'jmd',
				language: 'en-gb',
			},
			ubereats: { affiliateId: 'aff-1', affiliateParam: 'utm_source' },
			tripadvisor: { partnerId: 'partner-9' },
		},
	};

	it( 'builds a Booking.com affiliate link from a property URL', () => {
		const url = new URL(
			bookingDeepLink( 'https://www.booking.com/hotel/jm/ricks-cafe.html', bookingConfig, 'ricks-cafe' ),
		);
		expect( url.hostname ).toBe( 'www.booking.com' );
		expect( url.pathname ).toBe( '/hotel/jm/ricks-cafe.html' );
		expect( url.searchParams.get( 'aid' ) ).toBe( '7938332' );
		expect( url.searchParams.get( 'label' ) ).toBe( 'jamaicasbest-ricks-cafe' );
		expect( url.searchParams.get( 'selected_currency' ) ).toBe( 'JMD' );
		expect( url.searchParams.get( 'lang' ) ).toBe( 'en-gb' );
	} );

	it( 'turns a bare hotel id into a search URL and rejects garbage', () => {
		expect( bookingDeepLink( '1234567', bookingConfig ) ).toContain( 'searchresults.html?ss=1234567' );
		expect( bookingDeepLink( '', bookingConfig ) ).toBe( '' );
	} );

	it( 'builds an Uber Eats store link and only appends a configured param', () => {
		expect( ubereatsDeepLink( 'https://www.ubereats.com/store/ricks/abc123def4567890', bookingConfig ) ).toBe(
			'https://www.ubereats.com/store/ricks/abc123def4567890?utm_source=aff-1',
		);
		expect( ubereatsDeepLink( 'abc123def4567890', {} ) ).toBe(
			'https://www.ubereats.com/store/abc123def4567890',
		);
	} );

	it( 'groups Tripadvisor away from the commercial CTAs and marks affiliation', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{
				...record,
				socials: { ...record.socials, booking: 'https://www.booking.com/hotel/jm/ricks.html' },
				details: { ...record.details, ubereatsId: 'abc123def4567890' },
			},
			bookingConfig,
		);
		expect( groups.reviews ).toHaveLength( 1 );
		expect( groups.reviews[ 0 ].rel ).toBe( 'sponsored nofollow noopener' );
		expect( groups.reviews[ 0 ].url ).toContain( 'm=partner-9' );
		expect( groups.reviews[ 0 ].disclosure ).toContain( 'commission' );
		expect( groups.booking ).toHaveLength( 1 );
		expect( groups.booking[ 0 ].rel ).toContain( 'sponsored' );
		expect( groups.booking[ 0 ].disclosure ).toContain( 'commission' );
		expect( groups.ordering ).toHaveLength( 1 );
		expect( hasProviderLinks( groups ) ).toBe( true );
	} );

	it( 'renders nothing when a place has no partner links', () => {
		const groups = buildProviderLinks( normalizePlace( THIN_POST, CTX ) );
		expect( groups ).toEqual( { reviews: [], booking: [], ordering: [] } );
		expect( hasProviderLinks( groups ) ).toBe( false );
	} );

	it( 'routes a Tripadvisor network deeplink through u= and marks it sponsored', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{
				...record,
				socials: {
					...record.socials,
					tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567',
				},
			},
			{ providers: { tripadvisor: { trackingUrl: 'https://track.example.com/c/1/2/3' } } },
		);
		const url = new URL( groups.reviews[ 0 ].url );
		expect( url.hostname ).toBe( 'track.example.com' );
		expect( url.searchParams.get( 'u' ) ).toBe( 'https://www.tripadvisor.com/Restaurant_Review-d1234567' );
		expect( groups.reviews[ 0 ].rel ).toBe( 'sponsored nofollow noopener' );
		expect( groups.reviews[ 0 ].disclosure ).toContain( 'commission' );
	} );

	it( 'routes an Uber Eats network deeplink through u= and keeps the store URL intact', () => {
		const url = new URL(
			ubereatsDeepLink( 'https://www.ubereats.com/store/ricks/abc123def4567890', {
				providers: { ubereats: { trackingUrl: 'https://ubereats.sjv.io/c/1/2/3' } },
			} ),
		);
		expect( url.hostname ).toBe( 'ubereats.sjv.io' );
		expect( url.searchParams.get( 'u' ) ).toBe( 'https://www.ubereats.com/store/ricks/abc123def4567890' );
	} );

	it( 'ignores a malformed tracking URL instead of publishing a dead deeplink', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{
				...record,
				socials: {
					...record.socials,
					tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567',
				},
			},
			{ providers: { tripadvisor: { trackingUrl: 'not a url' } } },
		);

		expect( groups.reviews[ 0 ].url ).toBe( 'https://www.tripadvisor.com/Restaurant_Review-d1234567' );
		expect( groups.reviews[ 0 ].rel ).toBe( 'noopener' );
		expect( groups.reviews[ 0 ].disclosure ).toBeNull();

		expect(
			ubereatsDeepLink( 'abc123def4567890', { providers: { ubereats: { trackingUrl: 'not a url' } } } ),
		).toBe( 'https://www.ubereats.com/store/abc123def4567890' );
	} );

	it( 'keeps an unmonetised Booking.com link editorial', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{
				...record,
				socials: {
					...record.socials,
					booking: 'https://www.booking.com/hotel/jm/ricks.html',
				},
			},
			{ providers: { booking: { label: 'jamaicasbest', currency: 'JMD', language: 'en' } } },
		);

		expect( groups.booking ).toHaveLength( 1 );
		expect( groups.booking[ 0 ].url ).toContain( 'booking.com/hotel/jm/ricks.html' );
		expect( groups.booking[ 0 ].url ).not.toContain( 'aid=' );
		expect( groups.booking[ 0 ].rel ).toBe( 'nofollow noopener' );
		expect( groups.booking[ 0 ].disclosure ).toBeNull();
	} );

	it( 'keeps a bare Uber id/param pair editorial', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{ ...record, details: { ...record.details, ubereatsId: 'abc123def4567890' } },
			{ providers: { ubereats: { affiliateId: 'aff-1', affiliateParam: 'utm_source' } } },
		);

		expect( groups.ordering[ 0 ].url ).toContain( 'utm_source=aff-1' );
		expect( groups.ordering[ 0 ].rel ).toBe( 'nofollow noopener' );
		expect( groups.ordering[ 0 ].disclosure ).toBeNull();
	} );

	it( 'keeps an unmonetised Uber Eats link editorial', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const groups = buildProviderLinks(
			{ ...record, details: { ...record.details, ubereatsId: 'abc123def4567890' } },
			{},
		);
		expect( groups.ordering[ 0 ].rel ).toBe( 'nofollow noopener' );
		expect( groups.ordering[ 0 ].disclosure ).toBeNull();
	} );
} );

describe( 'placeRatingLabel', () => {
	it( 'never labels an unrated listing', () => {
		expect( placeRatingLabel( null ) ).toBeNull();
		expect( placeRatingLabel( 0 ) ).toBeNull();
	} );

	it( 'uses the travel-directory bands', () => {
		expect( placeRatingLabel( 5 ) ).toBe( 'Exceptional' );
		expect( placeRatingLabel( 4.5 ) ).toBe( 'Exceptional' );
		expect( placeRatingLabel( 4.4 ) ).toBe( 'Excellent' );
		expect( placeRatingLabel( 3.5 ) ).toBe( 'Very good' );
		expect( placeRatingLabel( 3.4 ) ).toBe( 'Average' );
		expect( placeRatingLabel( 2 ) ).toBe( 'Poor' );
		expect( placeRatingLabel( 1.2 ) ).toBe( 'Terrible' );
	} );
} );

describe( 'placeItemListLd', () => {
	it( 'carries the record count and the sample items', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const node = placeItemListLd( [ record ], {
			name: 'Places',
			site: 'https://jamaicasbest.test',
			config: { schemaTypes: { restaurant: 'Restaurant' } },
		} );

		expect( node[ '@type' ] ).toBe( 'ItemList' );
		expect( node.numberOfItems ).toBe( 1 );
		const items = node.itemListElement as Array< Record< string, unknown > >;
		expect( items ).toHaveLength( 1 );
		const item = items[ 0 ].item as Record< string, unknown >;
		expect( item.name ).toBe( record.title );
		expect( item[ '@type' ] ).toBe( 'Restaurant' );
		expect( String( item.url ) ).toContain( '/places/' );
	} );

	it( 'truncates the sample but keeps the real total', () => {
		const record = normalizePlace( PLACES_POST, CTX );
		const node = placeItemListLd( [ record, record, record ], {
			name: 'Places',
			site: 'https://jamaicasbest.test',
			limit: 2,
		} );

		expect( node.numberOfItems ).toBe( 3 );
		expect( node.itemListElement as unknown[] ).toHaveLength( 2 );
	} );
} );

describe( 'places — meta key mapping (a source that is not `_place_*`)', () => {
	// Shapes measured on a JetEngine directory (2026-12-13): the address and
	// the coordinate pair are single strings, `listing-gps` packs BOTH axes
	// into one `"lat,lng"` value, and the social fields hold bare handles.
	// None of that survives the `_place_*` chain, so the profile maps it.
	const JET_POST = {
		id: 900,
		slug: 'farmacy-santa-ana',
		date_gmt: '2026-03-01T10:00:00',
		title: { rendered: 'Farmacy Santa Ana' },
		content: { rendered: '<p>A dispensary.</p>' },
		excerpt: { rendered: 'A dispensary.' },
		meta: {
			'listing-address': '3620 W MacArthur Blvd, Santa Ana, CA 92704, USA',
			'listing-gps': '33.7018,-117.9180',
			'listing-phone': '(714) 555-0100',
			'listing-email': 'hello@example.test',
			'listing-website': 'https://farmacy.example.test/',
			'instagram-username': '@farmacy',
			'facebook-username': 'https://facebook.com/farmacy',
		},
	};

	const CONFIG = {
		metaKeys: {
			address: [ 'listing-address' ],
			coordinates: [ 'listing-gps' ],
			phone: [ 'listing-phone' ],
			email: [ 'listing-email' ],
			website: [ 'listing-website' ],
			instagram: [ 'instagram-username' ],
			facebook: [ 'facebook-username' ],
		},
	};

	it( 'reads the pair, the handles and the address the profile named', () => {
		const record = normalizePlace( JET_POST, { ...CTX, config: CONFIG } );

		expect( record.address ).toBe( '3620 W MacArthur Blvd, Santa Ana, CA 92704, USA' );
		expect( record.coordinates ).toEqual( { lat: 33.7018, lng: -117.918 } );
		expect( record.phone ).toBe( '(714) 555-0100' );
		expect( record.email ).toBe( 'hello@example.test' );
		expect( record.website ).toBe( 'https://farmacy.example.test/' );
		// A bare handle is not a URL — it resolves to the network profile.
		expect( record.socials.instagram ).toBe( 'https://instagram.com/farmacy' );
		// A value that is already a URL is left alone.
		expect( record.socials.facebook ).toBe( 'https://facebook.com/farmacy' );
	} );

	it( 'skips a malformed pair instead of pinning the record at (0,0)', () => {
		const record = normalizePlace(
			{ ...JET_POST, meta: { ...JET_POST.meta, 'listing-gps': 'not-a-pair' } },
			{ ...CTX, config: CONFIG },
		);

		expect( record.coordinates ).toBeNull();
	} );

	it( 'keeps the built-in chain for every field the profile did not map', () => {
		const record = normalizePlace( PLACES_POST, { ...CTX, config: CONFIG } );

		// `_place_latitude`/`_place_longitude` still resolve: a profile maps
		// only what differs, it never has to restate the defaults.
		expect( record.coordinates ).toEqual( { lat: 18.364123, lng: -78.351987 } );
		expect( record.address ).toBe( 'West End Road, Negril, Jamaica' );
	} );

	it( 'derives the city from an address when the source has no city field', () => {
		// No location taxonomy and no city meta: without this the location
		// facet collapses to one bucket and every "where to go" page vanishes.
		const record = normalizePlace( JET_POST, { ...CTX, config: CONFIG } );

		expect( record.locations.map( ( term ) => term.name ) ).toEqual( [ 'Santa Ana' ] );
		expect( record.locations[ 0 ].slug ).toBe( 'santa-ana' );
		expect( record.addressComponents.city ).toBe( 'Santa Ana' );
		// Derived, and said so.
		expect( record.inferred ).toContainEqual( {
			field: 'location',
			value: 'Santa Ana',
			rule: 'address-city',
		} );
	} );

	it( 'does not invent a city from an address it cannot read', () => {
		const record = normalizePlace(
			{ ...JET_POST, meta: { ...JET_POST.meta, 'listing-address': '10 Downing Street, London' } },
			{ ...CTX, config: CONFIG },
		);

		expect( record.locations ).toEqual( [] );
		expect( record.addressComponents.city ).toBeNull();
		expect( record.inferred.some( ( entry ) => entry.rule === 'address-city' ) ).toBe( false );
	} );
} );
