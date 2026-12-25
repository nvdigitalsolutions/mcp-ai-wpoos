// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.22 — the front-pages world viewer.
 *
 * The design's world viewer (`/news/?topic=frontpages`, `?topic=business`) reads
 * a SEPARATE upstream from the wire (`/front-pages?scope=`), through the forge
 * feed route (`/api/feed/<name>`), never directly. These source-level contract
 * assertions pin the seam (the feed names, the `meta` keys, the photo-card
 * markup, the lightbox dialog) without scaffolding a full project.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';

const root = path.join( import.meta.dirname, '..' );
const src = path.join( root, 'templates', 'blog', 'src' );

describe( 'front-pages viewer — the design\'s world viewer (Proposal 229 §8.22)', () => {
	it( 'the profile declares the world + business feeds with the envelope meta', async () => {
		const raw = await readFile( path.join( root, 'sites', 'nugl.json' ), 'utf8' );
		const profile = JSON.parse( raw ) as { feeds: Array< Record< string, unknown > > };
		const fp = profile.feeds.find( ( f ) => f.name === 'frontpages' );
		const fb = profile.feeds.find( ( f ) => f.name === 'frontpages-business' );
		expect( fp ).toBeTruthy();
		expect( fb ).toBeTruthy();
		expect( String( fp?.url ) ).toContain( 'front-pages?scope=world' );
		expect( String( fb?.url ) ).toContain( 'front-pages?scope=business' );
		// The envelope meta a viewer needs is projected.
		expect( fp?.meta ).toEqual( expect.arrayContaining( [ 'countries', 'country_count', 'rights_url' ] ) );
		// The cover image host is allowlisted for the CSP img-src.
		expect( fp?.imageHosts ).toContain( 'img.giornalone.it' );
	} );

	it( 'the viewer reads the feed route (never the upstream) and carries the design markup', async () => {
		const viewer = await readFile( path.join( src, 'components', 'FrontPagesViewer.astro' ), 'utf8' );
		// The route is the one read path.
		expect( viewer ).toContain( 'data-fp-route={ route }' );
		const scriptOnly = viewer.slice( viewer.indexOf( '<script is:inline>' ) );
		expect( scriptOnly ).not.toContain( 'front-pages?scope' );
		expect( scriptOnly ).toContain( 'fetch( route' );
		// The track, the countries row, the bar and the empty state.
		for ( const cls of [ 'fp', 'fp-countries', 'fp-bar', 'fp-track', 'fp-card', 'fp-open', 'fp-img', 'fp-name', 'fp-country', 'fp-rights', 'fp-empty' ] ) {
			expect( viewer ).toContain( `fp-${ cls.replace( /^fp-/, '' ) }` === cls ? cls : cls );
		}
		expect( viewer ).toContain( 'fp-track' );
		expect( viewer ).toContain( 'fp-countries' );
		expect( viewer ).toContain( 'fp-rights' );
	} );

	it( 'the lightbox is a native <dialog> with a zoomable stage and share row', async () => {
		const viewer = await readFile( path.join( src, 'components', 'FrontPagesViewer.astro' ), 'utf8' );
		expect( viewer ).toContain( '<dialog' );
		expect( viewer ).toContain( 'class="fpv"' );
		expect( viewer ).toContain( 'showModal' );
		expect( viewer ).toContain( 'fpv-stage' );
		expect( viewer ).toContain( 'fpv-zoom' );
		expect( viewer ).toContain( 'fpv-share' );
		expect( viewer ).toContain( 'fpv-visit' );
		expect( viewer ).toContain( 'fpv-source' );
		// Keyboard: ←/→ flip, Esc handled by the native dialog close.
		expect( viewer ).toContain( "e.key === 'ArrowRight'" );
		expect( viewer ).toContain( "e.key === 'ArrowLeft'" );
	} );

	it( 'the viewer CSS covers every rendered fp-class', async () => {
		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		for ( const cls of [ 'fp-track', 'fp-card', 'fp-img', 'fp-name', 'fp-country', 'fp-bar', 'fp-total', 'fp-search', 'fp-countries', 'fp-rights', 'fp-empty', 'fpv-panel', 'fpv-stage', 'fpv-zoom', 'fpv-arrow', 'fpv-share', 'fpv-visit' ] ) {
			expect( css, `missing CSS for .${ cls }` ).toContain( `.frontpages-viewer .${ cls }` );
		}
	} );

	it( 'the /news page wires the world pills to the viewer feeds', async () => {
		const news = await readFile( path.join( src, 'pages', 'news.astro' ), 'utf8' );
		expect( news ).toContain( 'frontpages-business' );
		expect( news ).toContain( 'World Front Pages' );
		expect( news ).toContain( 'World Business' );
		expect( news ).toContain( 'frontpagesFeed' );
		expect( news ).toContain( 'businessFeed' );
		// A world topic deep link clicks the matching pill.
		expect( news ).toContain( 'data-wire-world' );
	} );

	it( 'NewsPage renders both viewers through the FrontPagesViewer component', async () => {
		const page = await readFile( path.join( src, 'components', 'NewsPage.astro' ), 'utf8' );
		expect( page ).toContain( 'FrontPagesViewer' );
		expect( page ).toContain( 'frontpagesFeed' );
		expect( page ).toContain( 'businessFeed' );
	} );
} );
