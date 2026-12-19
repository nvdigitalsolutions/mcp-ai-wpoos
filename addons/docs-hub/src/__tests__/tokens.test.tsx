// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Design-token bridge (P0-09): verified NDS variables map into `--dh-*`
 * with the plugin palette as fallbacks, dark mode keeps its explicit
 * palette, and `theme_source="plugin"` opts out of NDS entirely.
 */

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor, cleanup } from '@testing-library/react';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import App from '../App';

const HERE = path.dirname( fileURLToPath( import.meta.url ) );
const CSS = fs.readFileSync( path.resolve( HERE, '../styles/main.css' ), 'utf8' );

describe( 'NDS token bridge (stylesheet contract)', () => {
	it( 'maps verified NDS tokens into --dh-* with local fallbacks', () => {
		[
			'--dh-accent-primary: var(--nds-color-accent, #2563eb)',
			'--dh-accent-primary-hover: var(--nds-color-accent-hover, #1d4ed8)',
			'--dh-text-link: var(--nds-color-accent, #2563eb)',
			'--dh-text-link-hover: var(--nds-color-accent-hover, #1d4ed8)',
			'--dh-border-default: var(--nds-color-border, #e5e7eb)',
			'--dh-bg-primary: var(--nds-color-surface, #ffffff)',
			'--dh-bg-secondary: var(--nds-color-surface-hover, #f8f9fa)',
			'--dh-text-primary: var(--nds-color-text-primary, #1a1a2e)',
			'--dh-spacing-sm: var(--nds-space-sm, 0.5rem)',
			'--dh-spacing-md: var(--nds-space-md, 1rem)',
			'--dh-transition-speed: var(--nds-transition-fast, 150ms)',
		].forEach( ( mapping ) => {
			expect( CSS ).toContain( mapping );
		} );
		expect( CSS ).toMatch( /--dh-font-sans:\s*var\(--nds-font-family,/ );
	} );

	it( 'keeps the dark palette explicit and free of NDS light mappings', () => {
		const darkBlock = /\.nvoos-docs-hub-root\[data-theme="dark"\][\s\S]*?\n\}/.exec( CSS );
		expect( darkBlock ).not.toBeNull();
		const dark = darkBlock?.[ 0 ] ?? '';
		expect( dark ).not.toContain( 'var(--nds-' );
		expect( dark ).toContain( '--dh-bg-primary: #0f172a' );
		expect( dark ).toContain( '--dh-text-primary: #e2e8f0' );
		expect( dark ).toContain( '--dh-border-default: #334155' );
	} );

	it( 'theme_source="plugin" forces the plugin palette with literal values', () => {
		const pluginBlock = /\.nvoos-docs-hub-root\[data-theme-source="plugin"\]\s*\{[^}]*\}/.exec(
			CSS
		);
		expect( pluginBlock ).not.toBeNull();
		const plugin = pluginBlock?.[ 0 ] ?? '';
		expect( plugin ).not.toContain( 'var(--nds-' );
		expect( plugin ).toContain( '--dh-accent-primary: #2563eb' );
		expect( plugin ).toContain( '--dh-bg-primary: #ffffff' );
	} );

	it( 'defines and uses the focus ring token', () => {
		expect( CSS ).toContain( '--dh-focus-ring:' );
		expect( CSS ).toContain( 'box-shadow: 0 0 0 3px var(--dh-focus-ring)' );
		expect( CSS ).toMatch( /a:focus-visible[\s\S]*outline: 2px solid var\(--dh-accent-primary\)/ );
	} );
} );

describe( 'theme source and dark theme rendering', () => {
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
					return new Response(
						JSON.stringify( {
							version: '0.6.0',
							built_at: 1,
							cache_version: 'tokens-1',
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
						} ),
						{ status: 200, headers: { 'Content-Type': 'application/json' } }
					);
				}
				return new Response(
					JSON.stringify( {
						slug: 'home',
						title: 'Home',
						content: '# Home\n\nTokens body.\n',
						toc: [],
						prev: null,
						next: null,
						source: 'base',
						plugin_name: 'NV oOS',
						tags: [],
						description: '',
						last_modified: 0,
						relative_path: 'docs/home.md',
					} ),
					{ status: 200, headers: { 'Content-Type': 'application/json' } }
				);
			} )
		);
	} );

	afterEach( () => {
		cleanup();
		vi.unstubAllGlobals();
		vi.restoreAllMocks();
	} );

	it( 'emits data-theme-source and respects an explicit dark theme', async () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
			nonce: '',
			config: { home: 'home', theme: 'dark', theme_source: 'nds', layout: 'auto' },
		} );
		const { container } = render( <App /> );
		await waitFor( () => {
			expect( screen.getByText( 'Tokens body.' ) ).toBeInTheDocument();
		} );
		const root = container.querySelector<HTMLElement>( '.nvoos-docs-hub-root' );
		expect( root ).toHaveAttribute( 'data-theme', 'dark' );
		expect( root ).toHaveAttribute( 'data-theme-source', 'nds' );
	} );
} );
