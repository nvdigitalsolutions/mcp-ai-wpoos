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
} );
