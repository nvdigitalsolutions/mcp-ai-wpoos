// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Search results page, SearchBox combobox ARIA, and island-router tests.
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';

import SearchResults from '../routes/SearchResults';
import SearchBox from '../components/SearchBox';
import App from '../App';
import type { Manifest, ManifestEntry } from '../api/manifest-client';

function jsonResponse( data: unknown ) {
	return {
		ok: true,
		status: 200,
		headers: { get: () => 'application/json' },
		json: async () => data,
	};
}

function stubConfig( config: Record< string, unknown > = {} ) {
	vi.stubGlobal( 'NVOOS_DOCS_HUB', {
		apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
		nonce: '',
		config: {
			search_page_enabled: true,
			...config,
		},
	} );
}

function makeEntry( overrides: Partial< ManifestEntry > = {} ): ManifestEntry {
	return {
		slug: 'home',
		title: 'Home',
		source: 'base',
		plugin_name: 'Core',
		order: 1,
		type: 'how-to',
		tags: [ 'start' ],
		...overrides,
	};
}

const MANIFEST: Manifest = {
	version: '0.9.0',
	built_at: 1700000000,
	cache_version: 'cv-test',
	tree: [
		{
			plugin_name: 'Core',
			source: 'base',
			pages: [
				makeEntry( { slug: 'guide', title: 'Deploy Guide', type: 'how-to', tags: [ 'ops' ] } ),
			],
		},
		{
			plugin_name: 'Core',
			source: 'uploads',
			pages: [
				makeEntry( { slug: 'install', title: 'Install', type: 'tutorial', tags: [ 'setup' ] } ),
			],
		},
	],
	slug_map: {},
	total_pages: 2,
	broken_links: [],
};

const SAMPLE_RESULTS = {
	results: [
		{
			slug: 'guide',
			title: 'Deploy Guide',
			excerpt: 'Run deploy now',
			snippet: 'Run deploy now',
			highlights: [ { start: 4, end: 10 } ],
			anchor: 'run',
			score: 5.5,
			match_type: 'title',
			description: 'How to deploy',
			source: 'base',
			plugin_name: 'Core',
			type: 'how-to',
		},
	],
	total: 1,
	query: 'deploy',
	limit: 10,
	offset: 0,
};

function fetchCalls( fetchMock: ReturnType< typeof vi.fn >, needle: string ) {
	return fetchMock.mock.calls.filter( ( call ) => String( call[ 0 ] ).includes( needle ) );
}

beforeEach( () => {
	sessionStorage.clear();
	stubConfig();
} );

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	sessionStorage.clear();
} );

describe( 'SearchResults page', () => {
	it( 'renders heading, count, highlighted snippet as React marks and anchor link', async () => {
		const fetchMock = vi.fn( ( _input: RequestInfo | URL ) =>
			Promise.resolve( jsonResponse( SAMPLE_RESULTS ) )
		);
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/search?q=deploy' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect(
			screen.getByRole( 'heading', { name: 'Search results for “deploy”' } )
		).toBeInTheDocument();

		expect( await screen.findByText( '1 results' ) ).toBeInTheDocument();
		const mark = screen.getByText( 'deploy', { selector: 'mark' } );
		expect( mark ).toBeInTheDocument();

		const link = screen.getByRole( 'link', { name: 'Deploy Guide' } );
		expect( link ).toHaveAttribute( 'href', '/guide#run' );

		const callUrl = String( fetchMock.mock.calls[ 0 ][ 0 ] );
		expect( callUrl ).toContain( 'search?' );
		expect( callUrl ).toContain( 'q=deploy' );
		expect( callUrl ).toContain( 'limit=10' );
	} );

	it( 'renders raw snippet text without injecting HTML', async () => {
		const payload = {
			results: [
				{
					slug: 'guide',
					title: 'Deploy Guide',
					excerpt: '<b>bold</b> text',
					snippet: '<b>bold</b> text',
					highlights: [],
					score: 1,
					match_type: 'body',
				},
			],
			total: 1,
			query: 'deploy',
		};
		vi.stubGlobal( 'fetch', vi.fn( () => Promise.resolve( jsonResponse( payload ) ) ) );

		const { container } = render(
			<MemoryRouter initialEntries={ [ '/search?q=deploy' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect( await screen.findByText( '<b>bold</b> text' ) ).toBeInTheDocument();
		expect( container.querySelector( 'b' ) ).toBeNull();
	} );

	it( 'filters refetch with source/type params and clearing resets them', async () => {
		const fetchMock = vi.fn( () => Promise.resolve( jsonResponse( SAMPLE_RESULTS ) ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/search?q=deploy' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		await screen.findByText( '1 results' );

		const sourceSelect = screen.getByRole( 'combobox', { name: 'Filter by source' } );
		fireEvent.change( sourceSelect, { target: { value: 'uploads' } } );

		await waitFor( () => {
			expect( fetchCalls( fetchMock, 'source=uploads' ).length ).toBeGreaterThan( 0 );
		} );

		const clearBtn = await screen.findByRole( 'button', { name: 'Clear filters' } );
		fireEvent.click( clearBtn );

		await waitFor( () => {
			expect( screen.queryByRole( 'button', { name: 'Clear filters' } ) ).toBeNull();
		} );
	} );

	it( 'paginates with offset and page status', async () => {
		const many = {
			results: SAMPLE_RESULTS.results,
			total: 25,
			query: 'deploy',
			limit: 10,
			offset: 0,
		};
		const fetchMock = vi.fn( () => Promise.resolve( jsonResponse( many ) ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/search?q=deploy' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect( await screen.findByText( '25 results' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Page 1 of 3' ) ).toBeInTheDocument();

		const prev = screen.getByRole( 'button', { name: '← Previous' } );
		expect( prev ).toBeDisabled();

		const next = screen.getByRole( 'button', { name: 'Next →' } );
		fireEvent.click( next );

		expect( await screen.findByText( 'Page 2 of 3' ) ).toBeInTheDocument();
		await waitFor( () => {
			expect( fetchCalls( fetchMock, 'offset=10' ).length ).toBeGreaterThan( 0 );
		} );
	} );

	it( 'shows an empty state with a home link', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn( () => Promise.resolve( jsonResponse( { results: [], total: 0, query: 'zzzz' } ) ) )
		);

		render(
			<MemoryRouter initialEntries={ [ '/search?q=zzzz' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect(
			await screen.findByText(
				'No results for “zzzz”. Try a different search or browse the documentation.'
			)
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Go to documentation home' } ) ).toBeInTheDocument();
	} );

	it( 'shows an error state and retries', async () => {
		const fetchMock = vi
			.fn()
			.mockRejectedValueOnce( new Error( 'network down' ) )
			.mockResolvedValueOnce( jsonResponse( SAMPLE_RESULTS ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/search?q=deploy' ] }>
				<Routes>
					<Route path="/search" element={ <SearchResults manifest={ MANIFEST } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect( await screen.findByText( 'Could not load search results.' ) ).toBeInTheDocument();
		expect( screen.getByText( 'network down' ) ).toBeInTheDocument();

		fireEvent.click( screen.getByRole( 'button', { name: 'Try again' } ) );

		expect( await screen.findByText( '1 results' ) ).toBeInTheDocument();
		expect( fetchMock ).toHaveBeenCalledTimes( 2 );
	} );
} );

function LocationProbe() {
	const location = useLocation();
	return <div data-testid="probe">{ `${ location.pathname }${ location.search }` }</div>;
}

describe( 'SearchBox combobox', () => {
	it( 'exposes combobox ARIA, arrow-key active option, and "See all" navigation', async () => {
		const fetchMock = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( 'search?' ) ) {
				return Promise.resolve(
					jsonResponse( {
						results: [
							{ slug: 'guide', title: 'Deploy Guide', excerpt: 'Run deploy now', score: 5 },
							{ slug: 'install', title: 'Install Guide', excerpt: 'Install steps', score: 4 },
						],
						total: 7,
						query: 'deploy',
					} )
				);
			}
			return Promise.reject( new Error( 'unexpected url ' + url ) );
		} );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/' ] }>
				<Routes>
					<Route path="/" element={ <SearchBox /> } />
					<Route path="/search" element={ <LocationProbe /> } />
				</Routes>
			</MemoryRouter>
		);

		const input = screen.getByRole( 'combobox', { name: 'Search documentation' } );
		expect( input ).toHaveAttribute( 'aria-expanded', 'false' );
		expect( input ).toHaveAttribute( 'aria-autocomplete', 'list' );

		fireEvent.change( input, { target: { value: 'deploy' } } );

		expect( await screen.findByText( 'Deploy Guide' ) ).toBeInTheDocument();
		expect( input ).toHaveAttribute( 'aria-expanded', 'true' );
		const listboxId = input.getAttribute( 'aria-controls' );
		expect( listboxId ).toBeTruthy();
		const listbox = document.getElementById( listboxId as string );
		expect( listbox ).toHaveAttribute( 'role', 'listbox' );

		fireEvent.keyDown( input, { key: 'ArrowDown' } );
		const activeId = input.getAttribute( 'aria-activedescendant' );
		expect( activeId ).toBeTruthy();
		const activeOption = document.getElementById( activeId as string );
		expect( activeOption ).toHaveAttribute( 'role', 'option' );
		expect( activeOption ).toHaveAttribute( 'aria-selected', 'true' );

		const seeAll = screen.getByRole( 'button', { name: 'See all 7 results for “deploy”' } );
		fireEvent.click( seeAll );

		expect( await screen.findByTestId( 'probe' ) ).toHaveTextContent( '/search?q=deploy' );
	} );
} );

describe( 'MemoryRouter island integration', () => {
	it( 'App routes /search inside the MemoryRouter island', async () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
			nonce: '',
			config: {
				router: 'memory',
				home: 'home',
				search_page_enabled: true,
			},
		} );

		const fetchMock = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( '/manifest' ) ) {
				return Promise.resolve( jsonResponse( MANIFEST ) );
			}
			if ( url.includes( '/pages/' ) ) {
				return Promise.resolve(
					jsonResponse( {
						slug: 'home',
						title: 'Home',
						content: '# Home',
						toc: [],
						prev: null,
						next: null,
						source: 'base',
						plugin_name: 'Core',
						tags: [],
						description: '',
						last_modified: 1700000000,
						relative_path: 'home.md',
					} )
				);
			}
			if ( url.includes( 'search?' ) ) {
				return Promise.resolve(
					jsonResponse( {
						results: [
							{
								slug: 'guide',
								title: 'Deploy Guide',
								excerpt: 'Run deploy now',
								snippet: 'Run deploy now',
								highlights: [ { start: 4, end: 10 } ],
								score: 5,
								match_type: 'title',
							},
						],
						total: 7,
						query: 'deploy',
					} )
				);
			}
			return Promise.reject( new Error( 'unexpected url ' + url ) );
		} );
		vi.stubGlobal( 'fetch', fetchMock );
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

		render( <App /> );

		const input = await screen.findByRole( 'combobox', { name: 'Search documentation' } );
		fireEvent.change( input, { target: { value: 'deploy' } } );

		const seeAll = await screen.findByRole( 'button', {
			name: 'See all 7 results for “deploy”',
		} );
		fireEvent.click( seeAll );

		expect(
			await screen.findByRole( 'heading', { name: 'Search results for “deploy”' } )
		).toBeInTheDocument();
	} );
} );
