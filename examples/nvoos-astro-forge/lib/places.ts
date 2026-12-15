// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Places front-end format `nvoos-places/v1` (Proposal 163's
 * Places sibling).
 *
 * The Places toolkit stores a place across three planes that disagree:
 *
 *   meta    `_place_*` — address, coordinates, phone, website, rating,
 *           business hours, amenities, socials. Authoritative ONLY when
 *           `_fields` asks for `meta` AND the site registers the keys with
 *           `show_in_rest`. The toolkit now does (2026-12-02), so a forged
 *           build reads them directly.
 *   prose   `content.rendered` — the description. Nothing structured lives
 *           here; a legacy theme's imported address/hours are NOT re-parsed
 *           unless the migration copied them into meta.
 *   taxonomy `mcp_ai_place_type` + `mcp_ai_place_location` + `mcp_ai_place_tag`
 *           — the browse facets. Type is hierarchical; location is the
 *           directory's "where-to-go" axis; tags are free-form.
 *
 * This module normalises all three into one record and records every
 * derivation in `inferred[]`, so an owner can see what the forge asserted on
 * their behalf. An unknown stays `null` and the UI renders an explicit
 * unknown state — never a guessed value.
 *
 * Erasable-only TS (no enums/namespaces): forge.mjs imports this file under
 * Node native type stripping.
 */

/** One derivation the forge made, so the UI can badge it and the owner audit it. */
export interface PlacesInference {
	/** Record field the value landed in (`address`, `rating`, …). */
	field: string;
	/** The value asserted, stringified for display. */
	value: string;
	/** The rule that produced it — stable identifiers, not prose. */
	rule: string;
}

/** A taxonomy term the place belongs to. */
export interface PlacesTermRef {
	id: number;
	name: string;
	slug: string;
}

/** Structured address parts. Every field is optional. */
export interface PlacesAddressComponents {
	street: string | null;
	city: string | null;
	state: string | null;
	country: string | null;
	postalCode: string | null;
}

/** One day's opening hours. `closed` is explicit, never inferred from blanks. */
export interface PlacesHours {
	/** `Monday` … `Sunday`. */
	day: string;
	/** `HH:MM` 24-hour, or null. */
	open: string | null;
	/** `HH:MM` 24-hour, or null. */
	close: string | null;
	/** True when the source says the place is closed that day. */
	closed: boolean;
	/** The untouched source value, for debugging. */
	raw: string | null;
}

/** WGS-84 coordinates. */
export interface PlacesCoordinates {
	lat: number;
	lng: number;
}

/** Outbound profiles. */
export interface PlacesSocials {
	facebook: string | null;
	instagram: string | null;
	twitter: string | null;
	tripadvisor: string | null;
	/** A Google Maps / business URL, not a Google Place ID. */
	google: string | null;
	/** A Booking.com property URL (`_place_booking`). */
	booking: string | null;
	/** An Uber Eats store URL (`_place_ubereats`). */
	ubereats: string | null;
}

/**
 * Partner configuration for build-time deep links.
 *
 * These mirror the Pro toolkit's settings (`wp_mcp_ai_place_settings`) so a
 * static build produces the same outbound URLs the plugin would. Nothing here
 * fetches partner content: the build only ever renders a LINK, because a
 * Tripadvisor display must be non-indexable and near-zero-cached, which a
 * static HTML page can never be.
 */
export interface PlacesProviderConfig {
	tripadvisor?: {
		/** Tripadvisor partner id, appended as `m=` (the legacy `links()` contract). */
		partnerId?: string;
		/**
		 * Network-issued tracking URL (Impact or a Tripadvisor network partner).
		 * The listing URL travels as `u=`, URL-encoded. Preferred when present;
		 * it is monetised by definition, so the link renders `sponsored`.
		 */
		trackingUrl?: string;
	};
	booking?: {
		/** Affiliate id, appended as `aid=`.
		 *
		 * @see https://www.booking.com/affiliate-program/
		 */
		affiliateId?: string;
		/** Placement prefix; the final `label` is `<prefix>-<slug>`. */
		label?: string;
		/** ISO 4217 — appended as `selected_currency`. */
		currency?: string;
		/** `en`, `es-419` — appended as `lang`. */
		language?: string;
	};
	ubereats?: {
		/** Tracking id, appended only when `affiliateParam` names the param. */
		affiliateId?: string;
		/** Market-dependent query parameter (e.g. `utm_source`). */
		affiliateParam?: string;
		/**
		 * Network-issued tracking URL (Impact-style). The store URL travels as
		 * `u=`, URL-encoded. This is the supported attribution path; the bare
		 * id/param pair is analytics-only unless the network says otherwise.
		 */
		trackingUrl?: string;
	};
}

/** One outbound partner link, ready to render. */
export interface PlacesProviderLink {
	provider: 'tripadvisor' | 'booking' | 'ubereats';
	label: string;
	url: string;
	/** `reviews` is editorial attribution; `booking`/`ordering` are commercial. */
	kind: 'reviews' | 'booking' | 'ordering';
	/** The `rel` the anchor must carry. */
	rel: string;
	/** Commission disclosure, when the link is monetised. */
	disclosure: string | null;
}

/** Provider links, split so commercial CTAs never sit beside Tripadvisor. */
export interface PlacesProviderGroups {
	/** Tripadvisor attribution — render on its own, away from booking CTAs. */
	reviews: PlacesProviderLink[];
	/** Bookable stays. */
	booking: PlacesProviderLink[];
	/** Food ordering. */
	ordering: PlacesProviderLink[];
}

/**
 * Licensing state recorded by the forge bridge (proposal 197 Phase 5).
 *
 * `status` is the bridge's computed result, never a scraped page: a human
 * checked the state register and the bridge stored the outcome with the
 * licence's own expiry. `stale` means the listing was renamed after the check.
 */
export interface PlacesLicence {
	/** unverified | verified | expired | rejected | stale */
	status: string;
	number: string;
	type: string;
	state: string;
	/** YYYY-MM-DD. */
	expiresAt: string;
	/** ISO timestamp of the last human check. */
	checkedAt: string;
	/** The register the check was made against. */
	source: string;
}

/** Ownership state inherited from a directory migration. */
export interface PlacesClaim {
	/** The listing advertises a claim flow. */
	claimable: boolean;
	/** A claim was approved at some point. */
	approved: boolean;
}

/** Facts the toolkit does not model as first-class keys but a directory needs. */
export interface PlacesDetails {
	featured: boolean;
	views: number;
	reviewsCount: number;
	/** Review-criteria averages (e.g. `food: 4.2`). */
	criteria: Record< string, number >;
	video: string | null;
	/** The legacy CMS id, useful for redirects and support. */
	legacyId: number | null;
	/** A human "Mon - Sun: 09:00 - 22:00" line when the source only had prose. */
	hoursText: string | null;
	/**
	 * Per-star counts (`{ 5: 12, 4: 3, … }`) when the source provides them.
	 * Null when absent — the detail page renders no graph rather than inventing
	 * a shape for the aggregate rating.
	 */
	reviewDistribution: Record< number, number > | null;
	/** Legacy open-days shorthand (`mon,tue,wed`). */
	serveDays: string | null;
	/** Booking.com hotel id (`_place_booking_hotel_id`), when only an id is known. */
	bookingId: string | null;
	/** Uber Eats store UUID (`_place_ubereats_store_id`), when only an id is known. */
	ubereatsId: string | null;
}

/** The `nvoos-places/v1` record. */
export interface PlacesRecord {
	id: number;
	slug: string;
	url: string;
	title: string;
	/** Plain-text one-liner for cards. */
	summary: string;
	/** Body HTML, already sanitized by the caller. */
	descriptionHtml: string;
	/** Plain text of `descriptionHtml`, for search and word counts. */
	descriptionText: string;
	/** `date_gmt` / `modified_gmt`, ISO strings or null. */
	date: string | null;
	modified: string | null;
	categories: PlacesTermRef[];
	locations: PlacesTermRef[];
	tags: PlacesTermRef[];
	/** `_place_type` — a free-text type when the taxonomy is sparse. */
	type: string | null;
	address: string | null;
	addressComponents: PlacesAddressComponents;
	coordinates: PlacesCoordinates | null;
	phone: string | null;
	email: string | null;
	website: string | null;
	/** 0–5, or null when the source has no rating. */
	rating: number | null;
	/** 1–4, or null. */
	priceLevel: number | null;
	hours: PlacesHours[];
	/** IANA zone copied from the profile; null when the site declares none. */
	timezone: string | null;
	amenities: string[];
	/** Absolute image URLs; the first is the card/hero image. */
	gallery: string[];
	/** Featured image id, kept for SmartImage's same-host gate. */
	featuredMedia: number | null;
	socials: PlacesSocials;
	claim: PlacesClaim;
	/** The licence record the public page can cite (empty when none exists). */
	licence: PlacesLicence;
	details: PlacesDetails;
	/** Where the record came from — the CMS origin, never the public origin. */
	source: { origin: string; restBase: string; fetchedAt: string | null };
	inferred: PlacesInference[];
}

/** Raw REST post shape the normaliser accepts (a subset of wp/v2). */
export interface RawPlacePost {
	id: number;
	slug: string;
	link?: string;
	date?: string;
	date_gmt?: string;
	modified?: string;
	modified_gmt?: string;
	title?: { rendered?: string } | string;
	content?: { rendered?: string } | string;
	excerpt?: { rendered?: string } | string;
	featured_media?: number;
	/** Resolved featured-image URL from the loader (the media id was fetched). */
	featuredImage?: string;
	meta?: Record< string, unknown >;
	mcp_ai_place_type?: number[];
	mcp_ai_place_location?: number[];
	mcp_ai_place_tag?: number[];
}

/** Normaliser inputs that are not per-record. */
export interface PlacesNormaliseContext {
	/** WordPress origin (`https://cms.example.com`), no trailing slash. */
	origin: string;
	/**
	 * The public origin the rebuilt site serves from. Defaults to `origin`.
	 * Two-origin deploys keep the CMS host in `source.origin`.
	 */
	publicOrigin?: string;
	/** REST base (`wp/v2/mcp_ai_place`). */
	restBase: string;
	config?: ForgePlaces;
	/** Taxonomy terms, for id → name. */
	terms?: {
		types?: PlacesTermRef[];
		locations?: PlacesTermRef[];
		tags?: PlacesTermRef[];
	};
}

/** A named facet bucket with its label and count. */
export interface PlacesFacetEntry {
	value: string;
	label: string;
	count: number;
}

/** The catalogue's global facet counts. */
export interface PlacesFacets {
	category: PlacesFacetEntry[];
	location: PlacesFacetEntry[];
	tag: PlacesFacetEntry[];
	type: PlacesFacetEntry[];
}

/** A catalogue filter. Every array is OR within itself, AND across fields. */
export interface PlacesFilter {
	q?: string;
	category?: string[];
	location?: string[];
	tag?: string[];
	type?: string[];
	featuredOnly?: boolean;
	minRating?: number;
	sort?: 'featured' | 'rating' | 'latest' | 'name';
}

/** One landing page the catalogue should generate (`/what-to-do/restaurant/`). */
export interface PlacesLanding {
	/** `category` or `location`. */
	kind: 'category' | 'location';
	/** Term slug. */
	slug: string;
	/** Term name. */
	label: string;
	/** URL path including the configured base. */
	path: string;
	/** Record count, for the landing copy. */
	count: number;
	/**
	 * Whether the landing clears the indexability floor (`minLandingCount`).
	 * A thin landing is still built and linked — the URL is preserved — but it
	 * is `noindex, follow` and stays out of the sitemap.
	 */
	indexable: boolean;
}

/** The `profile.places` block. Every field is optional: absent means the defaults. */
/**
 * CMS meta keys the directory reads, when the source does not use the
 * `_place_*` defaults.
 *
 * Every entry is a list tried in order: the first key holding a non-empty
 * value wins. The built-in chain still runs after it, so a profile declares
 * only the fields whose source shape actually differs — it never has to
 * restate the defaults.
 */
export interface PlacesMetaKeys {
	/** Full street address. */
	address?: string[];
	/**
	 * One `"lat,lng"` value per record (JetEngine's `listing-gps`). Tried
	 * before `latitude`/`longitude`, which are for split-axis sources. A value
	 * that does not parse as a pair is skipped rather than defaulted to (0,0).
	 */
	coordinates?: string[];
	latitude?: string[];
	longitude?: string[];
	phone?: string[];
	email?: string[];
	website?: string[];
	/** A full URL or a bare handle — handles are resolved to a profile URL. */
	facebook?: string[];
	instagram?: string[];
	twitter?: string[];
	type?: string[];
}

/**
 * The REST post field that carries each facet's term ids.
 *
 * `taxonomyRestBase` answers "where do I fetch the terms?"; this answers
 * "where are they on the record?". A source that renamed a taxonomy renames
 * the field with it, so both halves have to be configurable.
 */
export interface PlacesTaxonomyFields {
	/** Category facet (`mcp_ai_place_type`). */
	type?: string;
	/** Location facet (`mcp_ai_place_location`). */
	location?: string;
	/** Tag/amenity facet (`mcp_ai_place_tag`). */
	tag?: string;
}

export interface ForgePlaces {
	/** Catalogue URL prefix. Default `/places`. */
	basePath?: string;
	/** Category landing prefix. Default `/what-to-do`. */
	categoryBasePath?: string;
	/** Location landing prefix. Default `/where-to-go`. */
	locationBasePath?: string;
	/** Site name used in headings and JSON-LD. */
	siteName?: string;
	/** ISO 3166-1 alpha-2 country, for JSON-LD addresses. */
	country?: string;
	/**
	 * IANA time zone the listing's hours are written in (`America/Jamaica`).
	 * Absent → no Open-now badge and no Open-now filter: a wrong guess is worse
	 * than no signal. Never fall back to the build machine's clock.
	 */
	timezone?: string;
	/** ISO 4217 currency, when prices are rendered. */
	currency?: string;
	/** `$` / `Rs.` / `€`. */
	currencySymbol?: string;
	/** `https://…` base for a static map tile or embed; absent = link only. */
	mapUrlTemplate?: string;
	/** Hide the location facet when the source has no location taxonomy. */
	hideLocations?: boolean;
	/**
	 * CMS meta keys this source uses, when they are not the `_place_*`
	 * defaults. Only the fields whose source shape differs need an entry.
	 */
	metaKeys?: PlacesMetaKeys;
	/**
	 * The REST post field holding each facet's term ids, when the source does
	 * not name them `mcp_ai_place_*`. `taxonomyRestBase` says where to FETCH the
	 * terms; this says where to read them on the record. Both are needed: a
	 * site that renamed the taxonomies renames the field too.
	 */
	taxonomyFields?: PlacesTaxonomyFields;
	/** Number of featured records on the home page. Default 6. */
	featuredCount?: number;
	/**
	 * Smallest record count a category/location landing needs to be INDEXED.
	 * Below it the page is still built and linked (legacy URLs are preserved)
	 * but marked `noindex, follow` and omitted from the sitemap — thin archive
	 * pages should not be submitted for indexing. Default 5.
	 */
	minLandingCount?: number;
	/** Taxonomy REST bases; derived from the collection when omitted. */
	taxonomyRestBase?: {
		type?: string;
		location?: string;
		tag?: string;
	};
	/** The schema.org type used when a category has no better mapping. */
	defaultSchemaType?: string;
	/** Category slug → schema.org type (restaurant, hotel, store, …). */
	schemaTypes?: Record< string, string >;
	/** Partner deep-link configuration (never a content feed). */
	providers?: PlacesProviderConfig;
	/**
	 * On-site reviews. The form is opt-in: without `formId` it never renders.
	 * Submissions go to the site's existing forms bridge (direct or WordPress),
	 * so the preset stores nothing and the operator moderates.
	 */
	reviews?: {
		/** Bridge form id/name the submission is dispatched to. */
		formId?: string;
		/** Privacy/review-policy URL linked from the consent checkbox. */
		policyUrl?: string;
	};
	/**
	 * Tile template for the catalogue map: `{z}`, `{x}`, `{y}` and an optional
	 * `{s}` subdomain. Default OpenStreetMap's public tiles. Set your own for a
	 * production directory; OSM's policy asks heavy users to move off it.
	 */
	mapTileUrl?: string;
	/** Attribution text for the tile provider. Default OpenStreetMap's. */
	mapAttribution?: string;
	/** Attribution link. Default OpenStreetMap's copyright page. */
	mapAttributionUrl?: string;
	/** Programme photography committed beside the profile (`sites/<name>.assets/`). */
	photos?: {
		hero?: string;
		about?: string;
		heroAlt?: string;
		aboutAlt?: string;
	};
}

/** The day order every listing and hours table uses. */
export const PLACES_DAY_ORDER = [
	'Monday',
	'Tuesday',
	'Wednesday',
	'Thursday',
	'Friday',
	'Saturday',
	'Sunday',
] as const;

/** Catalogue defaults, measured against the legacy directory this was built from. */
export const PLACES_DEFAULTS: Required<
	Pick<
		ForgePlaces,
		| 'basePath'
		| 'categoryBasePath'
		| 'locationBasePath'
		| 'featuredCount'
		| 'defaultSchemaType'
	>
> = {
	basePath: '/places',
	categoryBasePath: '/what-to-do',
	locationBasePath: '/where-to-go',
	featuredCount: 6,
	defaultSchemaType: 'LocalBusiness',
};

/** Map a category slug or free-text type to a schema.org type. */
export function placeSchemaType( categorySlug: string, type: string | null, config?: ForgePlaces ): string {
	const map = config?.schemaTypes ?? {};
	if ( categorySlug && map[ categorySlug ] ) return map[ categorySlug ];
	const haystack = ( categorySlug + ' ' + ( type ?? '' ) ).toLowerCase();
	if ( /restaurant|food|dining|grill|bistro|cuisine/.test( haystack ) ) return 'Restaurant';
	if ( /hotel|resort|villa|lodging|inn|guest/.test( haystack ) ) return 'LodgingBusiness';
	if ( /cafe|coffee|ice-cream|bakery/.test( haystack ) ) return 'CafeOrCoffeeShop';
	if ( /bar|club|pub|lounge/.test( haystack ) ) return 'BarOrPub';
	if ( /spa|massage|wellness/.test( haystack ) ) return 'HealthAndBeautyBusiness';
	if ( /shop|store|shopping|jewel|market|duty-free/.test( haystack ) ) return 'Store';
	if ( /museum/.test( haystack ) ) return 'Museum';
	if ( /park|beach|falls|waterfall|cove/.test( haystack ) ) return 'TouristAttraction';
	if ( /attraction|tour|excursion|adventure/.test( haystack ) ) return 'TouristAttraction';
	if ( /cruise|terminal|port/.test( haystack ) ) return 'TouristAttraction';
	return config?.defaultSchemaType ?? PLACES_DEFAULTS.defaultSchemaType;
}

/** Decode the HTML entities WordPress and imported legacy content render. */
export function placesHtmlDecode( value: string ): string {
	return value
		// Every numeric entity, including the `&#233;`/`&#8217;` shapes a
		// WordPress REST title and an imported CMS body both produce.
		.replace( /&#(\d{1,7});/g, ( _match, code: string ) => {
			const point = Number( code );
			return Number.isFinite( point ) && point >= 0 && point <= 0x10ffff ? String.fromCodePoint( point ) : _match;
		} )
		.replace( /&#x([0-9a-f]{1,6});/gi, ( match, code: string ) => {
			const point = parseInt( code, 16 );
			return Number.isFinite( point ) && point >= 0 && point <= 0x10ffff ? String.fromCodePoint( point ) : match;
		} )
		.replace( /&nbsp;/g, ' ' )
		.replace( /&amp;/g, '&' )
		.replace( /&lt;/g, '<' )
		.replace( /&gt;/g, '>' )
		.replace( /&quot;/g, '"' )
		.replace( /&apos;/g, "'" );
}

/** A REST body may arrive as an object with a rendered key, or a bare string. */
function rendered( value: unknown ): string {
	if ( typeof value === 'string' ) return value;
	if ( value && typeof value === 'object' && typeof ( value as { rendered?: unknown } ).rendered === 'string' ) {
		return String( ( value as { rendered?: string } ).rendered );
	}
	return '';
}

/** Strip tags, decode entities, collapse whitespace. */
export function placesPlainText( html: string ): string {
	return placesHtmlDecode(
		html
			.replace( /<script[\s\S]*?<\/script>/gi, ' ' )
			.replace( /<style[\s\S]*?<\/style>/gi, ' ' )
			.replace( /<[^>]+>/g, ' ' ),
	)
		.replace( /\s+/g, ' ' )
		.trim();
}

/** Normalise a URL path: leading slash, no trailing slash, never empty. */
export function normalizeBasePath( value: string | undefined, fallback: string ): string {
	const raw = ( value ?? fallback ).trim();
	if ( ! raw ) return fallback;
	const withLead = raw.startsWith( '/' ) ? raw : '/' + raw;
	return withLead.replace( /\/+$/, '' ) || '/';
}

/** Absolute URL, adding `https://` to a scheme-less host. */
function absoluteUrl( value: unknown, origin: string ): string | null {
	if ( typeof value !== 'string' ) return null;
	const trimmed = value.trim();
	if ( ! trimmed ) return null;
	if ( /^https?:\/\//i.test( trimmed ) ) return trimmed;
	if ( /^\/\//.test( trimmed ) ) return 'https:' + trimmed;
	if ( /^[a-z][a-z0-9+.-]*:/i.test( trimmed ) ) return null;
	if ( /^[\w.-]+\.[a-z]{2,}(?:\/|$)/i.test( trimmed ) ) return 'https://' + trimmed;
	return new URL( trimmed, origin + '/' ).toString();
}

function asString( value: unknown ): string | null {
	if ( value === null || value === undefined ) return null;
	const out = String( value ).trim();
	return out ? out : null;
}

function asNumber( value: unknown ): number | null {
	if ( value === null || value === undefined || value === '' ) return null;
	const n = typeof value === 'number' ? value : Number( String( value ).replace( /[^0-9.-]/g, '' ) );
	return Number.isFinite( n ) ? n : null;
}

function asInt( value: unknown ): number | null {
	const n = asNumber( value );
	return n === null ? null : Math.round( n );
}

function asBool( value: unknown ): boolean {
	if ( value === true || value === 1 || value === '1' ) return true;
	if ( typeof value === 'string' ) return /^(?:true|yes|on|1)$/i.test( value.trim() );
	return false;
}

function asStringArray( value: unknown ): string[] {
	if ( Array.isArray( value ) ) {
		return value.map( ( entry ) => asString( entry ) ).filter( ( entry ): entry is string => Boolean( entry ) );
	}
	const single = asString( value );
	if ( ! single ) return [];
	return single
		.split( /[,;|]/ )
		.map( ( entry ) => entry.trim() )
		.filter( Boolean );
}

/**
 * Normalise a per-star distribution: `{ 5: 12, 4: 3, … }`, keys 1–5.
 *
 * Arrays are rejected on purpose: `[12, 3, 0, 0, 1]` has no documented
 * direction, and guessing 5→1 vs 1→5 would silently invert the graph.
 */
function normalizeReviewDistribution( value: unknown ): Record< number, number > | null {
	let raw = value;
	if ( typeof raw === 'string' ) {
		if ( ! raw.trim().startsWith( '{' ) ) return null;
		try {
			raw = JSON.parse( raw );
		} catch {
			return null;
		}
	}
	if ( ! raw || typeof raw !== 'object' || Array.isArray( raw ) ) return null;
	const counts: Record< number, number > = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 };
	let total = 0;
	for ( const [ key, count ] of Object.entries( raw as Record< string, unknown > ) ) {
		const stars = Number( key );
		const value = Number( count );
		if ( ! Number.isInteger( stars ) || stars < 1 || stars > 5 ) continue;
		if ( ! Number.isFinite( value ) || value < 0 ) continue;
		counts[ stars ] = Math.floor( value );
		total += counts[ stars ];
	}
	return total > 0 ? counts : null;
}

/** One row of the rating-distribution graph. */
export interface PlaceReviewBar {
	stars: number;
	count: number;
	percent: number;
}

/**
 * Turn a normalised distribution into 5→1 rows with percentages, or null when
 * there is nothing honest to draw.
 */
export function placeReviewBars( distribution: Record< number, number > | null ): PlaceReviewBar[] | null {
	if ( ! distribution ) return null;
	const total = [ 1, 2, 3, 4, 5 ].reduce( ( sum, stars ) => sum + ( Number( distribution[ stars ] ) || 0 ), 0 );
	if ( total <= 0 ) return null;
	return [ 5, 4, 3, 2, 1 ].map( ( stars ) => {
		const count = Number( distribution[ stars ] ) || 0;
		return { stars, count, percent: Math.round( ( count / total ) * 1000 ) / 10 };
	} );
}

/** One map tile, positioned as a percentage of the map viewport. */
export interface PlacesMapTile {
	url: string;
	left: number;
	top: number;
	width: number;
	height: number;
}

/** One place marker, positioned as a percentage of the map viewport. */
export interface PlacesMapMarker {
	record: PlacesRecord;
	left: number;
	top: number;
}

/** A static, dependency-free map of the records on one catalogue page. */
export interface PlacesMapView {
	zoom: number;
	width: number;
	height: number;
	tiles: PlacesMapTile[];
	markers: PlacesMapMarker[];
	attribution: string;
	attributionUrl: string;
	/** OpenStreetMap deep link for the same viewport. */
	link: string;
}

/** Map build options, mostly for tests and operator tile providers. */
export interface PlacesMapOptions {
	tileUrl?: string;
	attribution?: string;
	attributionUrl?: string;
	/** Tiles across and down. Default 4 × 2. */
	columns?: number;
	rows?: number;
	tileSize?: number;
}

const PLACES_DEFAULT_TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const PLACES_DEFAULT_ATTRIBUTION = '© OpenStreetMap contributors';
const PLACES_DEFAULT_ATTRIBUTION_URL = 'https://www.openstreetmap.org/copyright';

/** Reject a tile template that is not http(s) or site-relative and complete. */
function safeTileTemplate( value: string | undefined ): string {
	const template = ( value ?? '' ).trim();
	if ( ! template ) return PLACES_DEFAULT_TILE_URL;
	if ( ! /^(?:https?:\/\/|\/)/i.test( template ) ) return PLACES_DEFAULT_TILE_URL;
	if ( ! template.includes( '{z}' ) || ! template.includes( '{x}' ) || ! template.includes( '{y}' ) ) {
		return PLACES_DEFAULT_TILE_URL;
	}
	return template;
}

/** Longitude → Web Mercator world x, in tile units. */
function lngToWorldX( lng: number, zoom: number ): number {
	return ( ( lng + 180 ) / 360 ) * Math.pow( 2, zoom );
}

/** Latitude → Web Mercator world y, in tile units. */
function latToWorldY( lat: number, zoom: number ): number {
	const clamped = Math.max( -85.05112878, Math.min( 85.05112878, lat ) );
	const radians = ( clamped * Math.PI ) / 180;
	return (
		( ( 1 - Math.log( Math.tan( radians ) + 1 / Math.cos( radians ) ) / Math.PI ) / 2 ) *
		Math.pow( 2, zoom )
	);
}

/**
 * Build a static map for a catalogue page from the records' coordinates.
 *
 * Tiles are plain `<img>` requests with attribution — no third-party script, no
 * API key. The viewport is chosen once at build time; there is no pan/zoom, so
 * the component can stay dependency-free and the map works without JS.
 *
 * Returns null when no record has usable coordinates.
 */
export function placeMapView( records: PlacesRecord[], options: PlacesMapOptions = {} ): PlacesMapView | null {
	const points = records
		.filter( ( record ): record is PlacesRecord & { coordinates: NonNullable< PlacesRecord[ 'coordinates' ] > } =>
			Boolean( record.coordinates ),
		)
		.map( ( record ) => ( { record, lat: record.coordinates.lat, lng: record.coordinates.lng } ) )
		.filter(
			( point ) =>
				Number.isFinite( point.lat ) &&
				Number.isFinite( point.lng ) &&
				Math.abs( point.lat ) <= 85.05112878 &&
				Math.abs( point.lng ) <= 180,
		);
	if ( points.length === 0 ) return null;

	const columns = Math.max( 1, Math.min( 8, Math.floor( options.columns ?? 4 ) ) );
	const rows = Math.max( 1, Math.min( 4, Math.floor( options.rows ?? 2 ) ) );
	const tileSize = Math.max( 64, Math.min( 512, Math.floor( options.tileSize ?? 256 ) ) );
	const width = columns * tileSize;
	const height = rows * tileSize;

	const lats = points.map( ( point ) => point.lat );
	const lngs = points.map( ( point ) => point.lng );
	const minLat = Math.min( ...lats );
	const maxLat = Math.max( ...lats );
	const minLng = Math.min( ...lngs );
	const maxLng = Math.max( ...lngs );

	// The highest zoom where the bounding box still fits inside 80% of the
	// viewport. A single point gets a street-level view instead of zoom 15.
	let zoom = 1;
	if ( points.length === 1 ) {
		zoom = 14;
	} else {
		for ( let candidate = 15; candidate >= 1; candidate -= 1 ) {
			const spanX =
				Math.abs( lngToWorldX( maxLng, candidate ) - lngToWorldX( minLng, candidate ) ) * tileSize;
			const spanY =
				Math.abs( latToWorldY( minLat, candidate ) - latToWorldY( maxLat, candidate ) ) * tileSize;
			if ( spanX <= width * 0.8 && spanY <= height * 0.8 ) {
				zoom = candidate;
				break;
			}
		}
	}

	const centerLng = ( minLng + maxLng ) / 2;
	const centerLat = ( minLat + maxLat ) / 2;
	const centerX = lngToWorldX( centerLng, zoom ) * tileSize;
	const centerY = latToWorldY( centerLat, zoom ) * tileSize;
	const originX = centerX - width / 2;
	const originY = centerY - height / 2;
	const scale = Math.pow( 2, zoom );

	const template = safeTileTemplate( options.tileUrl );
	const customTiles = template !== PLACES_DEFAULT_TILE_URL;
	const subdomains = [ 'a', 'b', 'c' ];
	const tiles: PlacesMapTile[] = [];
	for ( let column = 0; column < columns; column += 1 ) {
		for ( let row = 0; row < rows; row += 1 ) {
			const tileX = Math.floor( originX / tileSize ) + column;
			const tileY = Math.floor( originY / tileSize ) + row;
			if ( tileY < 0 || tileY >= scale ) continue;
			const wrappedX = ( ( tileX % scale ) + scale ) % scale;
			const url = template
				.replace( /\{z\}/g, String( zoom ) )
				.replace( /\{x\}/g, String( wrappedX ) )
				.replace( /\{y\}/g, String( tileY ) )
				.replace( /\{s\}/g, subdomains[ ( wrappedX + tileY ) % subdomains.length ] );
			tiles.push( {
				url,
				left: Math.round( ( ( tileX * tileSize - originX ) / width ) * 100000 ) / 1000,
				top: Math.round( ( ( tileY * tileSize - originY ) / height ) * 100000 ) / 1000,
				width: Math.round( ( tileSize / width ) * 100000 ) / 1000,
				height: Math.round( ( tileSize / height ) * 100000 ) / 1000,
			} );
		}
	}

	const clamp = ( value: number ) => Math.max( 0.5, Math.min( 99.5, value ) );
	const markers: PlacesMapMarker[] = points.map( ( point ) => ( {
		record: point.record,
		left: clamp( Math.round( ( ( lngToWorldX( point.lng, zoom ) * tileSize - originX ) / width ) * 100000 ) / 1000 ),
		top: clamp( Math.round( ( ( latToWorldY( point.lat, zoom ) * tileSize - originY ) / height ) * 100000 ) / 1000 ),
	} ) );

	const lat = centerLat.toFixed( 5 );
	const lng = centerLng.toFixed( 5 );
	const attribution = options.attribution ?? ( customTiles ? '' : PLACES_DEFAULT_ATTRIBUTION );
	const attributionUrl =
		options.attributionUrl ?? ( customTiles ? '' : PLACES_DEFAULT_ATTRIBUTION_URL );

	return {
		zoom,
		width,
		height,
		tiles,
		markers,
		attribution,
		attributionUrl: /^https?:\/\//i.test( attributionUrl ) ? attributionUrl : '',
		link: 'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=' + zoom + '/' + lat + '/' + lng,
	};
}

/** Normalise a term list from REST ids + a term map. */
function termsFrom(
	ids: unknown,
	map: PlacesTermRef[] | undefined,
	fallbackName?: unknown,
	fallbackSlug?: unknown,
): PlacesTermRef[] {
	const list: PlacesTermRef[] = [];
	if ( Array.isArray( ids ) && map ) {
		for ( const id of ids ) {
			const numeric = asInt( id );
			if ( numeric === null ) continue;
			const match = map.find( ( term ) => term.id === numeric );
			if ( match ) list.push( match );
		}
	}
	if ( list.length === 0 ) {
		const name = asString( fallbackName );
		if ( name ) {
			list.push( {
				id: 0,
				name,
				slug: asString( fallbackSlug ) ?? name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ),
			} );
		}
	}
	return list;
}

/** `09:00`, `9am`, `9.30 pm`, `09:00:00` → `HH:MM` 24-hour, or null. */
export function parseClock( value: unknown ): string | null {
	const raw = asString( value );
	if ( ! raw ) return null;
	const text = raw.toLowerCase().replace( /\s+/g, '' );
	const match = text.match( /^(\d{1,2})(?:[:.](\d{2}))?(?::\d{2})?(am|pm)?$/ );
	if ( ! match ) return null;
	let hour = Number( match[ 1 ] );
	const minute = match[ 2 ] ? Number( match[ 2 ] ) : 0;
	const meridiem = match[ 3 ];
	if ( meridiem === 'pm' && hour < 12 ) hour += 12;
	if ( meridiem === 'am' && hour === 12 ) hour = 0;
	if ( hour > 23 || minute > 59 ) return null;
	return String( hour ).padStart( 2, '0' ) + ':' + String( minute ).padStart( 2, '0' );
}

/** Normalise one day's value into `{ open, close, closed }`. */
function parseHoursValue( value: unknown ): { open: string | null; close: string | null; closed: boolean; raw: string | null } {
	if ( value === null || value === undefined || value === false ) {
		return { open: null, close: null, closed: true, raw: null };
	}
	if ( value === true ) {
		return { open: null, close: null, closed: false, raw: 'true' };
	}
	if ( Array.isArray( value ) ) {
		return {
			open: parseClock( value[ 0 ] ),
			close: parseClock( value[ 1 ] ),
			closed: false,
			raw: value.map( String ).join( ' - ' ),
		};
	}
	if ( typeof value === 'object' ) {
		const object = value as { open?: unknown; close?: unknown; closed?: unknown; from?: unknown; to?: unknown };
		const open = parseClock( object.open ?? object.from );
		const close = parseClock( object.close ?? object.to );
		const closed = object.closed === true || object.closed === 'true' || object.closed === 1;
		return { open, close, closed: closed || ( ! open && ! close ), raw: JSON.stringify( value ) };
	}
	const raw = String( value ).trim();
	if ( /^(?:closed|off|none|-)$/i.test( raw ) ) {
		return { open: null, close: null, closed: true, raw };
	}
	if ( /24\s*(?:h|hours)?|open\s*24/i.test( raw ) ) {
		return { open: '00:00', close: '23:59', closed: false, raw };
	}
	const parts = raw.split( /\s*(?:-|–|—|to)\s*/i ).filter( Boolean );
	if ( parts.length >= 2 ) {
		const open = parseClock( parts[ 0 ] );
		const close = parseClock( parts[ 1 ] );
		return { open, close, closed: false, raw };
	}
	const single = parseClock( raw );
	return { open: single, close: null, closed: false, raw };
}

/** Normalise business hours from an object, array of objects, or a string. */
export function parseBusinessHours( value: unknown ): PlacesHours[] {
	const byDay = new Map< string, PlacesHours >();
	const push = ( day: string, raw: unknown ) => {
		const match = PLACES_DAY_ORDER.find( ( entry ) => entry.toLowerCase() === day.toLowerCase() );
		if ( ! match ) return;
		const parsed = parseHoursValue( raw );
		byDay.set( match, { day: match, ...parsed } );
	};

	if ( Array.isArray( value ) ) {
		for ( const entry of value ) {
			if ( entry && typeof entry === 'object' ) {
				const object = entry as { day?: unknown; open?: unknown; close?: unknown; closed?: unknown };
				const day = asString( object.day );
				if ( day ) push( day, object );
			}
		}
	} else if ( value && typeof value === 'object' ) {
		for ( const [ day, raw ] of Object.entries( value as Record< string, unknown > ) ) {
			push( day, raw );
		}
	} else if ( typeof value === 'string' ) {
		// `Mon - Sun: 09:00 - 22:00` or `Mon-Sun 9-5`.
		const match = value.match( /^([A-Za-z]{3,9})\s*(?:-|–|—|to)\s*([A-Za-z]{3,9})\s*:?\s*(.+)$/ );
		if ( match ) {
			const startIndex = PLACES_DAY_ORDER.findIndex( ( day ) => day.toLowerCase().startsWith( match[ 1 ].toLowerCase().slice( 0, 3 ) ) );
			const endIndex = PLACES_DAY_ORDER.findIndex( ( day ) => day.toLowerCase().startsWith( match[ 2 ].toLowerCase().slice( 0, 3 ) ) );
			if ( startIndex >= 0 && endIndex >= startIndex ) {
				for ( let i = startIndex; i <= endIndex; i += 1 ) push( PLACES_DAY_ORDER[ i ], match[ 3 ] );
			}
		}
	}

	return PLACES_DAY_ORDER.filter( ( day ) => byDay.has( day ) ).map( ( day ) => byDay.get( day ) as PlacesHours );
}

/** The first non-empty value from a list of meta keys. */
function firstMeta( meta: Record< string, unknown >, keys: string[] ): unknown {
	for ( const key of keys ) {
		if ( meta[ key ] !== undefined && meta[ key ] !== null && meta[ key ] !== '' ) return meta[ key ];
	}
	return undefined;
}

/**
 * `firstMeta` with the profile's declared keys ahead of the built-in chain.
 *
 * The defaults stay behind them on purpose: mapping one field must not drop
 * the fallback for every other record the profile did not describe.
 */
function profileMeta(
	meta: Record< string, unknown >,
	config: ForgePlaces,
	field: keyof PlacesMetaKeys,
	fallback: string[],
): unknown {
	return firstMeta( meta, [ ...( config.metaKeys?.[ field ] ?? [] ), ...fallback ] );
}

/**
 * Read both axes out of a single `"lat,lng"` value.
 *
 * A source that stores the pair in one field cannot be mapped by key name
 * alone. A value that does not parse as a pair is skipped, never coerced to
 * zero — a record pinned at (0,0) is worse than one with no coordinates.
 */
function coordinatePair(
	meta: Record< string, unknown >,
	config: ForgePlaces,
): { lat: number; lng: number } | null {
	for ( const key of config.metaKeys?.coordinates ?? [] ) {
		const text = asString( meta[ key ] );
		if ( ! text ) continue;
		const match = text.match( /^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/ );
		if ( ! match ) continue;
		const lat = Number( match[ 1 ] );
		const lng = Number( match[ 2 ] );
		if ( Math.abs( lat ) > 90 || Math.abs( lng ) > 180 ) continue;
		return { lat, lng };
	}
	return null;
}

/**
 * Resolve a social field that may hold a URL *or* a bare handle.
 *
 * A handle is not a URL, so `absoluteUrl( 'nuglmagazine', origin )` would
 * either reject it or point at the CMS host. Build the network profile URL
 * instead; anything that is not a clean handle goes through `absoluteUrl`.
 */
function socialProfileUrl( value: unknown, origin: string, base: string ): string | null {
	const text = asString( value );
	if ( ! text ) return null;
	const handle = text.replace( /^@+/, '' );
	if ( /^[A-Za-z0-9_.-]+$/.test( handle ) ) return base + handle;
	return absoluteUrl( text, origin );
}

/**
 * The city out of a postal address, when it is unambiguous.
 *
 * A source can carry a full address and no city field. Without one the
 * location facet collapses to a single bucket and every "where to go" page
 * disappears, so the city is read from the one shape that cannot be misread:
 * `<street>, <city>, <ST> <ZIP>[, <country>]`. Anything else returns null
 * rather than guessing a segment.
 *
 * The caller records the result in `inferred[]`: a derived city is never
 * presented as sourced data.
 */
function cityFromAddress( address: string | null ): string | null {
	if ( ! address ) return null;
	const parts = address
		.split( ',' )
		.map( ( part ) => part.trim() )
		.filter( Boolean );
	for ( let index = 1; index < parts.length; index++ ) {
		if ( ! /^[A-Z]{2}\s+\d{5}(?:-\d{4})?$/.test( parts[ index ] ) ) continue;
		const city = parts[ index - 1 ];
		return /^[A-Za-z][A-Za-z .'-]*$/.test( city ) ? city : null;
	}
	return null;
}

/** Read a details object that may arrive as an object or a JSON string. */
function detailsObject( value: unknown ): Record< string, unknown > {
	if ( value && typeof value === 'object' && ! Array.isArray( value ) ) return value as Record< string, unknown >;
	if ( typeof value === 'string' && value.trim().startsWith( '{' ) ) {
		try {
			const parsed = JSON.parse( value );
			return parsed && typeof parsed === 'object' ? ( parsed as Record< string, unknown > ) : {};
		} catch {
			return {};
		}
	}
	return {};
}

/** Normalise one place. Nothing here invents a fact silently. */
export function normalizePlace( post: RawPlacePost, ctx: PlacesNormaliseContext ): PlacesRecord {
	const config = ctx.config ?? {};
	const basePath = normalizeBasePath( config.basePath, PLACES_DEFAULTS.basePath );
	const origin = ctx.origin.replace( /\/+$/, '' );
	const publicOrigin = ( ctx.publicOrigin ?? origin ).replace( /\/+$/, '' );
	const meta = post.meta ?? {};
	const details = detailsObject( meta._place_details );
	const inferred: PlacesInference[] = [];

	const title = placesHtmlDecode( rendered( post.title ) ).replace( /\s+/g, ' ' ).trim();
	const descriptionHtml = rendered( post.content );
	const descriptionText = placesPlainText( descriptionHtml );
	const excerptText = placesPlainText( rendered( post.excerpt ) );
	const summary = ( excerptText || descriptionText ).slice( 0, 180 ).trim();

	const componentsRaw = meta._place_address_components;
	const components =
		componentsRaw && typeof componentsRaw === 'object' && ! Array.isArray( componentsRaw )
			? ( componentsRaw as Record< string, unknown > )
			: detailsObject( componentsRaw );
	const address =
		asString( profileMeta( meta, config, 'address', [ '_place_address', 'address' ] ) ) ??
		asString( details.address ) ??
		asString( details.et_full_location ) ??
		( [
			asString( components.street ),
			asString( components.city ),
			asString( components.state ),
			asString( components.postal_code ?? components.postalCode ),
			asString( components.country ),
		]
			.filter( Boolean )
			.join( ', ' ) ||
			null );

	const derivedCity = cityFromAddress( address );

	const pair = coordinatePair( meta, config );
	const lat = pair
		? pair.lat
		: asNumber( profileMeta( meta, config, 'latitude', [ '_place_latitude', 'latitude' ] ) ?? details.latitude ?? details.et_location_lat );
	const lng = pair
		? pair.lng
		: asNumber( profileMeta( meta, config, 'longitude', [ '_place_longitude', 'longitude' ] ) ?? details.longitude ?? details.et_location_lng );
	const coordinates = lat !== null && lng !== null && Math.abs( lat ) <= 90 && Math.abs( lng ) <= 180 ? { lat, lng } : null;

	const rating = ( () => {
		const raw = asNumber( meta._place_rating ?? details.rating ?? details.rating_score ?? details.multi_overview_score );
		if ( raw === null || raw < 0 ) return null;
		// A legacy percent score is not a star rating; only 0–5 is accepted.
		return raw > 5 ? ( raw > 10 ? Math.round( raw ) / 20 : null ) : raw;
	})();

	const reviewsCount = Math.max(
		0,
		asInt(
			details.reviewsCount ??
				details.reviews_count ??
				meta.reviews_count ??
				details.multi_reviews_count ??
				meta.multi_reviews_count,
		) ?? 0,
	);

	const hours = ( () => {
		const structured = parseBusinessHours( meta._place_business_hours ?? details.hours ?? details.businessHours );
		if ( structured.length > 0 ) return structured;
		// A legacy theme often stored a single `Mon - Sun: 09:00 - 22:00` line.
		const line = asString( details.hoursText ?? details.serve_time ?? meta.serve_time );
		if ( line ) {
			const parsed = parseBusinessHours( line );
			if ( parsed.length > 0 ) {
				inferred.push( { field: 'hours', value: line, rule: 'legacy-hours-line' } );
				return parsed;
			}
		}
		return [];
	})();

	// The facet ids may live under the source's own field names. Read the
	// configured key first, then the toolkit default: a client projection that
	// already normalised to `mcp_ai_place_*` keeps working untouched.
	const postField = ( name: string ): unknown =>
		name ? ( post as unknown as Record< string, unknown > )[ name ] : undefined;
	const facetIds = ( role: keyof PlacesTaxonomyFields, fallback: string ): unknown =>
		postField( config.taxonomyFields?.[ role ] ?? '' ) ?? postField( fallback );

	const categoryIds = facetIds( 'type', 'mcp_ai_place_type' );
	const categories = termsFrom( categoryIds, ctx.terms?.types, meta._place_type ?? details.category, details.categorySlug );
	const cityMeta = asString( meta._place_city );
	const locations = termsFrom(
		facetIds( 'location', 'mcp_ai_place_location' ),
		ctx.terms?.locations,
		components.city ?? cityMeta ?? derivedCity,
		// A derived city lets `termsFrom` slugify the name; a stored one keeps
		// its own slug value as before.
		cityMeta,
	);
	if ( derivedCity && locations.length > 0 && ! asString( components.city ) && ! cityMeta ) {
		inferred.push( { field: 'location', value: derivedCity, rule: 'address-city' } );
	}
	const tags = termsFrom( facetIds( 'tag', 'mcp_ai_place_tag' ), ctx.terms?.tags );

	const gallery = ( () => {
		const raw =
			meta._place_gallery ?? meta._place_photos ?? details.gallery ?? details.et_gallery ?? details.cover_image_url ?? post.featuredImage;
		const list = Array.isArray( raw ) ? raw : asStringArray( raw );
		const urls: string[] = [];
		for ( const entry of list ) {
			const url = absoluteUrl( entry, origin );
			if ( url ) urls.push( url );
		}
		return [ ...new Set( urls ) ];
	})();

	const criteriaSource = details.criteria ?? meta.multi_rating_score ?? details.multi_rating_score;
	const criteria: Record< string, number > = {};
	if ( criteriaSource && typeof criteriaSource === 'object' && ! Array.isArray( criteriaSource ) ) {
		for ( const [ key, value ] of Object.entries( criteriaSource as Record< string, unknown > ) ) {
			const numeric = asNumber( value );
			if ( numeric !== null ) criteria[ key ] = numeric;
		}
	}

	const socials: PlacesSocials = {
		facebook:
			socialProfileUrl( profileMeta( meta, config, 'facebook', [] ), origin, 'https://facebook.com/' ) ??
			absoluteUrl( meta._place_facebook ?? details.facebook ?? details.facebook_url, origin ),
		instagram:
			socialProfileUrl( profileMeta( meta, config, 'instagram', [] ), origin, 'https://instagram.com/' ) ??
			absoluteUrl( meta._place_instagram ?? details.instagram ?? details.instagram_url, origin ),
		twitter:
			socialProfileUrl( profileMeta( meta, config, 'twitter', [] ), origin, 'https://twitter.com/' ) ??
			absoluteUrl( details.twitter ?? details.twitter_url ?? details.et_twitter_url, origin ),
		tripadvisor: absoluteUrl( meta._place_tripadvisor ?? details.tripadvisor ?? details.tripadvisor_url, origin ),
		google: absoluteUrl( details.google ?? details.google_url ?? details.et_google_url ?? details.maps_url, origin ),
		booking: absoluteUrl( meta._place_booking ?? details.booking ?? details.bookingUrl, origin ),
		ubereats: absoluteUrl( meta._place_ubereats ?? details.ubereats ?? details.ubereatsUrl, origin ),
	};

	const website = absoluteUrl(
		profileMeta( meta, config, 'website', [ '_place_website' ] ) ?? details.website ?? details.url ?? details.et_url,
		origin,
	);

	const record: PlacesRecord = {
		id: post.id,
		slug: post.slug,
		url: publicOrigin + basePath + '/' + post.slug + '/',
		title,
		summary,
		descriptionHtml,
		descriptionText,
		date: asString( post.date_gmt ?? post.date ),
		modified: asString( post.modified_gmt ?? post.modified ),
		categories,
		locations,
		tags,
		type: asString( profileMeta( meta, config, 'type', [ '_place_type' ] ) ) ?? asString( details.type ),
		address,
		addressComponents: {
			street: asString( components.street ) ?? asString( details.street ),
			city:
				asString( components.city ) ??
				cityMeta ??
				derivedCity ??
				asString( details.city ),
			state: asString( components.state ) ?? asString( meta._place_state ) ?? asString( details.state ),
			country: asString( components.country ) ?? asString( meta._place_country ) ?? asString( details.country ),
			postalCode:
				asString( components.postal_code ?? components.postalCode ) ??
				asString( meta._place_postal_code ) ??
				asString( details.postalCode ?? details.postal_code ),
		},
		coordinates,
		phone: asString( profileMeta( meta, config, 'phone', [ '_place_phone' ] ) ?? details.phone ?? details.et_phone ),
		email: asString( profileMeta( meta, config, 'email', [ '_place_email' ] ) ?? details.email ?? details.et_emailaddress ),
		website,
		rating,
		priceLevel: asInt( meta._place_price_level ?? details.priceLevel ),
		hours,
		timezone: asString( config.timezone ),
		amenities: asStringArray( meta._place_amenities ?? details.amenities ),
		gallery,
		featuredMedia: asInt( post.featured_media ) ?? null,
		socials,
		claim: {
			// No flag means claimable: a published listing is open to a claim
			// unless the source opts out. The bridge marks an approved claim in
			// its own `nvoos_claim_status` meta.
			claimable:
				details.claimable === undefined && details.et_claimable === undefined
					? true
					: asBool( details.claimable ?? details.et_claimable ),
			approved:
				asBool( details.claimApproved ?? details.et_claim_approve ) ||
				'claimed' === asString( meta.nvoos_claim_status ),
		},
		licence: {
			// The bridge writes plain meta keys; a migrated `_place_details` blob
			// carries camelCase variants, so both are read (meta wins).
			status: asString( meta.licence_status ?? details.licence_status ?? details.licenceStatus ) ?? '',
			number: asString( meta.licence_number ?? details.licence_number ?? details.licenceNumber ) ?? '',
			type: asString( meta.licence_type ?? details.licence_type ?? details.licenceType ) ?? '',
			state: asString( meta.licence_state ?? details.licence_state ?? details.licenceState ) ?? '',
			expiresAt: asString( meta.licence_expires_at ?? details.licence_expires_at ?? details.licenceExpiresAt ) ?? '',
			checkedAt: asString( meta.licence_checked_at ?? details.licence_checked_at ?? details.licenceCheckedAt ) ?? '',
			source: absoluteUrl( meta.licence_source ?? details.licence_source ?? details.licenceSource, origin ) ?? '',
		},
		details: {
			featured: asBool( details.featured ?? details.et_featured ?? details.et_paid ),
			views: Math.max( 0, asInt( details.views ?? details.view_count ?? meta.view_count ) ?? 0 ),
			reviewsCount,
			criteria,
			video: absoluteUrl( details.video ?? details.et_video, origin ),
			legacyId: asInt( details.legacyId ?? details.legacy_id ),
			hoursText: asString( details.hoursText ?? details.serve_time ),
			reviewDistribution: normalizeReviewDistribution(
				meta._place_review_distribution ?? details.reviewDistribution ?? details.ratingDistribution,
			),
			serveDays: asString( details.serveDays ?? details.serve_day ),
			bookingId: asString( meta._place_booking_hotel_id ?? details.bookingId ?? details.booking_hotel_id ),
			ubereatsId: asString( meta._place_ubereats_store_id ?? details.ubereatsId ?? details.ubereats_store_id ),
		},
		source: { origin, restBase: ctx.restBase, fetchedAt: null },
		inferred,
	};

	if ( ! coordinates && address ) {
		inferred.push( { field: 'coordinates', value: 'unknown', rule: 'no-coordinates' } );
	}
	if ( ! rating && reviewsCount === 0 ) {
		inferred.push( { field: 'rating', value: 'unrated', rule: 'no-rating' } );
	}
	return record;
}

/** Bump a facet bucket. */
function bump( map: Map< string, { label: string; count: number } >, value: string, label?: string ): void {
	if ( ! value ) return;
	const current = map.get( value );
	if ( current ) {
		current.count += 1;
	} else {
		map.set( value, { label: label ?? value, count: 1 } );
	}
}

/** Convert a bucket map into a sorted facet list (count desc, then label). */
function toFacets( map: Map< string, { label: string; count: number } > ): PlacesFacetEntry[] {
	return [ ...map.entries() ]
		.map( ( [ value, entry ] ) => ( { value, label: entry.label, count: entry.count } ) )
		.sort( ( a, b ) => b.count - a.count || a.label.localeCompare( b.label ) );
}

/** The catalogue's global facet counts. */
export function buildPlaceFacets( records: PlacesRecord[] ): PlacesFacets {
	const category = new Map< string, { label: string; count: number } >();
	const location = new Map< string, { label: string; count: number } >();
	const tag = new Map< string, { label: string; count: number } >();
	const type = new Map< string, { label: string; count: number } >();

	for ( const record of records ) {
		for ( const term of record.categories ) bump( category, term.slug, term.name );
		for ( const term of record.locations ) bump( location, term.slug, term.name );
		for ( const term of record.tags ) bump( tag, term.slug, term.name );
		if ( record.type ) bump( type, record.type );
	}

	return {
		category: toFacets( category ),
		location: toFacets( location ),
		tag: toFacets( tag ),
		type: toFacets( type ),
	};
}

/** Lower-case haystack for free-text search. */
function searchText( record: PlacesRecord ): string {
	return [
		record.title,
		record.summary,
		record.descriptionText,
		record.address ?? '',
		record.phone ?? '',
		record.website ?? '',
		...record.categories.map( ( term ) => term.name ),
		...record.locations.map( ( term ) => term.name ),
		...record.tags.map( ( term ) => term.name ),
		...record.amenities,
	]
		.join( ' ' )
		.toLowerCase();
}

/** Sort a copy of the records. */
export function sortPlaces( records: PlacesRecord[], sort: PlacesFilter['sort'] = 'featured' ): PlacesRecord[] {
	const copy = [ ...records ];
	switch ( sort ) {
		case 'rating':
			return copy.sort( ( a, b ) => ( b.rating ?? 0 ) - ( a.rating ?? 0 ) || b.details.reviewsCount - a.details.reviewsCount || a.title.localeCompare( b.title ) );
		case 'latest':
			return copy.sort( ( a, b ) => String( b.date ?? '' ).localeCompare( String( a.date ?? '' ) ) || a.title.localeCompare( b.title ) );
		case 'name':
			return copy.sort( ( a, b ) => a.title.localeCompare( b.title ) );
		case 'featured':
		default:
			return copy.sort(
				( a, b ) =>
					Number( b.details.featured ) - Number( a.details.featured ) ||
					( b.rating ?? 0 ) - ( a.rating ?? 0 ) ||
					b.details.views - a.details.views ||
					a.title.localeCompare( b.title ),
			);
	}
}

/** Filter + sort. Every array is OR within itself, AND across fields. */
export function filterPlaces( records: PlacesRecord[], filter: PlacesFilter ): PlacesRecord[] {
	const q = ( filter.q ?? '' ).trim().toLowerCase();
	const category = new Set( filter.category ?? [] );
	const location = new Set( filter.location ?? [] );
	const tag = new Set( filter.tag ?? [] );
	const type = new Set( filter.type ?? [] );

	const matches = records.filter( ( record ) => {
		if ( q && ! searchText( record ).includes( q ) ) return false;
		if ( category.size > 0 && ! record.categories.some( ( term ) => category.has( term.slug ) ) ) return false;
		if ( location.size > 0 && ! record.locations.some( ( term ) => location.has( term.slug ) ) ) return false;
		if ( tag.size > 0 && ! record.tags.some( ( term ) => tag.has( term.slug ) ) ) return false;
		if ( type.size > 0 && ( ! record.type || ! type.has( record.type ) ) ) return false;
		if ( filter.featuredOnly && ! record.details.featured ) return false;
		if ( typeof filter.minRating === 'number' && ( record.rating ?? 0 ) < filter.minRating ) return false;
		return true;
	} );

	return sortPlaces( matches, filter.sort );
}

/** The landing pages a catalogue should emit — one per non-empty facet. */
export const PLACES_DEFAULT_MIN_LANDING_COUNT = 5;

export function placeLandings( records: PlacesRecord[], config: ForgePlaces = {} ): PlacesLanding[] {
	const baseCategory = normalizeBasePath( config.categoryBasePath, PLACES_DEFAULTS.categoryBasePath );
	const baseLocation = normalizeBasePath( config.locationBasePath, PLACES_DEFAULTS.locationBasePath );
	const requestedFloor = Number( config.minLandingCount );
	const floor =
		Number.isFinite( requestedFloor ) && requestedFloor >= 0
			? Math.floor( requestedFloor )
			: PLACES_DEFAULT_MIN_LANDING_COUNT;
	const facets = buildPlaceFacets( records );
	const out: PlacesLanding[] = [];
	for ( const entry of facets.category ) {
		out.push( {
			kind: 'category',
			slug: entry.value,
			label: entry.label,
			path: baseCategory + '/' + entry.value + '/',
			count: entry.count,
			indexable: entry.count >= floor,
		} );
	}
	if ( ! config.hideLocations ) {
		for ( const entry of facets.location ) {
			out.push( {
				kind: 'location',
				slug: entry.value,
				label: entry.label,
				path: baseLocation + '/' + entry.value + '/',
				count: entry.count,
				indexable: entry.count >= floor,
			} );
		}
	}
	return out;
}

/** A deterministic, human "Mon – Sun: 09:00 – 22:00" line. */
export function formatHoursLine( hours: PlacesHours[] ): string {
	const usable = hours.filter( ( entry ) => ! entry.closed && ( entry.open || entry.close ) );
	if ( usable.length === 0 ) return 'Hours to be confirmed';
	if ( usable.length === 7 && usable.every( ( entry ) => entry.open === usable[ 0 ].open && entry.close === usable[ 0 ].close ) ) {
		return 'Mon – Sun: ' + ( usable[ 0 ].open ?? '?' ) + ' – ' + ( usable[ 0 ].close ?? '?' );
	}
	return usable.map( ( entry ) => entry.day.slice( 0, 3 ) + ' ' + ( entry.open ?? '?' ) + '–' + ( entry.close ?? '?' ) ).join( ', ' );
}

/** The verdict the Open-now badge, detail status and catalogue filter share. */
export interface PlaceOpenState {
	state: 'open' | 'closed' | 'unknown';
	/** `HH:MM` when the active session ends; null when unknown or open 24 hours. */
	closesAt: string | null;
	/** `HH:MM` of the next opening when closed; null otherwise. */
	opensAt: string | null;
	/** Days from today for `opensAt` (0 = later today, 1 = tomorrow). */
	opensInDays: number | null;
}

const PLACES_UNKNOWN_OPEN: PlaceOpenState = {
	state: 'unknown',
	closesAt: null,
	opensAt: null,
	opensInDays: null,
};

/** `HH:MM` → minutes since midnight; `24:00` is allowed as a closing time. */
function clockMinutes( value: string | null ): number | null {
	if ( ! value ) return null;
	const match = /^(\d{1,2}):(\d{2})$/.exec( value.trim() );
	if ( ! match ) return null;
	const hours = Number( match[ 1 ] );
	const minutes = Number( match[ 2 ] );
	if ( ! Number.isInteger( hours ) || ! Number.isInteger( minutes ) ) return null;
	if ( hours > 24 || minutes > 59 || ( hours === 24 && minutes > 0 ) ) return null;
	return hours * 60 + minutes;
}

/** Minutes since midnight → `HH:MM`, wrapping past midnight. */
function clockLabel( minutes: number ): string {
	const wrapped = ( ( minutes % ( 24 * 60 ) ) + 24 * 60 ) % ( 24 * 60 );
	return String( Math.floor( wrapped / 60 ) ).padStart( 2, '0' ) + ':' + String( wrapped % 60 ).padStart( 2, '0' );
}

/** The wall clock in `timeZone`; null when the zone is not a valid IANA name. */
function localClock( date: Date, timeZone: string ): { day: number; minutes: number } | null {
	try {
		const format = new Intl.DateTimeFormat( 'en-US', {
			timeZone,
			weekday: 'short',
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
		} );
		const parts = format.formatToParts( date );
		const pick = ( type: string ) => parts.find( ( part ) => part.type === type )?.value ?? '';
		const weekday = pick( 'weekday' ).toLowerCase();
		const day = PLACES_DAY_ORDER.findIndex( ( entry ) => entry.slice( 0, 3 ).toLowerCase() === weekday );
		const hour = Number( pick( 'hour' ) );
		const minute = Number( pick( 'minute' ) );
		if ( day < 0 || ! Number.isFinite( hour ) || ! Number.isFinite( minute ) ) return null;
		// Some engines emit `24` for midnight even with h23; normalise it.
		return { day, minutes: ( hour % 24 ) * 60 + minute };
	} catch {
		return null;
	}
}

/** One day's usable window, with an overnight close pushed past midnight. */
function placeSession( entry: PlacesHours | null ): { opens: number; closes: number } | null {
	if ( ! entry || entry.closed ) return null;
	const opens = clockMinutes( entry.open );
	const closes = clockMinutes( entry.close );
	if ( opens === null || closes === null ) return null;
	if ( opens === closes ) {
		// `00:00 – 00:00` conventionally means 24 hours. Any other zero-length
		// window is unusable data, not something to guess around.
		return opens === 0 ? { opens: 0, closes: 24 * 60 } : null;
	}
	return closes < opens ? { opens, closes: closes + 24 * 60 } : { opens, closes };
}

/**
 * Decide whether a place is open at `date`, in the listing's own time zone.
 *
 * The profile must declare `timezone`; without one this is `unknown` rather
 * than the build machine's local clock. A day with no hours entry is `unknown`
 * too — absence of data is not a closing time.
 */
export function placeOpenState( hours: PlacesHours[], date: Date, timeZone?: string | null ): PlaceOpenState {
	const zone = ( timeZone ?? '' ).trim();
	if ( ! zone || hours.length === 0 ) return PLACES_UNKNOWN_OPEN;

	const now = localClock( date, zone );
	if ( ! now ) return PLACES_UNKNOWN_OPEN;

	const byDay = new Map< string, PlacesHours >();
	for ( const entry of hours ) byDay.set( entry.day.toLowerCase(), entry );
	const at = ( day: number ) =>
		byDay.get( PLACES_DAY_ORDER[ ( ( day % 7 ) + 7 ) % 7 ].toLowerCase() ) ?? null;

	const nextOpening = () => {
		for ( let offset = 0; offset < 7; offset += 1 ) {
			const range = placeSession( at( now.day + offset ) );
			if ( ! range ) continue;
			if ( offset === 0 && range.opens <= now.minutes ) continue;
			return { opensAt: clockLabel( range.opens ), opensInDays: offset };
		}
		return { opensAt: null, opensInDays: null };
	};

	// Sessions still running right now: yesterday's spill and today's window.
	// When both apply, the one that keeps the place open longest wins; a 24-hour
	// day has no closing time at all.
	let closesAt: number | null = null;
	const yesterday = placeSession( at( now.day - 1 ) );
	if ( yesterday && yesterday.closes > 24 * 60 && now.minutes + 24 * 60 < yesterday.closes ) {
		closesAt = yesterday.closes - 24 * 60;
	}

	const today = at( now.day );
	const session = placeSession( today );
	const todayCovers = Boolean(
		session && session.opens <= now.minutes && now.minutes < session.closes,
	);

	if ( todayCovers && session ) {
		// `00:00 – 23:59` and `00:00 – 00:00` are both "open all day".
		if ( session.opens === 0 && session.closes >= 24 * 60 - 1 ) {
			return { state: 'open', closesAt: null, opensAt: null, opensInDays: null };
		}
		closesAt = closesAt === null ? session.closes : Math.max( closesAt, session.closes );
	}

	if ( closesAt !== null ) {
		return { state: 'open', closesAt: clockLabel( closesAt ), opensAt: null, opensInDays: null };
	}

	// A missing day is missing data, not a closed day. An entry with unreadable
	// times is unknown too; only `closed: true` is a fact.
	if ( ! today || ( ! session && ! today.closed ) ) return PLACES_UNKNOWN_OPEN;

	return { state: 'closed', closesAt: null, ...nextOpening() };
}

/**
 * The one-line status the detail header shows.
 *
 * The client bundle in `scripts/place-open.js` keeps the same wording; change
 * both together. Unknown states render nothing — the caller hides the line.
 */
export function placeOpenSummary( state: PlaceOpenState ): string {
	if ( state.state === 'unknown' ) return '';
	if ( state.state === 'open' ) {
		return state.closesAt ? 'Open now · Closes ' + state.closesAt : 'Open now · Open 24 hours';
	}
	if ( ! state.opensAt ) return 'Closed now';
	const days = state.opensInDays ?? 0;
	if ( days === 0 ) return 'Closed · Opens ' + state.opensAt;
	if ( days === 1 ) return 'Closed · Opens tomorrow ' + state.opensAt;
	return 'Closed · Opens in ' + days + ' days ' + state.opensAt;
}

/**
 * Serialise the week for the client-side Open-now refresh.
 *
 * Seven comma-separated slots in `PLACES_DAY_ORDER`; each is `closed`,
 * `HH:MM-HH:MM`, or empty when the source had no usable times. The generated
 * places bundle parses this exact shape — change both together.
 */
export function encodePlaceHours( hours: PlacesHours[] ): string {
	const byDay = new Map< string, PlacesHours >();
	for ( const entry of hours ) byDay.set( entry.day.toLowerCase(), entry );
	return PLACES_DAY_ORDER.map( ( day ) => {
		const entry = byDay.get( day.toLowerCase() );
		if ( ! entry ) return '';
		if ( entry.closed ) return 'closed';
		if ( ! entry.open && ! entry.close ) return '';
		return ( entry.open ?? entry.close ) + '-' + ( entry.close ?? entry.open );
	} ).join( ',' );
}

/** One schema.org opening-hours node. */
export interface PlacesHoursSpecification {
	'@type': 'OpeningHoursSpecification';
	dayOfWeek: string[];
	/** `HH:MM`, `00:00` for a closed day. */
	opens: string;
	/** `HH:MM`, `00:00` for a closed day. */
	closes: string;
}

/**
 * Group the week into schema.org `openingHoursSpecification` nodes.
 *
 * Google's documented representation (2026-09): `dayOfWeek` is the schema
 * day URL, `opens`/`closes` are `hh:mm`, a day closed all day is
 * `00:00`/`00:00`, and 24 hours is `00:00`/`23:59`. Grouping days that share a
 * window keeps the graph small (one node instead of seven).
 *
 * A day with no times and not explicitly closed is UNKNOWN and is omitted
 * rather than rendered as a closed day.
 */
export function openingHoursSpecification( hours: PlacesHours[] ): PlacesHoursSpecification[] {
	const groups = new Map< string, { opens: string; closes: string; days: string[] } >();
	for ( const entry of hours ) {
		let opens: string;
		let closes: string;
		if ( entry.closed ) {
			opens = '00:00';
			closes = '00:00';
		} else if ( entry.open || entry.close ) {
			opens = entry.open ?? entry.close ?? '00:00';
			closes = entry.close ?? entry.open ?? '23:59';
		} else {
			continue;
		}
		const key = opens + '|' + closes;
		const group = groups.get( key ) ?? { opens, closes, days: [] };
		group.days.push( 'https://schema.org/' + entry.day );
		groups.set( key, group );
	}
	return [ ...groups.values() ].map( ( group ) => ( {
		'@type': 'OpeningHoursSpecification' as const,
		dayOfWeek: group.days,
		opens: group.opens,
		closes: group.closes,
	} ) );
}

/** `$` … `$$$$` for a 1–4 price level, or null. */
export function placePriceRange( level: number | null ): string | null {
	if ( level === null || ! Number.isFinite( level ) ) return null;
	const clamped = Math.max( 0, Math.min( 4, Math.round( level ) ) );
	return clamped === 0 ? null : '$'.repeat( clamped );
}

/**
 * A qualitative rating band, the way travel directories display a score.
 *
 * Booking.com labels 9+/10 "Exceptional" and Tripadvisor ranks 5 "Excellent";
 * a numeric score alone makes a visitor compare decimals. The words are the
 * competitive part, so every card and detail page renders both.
 *
 * `null` stays null — an unrated listing is a real state, not a 0.
 */
export function placeRatingLabel( rating: number | null ): string | null {
	if ( rating === null || ! Number.isFinite( rating ) || rating <= 0 ) return null;
	if ( rating >= 4.5 ) return 'Exceptional';
	if ( rating >= 4.0 ) return 'Excellent';
	if ( rating >= 3.5 ) return 'Very good';
	if ( rating >= 3.0 ) return 'Average';
	if ( rating >= 2.0 ) return 'Poor';
	return 'Terrible';
}

/** Build an OpenStreetMap embed URL (no API key, no third-party script). */
export function osmEmbedUrl( coordinates: PlacesCoordinates, zoom = 15 ): string {
	const delta = 0.012;
	const left = ( coordinates.lng - delta ).toFixed( 5 );
	const right = ( coordinates.lng + delta ).toFixed( 5 );
	const top = ( coordinates.lat + delta / 2 ).toFixed( 5 );
	const bottom = ( coordinates.lat - delta / 2 ).toFixed( 5 );
	return (
		'https://www.openstreetmap.org/export/embed.html?bbox=' +
		encodeURIComponent( left + ',' + bottom + ',' + right + ',' + top ) +
		'&layer=mapnik&marker=' +
		encodeURIComponent( coordinates.lat + ',' + coordinates.lng ) +
		'#map=' + zoom + '/' + coordinates.lat + '/' + coordinates.lng
	);
}

/** Google Maps directions link — works without an API key. */
export function googleMapsUrl( coordinates: PlacesCoordinates | null, query: string ): string {
	if ( coordinates ) {
		return 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent( coordinates.lat + ',' + coordinates.lng );
	}
	return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent( query );
}

/**
 * The `ItemList` node for a catalogue surface.
 *
 * Google truncates a list carousel beyond ~50 items anyway, so the node names
 * the real `numberOfItems` and samples the first `limit`. The full catalogue
 * stays available in `/places-index.json`.
 */
export function placeItemListLd(
	records: PlacesRecord[],
	options: { name: string; site: string | URL; config?: ForgePlaces; limit?: number },
): Record< string, unknown > {
	const limit = options.limit ?? 50;
	const site = String( options.site );
	return {
		'@type': 'ItemList',
		name: options.name,
		numberOfItems: records.length,
		itemListElement: records.slice( 0, limit ).map( ( record, index ) => ( {
			'@type': 'ListItem',
			position: index + 1,
			item: {
				'@type': placeSchemaType( record.categories[ 0 ]?.slug ?? '', record.type, options.config ),
				name: record.title,
				url: new URL( record.url, site ).toString(),
			},
		} ) ),
	};
}

// ---------------------------------------------------------------------------
// Partner deep links (Tripadvisor / Booking.com / Uber Eats)
//
// A static build renders LINKS only. Tripadvisor's terms require every
// display of its content to be non-indexable and cached for at most 24 hours;
// a build-time HTML page can satisfy neither, so the directory links out
// instead of embedding. Booking.com and Uber Eats expose no consumer content
// API to a directory; an affiliate deep link is their supported surface.
// ---------------------------------------------------------------------------

/** Append query params to a URL, preserving the ones it already carries. */
function withQuery( value: string, params: Record< string, string > ): string {
	const entries = Object.entries( params ).filter( ( [ , entry ] ) => Boolean( entry ) );
	if ( entries.length === 0 ) return value;
	try {
		const url = new URL( value );
		for ( const [ key, entry ] of entries ) url.searchParams.set( key, entry );
		return url.toString();
	} catch {
		return value;
	}
}

/**
 * Whether a configured tracking URL is an absolute http(s) URL.
 *
 * Publishing must never replace a working partner destination with a dead
 * link, so a malformed tracking value is ignored rather than used.
 */
function isAbsoluteHttpUrl( value: string ): boolean {
	try {
		const url = new URL( value );
		return ( url.protocol === 'http:' || url.protocol === 'https:' ) && Boolean( url.hostname );
	} catch {
		return false;
	}
}

/**
 * Build a Booking.com affiliate deep link.
 *
 * Mirrors `WP_MCP_AI_Place_Provider_Booking::deep_link()`: a numeric id alone
 * has no country/slug, so it becomes a search URL; a property URL keeps its
 * path and gains `aid`, `label`, `selected_currency` and `lang`.
 */
export function bookingDeepLink( urlOrId: unknown, config: ForgePlaces = {}, label = '' ): string {
	const value = asString( urlOrId );
	if ( ! value ) return '';
	const numeric = /^\d{3,}$/.test( value );
	const url = numeric
		? 'https://www.booking.com/searchresults.html?ss=' + encodeURIComponent( value )
		: absoluteUrl( value, 'https://www.booking.com' );
	if ( ! url ) return '';

	const cfg = config.providers?.booking ?? {};
	const params: Record< string, string > = {};
	if ( cfg.affiliateId ) params.aid = cfg.affiliateId;
	if ( label ) params.label = cfg.label ? cfg.label + '-' + label : label;
	if ( cfg.currency && /^[A-Za-z]{3}$/.test( cfg.currency ) ) params.selected_currency = cfg.currency.toUpperCase();
	if ( cfg.language && /^[a-z]{2}(?:-[a-z]{2})?$/i.test( cfg.language ) ) params.lang = cfg.language;
	return withQuery( url, params );
}

/**
 * Build an Uber Eats store deep link.
 *
 * Mirrors `WP_MCP_AI_Place_Provider_Ubereats::deep_link()` (web form). The app
 * scheme (`ubereats://store/browse?client_id=eats&storeUUID=…`) is intentionally
 * not emitted: a directory's canonical link must work in a browser, and an app
 * scheme in an `<a href>` is a dead end on desktop.
 */
export function ubereatsDeepLink( urlOrId: unknown, config: ForgePlaces = {} ): string {
	const value = asString( urlOrId );
	if ( ! value ) return '';
	const isId = /^[0-9a-f-]{16,}$/i.test( value ) || /^\d{4,}$/.test( value );
	const url = isId
		? 'https://www.ubereats.com/store/' + encodeURIComponent( value )
		: absoluteUrl( value, 'https://www.ubereats.com' );
	if ( ! url ) return '';

	const cfg = config.providers?.ubereats ?? {};
	const configuredTracking = asString( cfg.trackingUrl );
	const trackingUrl = configuredTracking && isAbsoluteHttpUrl( configuredTracking ) ? configuredTracking : '';
	if ( trackingUrl ) {
		// A network deeplink owns attribution: the destination travels in `u`,
		// and no guessed parameter is added on top.
		return withQuery( trackingUrl, { u: url } );
	}
	if ( cfg.affiliateId && cfg.affiliateParam && /^[a-z0-9_]+$/i.test( cfg.affiliateParam ) ) {
		return withQuery( url, { [ cfg.affiliateParam ]: cfg.affiliateId } );
	}
	return url;
}

/**
 * Every outbound partner link a place has, split into the three groups the UI
 * must render APART.
 *
 * Tripadvisor's display requirements forbid showing its marks or content "in
 * conjunction with" a non-Tripadvisor booking function. Grouping the links here
 * — rather than at each call site — makes that a property of the data, not a
 * rule every template has to remember.
 */
export function buildProviderLinks( record: PlacesRecord, config: ForgePlaces = {} ): PlacesProviderGroups {
	const groups: PlacesProviderGroups = { reviews: [], booking: [], ordering: [] };

	const tripadvisor = record.socials.tripadvisor;
	if ( tripadvisor ) {
		const partnerId = asString( config.providers?.tripadvisor?.partnerId );
		const configuredTracking = asString( config.providers?.tripadvisor?.trackingUrl );
		const trackingUrl = configuredTracking && isAbsoluteHttpUrl( configuredTracking ) ? configuredTracking : '';
		const monetised = Boolean( partnerId || trackingUrl );
		groups.reviews.push( {
			provider: 'tripadvisor',
			label: 'Read reviews on Tripadvisor',
			url: trackingUrl
				? withQuery( trackingUrl, { u: tripadvisor } )
				: partnerId
					? withQuery( tripadvisor, { m: partnerId } )
					: tripadvisor,
			kind: 'reviews',
			// Attribution is required. A partner id or network deeplink makes the
			// link monetised, which obliges `sponsored` + a disclosure; a plain
			// attribution link stays editorial.
			rel: monetised ? 'sponsored nofollow noopener' : 'noopener',
			disclosure: monetised ? 'We may earn a commission when you book through Tripadvisor after following this link.' : null,
		} );
	}

	const booking = bookingDeepLink( record.socials.booking ?? record.details.bookingId, config, record.slug );
	if ( booking ) {
		// Only an affiliate id makes this link monetised. A plain property URL
		// (the normal state before the programme approves the site) must not
		// claim a commission it cannot earn.
		const bookingMonetised = Boolean( asString( config.providers?.booking?.affiliateId ) );
		groups.booking.push( {
			provider: 'booking',
			label: 'Check availability on Booking.com',
			url: booking,
			kind: 'booking',
			rel: bookingMonetised ? 'sponsored nofollow noopener' : 'nofollow noopener',
			disclosure: bookingMonetised ? 'We may earn a commission from bookings made through this link.' : null,
		} );
	}

	const ubereats = ubereatsDeepLink( record.socials.ubereats ?? record.details.ubereatsId, config );
	if ( ubereats ) {
		const uberCfg = config.providers?.ubereats ?? {};
		const configuredTracking = asString( uberCfg.trackingUrl );
		// A bare id/param pair is analytics-only — the network does not attribute
		// it as a commissionable click — so only a network deeplink is monetised.
		const monetised = Boolean( configuredTracking && isAbsoluteHttpUrl( configuredTracking ) );
		groups.ordering.push( {
			provider: 'ubereats',
			label: 'Order on Uber Eats',
			url: ubereats,
			kind: 'ordering',
			rel: monetised ? 'sponsored nofollow noopener' : 'nofollow noopener',
			disclosure: monetised ? 'We may earn a commission from orders placed through this link.' : null,
		} );
	}

	return groups;
}

/** Whether any group carries a link (so a page can skip the whole band). */
export function hasProviderLinks( groups: PlacesProviderGroups ): boolean {
	return groups.reviews.length + groups.booking.length + groups.ordering.length > 0;
}
