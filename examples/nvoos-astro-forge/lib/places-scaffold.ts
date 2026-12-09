// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Places preset's generated artifacts (the ECA sibling).
 *
 * Two artifacts, both a pure function of the profile:
 *
 *   src/forge/places.ts          the `nvoos-places/v1` normaliser. Vendored in
 *                                every project by FORGE_LIB_FILES (types.ts
 *                                imports its config type), so nothing here
 *                                copies it — the constant below just names the
 *                                path for tests and diagnostics.
 *   src/lib/places.generated.ts  this site's config: base paths, country,
 *                                currency, schema types, partner ids — plus the
 *                                taxonomy reader.
 *
 * The taxonomy reader exists for the same reason the ECA one does: the three
 * facet taxonomies travel as ID ARRAYS (`mcp_ai_place_type: [12, 14]`). A card
 * that renders "12" instead of "Restaurant" is a bug, so the names are fetched
 * once per build and cached in module scope.
 */

import type { SiteProfile } from './types.ts';
import {
	PLACES_COLLECTION,
	PLACES_PASSTHROUGH_FIELDS,
	PLACES_PROFILE_DEFAULTS,
	PLACES_REQUIRED_FIELDS,
	withRequiredFields,
} from './presets.ts';
import { normalizeBasePath, PLACES_DEFAULTS } from './places.ts';

/** Path of the generated config module, relative to the project root. */
export const PLACES_CONFIG_PATH = 'src/lib/places.generated.ts';

/** Path of the vendored normaliser, relative to the project root. */
export const PLACES_VENDORED_PATH = 'src/forge/places.ts';

/** The three facet taxonomies whose names the build must resolve. */
export interface PlacesTaxonomyBases {
	type: string;
	location: string;
	tag: string;
}

/**
 * Derive the facet taxonomy REST bases from the post type's base.
 *
 * The toolkit registers `mcp_ai_place_type`, `mcp_ai_place_location` and
 * `mcp_ai_place_tag` alongside `mcp_ai_place`, so the suffixes are derivable.
 * An operator can override any of them on `profile.places.taxonomyRestBase`
 * when a site renamed a taxonomy.
 */
export function derivePlacesTaxonomyRestBases( restBase: string ): PlacesTaxonomyBases {
	if ( ! restBase.startsWith( 'wp/v2/' ) ) return { type: '', location: '', tag: '' };
	const postType = restBase.slice( 'wp/v2/'.length );
	if ( ! postType ) return { type: '', location: '', tag: '' };
	return {
		type: 'wp/v2/' + postType + '_type',
		location: 'wp/v2/' + postType + '_location',
		tag: 'wp/v2/' + postType + '_tag',
	};
}

/** The collection the Places preset ensures, or the profile's own places entry. */
export function placesCollection( profile: SiteProfile ) {
	const found =
		profile.collections.find(
			( collection ) =>
				collection.slug === PLACES_COLLECTION.slug || /^wp\/v2\/mcp_ai_place$/.test( collection.restBase ),
		) ?? PLACES_COLLECTION;
	// The preset owns this contract: `meta` is every fact (address, coordinates,
	// hours, rating, gallery, partner URLs) and the three taxonomies are the
	// browse facets. Merge them in so a hand-authored or discovered profile
	// cannot ship a directory of names with no data.
	return {
		...found,
		fields: withRequiredFields( found.fields ?? [], PLACES_REQUIRED_FIELDS ),
		passthrough: [ ...new Set( [ ...( found.passthrough ?? [] ), ...PLACES_PASSTHROUGH_FIELDS ] ) ],
	};
}

/** The resolved taxonomy bases for a profile. */
export function placesTaxonomyBases( profile: SiteProfile ): PlacesTaxonomyBases {
	const derived = derivePlacesTaxonomyRestBases( placesCollection( profile ).restBase );
	const override = profile.places?.taxonomyRestBase ?? {};
	return {
		type: override.type ?? derived.type,
		location: override.location ?? derived.location,
		tag: override.tag ?? derived.tag,
	};
}

/**
 * Warnings a Places profile needs before it builds.
 *
 * Each line is a real launch trap — a redirect map pointed at a URL the routes
 * never emit, a facet that silently disappears, a partner link that renders
 * without its tracking id. All are correct behaviour, all are surprising.
 */
export function placesScaffoldWarnings( profile: SiteProfile ): string[] {
	if ( ! profile.places ) return [];
	const warnings: string[] = [];
	const places = profile.places;
	const collection = placesCollection( profile );

	// The routes and the redirect map must agree on where a place lives.
	const placesBase = normalizeBasePath( places.basePath, PLACES_DEFAULTS.basePath );
	const collectionBase = ( collection.basePath ?? `/${ collection.slug }` ).replace( /\/+$/, '' );
	if ( collectionBase !== placesBase ) {
		warnings.push(
			`Places: the collection basePath (${ collectionBase }) disagrees with places.basePath (${ placesBase }) — routes and the redirect map would target different URLs.`,
		);
	}

	// The catalogue is the site's primary surface; a measured nav that omits it
	// strands every place behind the home page.
	const nav = profile.design?.chrome?.nav ?? [];
	if ( nav.length > 0 && placesBase !== '/' ) {
		const linksCatalogue = nav.some( ( entry ) => {
			try {
				const path = new URL( String( entry.href ?? '' ), 'https://nav.invalid' ).pathname.replace( /\/+$/, '' );
				return path === placesBase;
			} catch {
				return false;
			}
		} );
		if ( ! linksCatalogue ) {
			warnings.push(
				`Places: the header nav has no link to ${ placesBase }/ — place pages are only reachable from the home page. Add a Places entry to design.chrome.nav.`,
			);
		}
	}

	// A location facet with no taxonomy behind it renders an empty filter rail.
	const { location } = placesTaxonomyBases( profile );
	if ( ! location && ! places.hideLocations ) {
		warnings.push(
			'Places: no location taxonomy is derivable and `places.hideLocations` is not set — the location facet would render empty. Set places.hideLocations: true or provide taxonomyRestBase.location.',
		);
	}

	if ( ! places.country ) {
		warnings.push(
			'Places: no `places.country` — structured data emits an address with no `addressCountry`, and Google requires an address on a LocalBusiness. Set the ISO 3166-1 alpha-2 code.',
		);
	}

	// The Open-now signal is deliberately withheld without a zone: the build
	// machine's clock is not the listing's clock.
	if ( ! places.timezone ) {
		warnings.push(
			'Places: no `places.timezone` — the Open-now badge and filter are omitted rather than guessed from the build machine. Set an IANA zone such as America/Jamaica.',
		);
	}

	// A review form without a reachable bridge is a dead submit button.
	const reviews = places.reviews;
	if ( reviews?.formId ) {
		const reachable = profile.forms?.delivery === 'direct' || Boolean( profile.forms?.endpoint );
		if ( ! reachable ) {
			warnings.push(
				'Places: `places.reviews.formId` is set but the site has no forms endpoint — the review form will not render. Configure forms.delivery: "direct" or forms.endpoint.',
			);
		}
	}
	if (
		reviews?.policyUrl &&
		! /^https?:\/\//i.test( reviews.policyUrl ) &&
		! reviews.policyUrl.startsWith( '/' )
	) {
		warnings.push(
			'Places: `places.reviews.policyUrl` must be an http(s) URL or a site-relative path — the consent link would otherwise be dead.',
		);
	}
	if ( places.mapTileUrl && ! /^(?:https?:\/\/|\/)/i.test( places.mapTileUrl ) ) {
		warnings.push(
			'Places: `places.mapTileUrl` must be an http(s) URL template or a site-relative path — the catalogue map falls back to OpenStreetMap.',
		);
	}
	if ( places.mapTileUrl && ! places.mapAttribution ) {
		warnings.push(
			'Places: `places.mapTileUrl` is set without `places.mapAttribution` — most tile providers require visible attribution. Set the attribution text the provider requires.',
		);
	}

	// A tracking id with no param name is silently dropped by design.
	const ubereats = places.providers?.ubereats;
	if ( ubereats?.affiliateId && ! ubereats?.affiliateParam ) {
		warnings.push(
			'Places: `providers.ubereats.affiliateId` is set without `affiliateParam` — the id is not appended, because the parameter name is market-dependent. Set both or neither.',
		);
	}
	if ( ubereats?.affiliateParam && ! /^[a-z0-9_]+$/i.test( ubereats.affiliateParam ) ) {
		warnings.push(
			`Places: providers.ubereats.affiliateParam "${ ubereats.affiliateParam }" is not a valid query-parameter name — the tracking id will not be appended.`,
		);
	}
	if ( places.providers?.booking?.currency && ! /^[A-Za-z]{3}$/.test( places.providers.booking.currency ) ) {
		warnings.push(
			`Places: providers.booking.currency "${ places.providers.booking.currency }" is not an ISO 4217 code — it will be omitted from Booking.com deep links.`,
		);
	}

	return warnings;
}

/** Render `src/lib/places.generated.ts`. */
export function renderPlacesGenerated( profile: SiteProfile ): string {
	const collection = placesCollection( profile );
	const places = { ...PLACES_PROFILE_DEFAULTS, ...( profile.places ?? {} ) };
	const basePath = normalizeBasePath( places.basePath, PLACES_DEFAULTS.basePath );
	const categoryBasePath = normalizeBasePath( places.categoryBasePath, PLACES_DEFAULTS.categoryBasePath );
	const locationBasePath = normalizeBasePath( places.locationBasePath, PLACES_DEFAULTS.locationBasePath );
	const sourceOrigin = profile.url.replace( /\/+$/, '' );
	const taxonomy = placesTaxonomyBases( profile );

	const config = { ...places, basePath, categoryBasePath, locationBasePath };
	if ( ! config.siteName ) config.siteName = profile.name;
	for ( const key of Object.keys( config ) as Array< keyof typeof config > ) {
		if ( config[ key ] === undefined ) delete config[ key ];
	}

	return [
		'// places.generated.ts — generated by nvoos-astro-forge;',
		'// edits here are overwritten on re-scaffold. The site config lives on the',
		'// forge profile (`places:`), not in this file.',
		"import type { ForgePlaces, PlacesTermRef } from '../forge/places.ts';",
		'',
		"/** This site's Places configuration — paths, locale, schema types, partners. */",
		'export const placesConfig: ForgePlaces = ' + JSON.stringify( config, null, '\t' ) + ';',
		'',
		'/** Catalogue URL prefix. */',
		'export const placesBasePath = ' + JSON.stringify( basePath ) + ';',
		'',
		'/** Category landing prefix (the directory\'s "what to do" axis). */',
		'export const placesCategoryBasePath = ' + JSON.stringify( categoryBasePath ) + ';',
		'',
		'/** Location landing prefix (the directory\'s "where to go" axis). */',
		'export const placesLocationBasePath = ' + JSON.stringify( locationBasePath ) + ';',
		'',
		'/** The CMS origin records are READ from — never the public origin. */',
		'export const placesSourceOrigin = ' + JSON.stringify( sourceOrigin ) + ';',
		'',
		'/** REST base of the place collection. */',
		'export const placesRestBase = ' + JSON.stringify( collection.restBase ) + ';',
		'',
		'/** REST bases of the three facet taxonomies (empty when not derivable). */',
		'export const placesTaxonomy = ' + JSON.stringify( taxonomy, null, '\t' ) + ';',
		'',
		'/** Term lists keyed by facet. */',
		'export interface PlacesTermMap {',
		'\ttypes: PlacesTermRef[];',
		'\tlocations: PlacesTermRef[];',
		'\ttags: PlacesTermRef[];',
		'}',
		'',
		'let termsPromise: Promise< PlacesTermMap > | null = null;',
		'',
		'async function fetchTerms( restBase: string ): Promise< PlacesTermRef[] > {',
		'\tif ( ! restBase ) return [];',
		'\tconst username = import.meta.env.WP_APPLICATION_USER;',
		'\tconst password = import.meta.env.WP_APPLICATION_PASSWORD;',
		'\tconst headers: Record< string, string > = { accept: "application/json" };',
		'\tif ( username && password ) {',
		'\t\theaders.authorization = "Basic " + Buffer.from( username + ":" + password ).toString( "base64" );',
		'\t}',
		'\ttry {',
		'\t\tconst response = await fetch( placesSourceOrigin + "/wp-json/" + restBase + "?per_page=100&_fields=id,name,slug", { headers } );',
		'\t\tif ( ! response.ok ) {',
		'\t\t\tconsole.warn( "[places] taxonomy " + restBase + " answered " + response.status + " — facet labels are unavailable." );',
		'\t\t\treturn [];',
		'\t\t}',
		'\t\tconst body = ( await response.json() ) as Array< { id?: number; name?: string; slug?: string } >;',
		'\t\treturn body',
		'\t\t\t.filter( ( term ) => typeof term.id === "number" && typeof term.name === "string" && typeof term.slug === "string" )',
		'\t\t\t.map( ( term ) => ( { id: term.id as number, name: term.name as string, slug: term.slug as string } ) );',
		'\t} catch ( error ) {',
		'\t\tconsole.warn( "[places] taxonomy fetch failed — facet labels are unavailable: " + String( error ) );',
		'\t\treturn [];',
		'\t}',
		'}',
		'',
		'/**',
		' * Facet taxonomy terms, fetched once per build.',
		' *',
		' * A failure degrades to ID-less roles (the record then has no category) and',
		' * is logged — a missing label must never fail a build, but it must never be',
		' * silent either.',
		' */',
		'export function placesTerms(): Promise< PlacesTermMap > {',
		'\tif ( ! termsPromise ) {',
		'\t\ttermsPromise = ( async () => {',
		'\t\t\tconst [ types, locations, tags ] = await Promise.all( [',
		'\t\t\t\tfetchTerms( placesTaxonomy.type ),',
		'\t\t\t\tfetchTerms( placesTaxonomy.location ),',
		'\t\t\t\tfetchTerms( placesTaxonomy.tag ),',
		'\t\t\t] );',
		'\t\t\treturn { types, locations, tags };',
		'\t\t} )();',
		'\t}',
		'\treturn termsPromise;',
		'}',
		'',
	].join( '\n' );
}
