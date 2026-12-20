// SPDX-License-Identifier: MIT
/**
 * @fileoverview The `eca` preset and its generated artifacts (Proposal 163 §P1).
 *
 * The preset is the gate: a profile without `eca` must produce byte-identical
 * output to today's blog rebuild, so every assertion here is about the ECA
 * branch specifically — what it adds, and what it refuses to duplicate.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';

import {
	ECA_COLLECTION,
	ECA_PASSTHROUGH_FIELDS,
	ECA_PROFILE_DEFAULTS,
	ECA_REQUIRED_FIELDS,
	applyPresetToProfile,
	presetCatalogue,
	PRESETS,
	suggestPreset,
} from '../lib/presets.ts';
import {
	deriveTaxonomyRestBase,
	ECA_CONFIG_PATH,
	ECA_VENDORED_PATH,
	ecaCollection,
	ecaScaffoldWarnings,
	renderEcaGenerated,
} from '../lib/eca-scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { resolveContactBlock } from '../lib/scaffold.ts';
import { ECA_ON_DEMAND_ROUTES, ecaRouteFiles, type ForgeFile } from '../lib/eca-ui.ts';

const profile = ( over: Partial< SiteProfile > = {} ): SiteProfile => ( {
	url: 'https://eca.directory',
	collections: [ { slug: 'posts', restBase: 'wp/v2/posts', fields: [ 'id' ] } ],
	...over,
} );

const discovered = ( slug: string, restBase: string, kind: 'post' | 'page' | 'product' ) => ( {
	slug,
	restBase,
	kind,
	count: 1,
	optional: false,
} );

const ECA_DISCOVERED = [ discovered( 'posts', 'wp/v2/posts', 'post' ), discovered( 'mcp_ai_eca', 'wp/v2/mcp_ai_eca', 'post' ) ];

describe( 'the eca preset', () => {
	it( 'is registered with a catalogue entry', () => {
		expect( PRESETS.eca.name ).toBe( 'eca' );
		expect( PRESETS.eca.render ).toBe( 'static' );
		// A catalogue is browsed by facet, never subscribed to.
		expect( PRESETS.eca.surfaces.feed ).toBe( false );
		expect( PRESETS.eca.surfaces.search ).toBe( true );
	} );

	it( 'appears in the guidance catalogue', () => {
		const entry = presetCatalogue().find( ( row ) => row.id === 'eca' );
		expect( entry ).toBeDefined();
		expect( entry?.bestFor ).toContain( 'extra-curricular' );
		expect( entry?.surfaces ).not.toContain( 'feed' );
	} );

	it( 'invents no variant — there is no measured activity layout to offer', () => {
		expect( PRESETS.eca.variants ).toEqual( [] );
	} );
} );

describe( 'suggestPreset', () => {
	it( 'detects the toolkit CPT from the REST base', () => {
		expect( suggestPreset( { woocommerce: false, collections: ECA_DISCOVERED } ) ).toBe( 'eca' );
	} );

	it( 'detects it from the slug when the base is rewritten', () => {
		expect(
			suggestPreset( { woocommerce: false, collections: [ discovered( 'mcp_ai_eca', 'mcp-ai/v1/eca', 'post' ) ] } ),
		).toBe( 'eca' );
	} );

	it( 'outranks commerce — a school with a shop is still an ECA site', () => {
		expect(
			suggestPreset( {
				woocommerce: true,
				collections: [ ...ECA_DISCOVERED, discovered( 'products', 'wc/v3/products', 'product' ) ],
			} ),
		).toBe( 'eca' );
	} );

	it( 'falls back to the existing precedence otherwise', () => {
		expect( suggestPreset( { woocommerce: true, collections: [ discovered( 'products', 'wc/v3/products', 'product' ) ] } ) ).toBe(
			'storefront',
		);
		expect( suggestPreset( { woocommerce: false, collections: [ discovered( 'posts', 'wp/v2/posts', 'post' ) ] } ) ).toBe( 'blog' );
	} );
} );

describe( 'applyPresetToProfile( eca )', () => {
	it( 'adds the activities collection', () => {
		const applied = applyPresetToProfile( profile(), 'eca' );
		const activities = applied.collections.find( ( collection ) => collection.slug === 'activities' );
		expect( activities?.restBase ).toBe( 'wp/v2/mcp_ai_eca' );
		expect( activities?.basePath ).toBe( '/activities' );
	} );

	it( 'requests `meta` — without it the whole schedule is dropped', () => {
		const activities = applyPresetToProfile( profile(), 'eca' ).collections.find( ( collection ) => collection.slug === 'activities' );
		expect( activities?.fields ).toContain( 'meta' );
		expect( activities?.fields ).toContain( 'mcp_ai_eca_category' );
	} );

	it( 'prunes commerce', () => {
		const applied = applyPresetToProfile(
			profile( {
				collections: [
					{ ...ECA_COLLECTION },
					{ slug: 'products', restBase: 'wc/v3/products', fields: [] },
				],
			} ),
			'eca',
		);
		expect( applied.collections.some( ( collection ) => collection.slug === 'products' ) ).toBe( false );
	} );

	it( 'repairs a discovered collection instead of duplicating it', () => {
		const applied = applyPresetToProfile(
			profile( { collections: [ { slug: 'eca', restBase: 'wp/v2/mcp_ai_eca', basePath: '/eca', fields: [ 'id', 'title' ] } ] } ),
			'eca',
		);
		expect( applied.collections ).toHaveLength( 1 );
		const repaired = applied.collections[ 0 ];
		// The discovered list has no `meta` — the preset must add it or the whole
		// schedule and price disappear without an error.
		expect( repaired.fields ).toContain( 'meta' );
		expect( repaired.fields ).toContain( 'mcp_ai_eca_category' );
		// Operator order is preserved, new fields appended.
		expect( repaired.fields.slice( 0, 2 ) ).toEqual( [ 'id', 'title' ] );
		// The rebuilt IA owns the path.
		expect( repaired.basePath ).toBe( '/activities' );
	} );

	it( 'defaults the site block', () => {
		const applied = applyPresetToProfile( profile(), 'eca' );
		expect( applied.eca?.basePath ).toBe( '/activities' );
		expect( applied.eca?.stages?.map( ( stage ) => stage.id ) ).toEqual( [ 'junior-school', 'senior-school' ] );
		expect( applied.eca?.days?.[ 0 ] ).toBe( 'Monday' );
		expect( applied.eca?.booking?.mode ).toBe( 'external' );
	} );

	it( 'keeps the operator overrides', () => {
		const applied = applyPresetToProfile( profile( { eca: { basePath: '/clubs', currency: 'GBP' } } ), 'eca' );
		expect( applied.eca?.basePath ).toBe( '/clubs' );
		expect( applied.eca?.currency ).toBe( 'GBP' );
		// Structural defaults still fill in.
		expect( applied.eca?.stages ).toHaveLength( 2 );
	} );
} );

describe( 'deriveTaxonomyRestBase', () => {
	it( 'derives the toolkit taxonomy from the CPT base', () => {
		expect( deriveTaxonomyRestBase( 'wp/v2/mcp_ai_eca' ) ).toBe( 'wp/v2/mcp_ai_eca_category' );
	} );

	it( 'refuses a non-wp/v2 base', () => {
		expect( deriveTaxonomyRestBase( 'wc/v3/products' ) ).toBe( '' );
		expect( deriveTaxonomyRestBase( '' ) ).toBe( '' );
	} );
} );

describe( 'ecaCollection', () => {
	it( 'prefers the profile entry so its field list survives', () => {
		const declared = { slug: 'activities', restBase: 'wp/v2/mcp_ai_eca', fields: [ 'id', 'slug', 'meta' ] };
		const resolved = ecaCollection( profile( { collections: [ declared ] } ) );
		// The profile's own fields are kept…
		expect( resolved.fields.slice( 0, 3 ) ).toEqual( [ 'id', 'slug', 'meta' ] );
		// …and the preset still merges in the fields it cannot work without: the
		// body, the taxonomy and the protected meta are the whole record.
		expect( resolved.fields ).toEqual( expect.arrayContaining( ECA_REQUIRED_FIELDS ) );
		expect( resolved.passthrough ).toEqual( expect.arrayContaining( ECA_PASSTHROUGH_FIELDS ) );
	} );

	it( 'falls back to the preset definition', () => {
		expect( ecaCollection( profile() ) ).toEqual( ECA_COLLECTION );
	} );
} );

describe( 'renderEcaGenerated', () => {
	const output = renderEcaGenerated( profile( { eca: { currency: 'LKR', timezone: 'Asia/Colombo' } } ) );

	it( 'names the artifact and its provenance', () => {
		expect( ECA_CONFIG_PATH ).toBe( 'src/lib/eca.generated.ts' );
		expect( ECA_VENDORED_PATH ).toBe( 'src/forge/eca.ts' );
		expect( output ).toContain( 'eca.generated.ts — generated by nvoos-astro-forge' );
	} );

	it( 'imports the vendored normaliser', () => {
		expect( output ).toContain( "from '../forge/eca.ts'" );
	} );

	it( 'exports the config, path, origins and taxonomy base', () => {
		expect( output ).toContain( 'export const ecaConfig: ForgeEca =' );
		expect( output ).toContain( 'export const ecaBasePath = "/activities";' );
		expect( output ).toContain( 'export const ecaSourceOrigin = "https://eca.directory";' );
		expect( output ).toContain( 'export const ecaRestBase = "wp/v2/mcp_ai_eca";' );
		expect( output ).toContain( 'export const ecaTaxonomyRestBase = "wp/v2/mcp_ai_eca_category";' );
	} );

	it( 'bakes the operator site facts into the config literal', () => {
		expect( output ).toContain( '"currency": "LKR"' );
		expect( output ).toContain( '"timezone": "Asia/Colombo"' );
		expect( output ).toContain( '"id": "junior-school"' );
	} );

	it( 'emits a cached taxonomy reader', () => {
		expect( output ).toContain( 'export function ecaTerms()' );
		expect( output ).toContain( 'if ( ! termsPromise )' );
	} );

	it( 'renders the operator basePath, not the default', () => {
		const custom = renderEcaGenerated( profile( { eca: { basePath: '/clubs' } } ) );
		expect( custom ).toContain( 'export const ecaBasePath = "/clubs";' );
	} );

	it( 'normalises a sloppy basePath', () => {
		expect( renderEcaGenerated( profile( { eca: { basePath: 'clubs/' } } ) ) ).toContain( 'export const ecaBasePath = "/clubs";' );
	} );

	it( 'derives the taxonomy base from the profile collection', () => {
		const custom = renderEcaGenerated(
			profile( { collections: [ { slug: 'activities', restBase: 'wp/v2/eca_activity', fields: [ 'id' ] } ] } ),
		);
		expect( custom ).toContain( 'export const ecaTaxonomyRestBase = "wp/v2/eca_activity_category";' );
	} );
} );

describe( 'ecaScaffoldWarnings', () => {
	it( 'says nothing when the profile is not an ECA site', () => {
		expect( ecaScaffoldWarnings( profile() ) ).toEqual( [] );
	} );

	it( 'warns about every fact the forge cannot infer', () => {
		const warnings = ecaScaffoldWarnings( profile( { eca: { ...ECA_PROFILE_DEFAULTS } } ) );
		expect( warnings.some( ( line ) => line.includes( 'eca.terms' ) ) ).toBe( true );
		expect( warnings.some( ( line ) => line.includes( 'eca.timezone' ) ) ).toBe( true );
		expect( warnings.some( ( line ) => line.includes( 'eca.currency' ) ) ).toBe( true );
		expect( warnings.some( ( line ) => line.includes( 'urlTemplate' ) ) ).toBe( true );
	} );

	it( 'is silent once the site facts are supplied', () => {
		const warnings = ecaScaffoldWarnings(
			profile( {
				eca: {
					...ECA_PROFILE_DEFAULTS,
					terms: [ { id: 'michaelmas-2026', label: 'Michaelmas 2026', start: '2026-09-01', end: '2026-12-11' } ],
					timezone: 'Asia/Colombo',
					currency: 'LKR',
					booking: { mode: 'external', urlTemplate: 'https://school.test/join/{slug}' },
				},
			} ),
		);
		expect( warnings ).toEqual( [] );
	} );

	it( 'warns when the hand-designed pages are not excluded from the pages collection', () => {
		const warnings = ecaScaffoldWarnings(
			profile( {
				collections: [ { slug: 'pages', restBase: 'wp/v2/pages', fields: [ 'id' ] } ],
				eca: { ...ECA_PROFILE_DEFAULTS },
			} ),
		);
		expect( warnings.some( ( line ) => line.includes( 'about-us' ) ) ).toBe( true );
	} );

	it( 'warns when the stage list is emptied on purpose', () => {
		const warnings = ecaScaffoldWarnings( profile( { eca: { stages: [] } } ) );
		expect( warnings.some( ( line ) => line.includes( 'eca.stages' ) ) ).toBe( true );
	} );
} );

describe( 'resolveContactBlock — the contact band’s people', () => {
	const base = ( extra: Partial< SiteProfile > ): SiteProfile => ( {
		url: 'https://school.test',
		collections: [],
		...extra,
	} );

	it( 'derives the people from eca.contacts instead of a second copy', () => {
		// One source of truth: `/help/` renders the same list, so an address
		// changed in `eca.contacts` must not leave the home band stale.
		const block = resolveContactBlock(
			base( {
				eca: {
					contacts: [
						{ label: 'ECA Coordinator', role: 'Senior School programme', email: 'eca@school.test' },
						{ label: 'IT Support' },
					],
				},
			} )
		);
		expect( block?.people ).toEqual( [
			{ label: 'ECA Coordinator', role: 'Senior School programme', email: 'eca@school.test' },
			{ label: 'IT Support' },
		] );
		// The first reachable address is the single-email fallback.
		expect( block?.email ).toBe( 'eca@school.test' );
		expect( block?.links?.[ 0 ]?.href ).toBe( '/help/' );
	} );

	it( 'lets an explicit contact block win', () => {
		const block = resolveContactBlock(
			base( {
				contact: { heading: 'Speak to admissions', email: 'admissions@school.test' },
				eca: { contacts: [ { label: 'ECA Coordinator', email: 'eca@school.test' } ] },
			} )
		);
		expect( block ).toEqual( { heading: 'Speak to admissions', email: 'admissions@school.test' } );
	} );

	it( 'returns nothing when there is no one to name', () => {
		// An empty contact band is worse than none: never invent one.
		expect( resolveContactBlock( base( {} ) ) ).toBeUndefined();
		expect( resolveContactBlock( base( { eca: { contacts: [] } } ) ) ).toBeUndefined();
	} );
} );

describe( 'the generated help page', () => {
	it( 'opts the contact addresses out of Cloudflare email obfuscation', () => {
		// The zone rewrites a mailto anchor's href and its text, restoring both with
		// JS. On a help page every address would read "[email protected]" for a
		// no-JS parent, which is the opposite of the page's job.
		const help = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { contacts: [ { label: 'ECA Coordinator', email: 'eca@school.test' } ] },
		} ).find( ( file ) => file.path === 'src/pages/help/index.astro' );
		expect( help?.content ).toContain( '<!--email_off-->' );
		expect( help?.content ).toContain( '<!--/email_off-->' );
	} );
} );

describe( 'the committed ECA profile', () => {
	// The fleet builds `sites/eca.json` with no env overrides. A regression here
	// is silent — the build just spends 15s aborting — so the artifact is pinned.
	const load = async (): Promise< SiteProfile > =>
		JSON.parse(
			await readFile( new URL( '../sites/eca.json', import.meta.url ), 'utf8' )
		) as SiteProfile;

	it( 'declares a transport cap the source actually needs', async () => {
		const profile = await load();
		// eca.directory serialises 19 Elementor pages into one 1.23 MB response
		// that takes ~26s; the client's 15s default is the failure being prevented.
		expect( profile.fetch?.timeoutMs ).toBeGreaterThanOrEqual( 30_000 );
	} );

	it( 'declares its stages instead of relying on the fallback', async () => {
		const profile = await load();
		const stages = profile.eca?.stages ?? [];
		expect( stages.map( ( stage ) => stage.id ) ).toEqual( [
			'junior-school',
			'senior-school',
		] );
		// The warning path exists for a profile that says nothing; this one must
		// never reach it.
		expect( ecaScaffoldWarnings( profile ) ).toEqual( [] );
	} );

	it( 'keeps the CMS origin split and the manager-session bypass', async () => {
		const profile = await load();
		expect( profile.url ).toBe( 'https://cms.eca.directory' );
		expect( profile.deploy?.publicOrigin ).toBe( 'https://eca.directory' );
		expect( profile.deploy?.manage ).toBe( true );
		expect( profile.gatePublish?.session ).toEqual( {
			bypass: true,
			cookieName: 'nvoos_forge_session',
		} );
	} );

	it( 'opts out of band parity because the front page is hand-designed', async () => {
		// The designed home replaces the measured bands, so the band-flow and
		// per-band gates would report every band past the hero as dropped and fail
		// the blocking verify step (2026-11-29).
		const profile = await load();
		expect( profile.design?.bandParity ).toBe( false );
	} );

	it( 'ships the school photography as local assets, not hotlinks', async () => {
		// The CMS library is theme stock; the programme photos come from the
		// school's own site and are committed, so the build never fetches them.
		// All three are the same creative set (purple ground, BSC uniform), so the
		// home, About and Contact pages read as one programme.
		const profile = await load();
		expect( profile.eca?.photos?.hero ).toBe( '/media/eca/hero.webp' );
		expect( profile.eca?.photos?.about ).toBe( '/media/eca/about.webp' );
		expect( profile.eca?.photos?.contact ).toBe( '/media/eca/contact.webp' );
		expect( ( profile.assets ?? [] ).map( ( asset ) => asset.to ) ).toEqual( [
			'media/eca/hero.webp',
			'media/eca/about.webp',
			'media/eca/contact.webp',
		] );
	} );

	it( 'renders the contact photo, and omits it when the profile has none', async () => {
		// Contact had no photography at all while About did, which made the two
		// pages read as different sites. The slot is optional so a school without
		// a contact image still scaffolds.
		const withPhoto = ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/contact-us.astro' );
		expect( withPhoto?.content ).toContain( 'const contactPhoto = "/media/eca/contact.webp";' );

		const withoutPhoto = ecaRouteFiles(
			profile( {
				eca: { schoolName: 'Example School', photos: {} },
				// The designed pages are emitted only when the preset OWNS those slugs,
				// so the negative case has to declare the takeover as well.
				collections: [
					{ slug: 'posts', restBase: 'wp/v2/posts', fields: [ 'id' ] },
					{
						slug: 'pages',
						restBase: 'wp/v2/pages',
						fields: [ 'id' ],
						kind: 'page',
						exclude: [ 'about-us', 'contact-us' ],
					},
				],
			} )
		).find( ( file ) => file.path === 'src/pages/contact-us.astro' );
		expect( withoutPhoto?.content ).toContain( 'const contactPhoto = "";' );
	} );

	it( 'gives the contact page a working enquiry form when the profile names a bridge form', async () => {
		// A contact page that offers only a mailto is a decorative control: the
		// message is handed to a mail client that may not be configured, and the
		// school never sees it. The designed page posts to the SAME bridge the
		// rebuilt bands use, and the profile names the WordPress form the bridge
		// dispatches to (JetFormBuilder id, or its title).
		const real = await load();
		const content =
			ecaRouteFiles( { ...real, forms: { delivery: 'bridge', form: '11199' } } ).find(
				( file ) => file.path === 'src/pages/contact-us.astro'
			)?.content ?? '';

		expect( content ).toContain( 'data-eca-form' );
		expect( content ).toContain( 'method="post"' );
		expect( content ).toContain( '/forms/submit' );
		// The accessibility floor (WCAG 3.3.1/3.3.3/4.1.3): a label per control,
		// autocomplete on the identity fields, and an announced message per field.
		expect( content ).toContain( 'autocomplete="name"' );
		expect( content ).toContain( 'autocomplete="email"' );
		expect( content ).toContain( 'role="alert"' );
		expect( content ).toContain( 'aria-live="polite"' );
		// The carriers the bridge's spam ladder reads.
		expect( content ).toContain( 'name="honeypot"' );
		expect( content ).toContain( 'name="timestamp"' );
		expect( content ).toContain( 'name="page"' );
		// The island is emitted and imported only when there is a form to wire.
		expect(
			ecaRouteFiles( real ).some( ( file ) => file.path === 'src/lib/eca-form.ts' )
		).toBe( true );
	} );

	it( 'guards the band on a named form, with the mailto as the fallback', async () => {
		// A control that cannot deliver is worse than no control, so the form is
		// rendered only when the manifest names a WordPress form AND an endpoint.
		// The source-level guard is the contract; the manifest carries the value
		// (asserted in contact-section.test.ts against a real scaffold).
		const content =
			ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/contact-us.astro' )?.content ?? '';

		expect( content ).toContain( "const hasForm = endpoint !== '' && formId !== '';" );
		expect( content ).toContain( '{ hasForm && (' );
		expect( content ).toContain( 'mailto:' );
	} );

	it( 'paints panels with the raised surface, not the page token', async () => {
		// ECA's page IS #f7fafc and the panel used to paint the same token, so a
		// card had 1.00:1 figure/ground and read as a ghost rectangle. The raised
		// token is derived from the surface and the ink, so it steps AWAY from the
		// canvas in both schemes without a dark-mode media query.
		const css = ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/styles/eca.css' )?.content ?? '';
		expect( css ).toContain( 'background: var(--forge-card, var(--forge-surface))' );
	} );

	it( 'sets the section nav and breadcrumb at the body scale, not the small scale', async () => {
		// Both rows sit directly under one another at the top of the page; at the
		// 14px small scale they read as a crowded cluster. They use the body scale
		// so the nav and breadcrumb are legible above the H1.
		const css = ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/styles/eca.css' )?.content ?? '';
		expect( css ).toMatch( /\.eca-subnav \{[^}]*font-size: var\(--forge-scale-body\)/ );
		expect( css ).toMatch( /\.eca-crumbs \{[^}]*font-size: var\(--forge-scale-body\)/ );
	} );

	it( 'renders the calendar as counts, not a wall of links', async () => {
		// The month grid used to list every activity in every cell: 645 links across
		// 147 cells, 13 in the busiest, 17,611px tall on a phone. A cell now carries
		// a COUNT, and the week table is where the activities are read.
		const calendar = ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/calendar/index.astro' );
		const content = calendar?.content ?? '';
		expect( content ).toContain( 'eca-cal--compact' );
		expect( content ).toContain( 'eca-cal__count' );
		// The old per-occurrence loop is what produced the density.
		expect( content ).not.toContain( 'cell.entry.items.map' );
	} );

	it( 'makes each month cell an affordance with a summary, not a bare number', async () => {
		// A count alone says a day is busy but never what is on. Each date links to
		// its weekday page and carries a title/aria-label summary of the first
		// three activities — hover, long-press and keyboard focus all get the same
		// answer without re-inflating the grid.
		const content =
			ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/calendar/index.astro' )?.content ?? '';
		expect( content ).toContain( 'eca-cal__day' );
		expect( content ).toContain( 'title={ cell.summary }' );
		expect( content ).toContain( 'aria-label={ cell.summary }' );
		// Density classes let the grid read as a map.
		expect( content ).toContain( 'eca-cal__day--packed' );
		// The week view shows each day's weight in the header and marks the band
		// that holds records with no published time as a note.
		expect( content ).toContain( 'eca-cal__hcount' );
		expect( content ).toContain( 'eca-cal__row--note' );
	} );

	it( 'keeps the calendar view and filters in the URL, so no JS is needed', async () => {
		const content =
			ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/calendar/index.astro' )?.content ?? '';
		// Sharing `?view=week&stage=junior-school` must reproduce the view.
		expect( content ).toContain( "params.get( 'view' )" );
		expect( content ).toContain( 'method="get"' );
		expect( content ).toContain( 'aria-current' );
		// An unknown value falls back rather than emptying the page.
		expect( content ).toContain( 'STAGES.some' );
		expect( content ).toContain( 'TYPES.includes' );
	} );

	it( 'shows activities the source never placed on a day or a band', async () => {
		// Requiring a band id silently dropped every activity whose start time the
		// CMS had not published, which on eca.directory is most of them — the table
		// rendered empty while claiming 105 activities loaded.
		const content =
			ecaRouteFiles( await load() ).find( ( file ) => file.path === 'src/pages/calendar/index.astro' )?.content ?? '';
		expect( content ).toContain( 'Time not published' );
		expect( content ).toContain( "row.id === '__unknown'" );
		expect( content ).toContain( 'Day not published' );
		// The wide table is a keyboard-scrollable region, not a bare overflow box.
		expect( content ).toContain( 'role="region"' );
		expect( content ).toContain( 'tabindex="0"' );
	} );

	it( 'pins the header', async () => {
		const profile = await load();
		expect( profile.stickyHeader?.sticky ).toBe( true );
	} );
} );

// ---------------------------------------------------------------------------
// Which CMS pages the preset takes over (Proposal 163 §P4).
//
// A builder's listing page is a DATA VIEW: its rows come from the record set,
// so replaying its widgets is always wrong. The claim must be DERIVED from what
// the site says — its slug, its title, the shape of its band — never from a
// hardcoded slug list.
// ---------------------------------------------------------------------------
describe( 'ecaDataPages — which pages become data views', () => {
	const profile = ( over: Record< string, unknown > = {} ): never =>
		( {
			url: 'https://eca.example',
			name: 'ECA',
			collections: [],
			inventory: {
				shape: 'multi-page',
				navAnchors: [],
				navPages: [],
				covered: [ '/', '/eca-days/', '/select-list/', '/junior-school-list/', '/tuesday/' ],
				titles: {
					'/eca-days/': 'Monday- Junior School',
					'/select-list/': 'Select List',
					'/junior-school-list/': 'Junior School List',
					'/tuesday/': 'Tuesday activities',
				},
				excluded: [],
				missing: [],
				danglingAnchors: [],
				analyzedAt: '2026-11-25T00:00:00.000Z',
			},
			pageBands: {
				'junior-school-list': {
					measuredAt: '2026-11-25T00:00:00.000Z',
					sourceHash: 'x',
					sections: [ { id: 'aaa', columns: new Array( 30 ).fill( { width: 3 } ) } ],
					geometry: {},
					bandFacts: {},
				},
			},
			...over,
		} ) as never;

	it( 'claims a weekday slug as that day', async () => {
		const { ecaDataPages } = await import( '../lib/eca-ui.ts' );
		const pages = ecaDataPages( profile() );
		expect( pages.find( ( page ) => page.slug === 'tuesday' )?.day ).toBe( 'Tuesday' );
	} );

	it( 'claims a page whose TITLE names a weekday, whatever its slug says', async () => {
		// `eca-days` is titled "Monday- Junior School" and lists the Monday
		// activities — its slug says nothing, so only the title can decide.
		const { ecaDataPages } = await import( '../lib/eca-ui.ts' );
		const page = ecaDataPages( profile() ).find( ( entry ) => entry.slug === 'eca-days' );
		expect( page?.day ).toBe( 'Monday' );
		expect( page?.title ).toBe( 'Monday- Junior School' );
	} );

	it( 'claims a -list page only when its band actually renders rows, and never a chooser', async () => {
		const { ecaDataPages } = await import( '../lib/eca-ui.ts' );
		const pages = ecaDataPages( profile() );
		expect( pages.map( ( page ) => page.slug ) ).toContain( 'junior-school-list' );
		expect( pages.map( ( page ) => page.slug ) ).not.toContain( 'select-list' );
	} );
} );

describe( 'the activity detail accessibility (Proposal 216 P1)', () => {
	const detail = (): string =>
		ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} ).find( ( file ) => file.content.includes( 'const hasInstance =' ) )?.content ?? '';

	it( 'renders an explicit fallback when the facts block is empty, not an empty <dl>', () => {
		// Never-invent (163 §3.1): an unauthenticated meta payload yields zero
		// facts; an empty <dl> reads as a rendering fault.
		const content = detail();
		expect( content ).toContain( 'const hasFacts = facts.length > 0;' );
		expect( content ).toContain( 'hasFacts ? (' );
		expect( content ).toContain(
			'The school has not published the timetable facts for this activity yet.'
		);
	} );

	it( 'associates the booking note with the CTA via aria-describedby', () => {
		const content = detail();
		expect( content ).toContain( 'const bookingNoteId = ' );
		expect( content ).toContain( 'aria-describedby={ record.pricing.paid && ecaConfig.booking?.note ? bookingNoteId : undefined }' );
		expect( content ).toContain( 'id={ bookingNoteId }' );
	} );
} );

describe( 'ECA structured data', () => {
	// The listing must be eligible for Google's Course carousel: an ItemList
	// whose entries are Course objects carrying name + provider, and a detail
	// Course whose CourseInstance survives a timetable with no explicit days.
	const files = (): ForgeFile[] =>
		ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} );

	it( 'emits an ItemList of Course items on the catalogue page', () => {
		const index = files().find( ( file ) => file.content.includes( 'const listed = records.slice( 0, 50 );' ) );
		expect( index, 'the catalogue page should build a capped listing' ).toBeTruthy();

		expect( index?.content ).toContain( 'numberOfItems: listed.length' );
		expect( index?.content ).toContain( "item: {\n\t\t\t\t'@type': 'Course'" );
		expect( index?.content ).toContain( "provider: {\n\t\t\t\t\t'@type': 'Organization'" );
		// The old shape counted every record but only listed 50 of them.
		expect( index?.content ).not.toContain( 'numberOfItems: records.length' );
	} );

	it( 'keeps the CourseInstance when only a start time is published', () => {
		const detail = files().find( ( file ) => file.content.includes( 'const hasInstance =' ) );
		expect( detail, 'the activity page should derive hasInstance' ).toBeTruthy();

		expect( detail?.content ).toContain(
			"const hasInstance = record.schedule.days.length > 0 || Boolean( record.schedule.start );"
		);
		expect( detail?.content ).toContain( '...( hasInstance' );
		expect( detail?.content ).not.toContain( '...( days' );
		// byDay is omitted rather than emitted empty.
		expect( detail?.content ).toContain( 'record.schedule.days.length > 0\n' );
	} );

	it( 'gives the Offer a URL for eligibility', () => {
		const detail = files().find( ( file ) => file.content.includes( 'const hasInstance =' ) );
		expect( detail?.content ).toContain( "priceCurrency: record.pricing.currency ?? 'LKR', url: canonical" );
	} );
} );

describe( 'the canonical activity URL', () => {
	it( 'sends legacy CPT URLs to the slug route when the collection says so', async () => {
		const source = await readFile( new URL( '../templates/blog/src/pages/redirects.json.ts', import.meta.url ), 'utf8' );
		// A 301 to a route shape the build does not emit is a 301 to a 404.
		expect( source ).toContain( "canonicalPath === 'slug'" );
		expect( source ).toContain( 'slugOnly ?' );
	} );

	it( 'renders no second main landmark (the layout owns it)', () => {
		// Base.astro renders <main class="site-main">; a page that adds its own
		// produces two landmarks, which axe flags as a duplicate.
		const generated = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} );
		for ( const file of generated ) {
			expect( file.content, file.path ).not.toContain( '<main' );
		}
	} );
} );

describe( 'the catalogue surface stylesheet', () => {
	it( 'every page that uses eca- classes loads eca.css (directly or through Catalogue)', () => {
		// The detail page shipped without the stylesheet: breadcrumbs rendered as
		// a numbered list, the facts column lost its grid and the CTA lost its
		// pill. A page-level CSS import is the page's own responsibility; only
		// the Catalogue component carries it transitively.
		const generated = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} );
		const missing = generated
			.filter( ( file ) => file.path.startsWith( 'src/pages/' ) )
			.filter( ( file ) => /class(:list)?=/.test( file.content ) && file.content.includes( 'eca-' ) )
			.filter(
				( file ) =>
					! file.content.includes( 'styles/eca.css' ) &&
					! file.content.includes( 'components/eca/Catalogue.astro' ),
			)
			.map( ( file ) => file.path );
		expect( missing ).toEqual( [] );
	} );

	it( 'prerenders every route that depends on getStaticPaths props', async () => {
		// Astro 7 does NOT run getStaticPaths for an on-demand route in a server
		// build, so the route renders with `Astro.props` EMPTY. Without
		// `prerender = true` every activity URL returned 500 on the managed deploy
		// (eca.directory, 2026-11-30) while `astro check` stayed green — the gate
		// never renders a page. The invariant is per emitted route, because a new
		// data page that forgets it fails the same way.
		const guilty = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} )
			.filter( ( file ) => file.path.startsWith( 'src/pages/' ) )
			.filter( ( file ) => file.content.includes( 'getStaticPaths' ) )
			.filter( ( file ) => ! file.content.includes( 'export const prerender = true' ) )
			.map( ( file ) => file.path );
		expect( guilty ).toEqual( [] );
	} );

	it( 'advertises the slug-only activity URL in the sitemap', async () => {
		// The route serves /activities/<slug>/; a sitemap entry of
		// /activities/<id>/<slug>/ points crawlers at a URL nothing renders.
		const sitemap = await readFile( new URL( '../templates/blog/src/pages/sitemap.xml.ts', import.meta.url ), 'utf8' );
		expect( sitemap ).toContain( "group.canonicalPath === 'slug'" );
		expect( sitemap ).toContain( '${ group.base }/${ item.data?.slug ?? item.id }/' );
	} );
} );

describe( 'the artifact owns every page URL', () => {
	it( 'every generated Astro page declares prerender', () => {
		// Under `output: 'server'` a route without `prerender` is rendered on
		// demand, and an on-demand route writes no HTML into dist/client. The
		// artifact then has no file at that path, so a stale file left by an
		// earlier build keeps being served — which is how /about-us/ and
		// /contact-us/ kept showing the old CMS rebuild after the designed pages
		// shipped (2026-11-30). A route that genuinely needs to stay on demand
		// must opt out explicitly, never by forgetting to declare it.
		const generated = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} );
		const missing = generated
			.filter( ( file ) => file.path.startsWith( 'src/pages/' ) && file.path.endsWith( '.astro' ) )
			.filter( ( file ) => ! ECA_ON_DEMAND_ROUTES.has( file.path ) )
			.filter( ( file ) => ! file.content.includes( 'export const prerender = true;' ) )
			.map( ( file ) => file.path );
		expect( missing ).toEqual( [] );
	} );

	it( 'keeps the query-driven calendar on demand, and only the calendar', () => {
		// The calendar builds its markup from ?view=week&stage=…; a static file
		// would freeze the default view and make every filter link a no-op.
		expect( [ ...ECA_ON_DEMAND_ROUTES ] ).toEqual( [ 'src/pages/calendar/index.astro' ] );
		const calendar =
			ecaRouteFiles( {
				url: 'https://school.test',
				collections: [],
				eca: { basePath: '/activities', schoolName: 'Test School' },
			} ).find( ( file ) => file.path === 'src/pages/calendar/index.astro' );
		expect( calendar?.content ).not.toContain( 'export const prerender' );
		expect( calendar?.content ).toContain( 'searchParams' );
	} );

	it( 'declares prerender exactly once', () => {
		const generated = ecaRouteFiles( {
			url: 'https://school.test',
			collections: [],
			eca: { basePath: '/activities', schoolName: 'Test School' },
		} );
		for ( const file of generated ) {
			const count = file.content.split( 'export const prerender = true;' ).length - 1;
			expect( count, file.path ).toBeLessThanOrEqual( 1 );
		}
	} );
} );

describe( 'the filter rail on a phone', () => {
	const generated = ecaRouteFiles( {
		url: 'https://school.test',
		collections: [],
		eca: { basePath: '/activities', schoolName: 'Test School' },
	} );
	const css = generated.find( ( file ) => file.path === 'src/styles/eca.css' )?.content ?? '';
	const catalogue = generated.find( ( file ) => file.path === 'src/components/eca/Catalogue.astro' )?.content ?? '';

	it( 'is sticky only in the two-column layout', () => {
		// In the single-column mobile layout a sticky rail pinned itself over the
		// cards — the "sticky header" bug on /activities/ was the rail, not the
		// site header (2026-11-30).
		expect( css ).toContain( '.eca-rail { display: grid; gap: var(--forge-space); }' );
		expect( css ).not.toContain( '.eca-rail { display: grid; gap: var(--forge-space); position: sticky' );
		expect( css ).toMatch( /@media \(min-width: 60rem\) \{\s*\n?\s*\.eca-rail \{ position: sticky/ );
	} );

	it( 'offers a disclosure that ships hidden, so no-JS visitors never see a dead control', () => {
		expect( catalogue ).toContain( 'data-eca-rail-toggle' );
		expect( catalogue ).toContain( 'aria-controls="eca-rail"' );
		expect( catalogue ).toContain( 'aria-expanded="false"' );
		expect( catalogue ).toContain( 'data-eca-rail-count' );
		// The island reveals it and starts the rail collapsed below the breakpoint.
		expect( catalogue ).toContain( 'toggle.hidden = false' );
		expect( catalogue ).toContain( "rail.dataset.collapsed = 'true'" );
		// Escape closes and returns focus.
		expect( catalogue ).toContain( "event.key === 'Escape'" );
	} );

	it( 'shows the active-filter count while collapsed', () => {
		expect( catalogue ).toContain( 'activeFilters' );
		expect( catalogue ).toContain( 'badge.hidden = activeFilters === 0' );
	} );
} );

describe( 'the collapsed filter badge', () => {
	it( 'hides when nothing is filtered', () => {
		// An explicit `display` on the badge beats the `hidden` attribute, so a
		// zero-filter state rendered as a bare dot on the pill (2026-11-30).
		const css =
			ecaRouteFiles( {
				url: 'https://school.test',
				collections: [],
				eca: { basePath: '/activities', schoolName: 'Test School' },
			} ).find( ( file ) => file.path === 'src/styles/eca.css' )?.content ?? '';
		expect( css ).toContain( '.eca-rail-toggle__n[hidden] { display: none; }' );
	} );
} );
