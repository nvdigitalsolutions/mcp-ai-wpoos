// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview AI assistant drawer tests (Phase 5 / 0.11.0).
 *
 * Covers the opt-in "Ask AI" toggle, drawer focus management (focus in,
 * Escape close, focus return), starter questions, page/selection context,
 * citation links, support routing on refusals, feedback posting, history
 * handling, HTML escaping and the HTTP 429 rate-limit message.
 */

import { describe, it, expect, vi, beforeAll, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';
import App from '../App';
import { AssistantStandalone } from '../components/AssistantPanel';

const MANIFEST = {
	version: '0.11.0',
	built_at: Date.now(),
	cache_version: 'assistant-1',
	total_pages: 1,
	broken_links: [],
	slug_map: {},
	tree: [
		{
			plugin_name: 'NV oOS',
			source: 'uploads',
			pages: [ { slug: 'readme', title: 'Readme', order: 1 } ],
		},
	],
};

const PAGES: Record< string, unknown > = {
	readme: {
		slug: 'readme',
		title: 'Readme',
		content: '# Hello\n\nWelcome.\n',
		toc: [],
		prev: null,
		next: null,
		source: 'uploads',
		plugin_name: 'NV oOS',
		tags: [],
		description: '',
		last_modified: 0,
		relative_path: 'docs/readme.md',
	},
};

const ANSWER = {
	answer: 'Run the deploy command [1].',
	citations: [
		{
			index: 1,
			slug: 'deploy-guide',
			title: 'Deploying',
			anchor: 'deploy',
			url: 'http://localhost/docs/deploy-guide',
			md_url: 'http://localhost/docs/deploy-guide.md',
			excerpt: 'Run the deploy command.',
		},
	],
	no_answer: false,
	support: { email: 'help@example.org', url: 'https://example.org/support' },
	model: 'mock-model',
};

function stubConfig( config: Record< string, unknown > = {} ) {
	vi.stubGlobal( 'NVOOS_DOCS_HUB', {
		apiUrl: 'http://localhost/wp-json/nvoos-docs/v1',
		nonce: '',
		config: {
			home: 'readme',
			router: 'browser',
			route_base_path: '/docs',
			route_base_url: 'http://localhost/docs',
			initial_route: '/readme',
			...config,
		},
	} );
}

function jsonResponse( data: unknown, status = 200 ) {
	return new Response( JSON.stringify( data ), {
		status,
		headers: { 'Content-Type': 'application/json' },
	} );
}

type Responder = ( init?: RequestInit, url?: string ) => Response | Promise< Response >;

function mockFetch( askResponder?: Responder ) {
	return vi.fn( async ( input: RequestInfo | URL, init?: RequestInit ) => {
		const url = String( input );
		if ( url.includes( '/assistant/ask' ) ) {
			return askResponder ? askResponder( init, url ) : jsonResponse( ANSWER );
		}
		if ( url.includes( '/assistant/feedback' ) ) {
			return jsonResponse( { recorded: true, event: true, feedback: true } );
		}
		if ( url.includes( '/manifest' ) ) {
			return jsonResponse( MANIFEST );
		}
		const match = /\/pages\/(.+)$/.exec( url );
		const slug = match ? decodeURIComponent( match[ 1 ] ) : '';
		const page = PAGES[ slug ];
		if ( ! page ) {
			return jsonResponse( { code: 'not_found' }, 404 );
		}
		return jsonResponse( page );
	} );
}

function askCalls( fetchMock: ReturnType< typeof vi.fn > ) {
	return fetchMock.mock.calls.filter( ( call ) => String( call[ 0 ] ).includes( '/assistant/ask' ) );
}

function askBody( call: unknown[] ) {
	return JSON.parse( String( ( call[ 1 ] as RequestInit ).body ) );
}

beforeAll( () => {
	window.matchMedia =
		window.matchMedia ||
		( ( query: string ) =>
			( {
				matches: false,
				media: query,
				onchange: null,
				addListener: () => {},
				removeListener: () => {},
				addEventListener: () => {},
				removeEventListener: () => {},
				dispatchEvent: () => false,
			} ) as unknown as MediaQueryList );
	Element.prototype.scrollTo = Element.prototype.scrollTo || ( () => {} );
	Element.prototype.scrollIntoView = Element.prototype.scrollIntoView || ( () => {} );
} );

beforeEach( () => {
	sessionStorage.clear();
	window.history.pushState( {}, '', '/docs/readme' );
} );

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	sessionStorage.clear();
	window.history.pushState( {}, '', '/' );
} );

describe( 'Assistant toggle', () => {
	it( 'shows the Ask AI toggle only when the assistant is enabled', async () => {
		stubConfig( { assistant_enabled: false } );
		vi.stubGlobal( 'fetch', mockFetch() );
		const off = render( <App /> );
		await waitFor( () => {
			expect( off.container.textContent ).toContain( 'Hello' );
		} );
		expect( screen.queryByRole( 'button', { name: 'Ask AI' } ) ).toBeNull();
		cleanup();

		stubConfig( { assistant_enabled: true } );
		vi.stubGlobal( 'fetch', mockFetch() );
		const on = render( <App /> );
		await waitFor( () => {
			expect( on.container.textContent ).toContain( 'Hello' );
		} );
		expect( screen.getByRole( 'button', { name: 'Ask AI' } ) ).toBeInTheDocument();
	} );
} );

describe( 'Assistant drawer', () => {
	it( 'opens with focus in the input and closes on Escape returning focus to the toggle', async () => {
		stubConfig( { assistant_enabled: true, assistant_starters: [ 'How do I deploy?' ] } );
		vi.stubGlobal( 'fetch', mockFetch() );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		const toggle = screen.getByRole( 'button', { name: 'Ask AI' } );
		toggle.focus();
		fireEvent.click( toggle );

		expect( screen.getByRole( 'dialog', { name: 'Ask AI' } ) ).toBeInTheDocument();
		expect( screen.getByText( 'Try asking:' ) ).toBeInTheDocument();
		const input = screen.getByPlaceholderText( 'Ask a question about the docs…' );
		await waitFor( () => {
			expect( document.activeElement ).toBe( input );
		} );

		fireEvent.keyDown( document, { key: 'Escape' } );
		await waitFor( () => {
			expect( screen.queryByRole( 'dialog', { name: 'Ask AI' } ) ).toBeNull();
		} );
		expect( document.activeElement ).toBe( toggle );
	} );

	it( 'submits a starter question, links [n] citations, lists sources and posts feedback', async () => {
		stubConfig( {
			assistant_enabled: true,
			assistant_starters: [ 'How do I deploy?' ],
			analytics_enabled: true,
		} );
		const fetchMock = mockFetch();
		vi.stubGlobal( 'fetch', fetchMock );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Ask AI' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'How do I deploy?' } ) );

		const cite = await screen.findByRole( 'link', { name: '[1]' } );
		expect( cite.getAttribute( 'href' ) ).toBe( 'http://localhost/docs/deploy-guide' );
		expect( screen.getByText( 'Sources' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Deploying' } ).getAttribute( 'href' ) ).toBe(
			'http://localhost/docs/deploy-guide'
		);

		const calls = askCalls( fetchMock );
		expect( calls ).toHaveLength( 1 );
		expect( askBody( calls[ 0 ] ) ).toMatchObject( {
			question: 'How do I deploy?',
			history: [],
		} );
		expect( askBody( calls[ 0 ] ).page ).toBeUndefined();

		fireEvent.click( screen.getByRole( 'button', { name: 'Yes, this answer was helpful' } ) );
		await waitFor( () => {
			const feedback = fetchMock.mock.calls.find( ( call ) =>
				String( call[ 0 ] ).includes( '/assistant/feedback' )
			);
			expect( feedback ).toBeTruthy();
			expect( JSON.parse( String( ( feedback![ 1 ] as RequestInit ).body ) ) ).toEqual( {
				rating: 'up',
				slug: 'deploy-guide',
			} );
		} );
		expect( screen.getByText( 'Thanks for your feedback' ) ).toBeInTheDocument();
	} );

	it( 'sends page and selected-text context from the Ask about this page action', async () => {
		stubConfig( { assistant_enabled: true } );
		const fetchMock = mockFetch();
		vi.stubGlobal( 'fetch', fetchMock );
		vi.spyOn( window, 'getSelection' ).mockReturnValue( {
			toString: () => 'Selected sentence.',
		} as unknown as Selection );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Ask about this page' } ) );
		const dialog = screen.getByRole( 'dialog', { name: 'Ask AI' } );
		expect( dialog.textContent ).toContain( 'Using page context: Readme' );
		expect( dialog.textContent ).toContain( 'Including the selected text.' );

		const input = screen.getByPlaceholderText( 'Ask a question about the docs…' );
		fireEvent.change( input, { target: { value: 'What is this?' } } );
		fireEvent.keyDown( input, { key: 'Enter' } );

		expect( await screen.findByRole( 'link', { name: '[1]' } ) ).toBeInTheDocument();
		const calls = askCalls( fetchMock );
		expect( calls ).toHaveLength( 1 );
		expect( askBody( calls[ 0 ] ) ).toMatchObject( {
			question: 'What is this?',
			page: 'readme',
			selection: 'Selected sentence.',
		} );
	} );

	it( 'renders support routing on refusals and escapes HTML in answers', async () => {
		stubConfig( { assistant_enabled: true, analytics_enabled: false, feedback_enabled: false } );
		const responder: Responder = () =>
			jsonResponse( {
				answer: '<img src=x onerror=alert(1)>',
				citations: [],
				no_answer: true,
				support: { email: 'help@example.org', url: 'https://example.org/support' },
			} );
		vi.stubGlobal( 'fetch', mockFetch( responder ) );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Ask AI' } ) );
		const input = screen.getByPlaceholderText( 'Ask a question about the docs…' );
		fireEvent.change( input, { target: { value: 'Something unknown' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send' } ) );

		await waitFor( () => {
			expect( screen.getByText( 'Need more help?' ) ).toBeInTheDocument();
		} );
		const log = screen.getByRole( 'log' );
		expect( log.querySelector( 'img' ) ).toBeNull();
		expect( log.textContent ).toContain( '<img src=x onerror=alert(1)>' );
		expect(
			screen.getByRole( 'link', { name: 'Contact support' } ).getAttribute( 'href' )
		).toBe( 'https://example.org/support' );
		expect(
			screen.getByRole( 'link', { name: 'help@example.org' } ).getAttribute( 'href' )
		).toBe( 'mailto:help@example.org' );
		expect( screen.queryByRole( 'button', { name: 'Yes, this answer was helpful' } ) ).toBeNull();
	} );

	it( 'shows the visitor-friendly rate-limit message on HTTP 429', async () => {
		stubConfig( { assistant_enabled: true } );
		const responder: Responder = () =>
			jsonResponse( { code: 'assistant_rate_limited', message: 'Slow down' }, 429 );
		vi.stubGlobal( 'fetch', mockFetch( responder ) );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Ask AI' } ) );
		const input = screen.getByPlaceholderText( 'Ask a question about the docs…' );
		fireEvent.change( input, { target: { value: 'How do I deploy?' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send' } ) );

		const alert = await screen.findByRole( 'alert' );
		expect( alert.textContent ).toBe(
			'Too many questions right now. Please wait a moment and try again.'
		);
	} );

	it( 'sends prior turns as history on follow-up questions', async () => {
		stubConfig( { assistant_enabled: true } );
		const fetchMock = mockFetch();
		vi.stubGlobal( 'fetch', fetchMock );

		render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Hello' ) ).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Ask AI' } ) );
		const input = screen.getByPlaceholderText( 'Ask a question about the docs…' );
		fireEvent.change( input, { target: { value: 'First question' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send' } ) );
		await screen.findByRole( 'link', { name: '[1]' } );

		fireEvent.change( input, { target: { value: 'Second question' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send' } ) );
		await waitFor( () => {
			expect( askCalls( fetchMock ) ).toHaveLength( 2 );
		} );

		const second = askBody( askCalls( fetchMock )[ 1 ] );
		expect( second.question ).toBe( 'Second question' );
		expect( second.history ).toEqual( [
			{ role: 'user', content: 'First question' },
			{ role: 'assistant', content: 'Run the deploy command [1].' },
		] );
	} );
} );

describe( 'Assistant inline mount', () => {
	it( 'renders the standalone inline panel without a close button or starters when disabled', () => {
		stubConfig( { assistant_enabled: true, assistant_starters: [ 'Starter one' ] } );
		render( <AssistantStandalone showStarters={ false } /> );
		expect( screen.getByRole( 'region', { name: 'Ask AI' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Close assistant' } ) ).toBeNull();
		expect( screen.queryByText( 'Try asking:' ) ).toBeNull();
	} );
} );
