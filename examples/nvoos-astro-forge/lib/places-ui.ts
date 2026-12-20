// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Places catalogue's generated front-end (the ECA sibling).
 *
 * Everything here is a pure function of the site profile: a list of
 * `{ path, content }` pairs the scaffold writes and then forgets. The generated
 * code is plain Astro + one tiny inline script — no framework, no runtime
 * dependency — and it reads the site's own `--forge-*` design tokens so a
 * directory looks like the site it belongs to.
 *
 * Decisions worth keeping:
 *
 *   LANDINGS OVER QUERY URLS   /what-to-do/<category>/ and /where-to-go/<location>/
 *                             are real pages with real counts. They are the
 *                             crawlable hub layer; a faceted query string is
 *                             never emitted, so there is nothing to noindex.
 *   PROGRESSIVE ENHANCEMENT   Every place renders server-side. The inline script
 *                             only HIDES cards for a typed query, so a no-JS
 *                             visitor still gets the whole catalogue.
 *   ONE CARD, MANY PAGES      Card, Catalogue and Facts are shared by the index,
 *                             the landings and the related rail.
 *   PARTNER LINKS ARE LINKS   Tripadvisor reviews and Booking/Uber Eats CTAs are
 *                             separate groups with separate `rel` and disclosure.
 *                             A static build never embeds partner content.
 *   ONE JSON-LD GRAPH         A single `@graph` with the most specific
 *                             LocalBusiness subtype + BreadcrumbList. The legacy
 *                             theme's inline microdata is not reproduced.
 */

import type { SiteProfile } from './types.ts';
import { PLACES_DEFAULTS, PLACES_DAY_ORDER, normalizeBasePath } from './places.ts';
import { placesCollection } from './places-scaffold.ts';

export interface ForgeFile {
	path: string;
	content: string;
}

/** Records per catalogue page. */
const PER_PAGE = 24;

/** The resolved paths a Places site renders. */
interface PlacesPaths {
	slug: string;
	base: string;
	categoryBase: string;
	locationBase: string;
	siteName: string;
	hideLocations: boolean;
	featuredCount: number;
}

function resolvePaths( profile: SiteProfile ): PlacesPaths {
	const places = profile.places ?? {};
	return {
		slug: placesCollection( profile ).slug,
		base: normalizeBasePath( places.basePath, PLACES_DEFAULTS.basePath ),
		categoryBase: normalizeBasePath( places.categoryBasePath, PLACES_DEFAULTS.categoryBasePath ),
		locationBase: normalizeBasePath( places.locationBasePath, PLACES_DEFAULTS.locationBasePath ),
		siteName: places.siteName ?? profile.name ?? 'Directory',
		hideLocations: places.hideLocations === true,
		featuredCount: places.featuredCount ?? PLACES_DEFAULTS.featuredCount,
	};
}

/** Render the whole Places front-end, ready to write. */
export function placesRouteFiles( profile: SiteProfile, options: { claims?: boolean } = {} ): ForgeFile[] {
	const paths = resolvePaths( profile );
	const claims = options.claims === true;
	const files: ForgeFile[] = [
		{ path: 'src/lib/places-site.ts', content: siteLib( paths.slug ) },
		{ path: 'src/lib/cache-keys.ts', content: placesCacheKeysLib() },
		{ path: 'src/styles/places.css', content: PLACES_CSS },
		{ path: 'src/scripts/place-open.js', content: openStateClient() },
		{ path: 'src/components/places/Rating.astro', content: ratingComponent() },
		{ path: 'src/components/places/LicenceLine.astro', content: licenceLine() },
		{ path: 'src/components/places/PlaceCard.astro', content: placeCard() },
		{ path: 'src/components/places/PlaceFacts.astro', content: placeFacts() },
		{ path: 'src/components/places/Gallery.astro', content: gallery() },
		{ path: 'src/components/places/MapEmbed.astro', content: mapEmbed() },
		{ path: 'src/components/places/PlaceAvailability.astro', content: placeAvailability() },
		{ path: 'src/components/places/PlaceMap.astro', content: placeMap() },
		{ path: 'src/components/places/PlaceReviews.astro', content: placeReviews() },
		{ path: 'src/components/places/ProviderLinks.astro', content: providerLinks() },
		{ path: 'src/components/places/Breadcrumbs.astro', content: breadcrumbs() },
		{ path: 'src/components/places/Catalogue.astro', content: catalogue() },
		{ path: 'src/pages/index.astro', content: homePage( paths ) },
		{ path: 'src/pages/places/index.astro', content: catalogueIndex( paths ) },
		{ path: 'src/pages/places/page/[...page].astro', content: cataloguePage( paths ) },
		{ path: 'src/pages/places/[...slug].astro', content: placeDetail( paths, claims ) },
		{ path: 'src/pages/what-to-do/[category].astro', content: categoryLanding( paths ) },
		{ path: 'src/pages/places-index.json.ts', content: indexEndpoint( paths ) },
		{ path: 'src/pages/sitemap-places.xml.ts', content: placesSitemap() },
		{ path: 'src/pages/robots.txt.ts', content: robotsOverride() },
	];

	if ( ! paths.hideLocations ) {
		files.push( { path: 'src/pages/where-to-go/[location].astro', content: locationLanding( paths ) } );
	}

	// Every Places page is static-by-nature, so every one of them is prerendered.
	// Under `output: 'server'` a route without `prerender` is rendered on demand,
	// writes no HTML into dist/client, and the artifact never owns the URL — the
	// same failure the ECA preset shipped and fixed (2026-11-30).
	return files.map( ( file ) =>
		file.path.endsWith( '.astro' ) ? { ...file, content: withPrerender( file.content ) } : file,
	);
}

/**
 * Add `export const prerender = true;` to a generated Astro page's frontmatter.
 *
 * Idempotent. Duplicated from `eca-ui.ts` deliberately: these generators are
 * standalone modules with no shared helper, and a shared import would couple
 * two presets that must be free to diverge.
 */
export function withPrerender( source: string ): string {
	const lines = source.split( '\n' );
	const fence = lines.findIndex( ( line ) => line.trim() === '---' );
	if ( fence === -1 ) return source;
	const close = lines.findIndex( ( line, index ) => index > fence && line.trim() === '---' );
	if ( close === -1 ) return source;
	if ( lines.slice( 0, close ).some( ( line ) => line.trim().startsWith( 'export const prerender' ) ) ) return source;
	lines.splice( fence + 1, 0, 'export const prerender = true;' );
	return lines.join( '\n' );
}

// ---------------------------------------------------------------------------
// Build-time data layer
// ---------------------------------------------------------------------------

function siteLib( slug: string ): string {
	return `// ---------------------------------------------------------------------------
// places-site.ts — the build-time catalogue.
//
// Normalises once per build and caches: every page, landing and related rail
// reads the same array, so 10,000 places cost one pass, not one per route.
// ---------------------------------------------------------------------------

import { getCollection } from 'astro:content';

import { sanitizeHtml } from '../forge/sanitize.ts';
import {
	buildPlaceFacets,
	buildProviderLinks,
	filterPlaces,
	normalizePlace,
	placeLandings,
	sortPlaces,
} from '../forge/places.ts';
import type {
	PlacesFacets,
	PlacesFilter,
	PlacesLanding,
	PlacesProviderGroups,
	PlacesRecord,
	RawPlacePost,
} from '../forge/places.ts';
import { placesConfig, placesRestBase, placesSourceOrigin, placesTerms } from './places.generated.ts';

type CollectionKey = Parameters< typeof getCollection >[ 0 ];

/** Records per catalogue page. */
export const PLACES_PER_PAGE = ${ PER_PAGE };

let cache: Promise< PlacesRecord[] > | null = null;

/** A REST body may arrive as an object with a rendered key, or a bare string. */
function rawHtml( content: unknown ): string {
	if ( typeof content === 'string' ) return content;
	if ( content && typeof content === 'object' && 'rendered' in content ) {
		return String( ( content as { rendered?: unknown } ).rendered ?? '' );
	}
	return '';
}

function numberList( value: unknown ): number[] {
	return Array.isArray( value ) ? value.map( Number ).filter( ( entry ) => Number.isFinite( entry ) ) : [];
}

/** Every published place, normalised and in featured order. */
export function loadPlaces(): Promise< PlacesRecord[] > {
	if ( ! cache ) {
		cache = ( async () => {
			const [ terms, entries ] = await Promise.all( [
				placesTerms(),
				// The generated collection union does not include the profile's own
				// collection name, so the lookup narrows to 'never' — pin the shape
				// the loader writes instead of casting at each use site.
				getCollection( ${ JSON.stringify( slug ) } as CollectionKey ) as Promise<
					Array< { id: string; data: Record< string, unknown > } >
				>,
			] );
			const records = entries.map( ( entry ) => {
				const data = entry.data;
				// meta, the taxonomy ids and the raw body arrive only because the
				// collection declares them as passthrough — the loader projects a
				// fixed field set. Passthrough bypasses the loader's sanitiser, so
				// the body is sanitised again here.
				// The payload names the facet fields after the source's taxonomies,
				// not after the toolkit defaults, so resolve them from the profile.
				const facetField = ( role: 'type' | 'location' | 'tag', fallback: string ): unknown => {
					const name = placesConfig?.taxonomyFields?.[ role ] ?? fallback;
					return ( data as Record< string, unknown > )[ name ];
				};
				const post: RawPlacePost = {
					id: Number( data.id ),
					slug: String( data.slug ?? entry.id ),
					link: typeof data.link === 'string' ? data.link : undefined,
					// Dates drive the \"Newest\" sort and the \"Listing updated\" line. The
					// profile requests them; dropping them here made both silently
					// fall back to title order and an empty line.
					date: typeof data.date_gmt === 'string' ? data.date_gmt : undefined,
					date_gmt: typeof data.date_gmt === 'string' ? data.date_gmt : undefined,
					modified: typeof data.modified_gmt === 'string' ? data.modified_gmt : undefined,
					modified_gmt: typeof data.modified_gmt === 'string' ? data.modified_gmt : undefined,
					title: typeof data.title === 'string' ? data.title : '',
					content: { rendered: sanitizeHtml( rawHtml( data.content ), { internalOrigins: [ placesSourceOrigin ] } ) },
					excerpt: { rendered: rawHtml( data.excerpt ) },
					featured_media: Number( data.featured_media ) || 0,
					// The loader resolved the featured media id to a URL; use it when the
					// source has no gallery, so migrated listings keep their thumbnails.
					featuredImage: typeof data.featuredImage === 'string' ? data.featuredImage : undefined,
					meta: ( data.meta ?? {} ) as Record< string, unknown >,
					mcp_ai_place_type: numberList( facetField( 'type', 'mcp_ai_place_type' ) ),
					mcp_ai_place_location: numberList( facetField( 'location', 'mcp_ai_place_location' ) ),
					mcp_ai_place_tag: numberList( facetField( 'tag', 'mcp_ai_place_tag' ) ),
				};
				return normalizePlace( post, {
					origin: placesSourceOrigin,
					// Relative URLs: the card link is site-local, and the canonical is
					// built from Astro.site on the page that renders it.
					publicOrigin: '',
					restBase: placesRestBase,
					config: placesConfig,
					terms,
				} );
			} );

			// A build without an Application Password gets the public REST payload,
			// where the place facts live in protected meta: address, coordinates,
			// hours and rating all come back empty. Say so once rather than shipping
			// a directory that silently lost its facts.
			const withoutMeta = records.filter(
				( record ) => ! record.address && ! record.coordinates && record.hours.length === 0,
			).length;
			if ( withoutMeta > 0 ) {
				console.warn(
					'[places] ' + withoutMeta + ' place(s) loaded without protected meta (address/coordinates/hours) — set WP_APPLICATION_USER and WP_APPLICATION_PASSWORD for the full facts.',
				);
			}

			return sortPlaces( records, 'featured' );
		} )();
	}
	return cache;
}

/** The whole catalogue plus its global facet counts. */
export async function catalogue(): Promise< { records: PlacesRecord[]; facets: PlacesFacets } > {
	const records = await loadPlaces();
	return { records, facets: buildPlaceFacets( records ) };
}

/** A filtered slice for one landing page. */
export async function placesFor(
	filter: PlacesFilter,
): Promise< { records: PlacesRecord[]; facets: PlacesFacets; all: PlacesRecord[] } > {
	const { records, facets } = await catalogue();
	return { records: filterPlaces( records, filter ), facets, all: records };
}

/** The category and location landings this build should publish. */
export async function landings(): Promise< PlacesLanding[] > {
	return placeLandings( await loadPlaces(), placesConfig );
}

/** Outbound partner links, split so commercial CTAs stay away from Tripadvisor. */
export function providersFor( record: PlacesRecord ): PlacesProviderGroups {
	return buildProviderLinks( record, placesConfig );
}

/** Places that share a category, then a location, then anything. */
export function relatedTo( record: PlacesRecord, all: PlacesRecord[], limit = 3 ): PlacesRecord[] {
	const candidates = all.filter( ( other ) => other.slug !== record.slug );
	const sameCategory = candidates.filter( ( other ) =>
		record.categories.some( ( term ) => other.categories.some( ( entry ) => entry.slug === term.slug ) ),
	);
	const sameLocation = candidates.filter( ( other ) =>
		record.locations.some( ( term ) => other.locations.some( ( entry ) => entry.slug === term.slug ) ),
	);
	const seen = new Set< string >();
	const out: PlacesRecord[] = [];
	for ( const pool of [ sameCategory, sameLocation, candidates ] ) {
		for ( const entry of pool ) {
			if ( out.length >= limit ) return out;
			if ( seen.has( entry.slug ) ) continue;
			seen.add( entry.slug );
			out.push( entry );
		}
	}
	return out;
}
`;
}

// ---------------------------------------------------------------------------
// Components
// ---------------------------------------------------------------------------

function ratingComponent(): string {
	return `---
/**
 * A star rating with an explicit unknown state.
 *
 * The value is rendered as a number AND an aria-label; the stars are decorative.
 * A qualitative band ("Exceptional", "Very good") rides beside the number —
 * that word is how Booking.com and Tripadvisor make a score scannable.
 * \`null\` is a real state — a directory has unrated listings, and rendering
 * zero stars for "no rating yet" is a lie.
 */
import { placeRatingLabel } from '../../forge/places.ts';

interface Props {
	value: number | null;
	count?: number;
}
const { value, count = 0 } = Astro.props;
const percent = value === null ? 0 : Math.max( 0, Math.min( 100, ( value / 5 ) * 100 ) );
const band = placeRatingLabel( value );
const label =
	value === null
		? 'Not yet rated'
		: value.toFixed( 1 ) +
		  ' out of 5' +
		  ( band ? ', ' + band : '' ) +
		  ( count > 0 ? ', from ' + count + ' reviews' : '' );
---
<span class:list={[ 'place-rating', value === null && 'place-rating--empty' ]} role="img" aria-label={label}>
	<span class="place-rating__stars" aria-hidden="true">
		<span class="place-rating__base">★★★★★</span>
		<span class="place-rating__fill" style={'width:' + percent + '%'}>★★★★★</span>
	</span>
	{value === null ? (
		<span class="place-rating__value">Not yet rated</span>
	) : (
		<>
			<span class="place-rating__value">{value.toFixed( 1 )}</span>
			{band && <span class="place-rating__label">{band}</span>}
			{count > 0 && <span class="place-rating__count">({count})</span>}
		</>
	)}
</span>
`;
}

function placeCard(): string {
	return `---
import Rating from './Rating.astro';
import type { PlacesRecord } from '../../forge/places.ts';
import { encodePlaceHours, placeOpenState, placePriceRange } from '../../forge/places.ts';

interface Props {
	record: PlacesRecord;
}
const { record } = Astro.props;
const image = record.gallery[ 0 ] ?? null;
const category = record.categories[ 0 ] ?? null;
const location = record.locations[ 0 ] ?? null;
const price = placePriceRange( record.priceLevel );
const amenities = record.amenities.slice( 0, 3 );
const open = placeOpenState( record.hours, new Date(), record.timezone );
const hoursSpec = encodePlaceHours( record.hours );
// The inline filter reads this attribute, so the haystack is built once here
// rather than parsed from the rendered DOM at query time.
const haystack = [
	record.title,
	record.summary,
	record.address ?? '',
	...record.amenities,
	...record.categories.map( ( term ) => term.name ),
	...record.locations.map( ( term ) => term.name ),
	...record.tags.map( ( term ) => term.name ),
]
	.join( ' ' )
	.toLowerCase();
---
<article
	class="place-card"
	data-place-card
	data-search={haystack}
	data-rating={record.rating === null ? '' : String( record.rating )}
	data-price={record.priceLevel === null ? '' : String( record.priceLevel )}
	data-featured={record.details.featured ? '1' : '0'}
	data-name={record.title.toLowerCase()}
	data-latest={record.date ?? ''}
	data-slug={record.slug}
	data-open={open.state}
	data-hours={hoursSpec}
	data-tz={record.timezone ?? ''}
>
	<a class="place-card__media" href={record.url} tabindex="-1" aria-hidden="true">
		{image ? (
			<img src={image} alt="" loading="lazy" decoding="async" width="640" height="420" />
		) : (
			<span class="place-card__empty" aria-hidden="true"></span>
		)}
		{( record.details.featured || record.claim.approved ) && (
			<span class="place-card__badges">
				{record.details.featured && <span class="place-card__badge">Featured</span>}
				{record.claim.approved && (
					<span class="place-card__badge place-card__badge--verified">Verified</span>
				)}
			</span>
		)}
	</a>
	<div class="place-card__body">
		{category && <p class="place-card__eyebrow">{category.name}</p>}
		<h3 class="place-card__title"><a href={record.url}>{record.title}</a></h3>
		{record.address && <p class="place-card__address">{record.address}</p>}
		{record.summary && <p class="place-card__summary">{record.summary}</p>}
		<div class="place-card__meta">
			<Rating value={record.rating} count={record.details.reviewsCount} />
			<span
				class="place-card__open"
				data-open-badge
				data-state={open.state}
				hidden={open.state === 'unknown'}
			>{open.state === 'open' ? 'Open now' : 'Closed'}</span>
			{price && <span class="place-card__price" aria-label={'Price level ' + price}>{price}</span>}
			{location && <span class="place-card__location">{location.name}</span>}
		</div>
		{amenities.length > 0 && (
			<ul class="place-card__amenities" aria-label="Features">
				{amenities.map( ( amenity ) => <li>{amenity}</li> )}
			</ul>
		)}
	</div>
</article>

<script>
	import '../../scripts/place-open.js';
</script>
`;
}

/**
 * The client-side Open-now refresh, emitted once as `src/scripts/place-open.js`
 * and imported by the card and detail components. Astro bundles a module import
 * once per page, so a 20-card grid ships the algorithm once, not 20 times.
 *
 * Keep the algorithm in step with `placeOpenState()` in `forge/places.ts`.
 */
function openStateClient(): string {
	return `// place-open.js — the places page's client behaviour.
// Refreshes Open-now badges in each listing's own time zone (the build-time
// state stays in the HTML as the no-JS fallback) and primes the Booking.com
// date fields so a page built at dawn is not stale by lunchtime.
(() => {
	const DAYS = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];

	const clock = ( value ) => {
		const match = /^(\\d{1,2}):(\\d{2})$/.exec( String( value || '' ) );
		if ( ! match ) return null;
		const hours = Number( match[ 1 ] );
		const minutes = Number( match[ 2 ] );
		if ( hours > 24 || minutes > 59 || ( hours === 24 && minutes > 0 ) ) return null;
		return hours * 60 + minutes;
	};

	const label = ( minutes ) => {
		const wrapped = ( ( minutes % 1440 ) + 1440 ) % 1440;
		return (
			String( Math.floor( wrapped / 60 ) ).padStart( 2, '0' ) +
			':' +
			String( wrapped % 60 ).padStart( 2, '0' )
		);
	};

	const parse = ( value ) =>
		String( value || '' )
			.split( ',' )
			.map( ( slot ) => {
				if ( slot === 'closed' ) return { closed: true };
				const bits = slot.split( '-' );
				if ( bits.length !== 2 ) return null;
				const opens = clock( bits[ 0 ] );
				const closes = clock( bits[ 1 ] );
				return opens === null || closes === null ? null : { opens: opens, closes: closes };
			} );

	const session = ( entry ) => {
		if ( ! entry || entry.closed ) return null;
		if ( entry.opens === entry.closes ) {
			return entry.opens === 0 ? { opens: 0, closes: 1440 } : null;
		}
		return entry.closes < entry.opens
			? { opens: entry.opens, closes: entry.closes + 1440 }
			: entry;
	};

	const localNow = ( zone ) => {
		try {
			const format = new Intl.DateTimeFormat( 'en-US', {
				timeZone: zone,
				weekday: 'short',
				hour: '2-digit',
				minute: '2-digit',
				hourCycle: 'h23',
			} );
			const parts = format.formatToParts( new Date() );
			const pick = ( type ) => {
				for ( let i = 0; i < parts.length; i += 1 ) {
					if ( parts[ i ].type === type ) return parts[ i ].value;
				}
				return '';
			};
			const day = DAYS.indexOf( pick( 'weekday' ).toLowerCase() );
			const hour = Number( pick( 'hour' ) ) % 24;
			const minute = Number( pick( 'minute' ) );
			if ( day < 0 || ! isFinite( hour ) || ! isFinite( minute ) ) return null;
			return { day: day, minutes: hour * 60 + minute };
		} catch ( error ) {
			return null;
		}
	};

	const stateFor = ( value, zone ) => {
		const slots = parse( value );
		const now = localNow( zone );
		const unknown = { state: 'unknown', closesAt: null, opensAt: null, opensInDays: null };
		if ( ! now || slots.length !== 7 ) return unknown;
		const at = ( day ) => slots[ ( ( day % 7 ) + 7 ) % 7 ];
		const nextOpening = () => {
			for ( let offset = 0; offset < 7; offset += 1 ) {
				const range = session( at( now.day + offset ) );
				if ( ! range ) continue;
				if ( offset === 0 && range.opens <= now.minutes ) continue;
				return { opensAt: label( range.opens ), opensInDays: offset };
			}
			return { opensAt: null, opensInDays: null };
		};
		let closesAt = null;
		const yesterday = session( at( now.day - 1 ) );
		if ( yesterday && yesterday.closes > 1440 && now.minutes + 1440 < yesterday.closes ) {
			closesAt = yesterday.closes - 1440;
		}
		const today = at( now.day );
		const range = session( today );
		if ( range && range.opens <= now.minutes && now.minutes < range.closes ) {
			if ( range.opens === 0 && range.closes >= 1439 ) {
				return { state: 'open', closesAt: null, opensAt: null, opensInDays: null };
			}
			closesAt = closesAt === null ? range.closes : Math.max( closesAt, range.closes );
		}
		if ( closesAt !== null ) {
			return { state: 'open', closesAt: label( closesAt ), opensAt: null, opensInDays: null };
		}
		if ( ! today || ( ! range && ! today.closed ) ) return unknown;
		const next = nextOpening();
		return { state: 'closed', closesAt: null, opensAt: next.opensAt, opensInDays: next.opensInDays };
	};

	const cards = document.querySelectorAll( '[data-place-card][data-hours]' );
	for ( let i = 0; i < cards.length; i += 1 ) {
		const card = cards[ i ];
		const next = stateFor( card.getAttribute( 'data-hours' ), card.getAttribute( 'data-tz' ) );
		card.setAttribute( 'data-open', next.state );
		const badge = card.querySelector( '[data-open-badge]' );
		if ( ! badge ) continue;
		badge.hidden = next.state === 'unknown';
		badge.setAttribute( 'data-state', next.state );
		badge.textContent = next.state === 'open' ? 'Open now' : 'Closed';
	}

	const statuses = document.querySelectorAll( '[data-place-open-status][data-hours]' );
	for ( let i = 0; i < statuses.length; i += 1 ) {
		const status = statuses[ i ];
		const next = stateFor( status.getAttribute( 'data-hours' ), status.getAttribute( 'data-tz' ) );
		status.hidden = next.state === 'unknown';
		status.setAttribute( 'data-state', next.state );
		if ( next.state === 'open' ) {
			status.textContent = next.closesAt
				? 'Open now · Closes ' + next.closesAt
				: 'Open now · Open 24 hours';
		} else if ( next.state === 'closed' ) {
			if ( ! next.opensAt ) {
				status.textContent = 'Closed now';
			} else {
				const days = next.opensInDays || 0;
				status.textContent =
					days === 0
						? 'Closed · Opens ' + next.opensAt
						: days === 1
							? 'Closed · Opens tomorrow ' + next.opensAt
							: 'Closed · Opens in ' + days + ' days ' + next.opensAt;
			}
		}
	}
	// Booking.com date fields: today is the earliest check-in, and the checkout
	// minimum follows the chosen check-in. Without this the native picker offers
	// past dates that Booking.com rejects.
	const checkin = document.querySelector( '[data-booking-checkin]' );
	const checkout = document.querySelector( '[data-booking-checkout]' );
	if ( checkin && checkout ) {
		const iso = ( date ) =>
			date.getFullYear() +
			'-' +
			String( date.getMonth() + 1 ).padStart( 2, '0' ) +
			'-' +
			String( date.getDate() ).padStart( 2, '0' );
		const addDays = ( year, month, day, days ) => new Date( year, month, day + days );

		const today = new Date();
		checkin.min = iso( today );
		checkout.min = iso( addDays( today.getFullYear(), today.getMonth(), today.getDate(), 1 ) );

		checkin.addEventListener( 'change', () => {
			if ( ! checkin.value ) return;
			const parts = checkin.value.split( '-' ).map( Number );
			if ( parts.length !== 3 || ! parts[ 0 ] || ! parts[ 1 ] || ! parts[ 2 ] ) return;
			checkout.min = iso( addDays( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ], 1 ) );
			if ( checkout.value && checkout.value < checkout.min ) checkout.value = '';
		} );
	}

	// Review form: the same bridge envelope as the site's contact forms, sent as
	// JSON so a reply never replaces the page. The native POST is the no-JS floor.
	const reviewForm = document.querySelector( 'form[data-place-review]' );
	if ( reviewForm ) {
		reviewForm.addEventListener( 'submit', async ( event ) => {
			if ( ! window.fetch ) return;
			event.preventDefault();
			const honeypot = reviewForm.elements.namedItem( 'honeypot' );
			if ( honeypot && String( honeypot.value || '' ).trim() !== '' ) return;
			const stamp = reviewForm.querySelector( '[data-place-review-timestamp]' );
			if ( stamp ) stamp.value = String( Date.now() );
			const fields = {};
			for ( let i = 0; i < reviewForm.elements.length; i += 1 ) {
				const element = reviewForm.elements[ i ];
				if (
					! element.name ||
					[ 'form', 'honeypot', 'timestamp', '_redirect' ].indexOf( element.name ) !== -1
				) {
					continue;
				}
				if ( ( element.type === 'checkbox' || element.type === 'radio' ) && ! element.checked ) continue;
				fields[ element.name ] = element.value;
			}
			const status = reviewForm.querySelector( '[data-place-review-status]' );
			if ( status ) {
				status.hidden = false;
				status.textContent = 'Sending…';
			}
			const formField = reviewForm.elements.namedItem( 'form' );
			try {
				const response = await fetch( reviewForm.action, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
					body: JSON.stringify( {
						form: formField ? formField.value : '',
						fields: fields,
						honeypot: '',
						timestamp: Date.now(),
						page: window.location.href,
					} ),
				} );
				const data = await response.json().catch( () => ( {} ) );
				if ( response.ok && data.ok ) {
					if ( status ) {
						status.textContent = data.message || 'Thank you — your review is awaiting moderation.';
					}
					const controls = reviewForm.querySelectorAll( 'input, textarea, select, button' );
					for ( let i = 0; i < controls.length; i += 1 ) {
						if ( controls[ i ].type === 'submit' ) controls[ i ].remove();
						else if ( controls[ i ] !== status ) controls[ i ].disabled = true;
					}
				} else if ( status ) {
					status.textContent = data.message || 'Something went wrong. Please try again.';
				}
			} catch ( error ) {
				if ( status ) status.textContent = 'Something went wrong. Please try again.';
			}
		} );
	}

	// A no-JS submission returns with ?form=ok|error; show the outcome if the
	// browser ran the native POST and then loaded this module on the way back.
	const reviewStatus = document.querySelector( '[data-place-review-status]' );
	if ( reviewStatus ) {
		const outcome = new URLSearchParams( window.location.search ).get( 'form' );
		if ( outcome === 'ok' || outcome === 'error' ) {
			reviewStatus.hidden = false;
			reviewStatus.textContent =
				outcome === 'ok'
					? 'Thank you — your review is awaiting moderation.'
					: 'Something went wrong. Please try again.';
		}
	}
})();
`;
}

function placeAvailability(): string {
	return `---
// A date/occupancy handoff to Booking.com for lodging records. A plain GET
// form: no partner API, no claimed live rates. The affiliate params already on
// the provider link ride along as hidden fields, so attribution is unchanged.
import type { PlacesProviderLink } from '../../forge/places.ts';

interface Props {
	booking: PlacesProviderLink;
	schemaType: string;
	title: string;
}
const { booking, schemaType, title } = Astro.props;

const search = (() => {
	if ( schemaType !== 'LodgingBusiness' ) return null;
	let source: URL | null = null;
	try {
		source = new URL( booking.url );
	} catch {
		source = null;
	}
	const params: Array< [ string, string ] > = [];
	for ( const key of [ 'aid', 'label', 'selected_currency', 'lang' ] ) {
		const value = source?.searchParams.get( key );
		if ( value ) params.push( [ key, value ] );
	}
	return {
		query: source?.searchParams.get( 'ss' ) ?? title,
		params,
		monetised: booking.rel.includes( 'sponsored' ),
	};
})();
---
{search && (
	<form
		class="place-availability"
		method="get"
		action="https://www.booking.com/searchresults.html"
		target="_blank"
		aria-labelledby="place-availability-title"
	>
		<input type="hidden" name="ss" value={search.query} />
		{search.params.map( ( [ name, value ] ) => (
			<input type="hidden" name={name} value={value} />
		) )}
		<p class="place-availability__title" id="place-availability-title">
			Check dates &amp; availability
		</p>
		<div class="place-availability__grid">
			<label>
				Check-in
				<input type="date" name="checkin" data-booking-checkin autocomplete="off" />
			</label>
			<label>
				Check-out
				<input type="date" name="checkout" data-booking-checkout autocomplete="off" />
			</label>
			<label>
				Adults
				<select name="group_adults">
					{[ 1, 2, 3, 4, 5, 6 ].map( ( n ) => (
						<option value={n} selected={n === 2}>{n}</option>
					) )}
				</select>
			</label>
			<label>
				Rooms
				<select name="no_rooms">
					{[ 1, 2, 3, 4 ].map( ( n ) => (
						<option value={n} selected={n === 1}>{n}</option>
					) )}
				</select>
			</label>
		</div>
		<button type="submit">Check availability</button>
		<p class="place-availability__note">
			Search opens on Booking.com in a new tab.
			{search.monetised ? ' We may earn a commission on bookings.' : ''}
		</p>
	</form>
)}
`;
}

function placeMap(): string {
	return `---
import type { PlacesRecord } from '../../forge/places.ts';
import { placeMapView } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';

interface Props {
	records: PlacesRecord[];
}
const { records } = Astro.props;
const map = placeMapView( records, {
	tileUrl: placesConfig.mapTileUrl,
	attribution: placesConfig.mapAttribution,
	attributionUrl: placesConfig.mapAttributionUrl,
} );
---
{map && (
	<details class="place-map">
		<summary>
			Map of these places <span class="place-map__count" data-place-map-count>({map.markers.length})</span>
		</summary>
		<figure class="place-map__figure">
			<div
				class="place-map__canvas"
				role="group"
				aria-label="Map of the places in this list"
				style={{ aspectRatio: map.width + ' / ' + map.height }}
			>
				{map.tiles.map( ( tile ) => (
					<img
						class="place-map__tile"
						src={tile.url}
						alt=""
						loading="lazy"
						decoding="async"
						width="256"
						height="256"
						style={{
							left: tile.left + '%',
							top: tile.top + '%',
							width: tile.width + '%',
							height: tile.height + '%',
						}}
					/>
				) )}
				{map.markers.map( ( marker ) => (
					<a
						class="place-map__marker"
						href={marker.record.url}
						aria-label={marker.record.title}
						title={marker.record.title}
						data-place-map-marker={marker.record.slug}
						style={{ left: marker.left + '%', top: marker.top + '%' }}
					>
						<span class="place-map__dot" aria-hidden="true"></span>
					</a>
				) )}
			</div>
			<figcaption class="place-map__caption">
				<a href={map.link} rel="noopener" target="_blank">Open in OpenStreetMap</a>
				{map.attribution && (
					<span>
						{' · '}
						{map.attributionUrl ? (
							<a href={map.attributionUrl} rel="noopener" target="_blank">{map.attribution}</a>
						) : (
							map.attribution
						)}
					</span>
				)}
			</figcaption>
		</figure>
	</details>
)}
`;
}

function placeReviews(): string {
	return `---
import type { PlacesRecord } from '../../forge/places.ts';
import { placeReviewBars } from '../../forge/places.ts';

interface Props {
	record: PlacesRecord;
	action?: string;
	formId?: string;
	policyUrl?: string;
	turnstileKey?: string;
	turnstileAction?: string;
}
const {
	record,
	action = '',
	formId = '',
	policyUrl = '',
	turnstileKey = '',
	turnstileAction = '',
} = Astro.props;
const bars = placeReviewBars( record.details.reviewDistribution );
const total = bars ? bars.reduce( ( sum, bar ) => sum + bar.count, 0 ) : 0;
---
{bars && (
	<section class="place-reviews" aria-labelledby="place-reviews-title">
		<h2 id="place-reviews-title">Rating breakdown</h2>
		<p class="place-reviews__summary">
			Based on {total} rated review{total === 1 ? '' : 's'}.
		</p>
		<ul class="place-reviews__list">
			{bars.map( ( bar ) => (
				<li
					class="place-reviews__row"
					aria-label={bar.stars + ' star: ' + bar.count + ' reviews (' + bar.percent + '%)'}
				>
					<span class="place-reviews__stars" aria-hidden="true">{bar.stars}★</span>
					<span class="place-reviews__track" aria-hidden="true">
						<span class="place-reviews__bar" style={{ width: bar.percent + '%' }}></span>
					</span>
					<span class="place-reviews__value" aria-hidden="true">{bar.count} · {bar.percent}%</span>
				</li>
			) )}
		</ul>
	</section>
)}

{action && formId && (
	<details class="place-review">
		<summary>Write a review</summary>
		<p class="place-review__intro">Reviews are moderated before publication.</p>
		<form class="place-review__form" method="post" action={action} data-place-review>
			<input type="hidden" name="form" value={formId} />
			<input type="hidden" name="place_id" value={String( record.id )} />
			<input type="hidden" name="place_slug" value={record.slug} />
			<input type="hidden" name="place_name" value={record.title} />
			<input
				type="hidden"
				name="honeypot"
				class="place-review__honeypot"
				value=""
				tabindex="-1"
				autocomplete="off"
				aria-hidden="true"
			/>
			<input type="hidden" name="timestamp" value="" data-place-review-timestamp />
			<input type="hidden" name="_redirect" value={record.url} />
			<label>
				Your rating
				<select name="rating" required>
					<option value="">Choose a rating…</option>
					<option value="5">5 — Excellent</option>
					<option value="4">4 — Very good</option>
					<option value="3">3 — Average</option>
					<option value="2">2 — Poor</option>
					<option value="1">1 — Terrible</option>
				</select>
			</label>
			<label>
				Name
				<input type="text" name="author_name" autocomplete="name" maxlength="120" required />
			</label>
			<label>
				Email (not published)
				<input type="email" name="author_email" autocomplete="email" maxlength="180" />
			</label>
			<label>
				Title
				<input type="text" name="title" maxlength="160" />
			</label>
			<label>
				Your review
				<textarea name="body" rows="5" minlength="20" maxlength="4000" required></textarea>
			</label>
			<label class="place-review__consent">
				<input type="checkbox" name="consent" value="yes" required />
				<span>
					I agree that this review may be published.
					{policyUrl && <a href={policyUrl}>Read the review policy</a>}
				</span>
			</label>
			{turnstileKey && (
				<>
					<div class="cf-turnstile" data-sitekey={turnstileKey} data-action={turnstileAction || undefined}></div>
					<script is:inline src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
				</>
			)}
			<button type="submit">Submit review</button>
			<p class="place-review__status" data-place-review-status role="status" aria-live="polite" hidden></p>
		</form>
	</details>
)}
`;
}

function placeFacts(): string {
	return `---
import type { PlacesRecord } from '../../forge/places.ts';
import { formatHoursLine, googleMapsUrl, placePriceRange } from '../../forge/places.ts';

interface Props {
	record: PlacesRecord;
}
const { record } = Astro.props;
const hoursLine = record.hours.length > 0 ? formatHoursLine( record.hours ) : record.details.hoursText;
const mapHref = googleMapsUrl(
	record.coordinates,
	[ record.title, record.address ].filter( Boolean ).join( ', ' ),
);
const price = placePriceRange( record.priceLevel );
const tel = record.phone ? record.phone.replace( /[^0-9+]/g, '' ) : null;
const host = (() => {
	if ( ! record.website ) return null;
	try {
		return new URL( record.website ).hostname.replace( /^www\\./, '' );
	} catch {
		return record.website;
	}
})();
const socials = [
	{ label: 'Facebook', url: record.socials.facebook },
	{ label: 'Instagram', url: record.socials.instagram },
	{ label: 'X', url: record.socials.twitter },
].filter( ( entry ) => Boolean( entry.url ) );
---
<dl class="place-facts">
	{record.address && (
		<div>
			<dt>Address</dt>
			<dd>
				{record.address}
				{' '}
				<a href={mapHref} rel="noopener" target="_blank">
					{record.coordinates ? 'Directions' : 'Find on the map'}
				</a>
			</dd>
		</div>
	)}
	{tel && (
		<div>
			<dt>Phone</dt>
			<dd><a href={'tel:' + tel}>{record.phone}</a></dd>
		</div>
	)}
	{record.website && (
		<div>
			<dt>Website</dt>
			<dd><a href={record.website} rel="nofollow noopener" target="_blank">{host}</a></dd>
		</div>
	)}
	{hoursLine && (
		<div>
			<dt>Hours</dt>
			<dd>{hoursLine}</dd>
		</div>
	)}
	{record.details.serveDays && ! hoursLine && (
		<div>
			<dt>Open</dt>
			<dd>{record.details.serveDays}</dd>
		</div>
	)}
	{price && (
		<div>
			<dt>Price</dt>
			<dd>{price}</dd>
		</div>
	)}
	{socials.length > 0 && (
		<div>
			<dt>Follow</dt>
			<dd class="place-facts__socials">
				{socials.map( ( entry ) => (
					<a href={entry.url as string} rel="noopener" target="_blank">{entry.label}</a>
				) )}
			</dd>
		</div>
	)}
</dl>

{record.hours.length > 1 && (
	<details class="place-hours">
		<summary>Opening hours</summary>
		<table>
			<thead>
				<tr><th scope="col">Day</th><th scope="col">Open</th></tr>
			</thead>
			<tbody>
				{record.hours.map( ( entry ) => (
					<tr>
						<th scope="row">{entry.day}</th>
						<td>
							{entry.closed
								? 'Closed'
								: ( entry.open ?? '?' ) + ' – ' + ( entry.close ?? '?' )}
						</td>
					</tr>
				) )}
			</tbody>
		</table>
	</details>
)}
`;
}

function gallery(): string {
	return `---
interface Props {
	images: string[];
	title: string;
	limit?: number;
}
const { images, title, limit = 6 } = Astro.props;
const shown = images.slice( 0, limit );
---
{shown.length > 0 && (
	<section class="place-gallery" aria-label={'Photographs of ' + title}>
		<ul>
			{shown.map( ( image, index ) => (
				<li>
					<figure>
						<img
							src={image}
							alt={title + ( shown.length > 1 ? ' — photograph ' + ( index + 1 ) : '' )}
							loading={index === 0 ? 'eager' : 'lazy'}
							decoding="async"
							width="800"
							height="600"
						/>
					</figure>
				</li>
			) )}
		</ul>
	</section>
)}
`;
}

function mapEmbed(): string {
	return `---
import type { PlacesCoordinates } from '../../forge/places.ts';
import { osmEmbedUrl } from '../../forge/places.ts';

interface Props {
	coordinates: PlacesCoordinates;
	title: string;
}
const { coordinates, title } = Astro.props;
// OpenStreetMap's embed needs NO API key and runs no third-party script beyond
// the iframe. The legacy theme shipped a keyed Google Maps JS bundle; a forged
// build must not depend on someone else's key.
const src = osmEmbedUrl( coordinates );
const large =
	'https://www.openstreetmap.org/?mlat=' +
	coordinates.lat +
	'&mlon=' +
	coordinates.lng +
	'#map=15/' +
	coordinates.lat +
	'/' +
	coordinates.lng;
---
<div class="place-map">
	<iframe
		src={src}
		title={'Map showing ' + title}
		loading="lazy"
		referrerpolicy="no-referrer-when-downgrade"
	></iframe>
	<p class="place-map__note">
		<a href={large} rel="noopener" target="_blank">Open a larger map</a>
	</p>
</div>
`;
}

function providerLinks(): string {
	return `---
import type { PlacesProviderGroups } from '../../forge/places.ts';

interface Props {
	groups: PlacesProviderGroups;
}
const { groups } = Astro.props;
// Tripadvisor's display terms forbid showing its marks or content "in
// conjunction with" a non-Tripadvisor booking function. The reviews group and
// the commercial groups are therefore SEPARATE sections, never one CTA row.
const commercial = [
	{ id: 'booking', title: 'Book a stay', links: groups.booking },
	{ id: 'ordering', title: 'Order food', links: groups.ordering },
].filter( ( section ) => section.links.length > 0 );
---
{groups.reviews.length > 0 && (
	<section class="place-providers place-providers--reviews" aria-labelledby="place-reviews-title">
		<h2 id="place-reviews-title">Reviews elsewhere</h2>
		<ul>
			{groups.reviews.map( ( link ) => (
				<li>
					<a href={link.url} rel={link.rel} target="_blank">{link.label}</a>
				</li>
			) )}
		</ul>
	</section>
)}
{commercial.map( ( section ) => (
	<section
		class="place-providers place-providers--commercial"
		aria-labelledby={'place-' + section.id + '-title'}
	>
		<h2 id={'place-' + section.id + '-title'}>{section.title}</h2>
		<ul>
			{section.links.map( ( link ) => (
				<li>
					<a class="place-providers__cta" href={link.url} rel={link.rel} target="_blank">
						{link.label}
					</a>
					{link.disclosure && <small>{link.disclosure}</small>}
				</li>
			) )}
		</ul>
	</section>
))}
`;
}

function breadcrumbs(): string {
	return `---
interface Crumb {
	label: string;
	href?: string;
}
interface Props {
	trail: Crumb[];
}
const { trail } = Astro.props;
---
<nav class="place-breadcrumbs" aria-label="Breadcrumb">
	<ol>
		{trail.map( ( crumb, index ) => (
			<li>
				{crumb.href && index < trail.length - 1 ? (
					<a href={crumb.href}>{crumb.label}</a>
				) : (
					<span aria-current="page">{crumb.label}</span>
				)}
			</li>
		) )}
	</ol>
</nav>
`;
}

function catalogue(): string {
	return `---
import Breadcrumbs from './Breadcrumbs.astro';
import PlaceCard from './PlaceCard.astro';
import PlaceMap from './PlaceMap.astro';
import type { PlacesFacets, PlacesRecord } from '../../forge/places.ts';
import { placePriceRange, placeRatingLabel } from '../../forge/places.ts';

interface Crumb {
	label: string;
	href?: string;
}
interface Props {
	title: string;
	intro?: string;
	records: PlacesRecord[];
	facets: PlacesFacets;
	total: number;
	basePath: string;
	categoryBasePath: string;
	locationBasePath: string;
	hideLocations?: boolean;
	activeCategory?: string;
	activeLocation?: string;
	page?: number;
	totalPages?: number;
	trail?: Crumb[];
}
const {
	title,
	intro,
	records,
	facets,
	total,
	basePath,
	categoryBasePath,
	locationBasePath,
	hideLocations = false,
	activeCategory,
	activeLocation,
	page = 1,
	totalPages = 1,
	trail = [],
} = Astro.props;

const pageHref = ( n: number ) => ( n <= 1 ? basePath + '/' : basePath + '/page/' + n + '/' );
// A window around the current page, plus the ends — never one link per page for
// a 10,000-record directory.
const pageNumbers = (() => {
	const set = new Set< number >( [ 1, totalPages ] );
	for ( let n = Math.max( 1, page - 2 ); n <= Math.min( totalPages, page + 2 ); n += 1 ) set.add( n );
	return [ ...set ].sort( ( a, b ) => a - b );
})();
const onLanding = Boolean( activeCategory || activeLocation );

// Filters only appear when the list actually carries the data to filter on;
// an empty price rail is worse than no price rail.
const hasRatings = records.some( ( record ) => record.rating !== null );
const hasPrices = records.some( ( record ) => record.priceLevel !== null );
// "Open now" only makes sense when the profile declares a time zone AND at
// least one record has structured hours. Otherwise every card is unknown.
const hasOpenHours = records.some( ( record ) => record.timezone !== null && record.hours.length > 0 );
const priceLevels = [
	...new Set(
		records
			.map( ( record ) => record.priceLevel )
			.filter( ( level ): level is number => level !== null ),
	),
].sort( ( a, b ) => a - b );
const ratingOptions = [ 4.5, 4, 3.5 ].map( ( value ) => ( {
	value,
	label: value.toFixed( 1 ) + '+ ' + ( placeRatingLabel( value ) ?? '' ),
} ) );
const resultsLabel =
	records.length +
	( records.length === 1 ? ' place' : ' places' ) +
	( total > records.length ? ' on this page' : ' in this view' );
---
<section class="place-shell place-catalogue" aria-labelledby="place-catalogue-title">
	{trail.length > 0 && <Breadcrumbs trail={trail} />}
	<header class="place-catalogue__head">
		<h1 id="place-catalogue-title">{title}</h1>
		{intro && <p class="place-catalogue__intro">{intro}</p>}
		<p class="place-catalogue__count">{total} place{total === 1 ? '' : 's'}</p>
	</header>

	<div class="place-catalogue__layout">
		<aside class="place-facets" aria-label="Browse places" data-pagefind-ignore>
			<form class="place-search" role="search" data-place-search>
				<label for="place-q">Search this list</label>
				<input
					id="place-q"
					type="search"
					name="q"
					placeholder="Name, area or amenity"
					autocomplete="off"
					data-place-search-input
				/>
				<p class="place-search__status" data-place-search-status></p>
			</form>

			{ ( hasRatings || hasPrices || hasOpenHours ) && (
				<form class="place-filters" data-place-tools data-place-filters aria-label="Refine this list">
					{hasRatings && (
						<fieldset>
							<legend>Rating</legend>
							<label>
								<input type="radio" name="place-rating" value="" checked data-place-rating /> Any rating
							</label>
							{ratingOptions.map( ( option ) => (
								<label>
									<input
										type="radio"
										name="place-rating"
										value={String( option.value )}
										data-place-rating
									/>{' '}
									{option.label}
								</label>
							) )}
						</fieldset>
					)}
					{hasPrices && (
						<fieldset>
							<legend>Price</legend>
							{priceLevels.map( ( level ) => (
								<label>
									<input type="checkbox" value={String( level )} data-place-price />{' '}
									{placePriceRange( level )}
								</label>
							) )}
						</fieldset>
					)}
					{hasOpenHours && (
						<fieldset>
							<legend>Availability</legend>
							<label>
								<input type="checkbox" value="open" data-place-open-filter /> Open now
							</label>
						</fieldset>
					)}
					<p class="place-filters__actions">
						<button type="button" data-place-clear>Clear filters</button>
					</p>
				</form>
			)}

			{facets.category.length > 0 && (
				<nav aria-labelledby="place-cat-title">
					<h2 id="place-cat-title">What to do</h2>
					<ul>
						<li>
							<a href={basePath + '/'} aria-current={! onLanding ? 'page' : undefined}>
								All places <span>{total}</span>
							</a>
						</li>
						{facets.category.map( ( entry ) => (
							<li>
								<a
									href={categoryBasePath + '/' + entry.value + '/'}
									aria-current={entry.value === activeCategory ? 'page' : undefined}
								>
									{entry.label} <span>{entry.count}</span>
								</a>
							</li>
						) )}
					</ul>
				</nav>
			)}

			{! hideLocations && facets.location.length > 0 && (
				<nav aria-labelledby="place-loc-title">
					<h2 id="place-loc-title">Where to go</h2>
					<ul>
						{facets.location.map( ( entry ) => (
							<li>
								<a
									href={locationBasePath + '/' + entry.value + '/'}
									aria-current={entry.value === activeLocation ? 'page' : undefined}
								>
									{entry.label} <span>{entry.count}</span>
								</a>
							</li>
						) )}
					</ul>
				</nav>
			)}

			{facets.tag.length > 0 && (
				<nav aria-labelledby="place-tag-title">
					<h2 id="place-tag-title">Features</h2>
					<ul>
						{facets.tag.slice( 0, 20 ).map( ( entry ) => (
							<li><span class="place-facets__tag">{entry.label}</span></li>
						) )}
					</ul>
				</nav>
			)}
		</aside>

		<div class="place-catalogue__body">
			<div class="place-toolbar" data-place-tools>
				<p
					class="place-toolbar__count"
					data-place-count
					data-place-label={resultsLabel}
					aria-live="polite"
				>{resultsLabel}</p>
				<label class="place-toolbar__sort">
					<span>Sort by</span>
					<select data-place-sort>
						<option value="featured">Featured</option>
						<option value="rating">Top rated</option>
						<option value="latest">Newest</option>
						<option value="name">Name (A–Z)</option>
						<option value="price">Price (low to high)</option>
					</select>
				</label>
			</div>
			<noscript><style>[data-place-tools]{display:none}</style></noscript>

			<PlaceMap records={records} />

			{records.length === 0 ? (
				<p class="place-empty">No places match this view yet.</p>
			) : (
				<ul class="place-grid" data-place-grid>
					{records.map( ( record ) => (
						<li><PlaceCard record={record} /></li>
					) )}
				</ul>
			)}
			<p class="place-search__empty" data-place-empty hidden>
				Nothing in this view matches those filters. Clear them to see all {records.length}.
			</p>

			{totalPages > 1 && (
				<nav class="place-pagination" aria-label="Catalogue pages">
					{page > 1 && <a href={pageHref( page - 1 )} rel="prev">Previous</a>}
					{pageNumbers.map( ( n, index ) => (
						<>
							{index > 0 && n - pageNumbers[ index - 1 ] > 1 && <span aria-hidden="true">…</span>}
							<a href={pageHref( n )} aria-current={n === page ? 'page' : undefined}>{n}</a>
						</>
					) )}
					{page < totalPages && <a href={pageHref( page + 1 )} rel="next">Next</a>}
				</nav>
			)}
		</div>
	</div>
</section>

<script is:inline>
	(() => {
		const form = document.querySelector( '[data-place-search]' );
		const sortSelect = document.querySelector( '[data-place-sort]' );
		const clear = document.querySelector( '[data-place-clear]' );
		const grid = document.querySelector( '[data-place-grid]' );
		const status = document.querySelector( '[data-place-search-status]' );
		const count = document.querySelector( '[data-place-count]' );
		const empty = document.querySelector( '[data-place-empty]' );
		const input = form ? form.querySelector( '[data-place-search-input]' ) : null;
		const openInput = document.querySelector( '[data-place-open-filter]' );
		if ( ! grid || ! input ) return;

		const entries = Array.prototype.slice
			.call( grid.querySelectorAll( '[data-place-card]' ) )
			.map( ( card ) => ( { card: card, cell: card.closest( 'li' ) || card } ) );
		if ( entries.length === 0 ) return;

		const ratingInputs = Array.prototype.slice.call( document.querySelectorAll( '[data-place-rating]' ) );
		const priceInputs = Array.prototype.slice.call( document.querySelectorAll( '[data-place-price]' ) );

		const number = ( card, name ) => {
			const value = Number( card.getAttribute( name ) || 0 );
			return Number.isFinite( value ) ? value : 0;
		};
		const text = ( card, name ) => String( card.getAttribute( name ) || '' );

		let collator = null;
		try {
			collator = new Intl.Collator( undefined, { sensitivity: 'base' } );
		} catch ( error ) {}
		const byName = ( a, b ) => {
			const left = text( a.card, 'data-name' );
			const right = text( b.card, 'data-name' );
			if ( collator ) return collator.compare( left, right );
			return left < right ? -1 : left > right ? 1 : 0;
		};

		const comparators = {
			featured: ( a, b ) =>
				number( b.card, 'data-featured' ) - number( a.card, 'data-featured' ) ||
				number( b.card, 'data-rating' ) - number( a.card, 'data-rating' ) ||
				byName( a, b ),
			rating: ( a, b ) =>
				number( b.card, 'data-rating' ) - number( a.card, 'data-rating' ) || byName( a, b ),
			latest: ( a, b ) => {
				const left = text( a.card, 'data-latest' );
				const right = text( b.card, 'data-latest' );
				if ( left === right ) return byName( a, b );
				if ( ! left ) return 1;
				if ( ! right ) return -1;
				return left < right ? 1 : -1;
			},
			name: byName,
			price: ( a, b ) =>
				( number( a.card, 'data-price' ) || 99 ) - ( number( b.card, 'data-price' ) || 99 ) ||
				number( b.card, 'data-rating' ) - number( a.card, 'data-rating' ) ||
				byName( a, b ),
		};

		const sortBy = ( mode ) => {
			const compare = comparators[ mode ] || comparators.featured;
			entries.sort( compare );
			entries.forEach( ( entry ) => grid.appendChild( entry.cell ) );
		};

		const activeRating = () => {
			const checked = ratingInputs.find( ( field ) => field.checked );
			return checked ? Number( checked.value || 0 ) : 0;
		};
		const activePrices = () =>
			priceInputs
				.filter( ( field ) => field.checked )
				.map( ( field ) => Number( field.value ) );
		const activeOpen = () => Boolean( openInput && openInput.checked );

		const apply = () => {
			const query = input.value.trim().toLowerCase();
			const rating = activeRating();
			const prices = activePrices();
			const openOnly = activeOpen();
			const filtering = Boolean( query ) || rating > 0 || prices.length > 0 || openOnly;
			let visible = 0;
			const visibleSlugs = {};

			entries.forEach( ( entry ) => {
				const card = entry.card;
				const haystack = text( card, 'data-search' );
				const cardRating = number( card, 'data-rating' );
				const cardPrice = number( card, 'data-price' );
				const matches =
					( ! query || haystack.indexOf( query ) !== -1 ) &&
					( ! rating || cardRating >= rating ) &&
					( prices.length === 0 || prices.indexOf( cardPrice ) !== -1 ) &&
					( ! openOnly || text( card, 'data-open' ) === 'open' );
				entry.cell.hidden = ! matches;
				if ( matches ) {
					visible += 1;
					visibleSlugs[ text( card, 'data-slug' ) ] = true;
				}
			} );

			// The map is a view of the same records; a marker for a filtered-out
			// card would contradict the list beside it.
			const markers = document.querySelectorAll( '[data-place-map-marker]' );
			let mapVisible = 0;
			for ( let i = 0; i < markers.length; i += 1 ) {
				const hidden = ! visibleSlugs[ text( markers[ i ], 'data-place-map-marker' ) ];
				markers[ i ].hidden = hidden;
				if ( ! hidden ) mapVisible += 1;
			}
			const mapCount = document.querySelector( '[data-place-map-count]' );
			if ( mapCount ) mapCount.textContent = '(' + mapVisible + ')';

			const message = filtering ? visible + ' of ' + entries.length + ' shown' : '';
			if ( status ) status.textContent = message;
			if ( count ) {
				count.textContent = filtering ? message : count.getAttribute( 'data-place-label' ) || '';
			}
			if ( empty ) empty.hidden = visible > 0;
		};

		// Facet state lives in the query string so a filtered view can be shared.
		// replaceState, never pushState: these pages are static, and every
		// facet combination must not become a crawlable URL.
		const sortValues = sortSelect
			? Array.prototype.map.call( sortSelect.options, ( option ) => option.value )
			: [];

		const readUrl = () => {
			let params;
			try {
				params = new URLSearchParams( window.location.search );
			} catch ( error ) {
				return;
			}
			const query = params.get( 'q' );
			if ( query ) input.value = query;
			const rating = Number( params.get( 'rating' ) || 0 );
			if ( rating > 0 && ratingInputs.length > 0 ) {
				let matched = null;
				ratingInputs.forEach( ( field ) => {
					if ( Number( field.value ) === rating ) matched = field;
				} );
				if ( matched ) matched.checked = true;
			}
			const rawPrices = String( params.get( 'price' ) || '' );
			const prices = rawPrices
				? rawPrices
						.split( ',' )
						.map( Number )
						.filter( ( value ) => Number.isFinite( value ) )
				: [];
			if ( prices.length > 0 ) {
				priceInputs.forEach( ( field ) => {
					field.checked = prices.indexOf( Number( field.value ) ) !== -1;
				} );
			}
			const sort = params.get( 'sort' ) || '';
			if ( sortSelect && sortValues.indexOf( sort ) !== -1 ) sortSelect.value = sort;
			const openOnly = params.get( 'open' );
			if ( openInput && ( openOnly === '1' || openOnly === 'true' ) ) openInput.checked = true;
		};

		let urlTimer = null;
		const writeUrl = () => {
			urlTimer = null;
			let url;
			try {
				url = new URL( window.location.href );
			} catch ( error ) {
				return;
			}
			const set = ( key, value ) => {
				if ( value ) url.searchParams.set( key, value );
				else url.searchParams.delete( key );
			};
			set( 'q', input.value.trim() );
			set( 'sort', sortSelect && sortSelect.value !== 'featured' ? sortSelect.value : '' );
			const rating = activeRating();
			set( 'rating', rating > 0 ? String( rating ) : '' );
			const prices = activePrices();
			set( 'price', prices.length > 0 ? prices.join( ',' ) : '' );
			set( 'open', activeOpen() ? '1' : '' );
			try {
				history.replaceState( null, '', url.pathname + url.search + url.hash );
			} catch ( error ) {}
		};
		const scheduleUrl = () => {
			if ( urlTimer !== null ) clearTimeout( urlTimer );
			urlTimer = setTimeout( writeUrl, 200 );
		};

		const init = () => {
			readUrl();
			if ( sortSelect ) sortBy( sortSelect.value );
			apply();
		};

		input.addEventListener( 'input', () => {
			apply();
			scheduleUrl();
		} );
		if ( form ) form.addEventListener( 'submit', ( event ) => event.preventDefault() );
		ratingInputs.forEach( ( field ) =>
			field.addEventListener( 'change', () => {
				apply();
				writeUrl();
			} ),
		);
		priceInputs.forEach( ( field ) =>
			field.addEventListener( 'change', () => {
				apply();
				writeUrl();
			} ),
		);
		if ( openInput ) {
			openInput.addEventListener( 'change', () => {
				apply();
				writeUrl();
			} );
		}
		if ( sortSelect ) {
			sortSelect.addEventListener( 'change', () => {
				sortBy( sortSelect.value );
				apply();
				writeUrl();
			} );
		}
		if ( clear ) {
			clear.addEventListener( 'click', () => {
				input.value = '';
				if ( ratingInputs.length > 0 ) ratingInputs[ 0 ].checked = true;
				priceInputs.forEach( ( field ) => {
					field.checked = false;
				} );
				if ( openInput ) openInput.checked = false;
				apply();
				writeUrl();
				input.focus();
			} );
		}

		// The card's module script refreshes data-open from each listing's own
		// time zone. Module scripts run after parsing but before DOMContentLoaded,
		// so initialise here to filter on the fresh state, not the build-time one.
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', init );
		} else {
			init();
		}
	})();
</script>
`;
}

// ---------------------------------------------------------------------------
// Pages
// ---------------------------------------------------------------------------

function homePage( paths: PlacesPaths ): string {
	return `---
import Base from '../layouts/Base.astro';
import '../styles/places.css';
import PlaceCard from '../components/places/PlaceCard.astro';
import { catalogue } from '../lib/places-site.ts';
import { sortPlaces } from '../forge/places.ts';

const { records, facets } = await catalogue();
const featuredCount = ${ paths.featuredCount };
const featured = records.filter( ( record ) => record.details.featured ).slice( 0, featuredCount );
const hero = featured.length > 0 ? featured : records.slice( 0, featuredCount );
const topRated = sortPlaces(
	records.filter( ( record ) => ( record.rating ?? 0 ) > 0 ),
	'rating',
).slice( 0, featuredCount );
const latest = sortPlaces( records, 'latest' ).slice( 0, 8 );
const showLocations = ${ paths.hideLocations ? 'false' : 'facets.location.length > 0' };
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const categoryBase = ${ JSON.stringify( paths.categoryBase ) };
const locationBase = ${ JSON.stringify( paths.locationBase ) };
const description =
	'Browse ' + records.length + ' places in ' + siteName + ' — what to do, where to go, opening hours, maps and how to book.';
const canonical = new URL( '/', Astro.site ?? Astro.url ).toString();
const websiteLd = {
	'@context': 'https://schema.org',
	'@type': 'WebSite',
	name: siteName,
	url: canonical,
	potentialAction: {
		'@type': 'SearchAction',
		target: new URL( basePath + '/?q={search_term_string}', Astro.site ?? Astro.url ).toString(),
		'query-input': 'required name=search_term_string',
	},
};
---
<Base title={siteName} description={description} canonical={canonical}>
	<div class="place-shell">
		<section class="place-hero">
			<p class="place-eyebrow">The local directory</p>
			<h1>{siteName}</h1>
			<p class="place-lede">{description}</p>
			<form class="place-hero__search" role="search" action={basePath + '/'} method="get">
				<label for="place-home-q">Search places</label>
				<div class="place-hero__search-row">
					<input
						id="place-home-q"
						type="search"
						name="q"
						placeholder="Restaurant, beach, duty-free…"
						autocomplete="off"
					/>
					<button type="submit">Search</button>
				</div>
			</form>
			<ul class="place-stats">
				<li><strong>{records.length}</strong> places</li>
				<li><strong>{facets.category.length}</strong> what-to-do categories</li>
				{showLocations && <li><strong>{facets.location.length}</strong> areas</li>}
			</ul>
			{records.length > 0 && (
				<p class="place-hero__cta">
					<a class="place-cta" href={basePath + '/'}>Browse all {records.length} places</a>
				</p>
			)}
		</section>

		{hero.length > 0 && (
			<section aria-labelledby="place-featured-title">
				<div class="place-section-head">
					<h2 id="place-featured-title">Featured places</h2>
					<a href={basePath + '/'}>See all</a>
				</div>
				<ul class="place-grid">
					{hero.map( ( record ) => <li><PlaceCard record={record} /></li> )}
				</ul>
			</section>
		)}

		{topRated.length > 0 && (
			<section aria-labelledby="place-top-title">
				<div class="place-section-head">
					<h2 id="place-top-title">Top rated</h2>
					<a href={basePath + '/'}>See all</a>
				</div>
				<ul class="place-grid">
					{topRated.map( ( record ) => <li><PlaceCard record={record} /></li> )}
				</ul>
			</section>
		)}

		{facets.category.length > 0 && (
			<section aria-labelledby="place-cats-title">
				<h2 id="place-cats-title">What to do</h2>
				<ul class="place-chips">
					{facets.category.map( ( entry ) => (
						<li>
							<a href={categoryBase + '/' + entry.value + '/'}>
								{entry.label} <span>{entry.count}</span>
							</a>
						</li>
					) )}
				</ul>
			</section>
		)}

		{showLocations && (
			<section aria-labelledby="place-locs-title">
				<h2 id="place-locs-title">Where to go</h2>
				<ul class="place-chips">
					{facets.location.map( ( entry ) => (
						<li>
							<a href={locationBase + '/' + entry.value + '/'}>
								{entry.label} <span>{entry.count}</span>
							</a>
						</li>
					) )}
				</ul>
			</section>
		)}

		{latest.length > 0 && (
			<section aria-labelledby="place-latest-title">
				<div class="place-section-head">
					<h2 id="place-latest-title">Latest additions</h2>
					<a href={basePath + '/'}>See all</a>
				</div>
				<ul class="place-grid">
					{latest.map( ( record ) => <li><PlaceCard record={record} /></li> )}
				</ul>
			</section>
		)}
	</div>
	<script type="application/ld+json" set:html={JSON.stringify( websiteLd )} />
</Base>
`;
}

function catalogueIndex( paths: PlacesPaths ): string {
	return `---
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Catalogue from '../../components/places/Catalogue.astro';
import { catalogue, PLACES_PER_PAGE } from '../../lib/places-site.ts';
import { placeItemListLd } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';

const { records, facets } = await catalogue();
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const totalPages = Math.max( 1, Math.ceil( records.length / PLACES_PER_PAGE ) );
const shown = records.slice( 0, PLACES_PER_PAGE );
const description =
	'Every place in ' + siteName + ' — filter by what to do and where to go, with hours, maps and contact details.';
const canonical = new URL( basePath + '/', Astro.site ?? Astro.url ).toString();
// A sample of the catalogue for the ItemList — Google truncates a list carousel
// beyond ~50 items anyway, and the full set lives in /places-index.json.
const itemList = {
	'@context': 'https://schema.org',
	...placeItemListLd( records, {
		name: 'Places',
		site: Astro.site ?? Astro.url,
		config: placesConfig,
	} ),
};
const trail = [ { label: 'Home', href: '/' }, { label: 'Places' } ];
---
<Base title={'Places | ' + siteName} description={description} canonical={canonical}>
	<Catalogue
		title="Places"
		intro={description}
		records={shown}
		facets={facets}
		total={records.length}
		basePath={basePath}
		categoryBasePath=${ JSON.stringify( paths.categoryBase ) }
		locationBasePath=${ JSON.stringify( paths.locationBase ) }
		hideLocations={${ paths.hideLocations ? 'true' : 'false' }}
		page={1}
		totalPages={totalPages}
		trail={trail}
	/>
	<script type="application/ld+json" set:html={JSON.stringify( itemList )} />
</Base>
`;
}

function cataloguePage( paths: PlacesPaths ): string {
	return `---
import Base from '../../../layouts/Base.astro';
import '../../../styles/places.css';
import Catalogue from '../../../components/places/Catalogue.astro';
import { catalogue, PLACES_PER_PAGE } from '../../../lib/places-site.ts';
import { facetsEpoch, hashKey } from '../../../lib/cache-keys.ts';

export async function getStaticPaths() {
	const { records, facets } = await catalogue();
	const facetKey = facetsEpoch( facets );
	const totalPages = Math.max( 1, Math.ceil( records.length / PLACES_PER_PAGE ) );
	// Page 1 is ${ paths.base }/; this route owns 2..N only. A paginate() helper
	// would also emit /${ paths.base.replace( /^\//, '' ) }/page/ for page 1, which
	// duplicates the catalogue index.
	return Array.from( { length: Math.max( 0, totalPages - 1 ) }, ( _, index ) => {
		const page = index + 2;
		const slice = records.slice( ( page - 1 ) * PLACES_PER_PAGE, page * PLACES_PER_PAGE );
		return {
			params: { page: String( page ) },
			props: { page, totalPages },
			cacheKey: hashKey(
				page,
				totalPages,
				facetKey,
				...slice.map( ( record ) => record.slug + ':' + ( record.modified ?? record.id ) ),
			),
		};
	} );
}

const { page, totalPages } = Astro.props;
const { records, facets } = await catalogue();
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const shown = records.slice( ( page - 1 ) * PLACES_PER_PAGE, page * PLACES_PER_PAGE );
const description = 'Page ' + page + ' of ' + totalPages + ' — every place in ' + siteName + '.';
const canonical = new URL( basePath + '/page/' + page + '/', Astro.site ?? Astro.url ).toString();
const trail = [
	{ label: 'Home', href: '/' },
	{ label: 'Places', href: basePath + '/' },
	{ label: 'Page ' + page },
];
---
<Base title={'Places — page ' + page + ' | ' + siteName} description={description} canonical={canonical}>
	<Catalogue
		title={'Places — page ' + page}
		intro={description}
		records={shown}
		facets={facets}
		total={records.length}
		basePath={basePath}
		categoryBasePath=${ JSON.stringify( paths.categoryBase ) }
		locationBasePath=${ JSON.stringify( paths.locationBase ) }
		hideLocations={${ paths.hideLocations ? 'true' : 'false' }}
		page={page}
		totalPages={totalPages}
		trail={trail}
	/>
</Base>
`;
}

function placeDetail( paths: PlacesPaths, claims = false ): string {
	return `---
// The place page — facts, hours, a map, partner links and structured data.
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Breadcrumbs from '../../components/places/Breadcrumbs.astro';
import Gallery from '../../components/places/Gallery.astro';
import MapEmbed from '../../components/places/MapEmbed.astro';
import PlaceAvailability from '../../components/places/PlaceAvailability.astro';
import PlaceFacts from '../../components/places/PlaceFacts.astro';
import PlaceReviews from '../../components/places/PlaceReviews.astro';
import ProviderLinks from '../../components/places/ProviderLinks.astro';
${ claims ? "import ClaimBand from '../../components/place/ClaimBand.astro';" : '' }
import Rating from '../../components/places/Rating.astro';
import LicenceLine from '../../components/places/LicenceLine.astro';
import { loadPlaces, providersFor, relatedTo } from '../../lib/places-site.ts';
import { dayBucket, hashKey, taxonomyEpoch } from '../../lib/cache-keys.ts';
import { placesConfig } from '../../lib/places.generated.ts';
import manifest from '../../../nvoos.json';
import {
	encodePlaceHours,
	googleMapsUrl,
	openingHoursSpecification,
	placeOpenState,
	placeOpenSummary,
	placePriceRange,
	placeSchemaType,
} from '../../forge/places.ts';

// The catalogue is a BUILD-TIME artefact (a content collection), and Astro does
// not run getStaticPaths for an on-demand route in a server build — the route
// then renders with EMPTY props. Prerendering restores the build-time contract.
export const prerender = true;

export async function getStaticPaths() {
	const records = await loadPlaces();
	const [ taxEpoch, day ] = await Promise.all( [
		taxonomyEpoch(),
		Promise.resolve( dayBucket() ),
	] );
	// ONE URL per place: <base>/<slug>/. The legacy /attraction/<slug>/ URLs are
	// 301s generated from the profile's collection (canonicalPath: 'slug').
	return records.map( ( record ) => {
		const related = relatedTo( record, records );
		return {
			params: { slug: record.slug },
			props: { record },
			// Own data + related cards + taxonomy labels + the day bucket for
			// the SSR Open-now badge.
			cacheKey: hashKey(
				record.slug,
				record.modified ?? record.id,
				day,
				taxEpoch,
				...related.map( ( item ) => item.slug + ':' + ( item.modified ?? item.id ) ),
			),
		};
	} );
}

const { record } = Astro.props;
const origin = Astro.site ?? Astro.url;
const canonical = new URL( record.url, origin ).toString();
const all = await loadPlaces();
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const categoryBase = ${ JSON.stringify( paths.categoryBase ) };
const locationBase = ${ JSON.stringify( paths.locationBase ) };
const category = record.categories[ 0 ] ?? null;
const location = record.locations[ 0 ] ?? null;
const related = relatedTo( record, all );
const providers = providersFor( record );
const schemaType = placeSchemaType( category?.slug ?? '', record.type );
const priceRange = placePriceRange( record.priceLevel );
const openState = placeOpenState( record.hours, new Date(), record.timezone );
const openLabel = placeOpenSummary( openState );
const hoursSpec = encodePlaceHours( record.hours );
const tel = record.phone ? record.phone.replace( /[^0-9+]/g, '' ) : null;
const mapHref = googleMapsUrl(
	record.coordinates,
	[ record.title, record.address ].filter( Boolean ).join( ', ' ),
);
const booking = providers.booking[0] ?? null;
const reviewFormId = placesConfig.reviews?.formId ?? '';
const reviewPolicyUrl = placesConfig.reviews?.policyUrl ?? '';
const formsBase = ( import.meta.env.NVOOS_FORGE_FORMS_ENDPOINT || manifest.forms?.endpoint || '' ).replace(
	/\/+$/,
	'',
);
const reviewAction =
	reviewFormId && ( manifest.forms?.delivery === 'direct' || formsBase )
		? manifest.forms?.delivery === 'direct'
			? '/api/forms/submit'
			: formsBase + '/forms/submit'
		: '';
const reviewTurnstileKey = manifest.forms?.turnstile?.siteKey ?? '';
const reviewTurnstileAction = manifest.forms?.turnstile?.action ?? '';
const criteriaEntries = Object.entries( record.details.criteria ).slice( 0, 6 );
const criteriaScale = (() => {
	if ( criteriaEntries.length === 0 ) return 5;
	const max = Math.max( ...criteriaEntries.map( ( [ , value ] ) => value ) );
	if ( max <= 5 ) return 5;
	return max <= 10 ? 10 : 100;
})();
const updatedIso = record.modified;
const updatedLabel = updatedIso
	? new Date( updatedIso ).toLocaleDateString( 'en-GB', {
			day: 'numeric',
			month: 'short',
			year: 'numeric',
	  } )
	: null;

const trail = [
	{ label: 'Home', href: '/' },
	{ label: 'Places', href: basePath + '/' },
	...( category ? [ { label: category.name, href: categoryBase + '/' + category.slug + '/' } ] : [] ),
	{ label: record.title },
];

// A single @graph, not the legacy theme's scattered inline microdata. Google
// requires name + address on a LocalBusiness; everything else is conditional so
// an incomplete record ships fewer keys rather than empty ones.
const addressLd = (() => {
	const parts = record.addressComponents;
	const node: Record< string, string > = { '@type': 'PostalAddress' };
	if ( parts.street ) node.streetAddress = parts.street;
	else if ( record.address ) node.streetAddress = record.address;
	if ( parts.city ) node.addressLocality = parts.city;
	if ( parts.state ) node.addressRegion = parts.state;
	if ( parts.postalCode ) node.postalCode = parts.postalCode;
	if ( parts.country ) node.addressCountry = parts.country;
	return Object.keys( node ).length > 1 ? node : null;
})();

const sameAs = [
	record.website,
	record.socials.facebook,
	record.socials.instagram,
	record.socials.twitter,
	record.socials.tripadvisor,
	record.socials.google,
].filter( ( value ): value is string => Boolean( value ) );

const placeLd: Record< string, unknown > = {
	'@type': schemaType,
	'@id': canonical + '#place',
	name: record.title,
	url: canonical,
	...( record.summary ? { description: record.summary } : {} ),
	...( record.gallery.length > 0 ? { image: record.gallery.slice( 0, 6 ) } : {} ),
	...( addressLd ? { address: addressLd } : {} ),
	...( record.coordinates
		? {
				geo: {
					'@type': 'GeoCoordinates',
					latitude: Number( record.coordinates.lat.toFixed( 5 ) ),
					longitude: Number( record.coordinates.lng.toFixed( 5 ) ),
				},
		  }
		: {} ),
	...( record.coordinates ? { hasMap: googleMapsUrl( record.coordinates, record.title ) } : {} ),
	...( record.phone ? { telephone: record.phone } : {} ),
	...( priceRange ? { priceRange } : {} ),
	...( record.hours.length > 0 ? { openingHoursSpecification: openingHoursSpecification( record.hours ) } : {} ),
	// aggregateRating is valid ONLY with a review count, and only for the site's
	// OWN reviews. Partner ratings are never blended in (Tripadvisor forbids it).
	...( record.rating !== null && record.details.reviewsCount > 0
		? {
				aggregateRating: {
					'@type': 'AggregateRating',
					ratingValue: record.rating,
					reviewCount: record.details.reviewsCount,
					bestRating: 5,
					worstRating: 1,
				},
		  }
		: {} ),
	...( sameAs.length > 0 ? { sameAs } : {} ),
};

const graph = {
	'@context': 'https://schema.org',
	'@graph': [
		placeLd,
		{
			'@type': 'BreadcrumbList',
			'@id': canonical + '#breadcrumbs',
			itemListElement: trail.map( ( crumb, index ) => ( {
				'@type': 'ListItem',
				position: index + 1,
				name: crumb.label,
				...( crumb.href ? { item: new URL( crumb.href, origin ).toString() } : {} ),
			} ) ),
		},
	],
};
---
<Base
	title={record.title + ' | ' + siteName}
	description={record.summary}
	canonical={canonical}
	ogImage={record.gallery[ 0 ]}
>
	<article class="place-shell place-detail">
		{/* Pagefind facets. The vocabulary comes from the record itself, so the
		    search UI can offer type / category / area without a second index or a
		    build-time facet map. The hidden attribute keeps this out of the design —
		    Pagefind reads the attributes, not the rendered CSS. data-pagefind-ignore
		    keeps the payload text out of the body index while filters and metadata
		    are still captured. Deliberately no data-pagefind-body here: one tagged
		    page drops every untagged page from the index. */}
		<div class="place-facet-meta" hidden aria-hidden="true" data-pagefind-ignore>
			<span data-pagefind-filter="type:Place" data-pagefind-meta="type">Place</span>
			{record.categories.map( ( item ) => (
				<span data-pagefind-filter="category" data-pagefind-meta="category">{item.name}</span>
			) )}
			{record.locations.map( ( item ) => (
				<span data-pagefind-filter="area" data-pagefind-meta="area">{item.name}</span>
			) )}
			{record.gallery[ 0 ] && (
				<img src={record.gallery[ 0 ]} alt="" data-pagefind-meta="image[src]" />
			)}
		</div>

		<Breadcrumbs trail={trail} />

		<header class="place-detail__head">
			{category && <p class="place-eyebrow">{category.name}</p>}
			<h1>{record.title}</h1>
			{location && <p class="place-detail__location">{location.name}</p>}
			<div class="place-detail__meta">
				<Rating value={record.rating} count={record.details.reviewsCount} />
				{record.details.views > 0 && <span>{record.details.views} views</span>}
			</div>
			<p
				class="place-open"
				data-place-open-status
				data-state={openState.state}
				data-hours={hoursSpec}
				data-tz={record.timezone ?? ''}
				hidden={openState.state === 'unknown'}
			>
				{openLabel}
			</p>
			{record.claim.approved && <p class="place-badge place-badge--verified">Verified listing</p>}
			{record.details.featured && <p class="place-badge">Featured listing</p>}
			{record.licence.status !== '' && record.licence.status !== 'unverified' && (
				<LicenceLine licence={record.licence} />
			)}

			<div class="place-actions" aria-label="Quick actions">
				{booking ? (
					<a class="place-actions__primary" href={booking.url} rel={booking.rel} target="_blank">
						Check availability
					</a>
				) : (
					record.website && (
						<a class="place-actions__primary" href={record.website} rel="nofollow noopener" target="_blank">
							Visit website
						</a>
					)
				)}
				{tel && <a href={'tel:' + tel}>Call</a>}
				{record.address && (
					<a href={mapHref} rel="noopener" target="_blank">Directions</a>
				)}
			</div>
			{booking?.disclosure && <p class="place-actions__disclosure">{booking.disclosure}</p>}
			{booking && (
				<PlaceAvailability booking={booking} schemaType={schemaType} title={record.title} />
			)}
			{updatedIso && updatedLabel && (
				<p class="place-updated">
					Listing updated <time datetime={updatedIso}>{updatedLabel}</time>
				</p>
			)}
		</header>

${ claims ? `		{record.claim.claimable && !record.claim.approved && (
			<ClaimBand postId={record.id} claimed={record.claim.approved} />
		)}
` : '' }
		{record.gallery.length > 0 && (
			<div class="place-detail__hero">
				<img
					src={record.gallery[ 0 ]}
					alt={record.title}
					loading="eager"
					fetchpriority="high"
					decoding="async"
					width="1200"
					height="800"
				/>
			</div>
		)}

		<div class="place-detail__body">
			<div class="place-detail__main">
				<PlaceFacts record={record} />

				{criteriaEntries.length > 0 && (
					<section class="place-criteria" aria-labelledby="place-criteria-title">
						<h2 id="place-criteria-title">Ratings breakdown</h2>
						<dl>
							{criteriaEntries.map( ( [ key, value ] ) => (
								<div class="place-criteria__row">
									<dt>
										{key
											.replace( /_/g, ' ' )
											.replace( /\\b\\w/g, ( letter ) => letter.toUpperCase() )}
									</dt>
									<dd>
										<span class="place-criteria__bar" aria-hidden="true">
											<span
												style={
													'width:' +
													Math.max( 0, Math.min( 100, ( value / criteriaScale ) * 100 ) ) +
													'%'
												}
											/>
										</span>
										<span class="place-criteria__value">{value.toFixed( 1 )}</span>
									</dd>
								</div>
							) )}
						</dl>
						<p class="place-note">Averages as supplied by the listing source.</p>
					</section>
				)}

				<PlaceReviews
					record={record}
					action={reviewAction}
					formId={reviewFormId}
					policyUrl={reviewPolicyUrl}
					turnstileKey={reviewTurnstileKey}
					turnstileAction={reviewTurnstileAction}
				/>

				{record.descriptionHtml ? (
					<div class="place-prose" set:html={record.descriptionHtml} />
				) : (
					<p class="place-note">
						This listing has no description yet. The address, hours and contact details come from the directory.
					</p>
				)}

				<Gallery images={record.gallery} title={record.title} />

				{record.coordinates && <MapEmbed coordinates={record.coordinates} title={record.title} />}
			</div>

			<aside class="place-detail__aside">
				{providers.reviews.length + providers.booking.length + providers.ordering.length > 0 && (
					<ProviderLinks groups={providers} />
				)}
				{related.length > 0 && (
					<nav class="place-related" aria-labelledby="place-related-title">
						<h2 id="place-related-title">More like this</h2>
						<ul>
							{related.map( ( other ) => (
								<li>
									<a class="place-related__link" href={other.url}>
										{other.gallery[ 0 ] ? (
											<img
												src={other.gallery[ 0 ]}
												alt=""
												loading="lazy"
												decoding="async"
												width="64"
												height="64"
											/>
										) : (
											<span class="place-related__empty" aria-hidden="true"></span>
										)}
										<span class="place-related__body">
											<span class="place-related__title">{other.title}</span>
											<span class="place-related__meta">
												{other.categories[ 0 ]?.name ?? other.type ?? ''}
												{other.rating !== null ? ' · ' + other.rating.toFixed( 1 ) : ''}
											</span>
										</span>
									</a>
								</li>
							) )}
						</ul>
					</nav>
				)}
				{location && (
					<p class="place-note">
						More in <a href={locationBase + '/' + location.slug + '/'}>{location.name}</a>.
					</p>
				)}
			</aside>
		</div>

		{( tel || record.address || record.website ) && (
			<div class="place-mobile-actions" aria-label="Quick actions">
				{tel && <a href={'tel:' + tel}>Call</a>}
				{record.address && (
					<a href={mapHref} rel="noopener" target="_blank">Directions</a>
				)}
				{record.website && (
					<a href={record.website} rel="nofollow noopener" target="_blank">Website</a>
				)}
			</div>
		)}
	</article>
	<script>
		import '../../scripts/place-open.js';
	</script>
	<script type="application/ld+json" set:html={JSON.stringify( graph )} />
</Base>
`;
}

function categoryLanding( paths: PlacesPaths ): string {
	return `---
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Catalogue from '../../components/places/Catalogue.astro';
import { catalogue, placesFor } from '../../lib/places-site.ts';
import { placeItemListLd, placeLandings } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';
import { facetsEpoch, hashKey } from '../../lib/cache-keys.ts';

export async function getStaticPaths() {
	const { records } = await catalogue();
	// ONE landing per NON-EMPTY category. placeLandings() derives the set from the
	// records themselves, so a facet cross-product can never create a thin page.
	const landings = placeLandings( records, placesConfig ).filter(
		( landing ) => landing.kind === 'category',
	);
	const keyed = await Promise.all(
		landings.map( async ( landing ) => {
			const { records: matching, facets } = await placesFor( {
				category: [ landing.slug ],
				sort: 'featured',
			} );
			return {
				landing,
				key: hashKey(
					landing.slug,
					landing.label,
					landing.count,
					facetsEpoch( facets ),
					...matching.map( ( record ) => record.slug + ':' + ( record.modified ?? record.id ) ),
				),
			};
		} ),
	);
	return keyed.map( ( { landing, key } ) => ( {
		params: { category: landing.slug },
		props: { landing },
		cacheKey: key,
	} ) );
}

const { landing } = Astro.props;
const { records, facets } = await placesFor( { category: [ landing.slug ], sort: 'featured' } );
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const categoryBase = ${ JSON.stringify( paths.categoryBase ) };
const locationBase = ${ JSON.stringify( paths.locationBase ) };
const description =
	landing.count + ' ' + landing.label.toLowerCase() + ' in ' + siteName + ' — opening hours, addresses, maps and ratings.';
const canonical = new URL( landing.path, Astro.site ?? Astro.url ).toString();
// A thin landing keeps its URL but must not be indexed (the preset's floor).
const seo = landing.indexable === false ? { robots: 'noindex, follow' } : undefined;
const origin = Astro.site ?? Astro.url;
const trail: Array< { label: string; href?: string } > = [
	{ label: 'Home', href: '/' },
	{ label: 'Places', href: basePath + '/' },
	{ label: landing.label },
];
const graph = {
	'@context': 'https://schema.org',
	'@graph': [
		placeItemListLd( records, { name: landing.label, site: origin, config: placesConfig } ),
		{
			'@type': 'BreadcrumbList',
			itemListElement: trail.map( ( crumb, index ) => ( {
				'@type': 'ListItem',
				position: index + 1,
				name: crumb.label,
				...( crumb.href ? { item: new URL( crumb.href, origin ).toString() } : {} ),
			} ) ),
		},
	],
};
---
<Base title={landing.label + ' | ' + siteName} description={description} canonical={canonical} seo={seo}>
	<Catalogue
		title={landing.label}
		intro={description}
		records={records}
		facets={facets}
		total={landing.count}
		basePath={basePath}
		categoryBasePath={categoryBase}
		locationBasePath={locationBase}
		hideLocations={${ paths.hideLocations ? 'true' : 'false' }}
		activeCategory={landing.slug}
		page={1}
		totalPages={1}
		trail={trail}
	/>
	<script type="application/ld+json" set:html={JSON.stringify( graph )} />
</Base>
`;
}

function locationLanding( paths: PlacesPaths ): string {
	return `---
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Catalogue from '../../components/places/Catalogue.astro';
import { catalogue, placesFor } from '../../lib/places-site.ts';
import { placeItemListLd, placeLandings } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';
import { facetsEpoch, hashKey } from '../../lib/cache-keys.ts';

export async function getStaticPaths() {
	const { records } = await catalogue();
	const landings = placeLandings( records, placesConfig ).filter(
		( landing ) => landing.kind === 'location',
	);
	const keyed = await Promise.all(
		landings.map( async ( landing ) => {
			const { records: matching, facets } = await placesFor( {
				location: [ landing.slug ],
				sort: 'featured',
			} );
			return {
				landing,
				key: hashKey(
					landing.slug,
					landing.label,
					landing.count,
					facetsEpoch( facets ),
					...matching.map( ( record ) => record.slug + ':' + ( record.modified ?? record.id ) ),
				),
			};
		} ),
	);
	return keyed.map( ( { landing, key } ) => ( {
		params: { location: landing.slug },
		props: { landing },
		cacheKey: key,
	} ) );
}

const { landing } = Astro.props;
const { records, facets } = await placesFor( { location: [ landing.slug ], sort: 'featured' } );
const siteName = ${ JSON.stringify( paths.siteName ) };
const basePath = ${ JSON.stringify( paths.base ) };
const categoryBase = ${ JSON.stringify( paths.categoryBase ) };
const locationBase = ${ JSON.stringify( paths.locationBase ) };
const description =
	'What to do and where to stay in ' + landing.label + ' — ' + landing.count + ' places with hours, maps and contact details.';
const canonical = new URL( landing.path, Astro.site ?? Astro.url ).toString();
// A thin landing keeps its URL but must not be indexed (the preset's floor).
const seo = landing.indexable === false ? { robots: 'noindex, follow' } : undefined;
const origin = Astro.site ?? Astro.url;
const trail: Array< { label: string; href?: string } > = [
	{ label: 'Home', href: '/' },
	{ label: 'Places', href: basePath + '/' },
	{ label: landing.label },
];
const graph = {
	'@context': 'https://schema.org',
	'@graph': [
		placeItemListLd( records, { name: landing.label, site: origin, config: placesConfig } ),
		{
			'@type': 'BreadcrumbList',
			itemListElement: trail.map( ( crumb, index ) => ( {
				'@type': 'ListItem',
				position: index + 1,
				name: crumb.label,
				...( crumb.href ? { item: new URL( crumb.href, origin ).toString() } : {} ),
			} ) ),
		},
	],
};
---
<Base title={landing.label + ' | ' + siteName} description={description} canonical={canonical} seo={seo}>
	<Catalogue
		title={landing.label}
		intro={description}
		records={records}
		facets={facets}
		total={landing.count}
		basePath={basePath}
		categoryBasePath={categoryBase}
		locationBasePath={locationBase}
		hideLocations={${ paths.hideLocations ? 'true' : 'false' }}
		activeLocation={landing.slug}
		page={1}
		totalPages={1}
		trail={trail}
	/>
	<script type="application/ld+json" set:html={JSON.stringify( graph )} />
</Base>
`;
}

function indexEndpoint( paths: PlacesPaths ): string {
	return `// /places-index.json — the catalogue as data (agent + integration surface).
import type { APIRoute } from 'astro';

import { loadPlaces, landings } from '../lib/places-site.ts';
import { placeSchemaType } from '../forge/places.ts';

export const prerender = true;

export const GET: APIRoute = async () => {
	const records = await loadPlaces();
	const body = {
		generatedAt: new Date().toISOString(),
		basePath: ${ JSON.stringify( paths.base ) },
		count: records.length,
		landings: await landings(),
		places: records.map( ( record ) => ( {
			id: record.id,
			slug: record.slug,
			url: record.url,
			title: record.title,
			summary: record.summary,
			type: placeSchemaType( record.categories[ 0 ]?.slug ?? '', record.type ),
			categories: record.categories.map( ( term ) => term.slug ),
			locations: record.locations.map( ( term ) => term.slug ),
			tags: record.tags.map( ( term ) => term.slug ),
			address: record.address,
			coordinates: record.coordinates,
			phone: record.phone,
			website: record.website,
			rating: record.rating,
			reviewsCount: record.details.reviewsCount,
		} ) ),
	};
	return new Response( JSON.stringify( body, null, '\\t' ), {
		headers: { 'content-type': 'application/json; charset=utf-8' },
	} );
};
`;
}

function placesSitemap(): string {
	return `// /sitemap-places.xml — the directory's own URL set.
//
// The main /sitemap.xml already lists every record and the catalogue index (the
// collection's canonicalPath rule). The category and location LANDINGS are
// generated by this preset, so they are advertised here — and only when they
// carry at least one place, because an empty landing is a thin page.
import type { APIRoute } from 'astro';

import { loadPlaces, landings } from '../lib/places-site.ts';

export const prerender = true;

function xml( value: string ): string {
	return value
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		.replace( /'/g, '&apos;' );
}

export const GET: APIRoute = async ( { site } ) => {
	const records = await loadPlaces();
	const urls: string[] = [];
	if ( site ) {
		urls.push( new URL( '/places/', site ).href );
		for ( const landing of await landings() ) {
			// Thin landings are published for navigation but excluded from the
			// sitemap; the page itself carries noindex, follow.
			if ( landing.indexable ) urls.push( new URL( landing.path, site ).href );
		}
		for ( const record of records ) urls.push( new URL( record.url, site ).href );
	}
	const body =
		'<?xml version="1.0" encoding="UTF-8"?>' +
		'\\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\\n' +
		urls.map( ( loc ) => '\\t<url><loc>' + xml( loc ) + '</loc></url>' ).join( '\\n' ) +
		'\\n</urlset>\\n';
	return new Response( body, { headers: { 'content-type': 'application/xml; charset=utf-8' } } );
};
`;
}

function robotsOverride(): string {
	return `// /robots.txt — a Places site advertises BOTH sitemaps.
//
// Overrides the template's route only for the directory preset: the catalogue's
// record URLs live in /sitemap.xml (via the collection's canonicalPath rule)
// while the generated category/location landings live in /sitemap-places.xml.
// NVOOS_FORGE_NOINDEX=1 still closes the whole site.
import type { APIRoute } from 'astro';

import manifest from '../../nvoos.json';

export const prerender = true;

export const GET: APIRoute = async ( { site } ) => {
	if ( process.env.NVOOS_FORGE_NOINDEX === '1' ) {
		return new Response( [ 'User-agent: *', 'Disallow: /', '' ].join( '\\n' ), {
			headers: { 'content-type': 'text/plain; charset=utf-8' },
		} );
	}
	const enabled = site && manifest.surfaces?.sitemap !== false;
	const lines = [ 'User-agent: *', 'Allow: /' ];
	if ( enabled ) {
		lines.push( 'Sitemap: ' + new URL( '/sitemap.xml', site ).href );
		lines.push( 'Sitemap: ' + new URL( '/sitemap-places.xml', site ).href );
	}
	lines.push( '' );
	return new Response( lines.join( '\\n' ), {
		headers: { 'content-type': 'text/plain; charset=utf-8' },
	} );
};
`;
}

// ---------------------------------------------------------------------------
// Styles
// ---------------------------------------------------------------------------

const PLACES_CSS = `/* places.css — the directory's own surface.
 *
 * Reads the site's generated tokens and falls back to neutral values, so a
 * forged directory inherits the palette the design pass measured rather than
 * shipping a second brand. Layout is intrinsic (auto-fill grids), so no
 * breakpoint is needed for the card rail.
 */

.place-shell {
	max-width: var(--forge-container, 1200px);
	margin: 0 auto;
	padding: clamp(1.25rem, 3vw, 3rem) var(--forge-gutter, 1.25rem);
}

.place-hero {
	padding: clamp(2rem, 6vw, 5rem) 0;
	text-align: center;
}

.place-eyebrow {
	margin: 0 0 0.5rem;
	font: 600 var(--forge-call-size, 0.8rem) / 1.2 var(--forge-font-ui, var(--forge-font-body, system-ui));
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--forge-accent, #1a6b5a);
}

.place-lede {
	max-width: 62ch;
	margin: 0.75rem auto 1.5rem;
	font-size: 1.0625rem;
	line-height: 1.6;
	color: var(--forge-muted, #4b5563);
}

.place-cta {
	display: inline-block;
	padding: var(--forge-cta-pad, 0.75rem 1.35rem);
	border-radius: var(--forge-cta-radius, 6px);
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
	font-weight: 600;
	text-decoration: none;
}

.place-cta:hover { filter: brightness(1.08); }

.place-hero__search { max-width: 34rem; margin: 1.25rem auto 0; text-align: left; }
.place-hero__search label {
	display: block;
	margin-bottom: 0.35rem;
	font-weight: 600;
	font-size: 0.85rem;
}

.place-hero__search-row { display: flex; gap: 0.5rem; }
.place-hero__search input {
	flex: 1 1 auto;
	min-width: 0;
	padding: 0.7rem 0.85rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	font: inherit;
	background: var(--forge-card, #fff);
}

.place-hero__search button {
	padding: 0.7rem 1.1rem;
	border: 0;
	border-radius: var(--forge-radius, 6px);
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
	font: 600 0.9rem / 1 var(--forge-font-ui, system-ui);
	cursor: pointer;
}

.place-hero__search button:hover { filter: brightness(1.08); }

.place-stats {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 0.75rem 1.5rem;
	margin: 1.25rem 0 0;
	padding: 0;
	list-style: none;
	font-size: 0.85rem;
	color: var(--forge-muted, #4b5563);
}

.place-stats strong { color: inherit; font-size: 1.05rem; }
.place-hero__cta { margin-top: 1.5rem; }

.place-section-head {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	gap: 1rem;
	margin: 2.5rem 0 1rem;
}

.place-section-head h2 { margin: 0; }

.place-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr));
	gap: 1.25rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.place-card {
	display: flex;
	flex-direction: column;
	height: 100%;
	overflow: hidden;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
	background: var(--forge-card, #fff);
}

.place-card__media {
	position: relative;
	display: block;
	aspect-ratio: 3 / 2;
	background: var(--forge-card-shade, #eef2f1);
}

.place-card__media img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.place-card__empty { display: block; width: 100%; height: 100%; }

.place-card__badges {
	position: absolute;
	top: 0.6rem;
	left: 0.6rem;
	display: flex;
	flex-wrap: wrap;
	gap: 0.35rem;
}

.place-card__badge {
	padding: 0.2rem 0.5rem;
	border-radius: 999px;
	background: var(--forge-accent, #1a6b5a);
	color: #fff;
	font: 600 0.7rem / 1.4 var(--forge-font-ui, system-ui);
	text-transform: uppercase;
	letter-spacing: 0.05em;
}

.place-card__badge--verified {
	background: var(--forge-ink, #111827);
	color: var(--forge-surface, #fff);
}

.place-card__body {
	display: flex;
	flex-direction: column;
	gap: 0.35rem;
	padding: 0.9rem 1rem 1.1rem;
}

.place-card__eyebrow {
	margin: 0;
	font: 600 0.72rem / 1.2 var(--forge-font-ui, system-ui);
	letter-spacing: 0.06em;
	text-transform: uppercase;
	color: var(--forge-accent, #1a6b5a);
}

.place-card__title { margin: 0; font-size: 1.0625rem; line-height: 1.3; }
.place-card__title a { text-decoration: none; color: inherit; }
.place-card__title a:hover { text-decoration: underline; }

.place-card__address,
.place-card__summary {
	margin: 0;
	font-size: 0.875rem;
	line-height: 1.5;
	color: var(--forge-muted, #4b5563);
}

.place-card__summary {
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.place-card__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.5rem 0.75rem;
	margin-top: auto;
	padding-top: 0.4rem;
	font-size: 0.8rem;
}

.place-card__location {
	padding: 0.15rem 0.5rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	color: var(--forge-muted, #4b5563);
}

.place-card__price { font-weight: 700; letter-spacing: 0.04em; }

.place-card__open {
	padding: 0.15rem 0.5rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	color: var(--forge-muted, #4b5563);
	font-weight: 600;
	white-space: nowrap;
}
.place-card__open[data-state='open'] {
	background: var(--forge-success-bg, #e6f4ea);
	color: var(--forge-success, #146c43);
}
.place-card__open[data-state='closed'] { background: var(--forge-chip, #f3f4f6); color: #6b7280; }
.place-card__open[hidden] { display: none; }

.place-card__amenities {
	display: flex;
	flex-wrap: wrap;
	gap: 0.3rem;
	margin: 0.35rem 0 0;
	padding: 0;
	list-style: none;
}

.place-card__amenities li {
	padding: 0.1rem 0.45rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	font-size: 0.72rem;
	color: var(--forge-muted, #4b5563);
}

.place-rating {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	font-size: 0.8rem;
	font-variant-numeric: tabular-nums;
}

.place-rating__stars { position: relative; display: inline-block; line-height: 1; }
.place-rating__base { color: var(--forge-line, #d1d5db); }
.place-rating__fill {
	position: absolute;
	inset: 0 auto 0 0;
	overflow: hidden;
	white-space: nowrap;
	color: var(--forge-accent, #f5a623);
}

.place-rating__value { font-weight: 600; }
.place-rating__label { font-weight: 600; }
.place-rating__count { color: var(--forge-muted, #4b5563); }
.place-rating--empty .place-rating__value { font-weight: 400; color: var(--forge-muted, #4b5563); }

.place-chips {
	display: flex;
	flex-wrap: wrap;
	gap: 0.5rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.place-chips a {
	display: inline-flex;
	align-items: center;
	gap: 0.4rem;
	padding: 0.4rem 0.85rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: 999px;
	text-decoration: none;
	color: inherit;
	background: var(--forge-card, #fff);
}

.place-chips a:hover { border-color: var(--forge-accent, #1a6b5a); }
.place-chips a span { font-size: 0.75rem; color: var(--forge-muted, #4b5563); }

.place-catalogue__head { max-width: 68ch; }
.place-catalogue__head h1 { margin: 0 0 0.5rem; }
.place-catalogue__intro { margin: 0 0 0.5rem; color: var(--forge-muted, #4b5563); }
.place-catalogue__count { margin: 0; font-size: 0.85rem; color: var(--forge-muted, #4b5563); }

.place-catalogue__layout {
	display: grid;
	grid-template-columns: minmax(0, 16rem) minmax(0, 1fr);
	gap: clamp(1.25rem, 3vw, 2.5rem);
	margin-top: 1.75rem;
}

@media (max-width: 860px) {
	.place-catalogue__layout { grid-template-columns: minmax(0, 1fr); }
}

.place-toolbar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 0.75rem;
	margin: 0 0 1rem;
	padding: 0.6rem 0.75rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 8px);
	background: var(--forge-card, #fff);
}

.place-toolbar__count { margin: 0; font-size: 0.85rem; color: var(--forge-muted, #4b5563); }
.place-toolbar__sort { display: inline-flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; }
.place-toolbar__sort select {
	padding: 0.35rem 0.5rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	background: var(--forge-card, #fff);
	font: inherit;
}

.place-filters { display: grid; gap: 1rem; margin: 1.5rem 0 0; }
.place-filters fieldset { margin: 0; padding: 0; border: 0; }
.place-filters legend {
	padding: 0;
	font-size: 0.8rem;
	font-weight: 600;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--forge-muted, #4b5563);
}
.place-filters label {
	display: flex;
	align-items: center;
	gap: 0.45rem;
	margin-top: 0.35rem;
	font-size: 0.875rem;
}
.place-filters input { accent-color: var(--forge-accent, #1a6b5a); }
.place-filters__actions { margin: 0; }
.place-filters__actions button {
	padding: 0.35rem 0.7rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	background: var(--forge-card, #fff);
	font: 600 0.8rem / 1.2 var(--forge-font-ui, system-ui);
	cursor: pointer;
}
.place-filters__actions button:hover { border-color: var(--forge-accent, #1a6b5a); }

.place-facets h2 {
	margin: 1.5rem 0 0.5rem;
	font-size: 0.8rem;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--forge-muted, #4b5563);
}

.place-facets ul { margin: 0; padding: 0; list-style: none; }
.place-facets li + li { margin-top: 0.25rem; }
.place-facets a {
	display: flex;
	justify-content: space-between;
	gap: 0.5rem;
	padding: 0.3rem 0.4rem;
	border-radius: var(--forge-radius, 6px);
	text-decoration: none;
	color: inherit;
}

.place-facets a:hover { background: var(--forge-chip, #eef2f1); }
.place-facets a[aria-current='page'] { background: var(--forge-chip, #eef2f1); font-weight: 600; }
.place-facets a span { color: var(--forge-muted, #4b5563); font-variant-numeric: tabular-nums; }
.place-facets__tag { font-size: 0.85rem; color: var(--forge-muted, #4b5563); }
/* Pagefind facet payload — indexed, never painted. */
.place-facet-meta { display: none; }

.place-search { display: flex; flex-direction: column; gap: 0.35rem; }
.place-search label { font-weight: 600; font-size: 0.85rem; }
.place-search input {
	padding: 0.5rem 0.65rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	font: inherit;
	background: var(--forge-card, #fff);
}
.place-search__status,
.place-search__empty { margin: 0; font-size: 0.8rem; color: var(--forge-muted, #4b5563); }
.place-search__empty { padding: 1.5rem 0; }

.place-pagination {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.4rem;
	margin-top: 2rem;
}

.place-pagination a {
	display: inline-block;
	min-width: 2.25rem;
	padding: 0.35rem 0.6rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	text-align: center;
	text-decoration: none;
	color: inherit;
}

.place-pagination a[aria-current='page'] {
	background: var(--forge-cta, #1a6b5a);
	border-color: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
}

.place-breadcrumbs ol {
	display: flex;
	flex-wrap: wrap;
	gap: 0.35rem;
	margin: 0 0 1rem;
	padding: 0;
	list-style: none;
	font-size: 0.85rem;
	color: var(--forge-muted, #4b5563);
}

.place-breadcrumbs li + li::before { content: '›'; margin-right: 0.35rem; }
.place-breadcrumbs a { color: inherit; }

.place-detail__head h1 { margin: 0.25rem 0 0.35rem; }
.place-detail__location { margin: 0; color: var(--forge-muted, #4b5563); }
.place-detail__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.75rem;
	margin-top: 0.5rem;
	font-size: 0.85rem;
	color: var(--forge-muted, #4b5563);
}
.place-open {
	margin: 0.45rem 0 0;
	font-size: 0.85rem;
	font-weight: 600;
	color: var(--forge-muted, #6b7280);
}
.place-open[data-state='open'] { color: var(--forge-success, #146c43); }
.place-open[hidden] { display: none; }

.place-badge {
	display: inline-block;
	margin: 0.75rem 0 0;
	padding: 0.2rem 0.6rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	font-size: 0.75rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.05em;
}

.place-badge--verified {
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
}

.place-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem; }
.place-actions a {
	padding: 0.5rem 0.9rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 6px);
	background: var(--forge-card, #fff);
	font-size: 0.9rem;
	font-weight: 600;
	text-decoration: none;
	color: inherit;
}
.place-actions a:hover { border-color: var(--forge-accent, #1a6b5a); }
.place-actions a.place-actions__primary {
	background: var(--forge-cta, #1a6b5a);
	border-color: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
}
.place-actions__disclosure {
	margin: 0.4rem 0 0;
	font-size: 0.72rem;
	color: var(--forge-muted, #4b5563);
}
.place-availability {
	display: grid;
	gap: 0.75rem;
	margin-top: 1rem;
	padding: 1rem 1.1rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
	background: var(--forge-card, #fff);
}
.place-availability__title { margin: 0; font-size: 0.95rem; font-weight: 600; }
.place-availability__grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 0.6rem 0.75rem;
}
.place-availability label {
	display: grid;
	gap: 0.25rem;
	font-size: 0.78rem;
	color: var(--forge-muted, #4b5563);
}
.place-availability input,
.place-availability select {
	width: 100%;
	padding: 0.45rem 0.55rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: 8px;
	background: var(--forge-surface, #fff);
	color: inherit;
	font: inherit;
}
.place-availability button {
	justify-self: start;
	padding: 0.55rem 1rem;
	border: 1px solid var(--forge-cta, #1a6b5a);
	border-radius: 999px;
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
	font: inherit;
	font-weight: 600;
	cursor: pointer;
}
.place-availability__note {
	margin: 0;
	font-size: 0.72rem;
	color: var(--forge-muted, #6b7280);
}
@media (max-width: 520px) {
	.place-availability__grid { grid-template-columns: 1fr; }
}
.place-map {
	margin: 0 0 1.25rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
	background: var(--forge-card, #fff);
	overflow: hidden;
}
.place-map > summary {
	padding: 0.7rem 1rem;
	font-size: 0.9rem;
	font-weight: 600;
	cursor: pointer;
}
.place-map__count { color: var(--forge-muted, #4b5563); font-weight: 400; }
.place-map__figure { margin: 0; }
.place-map__canvas {
	position: relative;
	width: 100%;
	overflow: hidden;
	background: var(--forge-chip, #e8eef0);
}
.place-map__tile {
	position: absolute;
	display: block;
	max-width: none;
	user-select: none;
}
.place-map__marker {
	position: absolute;
	display: block;
	width: 1.15rem;
	height: 1.15rem;
	border: 2px solid #fff;
	border-radius: 50% 50% 50% 0;
	background: var(--forge-cta, #1a6b5a);
	box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35);
	transform: translate(-50%, -50%) rotate(-45deg);
}
.place-map__marker:hover,
.place-map__marker:focus-visible {
	z-index: 2;
	background: var(--forge-accent, #0f4f43);
}
.place-map__marker[hidden] { display: none; }
.place-map__dot { display: block; width: 100%; height: 100%; }
.place-map__caption {
	display: flex;
	flex-wrap: wrap;
	gap: 0.25rem;
	padding: 0.5rem 1rem;
	font-size: 0.72rem;
	color: var(--forge-muted, #4b5563);
}
.place-reviews {
	margin: 0 0 1.75rem;
	padding: 1rem 1.1rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
}
.place-reviews h2 { margin: 0 0 0.35rem; font-size: 0.95rem; }
.place-reviews__summary {
	margin: 0 0 0.75rem;
	font-size: 0.8rem;
	color: var(--forge-muted, #4b5563);
}
.place-reviews__list { display: grid; gap: 0.35rem; margin: 0; padding: 0; list-style: none; }
.place-reviews__row {
	display: grid;
	grid-template-columns: 3rem minmax(0, 1fr) 5.5rem;
	align-items: center;
	gap: 0.6rem;
	font-size: 0.8rem;
}
.place-reviews__stars { color: var(--forge-muted, #4b5563); white-space: nowrap; }
.place-reviews__track {
	height: 0.5rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	overflow: hidden;
}
.place-reviews__bar {
	display: block;
	height: 100%;
	border-radius: 999px;
	background: var(--forge-accent, #1a6b5a);
}
.place-reviews__value { text-align: right; color: var(--forge-muted, #4b5563); }
.place-review {
	margin: 0 0 1.75rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
	background: var(--forge-card, #fff);
}
.place-review > summary {
	padding: 0.7rem 1rem;
	font-size: 0.9rem;
	font-weight: 600;
	cursor: pointer;
}
.place-review__intro {
	margin: 0;
	padding: 0 1rem;
	font-size: 0.78rem;
	color: var(--forge-muted, #4b5563);
}
.place-review__form { display: grid; gap: 0.75rem; padding: 1rem; }
.place-review__form label {
	display: grid;
	gap: 0.25rem;
	font-size: 0.78rem;
	color: var(--forge-muted, #4b5563);
}
.place-review__form input,
.place-review__form select,
.place-review__form textarea {
	width: 100%;
	padding: 0.45rem 0.55rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: 8px;
	background: var(--forge-surface, #fff);
	color: inherit;
	font: inherit;
}
.place-review__form button {
	justify-self: start;
	padding: 0.55rem 1rem;
	border: 1px solid var(--forge-cta, #1a6b5a);
	border-radius: 999px;
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
	font: inherit;
	font-weight: 600;
	cursor: pointer;
}
.place-review__consent {
	grid-template-columns: auto minmax(0, 1fr);
	align-items: start;
	gap: 0.5rem;
}
.place-review__consent input { width: auto; }
.place-review__honeypot {
	position: absolute;
	left: -9999px;
	width: 1px;
	height: 1px;
	overflow: hidden;
}
.place-review__status { margin: 0; font-size: 0.8rem; font-weight: 600; }
@media (max-width: 520px) {
	.place-reviews__row { grid-template-columns: 2.6rem minmax(0, 1fr) 4.8rem; }
}
.place-updated { margin: 0.5rem 0 0; font-size: 0.75rem; color: var(--forge-muted, #4b5563); }

.place-criteria {
	margin: 0 0 1.75rem;
	padding: 1rem 1.1rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
}
.place-criteria h2 { margin: 0 0 0.75rem; font-size: 0.95rem; }
.place-criteria dl { display: grid; gap: 0.5rem; margin: 0; }
.place-criteria__row {
	display: grid;
	grid-template-columns: minmax(6rem, 9rem) minmax(0, 1fr);
	align-items: center;
	gap: 0.75rem;
}
.place-criteria dt { font-size: 0.85rem; }
.place-criteria dd { display: flex; align-items: center; gap: 0.6rem; margin: 0; }
.place-criteria__bar {
	flex: 1 1 auto;
	height: 0.45rem;
	border-radius: 999px;
	background: var(--forge-chip, #eef2f1);
	overflow: hidden;
}
.place-criteria__bar span {
	display: block;
	height: 100%;
	border-radius: inherit;
	background: var(--forge-accent, #1a6b5a);
}
.place-criteria__value {
	min-width: 2.25rem;
	text-align: right;
	font-size: 0.85rem;
	font-variant-numeric: tabular-nums;
}

.place-detail__hero {
	margin: 1.5rem 0 0;
	border-radius: var(--forge-radius, 12px);
	overflow: hidden;
	aspect-ratio: 16 / 9;
	background: var(--forge-card-shade, #eef2f1);
}

.place-detail__hero img { width: 100%; height: 100%; object-fit: cover; display: block; }

.place-detail__body {
	display: grid;
	grid-template-columns: minmax(0, 1fr) minmax(0, 20rem);
	gap: clamp(1.5rem, 4vw, 3rem);
	margin-top: 2rem;
}

@media (max-width: 960px) {
	.place-detail__body { grid-template-columns: minmax(0, 1fr); }
}

.place-facts {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
	gap: 0.9rem 1.5rem;
	margin: 0 0 1.75rem;
	padding: 1.1rem 1.25rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
	background: var(--forge-card, #fff);
}

.place-facts dt {
	font-size: 0.72rem;
	font-weight: 600;
	letter-spacing: 0.07em;
	text-transform: uppercase;
	color: var(--forge-muted, #4b5563);
}

.place-facts dd { margin: 0.2rem 0 0; line-height: 1.5; }
.place-facts__socials { display: flex; flex-wrap: wrap; gap: 0.6rem; }

.place-hours { margin: 0 0 1.75rem; }
.place-hours summary { cursor: pointer; font-weight: 600; }
.place-hours table { margin-top: 0.6rem; border-collapse: collapse; font-size: 0.9rem; }
.place-hours th,
.place-hours td { padding: 0.3rem 0.9rem 0.3rem 0; text-align: left; }
.place-hours th { font-weight: 600; }

.place-prose { line-height: 1.7; }
.place-prose > :first-child { margin-top: 0; }
.place-prose img { max-width: 100%; height: auto; }

.place-note { font-size: 0.875rem; color: var(--forge-muted, #4b5563); }

.place-gallery { margin: 2rem 0; }
.place-gallery ul {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 12rem), 1fr));
	gap: 0.75rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.place-gallery figure { margin: 0; }
.place-gallery img {
	width: 100%;
	aspect-ratio: 4 / 3;
	object-fit: cover;
	border-radius: var(--forge-radius, 8px);
	display: block;
}

.place-map { margin: 2rem 0; }
.place-map iframe {
	width: 100%;
	aspect-ratio: 16 / 10;
	border: 0;
	border-radius: var(--forge-radius, 10px);
}
.place-map__note { margin: 0.5rem 0 0; font-size: 0.85rem; }

.place-providers {
	margin: 0 0 1.5rem;
	padding: 1rem 1.1rem;
	border: 1px solid var(--forge-line, #e5e7eb);
	border-radius: var(--forge-radius, 10px);
}

.place-providers h2 { margin: 0 0 0.6rem; font-size: 0.95rem; }
.place-providers ul { margin: 0; padding: 0; list-style: none; }
.place-providers li + li { margin-top: 0.6rem; }
.place-providers small { display: block; margin-top: 0.25rem; font-size: 0.72rem; color: var(--forge-muted, #4b5563); }

.place-providers__cta {
	display: inline-block;
	padding: 0.5rem 0.9rem;
	border-radius: var(--forge-radius, 6px);
	background: var(--forge-cta, #1a6b5a);
	color: var(--forge-cta-ink, #fff);
	text-decoration: none;
	font-weight: 600;
	font-size: 0.9rem;
}

/* ---- detail aside ---- */

@media (min-width: 961px) {
	.place-detail__aside { position: sticky; top: 1.5rem; align-self: start; }
}

.place-related h2 { margin: 0 0 0.6rem; font-size: 0.95rem; }
.place-related ul { margin: 0; padding: 0; list-style: none; }
.place-related li { border-bottom: 1px solid var(--forge-line, #f0f0f0); }
.place-related li:last-child { border-bottom: 0; }
.place-related__link {
	display: flex;
	align-items: center;
	gap: 0.65rem;
	padding: 0.5rem 0;
	text-decoration: none;
	color: inherit;
}
.place-related__link img,
.place-related__empty {
	width: 3.25rem;
	height: 3.25rem;
	flex: 0 0 auto;
	border-radius: var(--forge-radius, 6px);
	object-fit: cover;
	background: var(--forge-card-shade, #eef2f1);
}
.place-related__body { display: flex; flex-direction: column; gap: 0.15rem; min-width: 0; }
.place-related__title { font-size: 0.9rem; font-weight: 600; }
.place-related__meta { font-size: 0.78rem; color: var(--forge-muted, #4b5563); }

.place-mobile-actions { display: none; }

@media (max-width: 767px) {
	.place-detail { padding-bottom: 5.25rem; }
	.place-mobile-actions {
		position: fixed;
		inset-inline: 0;
		bottom: 0;
		z-index: 40;
		display: flex;
		gap: 0.5rem;
		padding: 0.6rem var(--forge-gutter, 1rem) calc(0.6rem + env(safe-area-inset-bottom));
		background: var(--forge-card, #fff);
		border-top: 1px solid var(--forge-line, #e5e7eb);
	}
	.place-mobile-actions a {
		flex: 1 1 0;
		padding: 0.55rem 0.5rem;
		text-align: center;
		border: 1px solid var(--forge-line, #e5e7eb);
		border-radius: var(--forge-radius, 6px);
		text-decoration: none;
		color: inherit;
		font-size: 0.85rem;
		font-weight: 600;
	}
}
`;

/**
 * The Places preset cache-key helper (Proposal 199).
 *
 * Kept in the generated project (not imported from the forge) so a
 * scaffolded site owns its own build contract.
 */
function placesCacheKeysLib(): string {
	return "// SPDX-License-Identifier: MIT\n/**\n * Cache keys for Astro's experimental incremental static builds (Proposal 199).\n *\n * A key must cover every DATA input the page renders, not only its own record.\n * The module graph covers code; it cannot see related records, facet labels or\n * counts. Include those explicitly.\n */\nimport { createHash } from 'node:crypto';\nimport { loadPlaces } from './places-site.ts';\nimport type { PlacesFacets } from '../forge/places.ts';\n\ninterface Digestable {\n\tdigest?: unknown;\n}\n\n/** A short, stable hash of any number of parts. */\nexport function hashKey( ...parts: unknown[] ): string {\n\tconst hash = createHash( 'sha1' );\n\tfor ( const part of parts ) {\n\t\thash.update( String( part ?? '' ) ).update( String.fromCharCode( 0 ) );\n\t}\n\treturn hash.digest( 'base64url' ).slice( 0, 22 );\n}\n\n/** A content entry's digest plus any extra data it renders. */\nexport function entryKey( entry: Digestable | undefined, ...extra: unknown[] ): string {\n\treturn hashKey( String( entry?.digest ?? '' ), ...extra );\n}\n\n/** An epoch over every place's identity + modification stamp. */\nexport async function placesEpoch(): Promise< string > {\n\tconst records = await loadPlaces();\n\treturn hashKey(\n\t\t...records\n\t\t\t.map( ( record ) => record.slug + ':' + ( record.modified ?? record.id ) )\n\t\t\t.sort(),\n\t);\n}\n\n/** An epoch over the directory's facet labels and counts. */\nexport function facetsEpoch( facets: PlacesFacets ): string {\n\tconst line = ( entry: { value: string; label: string; count: number } ): string =>\n\t\tentry.value + ':' + entry.label + ':' + entry.count;\n\treturn hashKey(\n\t\t...facets.category.map( line ).sort(),\n\t\t...facets.location.map( line ).sort(),\n\t);\n}\n\n/** Alias kept for route readability: the taxonomy IS the facet set here. */\nexport function taxonomyEpoch(): Promise< string > {\n\treturn placesEpoch();\n}\n\n/**\n * A day bucket for pages whose SSR output includes a build-time clock.\n * The Open-now badge is recomputed client-side, but a cached page must not\n * ship a week-old initial state.\n */\nexport function dayBucket(): string {\n\treturn new Date().toISOString().slice( 0, 10 );\n}\n";
}

/**
 * The licence line on a place page (proposal 197 Phase 5).
 *
 * It cites the check, not the scrape: status, the register that was checked and
 * the date. A `stale` record is shown as needing a re-check, never as verified.
 */
function licenceLine(): string {
	return `---
interface Licence {
	status: string;
	number: string;
	type: string;
	state: string;
	expiresAt: string;
	checkedAt: string;
	source: string;
}

interface Props {
	licence: Licence;
}

const { licence } = Astro.props;

const labels: Record< string, string > = {
	verified: 'Cannabis licence verified',
	expired: 'Cannabis licence expired',
	stale: 'Cannabis licence re-check needed',
	rejected: 'Cannabis licence not verified',
};

const label = labels[ licence.status ] ?? 'Cannabis licence';

const checked = licence.checkedAt
	? new Date( licence.checkedAt ).toLocaleDateString( 'en-GB', {
			day: 'numeric',
			month: 'short',
			year: 'numeric',
	  } )
	: '';

const expiry = licence.expiresAt || '';
---

<p class={'place-licence place-licence--' + licence.status}>
	<span class="place-licence__badge">{label}</span>
	{licence.number && (
		<span class="place-licence__number">
			{licence.type ? licence.type + ' · ' : ''}{licence.number}
			{licence.state ? ' · ' + licence.state : ''}
		</span>
	)}
	{expiry && (
		<span class="place-licence__meta">
			{licence.status === 'expired' ? 'Expired ' : 'Expires '}{expiry}
		</span>
	)}
	{checked && licence.source && (
		<a class="place-licence__source" href={licence.source} rel="noopener" target="_blank">
			Checked {checked}
		</a>
	)}
</p>

<style>
	.place-licence {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 0.5rem 0.75rem;
		margin: 0.75rem 0 0;
		font-size: 0.85rem;
	}
	.place-licence__badge {
		font-weight: 700;
		padding: 0.2rem 0.55rem;
		border-radius: 999px;
		border: 1px solid currentColor;
	}
	.place-licence--verified .place-licence__badge { color: #14532d; background: #f0fdf4; }
	.place-licence--expired .place-licence__badge,
	.place-licence--stale .place-licence__badge { color: #78350f; background: #fffbeb; }
	.place-licence--rejected .place-licence__badge { color: #7f1d1d; background: #fef2f2; }
	.place-licence__number { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
	.place-licence__meta, .place-licence__source { color: var(--forge-muted, #4b5563); }
	.place-licence__source { text-decoration: underline; }
</style>
`;
}
