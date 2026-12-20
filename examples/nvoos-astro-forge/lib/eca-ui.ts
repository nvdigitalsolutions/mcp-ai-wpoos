// SPDX-License-Identifier: MIT
/**
 * @fileoverview The ECA catalogue's generated front-end (Proposal 163 §P2).
 *
 * Everything here is a pure function of the site profile: a list of
 * `{ path, content }` pairs the scaffold writes and then forgets. The generated
 * code is plain Astro + one small vanilla island — no framework, no runtime
 * dependency, and it reads the site's own `--forge-*` design tokens so a
 * catalogue looks like the site it belongs to.
 *
 * Architectural decisions worth keeping:
 *
 *   PROGRESSIVE ENHANCEMENT   Every activity renders server-side. The island
 *                             only HIDES cards, so a no-JS visitor still gets
 *                             the full catalogue and the landings.
 *   LANDINGS OVER QUERY URLS  /day/tuesday/ and /stage/junior-school/ are real
 *                             pages with real counts — crawlable and cacheable.
 *                             The island is for combinations the build cannot
 *                             enumerate.
 *   ONE CARD, MANY PAGES      Card, Catalogue and Banner are shared by the index
 *                             and all four landing families.
 */

import type { SiteProfile } from './types.ts';
import { ECA_COLLECTION } from './presets.ts';
import { ecaCollection, deriveTaxonomyRestBase } from './eca-scaffold.ts';

export interface ForgeFile {
	path: string;
	content: string;
}

/** Everything the ECA front-end needs, ready to write. */
/**
 * The number of year groups the programme spans (Years 1-6 + 7-13 => 13).
 * Derived from the profile's declared stages, so it is available on a build
 * without the protected meta the yearGroup facet needs.
 */
function yearGroupSpan( profile: SiteProfile ): number {
	const ranges: Array< { from: number; to: number } > = [];
	for ( const stage of profile.eca?.stages ?? [] ) {
		if ( stage.yearGroups ) ranges.push( stage.yearGroups );
	}
	if ( ranges.length === 0 ) return 0;
	const from = Math.min( ...ranges.map( ( range ) => range.from ) );
	const to = Math.max( ...ranges.map( ( range ) => range.to ) );
	return to >= from ? to - from + 1 : 0;
}

/**
 * ECA routes that must render PER REQUEST.
 *
 * The calendar's markup is a function of its search params
 * (`?view=week&stage=…&type=…`): its view tabs and filter form are ordinary
 * links, so the page has to be built from the request. Prerendering it would
 * freeze the month view and turn every filter link into a no-op — the page
 * would look right and behave wrong, which is the failure mode this whole
 * prerender pass was meant to end.
 *
 * This is the explicit opt-out the prerender map promises. A route belongs
 * here only when its OUTPUT depends on the request.
 */
export const ECA_ON_DEMAND_ROUTES: ReadonlySet< string > = new Set( [ 'src/pages/calendar/index.astro' ] );

export function ecaRouteFiles( profile: SiteProfile ): ForgeFile[] {
	const collection = ecaCollection( profile );
	const slug = collection.slug;
	const basePath = ( profile.eca?.basePath ?? ECA_COLLECTION.basePath ?? '/activities' ).replace( /\/+$/, '' ) || '/activities';
	const schoolName = profile.eca?.schoolName ?? profile.name ?? 'the school';
	const taxonomyBase = ( profile.eca as { taxonomyRestBase?: string } | undefined )?.taxonomyRestBase ?? deriveTaxonomyRestBase( collection.restBase );
	// The CMS pages that are really data views (a day timetable, the full list).
	const dataPages = ecaDataPages( profile ).map( ( page ) => ( {
		path: `src/pages/${ page.slug }.astro`,
		content: dataPage( page, basePath ),
	} ) );

	// The hand-designed routes replace the CMS pages of the same slug, so they
	// are emitted only when the profile excludes those pages from the collection.
	// Otherwise `[slug].astro` publishes a second document at the same path and
	// Astro rejects the duplicate route.
	const handSlugs = [ 'about-us', 'contact-us' ];
	const pageCollection = profile.collections.find( ( collection ) => collection.slug === 'pages' );
	const excludedPages = new Set( pageCollection?.exclude ?? [] );
	const handPages = handSlugs.every( ( needed ) => excludedPages.has( needed ) );

	const files: ForgeFile[] = [
		{ path: 'src/lib/eca-site.ts', content: siteLib( slug ) },
		{ path: 'src/styles/eca.css', content: ECA_CSS },
		{ path: 'src/components/eca/ActivityCard.astro', content: activityCard() },
		{ path: 'src/components/eca/Breadcrumbs.astro', content: breadcrumbs() },
		{ path: 'src/components/eca/BookingBanner.astro', content: bookingBanner() },
		{ path: 'src/components/eca/Catalogue.astro', content: catalogue() },
		{ path: 'src/pages/activities/index.astro', content: catalogueIndex( basePath, schoolName ) },
		{ path: 'src/pages/index.astro', content: homePage( basePath, schoolName, handPages, yearGroupSpan( profile ), profile.eca?.photos ?? {} ) },
		...( handPages
			? [
					{ path: 'src/pages/about-us.astro', content: aboutPage( profile, basePath ) },
					{ path: 'src/pages/contact-us.astro', content: contactPage( profile, basePath ) },
			  ]
			: [] ),
		{ path: 'src/pages/activities/[...slug].astro', content: activityDetail( basePath, schoolName ) },
		{ path: 'src/pages/day/[day].astro', content: dayLanding( basePath ) },
		{ path: 'src/pages/stage/[stage].astro', content: stageLanding( basePath ) },
		{ path: 'src/pages/category/[category].astro', content: categoryLanding( basePath ) },
		{ path: 'src/pages/type/[type].astro', content: typeLanding( basePath ) },
		{ path: 'src/lib/eca-shortlist.ts', content: SHORTLIST_LIB },
		// The contact page's island. Emitted for every catalogue (the modal-free
		// contact band posts to the same bridge the rebuilt forms use).
		{ path: 'src/lib/eca-form.ts', content: ECA_FORM_LIB },
		{ path: 'src/components/eca/ShortlistButton.astro', content: shortlistButton() },
		{ path: 'src/pages/shortlist/index.astro', content: shortlistPage() },
		{ path: 'src/pages/help/index.astro', content: helpPage() },
		{ path: 'src/pages/eca-index.json.ts', content: indexEndpoint() },
		{ path: 'src/pages/calendar/index.astro', content: calendarPage() },
		{ path: 'src/pages/timetable/[stage].astro', content: timetablePage() },
		...dataPages,
		{ path: 'src/pages/terms/index.astro', content: termsPage() },
		{ path: 'src/pages/feeds/[slug].ics.ts', content: icsEndpoint( taxonomyBase ) },
	];

	// Every ECA page is static-by-nature, so every one of them is prerendered.
	// Under `output: 'server'` a route without `prerender` is rendered on
	// demand, and an on-demand route writes no HTML into `dist/client` — the
	// artifact never owns the URL, so a file left on disk by an earlier build
	// keeps winning. That is exactly how `/about-us/` and `/contact-us/` kept
	// serving the old CMS rebuild after the designed pages shipped
	// (2026-11-30): the designed route existed as a server chunk, while the
	// stale prerendered HTML was still the only file at that path.
	//
	// Prerendering also lets the sitemap, Pagefind and the page-structure gate
	// see these pages. A future route that genuinely needs to be on demand
	// opts out here, explicitly — never by forgetting to declare it.
	return files.map( ( file ) =>
		file.path.endsWith( '.astro' ) && ! ECA_ON_DEMAND_ROUTES.has( file.path )
			? { ...file, content: withPrerender( file.content ) }
			: file
	);
}

/**
 * Add `export const prerender = true;` to a generated Astro page's frontmatter.
 *
 * Idempotent: a page that already declares `prerender` is returned unchanged,
 * as is a file with no frontmatter fence (an endpoint or a plain module).
 */
function withPrerender( source: string ): string {
	const lines = source.split( '\n' );
	const fence = lines.findIndex( ( line ) => line.trim() === '---' );
	if ( fence === -1 ) {
		return source;
	}
	const close = lines.findIndex( ( line, index ) => index > fence && line.trim() === '---' );
	if ( close === -1 ) {
		return source;
	}
	if ( lines.slice( 0, close ).some( ( line ) => line.trim().startsWith( 'export const prerender' ) ) ) {
		return source;
	}
	lines.splice( fence + 1, 0, 'export const prerender = true;' );
	return lines.join( '\n' );
}

// ---------------------------------------------------------------------------
// Build-time data layer
// ---------------------------------------------------------------------------

function siteLib( slug: string ): string {
	return `// ---------------------------------------------------------------------------
// eca-site.ts — the build-time catalogue (Proposal 163 §P2).
//
// Normalises once per build and caches: every page and every landing reads the
// same array, so 105 activities cost one pass, not one per route.
// ---------------------------------------------------------------------------

import { getCollection } from 'astro:content';

import { sanitizeHtml } from '../forge/sanitize.ts';
import { buildFacets, buildTermCalendar, filterEca, monthGrid, monthLabel, monthsBetween, normalizeEca } from '../forge/eca.ts';
import type { EcaCalendarEntry, EcaFacets, EcaFilter, EcaRecord, ForgeEca, ForgeEcaTerm, RawEcaPost } from '../forge/eca.ts';
import { ecaConfig, ecaRestBase, ecaSourceOrigin, ecaTerms } from './eca.generated.ts';

type CollectionKey = Parameters< typeof getCollection >[ 0 ];

const DAY_ORDER = [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];

let cache: Promise< EcaRecord[] > | null = null;

/** A REST body may arrive as an object with a rendered key, or a bare string. */
function rawHtml( content: unknown ): string {
	if ( typeof content === 'string' ) return content;
	if ( content && typeof content === 'object' && 'rendered' in content ) {
		return String( ( content as { rendered?: unknown } ).rendered ?? '' );
	}
	return '';
}

/** Every published activity, normalised and in timetable order. */
export function loadActivities(): Promise< EcaRecord[] > {
	if ( ! cache ) {
		cache = ( async () => {
			const [ terms, entries ] = await Promise.all( [
				ecaTerms(),
				// The generated collection union does not include the profile's own
				// collection name, so the lookup narrows to 'never' — pin the shape
				// the loader writes instead of casting at each use site.
				getCollection( ${ JSON.stringify( slug ) } as CollectionKey ) as Promise<
					Array< { id: string; data: Record< string, unknown > } >
				>,
			] );
			const records = entries
				.map( ( entry ) => {
					const data = entry.data;
					// meta, the taxonomy ids and the raw body arrive only because the
					// collection declares them as passthrough — the loader projects a
					// fixed field set. Passthrough bypasses the loader's sanitiser, so
					// the body is sanitised again here.
					const post: RawEcaPost = {
						id: Number( data.id ),
						slug: String( data.slug ?? entry.id ),
						title: typeof data.title === 'string' ? data.title : '',
						content: { rendered: sanitizeHtml( rawHtml( data.content ), { internalOrigins: [ ecaSourceOrigin ] } ) },
						meta: ( data.meta ?? {} ) as Record< string, unknown >,
						mcp_ai_eca_category: Array.isArray( data.mcp_ai_eca_category ) ? ( data.mcp_ai_eca_category as number[] ) : [],
					};
					return normalizeEca( post, {
						origin: ecaSourceOrigin,
						// Relative URLs: the card link is site-local, and the canonical is
						// built from Astro.url on the page that renders it.
						publicOrigin: '',
						restBase: ecaRestBase,
						config: ecaConfig,
						terms,
					} );
				} )
				.filter( ( record ) => record.status === 'active' );

			// A build without an Application Password gets the public REST payload,
			// where the ECA facts live in protected meta: type, day, capacity and
			// price all come back empty. Say so once rather than shipping a
			// catalogue that silently lost its facets.
			const withoutMeta = records.filter( ( record ) => ! record.type && record.schedule.days.length === 0 ).length;
			if ( withoutMeta > 0 ) {
				console.warn(
					'[eca] ' + withoutMeta + ' activity(ies) loaded without protected meta (type/day) — set WP_APPLICATION_USER and WP_APPLICATION_PASSWORD for the full facts.',
				);
			}

			return records.sort( ( a, b ) => {
				const dayA = a.schedule.day ? DAY_ORDER.indexOf( a.schedule.day ) : 99;
				const dayB = b.schedule.day ? DAY_ORDER.indexOf( b.schedule.day ) : 99;
				if ( dayA !== dayB ) return dayA - dayB;
				if ( ( a.schedule.startMinutes ?? 9999 ) !== ( b.schedule.startMinutes ?? 9999 ) ) {
					return ( a.schedule.startMinutes ?? 9999 ) - ( b.schedule.startMinutes ?? 9999 );
				}
				return a.title.localeCompare( b.title );
			} );
		} )();
	}
	return cache;
}

/** The whole catalogue plus its global facet counts. */
export async function catalogue(): Promise< { records: EcaRecord[]; facets: EcaFacets } > {
	const records = await loadActivities();
	return { records, facets: buildFacets( records, ecaConfig ) };
}

/** A filtered slice for a landing page. */
export async function catalogueFor( filter: EcaFilter ): Promise< { records: EcaRecord[]; facets: EcaFacets; all: EcaRecord[] } > {
	const { records, facets } = await catalogue();
	return { records: filterEca( records, filter ), facets, all: records };
}

/** Stage id → its configured label. */
export function stageLabel( id: string ): string {
	return ecaConfig.stages?.find( ( stage ) => stage.id === id )?.label ?? id;
}

/** Time-band id → its configured label. */
export function timeBandLabel( id: string ): string | null {
	return ecaConfig.timeBands?.find( ( band ) => band.id === id )?.label ?? null;
}

/** A month of the term, already chunked into rendered weeks. */
export interface EcaCalendarMonthView {
	label: string;
	weeks: Array< Array< { date: string | null; entry: EcaCalendarEntry | null } > >;
}

/** The term as month grids for /calendar/. Null when no term is configured. */
export async function termCalendar(): Promise< { term: ForgeEcaTerm; months: EcaCalendarMonthView[] } | null > {
	const term = ecaConfig.terms?.[ 0 ];
	if ( ! term ) return null;

	const records = await loadActivities();
	const entries = buildTermCalendar( records, term );
	const byDate = new Map( entries.map( ( entry ) => [ entry.date, entry ] ) );
	// An open-ended term is bounded by its last occurrence, not by today.
	const last = term.end ?? entries[ entries.length - 1 ]?.date ?? term.start;

	const months = monthsBetween( term.start, last ).map( ( { year, month } ) => {
		const cells = monthGrid( year, month ).map( ( cell ) => ( {
			date: cell.date,
			entry: cell.date ? byDate.get( cell.date ) ?? null : null,
		} ) );
		const weeks: EcaCalendarMonthView['weeks'] = [];
		for ( let index = 0; index < cells.length; index += 7 ) weeks.push( cells.slice( index, index + 7 ) );
		return { label: monthLabel( year, month ), weeks };
	} );

	return { term, months };
}

/** The weekly grid for one stage: which days and bands are in use, and by what. */
export async function timetableFor( stage: string ): Promise< {
	days: string[];
	bands: NonNullable< ForgeEca['timeBands'] >;
	cells: Map< string, EcaRecord[] >;
	term: ForgeEcaTerm | null;
	total: number;
} > {
	const records = ( await loadActivities() ).filter(
		( record ) => record.stages.includes( stage ) && record.schedule.day !== null && record.schedule.startMinutes !== null,
	);

	const days = ( ecaConfig.days ?? DAY_ORDER ).filter( ( day ) =>
		records.some( ( record ) => record.schedule.days.includes( day ) ),
	);
	const bands = ( ecaConfig.timeBands ?? [] ).filter( ( band ) =>
		records.some( ( record ) => record.schedule.timeOfDay === band.id ),
	);

	const cells = new Map< string, EcaRecord[] >();
	for ( const record of records ) {
		for ( const day of record.schedule.days ) {
			const key = day + '|' + ( record.schedule.timeOfDay ?? '' );
			const list = cells.get( key ) ?? [];
			list.push( record );
			cells.set( key, list );
		}
	}
	for ( const list of cells.values() ) {
		list.sort( ( a, b ) => ( a.schedule.startMinutes ?? 0 ) - ( b.schedule.startMinutes ?? 0 ) );
	}

	return { days, bands, cells, term: ecaConfig.terms?.[ 0 ] ?? null, total: records.length };
}
`;
}

// ---------------------------------------------------------------------------
// Styles
// ---------------------------------------------------------------------------

const ECA_CSS = `/* eca.css — the catalogue's own surface (Proposal 163 §P2).
   Uses the site's measured design tokens, so a forged catalogue inherits the
   source brand rather than inventing one. */

.eca-shell {
	max-width: var(--forge-measure);
	margin: 0 auto;
	padding: var(--forge-space-lg) var(--forge-space);
}

.eca-shell h1 { font-family: var(--forge-font-display); font-size: var(--forge-scale-h1); line-height: 1.1; }
.eca-shell h2 { font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); }
/* Matches .eca-hero__lede so a page header reads the same on the catalogue and
 * the detail pages as it does on the designed pages. */
.eca-lede { color: var(--forge-muted); font-size: 1.05rem; line-height: 1.6; max-width: 60ch; }
.eca-count { color: var(--forge-muted); font-size: var(--forge-scale-small); }

/* --- booking banner --- */
.eca-banner {
	display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.4rem 0.75rem;
	padding: var(--forge-space-sm) var(--forge-space);
	border-left: 4px solid var(--forge-accent);
	background: var(--forge-surface-alt);
	border-radius: var(--forge-radius-sm);
	margin-bottom: var(--forge-space);
}
.eca-banner strong { font-family: var(--forge-font-display); }
.eca-banner span { color: var(--forge-muted); font-size: var(--forge-scale-small); }
/* The band's own surface is --forge-surface-alt, where the accent measures
   4.41:1 — under AA for body text. Ink plus an underline clears 1.4.3 while the
   accent stays on the border as the brand cue. */
.eca-banner a { color: var(--forge-ink); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
.eca-banner a:hover { text-decoration-thickness: 2px; }
.eca-banner[data-phase="open"] { border-left-color: var(--forge-cta); }
.eca-banner[data-phase="before"] { border-left-color: var(--forge-line); }

/* --- layout: rail + grid --- */
.eca-layout { display: grid; gap: var(--forge-space); align-items: start; }
@media (min-width: 60rem) { .eca-layout { grid-template-columns: 16rem minmax(0, 1fr); } }
/* No rail: a landing / day / list page is one dimension already, so the content
 * takes the whole measure. Without this the section sat in the 16rem rail track
 * and every row title wrapped to a few characters. */
@media (min-width: 60rem) { .eca-layout--full { grid-template-columns: minmax(0, 1fr); } }

.eca-rail { display: grid; gap: var(--forge-space); }
/* Sticky only where the rail sits BESIDE the results. In the single-column
 * mobile layout it pinned itself over the cards — the "sticky header" bug on
 * /activities/ was the filter rail, not the site header (2026-11-30). */
@media (min-width: 60rem) {
	.eca-rail { position: sticky; top: var(--forge-rail-top, 1rem); }
}

/* The mobile filter disclosure.
 *
 * The button ships with the hidden attribute, so a no-JS visitor never meets a
 * dead control; the island reveals it and starts the rail collapsed below
 * 60rem. Without JS the rail stays expanded (the old behaviour), which is the
 * correct progressive-enhancement fallback. */
.eca-rail-toggle {
	display: inline-flex; align-items: center; gap: 0.5rem;
	justify-self: start; padding: 0.55rem 0.9rem;
	border: 1px solid var(--forge-line); border-radius: 999px;
	background: var(--forge-surface); color: var(--forge-ink);
	font: inherit; font-weight: 600; cursor: pointer;
}
/* An explicit rule: the display above would otherwise defeat [hidden]. */
.eca-rail-toggle[hidden] { display: none; }
.eca-rail-toggle:hover { border-color: var(--forge-accent); color: var(--forge-accent); }
.eca-rail-toggle:focus-visible { outline: 2px solid var(--forge-accent); outline-offset: 2px; }
.eca-rail-toggle::after { content: '▾'; font-size: 0.8em; }
.eca-rail-toggle[aria-expanded="true"]::after { content: '▴'; }
.eca-rail-toggle__n {
	display: inline-flex; align-items: center; justify-content: center;
	min-width: 1.35rem; height: 1.35rem; padding: 0 0.3rem;
	border-radius: 999px; background: var(--forge-accent);
	color: var(--forge-cta-ink, #fff); font-size: 0.72rem;
	font-variant-numeric: tabular-nums;
}
/* Same trap as the button itself: an explicit display beats [hidden], so an
 * empty badge rendered as a bare dot on the collapsed pill (2026-11-30). */
.eca-rail-toggle__n[hidden] { display: none; }
@media (min-width: 60rem) { .eca-rail-toggle { display: none; } }
/* Collapse only ever applies to the single-column layout. */
@media (max-width: 59.9375rem) { .eca-rail[data-collapsed="true"] { display: none; } }
/* 44px touch targets. The desktop rail keeps its tight rows; on a phone a ~24px
 * checkbox row is a miss-tap waiting to happen (WCAG 2.5.8 target size). */
@media (max-width: 59.9375rem) {
	.eca-rail label { min-height: 2.75rem; }
	.eca-rail input[type="checkbox"] { width: 1.15rem; height: 1.15rem; }
}
.eca-rail fieldset { border: 0; margin: 0; padding: 0; }
.eca-rail legend {
	font-family: var(--forge-font-display); font-weight: 600; font-size: var(--forge-scale-small);
	text-transform: uppercase; letter-spacing: 0.06em; color: var(--forge-muted); margin-bottom: 0.4rem;
}
.eca-rail label { display: flex; align-items: center; gap: 0.45rem; min-height: 1.5rem; padding: 0.15rem 0; font-size: var(--forge-scale-small); cursor: pointer; }
.eca-rail label:hover { color: var(--forge-accent); }
.eca-rail .eca-n {
	margin-left: auto; color: var(--forge-muted); font-variant-numeric: tabular-nums;
}
.eca-rail input[type="search"], .eca-rail select {
	width: 100%; padding: 0.45rem 0.55rem; border: 1px solid var(--forge-line);
	border-radius: var(--forge-radius-sm); font: inherit; font-size: var(--forge-scale-small);
	background: var(--forge-surface); color: var(--forge-ink);
}

/* --- cards --- */
.eca-grid { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--forge-space-sm); }
@media (min-width: 40rem) { .eca-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 72rem) { .eca-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

.eca-card {
	border: 1px solid var(--forge-line); border-radius: var(--forge-radius);
	/* The RAISED surface, not the page token: ECA's page IS #f7fafc, so a card
	 * painted with the page token had 1.00:1 figure/ground and read as a ghost
	 * rectangle (2026-11-30). */
	background: var(--forge-card, var(--forge-surface)); box-shadow: var(--forge-shadow-card);
	transition: border-color 120ms ease, transform 120ms ease;
}
.eca-card:hover { border-color: var(--forge-accent); transform: translateY(-2px); }
.eca-card[hidden] { display: none; }
.eca-card__link { display: grid; gap: 0.45rem; padding: var(--forge-space-sm); color: inherit; text-decoration: none; }
.eca-card__top { display: flex; flex-wrap: wrap; gap: 0.35rem; align-items: center; }
.eca-card__type {
	font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.08em;
	font-weight: 700; color: var(--forge-accent);
}
.eca-card__title { font-family: var(--forge-font-display); font-size: var(--forge-scale-h4); margin: 0; line-height: 1.2; }
.eca-card__when { font-weight: 600; font-size: var(--forge-scale-small); }
.eca-card__meta { display: grid; gap: 0.2rem; color: var(--forge-muted); font-size: var(--forge-scale-small); }
.eca-card__foot { display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: center; margin-top: 0.2rem; }

/* ---------------------------------------------------------------------------
 * The LIST view (.eca-rows).
 *
 * A builder's day page is a timetable, not a catalogue: eca.directory's
 * /tuesday/ is 31 rows of 51px, one line each — title, time, venue, year and
 * type — separated by a hairline. Replaying that page's widgets as cards made
 * it 5603px where the source is 2312. The grid here is the row's own:
 * two flexible text columns, then fixed time/venue/meta/action tracks.
 * ------------------------------------------------------------------------- */
.eca-rows { list-style: none; margin: 0; padding: 0; }
.eca-row {
	display: grid;
	/* time is max-content: a 13-char range ("12:10 pm – 12:40 pm") overflows a
	 * fixed rem track and printed over the venue. */
	grid-template-columns: minmax(0, 1fr) minmax(9.5rem, max-content) minmax(0, 9rem) minmax(0, 13rem) auto;
	gap: var(--forge-space-sm) var(--forge-space);
	align-items: center;
	padding: 0.6rem 0;
	border-bottom: 1px solid var(--forge-line);
}
.eca-row[hidden] { display: none; }
.eca-row__title {
	font-family: var(--forge-font-display);
	font-size: var(--forge-scale-body);
	font-weight: 600;
	color: inherit;
	text-decoration: none;
}
.eca-row__title:hover { color: var(--forge-accent); text-decoration: underline; }
.eca-row__day { font-weight: 600; }
.eca-row__when { font-variant-numeric: tabular-nums; white-space: nowrap; }
.eca-row__venue { color: var(--forge-muted); font-size: var(--forge-scale-small); }
.eca-row__meta {
	display: flex;
	flex-wrap: wrap;
	gap: 0.35rem;
	align-items: center;
	color: var(--forge-muted);
	font-size: var(--forge-scale-small);
}
.eca-row__actions { justify-self: end; }

/* A FULL LIST page packs its rows: the source shows a stage's whole catalogue 3
 * across (105 activities over 35 lines), not one 51px line per viewport row. */
.eca-rows--multi {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr));
	column-gap: var(--forge-space);
}
.eca-rows--multi .eca-row {
	grid-template-columns: minmax(0, 1fr);
	row-gap: 0.15rem;
	align-items: start;
}
.eca-rows--multi .eca-row__actions { justify-self: start; }

@media (max-width: 900px) {
	.eca-row {
		grid-template-columns: minmax(0, 1fr) auto;
		row-gap: 0.25rem;
	}
	.eca-row__title { grid-column: 1 / -1; }
	.eca-row__meta,
	.eca-row__venue { grid-column: 1 / -1; }
}

.eca-tag {
	display: inline-flex; align-items: center; gap: 0.25rem;
	padding: 0.12rem 0.5rem; border-radius: 999px; border: 1px solid var(--forge-line);
	font-size: 0.72rem; color: var(--forge-muted);
}
.eca-tag--price { border-color: var(--forge-accent); color: var(--forge-accent); font-weight: 600; }
.eca-tag--free { border-color: var(--forge-line); color: var(--forge-muted); }
.eca-tag--full { border-color: #b3261e; color: #b3261e; }

.eca-empty {
	padding: var(--forge-space-lg); border: 1px dashed var(--forge-line);
	border-radius: var(--forge-radius); text-align: center; color: var(--forge-muted);
}

/* --- detail --- */
.eca-detail { display: grid; gap: var(--forge-space); }
@media (min-width: 60rem) { .eca-detail { grid-template-columns: minmax(0, 1fr) 18rem; } }
.eca-facts { display: grid; gap: 0.5rem; align-content: start; }
.eca-facts div { display: grid; gap: 0.1rem; }
.eca-facts dt { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--forge-muted); }
.eca-facts dd { margin: 0; font-weight: 600; }
.eca-cta {
	display: inline-block; padding: var(--forge-cta-pad, 0.7rem 1.2rem);
	border-radius: var(--forge-cta-radius, var(--forge-radius-sm));
	background: var(--forge-cta); color: var(--forge-cta-ink);
	font-weight: 700; text-decoration: none;
}
.eca-cta:hover { filter: brightness(1.06); }
.eca-cta[aria-disabled="true"] { background: var(--forge-surface-alt); color: var(--forge-muted); cursor: default; }
.eca-note { font-size: var(--forge-scale-small); color: var(--forge-muted); }
.eca-prose :is(p, ul, ol) { max-width: 65ch; }

/* --- section nav --- */
/* The utility nav sits directly under the breadcrumbs and the H1 follows it.
 * The rule separates it from the page title; without it the two link rows and
 * the heading read as one crowded cluster (measured on /activities/). */
.eca-subnav { display: flex; flex-wrap: wrap; gap: 0.75rem; margin: 0 0 var(--forge-space); padding-bottom: 0.6rem; border-bottom: 1px solid var(--forge-line); font-size: var(--forge-scale-body); }
.eca-subnav a { color: var(--forge-accent); font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; min-height: 1.5rem; padding: 0 0.25rem; }
.eca-subnav a:hover { text-decoration: underline; }

/* --- calendar --- */
.eca-month + .eca-month { margin-top: var(--forge-space-lg); }
.eca-cal { width: 100%; border-collapse: collapse; table-layout: fixed; }
.eca-cal caption { text-align: left; font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); padding-bottom: 0.4rem; }
.eca-cal th { text-align: left; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--forge-muted); padding: 0.3rem 0.35rem; border-bottom: 1px solid var(--forge-line); }
.eca-cal td { vertical-align: top; height: 5.5rem; padding: 0.3rem 0.35rem; border-bottom: 1px solid var(--forge-line); font-size: 0.78rem; }
.eca-cal td time { display: block; font-weight: 700; color: var(--forge-muted); margin-bottom: 0.15rem; }
.eca-cal td ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.1rem; }
.eca-cal td a { color: var(--forge-ink); text-decoration: none; }
.eca-cal td a:hover { color: var(--forge-accent); text-decoration: underline; }
.eca-cal .eca-closed { background: var(--forge-surface-alt); color: var(--forge-muted); font-style: italic; }
.eca-cal .eca-outside { border-bottom-color: transparent; }

/* --- the month grid reads as a density map ---------------------------------
 * A bare number told you a day was busy but never what was on. Each date is now
 * a LINK to that weekday's page, the count is a pill whose weight encodes how
 * full the day is, and the cell title and aria-label list the first three
 * activities. Hover and keyboard focus get the same treatment, so the grid can
 * be scanned without turning it back into 645 links (2026-11-30). */
.eca-cal--compact td { height: 3.6rem; padding: 0.15rem; }
.eca-cal__day {
	/* Date on top, count underneath. Side by side, the pill sits at the cell's
	 * right edge and reads as the NEXT cell's date ("15 8" looked like two
	 * dates) — the grid lost its cell boundaries the moment the count became a
	 * pill (2026-11-30). Stacking keeps each date legible on its own. */
	display: grid; align-content: space-between; justify-items: start;
	gap: 0.15rem; height: 100%; min-height: 2.7rem; padding: 0.3rem 0.4rem;
	border: 1px solid transparent; border-radius: 0.45rem;
	color: inherit; text-decoration: none;
	transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.eca-cal__day:hover {
	background: var(--forge-surface); border-color: var(--forge-accent);
	box-shadow: 0 2px 10px rgb(0 0 0 / 0.08);
}
.eca-cal__day:focus-visible {
	outline: 2px solid var(--forge-accent); outline-offset: 1px;
	background: var(--forge-surface); border-color: var(--forge-accent);
}

/* The count pill: quiet → busy → packed, so the shape of the term is legible
 * at a glance without reading a single title. */
.eca-cal__count {
	display: inline-flex; align-items: center; justify-content: center;
	min-width: 1.55rem; height: 1.55rem; padding: 0 0.4rem;
	border-radius: 999px; font-size: 0.74rem; font-weight: 700;
	font-variant-numeric: tabular-nums;
	background: var(--forge-surface-alt); color: var(--forge-muted);
}
.eca-cal__day--quiet .eca-cal__count {
	background: color-mix(in srgb, var(--forge-accent) 14%, var(--forge-surface));
	color: var(--forge-ink);
}
.eca-cal__day--busy .eca-cal__count {
	background: color-mix(in srgb, var(--forge-accent) 30%, var(--forge-surface));
	color: var(--forge-ink);
}
.eca-cal__day--packed .eca-cal__count {
	background: var(--forge-accent); color: var(--forge-cta-ink, #fff);
}
.eca-cal__day--empty { color: var(--forge-muted); }

/* --- the weekly timetable ------------------------------------------------
 * 105 titles in seven columns is a lot of text; the reader needs to keep their
 * place. Sticky headers stop the day names scrolling away, zebra rows separate
 * the bands, and the hovered row lights up as one unit. ---- */
.eca-week .eca-cal thead th {
	position: sticky; top: 0; z-index: 2;
	background: var(--forge-surface);
}
.eca-cal__hcount {
	display: inline-block; margin-left: 0.35rem; padding: 0 0.35rem;
	border-radius: 999px; background: var(--forge-surface-alt);
	color: var(--forge-muted); font-size: 0.68rem;
	font-variant-numeric: tabular-nums;
}
.eca-week .eca-cal tbody tr:nth-child(even) {
	background: color-mix(in srgb, var(--forge-surface-alt) 55%, transparent);
}
.eca-week .eca-cal tbody tr:hover {
	background: color-mix(in srgb, var(--forge-accent) 9%, var(--forge-surface));
}
.eca-week .eca-cal td a {
	display: inline-block; padding: 0.08rem 0.22rem; border-radius: 0.3rem;
	text-decoration: none; color: var(--forge-ink);
}
.eca-week .eca-cal td a:hover,
.eca-week .eca-cal td a:focus-visible {
	background: var(--forge-surface); color: var(--forge-accent);
	box-shadow: inset 0 0 0 1px var(--forge-line);
}
/* The band that holds records whose start time the source never published is a
 * note, not a time slot — say so quietly rather than shouting it in bold. */
.eca-cal__row--note th {
	color: var(--forge-muted); font-weight: 500; font-style: italic;
}
.eca-cal__row--note td { color: var(--forge-ink); }

/* --- calendar views -------------------------------------------------------
   The month grid states the SHAPE of the term (how busy a day is, where the
   closures fall); the week table is the reading view. Splitting the two is what
   removed 645 links from a single page. */
.eca-viewtabs { display: flex; flex-wrap: wrap; gap: 0.5rem; margin: var(--forge-space-sm) 0 0; }
.eca-viewtabs a {
	padding: 0.4rem 1rem; border: 1px solid var(--forge-line); border-radius: 999px;
	color: var(--forge-ink); text-decoration: none; font-size: 0.9rem; font-weight: 600;
}
.eca-viewtabs a:hover { border-color: var(--forge-ink); }
.eca-viewtabs a[aria-current='page'] { background: var(--forge-ink); border-color: var(--forge-ink); color: var(--forge-surface); }

.eca-filters { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end; margin: var(--forge-space) 0 var(--forge-space-sm); }
.eca-filters label { display: grid; gap: 0.2rem; font-size: 0.8rem; color: var(--forge-ink); }
.eca-filters label > span { font-weight: 600; }
.eca-filters select {
	font: inherit; padding: 0.35rem 0.5rem; min-width: 11rem;
	border: 1px solid var(--forge-line); border-radius: var(--forge-radius-sm);
	background: var(--forge-surface); color: var(--forge-ink);
}
.eca-filters .eca-cta { padding: 0.5rem 1.1rem; }

/* A month cell carries a COUNT, never a list of links. */
.eca-cal--compact td { height: auto; min-height: 3rem; }
.eca-cal__none { display: block; color: var(--forge-line); }

/* The week is the reading view, so its cells may breathe. */
.eca-week { margin-top: var(--forge-space); }
.eca-week td { height: auto; }
.eca-week li { margin-bottom: 0.25rem; }
.eca-week__time { color: var(--forge-ink); font-variant-numeric: tabular-nums; white-space: nowrap; }

/* Eight columns cannot fit a phone. Scroll the table rather than reflow it: the
   table semantics are what makes it navigable, and a scroll REGION is honest —
   and keyboard-scrollable, which a bare overflow box is not (WCAG 2.1.1). */
.eca-week__scroll { overflow-x: auto; }
.eca-week__scroll:focus-visible { outline: 2px solid var(--forge-accent); outline-offset: 2px; }

@media (max-width: 48rem) {
	.eca-week__scroll .eca-cal { min-width: 44rem; }
	/* The selects carried an 11rem floor, which pushed the whole DOCUMENT wider
	   than a phone (681px on a 390px viewport) instead of just the table. */
	.eca-filters { flex-direction: column; align-items: stretch; }
	.eca-filters select { min-width: 0; width: 100%; }
	.eca-filters .eca-cta { text-align: center; }
}

.eca-week__undated { margin-top: var(--forge-space); }
.eca-week__undated summary { cursor: pointer; font-weight: 600; }
.eca-term th { width: 12rem; text-align: left; border-bottom: 1px solid var(--forge-line); padding: 0.4rem 0; }
.eca-term td { height: auto; }

/* --- timetable --- */
.eca-tt { width: 100%; border-collapse: collapse; }
.eca-tt caption { text-align: left; font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); padding-bottom: 0.5rem; }
.eca-tt th, .eca-tt td { border: 1px solid var(--forge-line); padding: 0.4rem 0.45rem; vertical-align: top; font-size: var(--forge-scale-small); }
.eca-tt thead th { background: var(--forge-surface-alt); text-align: left; }
.eca-tt tbody th { text-align: left; width: 9rem; background: var(--forge-surface-alt); }
.eca-tt ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.3rem; }
.eca-tt li strong { display: block; font-weight: 600; }
.eca-tt li span { color: var(--forge-muted); }

.eca-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }

/* --- shortlist --- */
.eca-card__actions { padding: 0 var(--forge-space-sm) var(--forge-space-sm); }
.eca-save {
	font: inherit; font-size: var(--forge-scale-small); cursor: pointer;
	min-height: 1.5rem; padding: 0.2rem 0.6rem; border-radius: 999px;
	border: 1px solid var(--forge-line); background: var(--forge-surface); color: var(--forge-muted);
}
.eca-save[aria-pressed="true"] { border-color: var(--forge-accent); color: var(--forge-accent); font-weight: 600; }
.eca-save[hidden] { display: none; }
.eca-shortlist-item { display: grid; gap: 0.35rem; }
.eca-shortlist-item .eca-save { justify-self: start; }

/* --- help --- */
.eca-help h2 { margin-top: var(--forge-space); }
.eca-steps { max-width: 60ch; display: grid; gap: 0.5rem; padding-left: 1.3rem; }
.eca-faq { display: grid; gap: 0.9rem; max-width: 65ch; margin: 0; }
.eca-faq dt { font-weight: 700; }
.eca-faq dd { margin: 0.15rem 0 0; color: var(--forge-muted); }
.eca-contacts { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.6rem; }
.eca-contacts strong { font-weight: 700; }
.eca-contacts span, .eca-contacts a { color: var(--forge-muted); font-size: var(--forge-scale-small); }

/* --- breadcrumbs (one trail drives the visible list and the JSON-LD) --- */
.eca-crumbs { margin-bottom: var(--forge-space-sm); font-size: var(--forge-scale-body); }
.eca-crumbs ol { list-style: none; display: flex; flex-wrap: wrap; gap: 0.35rem; margin: 0; padding: 0; }
.eca-crumbs li { display: inline-flex; align-items: center; gap: 0.35rem; color: var(--forge-muted); }
.eca-crumbs li + li::before { content: '/'; color: var(--forge-line-strong); }
.eca-crumbs a { color: var(--forge-accent); text-decoration: none; }
.eca-crumbs a:hover { text-decoration: underline; }
.eca-crumbs [aria-current="page"] { color: var(--forge-ink); font-weight: 600; }

/* --- detail hero + related --- */
.eca-eyebrow {
	margin: 0 0 0.35rem; font-size: 0.72rem; text-transform: uppercase;
	letter-spacing: 0.08em; font-weight: 700; color: var(--forge-accent);
}
.eca-related { margin-top: var(--forge-space-lg); }
.eca-related h2 { font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); }
.eca-related ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.5rem; }
.eca-related li { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: baseline; padding-bottom: 0.5rem; border-bottom: 1px solid var(--forge-line); }
.eca-related a { color: var(--forge-ink); font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; min-height: 1.5rem; }
.eca-related a:hover { color: var(--forge-accent); text-decoration: underline; }
.eca-related span { color: var(--forge-muted); font-size: var(--forge-scale-small); }

/* --- designed pages: hero, stats, chips, sections --- */
.eca-hero { padding-block: clamp(2rem, 6vw, 4.5rem) var(--forge-space-lg); }
.eca-hero h1 { font-family: var(--forge-font-display); font-size: clamp(2rem, 1.2rem + 3vw, var(--forge-scale-h1)); line-height: 1.05; margin: 0 0 0.75rem; max-width: 20ch; text-wrap: balance; }
/* 20ch is a display-headline measure. A catalogue or activity title is a real
 * page title (often 40+ characters), so give it a wider box. */
.eca-hero--page h1 { max-width: 32ch; }
.eca-hero__lede { color: var(--forge-muted); font-size: 1.05rem; line-height: 1.6; max-width: 60ch; margin: 0; }
/* A hero that pairs copy with the school's own photography. The image is the
 * LCP element, so it is eager and high priority; width/height plus
 * aspect-ratio reserve its box, so the title cannot shift when it lands. */
.eca-hero__grid { display: grid; gap: var(--forge-space-lg); align-items: center; }
/* The copy column. A grid item will not shrink below its longest unbreakable
 * token by default, so the column declares min-width: 0 here rather than
 * letting a long email or activity name push the split hero wider than its
 * track (the same fix the contact cards needed). */
.eca-hero__copy { min-width: 0; }
@media (min-width: 60rem) { .eca-hero__grid--split { grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr); } }
.eca-photo { display: block; width: 100%; height: auto; border-radius: var(--forge-radius-lg, var(--forge-radius)); }
.eca-photo--hero { aspect-ratio: 3 / 2; object-fit: cover; }
.eca-figure { margin: 0 auto; padding-block: 0 var(--forge-space-lg); max-width: 48rem; }
.eca-actions { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; margin-top: var(--forge-space); }
.eca-cta--ghost { background: transparent; color: var(--forge-ink); border: 1px solid var(--forge-line-strong); }
.eca-cta--ghost:hover { border-color: var(--forge-accent); color: var(--forge-accent); filter: none; }
/* 6rem keeps three figures on one row at a 390px viewport (a 375px client
 * leaves 343px inside the shell; 3 x 6rem + 2 x 1rem = 320px). 8rem wrapped
 * the third figure onto its own row; 6.5rem missed by a single pixel. */
.eca-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(6rem, 1fr)); gap: var(--forge-space); margin: var(--forge-space-lg) 0 0; padding-top: var(--forge-space); border-top: 1px solid var(--forge-line); }
.eca-stats div { display: grid; gap: 0.15rem; }
.eca-stats dt { order: 2; color: var(--forge-muted); font-size: var(--forge-scale-small); text-transform: uppercase; letter-spacing: 0.06em; }
.eca-stats dd { order: 1; margin: 0; font-family: var(--forge-font-display); font-size: clamp(1.6rem, 1.2rem + 1.2vw, 2.4rem); font-weight: 700; line-height: 1; color: var(--forge-ink); }
.eca-section { padding-block: var(--forge-space-lg); }
.eca-section h2 { font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); margin: 0 0 0.5rem; }
/* Body copy at the full --forge-measure ran ~110 characters per line; 68ch is
 * inside the 45-75ch range where the eye can find the next line. */
.eca-prose p { max-width: 68ch; }
.eca-section__head { max-width: 62ch; margin-bottom: var(--forge-space); }
.eca-section__head p { color: var(--forge-muted); margin: 0; }
.eca-panel { border: 1px solid var(--forge-line); border-radius: var(--forge-radius); background: var(--forge-card, var(--forge-surface)); box-shadow: var(--forge-shadow-card); padding: var(--forge-space); }
.eca-panel h2 { margin-top: 0; }
.eca-chips { list-style: none; display: flex; flex-wrap: wrap; gap: 0.5rem; margin: 0; padding: 0; }
.eca-chip { display: inline-flex; align-items: center; gap: 0.45rem; min-height: 2.75rem; padding: 0.35rem 0.9rem; border: 1px solid var(--forge-line); border-radius: 999px; color: var(--forge-ink); text-decoration: none; background: var(--forge-surface); }
.eca-chip:hover { border-color: var(--forge-accent); color: var(--forge-accent); }
.eca-chip__count { color: var(--forge-muted); font-size: var(--forge-scale-small); font-variant-numeric: tabular-nums; }
.eca-featured { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--forge-space-sm); grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); }
.eca-feature { display: grid; gap: 0.3rem; height: 100%; padding: var(--forge-space-sm); border: 1px solid var(--forge-line); border-radius: var(--forge-radius); background: var(--forge-card, var(--forge-surface)); color: inherit; text-decoration: none; transition: border-color 120ms ease, translate 120ms ease; }
.eca-feature:hover { border-color: var(--forge-accent); translate: 0 -2px; }
.eca-feature__meta { color: var(--forge-muted); font-size: var(--forge-scale-small); }
.eca-steps-list { counter-reset: eca-step; list-style: none; margin: 0; padding: 0; display: grid; gap: var(--forge-space-sm); max-width: 68ch; }
.eca-steps-list li { display: grid; grid-template-columns: 2rem 1fr; gap: 0.75rem; align-items: start; }
.eca-steps-list li::before { counter-increment: eca-step; content: counter(eca-step); display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: 999px; background: var(--forge-accent); color: var(--forge-accent-ink); font-weight: 700; }
.eca-steps-list strong { display: block; }
.eca-steps-list p { margin: 0.15rem 0 0; color: var(--forge-muted); }
.eca-stages { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--forge-space-sm); grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); }
.eca-stages h3 { margin: 0 0 0.25rem; font-family: var(--forge-font-display); }
/* auto-fit, not auto-fill: three groups after the heading merge must fill the
 * row. auto-fill kept a fourth empty track, pinning the cards at ~260px and
 * forcing every address to break mid-word. */
.eca-contact-grid { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--forge-space-sm); grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); }
/* A grid item will not shrink below its longest unbreakable token by default.
 * Without min-width: 0 a long school address forced the card wider than its
 * track and the mailto was clipped at the panel edge (measured at 1440). */
.eca-contact-grid li { display: grid; gap: 0.25rem; min-width: 0; align-content: start; }

/* The contact body on a desktop. Three full-width sections left two thirds of
 * a 1440px canvas empty and gave the page four different content widths; the
 * form is now the primary column and the people/help rail fills beside it.
 * Stacked below 60rem, which is what a phone already wants. */
.eca-contact-layout { display: grid; gap: var(--forge-space-lg); align-items: start; }
@media (min-width: 60rem) {
	.eca-contact-layout { grid-template-columns: minmax(0, 46rem) minmax(0, 1fr); }
	/* Without a form the rail IS the page: no empty primary column. */
	.eca-contact-layout--single { grid-template-columns: minmax(0, 1fr); }
}
.eca-contact-layout__side {
	display: grid; gap: var(--forge-space-lg); align-content: start; min-width: 0;
}
.eca-contact-layout__side h2 { font-family: var(--forge-font-display); font-size: var(--forge-scale-h3); margin: 0 0 0.5rem; }
/* The rail is ~27rem wide: three tiles across it produced 90px cards, so its
 * cards stack and read as a list of people. */
.eca-contact-grid--stack { grid-template-columns: minmax(0, 1fr); }
.eca-contact-grid span { color: var(--forge-muted); font-size: var(--forge-scale-small); }
/* A mailto has no break opportunity, so give it one rather than let it clip.
 * 0.95rem fits a 35-character school address inside a three-up card at 1440;
 * at the inherited body size every address broke mid-word. */
.eca-contact-grid a { color: var(--forge-accent); font-size: 0.95rem; text-decoration: underline; text-underline-offset: 2px; overflow-wrap: anywhere; }
/* People who share a heading (two "Sport enquiries" teams) collapse into one
 * card; each row keeps its own role line and address. */
.eca-contact-entry { display: grid; gap: 0.15rem; }
.eca-contact-entry + .eca-contact-entry { margin-top: 0.4rem; }

/* --- enquiry form -------------------------------------------------------
 * Token-only styling so the form belongs to the design system rather than
 * sitting on top of it:
 *   - the field surface is the RAISED token, so a control reads as a control;
 *   - the boundary is line-strong (the 3:1 functional border); the plain line
 *     token is a decorative hairline and an input boundary must be visible
 *     (WCAG 1.4.11);
 *   - 1rem minimum type size, so focusing a field on iOS does not zoom the page;
 *   - 44px minimum hit area on every control (WCAG 2.5.8 / mobile guidance). */
.eca-form { display: grid; gap: var(--forge-space); margin-top: var(--forge-space); }
/* The PANEL is the measure now (46rem). A nested 40rem cap left a 64px gutter
 * on one side only, which reads as a broken alignment rather than a measure. */
/* A form panel spans the reading measure, not the site measure: a 40rem form
 * inside a 75rem panel leaves half the card empty and reads as a layout bug. */
.eca-panel--form { max-width: 46rem; }
.eca-form__intro { margin: 0; color: var(--forge-muted); max-width: 68ch; }
.eca-field { display: grid; gap: 0.3rem; }
.eca-field__label { font-weight: 600; }
.eca-field__input {
	width: 100%; min-height: 2.75rem; padding: 0.6rem 0.7rem;
	border: 1px solid var(--forge-line-strong, var(--forge-line));
	border-radius: var(--forge-radius-sm);
	background: var(--forge-card, var(--forge-surface));
	color: var(--forge-ink); font: inherit; font-size: max(1rem, var(--forge-scale-body));
}
.eca-field__input--area { min-height: 9rem; resize: vertical; line-height: 1.55; }
.eca-field__input:focus-visible { outline: 2px solid var(--forge-accent); outline-offset: 2px; border-color: var(--forge-accent); }
.eca-field__input[aria-invalid='true'] { border-color: #b3261e; border-width: 2px; }
.eca-field__help { margin: 0; color: var(--forge-muted); font-size: max(0.875rem, var(--forge-scale-small)); }
/* An error is never colour alone (WCAG 1.4.1): the sentence carries the
 * meaning and the border only reinforces it. */
.eca-field__error { margin: 0; color: #b3261e; font-size: max(0.875rem, var(--forge-scale-small)); font-weight: 600; }
.eca-field__error[hidden] { display: none; }
.eca-form__actions { margin: 0; }
.eca-form__actions .eca-cta { min-height: 2.75rem; cursor: pointer; }
.eca-form__actions .eca-cta[disabled] { opacity: 0.65; cursor: progress; }
.eca-form__status { margin: 0; font-weight: 600; min-height: 1.5rem; }
.eca-form__status[data-state='error'] { color: #b3261e; }
.eca-form__status[data-state='ok'] { color: var(--forge-ink); }
/* The honeypot is for bots, not screen readers: off-canvas AND removed from
 * the accessibility tree, so a real visitor never meets it (WCAG 3.3.4). */
.eca-form__hp { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.eca-form__fallback { margin: 0; }
.eca-link-list { margin: 0.5rem 0 0; padding-left: 1.1rem; display: grid; gap: 0.35rem; }
.eca-link-list a { color: var(--forge-ink); text-decoration: underline; text-underline-offset: 2px; display: inline-flex; align-items: center; min-height: 1.5rem; }
.eca-link-list a:hover { color: var(--forge-accent); }
@media (prefers-reduced-motion: reduce) {
	.eca-feature, .eca-card { transition: none; }
	.eca-feature:hover { translate: none; }
	.eca-card:hover { transform: none; }
	.eca-cal__day { transition: none; }
}

/* --- print: schools print the timetable --- */
@media print {
	.eca-rail, .eca-subnav, .eca-banner, .eca-cta { display: none !important; }
	.eca-tt, .eca-cal { font-size: 10pt; }
	.eca-cal td { height: auto; }
	.eca-card { break-inside: avoid; box-shadow: none; }
}
`;

// ---------------------------------------------------------------------------
// Components
// ---------------------------------------------------------------------------

function activityCard(): string {
	return `---
// ActivityCard — one activity, rendered server-side in one of two shapes.
//
// \`row\` is the LIST view a builder's day pages use: a single line of title,
// time, venue, year groups and type, 51px tall in the source's own measurement
// (eca.directory /tuesday/: 31 rows, /junior-school-list/: 105). \`card\` is the
// catalogue tile. Both carry the SAME data-* contract, so the facet island
// filters either without knowing which one it is looking at.
import { ecaBasePath } from '../../lib/eca.generated.ts';
import { bookingLabel, formatClock } from '../../forge/eca.ts';
import type { EcaRecord } from '../../forge/eca.ts';
import ShortlistButton from './ShortlistButton.astro';

interface Props {
	record: EcaRecord;
	variant?: 'card' | 'row';
	/** Print the day inside the row (a list page; a day page implies it). */
	showDay?: boolean;
}

const { record, variant = 'card', showDay = false } = Astro.props;
const href = ecaBasePath + '/' + record.slug + '/';
const days = record.schedule.days.length > 0 ? record.schedule.days.join( ' & ' ) : null;
const start = formatClock( record.schedule.start );
const end = formatClock( record.schedule.end );
const when = days && start ? ( end ? days + ' · ' + start + ' – ' + end : days + ' · ' + start ) : days ?? 'Schedule to be confirmed';
const time = start ? ( end ? start + ' – ' + end : start ) : null;
const years =
	record.yearGroups === null
		? null
		: record.yearGroups.from === record.yearGroups.to
			? 'Year ' + record.yearGroups.from
			: 'Years ' + record.yearGroups.from + '–' + record.yearGroups.to;
const typeLabel = record.type ? record.type.replace( /[-_]+/g, ' ' ) : 'activity';
const text = [ record.title, record.summary, record.provider ?? '', record.venue ?? '' ].join( ' ' ).toLowerCase();
---

<li
	class:list={ [ variant === 'row' ? 'eca-row' : 'eca-card' ] }
	data-eca-card
	data-day={ record.schedule.days.join( ' ' ) }
	data-stage={ record.stages.join( ' ' ) }
	data-type={ record.type ?? '' }
	data-year-from={ record.yearGroups?.from ?? '' }
	data-year-to={ record.yearGroups?.to ?? '' }
	data-time={ record.schedule.timeOfDay ?? '' }
	data-availability={ record.capacity.state }
	data-price={ record.pricing.paid ? 'paid' : 'free' }
	data-text={ text }
>
	{variant === 'row' ? (
		<>
			<a class="eca-row__title" href={ href }>{ record.title }</a>
			{ showDay && days && <span class="eca-row__day">{ days }</span> }
			<span class="eca-row__when">{ time ?? when }</span>
			<span class="eca-row__venue">{ record.venue ?? '' }</span>
			<span class="eca-row__meta">
				{ years && <span class="eca-row__years">{ years }</span> }
				<span class="eca-row__type">{ typeLabel }</span>
				{ record.pricing.paid && <span class="eca-tag eca-tag--price">{ record.pricing.display ?? 'Paid' }</span> }
				{ record.capacity.state === 'full' && <span class="eca-tag eca-tag--full">Full</span> }
				{ record.capacity.state === 'waitlist' && <span class="eca-tag eca-tag--full">Waitlist</span> }
			</span>
			<span class="eca-row__actions">
				<ShortlistButton slug={ record.slug } />
			</span>
		</>
	) : (
		<>
			<a class="eca-card__link" href={ href }>
		<span class="eca-card__top">
			<span class="eca-card__type">{ typeLabel }</span>
			{ record.code && <span class="eca-tag">{ record.code }</span> }
		</span>
		<h3 class="eca-card__title">{ record.title }</h3>
		<span class="eca-card__when">{ when }</span>
		<span class="eca-card__meta">
			{ record.venue && <span>{ record.venue }</span> }
			{ years && <span>{ years }</span> }
			{ record.provider && <span>with { record.provider }</span> }
		</span>
		<span class="eca-card__foot">
					{ record.pricing.paid ? (
						<span class="eca-tag eca-tag--price">{ record.pricing.display ?? 'Paid' }</span>
					) : (
						<span class="eca-tag eca-tag--free">Free</span>
					) }
					<span class="eca-tag">{ bookingLabel( record.booking.type, record.booking.requiresAudition ) }</span>
					{ record.capacity.state === 'full' && <span class="eca-tag eca-tag--full">Full</span> }
					{ record.capacity.state === 'waitlist' && <span class="eca-tag eca-tag--full">Waitlist</span> }
				</span>
			</a>
			<div class="eca-card__actions">
				<ShortlistButton slug={ record.slug } />
			</div>
		</>
	)}
</li>
`;
}

function bookingBanner(): string {
	return `---
// BookingBanner — the one fact a family plans around.
//
// Rendered at BUILD time (correct in the static output, and the no-JS answer),
// then corrected by a ~20-line island on load, because a build that predates
// the booking window would otherwise tell parents the wrong thing during the
// exact three days that matter.
import { bookingState, zonedStamp } from '../../forge/eca.ts';
import { ecaConfig } from '../../lib/eca.generated.ts';

const window = ecaConfig.booking?.window;
const timezone = ecaConfig.timezone ?? 'UTC';
const termStart = ecaConfig.terms?.[ 0 ]?.start;
const url = ecaConfig.booking?.url ?? null;
const label = ecaConfig.booking?.label ?? 'Book';
const built = window ? bookingState( zonedStamp( new Date(), timezone ), window, termStart ) : null;
---

{ built && (
	<aside class="eca-banner" data-eca-banner data-phase={ built.phase } data-window={ JSON.stringify( window ) } data-term={ termStart ?? '' }>
		<strong data-eca-banner-label>{ built.label }</strong>
		{ built.detail && <span data-eca-banner-detail>{ built.detail }</span> }
		{ url && <a href={ url }>{ label }</a> }
	</aside>
) }

{ built && (
	<script>
		// Mirrors bookingState() in src/forge/eca.ts — keep the vocabulary in
		// sync: before | open | closed | allocations | running.
		const el = document.querySelector( '[data-eca-banner]' );
		if ( el ) {
			const win = JSON.parse( el.getAttribute( 'data-window' ) || 'null' );
			const term = el.getAttribute( 'data-term' ) || '';
			if ( win && win.opens ) {
				const now = new Date();
				const pad = ( n: number ) => String( n ).padStart( 2, '0' );
				const stamp = now.getFullYear() + '-' + pad( now.getMonth() + 1 ) + '-' + pad( now.getDate() ) + 'T' + pad( now.getHours() ) + ':' + pad( now.getMinutes() );
				let phase = 'running';
				if ( now < new Date( win.opens ) ) phase = 'before';
				else if ( now <= new Date( win.closes ) ) phase = 'open';
				else if ( win.allocations && now < new Date( win.allocations ) ) phase = 'closed';
				else if ( term && stamp < term ) phase = 'allocations';
				el.setAttribute( 'data-phase', phase );
			}
		}
	</script>
) }
`;
}

function breadcrumbs(): string {
	return `---
// Breadcrumbs — the visible trail and its BreadcrumbList JSON-LD from ONE array.
//
// Google requires the structured data to match a trail the visitor can see, so
// deriving both from the same list is the only way they cannot drift. The last
// crumb is plain text with aria-current, per the W3C breadcrumb pattern.
interface Crumb {
	label: string;
	href?: string;
}

interface Props {
	trail: Crumb[];
}

const { trail } = Astro.props;
const origin = Astro.site ?? Astro.url;
const absolute = ( href?: string ) => ( href ? new URL( href, origin ).toString() : undefined );
const jsonLd = {
	'@context': 'https://schema.org',
	'@type': 'BreadcrumbList',
	itemListElement: trail.map( ( crumb, index ) => ( {
		'@type': 'ListItem',
		position: index + 1,
		name: crumb.label,
		...( absolute( crumb.href ) ? { item: absolute( crumb.href ) } : {} ),
	} ) ),
};
---

<nav class="eca-crumbs" aria-label="Breadcrumb">
	<ol>
		{ trail.map( ( crumb, index ) => (
			<li>
				{ index < trail.length - 1 && crumb.href ? (
					<a href={ crumb.href }>{ crumb.label }</a>
				) : (
					<span aria-current="page">{ crumb.label }</span>
				) }
			</li>
		) ) }
	</ol>
</nav>
<script type="application/ld+json" set:html={ JSON.stringify( jsonLd ) } />
`;
}

function catalogue(): string {
	return `---
// Catalogue — the facet rail + the card grid + the island.
import '../../styles/eca.css';
import ActivityCard from './ActivityCard.astro';
import Breadcrumbs from './Breadcrumbs.astro';
import type { EcaFacets, EcaRecord } from '../../forge/eca.ts';
import { ecaBasePath } from '../../lib/eca.generated.ts';

interface Props {
	title: string;
	intro?: string;
	records: EcaRecord[];
	facets: EcaFacets;
	/** Set on a landing page: the facet that is already applied server-side. */
	active?: { key: string; value: string; label: string };
	/** Landing pages keep the rail off — they are one dimension already. */
	showFacets?: boolean;
	total?: number;
	/** \`rows\` is the LIST view a builder’s day and list pages use: one line per
	 * activity. \`cards\` is the catalogue tile grid. */
	layout?: 'cards' | 'rows';
	/** A list page prints the day inside each row; a day page implies it. */
	showDay?: boolean;
	/** Rows per line. A day page is a timetable (1); a full list page packs 3
	 * across, as the source does (105 activities in 6435px). */
	rowColumns?: number;
	/** The breadcrumb trail; defaults to Home > Activities (> this page). */
	trail?: Array<{ label: string; href?: string }>;
}

const { title, intro, records, facets, active, showFacets = true, total, layout = 'cards', showDay = false, rowColumns = 1, trail } = Astro.props;
const crumbs = trail ?? [
	{ label: 'Home', href: '/' },
	{ label: 'Activities', href: ecaBasePath + '/' },
	...( title === 'Activities' ? [] : [ { label: title } ] ),
];
const yearValues = facets.yearGroup.map( ( entry ) => entry.value );
---

<section class="eca-shell eca-hero eca-hero--page" data-pagefind-body>
	<Breadcrumbs trail={ crumbs } />
	<nav class="eca-subnav" aria-label="ECA sections">
		<a href={ ecaBasePath + '/' }>All activities</a>
		<a href="/calendar/">Calendar</a>
		<a href="/terms/">Term dates</a>
		<a href="/help/">Help</a>
		<a href="/shortlist/">Shortlist</a>
	</nav>
	<h1>{ title }</h1>
	{ intro && <p class="eca-lede">{ intro }</p> }
	{ active && (
		<p class="eca-count">
			Showing { records.length } of { total ?? facets.total } · <a href={ ecaBasePath + '/' }>all activities</a>
		</p>
	) }

	<h2 class="eca-sr" id="eca-results-heading">Results</h2>
	<div class:list={ [ 'eca-layout', showFacets ? '' : 'eca-layout--full' ] }>
		{ showFacets && (
			<>
				<button type="button" class="eca-rail-toggle" data-eca-rail-toggle aria-expanded="false" aria-controls="eca-rail" hidden>
					Filters<span class="eca-rail-toggle__n" data-eca-rail-count hidden></span>
				</button>
				<form class="eca-rail" id="eca-rail" data-eca-facets aria-label="Filter activities">
				<fieldset>
					<legend>Search</legend>
					<input type="search" name="q" placeholder="Coding, chess, sailing…" data-eca-search />
				</fieldset>

				{ facets.day.length > 0 && (
					<fieldset data-eca-group="day">
						<legend>Day</legend>
						{ facets.day.map( ( entry ) => (
							<label><input type="checkbox" value={ entry.value } /> { entry.label } <span class="eca-n">{ entry.count }</span></label>
						) ) }
					</fieldset>
				) }

				{ facets.stage.length > 0 && (
					<fieldset data-eca-group="stage">
						<legend>School</legend>
						{ facets.stage.map( ( entry ) => (
							<label><input type="checkbox" value={ entry.value } /> { entry.label } <span class="eca-n">{ entry.count }</span></label>
						) ) }
					</fieldset>
				) }

				{ facets.type.length > 0 && (
					<fieldset data-eca-group="type">
						<legend>Type</legend>
						{ facets.type.map( ( entry ) => (
							<label><input type="checkbox" value={ entry.value } /> { entry.label } <span class="eca-n">{ entry.count }</span></label>
						) ) }
					</fieldset>
				) }

				{ yearValues.length > 0 && (
					<fieldset>
						<legend>Year group</legend>
						<select data-eca-year>
							<option value="">Any year</option>
							{ yearValues.map( ( year ) => <option value={ year }>Year { year }</option> ) }
						</select>
					</fieldset>
				) }

				{ facets.timeOfDay.length > 0 && (
					<fieldset data-eca-group="time">
						<legend>Time of day</legend>
						{ facets.timeOfDay.map( ( entry ) => (
							<label><input type="checkbox" value={ entry.value } /> { entry.label } <span class="eca-n">{ entry.count }</span></label>
						) ) }
					</fieldset>
				) }

				{ facets.price.length > 0 && (
					<fieldset data-eca-group="price">
						<legend>Cost</legend>
						{ facets.price.map( ( entry ) => (
							<label><input type="checkbox" value={ entry.value } /> { entry.label } <span class="eca-n">{ entry.count }</span></label>
						) ) }
					</fieldset>
				) }

				{ facets.category.length > 0 && (
					<fieldset>
						<legend>Category</legend>
						{ facets.category.map( ( entry ) => (
							<a href={ '/category/' + entry.value + '/' }>{ entry.label } <span class="eca-n">{ entry.count }</span></a>
						) ) }
					</fieldset>
				) }
			</form>
			</>
		) }

		<div>
			{ showFacets && <p class="eca-count" data-eca-result-count aria-live="polite">{ records.length } activities</p> }
			<ul class:list={ [ layout === 'rows' ? 'eca-rows' : 'eca-grid', layout === 'rows' && rowColumns > 1 ? 'eca-rows--multi' : '' ] } data-eca-grid>
				{ records.map( ( record ) => <ActivityCard record={ record } variant={ layout === 'rows' ? 'row' : 'card' } showDay={ showDay } /> ) }
			</ul>
			<p class="eca-empty" data-eca-empty hidden>
				No activities match those filters. <button type="button" data-eca-reset>Clear them</button>
			</p>
		</div>
	</div>
</section>

{ showFacets && (
	<script>
		// Progressive enhancement: every card is already in the DOM, so the island
		// only toggles [hidden]. No-JS visitors get the full catalogue.
		const rail = document.querySelector< HTMLElement >( '[data-eca-facets]' );
		const grid = document.querySelector< HTMLElement >( '[data-eca-grid]' );
		if ( rail && grid ) {
			const cards = Array.from( grid.querySelectorAll< HTMLElement >( '[data-eca-card]' ) );
			const empty = document.querySelector< HTMLElement >( '[data-eca-empty]' );
			const count = document.querySelector< HTMLElement >( '[data-eca-result-count]' );
			const year = rail.querySelector< HTMLInputElement >( '[data-eca-year]' );
			const search = rail.querySelector< HTMLInputElement >( '[data-eca-search]' );

			// Mobile disclosure. The button ships hidden and is revealed here, so a
			// no-JS visitor never meets a dead control; below 60rem the rail starts
			// collapsed instead of filling the first screen with checkbox groups.
			// The media query mirrors the stylesheet's breakpoint exactly.
			const toggle = document.querySelector< HTMLButtonElement >( '[data-eca-rail-toggle]' );
			const badge = document.querySelector< HTMLElement >( '[data-eca-rail-count]' );
			const narrow = window.matchMedia( '(max-width: 59.9375rem)' );
			if ( toggle ) {
				toggle.hidden = false;
				if ( narrow.matches ) rail.dataset.collapsed = 'true';
				const sync = () => {
					toggle.setAttribute( 'aria-expanded', String( rail.dataset.collapsed !== 'true' ) );
				};
				toggle.addEventListener( 'click', () => {
					const opening = rail.dataset.collapsed === 'true';
					rail.dataset.collapsed = opening ? 'false' : 'true';
					sync();
					if ( opening ) rail.querySelector< HTMLElement >( 'input, select' )?.focus();
				} );
				rail.addEventListener( 'keydown', ( event ) => {
					if ( event.key === 'Escape' && narrow.matches ) {
						rail.dataset.collapsed = 'true';
						sync();
						toggle.focus();
					}
				} );
				// Rotating to landscape must never leave the rail stuck collapsed.
				narrow.addEventListener( 'change', () => {
					if ( ! narrow.matches ) rail.dataset.collapsed = 'false';
					sync();
				} );
				sync();
			}

			const checked = ( name: string ) =>
				Array.from( rail.querySelectorAll< HTMLInputElement >( '[data-eca-group="' + name + '"] input:checked' ) )
					.map( ( input ) => input.value );

			const apply = () => {
				const days = checked( 'day' );
				const stages = checked( 'stage' );
				const types = checked( 'type' );
				const times = checked( 'time' );
				const prices = checked( 'price' );
				const wantYear = year && year.value ? Number( year.value ) : null;
				const query = search && search.value ? search.value.trim().toLowerCase() : '';
				// While the rail is collapsed, the button carries the count — otherwise
				// a filtered, mostly-empty list looks like a bug on a phone.
				const activeFilters =
					days.length + stages.length + types.length + times.length + prices.length +
					( wantYear !== null ? 1 : 0 ) + ( query ? 1 : 0 );
				if ( badge ) {
					badge.textContent = activeFilters > 0 ? String( activeFilters ) : '';
					badge.hidden = activeFilters === 0;
				}
				let shown = 0;

				for ( const card of cards ) {
					const read = ( name: string ) => ( card.getAttribute( 'data-' + name ) || '' ).split( ' ' ).filter( Boolean );
					const from = Number( card.getAttribute( 'data-year-from' ) || 0 );
					const to = Number( card.getAttribute( 'data-year-to' ) || 0 );
					let visible = true;
					if ( days.length && ! days.some( ( value ) => read( 'day' ).indexOf( value ) !== -1 ) ) visible = false;
					if ( stages.length && ! stages.some( ( value ) => read( 'stage' ).indexOf( value ) !== -1 ) ) visible = false;
					if ( types.length && types.indexOf( card.getAttribute( 'data-type' ) || '' ) === -1 ) visible = false;
					if ( times.length && times.indexOf( card.getAttribute( 'data-time' ) || '' ) === -1 ) visible = false;
					if ( prices.length && prices.indexOf( card.getAttribute( 'data-price' ) || '' ) === -1 ) visible = false;
					if ( wantYear !== null ) {
						if ( ! from || ! to || wantYear < from || wantYear > to ) visible = false;
					}
					if ( query && ( card.getAttribute( 'data-text' ) || '' ).indexOf( query ) === -1 ) visible = false;
					card.hidden = ! visible;
					if ( visible ) shown += 1;
				}

				if ( count ) count.textContent = shown === 1 ? '1 activity' : shown + ' activities';
				if ( empty ) empty.hidden = shown > 0;
			};

			rail.addEventListener( 'change', apply );
			if ( search ) search.addEventListener( 'input', apply );
			const reset = document.querySelector< HTMLElement >( '[data-eca-reset]' );
			if ( reset ) {
				reset.addEventListener( 'click', () => {
					( rail as HTMLFormElement ).reset();
					apply();
				} );
			}
			apply();
		}
	</script>
) }

<script>
	// Outside the facet-rail conditional on purpose: a landing page hides the
	// rail but still renders save buttons.
	import { initShortlistButtons } from '../../lib/eca-shortlist.ts';
	initShortlistButtons();
</script>
`;
}

// ---------------------------------------------------------------------------
// Pages
// ---------------------------------------------------------------------------

function homePage( basePath: string, schoolName: string, handPages: boolean, yearGroups: number, photos: { hero?: string; about?: string; heroAlt?: string } ): string {
	const aboutHref = handPages ? '/about-us/' : '/help/';
	const contactHref = handPages ? '/contact-us/' : '/help/';
	return `---
// The designed home page — the catalogue's front door, not a CMS page body.
import Base from '../layouts/Base.astro';
import '../styles/eca.css';
import { catalogue } from '../lib/eca-site.ts';
import { ecaBasePath } from '../lib/eca.generated.ts';

const { records, facets } = await catalogue();
const featured = records.slice( 0, 6 );
// A multi-day facet ("Monday Tuesday …") has no single-day route.
const days = facets.day.filter( ( entry ) => ! /\\s/.test( entry.value ) );
// Stage facets come from the profile's stage list, so they exist even on a
// build without the protected meta the type and category facets need.
const heroPhoto = ${ JSON.stringify( photos.hero ?? '' ) };
const heroAlt = ${ JSON.stringify( photos.heroAlt ?? 'A pupil in school uniform pointing at an illustrated rocket trajectory and an Olympic Games scoreboard' ) };
const stages = facets.stage;
const totalYearGroups = ${ yearGroups };
const description = 'Every extra-curricular activity at ${ schoolName } — browse by day, school, year group and type, then book in a couple of clicks.';
const canonical = new URL( '/', Astro.site ?? Astro.url ).toString();
---

<Base title={ 'Activities and clubs | ${ schoolName }' } description={ description } canonical={ canonical }>
	<div>
		<section class="eca-hero eca-shell">
			<div class:list={ [ 'eca-hero__grid', heroPhoto && 'eca-hero__grid--split' ] }>
				<div class="eca-hero__copy">
					<p class="eca-eyebrow">Extra-curricular programme</p>
					<h1>Find your thing at ${ schoolName }</h1>
					<p class="eca-hero__lede">Every club, society, squad and academy in one place — searchable by day, school and year group, with booking in a couple of clicks.</p>
					<p class="eca-actions">
						<a class="eca-cta" href={ ecaBasePath + '/' }>Browse all { records.length } activities</a>
						<a class="eca-cta eca-cta--ghost" href="/calendar/">See the term calendar</a>
					</p>
				</div>
				{ heroPhoto && (
					<img class="eca-photo eca-photo--hero" src={ heroPhoto } alt={ heroAlt } width="1600" height="1068" fetchpriority="high" decoding="async" />
				) }
			</div>
			<dl class="eca-stats">
				<div><dt>Activities</dt><dd>{ records.length }</dd></div>
				<div><dt>Days</dt><dd>{ days.length }</dd></div>
				{ facets.type.length > 0 && <div><dt>Types</dt><dd>{ facets.type.length }</dd></div> }
				{ totalYearGroups > 0 && <div><dt>Year groups</dt><dd>{ totalYearGroups }</dd></div> }
			</dl>
		</section>

		{ days.length > 0 && (
			<section class="eca-section eca-shell" aria-labelledby="eca-by-day">
				<h2 id="eca-by-day">Browse by day</h2>
				<ul class="eca-chips">
					{ days.map( ( day ) => (
						<li>
							<a class="eca-chip" href={ '/day/' + day.value.toLowerCase() + '/' }>
								{ day.label } <span class="eca-chip__count">{ day.count }</span>
							</a>
						</li>
					) ) }
					<li><a class="eca-chip" href={ ecaBasePath + '/' }>All activities</a></li>
				</ul>
			</section>
		) }

		{ stages.length > 0 && (
			<section class="eca-section eca-shell" aria-labelledby="eca-by-stage">
				<h2 id="eca-by-stage">Browse by school</h2>
				<ul class="eca-chips">
					{ stages.map( ( stage ) => (
						<li>
							<a class="eca-chip" href={ '/stage/' + stage.value + '/' }>
								{ stage.label } <span class="eca-chip__count">{ stage.count }</span>
							</a>
						</li>
					) ) }
				</ul>
			</section>
		) }

		{ featured.length > 0 && (
			<section class="eca-section eca-shell" aria-labelledby="eca-featured">
				<div class="eca-section__head">
					<h2 id="eca-featured">A few to start with</h2>
					<p>Pulled from across the week — the full list is filterable by day, type and year group.</p>
				</div>
				<ul class="eca-featured">
					{ featured.map( ( record ) => (
						<li>
							<a class="eca-feature" href={ record.url }>
								<span class="eca-card__type">{ record.type ?? 'Activity' }</span>
								<strong>{ record.title }</strong>
								<span class="eca-feature__meta">{ [ record.schedule.day, record.schedule.start ].filter( Boolean ).join( ' · ' ) || 'See timetable' }</span>
								{ record.venue && <span class="eca-feature__meta">{ record.venue }</span> }
							</a>
						</li>
					) ) }
				</ul>
				<p class="eca-actions">
					<a class="eca-cta eca-cta--ghost" href={ ecaBasePath + '/' }>See all { records.length } activities</a>
				</p>
			</section>
		) }

		<section class="eca-section eca-shell" aria-labelledby="eca-how">
			<div class="eca-panel">
				<h2 id="eca-how">How booking works</h2>
				<ol class="eca-steps-list">
					<li><div><strong>Browse</strong><p>Filter by day, school, year group or type until you find the right fit.</p></div></li>
					<li><div><strong>Book</strong><p>Open the activity and follow the booking hand-off. Auditions and paid clubs are marked on the page.</p></div></li>
					<li><div><strong>Attend</strong><p>Turn up at the listed venue — add the weekly .ics to your own calendar from the activity page.</p></div></li>
				</ol>
				<p class="eca-actions">
					<a class="eca-cta" href="/help/">Booking steps and answers</a>
					<a class="eca-cta eca-cta--ghost" href="${ aboutHref }">About the programme</a>
				</p>
			</div>
		</section>

		<section class="eca-section eca-shell">
			<div class="eca-panel">
				<h2>Questions?</h2>
				<p>Ask the ECA team, or read how the programme is run.</p>
				<p class="eca-actions">
					<a class="eca-cta" href="${ contactHref }">Contact the ECA team</a>
					<a class="eca-cta eca-cta--ghost" href="/terms/">Term dates</a>
				</p>
			</div>
		</section>
	</div>
</Base>
`;
}

function aboutPage( profile: SiteProfile, basePath: string ): string {
	const schoolName = profile.eca?.schoolName ?? profile.name ?? 'the school';
	const stages = ( profile.eca?.stages ?? [] ).map( ( stage ) => ( {
		label: stage.label,
		blurb: stage.blurb ?? '',
		years: stage.yearGroups
			? stage.yearGroups.from === stage.yearGroups.to
				? 'Year ' + stage.yearGroups.from
				: 'Years ' + stage.yearGroups.from + '–' + stage.yearGroups.to
			: '',
	} ) );
	return `---
// The designed About page — replaces the CMS page of the same slug.
import Base from '../layouts/Base.astro';
import '../styles/eca.css';
import { catalogue } from '../lib/eca-site.ts';
	const stages = ${ JSON.stringify( stages ) };
	const aboutPhoto = ${ JSON.stringify( profile.eca?.photos?.about ?? '' ) };
	const aboutAlt = ${ JSON.stringify( profile.eca?.photos?.aboutAlt ?? `Pupils taking part in extra-curricular activities at ${ schoolName }` ) };
// Counts are read at build time, so the copy states the catalogue's real size
// instead of a number that drifts the moment a club is added.
const { records, facets } = await catalogue();
const activityCount = records.length;
const dayCount = facets.day.length;
const description = 'How the extra-curricular programme at ${ schoolName } is run: what is on offer, how the school day fits around it, and how pupils join.';
const canonical = new URL( '/about-us/', Astro.site ?? Astro.url ).toString();
---

<Base title={ 'About the programme | ${ schoolName }' } description={ description } canonical={ canonical }>
	<div>
		<section class="eca-hero eca-shell">
			<p class="eca-eyebrow">About</p>
			<h1>A programme, not a timetable</h1>
			<p class="eca-hero__lede">${ schoolName } runs clubs, societies, squads and academies across the school week. The catalogue is the front door: everything in one place, with the day, venue and year groups stated up front.</p>
		</section>

		{ aboutPhoto && (
			<figure class="eca-shell eca-figure">
				<img class="eca-photo" src={ aboutPhoto } alt={ aboutAlt } width="1600" height="900" loading="lazy" decoding="async" />
			</figure>
		) }

		<section class="eca-section eca-shell eca-prose" aria-labelledby="eca-what">
			<h2 id="eca-what">What is on offer</h2>
			<p>Clubs and societies meet weekly, sports squads and academies train and compete, and a few programmes run once a term. The catalogue currently lists { activityCount } activities across { dayCount } days of the school week. Each activity page states who runs it, where it meets, which year groups can join, and how places are allocated.</p>
			<p>Some activities are free and some are paid; some require an audition or trial. Those facts are shown on the card and the detail page rather than buried in a form.</p>
		</section>

		<section class="eca-section eca-shell eca-prose" aria-labelledby="eca-system">
			<h2 id="eca-system">About this catalogue</h2>
			<p>This is the programme's public catalogue, not a booking system. It reads the school's activity records — day, venue, year groups, cost and how places are allocated — and presents them in one searchable place.</p>
			<ul class="eca-link-list">
				<li><strong>Find</strong> — filter by day, school, year group, type, time and cost.</li>
				<li><strong>Shortlist</strong> — save activities in this browser; nothing is sent to the school.</li>
				<li><strong>Plan</strong> — the term calendar, term dates and a weekly .ics reminder for each activity.</li>
				<li><strong>Book</strong> — the booking button hands off to the school's booking system, where places are allocated.</li>
			</ul>
		</section>

		{ stages.length > 0 && (
			<section class="eca-section eca-shell" aria-labelledby="eca-stages">
				<h2 id="eca-stages">Junior and Senior</h2>
				<p class="eca-lede">Activities are timetabled by stage: { stages.map( ( stage ) => stage.label + ( stage.years ? ' (' + stage.years + ')' : '' ) ).join( '; ' ) }. A pupil joins the stage that matches their year group.</p>
				<ul class="eca-stages">
					{ stages.map( ( stage ) => (
						<li class="eca-panel">
							<h3>{ stage.label }</h3>
							{ stage.years && <p class="eca-count">{ stage.years }</p> }
							{ stage.blurb && <p>{ stage.blurb }</p> }
						</li>
					) ) }
				</ul>
			</section>
		) }

		<section class="eca-section eca-shell" aria-labelledby="eca-how">
			<h2 id="eca-how">How pupils join</h2>
			<ol class="eca-steps-list">
				<li><div><strong>Find the right fit</strong><p>Browse by day, school, year group or type. Every listing states the commitment up front.</p></div></li>
				<li><div><strong>Book or apply</strong><p>Follow the button on the activity page. Auditions and paid clubs are marked before you commit.</p></div></li>
				<li><div><strong>Turn up</strong><p>The venue and time are on the page; the weekly .ics adds the slot to a calendar.</p></div></li>
			</ol>
			<p class="eca-actions">
				<a class="eca-cta" href="${ basePath }/">Browse the catalogue</a>
				<a class="eca-cta eca-cta--ghost" href="/contact-us/">Contact the ECA team</a>
			</p>
		</section>
	</div>
</Base>
`;
}

function contactPage( profile: SiteProfile, basePath: string ): string {
	const schoolName = profile.eca?.schoolName ?? profile.name ?? 'the school';
	const contact = profile.contact ?? {};
	// Two teams can share a heading ("Sport enquiries" appears twice at BSC).
	// Render the heading once and list each team's role and address beneath it
	// instead of repeating an identical card title.
	const groups: Array< { label: string; entries: Array< { role?: string; email: string } > } > = [];
	for ( const person of contact.people ?? [] ) {
		// A contact card needs both a name and an address; the profile's fields are
		// optional, and a card with neither is not a contact.
		if ( ! person.label || ! person.email ) continue;
		const entry = { role: person.role, email: person.email };
		const existing = groups.find( ( group ) => group.label === person.label );
		if ( existing ) {
			existing.entries.push( entry );
		} else {
			groups.push( { label: person.label, entries: [ entry ] } );
		}
	}
	// One list, not two. The page used to render four hardcoded destinations and
	// then a SECOND list from `contact.links`, so a profile that named the same
	// destination showed it twice — "Booking steps and answers" appeared at the
	// top and the bottom of the same box (2026-11-30). Merge by href: the
	// defaults keep their order, and a profile row only adds a new destination.
	const helpLinks: Array< { label: string; href: string } > = [
		{ label: 'Booking steps and answers', href: '/help/' },
		{ label: 'Term dates', href: '/terms/' },
		{ label: 'The term calendar', href: '/calendar/' },
		{ label: 'The activity catalogue', href: `${ basePath }/` },
	];
	const seenHrefs = new Set( helpLinks.map( ( link ) => link.href ) );
	for ( const link of contact.links ?? [] ) {
		if ( ! link || typeof link.href !== 'string' || typeof link.label !== 'string' ) {
			continue;
		}
		if ( seenHrefs.has( link.href ) ) {
			continue;
		}
		seenHrefs.add( link.href );
		helpLinks.push( { label: link.label, href: link.href } );
	}
	return `---
// The designed Contact page — replaces the CMS page of the same slug.
import Base from '../layouts/Base.astro';
import manifest from '../../nvoos.json';
import '../styles/eca.css';

interface ContactEntry { role?: string; email: string }
interface ContactGroup { label: string; entries: ContactEntry[] }
interface ContactBlock {
	heading?: string;
	blurb?: string;
	email?: string;
	people?: Array<{ label: string; role?: string; email: string }>;
	links?: Array<{ label: string; href: string }>;
}
const contact = ${ JSON.stringify( contact ) } as ContactBlock;
const groups = ${ JSON.stringify( groups ) } as ContactGroup[];
const helpLinks = ${ JSON.stringify( helpLinks ) } as Array<{ label: string; href: string }>;
const contactPhoto = ${ JSON.stringify( profile.eca?.photos?.contact ?? '' ) };
const contactAlt = ${ JSON.stringify( profile.eca?.photos?.contactAlt ?? `Pupils at ${ schoolName }` ) };
// The enquiry path. Bridge mode posts to WordPress (which owns the handler,
// the spam ladder and the mailer); direct mode posts to this site's own
// managed route. A profile that names no form gets the mailto band instead of
// a dead endpoint — the forge rule that a control must never be decorative.
const forms = ( manifest as { forms?: { endpoint?: string; delivery?: string; form?: string } } ).forms ?? {};
const delivery = forms.delivery === 'direct' ? 'direct' : 'bridge';
// Trailing slashes are trimmed WITHOUT a regex literal: this page is emitted
// from a template literal, where an escaped slash collapses to a plain one and
// the pattern silently becomes a comment (2026-11-30).
const configured = String( import.meta.env.NVOOS_FORGE_FORMS_ENDPOINT || forms.endpoint || '' ).replace( new RegExp( '/+$' ), '' );
const endpoint = delivery === 'direct' ? '/api/forms/submit' : configured ? configured + '/forms/submit' : '';
const formId = String( forms.form ?? '' );
const hasForm = endpoint !== '' && formId !== '';
const fallbackEmail = contact.email ?? '';
const description = 'Contact the ECA team at ${ schoolName } — who to ask about the programme, bookings, sport and technical problems.';
const canonical = new URL( '/contact-us/', Astro.site ?? Astro.url ).toString();
---

<Base title={ 'Contact the ECA team | ${ schoolName }' } description={ description } canonical={ canonical }>
	<div>
		<section class="eca-hero eca-shell">
			<div class:list={ [ 'eca-hero__grid', contactPhoto && 'eca-hero__grid--split' ] }>
				<div class="eca-hero__copy">
					<p class="eca-eyebrow">Contact</p>
					<h1>{ contact.heading ?? 'Questions?' }</h1>
					<p class="eca-hero__lede">{ contact.blurb ?? 'Send the ECA team a message and we will get back to you.' }</p>
					{ hasForm ? (
						<p class="eca-actions"><a class="eca-cta" href="#enquiry">Write to us</a></p>
					) : (
						contact.email && (
							<p class="eca-actions"><a class="eca-cta" href={ 'mailto:' + contact.email }>Email the ECA team</a></p>
						)
					) }
				</div>
				{ contactPhoto && (
					<img class="eca-photo eca-photo--hero" src={ contactPhoto } alt={ contactAlt } width="1600" height="900" fetchpriority="high" decoding="async" />
				) }
			</div>
		</section>

		{/* The body is one composition on a desktop: the form is the primary
		    action and the people/help rail fills the column beside it. Three
		    stacked full-width sections left two thirds of a 1440px canvas empty
		    and gave the page four different content widths (2026-11-30). */}
		<div class:list={ [ 'eca-shell', 'eca-contact-layout', ! hasForm && 'eca-contact-layout--single' ] }>
			<div class="eca-contact-layout__main">
				{ hasForm && (
					<section id="enquiry" aria-labelledby="eca-enquiry">
						<div class="eca-panel eca-panel--form">
							<h2 id="eca-enquiry">Send us a message</h2>
							<p class="eca-form__intro">Tell us what you need and we will route it to the right teacher. We reply on school days.</p>
							<form
								class="eca-form"
								method="post"
								action={ endpoint }
								data-eca-form
								data-eca-fallback-email={ fallbackEmail }
							>
								<input type="hidden" name="form" value={ formId } />
								<input type="hidden" name="page" value={ canonical } />
								<input type="hidden" name="timestamp" value="" />
								{/* A bot field: off-canvas, out of the tab order and out of the
								    accessibility tree, so only a script fills it in. */}
								<div class="eca-form__hp" aria-hidden="true">
									<label for="eca-hp">Leave this field empty</label>
									<input id="eca-hp" type="text" name="honeypot" tabindex="-1" autocomplete="off" />
								</div>

								<div class="eca-field">
									<label class="eca-field__label" for="eca-name">Your name</label>
									<input class="eca-field__input" id="eca-name" name="name" type="text" autocomplete="name" required aria-describedby="eca-name-error" />
									<p class="eca-field__error" id="eca-name-error" role="alert" hidden>Enter your name so we know who to reply to.</p>
								</div>

								<div class="eca-field">
									<label class="eca-field__label" for="eca-email">Email address</label>
									<input class="eca-field__input" id="eca-email" name="email" type="email" inputmode="email" autocomplete="email" required aria-describedby="eca-email-help eca-email-error" />
									<p class="eca-field__help" id="eca-email-help">We reply to this address.</p>
									<p class="eca-field__error" id="eca-email-error" role="alert" hidden>Enter a valid email address, like name@example.com.</p>
								</div>

								<div class="eca-field">
									<label class="eca-field__label" for="eca-topic">What is this about?</label>
									<select class="eca-field__input" id="eca-topic" name="topic" required aria-describedby="eca-topic-error">
										<option value="">Choose a topic</option>
										<option value="activity">An activity</option>
										<option value="booking">Booking or places</option>
										<option value="technical">Technical problem</option>
										<option value="other">Something else</option>
									</select>
									<p class="eca-field__error" id="eca-topic-error" role="alert" hidden>Choose a topic so your message reaches the right person.</p>
								</div>

								<div class="eca-field">
									<label class="eca-field__label" for="eca-message">Your message</label>
									<textarea class="eca-field__input eca-field__input--area" id="eca-message" name="message" rows="6" required aria-describedby="eca-message-help eca-message-error"></textarea>
									<p class="eca-field__help" id="eca-message-help">Include the activity name and your child's year group if you can.</p>
									<p class="eca-field__error" id="eca-message-error" role="alert" hidden>Add a message so we can help.</p>
								</div>

								<p class="eca-form__actions"><button class="eca-cta" type="submit">Send message</button></p>
								<p class="eca-form__status" role="status" aria-live="polite" data-eca-status></p>
							</form>
						</div>
					</section>
				) }
			</div>

			<aside class="eca-contact-layout__side">
				{ groups.length > 0 && (
					<section aria-labelledby="eca-people">
						<h2 id="eca-people">Who to ask</h2>
						<ul class="eca-contact-grid eca-contact-grid--stack">
							{ groups.map( ( group ) => (
								<li class="eca-panel">
									<strong>{ group.label }</strong>
									{ group.entries.map( ( entry ) => (
										<div class="eca-contact-entry">
											{ entry.role && <span>{ entry.role }</span> }
											<a href={ 'mailto:' + entry.email }>{ entry.email }</a>
										</div>
									) ) }
								</li>
							) ) }
						</ul>
					</section>
				) }

				<section aria-labelledby="eca-help">
					<div class="eca-panel">
						<h2 id="eca-help">Before you write</h2>
						<p>Most questions are answered by the booking steps, the term dates or the calendar.</p>
						<p>The catalogue does not take bookings: the booking button on each activity opens the school's booking system, where places are allocated.</p>
						<ul class="eca-link-list">
							{ helpLinks.map( ( link ) => <li><a href={ link.href }>{ link.label }</a></li> ) }
						</ul>
					</div>
				</section>
			</aside>
		</div>
	</div>

	{ hasForm && (
		<script>
			import { initEnquiryForm } from '../lib/eca-form.ts';
			initEnquiryForm();
		</script>
	) }
</Base>
`;
}

function catalogueIndex( basePath: string, schoolName: string ): string {
	return `---
import Base from '../../layouts/Base.astro';
import BookingBanner from '../../components/eca/BookingBanner.astro';
import Catalogue from '../../components/eca/Catalogue.astro';
import { catalogue, stageLabel } from '../../lib/eca-site.ts';

const { records, facets } = await catalogue();

const description =
	'Every extra-curricular activity at ${ schoolName } — filter by day, school, year group, type, time and cost.';

const canonical = new URL( ${ JSON.stringify( basePath + '/' ) }, Astro.site ?? Astro.url ).toString();
	const listed = records.slice( 0, 50 );
	const itemList = {
		'@context': 'https://schema.org',
		'@type': 'ItemList',
		name: 'Activities',
		numberOfItems: listed.length,
		itemListElement: listed.map( ( record, index ) => ( {
			'@type': 'ListItem',
			position: index + 1,
			item: {
				'@type': 'Course',
				name: record.title,
				url: new URL( record.url, Astro.site ?? Astro.url ).toString(),
				provider: {
					'@type': 'Organization',
					name: record.provider ?? '${ schoolName }',
				},
				...( record.pricing.paid && record.pricing.amount
					? {
							offers: {
								'@type': 'Offer',
								price: record.pricing.amount,
								priceCurrency: record.pricing.currency ?? 'LKR',
							},
					  }
					: {} ),
			},
		} ) ),
	};
---

<Base title={ 'Activities | ${ schoolName }' } description={ description } canonical={ canonical }>
	<div>
		<Catalogue title="Activities" intro={ description } records={ records } facets={ facets } total={ records.length } />
		<BookingBanner />
	</div>
	<script type="application/ld+json" set:html={ JSON.stringify( itemList ) } />
</Base>
`;
}

function activityDetail( basePath: string, schoolName: string ): string {
	return `---
// The activity page — facts, the booking hand-off, and a calendar feed.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
import BookingBanner from '../../components/eca/BookingBanner.astro';
import ShortlistButton from '../../components/eca/ShortlistButton.astro';
import Breadcrumbs from '../../components/eca/Breadcrumbs.astro';
import { loadActivities } from '../../lib/eca-site.ts';
import { ecaConfig } from '../../lib/eca.generated.ts';
import { bookingCtaLabel, bookingUrl, formatClock } from '../../forge/eca.ts';

// The catalogue is a BUILD-TIME artefact (a content collection), and Astro 7
// does not run getStaticPaths for an on-demand route in a server build — the
// route then renders with EMPTY props. Every activity URL returned 500 on the
// managed deploy because of this (2026-11-30); prerendering restores the
// build-time contract the same way the CMS page route already does.
export const prerender = true;

export async function getStaticPaths() {
	const records = await loadActivities();
	// ONE URL per activity: <base>/<slug>/. The legacy /eca/<slug>/ URLs are 301s
	// generated from the profile's collection (canonicalPath: 'slug'); an
	// <id>/<slug> alias would only publish a second indexable copy.
	return records.map( ( record ) => ( { params: { slug: record.slug }, props: { record } } ) );
}

const { record } = Astro.props;
const origin = Astro.site ?? Astro.url;
const canonical = new URL( record.url, origin ).toString();
const all = await loadActivities();
const category = record.categories[ 0 ];
const trail = [
	{ label: 'Home', href: '/' },
	{ label: 'Activities', href: '${ basePath }/' },
	...( category ? [ { label: category.name, href: '/category/' + category.slug + '/' } ] : [] ),
	{ label: record.title },
];
// Same day, then same type, then same category; a dead-end page is a bounce.
// When a build has none of those facts (an unauthenticated meta payload), fall
// back to the timetable neighbours rather than hiding the section entirely.
const candidates = all.filter( ( other ) => other.slug !== record.slug );
const affinity = candidates.filter( ( other ) =>
	( record.schedule.day && other.schedule.day === record.schedule.day ) ||
	( record.type && other.type === record.type ) ||
	( record.categories?.[ 0 ] && other.categories?.some( ( c ) => c.slug === record.categories[ 0 ].slug ) ),
);
const related = ( affinity.length > 0 ? affinity : candidates ).slice( 0, 3 );
const url = bookingUrl( record, ecaConfig );
const cta = bookingCtaLabel( record.booking.type, record.booking.requiresAudition, ecaConfig.booking?.label );
const days = record.schedule.days.length > 0 ? record.schedule.days.join( ' & ' ) : null;
// A published timetable is enough for a CourseInstance: a start time with no
// explicit day list must not silently drop the instance (Google needs
// hasCourseInstance on the Course list carousel).
const hasInstance = record.schedule.days.length > 0 || Boolean( record.schedule.start );
const time = record.schedule.start
	? formatClock( record.schedule.start ) + ( record.schedule.end ? ' – ' + formatClock( record.schedule.end ) : '' )
	: null;
const facts = [
	[ 'When', days ? days + ( time ? ' · ' + time : '' ) : null ],
	[ 'Where', record.venue ],
	[ 'Year groups', record.yearGroups ? ( record.yearGroups.from === record.yearGroups.to ? 'Year ' + record.yearGroups.from : 'Years ' + record.yearGroups.from + '–' + record.yearGroups.to ) : null ],
	[ 'Places', record.capacity.max ? 'Up to ' + record.capacity.max : null ],
	[ 'Run by', record.provider ?? '${ schoolName } staff' ],
	[ 'Cost', record.pricing.paid ? record.pricing.display ?? 'Paid' : 'Free' ],
	[ 'How places are allocated', record.booking.requiresAudition ? 'Audition required' : record.booking.type.replace( /[-_]+/g, ' ' ) ],
].filter( ( pair ) => Boolean( pair[ 1 ] ) );
// Never-invent (163 §3.1): when every fact is null (an unauthenticated meta
// payload), an empty <dl> reads as a rendering fault — say plainly instead.
const hasFacts = facts.length > 0;
const bookingNoteId = 'eca-booking-note';

	const jsonLd = {
	'@context': 'https://schema.org',
	'@type': 'Course',
	name: record.title,
	// A record with no body has no summary either; an empty description is
	// worse than none, so omit the key rather than ship a blank string.
	...( record.summary ? { description: record.summary } : {} ),
	url: canonical,
	provider: { '@type': 'Organization', name: record.provider ?? '${ schoolName }' },
	...( record.pricing.paid && record.pricing.amount
		? { offers: { '@type': 'Offer', price: record.pricing.amount, priceCurrency: record.pricing.currency ?? 'LKR', url: canonical } }
		: {} ),
	...( hasInstance
		? {
				hasCourseInstance: {
					'@type': 'CourseInstance',
					courseMode: 'onsite',
					...( record.venue ? { location: { '@type': 'Place', name: record.venue } } : {} ),
					...( record.schedule.start
						? {
								courseSchedule: {
									'@type': 'Schedule',
									...( record.schedule.days.length > 0
										? { byDay: record.schedule.days.map( ( day ) => 'https://schema.org/' + day ) }
										: {} ),
									startTime: record.schedule.start,
									endTime: record.schedule.end ?? record.schedule.start,
								},
							}
						: {} ),
				},
		  }
		: {} ),
};
---

<Base title={ record.title + ' | ${ schoolName }' } description={ record.summary } canonical={ canonical }>
	<div class="eca-shell eca-hero eca-hero--page">
		<Breadcrumbs trail={ trail } />
		{ record.type && <p class="eca-eyebrow">{ record.type.replace( /[-_]+/g, ' ' ) }</p> }
		<h1>{ record.title }</h1>
		{ record.summary && <p class="eca-lede">{ record.summary }</p> }

		<div class="eca-detail">
			<div>
				{ record.descriptionHtml ? (
					<div class="eca-prose" set:html={ record.descriptionHtml } />
				) : (
					// Four activities have no body in the CMS. An empty prose block reads
					// as a rendering fault, so say plainly where the rest came from.
					<p class="eca-note">The school has not written a description for this activity yet. The day, venue and year groups above come from its timetable.</p>
				) }

				<p>
					{ url ? (
						<a class="eca-cta" href={ url } rel="noopener" aria-describedby={ record.pricing.paid && ecaConfig.booking?.note ? bookingNoteId : undefined }>{ cta }</a>
					) : (
						<span class="eca-cta" aria-disabled="true">{ cta }</span>
					) }
				</p>
				<p><ShortlistButton slug={ record.slug } /></p>
				{ record.pricing.paid && ecaConfig.booking?.note && <p class="eca-note" id={ bookingNoteId }>{ ecaConfig.booking.note }</p> }
				{ record.schedule.day && record.schedule.start && (
					<p class="eca-note">Add to your calendar: <a href={ record.links.ics }>weekly .ics</a></p>
				) }
			</div>

			<aside>
				{ hasFacts ? (
					<dl class="eca-facts">
						{ facts.map( ( [ label, value ] ) => (
							<div><dt>{ label }</dt><dd>{ value }</dd></div>
						) ) }
					</dl>
				) : (
					<p class="eca-note">The school has not published the timetable facts for this activity yet.</p>
				) }
			</aside>
		</div>

		{ related.length > 0 && (
			<section class="eca-related" aria-labelledby="eca-related-title">
				<h2 id="eca-related-title">More like this</h2>
				<ul>
					{ related.map( ( other ) => (
						<li>
							<a href={ other.url }>{ other.title }</a>
							<span>{ other.schedule.day ?? other.type ?? '' }</span>
						</li>
					) ) }
				</ul>
			</section>
		) }

		<BookingBanner />
	</div>
	<script type="application/ld+json" set:html={ JSON.stringify( jsonLd ) } />
	<script>
		import { initShortlistButtons } from '../../lib/eca-shortlist.ts';
		initShortlistButtons();
	</script>
</Base>
`;
}

function dayLanding( basePath: string ): string {
	return `---
import Base from '../../layouts/Base.astro';
import Catalogue from '../../components/eca/Catalogue.astro';
import { catalogueFor, catalogue } from '../../lib/eca-site.ts';

export const prerender = true;

export async function getStaticPaths() {
	const { facets } = await catalogue();
	return facets.day.map( ( entry ) => ( { params: { day: entry.value.toLowerCase() }, props: { day: entry.value } } ) );
}

const { day } = Astro.props;
const { records, facets, all } = await catalogueFor( { day: [ day ] } );
const title = day + ' activities';
---

<Base title={ title } description={ 'Activities that run on ' + day + '.' }>
	<div>
		<Catalogue title={ title } records={ records } facets={ facets } active={ { key: 'day', value: day, label: day } } total={ all.length } showFacets={ false } />
	</div>
</Base>
`;
}

/**
 * A CMS PAGE THAT IS REALLY A DATA VIEW, claimed for the product template.
 *
 * A builder's listing page (Elementor + JetEngine's `jet-listing-grid`) is 600+
 * widgets whose only job is to print rows of records. Replaying those widgets as
 * rebuilt markup is always wrong: eca.directory's `/tuesday/` rendered 5603px
 * against the source's 2312, and `/junior-school-list/` 19844 against 6435,
 * because 105 rows became 105 stacked cards.
 *
 * The claim is derived from the site's own inventory + measured pages, so it is
 * driven by what the site HAS, not by a hardcoded slug list:
 *   - a slug that IS a weekday → that day's timetable, in rows;
 *   - a page whose TITLE names a weekday → that day's timetable (the slug is
 *     opaque: `eca-days` is titled “Monday- Junior School” and lists the Monday
 *     activities; the source's 14th row is lorem-ipsum demo content, the record
 *     set has 13);
 *   - a slug ending in `-list` → the full catalogue, in rows, day shown.
 * `select-list` (a chooser page with no rows) is deliberately NOT claimed.
 */
export interface EcaDataPage {
	/** The page slug (also the route segment). */
	slug: string;
	/** The day this page lists, title-cased; null for the full listing. */
	day: string | null;
	/** The page's own title, from the measurement when it has one. */
	title: string;
	/** Print the day inside each row (a list page; a day page implies it). */
	showDay: boolean;
}

const ECA_WEEKDAYS = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];

/** `junior-school-list` → `Junior School List`. */
function titleFromSlug( slug: string ): string {
	return slug
		.split( '-' )
		.filter( Boolean )
		.map( ( word ) => word.charAt( 0 ).toUpperCase() + word.slice( 1 ) )
		.join( ' ' );
}

/**
 * The weekday a page TITLE names, title-cased (`Monday- Junior School` →
 * `Monday`). Only the first word counts: a builder's listing page names the
 * slice it renders up front, and an opaque slug (`eca-days`) says nothing.
 */
function titleWeekday( title: string ): string | null {
	const word = /^\s*([a-z]+)/i.exec( title )?.[ 1 ]?.toLowerCase();
	if ( ! word || ! ECA_WEEKDAYS.includes( word ) ) {
		return null;
	}
	return word.charAt( 0 ).toUpperCase() + word.slice( 1 );
}

/** The CMS pages this preset takes over (see `EcaDataPage`). */
export function ecaDataPages( profile: SiteProfile ): EcaDataPage[] {
	const excluded = new Set(
		( profile.inventory?.excluded ?? [] ).map( ( path ) => String( path ).replace( /^\/+|\/+$/g, '' ) )
	);
	const candidates: string[] = [];
	for ( const path of profile.inventory?.covered ?? [] ) {
		candidates.push( String( path ).replace( /^\/+|\/+$/g, '' ) );
	}
	for ( const slug of Object.keys( profile.pageBands ?? {} ) ) {
		candidates.push( slug );
	}

	const seen = new Set< string >();
	const out: EcaDataPage[] = [];
	for ( const slug of candidates ) {
		if ( ! slug || seen.has( slug ) || excluded.has( slug ) || slug === profile.frontPage ) {
			continue;
		}
		seen.add( slug );
		const bands = profile.pageBands?.[ slug ];
		const measuredTitle = bands
			? Object.values( bands.bandFacts ?? {} )
					.map( ( facts ) => facts.titleText )
					.find( ( text ): text is string => Boolean( text ) )
			: undefined;
		if ( ECA_WEEKDAYS.includes( slug ) ) {
			const day = slug.charAt( 0 ).toUpperCase() + slug.slice( 1 );
			out.push( { slug, day, title: measuredTitle ?? `${ day } activities`, showDay: false } );
			continue;
		}
		// A page whose own TITLE names a weekday is that day's listing, whatever its
		// slug says — see `titleWeekday`.
		const wpTitle = profile.inventory?.titles?.[ `/${ slug }/` ] ?? '';
		const titleDay = titleWeekday( wpTitle );
		if ( titleDay ) {
			out.push( { slug, day: titleDay, title: measuredTitle ?? wpTitle, showDay: false } );
			continue;
		}
		if ( /-list$/.test( slug ) ) {
			// Only a page that actually RENDERS a listing. `select-list` is a
			// chooser (two 2-lane teaser bands, no rows) despite the suffix.
			const listing = bands?.sections.some( ( section ) => {
				const geometry = section.id ? bands.geometry?.[ section.id ]?.desktop : undefined;
				const lanes = section.columns?.length ?? 0;
				const height = geometry?.height ?? 0;
				return lanes >= 20 || height >= 2000;
			} );
			if ( listing ) {
				out.push( { slug, day: null, title: measuredTitle ?? titleFromSlug( slug ), showDay: true } );
			}
		}
	}
	return out;
}

/** One claimed page: the product template at the CMS page's own URL. */
function dataPage( page: EcaDataPage, basePath: string ): string {
	const filter = page.day ? `{ day: [ ${ JSON.stringify( page.day ) } ] }` : '{}';
	const active = page.day
		? `{ key: 'day', value: ${ JSON.stringify( page.day ) }, label: ${ JSON.stringify( page.day ) } }`
		: 'undefined';
	return `---
// /${ page.slug }/ — a CMS page that is really a DATA VIEW (Proposal 163 §P4).
//
// The builder rendered this page from a JetEngine listing; the record set is
// the source of truth, so the route renders the catalogue's ROW layout at the
// page's own URL. Generated by nvoos-astro-forge — edits are overwritten.
import Base from '../layouts/Base.astro';
import Catalogue from '../components/eca/Catalogue.astro';
import { catalogueFor } from '../lib/eca-site.ts';

const { records, facets, all } = await catalogueFor( ${ filter } );
const title = ${ JSON.stringify( page.title ) };
---

<Base title={ title } description={ ${ JSON.stringify( `${ page.title } — the full list, with times, venues and year groups.` ) } }>
	<div>
		<Catalogue
			title={ title }
			records={ records }
			facets={ facets }
			active={ ${ active } }
			total={ all.length }
			showFacets={ false }
			layout="rows"
			showDay={ ${ page.showDay ? 'true' : 'false' } }
			rowColumns={ ${ page.showDay ? '3' : '1' } }
		/>
	</div>
</Base>
`;
}

function stageLanding( basePath: string ): string {
	return `---
import Base from '../../layouts/Base.astro';
import Catalogue from '../../components/eca/Catalogue.astro';
import { catalogueFor, catalogue, stageLabel } from '../../lib/eca-site.ts';
import { ecaConfig } from '../../lib/eca.generated.ts';

export const prerender = true;

export async function getStaticPaths() {
	const { facets } = await catalogue();
	return facets.stage.map( ( entry ) => ( { params: { stage: entry.value }, props: { stage: entry.value } } ) );
}

const { stage } = Astro.props;
const label = stageLabel( stage );
const blurb = ecaConfig.stages?.find( ( entry ) => entry.id === stage )?.blurb;
const { records, facets, all } = await catalogueFor( { stage: [ stage ] } );
---

<Base title={ label + ' activities' } description={ blurb ?? 'Activities for ' + label + '.' }>
	<div>
		<Catalogue title={ label + ' activities' } intro={ blurb } records={ records } facets={ facets } active={ { key: 'stage', value: stage, label } } total={ all.length } showFacets={ false } />
	</div>
</Base>
`;
}

function categoryLanding( basePath: string ): string {
	return `---
import Base from '../../layouts/Base.astro';
import Catalogue from '../../components/eca/Catalogue.astro';
import { catalogueFor, catalogue } from '../../lib/eca-site.ts';

export const prerender = true;

export async function getStaticPaths() {
	const { facets } = await catalogue();
	return facets.category.map( ( entry ) => ( { params: { category: entry.value }, props: { label: entry.label, slug: entry.value } } ) );
}

const { label, slug } = Astro.props;
const { records, facets, all } = await catalogueFor( { category: [ slug ] } );
---

<Base title={ label + ' activities' } description={ 'Activities in ' + label + '.' }>
	<div>
		<Catalogue title={ label } records={ records } facets={ facets } active={ { key: 'category', value: slug, label } } total={ all.length } showFacets={ false } />
	</div>
</Base>
`;
}

function typeLanding( basePath: string ): string {
	return `---
import Base from '../../layouts/Base.astro';
import Catalogue from '../../components/eca/Catalogue.astro';
import { catalogueFor, catalogue } from '../../lib/eca-site.ts';

export const prerender = true;

export async function getStaticPaths() {
	const { facets } = await catalogue();
	return facets.type.map( ( entry ) => ( { params: { type: entry.value }, props: { label: entry.label, slug: entry.value } } ) );
}

const { label, slug } = Astro.props;
const { records, facets, all } = await catalogueFor( { type: [ slug ] } );
---

<Base title={ label + 's' } description={ 'Every ' + label.toLowerCase() + ' on offer.' }>
	<div>
		<Catalogue title={ label + 's' } records={ records } facets={ facets } active={ { key: 'type', value: slug, label } } total={ all.length } showFacets={ false } />
	</div>
</Base>
`;
}

function icsEndpoint( taxonomyBase: string ): string {
	return `// One activity's weekly calendar feed (RFC 5545). A record with no known
// day/time — or a site with no term configured — emits nothing rather than a
// guessed schedule.
import type { APIRoute, GetStaticPaths } from 'astro';
import { buildIcs } from '../../forge/eca.ts';
import { ecaConfig } from '../../lib/eca.generated.ts';
import { loadActivities } from '../../lib/eca-site.ts';

export const prerender = true;

export const getStaticPaths = ( async () => {
	const records = await loadActivities();
	return records
		.filter( ( record ) => record.schedule.day && record.schedule.start )
		.map( ( record ) => ( { params: { slug: record.slug }, props: { record } } ) );
} ) satisfies GetStaticPaths;

export const GET: APIRoute = ( { props, url, site } ) => {
	// An .ics URL must be absolute — a relative one is useless to a calendar.
	const pageUrl = new URL( props.record.url, site ?? url ).toString();
	const ics = buildIcs( props.record, { config: ecaConfig, pageUrl } );
	return new Response( ics, {
		headers: {
			'content-type': 'text/calendar; charset=utf-8',
			'cache-control': 'public, max-age=3600',
		},
	} );
};
`;
}

function calendarPage(): string {
	return `---
// /calendar/ — the shape of the term, and the week it repeats.
//
// A month grid that lists EVERY activity in EVERY cell is not an overview. On
// eca.directory it rendered 645 links across 147 cells — 13 in the busiest —
// 8,975px tall on a desktop and 17,611px on a phone, because the programme
// recurs weekly and the same 105 titles repeated in every week. The grid now
// answers "how busy is this day, and where are the closures"; the week table is
// where you actually read what is on.
//
// View and filters are URL state (?view=week&stage=…&type=…). That is shareable,
// survives the back button, needs no JavaScript, and behaves identically on a
// static build and an SSR one. Real <table>s with <caption> and scoped headers:
// a div grid of dates cannot be navigated by a screen reader, and cannot print.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
import { loadActivities, stageLabel, termCalendar } from '../../lib/eca-site.ts';
import { ecaConfig } from '../../lib/eca.generated.ts';
import { formatClock, formatDate } from '../../forge/eca.ts';
import type { EcaRecord } from '../../forge/eca.ts';

const data = await termCalendar();
const records = await loadActivities();

const DAYS = ecaConfig.days ?? [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];
const BANDS = ecaConfig.timeBands ?? [];
const STAGES = ecaConfig.stages ?? [];

// URL state. An unknown or stale value falls back to the unfiltered view rather
// than an empty page — a hand-edited link should still show a calendar.
const params = Astro.url.searchParams;
const view = params.get( 'view' ) === 'week' ? 'week' : 'month';
const requestedStage = params.get( 'stage' ) ?? 'all';
const stage = STAGES.some( ( entry ) => entry.id === requestedStage ) ? requestedStage : 'all';
const TYPES = [ ...new Set( records.map( ( record ) => record.type ).filter( ( type ): type is string => Boolean( type ) ) ) ].sort();
const requestedType = params.get( 'type' ) ?? 'all';
const type = TYPES.includes( requestedType ) ? requestedType : 'all';

const matches = ( record: EcaRecord ): boolean =>
	( stage === 'all' || record.stages.includes( stage ) ) && ( type === 'all' || record.type === type );

const byId = new Map( records.map( ( record ) => [ record.id, record ] ) );
const shown = records.filter( matches );

// Rows are the configured time bands PLUS a home for records whose start time the
// source never published. Requiring a band id dropped every such activity on the
// floor — and while the CMS meta is incomplete that is most of them, so the table
// rendered empty (2026-11-30).
const BAND_ROWS = [
	...BANDS.map( ( band ) => ( { id: band.id, label: band.label } ) ),
	{ id: '__unknown', label: 'Time not published' },
];

// One row per time band, one column per day. A recurring programme means this is
// one row per ACTIVITY, not one per occurrence — the reason it stays readable.
const weekColumns = DAYS.map( ( day ) => ( {
	day,
	cells: BAND_ROWS.map( ( row ) => ( {
		band: row.id,
		items: shown
			.filter(
				( record ) =>
					record.schedule.days.includes( day ) &&
					( row.id === '__unknown' ? ! record.schedule.timeOfDay : record.schedule.timeOfDay === row.id )
			)
			.sort( ( a, b ) => ( a.schedule.startMinutes ?? 0 ) - ( b.schedule.startMinutes ?? 0 ) ),
	} ) ),
} ) );

// Keep the timetable shape but never print a row that says nothing. When NOTHING
// is placed, fall back to the full grid so the header still explains the shape.
const weekRows = ( () => {
	const withItems = BAND_ROWS.map( ( row, index ) => ( { ...row, index } ) ).filter( ( row ) =>
		weekColumns.some( ( column ) => column.cells[ row.index ].items.length > 0 )
	);
	return withItems.length > 0 ? withItems : BAND_ROWS.map( ( row, index ) => ( { ...row, index } ) );
} )();

// How heavy each day is, before the reader parses a single row.
const dayCounts = weekColumns.map( ( column ) =>
	column.cells.reduce( ( total, cell ) => total + cell.items.length, 0 )
);

// A record with no day cannot be placed on a grid. Show it rather than drop it.
const undated = shown.filter( ( record ) => record.schedule.days.length === 0 );

// The count per day, joined back to the record so the filters apply to it too.
// Closures survive: a closed day is the reason a date looks empty.
// A bare count says how busy a day is, never WHAT is on. Each date now carries
// a short summary — the first three titles and a remainder — so hovering (and
// long-pressing on touch) answers the question without turning the grid back
// into 645 links. The cell is also a real LINK to that weekday's page, so the
// count is an affordance rather than decoration and a keyboard user reaches the
// same destination the tooltip describes.
const PEEK = 3;
const months = ( data?.months ?? [] ).map( ( month ) => ( {
	label: month.label,
	weeks: month.weeks.map( ( week ) =>
		week.map( ( cell, column ) => {
			const kept = ( cell.entry?.items ?? [] )
				.map( ( item ) => byId.get( item.id ) )
				.filter( ( record ): record is EcaRecord => ( record ? matches( record ) : false ) );
			const titles = kept.map( ( record ) => record.title );
			const more = titles.length - PEEK;
			const day = DAYS[ column ] ?? '';
			const summary = ! cell.date
				? ''
				: formatDate( cell.date ) +
				  ( kept.length === 0
					? ' — no activities'
					: ' — ' + kept.length + ( kept.length === 1 ? ' activity' : ' activities' ) + ': ' +
					  titles.slice( 0, PEEK ).join( ', ' ) + ( more > 0 ? ', +' + more + ' more' : '' ) );
			return {
				date: cell.date,
				closure: cell.entry?.closure ?? null,
				count: kept.length,
				href: day ? '/day/' + day.toLowerCase() + '/' : '',
				summary,
			};
		} )
	),
} ) );

const CALENDAR_PATH = '/calendar/';
const viewHref = ( next: string, keepFilters = true ): string => {
	const query = new URLSearchParams();
	query.set( 'view', next );
	if ( keepFilters && stage !== 'all' ) query.set( 'stage', stage );
	if ( keepFilters && type !== 'all' ) query.set( 'type', type );
	return CALENDAR_PATH + '?' + query.toString();
};

const description = data ? 'Every ' + data.term.label + ' activity date, week by week.' : 'Term calendar';
---

<Base title="Term calendar" description={ description }>
	<div class="eca-shell eca-hero eca-hero--page">
		<nav class="eca-subnav" aria-label="ECA sections">
			<a href="/activities/">All activities</a>
			<a href="/terms/">Term dates</a>
		</nav>
		<h1>Term calendar</h1>

		{ data ? (
			<>
				<p class="eca-lede">
					{ data.term.label } · activities begin <time datetime={ data.term.start }>{ formatDate( data.term.start ) }</time>
					{ data.term.end && <> · last day <time datetime={ data.term.end }>{ formatDate( data.term.end ) }</time></> }
					{ ' · ' }{ shown.length } of { records.length } activities
				</p>

				<nav class="eca-viewtabs" aria-label="Calendar view">
					<a href={ viewHref( 'month' ) } aria-current={ view === 'month' ? 'page' : undefined }>Month</a>
					<a href={ viewHref( 'week' ) } aria-current={ view === 'week' ? 'page' : undefined }>Week</a>
				</nav>

				<form class="eca-filters" method="get" action={ CALENDAR_PATH } aria-label="Filter the calendar">
					<input type="hidden" name="view" value={ view } />
					<label>
						<span>School</span>
						<select name="stage">
							<option value="all" selected={ stage === 'all' }>All stages</option>
							{ STAGES.map( ( entry ) => (
								<option value={ entry.id } selected={ stage === entry.id }>{ entry.label }</option>
							) ) }
						</select>
					</label>
					<label>
						<span>Type</span>
						<select name="type">
							<option value="all" selected={ type === 'all' }>All types</option>
							{ TYPES.map( ( entry ) => (
								<option value={ entry } selected={ type === entry }>{ entry }</option>
							) ) }
						</select>
					</label>
					<button class="eca-cta" type="submit">Apply filters</button>
					{ ( stage !== 'all' || type !== 'all' ) && (
						<a class="eca-cta eca-cta--ghost" href={ viewHref( view, false ) }>Clear</a>
					) }
				</form>

				{ view === 'month' ? (
					months.map( ( month ) => (
						<section class="eca-month">
							<table class="eca-cal eca-cal--compact">
								<caption>{ month.label }</caption>
								<thead>
									<tr>
										{ DAYS.map( ( day ) => (
											<th scope="col" abbr={ day }>{ day.slice( 0, 3 ) }<span class="eca-sr"> { day }</span></th>
										) ) }
									</tr>
								</thead>
								<tbody>
									{ month.weeks.map( ( week ) => (
										<tr>
											{ week.map( ( cell ) => (
												<td class={ cell.date === null ? 'eca-outside' : cell.closure ? 'eca-closed' : undefined }>
													{ cell.date && (
														<a
															class:list={ [
																'eca-cal__day',
																cell.count === 0 ? 'eca-cal__day--empty' : cell.count <= 3 ? 'eca-cal__day--quiet' : cell.count <= 8 ? 'eca-cal__day--busy' : 'eca-cal__day--packed',
															] }
															href={ cell.href }
															title={ cell.summary }
															aria-label={ cell.summary }
														>
															<time datetime={ cell.date }>{ Number( cell.date.slice( 8 ) ) }</time>
															{ cell.closure ? (
																<em>{ cell.closure }</em>
															) : cell.count > 0 ? (
																<span class="eca-cal__count">
																	{ cell.count }<span class="eca-sr"> activities</span>
																</span>
															) : (
																<span class="eca-cal__none" aria-hidden="true">—</span>
															) }
														</a>
													) }
												</td>
											) ) }
										</tr>
									) ) }
								</tbody>
							</table>
						</section>
					) )
				) : (
					<section class="eca-week">
						<div class="eca-week__scroll" role="region" aria-label="Weekly timetable" tabindex="0">
							<table class="eca-cal">
								<caption>
									{ data.term.label }, a typical week
									{ stage !== 'all' ? ' · ' + stageLabel( stage ) : '' }
									{ type !== 'all' ? ' · ' + type : '' }
								</caption>
								<thead>
									<tr>
										<th scope="col">Time</th>
										{ DAYS.map( ( day, index ) => (
											<th scope="col" abbr={ day }>
												{ day.slice( 0, 3 ) }<span class="eca-sr"> { day }</span>
												{ dayCounts[ index ] > 0 && <span class="eca-cal__hcount" aria-hidden="true">{ dayCounts[ index ] }</span> }
											</th>
										) ) }
									</tr>
								</thead>
								<tbody>
									{ weekRows.map( ( row ) => (
										<tr class={ row.id === '__unknown' ? 'eca-cal__row--note' : undefined }>
											<th scope="row">{ row.label }</th>
											{ weekColumns.map( ( column ) => (
												<td>
													{ column.cells[ row.index ].items.length > 0 && (
														<ul>
															{ column.cells[ row.index ].items.map( ( record ) => (
																<li>
																	<a href={ record.url }>{ record.title }</a>
																	{ record.schedule.start && <span class="eca-week__time"> { formatClock( record.schedule.start ) }</span> }
																</li>
															) ) }
														</ul>
													) }
												</td>
											) ) }
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
						{ undated.length > 0 && (
							<details class="eca-week__undated">
								<summary>Day not published ({ undated.length })</summary>
								<p class="eca-count">
									The source has no day for these activities, so they cannot sit on the grid. They are
									listed here rather than left out.
								</p>
								<ul class="eca-link-list">
									{ undated.map( ( record ) => (
										<li><a href={ record.url }>{ record.title }</a></li>
									) ) }
								</ul>
							</details>
						) }
						<p class="eca-count">
							{ shown.length } activities run weekly in this term. A date-by-date view is in Month.
						</p>
					</section>
				) }
			</>
		) : (
			<p class="eca-empty">No term is configured yet, so there is no calendar to show.</p>
		) }
	</div>
</Base>
`;
}

function timetablePage(): string {
	return `---
// /timetable/<stage>/
//
// A real table: <th scope="col"> for days, <th scope="row"> for time bands.
// A div grid would look the same and be unnavigable, and it would not print.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
import { catalogue, stageLabel, timetableFor } from '../../lib/eca-site.ts';
import { formatClock } from '../../forge/eca.ts';

export const prerender = true;

export async function getStaticPaths() {
	const { facets } = await catalogue();
	return facets.stage.map( ( entry ) => ( { params: { stage: entry.value }, props: { stage: entry.value } } ) );
}

const { stage } = Astro.props;
const label = stageLabel( stage );
const { days, bands, cells, term, total } = await timetableFor( stage );
const grid = days.map( ( day ) => ( {
	day,
	columns: bands.map( ( band ) => cells.get( day + '|' + band.id ) ?? [] ),
} ) );
const description = 'Weekly timetable of ' + label + ' activities.';
---

<Base title={ label + ' timetable' } description={ description }>
	<div class="eca-shell eca-hero eca-hero--page">
		<nav class="eca-subnav" aria-label="ECA sections">
			<a href="/activities/">All activities</a>
			<a href="/calendar/">Calendar</a>
			<a href="/terms/">Term dates</a>
		</nav>
		<h1>{ label } timetable</h1>
		<p class="eca-lede">
			{ term ? term.label + ' · ' : '' }{ total > 0
				? total + ' activities with a published day and time. Columns are weekdays, rows are time of day.'
				: 'Day and time are published on each activity page.' }
		</p>

		{ days.length > 0 && bands.length > 0 ? (
			<table class="eca-tt">
				<caption>{ label } — one week</caption>
				<thead>
					<tr>
						<th scope="col">Time</th>
						{ days.map( ( day ) => <th scope="col">{ day }</th> ) }
					</tr>
				</thead>
				<tbody>
					{ bands.map( ( band, bandIndex ) => (
						<tr>
							<th scope="row">{ band.label }</th>
							{ grid.map( ( column ) => (
								<td>
									{ column.columns[ bandIndex ].length === 0 ? (
										<span aria-hidden="true">—</span>
									) : (
										<ul>
											{ column.columns[ bandIndex ].map( ( record ) => (
												<li>
													<strong><a href={ record.url }>{ record.title }</a></strong>
													<span>{ formatClock( record.schedule.start ) }{ record.venue ? ' · ' + record.venue : '' }</span>
												</li>
											) ) }
										</ul>
									) }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		) : (
			<div class="eca-empty">
				<p>No { label } activity has published a day and time yet.</p>
				<p class="eca-actions">
					<a class="eca-cta" href={ '/stage/' + stage + '/' }>Browse { label } activities</a>
					<a class="eca-cta eca-cta--ghost" href="/activities/">All activities</a>
				</p>
			</div>
		) }

		<p class="eca-note">Each activity page offers a weekly .ics reminder for your own calendar.</p>
	</div>
</Base>
`;
}

function termsPage(): string {
	return `---
// /terms/ — term dates, closures and the booking window in one place, so the
// dates a family needs are not buried in a PDF.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
import BookingBanner from '../../components/eca/BookingBanner.astro';
import { ecaConfig } from '../../lib/eca.generated.ts';
import { formatDate, formatStamp } from '../../forge/eca.ts';

const term = ecaConfig.terms?.[ 0 ] ?? null;
const window = ecaConfig.booking?.window ?? null;
const closures = term?.closures ?? [];
---

<Base title="Term dates" description="Term dates, closures and the ECA booking window.">
	<div class="eca-shell eca-hero eca-hero--page">
		<nav class="eca-subnav" aria-label="ECA sections">
			<a href="/activities/">All activities</a>
			<a href="/calendar/">Calendar</a>
		</nav>
		<h1>Term dates</h1>
		<BookingBanner />

		{ term ? (
			<table class="eca-cal eca-term">
				<caption>{ term.label }</caption>
				<tbody>
					<tr>
						<th scope="row">Activities begin</th>
						<td><time datetime={ term.start }>{ formatDate( term.start ) }</time></td>
					</tr>
					{ term.end && (
						<tr>
							<th scope="row">Activities end</th>
							<td><time datetime={ term.end }>{ formatDate( term.end ) }</time></td>
						</tr>
					) }
					{ closures.map( ( closure ) => (
						<tr>
							<th scope="row">{ closure.label ?? 'Closed' }</th>
							<td>
								<time datetime={ closure.from }>{ formatDate( closure.from ) }</time>
								–
								<time datetime={ closure.to }>{ formatDate( closure.to ) }</time>
							</td>
						</tr>
					) ) }
					{ window && (
						<tr>
							<th scope="row">Booking opens</th>
							<td>{ formatStamp( window.opens ) }</td>
						</tr>
					) }
					{ window && (
						<tr>
							<th scope="row">Booking closes</th>
							<td>{ formatStamp( window.closes ) }</td>
						</tr>
					) }
					{ window?.allocations && (
						<tr>
							<th scope="row">Allocations published</th>
							<td>{ formatStamp( window.allocations ) }</td>
						</tr>
					) }
				</tbody>
			</table>
		) : (
			<p class="eca-empty">Term dates are not published yet.</p>
		) }

		{ ecaConfig.booking?.note && <p class="eca-note">{ ecaConfig.booking.note }</p> }
	</div>
</Base>
`;
}

// ---------------------------------------------------------------------------
// The enquiry form island
// ---------------------------------------------------------------------------

/**
 * `src/lib/eca-form.ts` — the contact form, progressively enhanced.
 *
 * The markup ships a working `<form method="post" action="...">`, so a visitor
 * without JavaScript still reaches the WordPress bridge (its no-JS floor reads
 * a form-encoded body and answers with a redirect). The island adds what the
 * platform cannot do on its own:
 *
 *   - inline, per-field messages, announced through `role="alert"` and tied
 *     to the input with `aria-describedby` (WCAG 3.3.1/3.3.3/4.1.3);
 *   - a submission timestamp, which the bridge requires on the JSON path
 *     (the time-trap half of its spam ladder);
 *   - a live status region and a disabled submit while the request is in
 *     flight, so a double click cannot send two enquiries.
 *
 * Deliberately NOT here: captcha. The bridge runs its own server-side ladder
 * and the profile decides whether to add Turnstile; a client-only check is not
 * a boundary.
 */
const ECA_FORM_LIB = `// eca-form.ts — the contact enquiry form island.
//
// Generated by the NV oOS Astro Forge. Re-scaffolding overwrites this file.

export interface EnquiryEnvelope {
\tform: string;
\tpage: string;
\thoneypot: string;
\ttimestamp: number;
\tfields: Record< string, string >;
}

/** Carriers the envelope owns — never repeated inside \`fields\`. */
const RESERVED = [ 'form', 'page', 'honeypot', 'timestamp', '_redirect', 'post_id' ];

type Field = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

/**
 * Wire the enquiry form on this page, if there is one.
 *
 * Idempotent: a page may import this twice (an island and an inline call)
 * without binding two submit handlers.
 */
export function initEnquiryForm( root: ParentNode = document ): void {
	const found = root.querySelector< HTMLFormElement >( '[data-eca-form]' );
	if ( ! found || found.dataset.ecaBound === 'true' ) {
		return;
	}
	// A non-nullable alias, not a narrowing: the helpers below are hoisted
	// function DECLARATIONS, so the compiler cannot assume the guard ran before
	// they were reachable and reports the element as possibly null (ts18047,
	// caught by the ECA preset astro-check gate, 2026-11-30).
	const form: HTMLFormElement = found;
	form.dataset.ecaBound = 'true';

	const status = form.querySelector< HTMLElement >( '[data-eca-status]' );
	const submit = form.querySelector< HTMLButtonElement >( 'button[type="submit"]' );
	const timestamp = form.querySelector< HTMLInputElement >( 'input[name="timestamp"]' );
	const fallbackEmail = form.getAttribute( 'data-eca-fallback-email' ) ?? '';
	const required = Array.from( form.querySelectorAll< Field >( '[required]' ) );

\tfunction errorFor( field: Field ): HTMLElement | null {
\t\treturn field.id ? form.querySelector< HTMLElement >( '#' + field.id + '-error' ) : null;
\t}

\tfunction paint( field: Field, invalid: boolean ): void {
\t\tconst box = errorFor( field );
\t\tif ( box ) {
\t\t\tbox.hidden = ! invalid;
\t\t}
\t\tfield.setAttribute( 'aria-invalid', invalid ? 'true' : 'false' );
\t}

\tfunction check( field: Field ): boolean {
\t\tconst ok = field.checkValidity();
\t\tpaint( field, ! ok );
\t\treturn ok;
\t}

\tfunction setStatus( text: string, state: 'pending' | 'ok' | 'error' | '' ): void {
\t\tif ( ! status ) {
\t\t\treturn;
\t\t}
\t\tstatus.textContent = text;
\t\tif ( state ) {
\t\t\tstatus.dataset.state = state;
\t\t} else {
\t\t\tdelete status.dataset.state;
\t\t}
\t}

	// Validate on blur, and clear the message the moment the field becomes
	// valid again. Staying silent until submit hides a mistake until the worst
	// possible moment (WCAG 3.3.3).
	//
	// The invalid listener is load-bearing: with native constraint validation
	// the browser REFUSES to fire the submit event while a required field is
	// empty, so a submit-only handler never runs and the visitor sees no inline
	// message at all (measured 2026-11-30). The invalid event fires per field,
	// right before the browser paints its own bubble, which is where the
	// message belongs.
	for ( const field of required ) {
		field.addEventListener( 'blur', () => check( field ) );
		field.addEventListener( 'change', () => check( field ) );
		field.addEventListener( 'invalid', () => paint( field, true ) );
		field.addEventListener( 'input', () => {
			if ( field.getAttribute( 'aria-invalid' ) === 'true' ) {
				check( field );
			}
		} );
	}

	form.addEventListener( 'submit', async ( event: SubmitEvent ) => {
		event.preventDefault();

		let firstInvalid: Field | null = null;
		for ( const field of required ) {
			if ( ! check( field ) && ! firstInvalid ) {
				firstInvalid = field;
			}
		}
		if ( firstInvalid ) {
			setStatus( 'Check the highlighted fields and try again.', 'error' );
			firstInvalid.focus();
			return;
		}

		// The time trap: the bridge compares this against its own clock, so a
		// payload prepared long before it was sent is not a human filling a form.
		if ( timestamp ) {
			timestamp.value = String( Math.floor( Date.now() / 1000 ) );
		}

		const data = new FormData( form );
		const fields: Record< string, string > = {};
		for ( const [ name, value ] of data.entries() ) {
			if ( RESERVED.indexOf( name ) !== -1 || typeof value !== 'string' ) {
				continue;
			}
			fields[ name ] = value;
		}
		const envelope: EnquiryEnvelope = {
			form: String( data.get( 'form' ) ?? '' ),
			page: window.location.href,
			honeypot: String( data.get( 'honeypot' ) ?? '' ),
			timestamp: Number( data.get( 'timestamp' ) ?? 0 ),
			fields,
		};

		if ( submit ) {
			submit.disabled = true;
		}
		setStatus( 'Sending your message…', 'pending' );

		try {
			const response = await fetch( form.action, {
				method: 'POST',
				headers: { 'content-type': 'application/json', accept: 'application/json' },
				body: JSON.stringify( envelope ),
			} );
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			form.reset();
			// A sent form is not a form to fill in again: retire the controls but
			// keep the confirmation in the live region (WCAG 3.3.4).
			for ( const control of Array.from( form.querySelectorAll< Field | HTMLButtonElement >( 'input, select, textarea, button' ) ) ) {
				if ( control.getAttribute( 'name' ) !== 'honeypot' ) {
					control.disabled = true;
				}
			}
			setStatus( 'Thank you — your message is with the ECA team. We reply on school days.', 'ok' );
		} catch {
			if ( submit ) {
				submit.disabled = false;
			}
			setStatus(
				'We could not send that just now.' + ( fallbackEmail ? ' Email us instead at ' + fallbackEmail + '.' : ' Please try again in a minute.' ),
				'error'
			);
		}
	} );
}
`;

// ---------------------------------------------------------------------------
// P5 — shortlist, help, and the JSON index
// ---------------------------------------------------------------------------

const SHORTLIST_LIB = `// eca-shortlist.ts — the shortlist, in this browser only (Proposal 163 §P5).
//
// The key is versioned: a shape change must never crash a returning visitor
// holding the previous payload. Nothing leaves the browser until the family
// books on the school system, which is the whole point of a shortlist.
export const SHORTLIST_KEY = 'nvoos-eca:shortlist:v1';
export const SHORTLIST_EVENT = 'nvoos-eca:shortlist';

export function readShortlist(): string[] {
	try {
		const raw = localStorage.getItem( SHORTLIST_KEY );
		if ( ! raw ) return [];
		const parsed: unknown = JSON.parse( raw );
		return Array.isArray( parsed ) ? parsed.filter( ( entry ): entry is string => typeof entry === 'string' ) : [];
	} catch {
		return [];
	}
}

export function writeShortlist( slugs: string[] ): void {
	try {
		localStorage.setItem( SHORTLIST_KEY, JSON.stringify( [ ...new Set( slugs ) ] ) );
	} catch {
		// Private mode or a full quota: the catalogue still works, the shortlist
		// silently does not. Never throw from a preference write.
	}
	window.dispatchEvent( new CustomEvent( SHORTLIST_EVENT ) );
}

export function toggleShortlist( slug: string ): string[] {
	const current = readShortlist();
	const next = current.includes( slug ) ? current.filter( ( entry ) => entry !== slug ) : [ ...current, slug ];
	writeShortlist( next );
	return next;
}

/**
 * Wire every save button in a subtree.
 *
 * Buttons ship hidden, so a no-JS visitor never sees a control that cannot
 * work — the same progressive rule the facet rail follows.
 */
export function initShortlistButtons( root: ParentNode = document ): void {
	const buttons = Array.from( root.querySelectorAll< HTMLButtonElement >( '[data-eca-shortlist]' ) );
	if ( buttons.length === 0 ) return;

	const paint = (): void => {
		const saved = readShortlist();
		for ( const button of buttons ) {
			const slug = button.getAttribute( 'data-eca-shortlist' ) ?? '';
			const on = saved.includes( slug );
			button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			button.textContent = on ? 'Saved' : 'Save';
		}
	};

	for ( const button of buttons ) {
		button.hidden = false;
		button.addEventListener( 'click', () => {
			toggleShortlist( button.getAttribute( 'data-eca-shortlist' ) ?? '' );
			paint();
		} );
	}

	paint();
	window.addEventListener( SHORTLIST_EVENT, paint );
}
`;

function shortlistButton(): string {
	return `---
// The save control. Hidden until the island wires it.
interface Props {
	slug: string;
}

const { slug } = Astro.props;
---

<button type="button" class="eca-save" data-eca-shortlist={ slug } aria-pressed="false" hidden>Save</button>
`;
}

function indexEndpoint(): string {
	return `// /eca-index.json — the catalogue as data (Proposal 163 §P5).
//
// The shortlist reads this instead of scraping the DOM: one request, a stable
// shape, and no coupling to the rendered card markup.
import type { APIRoute } from 'astro';

import { loadActivities } from '../lib/eca-site.ts';

export const GET: APIRoute = async () => {
	const records = await loadActivities();
	const body = records.map( ( record ) => ( {
		slug: record.slug,
		title: record.title,
		url: record.url,
		day: record.schedule.days.join( ' ' ),
		start: record.schedule.start,
		type: record.type,
		stages: record.stages,
		years: record.yearGroups,
		venue: record.venue,
		price: record.pricing.display,
		free: ! record.pricing.paid,
		summary: record.summary,
	} ) );

	return new Response( JSON.stringify( body ), {
		headers: { 'content-type': 'application/json; charset=utf-8' },
	} );
};
`;
}

function shortlistPage(): string {
	return `---
// /shortlist/ — noindex: a per-visitor page has no business in an index, and
// it is empty for everyone but its owner anyway.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
---

<Base title="Your shortlist" description="Activities you have saved in this browser." seo={ { robots: 'noindex, follow' } }>
	<div class="eca-shell eca-hero eca-hero--page">
		<nav class="eca-subnav" aria-label="ECA sections">
			<a href="/activities/">All activities</a>
			<a href="/calendar/">Calendar</a>
			<a href="/terms/">Term dates</a>
			<a href="/help/">Help</a>
		</nav>
		<h1>Your shortlist</h1>
		<p class="eca-lede">
			Saved in this browser only — nothing is sent to the school until you book on the booking system.
		</p>

		<ul class="eca-grid" data-eca-shortlist-list></ul>
		<p class="eca-empty" data-eca-shortlist-empty hidden>
			Nothing saved yet. Use “Save” on any activity to build a shortlist.
		</p>
	</div>

	<script>
		import { SHORTLIST_EVENT, readShortlist, writeShortlist } from '../../lib/eca-shortlist.ts';

		interface IndexEntry {
			slug: string;
			title: string;
			url: string;
			day: string;
			start: string | null;
			venue: string | null;
			price: string | null;
			free: boolean;
		}

		const list = document.querySelector< HTMLUListElement >( '[data-eca-shortlist-list]' );
		const empty = document.querySelector< HTMLElement >( '[data-eca-shortlist-empty]' );

		const render = async (): Promise< void > => {
			if ( ! list || ! empty ) return;
			const slugs = readShortlist();
			list.replaceChildren();
			empty.hidden = slugs.length > 0;
			if ( slugs.length === 0 ) return;

			let index: IndexEntry[] = [];
			try {
				const response = await fetch( '/eca-index.json' );
				if ( response.ok ) index = ( await response.json() ) as IndexEntry[];
			} catch {
				index = [];
			}
			const bySlug = new Map( index.map( ( entry ) => [ entry.slug, entry ] ) );

			for ( const slug of slugs ) {
				const entry = bySlug.get( slug );
				const item = document.createElement( 'li' );
				item.className = 'eca-card eca-shortlist-item';

				const link = document.createElement( 'a' );
				link.className = 'eca-card__link';
				link.href = entry ? entry.url : '/activities/' + slug + '/';
				const title = document.createElement( 'strong' );
				title.textContent = entry ? entry.title : slug;
				link.append( title );
				if ( entry ) {
					const meta = document.createElement( 'span' );
					meta.className = 'eca-card__meta';
					meta.textContent = [ entry.day, entry.start ?? '', entry.venue ?? '', entry.free ? 'Free' : entry.price ?? '' ]
						.filter( Boolean )
						.join( ' · ' );
					link.append( meta );
				}

				const remove = document.createElement( 'button' );
				remove.type = 'button';
				remove.className = 'eca-save';
				remove.textContent = 'Remove';
				remove.setAttribute( 'aria-pressed', 'true' );
				remove.addEventListener( 'click', () => {
					writeShortlist( readShortlist().filter( ( value ) => value !== slug ) );
					void render();
				} );

				item.append( link, remove );
				list.append( item );
			}
		};

		void render();
		window.addEventListener( SHORTLIST_EVENT, () => void render() );
	</script>
</Base>
`;
}

function helpPage(): string {
	return `---
// /help/ — how booking works, who to ask, and the questions the school actually
// gets asked. The answers come from the site config, not from this template.
import Base from '../../layouts/Base.astro';
import '../../styles/eca.css';
import BookingBanner from '../../components/eca/BookingBanner.astro';
import { ecaConfig } from '../../lib/eca.generated.ts';

const contacts = ecaConfig.contacts ?? [];
const faqs = ecaConfig.faqs ?? [];
const url = ecaConfig.booking?.url ?? null;
const label = ecaConfig.booking?.label ?? 'Book';
---

<Base title="How booking works" description="How to book an activity, who to contact, and what happens after the booking window.">
	<div class="eca-shell eca-hero eca-hero--page eca-help" data-pagefind-body>
		<nav class="eca-subnav" aria-label="ECA sections">
			<a href="/activities/">All activities</a>
			<a href="/calendar/">Calendar</a>
			<a href="/terms/">Term dates</a>
			<a href="/shortlist/">Shortlist</a>
		</nav>
		<h1>How booking works</h1>
		<BookingBanner />

		<section>
			<h2>Four steps</h2>
			<ol class="eca-steps">
				<li>Shortlist what you like here, then log in to the booking system with your registered email address.</li>
				<li>Choose activities for the term. Some are allocated by preference, others first come, first served.</li>
				<li>Allocations are published after the booking window closes, and confirmations arrive through the system.</li>
				<li>Activities begin on the first day of the term and run weekly until the term ends, except during closures.</li>
			</ol>
			{ url && <p><a class="eca-cta" href={ url } rel="noopener">{ label }</a></p> }
		</section>

		{ faqs.length > 0 && (
			<section>
				<h2>Questions</h2>
				<dl class="eca-faq">
					{ faqs.map( ( entry ) => (
						<>
							<dt>{ entry.question }</dt>
							<dd>{ entry.answer }</dd>
						</>
					) ) }
				</dl>
			</section>
		) }

		{ contacts.length > 0 && (
			<section>
				<h2>Who to contact</h2>
				{/*
				 * Cloudflare's Email Address Obfuscation rewrites a mailto anchor's href and
				 * the address text, then restores them with JS — every address reads
				 * "[email protected]" without it, which is the opposite of what a help page
				 * is for. These markers are Cloudflare's documented opt-out.
				 */}
				<!--email_off-->
				<ul class="eca-contacts">
					{ contacts.map( ( contact ) => (
						<li>
							<strong>{ contact.label }</strong>
							{ contact.role && <span> — { contact.role }</span> }
							{ contact.email && <span> · <a href={ 'mailto:' + contact.email }>{ contact.email }</a></span> }
						</li>
					) ) }
				</ul>
				<!--/email_off-->
			</section>
		) }
	</div>
</Base>
`;
}
