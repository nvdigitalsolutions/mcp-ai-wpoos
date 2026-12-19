// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Connect AI menu (P1-08): header menu button, copy actions (clipboard +
 * fallback), llms.txt / Markdown links, keyboard contract and config gating.
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';
import App from '../App';

const MANIFEST = {
	version: '0.7.0',
	built_at: 1,
	cache_version: 'connect-1',
	total_pages: 1,
	broken_links: [],
	slug_map: {},
	tree: [
		{
			plugin_name: 'NV oOS',
			source: 'base',
			pages: [ { slug: 'home', title: 'Home', order: 1 } ],
		},
	],
};

const PAGE = {
	slug: 'home',
	title: 'Home',
	content: '# Home\n\nBody paragraph.\n',
	toc: [],
	prev: null,
	next: null,
	source: 'base',
	plugin_name: 'NV oOS',
	tags: [],
	description: '',
	last_modified: 0,
	relative_path: 'docs/home.md',
};

const AGENT_CONFIG = {
	enabled: true,
	mcp_enabled: true,
	llms_enabled: true,
	markdown_enabled: true,
	mcp_url: 'https://example.test/mcp',
	llms_url: 'https://example.test/llms.txt',
	markdown_base_url: 'https://example.test/docs',
};

let originalExecCommand: typeof document.execCommand | undefined;

beforeEach( () => {
	sessionStorage.clear();
	window.location.hash = '';
	originalExecCommand = document.execCommand;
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

	vi.stubGlobal(
		'fetch',
		vi.fn( async ( input: RequestInfo | URL ) => {
			const url = String( input );
			if ( url.includes( '/manifest' ) ) {
				return new Response( JSON.stringify( MANIFEST ), {
					status: 200,
					headers: { 'Content-Type': 'application/json' },
				} );
			}
			if ( url.includes( '/pages/home' ) ) {
				return new Response( JSON.stringify( PAGE ), {
					status: 200,
					headers: { 'Content-Type': 'application/json' },
				} );
			}
			return new Response( JSON.stringify( { code: 'not_found' } ), {
				status: 404,
				headers: { 'Content-Type': 'application/json' },
			} );
		} )
	);
} );

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
	if ( originalExecCommand ) {
		document.execCommand = originalExecCommand;
	}
} );

async function renderApp( config: Record< string, unknown > = {}, strings?: Record< string, string > ) {
	vi.stubGlobal( 'NVOOS_DOCS_HUB', {
		apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
		nonce: '',
		config: { home: 'home', ...config },
		strings,
	} );
	render( <App /> );
	await waitFor( () => {
		expect( screen.getByText( 'Body paragraph.' ) ).toBeInTheDocument();
	} );
}

describe( 'Connect AI menu', () => {
	it( 'is hidden when not configured or disabled', async () => {
		await renderApp();
		expect( screen.queryByRole( 'button', { name: 'Connect AI' } ) ).not.toBeInTheDocument();

		cleanup();
		await renderApp( { ...AGENT_CONFIG, enabled: false } );
		expect( screen.queryByRole( 'button', { name: 'Connect AI' } ) ).not.toBeInTheDocument();
	} );

	it( 'opens a menu with MCP, llms and Markdown entries', async () => {
		await renderApp( AGENT_CONFIG );

		const trigger = screen.getByRole( 'button', { name: 'Connect AI' } );
		expect( trigger ).toHaveAttribute( 'aria-haspopup', 'menu' );
		expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );

		fireEvent.click( trigger );
		expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );

		const menu = screen.getByRole( 'menu', { name: 'Connect AI' } );
		expect( menu ).toBeInTheDocument();
		expect( screen.getByRole( 'menuitem', { name: 'Copy MCP server URL' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'menuitem', { name: 'Copy install command' } ) ).toBeInTheDocument();

		const llms = screen.getByRole( 'menuitem', { name: 'View llms.txt' } );
		expect( llms ).toHaveAttribute( 'href', 'https://example.test/llms.txt' );
		expect( llms ).toHaveAttribute( 'rel', 'noopener noreferrer' );

		const md = screen.getByRole( 'menuitem', { name: 'View this page as Markdown' } );
		expect( md ).toHaveAttribute( 'href', 'https://example.test/docs/home.md' );
	} );

	it( 'copies the MCP URL and install command with clipboard feedback', async () => {
		const writeText = vi.fn().mockResolvedValue( undefined );
		Object.defineProperty( navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );

		await renderApp( AGENT_CONFIG );
		fireEvent.click( screen.getByRole( 'button', { name: 'Connect AI' } ) );

		fireEvent.click( screen.getByRole( 'menuitem', { name: 'Copy MCP server URL' } ) );
		await waitFor( () => {
			expect( writeText ).toHaveBeenCalledWith( 'https://example.test/mcp' );
		} );
		expect(
			await screen.findByRole( 'menuitem', { name: 'Copied!' } )
		).toBeInTheDocument();

		fireEvent.click( screen.getByRole( 'menuitem', { name: 'Copy install command' } ) );
		await waitFor( () => {
			expect( writeText ).toHaveBeenCalledWith(
				'claude mcp add --transport http nvoos-docs https://example.test/mcp'
			);
		} );
	} );

	it( 'falls back to execCommand when navigator.clipboard is unavailable', async () => {
		Object.defineProperty( navigator, 'clipboard', {
			value: undefined,
			configurable: true,
		} );
		const execCommand = vi.fn().mockReturnValue( true );
		document.execCommand = execCommand;

		await renderApp( AGENT_CONFIG );
		fireEvent.click( screen.getByRole( 'button', { name: 'Connect AI' } ) );
		fireEvent.click( screen.getByRole( 'menuitem', { name: 'Copy MCP server URL' } ) );

		await waitFor( () => {
			expect( execCommand ).toHaveBeenCalledWith( 'copy' );
		} );
	} );

	it( 'supports keyboard navigation, Escape and outside click', async () => {
		await renderApp( AGENT_CONFIG );
		const trigger = screen.getByRole( 'button', { name: 'Connect AI' } );

		fireEvent.keyDown( trigger, { key: 'ArrowDown' } );
		const menu = await screen.findByRole( 'menu' );
		const items = screen.getAllByRole( 'menuitem' );
		expect( document.activeElement ).toBe( items[ 0 ] );

		fireEvent.keyDown( menu, { key: 'ArrowDown' } );
		expect( document.activeElement ).toBe( items[ 1 ] );
		fireEvent.keyDown( menu, { key: 'End' } );
		expect( document.activeElement ).toBe( items[ items.length - 1 ] );
		fireEvent.keyDown( menu, { key: 'Home' } );
		expect( document.activeElement ).toBe( items[ 0 ] );
		fireEvent.keyDown( menu, { key: 'ArrowUp' } );
		expect( document.activeElement ).toBe( items[ items.length - 1 ] );

		fireEvent.keyDown( menu, { key: 'Escape' } );
		expect( screen.queryByRole( 'menu' ) ).not.toBeInTheDocument();
		expect( document.activeElement ).toBe( trigger );

		fireEvent.click( trigger );
		expect( screen.getByRole( 'menu' ) ).toBeInTheDocument();
		fireEvent.mouseDown( document.body );
		expect( screen.queryByRole( 'menu' ) ).not.toBeInTheDocument();
	} );

	it( 'hides disabled surfaces individually', async () => {
		await renderApp( {
			...AGENT_CONFIG,
			mcp_enabled: false,
			markdown_enabled: false,
		} );
		fireEvent.click( screen.getByRole( 'button', { name: 'Connect AI' } ) );
		expect( screen.queryByRole( 'menuitem', { name: 'Copy MCP server URL' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'menuitem', { name: 'Copy install command' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'menuitem', { name: 'View this page as Markdown' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'menuitem', { name: 'View llms.txt' } ) ).toBeInTheDocument();

		cleanup();
		await renderApp( { ...AGENT_CONFIG, llms_enabled: false } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Connect AI' } ) );
		expect( screen.queryByRole( 'menuitem', { name: 'View llms.txt' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'menuitem', { name: 'Copy MCP server URL' } ) ).toBeInTheDocument();
	} );

	it( 'localizes labels through the injected string map', async () => {
		await renderApp( AGENT_CONFIG, {
			'Connect AI': 'Connecter IA',
			'Copy MCP server URL': 'Copier l’URL MCP',
		} );
		const trigger = screen.getByRole( 'button', { name: 'Connecter IA' } );
		fireEvent.click( trigger );
		expect( screen.getByRole( 'menu', { name: 'Connecter IA' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'menuitem', { name: 'Copier l’URL MCP' } ) ).toBeInTheDocument();
	} );
} );
