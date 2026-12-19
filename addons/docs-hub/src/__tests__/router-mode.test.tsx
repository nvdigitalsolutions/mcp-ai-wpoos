// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Router-mode tests (Phase 4 / 0.10.0).
 *
 * Verifies the SPA runs under BrowserRouter on route-mode pages (basename =
 * docs route base), navigates client-side, rewrites internal `.md` links to
 * route URLs, and honours `initial_route` for MemoryRouter fallbacks.
 */
import { describe, it, expect, vi, beforeAll, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import React from 'react';
import App from '../App';

const MANIFEST = {
	version: '0.10.0',
	built_at: Date.now(),
	cache_version: 'router-1',
	total_pages: 2,
	broken_links: [],
	slug_map: {},
	tree: [
		{
			plugin_name: 'NV oOS',
			source: 'uploads',
			pages: [
				{ slug: 'readme', title: 'Readme', order: 1 },
				{ slug: 'features/anchors', title: 'Anchors', order: 2 },
			],
		},
	],
};

const PAGES: Record<string, unknown> = {
	readme: {
		slug: 'readme',
		title: 'Readme',
		content: '# Hello\n\nWelcome.\n',
		toc: [],
		prev: null,
		next: { slug: 'features/anchors', title: 'Anchors' },
		source: 'uploads',
		plugin_name: 'NV oOS',
		tags: [],
		description: '',
		last_modified: 0,
		relative_path: 'docs/readme.md',
	},
	'features/anchors': {
		slug: 'features/anchors',
		title: 'Anchors',
		content: '# Anchors\n\n[Link back](../readme.md)\n',
		toc: [],
		prev: { slug: 'readme', title: 'Readme' },
		next: null,
		source: 'uploads',
		plugin_name: 'NV oOS',
		tags: [],
		description: '',
		last_modified: 0,
		relative_path: 'docs/features/anchors.md',
	},
};

function mockFetch() {
	return vi.fn( async ( input: RequestInfo | URL ) => {
		const url = String( input );
		if ( url.includes( '/manifest' ) ) {
			return new Response( JSON.stringify( MANIFEST ), {
				status: 200,
				headers: { 'Content-Type': 'application/json' },
			} );
		}
		const match = /\/pages\/(.+)$/.exec( url );
		const slug = match ? decodeURIComponent( match[ 1 ] ) : '';
		const page = PAGES[ slug ];
		if ( ! page ) {
			return new Response( JSON.stringify( { code: 'not_found' } ), {
				status: 404,
				headers: { 'Content-Type': 'application/json' },
			} );
		}
		return new Response( JSON.stringify( page ), {
			status: 200,
			headers: { 'Content-Type': 'application/json' },
		} );
	} );
}

beforeAll( () => {
	window.matchMedia = window.matchMedia || ( ( query: string ) => ( {
		matches: false,
		media: query,
		onchange: null,
		addListener: () => {},
		removeListener: () => {},
		addEventListener: () => {},
		removeEventListener: () => {},
		dispatchEvent: () => false,
	} ) );
	Element.prototype.scrollTo = Element.prototype.scrollTo || ( () => {} );
	Element.prototype.scrollIntoView = Element.prototype.scrollIntoView || ( () => {} );
} );

beforeEach( () => {
	sessionStorage.clear();
	window.history.pushState( {}, '', '/docs/readme' );
} );

afterEach( () => {
	vi.unstubAllGlobals();
	window.history.pushState( {}, '', '/' );
} );

describe( 'route-mode BrowserRouter support', () => {
	it( 'renders the page for the current /docs/readme path and navigates client-side', async () => {
		vi.stubGlobal(
			'NVOOS_DOCS_HUB',
			{
				apiUrl: 'http://localhost/wp-json/nvoos-docs/v1',
				nonce: '',
				config: {
					home: 'readme',
					router: 'browser',
					route_base_path: '/docs',
					route_base_url: 'http://localhost/docs',
					initial_route: '/readme',
				},
			}
		);
		vi.stubGlobal( 'fetch', mockFetch() );

		const { container } = render( <App /> );

		await waitFor( () => {
			expect( container.textContent ).toContain( 'Hello' );
		} );

		// Nested folder links start collapsed — expand Features first.
		fireEvent.click( screen.getByRole( 'button', { name: 'Features' } ) );
		const anchorsLink = screen.getByRole( 'link', { name: 'Anchors' } );
		expect( anchorsLink.getAttribute( 'href' ) ).toBe( '/docs/features/anchors' );

		fireEvent.click( anchorsLink );

		await waitFor( () => {
			expect( container.textContent ).toContain( 'Link back' );
		} );
		expect( window.location.pathname ).toBe( '/docs/features/anchors' );

		// Internal `.md` links are rewritten to route URLs (not #/ hash routes).
		const backLink = screen.getByRole( 'link', { name: 'Link back' } );
		expect( backLink.getAttribute( 'href' ) ).toBe( 'http://localhost/docs/readme' );
	}, 30000 );

	it( 'starts MemoryRouter at initial_route when router is memory', async () => {
		window.history.pushState( {}, '', '/' );
		vi.stubGlobal(
			'NVOOS_DOCS_HUB',
			{
				apiUrl: 'http://localhost/wp-json/nvoos-docs/v1',
				nonce: '',
				config: {
					home: 'readme',
					router: 'memory',
					initial_route: '/features/anchors',
				},
			}
		);
		vi.stubGlobal( 'fetch', mockFetch() );

		const { container } = render( <App /> );

		await waitFor( () => {
			expect( container.textContent ).toContain( 'Link back' );
		} );
		expect( window.location.pathname ).toBe( '/' );
	}, 30000 );
} );
