#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Turn a Directory Engine (`myjamaica` / `et_*`) place export
 * into the Places toolkit's `import_places` feed, a redirect map and a term
 * manifest.
 *
 * Facts only. A description is never carried: the legacy prose belongs to the
 * old site and the rewritten copy is editorial work. Each record reports how
 * much prose it had (`legacy_content_chars`) so an editor can triage, and
 * nothing else about the body survives.
 *
 * Opening hours are carried as a human line (`hours_text`) when a time pair
 * exists, and as structured `business_hours` when the legacy `serve_day` value
 * is present too. The index base is documented in the source theme
 * (`includes/template.php`): `0` = every day, `1`-`7` = Monday-Sunday. A day
 * the source does not name stays absent; nothing is guessed.
 *
 *   node scripts/migrate-places.mjs \
 *     --in export.json \
 *     --out sites/<name>/places.json \
 *     --redirects sites/<name>/redirects.json \
 *     --terms-in terms.json --terms sites/<name>/terms.json \
 *     --origin https://example.com --base /places --legacy-base /attraction
 */

import { readFileSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { mkdirSync } from 'node:fs';

/** Read `--flag value` pairs. */
function parseArgs( argv ) {
	const args = {};

	for ( let i = 0; i < argv.length; i++ ) {
		if ( ! argv[ i ].startsWith( '--' ) ) continue;

		const key = argv[ i ].slice( 2 );
		const next = argv[ i + 1 ];

		args[ key ] = next && ! next.startsWith( '--' ) ? ( i++, next ) : 'true';
	}

	return args;
}

/**
 * WordPress's all-meta form returns every value in an array; a normalised
 * export may already be scalar.
 */
function one( value ) {
	return Array.isArray( value ) ? value[ 0 ] : value;
}

function text( value ) {
	const raw = one( value );

	if ( raw === undefined || raw === null ) return '';

	return String( raw ).trim();
}

function number( value ) {
	const raw = one( value );

	if ( raw === undefined || raw === null || raw === '' ) return null;

	const parsed = Number( raw );

	return Number.isFinite( parsed ) ? parsed : null;
}

function flag( value ) {
	const raw = one( value );

	return raw === true || raw === 1 || raw === '1' || raw === 'yes';
}

/** An `et_url`/`et_google_url` value is often scheme-less. */
function absoluteUrl( value ) {
	const raw = text( value );

	if ( raw === '' ) return '';

	if ( /^https?:\/\//i.test( raw ) ) return raw;

	if ( raw.startsWith( '//' ) ) return `https:${ raw }`;

	if ( /^(mailto|tel):/i.test( raw ) ) return '';

	return `https://${ raw.replace( /^\/+/, '' ) }`;
}

/**
 * The legacy star rating.
 *
 * `multi_overview_score` is already 0–5. `rating_score` is a 0–100 score, so it
 * is divided by twenty; a value outside 0–100 is a data error and is dropped
 * rather than clamped. A rating with no review behind it is not a rating.
 */
function rating( meta ) {
	const reviews = number( meta.reviews_count ) ?? number( meta.multi_reviews_count ) ?? 0;
	const five = number( meta.multi_overview_score );

	let value = null;

	if ( five !== null && five > 0 && five <= 5 ) {
		value = five;
	} else {
		const score = number( meta.rating_score );

		if ( score !== null && score > 0 && score <= 100 ) {
			value = Math.round( ( score / 20 ) * 100 ) / 100;
		}
	}

	if ( value === null || reviews < 1 ) return null;

	return { value, reviewsCount: Math.trunc( reviews ) };
}

/**
 * Per-star review counts, when the export carries a breakdown.
 *
 * The legacy theme stores a 0–100 aggregate, not a distribution. A breakdown
 * only exists when an operator added one as a keyed object (or a JSON string
 * holding one). Arrays are rejected: their direction is undocumented, and
 * guessing 5→1 vs 1→5 would invert the graph.
 */
function reviewDistribution( meta ) {
	const raw = meta.review_distribution ?? meta.rating_distribution;
	const value = Array.isArray( raw ) ? raw[ 0 ] : raw;

	if ( typeof value === 'string' ) {
		if ( ! value.trim().startsWith( '{' ) ) return null;
		try {
			return normalizeDistribution( JSON.parse( value ) );
		} catch {
			return null;
		}
	}

	return normalizeDistribution( value );
}

function normalizeDistribution( value ) {
	if ( ! value || typeof value !== 'object' || Array.isArray( value ) ) return null;

	const counts = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 };
	let total = 0;

	for ( const [ key, count ] of Object.entries( value ) ) {
		const stars = Number( key );
		const parsed = Number( count );

		if ( ! Number.isInteger( stars ) || stars < 1 || stars > 5 ) continue;
		if ( ! Number.isFinite( parsed ) || parsed < 0 ) continue;

		counts[ stars ] = Math.floor( parsed );
		total += counts[ stars ];
	}

	return total > 0 ? counts : null;
}

/** WGS-84, rejecting the placeholder pair and out-of-range values. */
function coordinates( meta ) {
	const latitude = number( meta.et_location_lat );
	const longitude = number( meta.et_location_lng );

	if ( latitude === null || longitude === null ) return null;
	if ( latitude === 0 && longitude === 0 ) return null;
	if ( latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180 ) return null;

	return { latitude, longitude };
}

const DAY_NAMES = [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];

/**
 * Legacy `serve_day` => ordered day names.
 *
 * `0` means every day and short-circuits the list; `1`-`7` map to Monday-Sunday.
 * An unknown token is skipped, never mapped to a guess.
 */
function serveDays( value ) {
	const values = Array.isArray( value ) ? value : value === undefined || value === null || value === '' ? [] : [ value ];
	const days = [];

	for ( const entry of values ) {
		const index = Number( entry );

		if ( ! Number.isInteger( index ) ) continue;

		if ( index === 0 ) return [ ...DAY_NAMES ];

		if ( index >= 1 && index <= 7 && ! days.includes( DAY_NAMES[ index - 1 ] ) ) {
			days.push( DAY_NAMES[ index - 1 ] );
		}
	}

	return days.sort( ( a, b ) => DAY_NAMES.indexOf( a ) - DAY_NAMES.indexOf( b ) );
}

/** `9:00 am` / `8:00am` / `17:30` => `HH:MM`, or null. */
function clock( value ) {
	const raw = String( value ?? '' )
		.trim()
		.toLowerCase();
	const match = raw.match( /^(\d{1,2})(?::(\d{2}))?\s*([ap]m)?$/ );

	if ( ! match ) return null;

	let hour = Number( match[ 1 ] );
	const minute = match[ 2 ] === undefined ? 0 : Number( match[ 2 ] );

	if ( minute > 59 ) return null;

	if ( match[ 3 ] ) {
		if ( hour < 1 || hour > 12 ) return null;
		if ( hour === 12 ) hour = match[ 3 ] === 'am' ? 0 : 12;
		else if ( match[ 3 ] === 'pm' ) hour += 12;
	}

	if ( hour > 23 ) return null;

	return `${ String( hour ).padStart( 2, '0' ) }:${ String( minute ).padStart( 2, '0' ) }`;
}

/** Structured hours only when both a window and at least one day are known. */
function businessHours( meta ) {
	const days = serveDays( meta.serve_day );
	const opens = clock( text( meta.open_time ) );
	const closes = clock( text( meta.close_time ) );

	if ( days.length === 0 || opens === null || closes === null ) return null;

	const map = {};

	for ( const day of days ) {
		map[ day.toLowerCase() ] = `${ opens } - ${ closes }`;
	}

	return map;
}

/** "8:00 am – 6:30 pm" when both halves exist. */
function hoursText( meta ) {
	const opens = text( meta.open_time );
	const closes = text( meta.close_time );

	return opens && closes ? `${ opens } – ${ closes }` : '';
}

function slugList( value ) {
	if ( ! Array.isArray( value ) ) return [];

	return [ ...new Set( value.map( ( entry ) => String( entry ).trim() ).filter( Boolean ) ) ];
}

/**
 * Normalise a URL prefix.
 *
 * Git Bash rewrites a leading-slash argument into a Windows path
 * (`/attraction` → `C:/Program Files/Git/attraction`). These values are URL
 * paths, never filesystem paths, so a drive-letter prefix is recovered to its
 * last segment rather than silently producing a broken redirect map.
 */
function urlPath( value, fallback ) {
	let raw = String( value || fallback ).trim();

	if ( /^[A-Za-z]:[\\/]/.test( raw ) ) {
		const parts = raw.split( /[\\/]+/ ).filter( Boolean );
		raw = `/${ parts[ parts.length - 1 ] || '' }`;
	}

	return `/${ raw.replace( /^\/+/, '' ) }`.replace( /\/+$/, '' );
}

/** Build one `import_places` item, or null when the fact set is unusable. */
function migrateItem( record, opts ) {
	const meta = record.meta && typeof record.meta === 'object' ? record.meta : {};
	const name = text( record.title );

	if ( name === '' ) return null;

	const slug = text( record.slug );

	if ( slug === '' ) return null;

	const item = {
		name,
		// The URL identity. Without it WordPress derives a slug from the title
		// and the redirect map points at a different URL.
		slug,
		description: '',
		place_type: slugList( record.categories ),
		location: slugList( record.locations ),
		tags: slugList( record.tags ),
		legacy_id: Number.isFinite( Number( record.id ) ) ? Number( record.id ) : undefined,
		source_url: `${ opts.origin }${ opts.legacyBase }/${ slug }/`,
	};

	const coords = coordinates( meta );
	if ( coords ) Object.assign( item, coords );

	const address = text( meta.address );
	if ( address ) item.address = address;

	const area = text( meta.et_full_location );
	if ( area ) item.city = area;

	const phone = text( meta.et_phone );
	if ( phone ) item.phone = phone;

	const email = text( meta.et_emailaddress );
	if ( email ) item.email = email;

	const website = absoluteUrl( meta.et_url );
	if ( website ) item.website = website;

	const google = absoluteUrl( meta.et_google_url );
	if ( google ) item.google_url = google;

	const twitter = absoluteUrl( meta.et_twitter_url );
	if ( twitter ) item.twitter = twitter;

	const video = absoluteUrl( meta.et_video );
	if ( video ) item.video = video;

	const stars = rating( meta );
	if ( stars ) Object.assign( item, { rating: stars.value, reviews_count: stars.reviewsCount } );

	const distribution = reviewDistribution( meta );
	if ( distribution ) item.review_distribution = distribution;

	const views = number( meta.view_count );
	if ( views !== null && views > 0 ) item.views = Math.trunc( views );

	if ( flag( meta.et_featured ) ) item.featured = true;
	if ( flag( meta.et_claimable ) ) item.claimable = true;
	if ( flag( meta.et_claim_approve ) ) item.claim_approved = true;

	const hours = hoursText( meta );
	if ( hours ) item.hours_text = hours;

	item.details = {
		migrated_from: 'directory-engine',
		legacy_slug: slug,
		legacy_content_chars: text( record.content ).length,
	};

	const structured = businessHours( meta );

	if ( structured ) {
		item.business_hours = structured;
		item.details.serve_day = Array.isArray( meta.serve_day ) ? meta.serve_day : [ meta.serve_day ];
	}

	for ( const key of Object.keys( item ) ) {
		if ( item[ key ] === undefined ) delete item[ key ];
	}

	return item;
}

function readJson( path ) {
	return JSON.parse( readFileSync( path, 'utf8' ) );
}

function writeJson( path, value ) {
	mkdirSync( dirname( path ), { recursive: true } );
	writeFileSync( path, `${ JSON.stringify( value, null, '\t' ) }\n` );
}

function main() {
	const args = parseArgs( process.argv.slice( 2 ) );

	if ( ! args.in || ! args.out ) {
		console.error( 'Usage: migrate-places.mjs --in export.json --out feed.json [--redirects map.json] [--terms-in terms.json] [--terms out.json] [--origin https://…] [--base /places] [--legacy-base /attraction]' );
		process.exit( 2 );
	}

	const opts = {
		origin: ( args.origin || 'https://example.com' ).replace( /\/+$/, '' ),
		base: urlPath( args.base, '/places' ),
		legacyBase: urlPath( args[ 'legacy-base' ], '/attraction' ),
	};

	const source = readJson( args.in );
	const records = Array.isArray( source ) ? source : source.places;

	if ( ! Array.isArray( records ) ) {
		throw new Error( 'The export must be an array or an object with a `places` array.' );
	}

	const feed = [];
	const rules = [];
	const seen = new Set();
	const summary = {
		input: records.length,
		imported: 0,
		duplicates: 0,
		skipped: 0,
		withCoordinates: 0,
		withPhone: 0,
		withWebsite: 0,
		withHours: 0,
		withRating: 0,
		legacyContentChars: 0,
	};

	for ( const record of records ) {
		const item = migrateItem( record, opts );

		if ( ! item ) {
			summary.skipped++;
			continue;
		}

		const slug = text( record.slug );

		if ( seen.has( slug ) ) {
			summary.duplicates++;
			continue;
		}

		seen.add( slug );
		feed.push( item );

		rules.push( {
			from: `${ opts.legacyBase }/${ slug }/`,
			to: `${ opts.base }/${ slug }/`,
			status: 301,
		} );

		summary.imported++;
		if ( item.latitude !== undefined ) summary.withCoordinates++;
		if ( item.phone ) summary.withPhone++;
		if ( item.website ) summary.withWebsite++;
		if ( item.hours_text ) summary.withHours++;
		if ( item.rating !== undefined ) summary.withRating++;
		summary.legacyContentChars += item.details.legacy_content_chars;
	}

	writeJson( args.out, feed );

	if ( args.redirects ) {
		writeJson( args.redirects, { status: 301, rules } );
	}

	if ( args[ 'terms-in' ] && args.terms ) {
		const terms = readJson( args[ 'terms-in' ] );
		writeJson( args.terms, terms );
	}

	console.log( JSON.stringify( summary, null, 2 ) );

	if ( summary.legacyContentChars > 0 ) {
		console.error(
			`Note: ${ summary.legacyContentChars } characters of legacy prose were discarded and must be rewritten.`
		);
	}
}

main();
