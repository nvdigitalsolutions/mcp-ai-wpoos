// SPDX-License-Identifier: MIT
/**
 * @fileoverview The `places` preset and its generated artifacts.
 *
 * The preset is the gate: a profile without `places` must produce byte-identical
 * output to today's rebuild, so every assertion here is about the Places branch
 * specifically — what it adds, and what it refuses to duplicate.
 */

import { describe, expect, it } from 'vitest';

import {
	applyPresetToProfile,
	PLACES_COLLECTION,
	PLACES_PASSTHROUGH_FIELDS,
	PLACES_PROFILE_DEFAULTS,
	PLACES_REQUIRED_FIELDS,
	presetCatalogue,
	PRESETS,
	suggestPreset,
} from '../lib/presets.ts';
import {
	derivePlacesTaxonomyRestBases,
	PLACES_CONFIG_PATH,
	placesCollection,
	placesScaffoldWarnings,
	placesTaxonomyBases,
	renderPlacesGenerated,
} from '../lib/places-scaffold.ts';
import { placesRouteFiles } from '../lib/places-ui.ts';
import type { SiteProfile } from '../lib/types.ts';

const profile = ( over: Partial< SiteProfile > = {} ): SiteProfile => ( {
	url: 'https://directory.example',
	name: 'Example Directory',
	collections: [ { slug: 'posts', restBase: 'wp/v2/posts', fields: [ 'id' ] } ],
	...over,
} );

const discovered = ( slug: string, restBase: string ) => ( {
	slug,
	restBase,
	fields: [ 'id' ],
	kind: 'post' as const,
	count: 1,
	optional: false,
} );

describe( 'the places preset', () => {
	it( 'is registered with a catalogue entry', () => {
		expect( PRESETS.places.name ).toBe( 'places' );
		expect( PRESETS.places.render ).toBe( 'static' );
		// A directory is browsed by facet and landing, never subscribed to.
		expect( PRESETS.places.surfaces.feed ).toBe( false );
		expect( PRESETS.places.surfaces.search ).toBe( true );
		expect( PRESETS.places.variants ).toEqual( [] );
	} );

	it( 'appears in the guidance catalogue', () => {
		const entry = presetCatalogue().find( ( row ) => row.id === 'places' );
		expect( entry ).toBeDefined();
		expect( entry?.bestFor ).toContain( 'Directories' );
		expect( entry?.surfaces ).not.toContain( 'feed' );
	} );
} );

describe( 'suggestPreset', () => {
	it( 'detects the toolkit CPT from the REST base', () => {
		expect(
			suggestPreset( { woocommerce: false, collections: [ discovered( 'mcp_ai_place', 'wp/v2/mcp_ai_place' ) ] } ),
		).toBe( 'places' );
	} );

	it( 'detects it from the slug when the base is rewritten', () => {
		expect( suggestPreset( { woocommerce: false, collections: [ discovered( 'place', 'acme/v1/places' ) ] } ) ).toBe( 'places' );
	} );

	it( 'lets a place directory outrank commerce', () => {
		expect(
			suggestPreset( {
				woocommerce: true,
				collections: [ discovered( 'products', 'wc/v3/products' ), discovered( 'mcp_ai_place', 'wp/v2/mcp_ai_place' ) ],
			} ),
		).toBe( 'places' );
	} );

	it( 'still lets an ECA catalogue outrank a place directory', () => {
		expect(
			suggestPreset( {
				woocommerce: false,
				collections: [ discovered( 'mcp_ai_place', 'wp/v2/mcp_ai_place' ), discovered( 'mcp_ai_eca', 'wp/v2/mcp_ai_eca' ) ],
			} ),
		).toBe( 'eca' );
	} );
} );

describe( 'applyPresetToProfile', () => {
	it( 'adds the places collection and the structural profile block', () => {
		const applied = applyPresetToProfile( profile(), 'places' );
		const collection = applied.collections.find( ( entry ) => entry.slug === 'places' );
		expect( collection ).toEqual( PLACES_COLLECTION );
		expect( applied.places ).toEqual( PLACES_PROFILE_DEFAULTS );
	} );

	it( 'repairs a discovered collection instead of trusting its fields', () => {
		const applied = applyPresetToProfile(
			profile( { collections: [ discovered( 'mcp_ai_place', 'wp/v2/mcp_ai_place' ) ] } ),
			'places',
		);
		const collection = placesCollection( applied );
		expect( collection.slug ).toBe( 'mcp_ai_place' );
		expect( collection.basePath ).toBe( '/places' );
		expect( collection.canonicalPath ).toBe( 'slug' );
		for ( const field of PLACES_REQUIRED_FIELDS ) {
			expect( collection.fields ).toContain( field );
		}
		for ( const field of PLACES_PASSTHROUGH_FIELDS ) {
			expect( collection.passthrough ).toContain( field );
		}
	} );

	it( 'prunes commerce — a directory sells through a partner, not a cart', () => {
		const applied = applyPresetToProfile(
			profile( { collections: [ discovered( 'products', 'wc/v3/products' ) ] } ),
			'places',
		);
		expect( applied.collections.some( ( entry ) => entry.slug === 'products' ) ).toBe( false );
	} );

	it( 'keeps a place directory as a place directory on re-apply', () => {
		const once = applyPresetToProfile( profile(), 'places' );
		const twice = applyPresetToProfile( once, 'places' );
		expect( twice.collections.filter( ( entry ) => entry.slug === 'places' ) ).toHaveLength( 1 );
	} );
} );

describe( 'taxonomy bases', () => {
	it( 'derives the three facet taxonomies from the post type', () => {
		expect( derivePlacesTaxonomyRestBases( 'wp/v2/mcp_ai_place' ) ).toEqual( {
			type: 'wp/v2/mcp_ai_place_type',
			location: 'wp/v2/mcp_ai_place_location',
			tag: 'wp/v2/mcp_ai_place_tag',
		} );
	} );

	it( 'returns empty bases for a non-wp/v2 source', () => {
		expect( derivePlacesTaxonomyRestBases( 'acme/v1/places' ) ).toEqual( { type: '', location: '', tag: '' } );
	} );

	it( 'lets the profile override one base without losing the others', () => {
		const bases = placesTaxonomyBases( {
			...profile(),
			places: { taxonomyRestBase: { location: 'wp/v2/region' } },
		} );
		expect( bases.location ).toBe( 'wp/v2/region' );
		expect( bases.type ).toBe( 'wp/v2/mcp_ai_place_type' );
	} );
} );

describe( 'renderPlacesGenerated', () => {
	const source = renderPlacesGenerated( {
		...profile(),
		places: {
			siteName: 'Example Directory',
			country: 'JM',
			currency: 'JMD',
			currencySymbol: 'J$',
			basePath: '/places',
			categoryBasePath: '/what-to-do',
			locationBasePath: '/where-to-go',
			schemaTypes: { restaurant: 'Restaurant' },
			providers: { booking: { affiliateId: '7938332' } },
		},
	} );

	it( 'emits the site config with normalised base paths', () => {
		expect( source ).toContain( '// places.generated.ts' );
		expect( PLACES_CONFIG_PATH ).toBe( 'src/lib/places.generated.ts' );
		expect( source ).toContain( 'export const placesBasePath = "/places";' );
		expect( source ).toContain( 'export const placesCategoryBasePath = "/what-to-do";' );
		expect( source ).toContain( 'export const placesLocationBasePath = "/where-to-go";' );
		expect( source ).toContain( '"country": "JM"' );
		expect( source ).toContain( '"affiliateId": "7938332"' );
		// The declared origin is the CMS, never the public origin.
		expect( source ).toContain( 'export const placesSourceOrigin = "https://directory.example";' );
	} );

	it( 'trims trailing slashes and fills in a missing site name from the profile', () => {
		const generated = renderPlacesGenerated( {
			...profile(),
			places: { basePath: '/places/', categoryBasePath: 'eat/' },
		} );
		expect( generated ).toContain( 'export const placesBasePath = "/places";' );
		expect( generated ).toContain( 'export const placesCategoryBasePath = "/eat";' );
		expect( generated ).toContain( '"siteName": "Example Directory"' );
	} );

	it( 'carries the taxonomy reader and never an undefined placeholder', () => {
		expect( source ).toContain( 'export function placesTerms()' );
		expect( source ).not.toContain( 'undefined' );
	} );
} );

describe( 'placesScaffoldWarnings', () => {
	it( 'warns when the collection and the routes disagree on the base path', () => {
		const warnings = placesScaffoldWarnings( {
			...profile(),
			places: { basePath: '/eat' },
			collections: [ { ...PLACES_COLLECTION, basePath: '/places' } ],
		} as SiteProfile );
		expect( warnings.join( '\n' ) ).toContain( 'disagrees with places.basePath' );
	} );

	it( 'warns when the nav strands the catalogue', () => {
		const warnings = placesScaffoldWarnings( {
			...profile(),
			places: { basePath: '/places', country: 'JM' },
			collections: [ PLACES_COLLECTION ],
			design: { chrome: { nav: [ { label: 'Home', href: '/' } ] } },
		} as SiteProfile );
		expect( warnings.join( '\n' ) ).toContain( 'header nav has no link to /places/' );
	} );

	it( 'warns on an empty location facet and a missing country', () => {
		const warnings = placesScaffoldWarnings( {
			...profile( { collections: [ { ...PLACES_COLLECTION, restBase: 'acme/v1/places' } ] } ),
			places: { basePath: '/places' },
		} as SiteProfile );
		const joined = warnings.join( '\n' );
		expect( joined ).toContain( 'no location taxonomy' );
		expect( joined ).toContain( 'no `places.country`' );
	} );

	it( 'warns on a tracking id with no parameter name', () => {
		const warnings = placesScaffoldWarnings( {
			...profile( { collections: [ PLACES_COLLECTION ] } ),
			places: { country: 'JM', providers: { ubereats: { affiliateId: 'aff-1' } } },
		} );
		expect( warnings.join( '\n' ) ).toContain( 'without `affiliateParam`' );
	} );

	it( 'is silent for a complete profile', () => {
		expect(
			placesScaffoldWarnings( {
				...profile( { collections: [ PLACES_COLLECTION ] } ),
				places: { country: 'JM', basePath: '/places' },
			} ),
		).toEqual( [] );
	} );
} );

describe( 'placesRouteFiles', () => {
	const paths = ( over: Partial< NonNullable< SiteProfile[ 'places' ] > > = {} ) => ( {
		...profile( { collections: [ PLACES_COLLECTION ] } ),
		places: { basePath: '/places', country: 'JM', ...over },
	} ) as SiteProfile;

	const byPath = ( profile: SiteProfile ) =>
		new Map( placesRouteFiles( profile ).map( ( file ) => [ file.path, file.content ] ) );

	it( 'emits the catalogue, the detail route and both landing families', () => {
		const files = byPath( paths() );
		expect( files.has( 'src/pages/places/index.astro' ) ).toBe( true );
		expect( files.has( 'src/pages/places/[...slug].astro' ) ).toBe( true );
		expect( files.has( 'src/pages/what-to-do/[category].astro' ) ).toBe( true );
		expect( files.has( 'src/pages/where-to-go/[location].astro' ) ).toBe( true );
		expect( files.has( 'src/pages/places-index.json.ts' ) ).toBe( true );
		expect( files.has( 'src/pages/sitemap-places.xml.ts' ) ).toBe( true );
		expect( files.has( 'src/lib/places-site.ts' ) ).toBe( true );
	} );

	it( 'omits the location landing and facet when locations are hidden', () => {
		const files = byPath( paths( { hideLocations: true } ) );
		expect( files.has( 'src/pages/where-to-go/[location].astro' ) ).toBe( false );
		expect( files.get( 'src/pages/places/index.astro' ) ).toContain( 'hideLocations={true}' );
	} );

	it( 'prerenders every Astro page', () => {
		for ( const [ path, content ] of byPath( paths() ) ) {
			if ( ! path.endsWith( '.astro' ) ) continue;
			expect( content, path ).toContain( 'export const prerender = true;' );
		}
	} );

	it( 'never leaks a generator placeholder into the generated code', () => {
		for ( const [ path, content ] of byPath( paths() ) ) {
			expect( content, path ).not.toContain( '${' );
		}
	} );

	it( 'keeps Tripadvisor and booking CTAs in separate sections', () => {
		const component = byPath( paths() ).get( 'src/components/places/ProviderLinks.astro' ) as string;
		expect( component ).toContain( 'place-providers--reviews' );
		expect( component ).toContain( 'place-providers--commercial' );
		// The two groups must never be concatenated into one list.
		expect( component ).not.toContain( 'groups.reviews.concat' );
	} );

	it( 'renders the same site for an unmeasured profile but with default paths', () => {
		const files = byPath( { ...profile( { collections: [ PLACES_COLLECTION ] } ), places: undefined } as SiteProfile );
		// placesRouteFiles is only reached when the profile has a places block; a
		// direct call still resolves the defaults rather than emitting "/undefined".
		expect( files.get( 'src/pages/places/index.astro' ) ).toContain( '"/places"' );
	} );
} );
