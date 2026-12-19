// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview App-shell layout (P0-08): data-layout/theme-source attributes, inline CSS
 * variables, mobile drawer class, optional Focus mode, and the CSS contract
 * for the locked/bounded/auto shell.
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import App from '../App';

const MANIFEST = {
	version: '0.6.0',
	built_at: 1,
	cache_version: 'layout-1',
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

beforeEach( () => {
	sessionStorage.clear();
	window.location.hash = '';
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
} );

async function renderApp( config: Record<string, unknown> = {} ) {
	vi.stubGlobal( 'NVOOS_DOCS_HUB', {
		apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
		nonce: '',
		config: { home: 'home', ...config },
	} );
	const utils = render( <App /> );
	await waitFor( () => {
		expect( screen.getByText( 'Body paragraph.' ) ).toBeInTheDocument();
	} );
	const root = utils.container.querySelector<HTMLElement>( '.nvoos-docs-hub-root' );
	if ( ! root ) {
		throw new Error( 'Root element not found' );
	}
	return { ...utils, root };
}

describe( 'app-shell layout modes', () => {
	it( 'defaults to the locked layout and auto token source', async () => {
		const { root } = await renderApp();
		expect( root ).toHaveAttribute( 'data-layout', 'locked' );
		expect( root ).toHaveAttribute( 'data-theme-source', 'auto' );
	} );

	it( 'applies bounded layout, height, top offset and theme source from config', async () => {
		const { root } = await renderApp( {
			layout: 'bounded',
			layout_height: '640px',
			top_offset: '64px',
			theme_source: 'plugin',
		} );
		expect( root ).toHaveAttribute( 'data-layout', 'bounded' );
		expect( root ).toHaveAttribute( 'data-theme-source', 'plugin' );
		expect( root.style.getPropertyValue( '--dh-bounded-height' ) ).toBe( '640px' );
		expect( root.style.getPropertyValue( '--dh-top-offset' ) ).toBe( '64px' );
	} );

	it( 'supports the legacy auto layout', async () => {
		const { root } = await renderApp( { layout: 'auto' } );
		expect( root ).toHaveAttribute( 'data-layout', 'auto' );
	} );

	it( 'rejects invalid layout, theme source and CSS length values', async () => {
		const { root } = await renderApp( {
			layout: 'fullpage',
			theme_source: 'bogus',
			layout_height: '100; color: red',
			top_offset: 'calc(100%)',
		} );
		expect( root ).toHaveAttribute( 'data-layout', 'locked' );
		expect( root ).toHaveAttribute( 'data-theme-source', 'auto' );
		expect( root.style.getPropertyValue( '--dh-bounded-height' ) ).toBe( '' );
		expect( root.style.getPropertyValue( '--dh-top-offset' ) ).toBe( '' );
	} );

	it( 'toggles dh-mobile-nav-open on the root while the mobile drawer is open', async () => {
		const { root } = await renderApp();
		expect( root ).not.toHaveClass( 'dh-mobile-nav-open' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Open navigation' } ) );
		expect( root ).toHaveClass( 'dh-mobile-nav-open' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Close navigation' } ) );
		expect( root ).not.toHaveClass( 'dh-mobile-nav-open' );
	} );
} );

describe( 'focus mode (fullscreen attribute)', () => {
	it( 'is hidden unless fullscreen is enabled', async () => {
		await renderApp();
		expect( screen.queryByRole( 'button', { name: /focus mode/i } ) ).toBeNull();
	} );

	it( 'toggles the dialog overlay and closes on Escape', async () => {
		const { root } = await renderApp( { fullscreen: 'true' } );

		const enter = screen.getByRole( 'button', { name: 'Enter focus mode' } );
		fireEvent.click( enter );

		expect( root ).toHaveClass( 'dh-focus-mode' );
		expect( root ).toHaveAttribute( 'role', 'dialog' );
		expect( root ).toHaveAttribute( 'aria-modal', 'true' );
		expect( screen.getByRole( 'button', { name: 'Exit focus mode' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);

		fireEvent.keyDown( document, { key: 'Escape' } );

		await waitFor( () => {
			expect( root ).not.toHaveClass( 'dh-focus-mode' );
		} );
		expect( root ).toHaveAttribute( 'role', 'application' );
	} );
} );

describe( 'app-shell CSS contract', () => {
	const HERE = path.dirname( fileURLToPath( import.meta.url ) );
	const CSS = fs.readFileSync( path.resolve( HERE, '../styles/main.css' ), 'utf8' );

	it( 'locks the viewport shell and keeps scrolling inside the panes', () => {
		expect( CSS ).toMatch( /\[data-layout="locked"\]\s*\{[^}]*height:\s*var\(--dh-app-height\)/s );
		expect( CSS ).toMatch( /\[data-layout="locked"\]\s*\{[^}]*overflow:\s*hidden/s );
		expect( CSS ).toContain( '@supports ( height: 100dvh )' );
		expect( CSS ).toContain( '--wp-admin--admin-bar--height' );
		expect( CSS ).toMatch( /\.dh-main-area\s*\{[^}]*overscroll-behavior:\s*contain/s );
		expect( CSS ).toContain( '--dh-bounded-height' );
	} );

	it( 'scopes legacy sticky behaviour to the auto layout', () => {
		expect( CSS ).toMatch(
			/\[data-layout="auto"\]\s*\.dh-header-area\s*\{[^}]*position:\s*sticky/s
		);
		expect( CSS ).toMatch(
			/\[data-layout="auto"\]\s*\.dh-sidebar-area[^{]*\{[^}]*position:\s*sticky/s
		);
		expect( CSS ).toMatch( /\[data-layout="auto"\]\s*\.dh-layout\s*\{[^}]*min-height:\s*80vh/s );
	} );

	it( 'handles mobile drawer, search dropdown and print resets', () => {
		expect( CSS ).toContain( 'env(safe-area-inset-bottom)' );
		expect( CSS ).toContain( 'min(60dvh, 360px)' );
		expect( CSS ).toContain( '.dh-mobile-nav-open' );
		expect( CSS ).toMatch( /@media print\s*\{[\s\S]*overflow:\s*visible !important/ );
	} );
} );
