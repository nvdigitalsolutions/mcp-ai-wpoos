// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 Phase 3: the feed components' invariants.
 *
 * The components are Astro and only compile inside a scaffolded project, so
 * these are contract assertions on the SOURCE: no `set:html` for feed data,
 * no `client:*` island, no direct upstream fetch, and the image-host rule is
 * present in both the server card and the island.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname( fileURLToPath( import.meta.url ) );
const components = path.join( here, '..', 'templates', 'blog', 'src', 'components' );

describe( 'feeds — components (Phase 3)', () => {
	it( 'FeedCard never uses set:html and escapes via the template', async () => {
		const src = await readFile( path.join( components, 'FeedCard.astro' ), 'utf8' );
		// The word may appear in a comment; the DIRECTIVE must not be used.
		expect( src ).not.toMatch( /set:html\s*=/ );
		expect( src ).toContain( 'imageHosts' );
		expect( src ).toContain( 'item.title' );
	} );

	it( 'FeedList delegates to FeedCard and labels the cache state', async () => {
		const src = await readFile( path.join( components, 'FeedList.astro' ), 'utf8' );
		expect( src ).toContain( 'FeedCard' );
		expect( src ).toContain( 'stale' );
		expect( src ).toContain( 'retrievedAt' );
	} );

	it( 'FeedIsland reads the route (never the upstream) and has no client:* directive', async () => {
		const src = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		expect( src ).toContain( 'is:inline' );
		expect( src ).not.toMatch( /client:(load|idle|visible|media|only)/ );
		expect( src ).toContain( '/api/feed/' );
		// No direct upstream fetch.
		expect( src ).not.toContain( 'https://nugl.ai' );
		// The image-host rule is present in the island too.
		expect( src ).toContain( 'allowedHosts' );
		// It escapes the rendered text.
		expect( src ).toContain( '&amp;' );
	} );

	it( 'the global CSS defines the feed card/list classes', async () => {
		const css = await readFile(
			path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		expect( css ).toContain( '.feed-list' );
		expect( css ).toContain( '.feed-card' );
		expect( css ).toContain( '.feed-card__title' );
	} );

	it( 'the feed band composes every list (filtered too) — no image guard, full-list filter hook', async () => {
		const src = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		// Proposal 229 §8.21 — the compose runs for filtered lists too. The old
		// `features >= 1 && texts >= 4` guard skipped composition whenever a
		// filter left no image items, dropping the filtered view to a flat list.
		expect( src ).not.toMatch( /features\.length\s*>=\s*1/ );
		// The full list + a re-render hook: a filter must filter the WHOLE feed
		// then slice (the design's order), or a topic whose items sit past the
		// slice reads empty.
		expect( src ).toContain( '__feedAll' );
		expect( src ).toContain( '__feedRender' );
		// The band is `--cols` + a kind (img/text/mixed) — the design's shape.
		expect( src ).toContain( "'--cols'" );
		expect( src ).toContain( 'wire-band-' );
		expect( src ).toContain( 'leadCount' );

		const css = await readFile(
			path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		// The band's columns come from --cols (the design's rule); a fixed
		// `repeat(3, minmax(0,1fr))` on .wire-band would fight it.
		expect( css ).toMatch( /\.wire-band\s*\{[^}]*grid-template-columns:\s*repeat\(\s*var\(\s*--cols/ );
	} );

	it( 'SectionWirePage renders the per-section disclaimer + the recipes footer line', async () => {
		const src = await readFile( path.join( components, 'SectionWirePage.astro' ), 'utf8' );
		// Proposal 229 §8.22 — the design maps a section to a legal disclaimer
		// (business/wellness/recipes); the footer swaps its base line for recipes.
		expect( src ).toContain( 'disclaimer' );
		expect( src ).toContain( 'feed-disclaimer' );
		expect( src ).toContain( 'data-testid="section-feed-disclaimer"' );
		expect( src ).toContain( 'Recipes link to their original creators.' );
		expect( src ).toContain( 'sectionSlug' );

		const css = await readFile(
			path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		expect( css ).toContain( '.feed-disclaimer' );
	} );

	it( 'the wire band interleaves topics before slicing (Proposal 229 §8.41)', async () => {
		const src = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		// The home band is NOT raw.slice(0, 12): the design round-robin interleaves
		// by category (ln), takes the first per category (on), drops the radar +
		// cover publishers (cn) and only THEN slices. A wire sorted newest-first
		// can be 12 AI items in a row (no image_url) — the all-text band bug.
		expect( src ).toContain( 'interleaveByTopic' );
		expect( src ).toContain( 'firstPerTopic' );
		expect( src ).toContain( 'wireMixList' );
		expect( src ).toContain( 'wireMix' );
		expect( src ).toContain( 'excludeCover' );
		// The selection runs BEFORE the slice (wireMix wraps the full list).
		expect( src ).toContain( 'wireMixList(rawAll, excludeCover)' );

		const band = await readFile( path.join( components, 'WireBand.astro' ), 'utf8' );
		expect( band ).toContain( 'wireMix' );
		expect( band ).toContain( 'excludeCover' );

		const home = await readFile( path.join( components, 'home', 'NuglWireHome.astro' ), 'utf8' );
		expect( home ).toContain( 'excludeCover=' );
	} );

	it( 'the wire band has a view switcher (Proposal 229 §8.43)', async () => {
		const band = await readFile( path.join( components, 'WireBand.astro' ), 'utf8' );
		// A segmented control flips the SELECTION variant; aria-pressed + active.
		expect( band ).toContain( 'view-switch' );
		expect( band ).toContain( 'data-wire-view-switch' );
		expect( band ).toContain( 'data-wire-view' );
		expect( band ).toContain( 'aria-pressed' );
		expect( band ).toContain( 'SELECTION_LABELS' );
		// It persists the chosen view and calls the island's variant hook.
		expect( band ).toContain( 'localStorage' );
		expect( band ).toContain( '__feedVariant' );
		expect( band ).toContain( 'selection={selection}' );

		const island = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		expect( island ).toContain( 'selection?:' );
		expect( island ).toContain( '__feedRaw' );
		expect( island ).toContain( '__feedVariant' );
		expect( island ).toMatch( /const pick = / );

		const css = await readFile(
			path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		expect( css ).toContain( '.view-switch' );
		expect( css ).toContain( '.view-switch__btn' );
	} );

	it( 'the section feed card is its own shape — publisher topic, absolute date', async () => {
		const src = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		// §8.41 — a section card prints the PUBLISHER (feed label), not
		// categories[0], and an absolute date ("Dec 1, 2026"), not "25d ago".
		expect( src ).toContain( 'isSectionFeed' );
		expect( src ).toContain( 'absoluteDate' );
		expect( src ).toContain( 'catRaw' );
	} );

	it( 'the wire band carries the design live-refresh cluster + feed-state status', async () => {
		const src = await readFile( path.join( components, 'WireBand.astro' ), 'utf8' );
		// Proposal 229 §8.22 — the design's wire top-line: feed state + refresh.
		expect( src ).toContain( 'live-refresh' );
		expect( src ).toContain( 'feed-state' );
		expect( src ).toContain( 'feed-dot' );
		expect( src ).toContain( 'refresh-button' );
		expect( src ).toContain( 'data-testid="wire-status"' );
		expect( src ).toContain( 'data-testid="wire-refresh"' );
		expect( src ).toContain( "feed:state" );
		expect( src ).toContain( '__feedRefresh' );

		const island = await readFile( path.join( components, 'FeedIsland.astro' ), 'utf8' );
		// The island publishes its state and exposes a refetch hook for the button.
		expect( island ).toContain( "dispatchEvent(new CustomEvent('feed:state'" );
		expect( island ).toContain( 'itemsEl.__feedRefresh' );

		const css = await readFile(
			path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		expect( css ).toContain( '.live-refresh' );
		expect( css ).toContain( '.refresh-button' );
		expect( css ).toContain( '.feed-state.live .feed-dot' );
	} );
} );
