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
export function placesRouteFiles( profile: SiteProfile ): ForgeFile[] {
	const paths = resolvePaths( profile );
	const files: ForgeFile[] = [
		{ path: 'src/lib/places-site.ts', content: siteLib( paths.slug ) },
		{ path: 'src/styles/places.css', content: PLACES_CSS },
		{ path: 'src/components/places/Rating.astro', content: ratingComponent() },
		{ path: 'src/components/places/PlaceCard.astro', content: placeCard() },
		{ path: 'src/components/places/PlaceFacts.astro', content: placeFacts() },
		{ path: 'src/components/places/Gallery.astro', content: gallery() },
		{ path: 'src/components/places/MapEmbed.astro', content: mapEmbed() },
		{ path: 'src/components/places/ProviderLinks.astro', content: providerLinks() },
		{ path: 'src/components/places/Breadcrumbs.astro', content: breadcrumbs() },
		{ path: 'src/components/places/Catalogue.astro', content: catalogue() },
		{ path: 'src/pages/index.astro', content: homePage( paths ) },
		{ path: 'src/pages/places/index.astro', content: catalogueIndex( paths ) },
		{ path: 'src/pages/places/page/[...page].astro', content: cataloguePage( paths ) },
		{ path: 'src/pages/places/[...slug].astro', content: placeDetail( paths ) },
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
				const post: RawPlacePost = {
					id: Number( data.id ),
					slug: String( data.slug ?? entry.id ),
					title: typeof data.title === 'string' ? data.title : '',
					content: { rendered: sanitizeHtml( rawHtml( data.content ), { internalOrigins: [ placesSourceOrigin ] } ) },
					excerpt: { rendered: rawHtml( data.excerpt ) },
					featured_media: Number( data.featured_media ) || 0,
					meta: ( data.meta ?? {} ) as Record< string, unknown >,
					mcp_ai_place_type: numberList( data.mcp_ai_place_type ),
					mcp_ai_place_location: numberList( data.mcp_ai_place_location ),
					mcp_ai_place_tag: numberList( data.mcp_ai_place_tag ),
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
 * \`null\` is a real state — a directory has unrated listings, and rendering
 * zero stars for "no rating yet" is a lie.
 */
interface Props {
	value: number | null;
	count?: number;
}
const { value, count = 0 } = Astro.props;
const percent = value === null ? 0 : Math.max( 0, Math.min( 100, ( value / 5 ) * 100 ) );
const label =
	value === null
		? 'Not yet rated'
		: value.toFixed( 1 ) + ' out of 5' + ( count > 0 ? ', from ' + count + ' reviews' : '' );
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

interface Props {
	record: PlacesRecord;
}
const { record } = Astro.props;
const image = record.gallery[ 0 ] ?? null;
const category = record.categories[ 0 ] ?? null;
const location = record.locations[ 0 ] ?? null;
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
<article class="place-card" data-place-card data-search={haystack}>
	<a class="place-card__media" href={record.url} tabindex="-1" aria-hidden="true">
		{image ? (
			<img src={image} alt="" loading="lazy" decoding="async" width="640" height="420" />
		) : (
			<span class="place-card__empty" aria-hidden="true"></span>
		)}
		{record.details.featured && <span class="place-card__badge">Featured</span>}
	</a>
	<div class="place-card__body">
		{category && <p class="place-card__eyebrow">{category.name}</p>}
		<h3 class="place-card__title"><a href={record.url}>{record.title}</a></h3>
		{record.address && <p class="place-card__address">{record.address}</p>}
		{record.summary && <p class="place-card__summary">{record.summary}</p>}
		<div class="place-card__meta">
			<Rating value={record.rating} count={record.details.reviewsCount} />
			{location && <span class="place-card__location">{location.name}</span>}
		</div>
	</div>
</article>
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
import PlaceCard from './PlaceCard.astro';
import type { PlacesFacets, PlacesRecord } from '../../forge/places.ts';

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
---
<section class="place-shell place-catalogue" aria-labelledby="place-catalogue-title">
	<header class="place-catalogue__head">
		<h1 id="place-catalogue-title">{title}</h1>
		{intro && <p class="place-catalogue__intro">{intro}</p>}
		<p class="place-catalogue__count">{total} place{total === 1 ? '' : 's'}</p>
	</header>

	<div class="place-catalogue__layout">
		<aside class="place-facets" aria-label="Browse places">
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
				<p class="place-search__status" data-place-search-status aria-live="polite"></p>
			</form>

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
				Nothing in this list matches that search. Clear the box to see all {records.length}.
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
		if ( ! form ) return;
		const input = form.querySelector( '[data-place-search-input]' );
		const status = form.querySelector( '[data-place-search-status]' );
		const grid = document.querySelector( '[data-place-grid]' );
		const empty = document.querySelector( '[data-place-empty]' );
		if ( ! input || ! grid ) return;
		const cards = Array.from( grid.querySelectorAll( '[data-place-card]' ) );
		const apply = () => {
			const query = input.value.trim().toLowerCase();
			let visible = 0;
			cards.forEach( ( card ) => {
				const match = ! query || String( card.getAttribute( 'data-search' ) || '' ).includes( query );
				// Hide the grid CELL, not the card: hiding the article leaves an
				// empty grid track occupying space.
				const cell = card.closest( 'li' ) || card;
				cell.hidden = ! match;
				if ( match ) visible += 1;
			} );
			if ( status ) {
				status.textContent = query ? visible + ' of ' + cards.length + ' shown' : '';
			}
			if ( empty ) empty.hidden = visible > 0;
		};
		input.addEventListener( 'input', apply );
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );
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
			<p><a class="place-cta" href={basePath + '/'}>Browse all {records.length} places</a></p>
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
import { placeSchemaType } from '../../forge/places.ts';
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
	'@type': 'ItemList',
	name: 'Places',
	numberOfItems: records.length,
	itemListElement: records.slice( 0, 50 ).map( ( record, index ) => ( {
		'@type': 'ListItem',
		position: index + 1,
		item: {
			'@type': placeSchemaType( record.categories[ 0 ]?.slug ?? '', record.type, placesConfig ),
			name: record.title,
			url: new URL( record.url, Astro.site ?? Astro.url ).toString(),
		},
	} ) ),
};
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

export async function getStaticPaths() {
	const { records } = await catalogue();
	const totalPages = Math.max( 1, Math.ceil( records.length / PLACES_PER_PAGE ) );
	// Page 1 is ${ paths.base }/; this route owns 2..N only. A paginate() helper
	// would also emit /${ paths.base.replace( /^\//, '' ) }/page/ for page 1, which
	// duplicates the catalogue index.
	return Array.from( { length: Math.max( 0, totalPages - 1 ) }, ( _, index ) => {
		const page = index + 2;
		return {
			params: { page: String( page ) },
			props: { page, totalPages },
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
	/>
</Base>
`;
}

function placeDetail( paths: PlacesPaths ): string {
	return `---
// The place page — facts, hours, a map, partner links and structured data.
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Breadcrumbs from '../../components/places/Breadcrumbs.astro';
import Gallery from '../../components/places/Gallery.astro';
import MapEmbed from '../../components/places/MapEmbed.astro';
import PlaceFacts from '../../components/places/PlaceFacts.astro';
import ProviderLinks from '../../components/places/ProviderLinks.astro';
import Rating from '../../components/places/Rating.astro';
import { loadPlaces, providersFor, relatedTo } from '../../lib/places-site.ts';
import {
	openingHoursSpecification,
	placePriceRange,
	placeSchemaType,
} from '../../forge/places.ts';

// The catalogue is a BUILD-TIME artefact (a content collection), and Astro does
// not run getStaticPaths for an on-demand route in a server build — the route
// then renders with EMPTY props. Prerendering restores the build-time contract.
export const prerender = true;

export async function getStaticPaths() {
	const records = await loadPlaces();
	// ONE URL per place: <base>/<slug>/. The legacy /attraction/<slug>/ URLs are
	// 301s generated from the profile's collection (canonicalPath: 'slug').
	return records.map( ( record ) => ( { params: { slug: record.slug }, props: { record } } ) );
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
<Base title={record.title + ' | ' + siteName} description={record.summary} canonical={canonical}>
	<article class="place-shell place-detail">
		<Breadcrumbs trail={trail} />

		<header class="place-detail__head">
			{category && <p class="place-eyebrow">{category.name}</p>}
			<h1>{record.title}</h1>
			{location && <p class="place-detail__location">{location.name}</p>}
			<div class="place-detail__meta">
				<Rating value={record.rating} count={record.details.reviewsCount} />
				{record.details.views > 0 && <span>{record.details.views} views</span>}
			</div>
			{record.details.featured && <p class="place-badge">Featured listing</p>}
		</header>

		{record.gallery.length > 0 && (
			<div class="place-detail__hero">
				<img
					src={record.gallery[ 0 ]}
					alt={record.title}
					loading="eager"
					decoding="async"
					width="1200"
					height="800"
				/>
			</div>
		)}

		<div class="place-detail__body">
			<div class="place-detail__main">
				<PlaceFacts record={record} />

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
									<a href={other.url}>{other.title}</a>
									<span>{other.categories[ 0 ]?.name ?? other.type ?? ''}</span>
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
	</article>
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
import { placeLandings } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';

export async function getStaticPaths() {
	const { records } = await catalogue();
	// ONE landing per NON-EMPTY category. placeLandings() derives the set from the
	// records themselves, so a facet cross-product can never create a thin page.
	return placeLandings( records, placesConfig )
		.filter( ( landing ) => landing.kind === 'category' )
		.map( ( landing ) => ( { params: { category: landing.slug }, props: { landing } } ) );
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
	/>
</Base>
`;
}

function locationLanding( paths: PlacesPaths ): string {
	return `---
import Base from '../../layouts/Base.astro';
import '../../styles/places.css';
import Catalogue from '../../components/places/Catalogue.astro';
import { catalogue, placesFor } from '../../lib/places-site.ts';
import { placeLandings } from '../../forge/places.ts';
import { placesConfig } from '../../lib/places.generated.ts';

export async function getStaticPaths() {
	const { records } = await catalogue();
	return placeLandings( records, placesConfig )
		.filter( ( landing ) => landing.kind === 'location' )
		.map( ( landing ) => ( { params: { location: landing.slug }, props: { landing } } ) );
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
		activeLocation={landing.slug}
		page={1}
		totalPages={1}
	/>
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

.place-card__badge {
	position: absolute;
	top: 0.6rem;
	left: 0.6rem;
	padding: 0.2rem 0.5rem;
	border-radius: 999px;
	background: var(--forge-accent, #1a6b5a);
	color: #fff;
	font: 600 0.7rem / 1.4 var(--forge-font-ui, system-ui);
	text-transform: uppercase;
	letter-spacing: 0.05em;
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

.place-related h2 { margin: 0 0 0.6rem; font-size: 0.95rem; }
.place-related ul { margin: 0; padding: 0; list-style: none; }
.place-related li {
	display: flex;
	justify-content: space-between;
	gap: 0.5rem;
	padding: 0.4rem 0;
	border-bottom: 1px solid var(--forge-line, #f0f0f0);
	font-size: 0.9rem;
}
.place-related li span { color: var(--forge-muted, #4b5563); font-size: 0.8rem; }
`;
