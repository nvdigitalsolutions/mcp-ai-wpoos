// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Feedback widgets (page / section / code) and Phase 2 analytics event hooks.
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';

import Feedback, { hashCode, isFeedbackEnabled } from '../components/Feedback';
import ContentArea from '../components/ContentArea';
import SearchBox from '../components/SearchBox';
import DocPage from '../routes/DocPage';

function stubConfig( config: Record< string, unknown > = {} ) {
	vi.stubGlobal( 'NVOOS_DOCS_HUB', {
		apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
		nonce: '',
		config: {
			feedback_enabled: true,
			feedback_types: [ 'page' ],
			feedback_collect_email: false,
			...config,
		},
	} );
}

function jsonResponse( data: unknown ) {
	return {
		ok: true,
		status: 200,
		headers: { get: () => 'application/json' },
		json: async () => data,
	};
}

function fetchCalls( fetchMock: ReturnType< typeof vi.fn >, needle: string ) {
	return fetchMock.mock.calls.filter( ( call ) => String( call[ 0 ] ).includes( needle ) );
}

beforeEach( () => {
	sessionStorage.clear();
} );

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	sessionStorage.clear();
} );

describe( 'Feedback (page variant)', () => {
	it( 'renders nothing when feedback is disabled', () => {
		stubConfig( { feedback_enabled: false } );
		const { container } = render( <Feedback slug="home" kind="page" /> );
		expect( container ).toBeEmptyDOMElement();
		expect( isFeedbackEnabled( 'page' ) ).toBe( false );
	} );

	it( 'shows the prompt and opens the form on vote, then posts and thanks', async () => {
		stubConfig();
		expect( isFeedbackEnabled( 'page' ) ).toBe( true );
		expect( isFeedbackEnabled( 'section' ) ).toBe( false );

		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( { recorded: true, id: 12 } ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render( <Feedback slug="home" kind="page" /> );

		expect( screen.getByText( 'Was this page helpful?' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Yes, this was helpful' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'No, this was not helpful' } ) ).toBeInTheDocument();

		fireEvent.click( screen.getByRole( 'button', { name: 'Yes, this was helpful' } ) );
		const textarea = screen.getByLabelText( 'Add a comment (optional)' );
		expect( textarea ).toBeInTheDocument();
		// Email field hidden unless feedback_collect_email is enabled.
		expect( screen.queryByLabelText( 'Email (optional)' ) ).toBeNull();

		fireEvent.change( textarea, { target: { value: 'Nice docs' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Submit feedback' } ) );

		await waitFor( () =>
			expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Thanks for your feedback' )
		);

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		const [ url, init ] = fetchMock.mock.calls[ 0 ];
		expect( String( url ) ).toBe( 'http://example.test/wp-json/nvoos-docs/v1/feedback' );
		expect( init.method ).toBe( 'POST' );
		const body = JSON.parse( init.body );
		expect( body.slug ).toBe( 'home' );
		expect( body.kind ).toBe( 'page' );
		expect( body.rating ).toBe( 'up' );
		expect( body.comment ).toBe( 'Nice docs' );
		expect( body.email ).toBeUndefined();
	} );

	it( 'deduplicates votes per page in sessionStorage', async () => {
		stubConfig();
		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( { recorded: true, id: 3 } ) );
		vi.stubGlobal( 'fetch', fetchMock );

		const { unmount } = render( < Feedback slug="guide" kind="page" /> );
		fireEvent.click( screen.getByRole( 'button', { name: 'No, this was not helpful' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Submit feedback' } ) );
		await waitFor( () =>
			expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Thanks for your feedback' )
		);
		expect( fetchMock ).toHaveBeenCalledTimes( 1 );

		unmount();
		render( < Feedback slug="guide" kind="page" /> );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Thanks for your feedback' );
		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows an alert when the request fails', async () => {
		stubConfig();
		const fetchMock = vi.fn().mockRejectedValue( new Error( 'network down' ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render( < Feedback slug="home" kind="page" /> );
		fireEvent.click( screen.getByRole( 'button', { name: 'Yes, this was helpful' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Submit feedback' } ) );

		const alert = await screen.findByRole( 'alert' );
		expect( alert ).toHaveTextContent( 'Could not submit feedback. Please try again.' );
		expect( screen.queryByRole( 'status' ) ).toBeNull();
	} );

	it( 'collects an optional email only when enabled', async () => {
		stubConfig( { feedback_collect_email: true } );
		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( { recorded: true, id: 4 } ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render( < Feedback slug="home" kind="page" /> );
		fireEvent.click( screen.getByRole( 'button', { name: 'Yes, this was helpful' } ) );
		const email = screen.getByLabelText( 'Email (optional)' );
		fireEvent.change( email, { target: { value: 'alice@example.com' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Submit feedback' } ) );

		await waitFor( () => expect( screen.getByRole( 'status' ) ).toBeInTheDocument() );
		const body = JSON.parse( fetchMock.mock.calls[ 0 ][ 1 ].body );
		expect( body.email ).toBe( 'alice@example.com' );
	} );
} );

describe( 'Feedback (compact section/code variants)', () => {
	it( 'posts section feedback immediately with the anchor', async () => {
		stubConfig( { feedback_types: [ 'page', 'section' ] } );
		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( { recorded: true, id: 9 } ) );
		vi.stubGlobal( 'fetch', fetchMock );

		render( <Feedback slug="guide" kind="section" sectionAnchor="install" compact /> );
		expect( screen.getByText( 'Was this section helpful?' ) ).toBeInTheDocument();
		fireEvent.click( screen.getByRole( 'button', { name: 'Yes, this was helpful' } ) );

		await waitFor( () =>
			expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Thanks for your feedback' )
		);
		const body = JSON.parse( fetchMock.mock.calls[ 0 ][ 1 ].body );
		expect( body.kind ).toBe( 'section' );
		expect( body.rating ).toBe( 'up' );
		expect( body.section_anchor ).toBe( 'install' );
	} );

	it( 'posts code feedback immediately with a deterministic hash', async () => {
		stubConfig( { feedback_types: [ 'code' ] } );
		const fetchMock = vi.fn().mockResolvedValue( jsonResponse( { recorded: true, id: 10 } ) );
		vi.stubGlobal( 'fetch', fetchMock );

		const hash = hashCode( 'console.log(1)' );
		expect( hash ).toBe( hashCode( 'console.log(1)' ) );
		expect( hash ).not.toBe( hashCode( 'console.log(2)' ) );
		expect( /^[a-f0-9]+$/.test( hash ) ).toBe( true );

		render( <Feedback slug="guide" kind="code" codeHash={ hash } compact /> );
		expect( screen.getByText( 'Was this code helpful?' ) ).toBeInTheDocument();
		fireEvent.click( screen.getByRole( 'button', { name: 'No, this was not helpful' } ) );

		await waitFor( () =>
			expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Thanks for your feedback' )
		);
		const body = JSON.parse( fetchMock.mock.calls[ 0 ][ 1 ].body );
		expect( body.kind ).toBe( 'code' );
		expect( body.rating ).toBe( 'down' );
		expect( body.code_hash ).toBe( hash );
	} );

	it( 'does not render when the kind is not in feedback_types', () => {
		stubConfig( { feedback_types: [ 'page', 'code' ] } );
		const { container } = render( <Feedback slug="guide" kind="section" compact /> );
		expect( container ).toBeEmptyDOMElement();
	} );
} );

describe( 'ContentArea feedback hooks', () => {
	it( 'appends section feedback after H2 headings and code feedback under code blocks', () => {
		stubConfig( { feedback_types: [ 'page', 'section', 'code' ] } );
		const content = [
			'# Title',
			'',
			'## Install',
			'',
			'Step one.',
			'',
			'```js',
			'console.log(1);',
			'```',
		].join( '\n' );

		const { container } = render(
			<MemoryRouter>
				<ContentArea content={ content } slug="guide" />
			</MemoryRouter>
		);

		expect( screen.getAllByText( 'Was this section helpful?' ) ).toHaveLength( 1 );
		expect( screen.getAllByText( 'Was this code helpful?' ) ).toHaveLength( 1 );

		const h2 = container.querySelector( 'h2' );
		expect( h2 ).not.toBeNull();
		expect( h2?.id ).toBe( 'install' );
		expect( h2?.nextElementSibling?.className ).toContain( 'dh-feedback-compact' );
	} );

	it( 'does not render section/code widgets when only page feedback is enabled', () => {
		stubConfig( { feedback_types: [ 'page' ] } );
		render(
			<MemoryRouter>
				<ContentArea content={ '# Title\n\n## Install\n\nStep.\n\n```js\nx();\n```' } slug="guide" />
			</MemoryRouter>
		);
		expect( screen.queryByText( 'Was this section helpful?' ) ).toBeNull();
		expect( screen.queryByText( 'Was this code helpful?' ) ).toBeNull();
	} );
} );

describe( 'Phase 2 analytics event hooks', () => {
	function pagePayload() {
		return {
			slug: 'home',
			title: 'Home',
			content: '# Home\n\nHello there.',
			toc: [],
			prev: null,
			next: null,
			source: 'uploads',
			plugin_name: 'NV oOS',
			tags: [],
			description: '',
		};
	}

	it( 'DocPage sends a page_view event and renders the page feedback widget', async () => {
		stubConfig( { analytics_enabled: true } );
		const fetchMock = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( '/events' ) ) {
				return Promise.resolve( jsonResponse( { accepted: 1, skipped: 0 } ) );
			}
			if ( url.includes( '/pages/home' ) ) {
				return Promise.resolve( jsonResponse( pagePayload() ) );
			}
			return Promise.reject( new Error( 'unexpected url ' + url ) );
		} );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/home' ] }>
				<Routes>
					<Route path="/*" element={ <DocPage /> } />
				</Routes>
			</MemoryRouter>
		);

		await screen.findByText( 'Hello there.' );
		expect( screen.getByText( 'Was this page helpful?' ) ).toBeInTheDocument();

		await waitFor( () => expect( fetchCalls( fetchMock, '/events' ) ).toHaveLength( 1 ) );
		const eventCall = fetchCalls( fetchMock, '/events' )[ 0 ];
		expect( JSON.parse( eventCall[ 1 ].body ) ).toEqual( {
			events: [ { type: 'page_view', slug: 'home' } ],
		} );
	} );

	it( 'DocPage sends no page_view when analytics is disabled', async () => {
		stubConfig( { analytics_enabled: false, feedback_enabled: false } );
		const fetchMock = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( '/pages/home' ) ) {
				return Promise.resolve( jsonResponse( pagePayload() ) );
			}
			return Promise.reject( new Error( 'unexpected url ' + url ) );
		} );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter initialEntries={ [ '/home' ] }>
				<Routes>
					<Route path="/*" element={ <DocPage /> } />
				</Routes>
			</MemoryRouter>
		);

		await screen.findByText( 'Hello there.' );
		expect( fetchCalls( fetchMock, '/events' ) ).toHaveLength( 0 );
		expect( screen.queryByText( 'Was this page helpful?' ) ).toBeNull();
	} );

	it( 'SearchBox sends a search_click event when a result is selected', async () => {
		stubConfig( { analytics_enabled: true } );
		const fetchMock = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( '/events' ) ) {
				return Promise.resolve( jsonResponse( { accepted: 1, skipped: 0 } ) );
			}
			if ( url.includes( '/search' ) ) {
				return Promise.resolve(
					jsonResponse( {
						results: [ { slug: 'guide', title: 'Install Guide', excerpt: 'Steps', score: 1 } ],
						total: 1,
						query: 'install',
					} )
				);
			}
			return Promise.reject( new Error( 'unexpected url ' + url ) );
		} );
		vi.stubGlobal( 'fetch', fetchMock );

		render(
			<MemoryRouter>
				<SearchBox />
			</MemoryRouter>
		);

		const input = screen.getByRole( 'combobox', { name: 'Search documentation' } );
		fireEvent.change( input, { target: { value: 'install' } } );

		const option = await screen.findByText( 'Install Guide' );
		fireEvent.click( option );

		await waitFor( () => expect( fetchCalls( fetchMock, '/events' ) ).toHaveLength( 1 ) );
		const eventCall = fetchCalls( fetchMock, '/events' )[ 0 ];
		const body = JSON.parse( eventCall[ 1 ].body );
		expect( body.events[ 0 ].type ).toBe( 'search_click' );
		expect( body.events[ 0 ].query ).toBe( 'install' );
		expect( body.events[ 0 ].result_slug ).toBe( 'guide' );
	} );
} );
