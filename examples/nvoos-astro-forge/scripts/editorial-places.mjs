#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Write the editorial layer of a Places feed: original, fact-
 * derived descriptions plus structured opening hours, from facts the directory
 * already holds.
 *
 * This is not a content spinner. Every sentence is a statement about the
 * listing's own fields — name, category, location, locality, tags and the
 * legacy `serve_day`/`open_time`/`close_time` pair — and every derivation is
 * traceable in `details.editorial`. Nothing is fetched, nothing is copied from
 * a venue's site, and no fact is inferred: a place with no opening days gets no
 * opening days.
 *
 * The standard it implements is `sites/<site>/EDITORIAL.md`, which cites the
 * Google spam/helpful-content policies and the stock-photo licences behind the
 * rules. The gates at the bottom refuse to write a feed that breaks it.
 *
 *   node scripts/editorial-places.mjs \
 *     --in sites/jamaicasbest/places.json \
 *     --serve-days sites/jamaicasbest/serve-days.json \
 *     --out sites/jamaicasbest/places.json
 *
 * `--check` validates without writing. `--samples N` prints N descriptions for
 * review.
 */

import { readFileSync, writeFileSync } from 'node:fs';

/** Read `--flag value` pairs; a bare `--flag` is `true`. */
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

const DAYS = [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];

/** Legacy `serve_day` index => day name. 0 is Every day (theme source). */
function daysFromServeDay( raw ) {
	const values = Array.isArray( raw ) ? raw : raw === undefined || raw === null || raw === '' ? [] : [ raw ];
	const out = [];

	for ( const value of values ) {
		const index = Number( value );

		if ( ! Number.isInteger( index ) ) continue;

		if ( index === 0 ) return [ ...DAYS ];

		if ( index >= 1 && index <= 7 && ! out.includes( DAYS[ index - 1 ] ) ) {
			out.push( DAYS[ index - 1 ] );
		}
	}

	// Monday-first, matching DayOfWeek::sequence().
	return out.sort( ( a, b ) => DAYS.indexOf( a ) - DAYS.indexOf( b ) );
}

/** `9:00 am`, `8:00am`, `17:30`, `5pm` => `HH:MM`, or null. */
function parseClock( value ) {
	const text = String( value ?? '' )
		.trim()
		.toLowerCase();
	const match = text.match( /^(\d{1,2})(?::(\d{2}))?\s*([ap]m)?$/ );

	if ( ! match ) return null;

	let hour = Number( match[ 1 ] );
	const minute = match[ 2 ] === undefined ? 0 : Number( match[ 2 ] );
	const meridiem = match[ 3 ];

	if ( minute > 59 ) return null;

	if ( meridiem ) {
		if ( hour < 1 || hour > 12 ) return null;
		if ( hour === 12 ) hour = meridiem === 'am' ? 0 : 12;
		else if ( meridiem === 'pm' ) hour += 12;
	}

	if ( hour > 23 ) return null;

	return `${ String( hour ).padStart( 2, '0' ) }:${ String( minute ).padStart( 2, '0' ) }`;
}

/** Split a human hours line into its two clock halves. */
function clocksFromText( text ) {
	const parts = String( text ?? '' ).split( /\s*(?:–|—|-|\bto\b)\s*/i );

	if ( parts.length !== 2 ) return null;

	return [ parseClock( parts[ 0 ] ), parseClock( parts[ 1 ] ) ];
}

/** A day map the toolkit's `business_hours` parser accepts verbatim. */
function businessHours( days, open, close ) {
	const opens = parseClock( open );
	const closes = parseClock( close );

	if ( days.length === 0 || opens === null || closes === null ) return null;

	const map = {};

	for ( const day of days ) {
		map[ day.toLowerCase() ] = `${ opens } - ${ closes }`;
	}

	return map;
}

/** Category labels keyed by legacy taxonomy slug, from `terms.json`. */
function categoryLabels( terms ) {
	const labels = new Map();

	if ( ! terms || typeof terms !== 'object' ) return labels;

	for ( const value of Object.values( terms ) ) {
		if ( ! Array.isArray( value ) ) continue;

		for ( const entry of value ) {
			if ( entry && typeof entry.slug === 'string' && typeof entry.name === 'string' ) {
				labels.set( entry.slug, entry.name );
			}
		}
	}

	return labels;
}

/** Humanise a tag slug for a tag list. */
function humaniseTag( slug ) {
	const known = {
		scotchbonnet: 'Scotch bonnet',
		'baume-mercier': 'Baume Mercier',
		'officine-panerai': 'Officine Panerai',
		'david-yurman': 'David Yurman',
		'patek-philippe': 'Patek Philippe',
		'bedat-co': 'Bedat & Co',
	};

	if ( known[ slug ] ) return known[ slug ];

	return slug.replace( /[-_]+/g, ' ' ).trim();
}

/** Title-case a tag label. */
function titleCase( value ) {
	return value.replace( /\b[a-z]/g, ( character ) => character.toUpperCase() );
}

/** `a, b and c` (no Oxford comma; clarity over style). */
function joinList( items ) {
	if ( items.length === 0 ) return '';
	if ( items.length === 1 ) return items[ 0 ];
	if ( items.length === 2 ) return `${ items[ 0 ] } and ${ items[ 1 ] }`;

	return `${ items.slice( 0, -1 ).join( ', ' ) } and ${ items[ items.length - 1 ] }`;
}

/** Deterministic 0..n-1 from a slug. */
function pick( slug, count ) {
	let hash = 0;

	for ( let i = 0; i < slug.length; i++ ) hash = ( hash * 31 + slug.charCodeAt( i ) ) >>> 0;

	return hash % count;
}

/** `a` / `an` for a noun phrase. */
function article( noun ) {
	return /^[aeiou]/i.test( noun ) ? 'an' : 'a';
}

/** Decode the handful of entities a legacy title is likely to carry. */
function decodeEntities( value ) {
	return String( value )
		.replace( /&amp;/gi, '&' )
		.replace( /&#0?39;|&apos;/gi, "'" )
		.replace( /&quot;/gi, '"' )
		.replace( /&lt;/gi, '<' )
		.replace( /&gt;/gi, '>' );
}

/** Escape text for a `<p>` body. */
function escapeHtml( value ) {
	return String( value )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );
}

/** The day phrase for an hours sentence. */
function dayPhrase( days ) {
	if ( days.length === 7 ) return { phrase: 'every day', preposition: false };
	if ( days.length === 6 && days[ 0 ] === 'Monday' && days[ 5 ] === 'Saturday' ) {
		return { phrase: 'Monday to Saturday', preposition: false };
	}
	if ( days.length === 5 && days[ 0 ] === 'Monday' && days[ 4 ] === 'Friday' ) {
		return { phrase: 'Monday to Friday', preposition: false };
	}
	if ( days.length === 2 ) return { phrase: `on ${ days[ 0 ] } and ${ days[ 1 ] }`, preposition: true };

	return { phrase: `on ${ joinList( days ) }`, preposition: true };
}

/** How many places share a category + location, for the context sentence. */
function countsByCategoryLocation( places ) {
	const counts = new Map();

	for ( const place of places ) {
		const category = place.place_type?.[ 0 ];
		const location = place.location?.[ 0 ];

		if ( ! category || ! location ) continue;

		const key = `${ category }\u0000${ location }`;
		counts.set( key, ( counts.get( key ) ?? 0 ) + 1 );
	}

	return counts;
}

/** Location labels, e.g. `montego-bay` => `Montego Bay`. */
function locationLabels( places ) {
	const labels = new Map();

	for ( const place of places ) {
		for ( const slug of place.location ?? [] ) {
			const label = slug
				.split( '-' )
				.map( ( part ) => part.charAt( 0 ).toUpperCase() + part.slice( 1 ) )
				.join( ' ' );
			if ( ! labels.has( slug ) ) labels.set( slug, label );
		}
	}

	return labels;
}

/** Tags as slugs; the description and the research flag share one reading. */
function tagsOf( place ) {
	return ( place.tags ?? [] ).filter( Boolean );
}

/** Build the description for one place. */
function describe( place, context ) {
	const name = decodeEntities( place.name );
	// The feed's stable identity is the legacy slug; `place.slug` is written by
	// main() so the import preserves the migrated URL.
	const slugKey = place.slug ?? place.details?.legacy_slug ?? place.name;
	const categorySlug = place.place_type?.[ 0 ] ?? '';
	const label = context.labels.get( categorySlug ) ?? titleCase( humaniseTag( categorySlug ) );
	const locationSlug = place.location?.[ 0 ] ?? '';
	const location = context.locations.get( locationSlug ) ?? humaniseTag( locationSlug );
	const locality = String( place.city ?? '' ).trim();
	const where =
		locality && locality.toLowerCase() !== location.toLowerCase()
			? `${ locality }, ${ location }`
			: location;

	// 1. Identity. The listing is placed in a directory category; that is a
	// fact about the listing, not a claim about the venue's nature (a
	// convention centre is filed under Hotels in the legacy data).
	const variants = [
		`${ name } is listed under ${ label } in ${ where }.`,
		`${ name } appears under ${ label } in ${ where }.`,
		`In ${ where }, ${ name } is listed under ${ label }.`,
	];
	const sentences = [ variants[ pick( slugKey, variants.length ) ] ];

	// 2. Listing tags, capped so the sentence stays readable.
	const tags = tagsOf( place ).map( humaniseTag ).filter( Boolean );

	if ( tags.length > 0 ) {
		const shown = tags.slice( 0, 5 );
		const extra = tags.length - shown.length;
		const suffix = extra > 0 ? ` plus ${ extra } more` : '';
		const list = joinList( shown ) + suffix;
		const labels = joinList( shown.map( titleCase ) ) + suffix;

		sentences.push(
			pick( slugKey + 'tags', 2 ) === 0
				? `Listing tags: ${ labels }.`
				: `It is tagged ${ list } in the directory.`,
		);
	}

	// 3. Catalogue context: a real browsing fact and the main legitimate
	// variation between listings.
	const count = context.counts.get( `${ categorySlug }\u0000${ locationSlug }` ) ?? 0;
	const group = `${ label } in ${ location }`;

	if ( count > 1 ) {
		const contexts = [
			`It is one of ${ count } entries listed under ${ group }.`,
			`Of the ${ count } entries listed under ${ group }, it is one.`,
			`The catalogue lists ${ count } entries under ${ group }, this one included.`,
		];
		sentences.push( contexts[ pick( slugKey + 'ctx', contexts.length ) ] );
	} else if ( count === 1 ) {
		sentences.push( `It is the only entry listed under ${ group }.` );
	}

	// 4. Structured hours only. The window is the source's own text.
	const days = place.__days ?? [];

	if ( days.length > 0 && place.hours_text ) {
		const { phrase, preposition } = dayPhrase( days );
		sentences.push(
			preposition
				? `Listed hours are ${ place.hours_text } ${ phrase }.`
				: `Listed hours are ${ place.hours_text }, ${ phrase }.`,
		);
	}

	return `<p>${ escapeHtml( sentences.join( ' ' ) ) }</p>`;
}

/** 3-gram Jaccard, for the near-duplicate gate. */
function trigrams( text ) {
	const words = text
		.toLowerCase()
		.replace( /<[^>]+>/g, ' ' )
		.replace( /[^a-z0-9' ]+/g, ' ' )
		.split( /\s+/ )
		.filter( Boolean );
	const grams = new Set();

	for ( let i = 0; i < words.length - 2; i++ ) grams.add( words.slice( i, i + 3 ).join( ' ' ) );

	return grams;
}

function jaccard( a, b ) {
	let shared = 0;

	for ( const gram of a ) if ( b.has( gram ) ) shared++;

	const union = a.size + b.size - shared;

	return union === 0 ? 0 : shared / union;
}

const BANNED = /\b(best|world[- ]famous|must[- ]visit|hidden gem|perfect for|unrivall?ed|legendary|iconic)\b/i;

function main() {
	const args = parseArgs( process.argv.slice( 2 ) );
	const input = args.in;
	const serveDaysPath = args[ 'serve-days' ];
	const termsPath = args.terms;
	const output = args.out ?? input;
	const checkOnly = args.check === 'true';
	const samples = Number( args.samples ?? 0 );

	if ( ! input ) {
		console.error( 'Usage: editorial-places.mjs --in places.json [--serve-days serve-days.json] [--terms terms.json] [--out out.json] [--check] [--samples N]' );
		process.exit( 2 );
	}

	const places = JSON.parse( readFileSync( input, 'utf8' ) );
	const serveDays = serveDaysPath ? JSON.parse( readFileSync( serveDaysPath, 'utf8' ) ) : {};
	const terms = termsPath ? JSON.parse( readFileSync( termsPath, 'utf8' ) ) : null;
	const context = {
		counts: countsByCategoryLocation( places ),
		locations: locationLabels( places ),
		labels: categoryLabels( terms ),
	};
	const errors = [];
	const rows = [];

	for ( const place of places ) {
		const slug = place.details?.legacy_slug ?? place.slug;

		// The redirect map assumes /places/<legacy-slug>/. The import writes
		// `post_name` from this field (helpers honour an explicit slug), so the
		// feed must carry it; otherwise WordPress derives a slug from the title
		// and every 301 points at a 404.
		if ( ! place.slug && slug ) {
			place.slug = slug;
		}

		const legacy = serveDays?.[ slug ] ?? null;
		const days = legacy ? daysFromServeDay( legacy.serve_day ) : [];
		const open = legacy?.open || ( clocksFromText( place.hours_text ) ?? [] )[ 0 ];
		const close = legacy?.close || ( clocksFromText( place.hours_text ) ?? [] )[ 1 ];
		const hours = businessHours( days, open, close );

		place.__days = hours ? days : [];
		place.description = describe( place, context );

		if ( hours ) {
			place.business_hours = hours;
			place.details = { ...( place.details ?? {} ), serve_day: legacy.serve_day };
		} else {
			delete place.business_hours;
		}

		place.details = {
			...( place.details ?? {} ),
			editorial: {
				method: 'fact-derived-v1',
				reviewed: false,
				// No tags and no hours means the prose has only identity and
				// catalogue context. That is honest but thin; the record is
				// flagged for a research pass rather than padded with claims.
				needs_research: tagsOf( place ).length === 0 && ! hours,
			},
		};

		const words = place.description
			.replace( /<[^>]+>/g, ' ' )
			.trim()
			.split( /\s+/ ).length;
		const plain = decodeEntities( place.description.replace( /<[^>]+>/g, ' ' ) );

		if ( words < 15 || words > 70 ) {
			errors.push( `${ slug }: ${ words } words (outside 15-70)` );
		}
		if ( ! plain.toLowerCase().includes( decodeEntities( place.name ).toLowerCase() ) ) {
			errors.push( `${ slug }: description does not mention the name` );
		}
		if ( /https?:\/\/|www\.|\+\d[\d\s()-]{6,}|\S+@\S+\.\S+/i.test( plain ) ) {
			errors.push( `${ slug }: description contains a URL, phone or email` );
		}
		if ( BANNED.test( plain ) ) {
			errors.push( `${ slug }: description contains a banned superlative` );
		}

		delete place.__days;
		rows.push( { slug, words, text: plain.trim(), grams: trigrams( place.description ) } );
	}

	// Near-duplicate gate.
	let worst = { value: 0, pair: '' };

	for ( let i = 0; i < rows.length; i++ ) {
		for ( let j = i + 1; j < rows.length; j++ ) {
			const value = jaccard( rows[ i ].grams, rows[ j ].grams );

			if ( value > worst.value ) {
				worst = { value, pair: `${ rows[ i ].slug } ~ ${ rows[ j ].slug }` };
			}
		}
	}

	if ( worst.value > 0.85 ) {
		errors.push( `near-duplicate descriptions: ${ worst.pair } (Jaccard ${ worst.value.toFixed( 3 ) })` );
	}

	if ( places.length !== rows.length ) {
		errors.push( `input/output count mismatch: ${ places.length } in, ${ rows.length } out` );
	}

	const hoursCount = places.filter( ( place ) => place.business_hours ).length;
	const thinCount = places.filter( ( place ) => place.details?.editorial?.needs_research ).length;
	const wordCounts = rows.map( ( row ) => row.words );

	console.log( `Listings: ${ rows.length }` );
	console.log( `Descriptions: ${ Math.min( ...wordCounts ) }-${ Math.max( ...wordCounts ) } words` );
	console.log( `Structured hours: ${ hoursCount } (text-only hours: ${ places.filter( ( p ) => p.hours_text && ! p.business_hours ).length })` );
	console.log( `Research backlog (no tags or hours): ${ thinCount }` );
	console.log( `Highest 3-gram similarity: ${ worst.value.toFixed( 3 ) } (${ worst.pair })` );

	for ( const row of rows.slice( 0, Math.max( 0, samples ) ) ) {
		console.log( `\n--- ${ row.slug } (${ row.words } words)\n${ row.text }` );
	}

	if ( errors.length > 0 ) {
		console.error( `\nFAILED ${ errors.length } gate(s):` );
		for ( const error of errors ) console.error( `  - ${ error }` );
		process.exit( 1 );
	}

	if ( checkOnly ) {
		console.log( '\nOK (check only, nothing written)' );
		return;
	}

	writeFileSync( output, `${ JSON.stringify( places, null, '\t' ) }\n`, 'utf8' );
	console.log( `\nWrote ${ output }` );
}

main();
