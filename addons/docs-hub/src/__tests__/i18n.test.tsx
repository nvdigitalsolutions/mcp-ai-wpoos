// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview UI i18n (P0-07): the `__()` / `format()` helpers, localized rendering via
 * the injected string map, and a guard that fails when new hardcoded UI text
 * slips into `src/**\/*.tsx`.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { __, format } from '../i18n';
import App from '../App';
import SearchBox from '../components/SearchBox';
import NotFound from '../routes/NotFound';

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
	vi.restoreAllMocks();
} );

describe( 'i18n helpers', () => {
	it( 'returns the English source when no string map is present', () => {
		expect( __( 'Loading documentation…' ) ).toBe( 'Loading documentation…' );
	} );

	it( 'prefers the top-level map, falls back to config.strings', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			config: { strings: { Docs: 'Documentation' } },
		} );
		expect( __( 'Docs' ) ).toBe( 'Documentation' );

		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			strings: { Docs: 'Docs!' },
			config: { strings: { Docs: 'Documentation' } },
		} );
		expect( __( 'Docs' ) ).toBe( 'Docs!' );
	} );

	it( 'ignores empty translations and unknown keys', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			strings: { Docs: '', Home: 'Accueil' },
		} );
		expect( __( 'Docs' ) ).toBe( 'Docs' );
		expect( __( 'Unknown' ) ).toBe( 'Unknown' );
		expect( __( 'Home' ) ).toBe( 'Accueil' );
	} );

	it( 'formats positional and sequential placeholders', () => {
		expect( format( 'Verification status: %s', 'Verified' ) ).toBe(
			'Verification status: Verified'
		);
		expect( format( '%d min read', 4 ) ).toBe( '4 min read' );
		expect( format( '%1$s of %2$s', 'a', 'b' ) ).toBe( 'a of b' );
		expect( format( '%s — Docs', 'Guide' ) ).toBe( 'Guide — Docs' );
	} );
} );

describe( 'localized rendering', () => {
	it( 'renders App shell strings from the injected map', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			apiUrl: 'http://example.test/wp-json/nvoos-docs/v1',
			nonce: '',
			config: { home: 'readme' },
			strings: {
				'Loading documentation…': 'Chargement de la documentation…',
				'Loading documentation': 'Chargement de la documentation',
				'Documentation browser': 'Navigateur de documentation',
			},
		} );
		// Keep the manifest request pending so the loading state stays visible.
		vi.stubGlobal( 'fetch', vi.fn( () => new Promise( () => {} ) ) );
		sessionStorage.clear();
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

		render( < App /> );

		expect( screen.getByText( 'Chargement de la documentation…' ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'application', { name: 'Navigateur de documentation' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'status', { name: 'Chargement de la documentation' } )
		).toBeInTheDocument();
	} );

	it( 'renders SearchBox placeholder and labels from the map', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			strings: {
				'Search docs…': 'Rechercher dans la documentation…',
				'Search documentation': 'Rechercher dans la documentation',
			},
		} );

		render(
			<MemoryRouter>
				<SearchBox />
			</MemoryRouter>
		);

		expect(
			screen.getByPlaceholderText( 'Rechercher dans la documentation…' )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'combobox', { name: 'Rechercher dans la documentation' } )
		).toBeInTheDocument();
	} );

	it( 'renders NotFound strings from the map', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			strings: {
				'Page Not Found': 'Page introuvable',
				'← Back to documentation home': '← Retour à l’accueil',
			},
		} );

		render(
			<MemoryRouter>
				<NotFound slug="missing" />
			</MemoryRouter>
		);

		expect( screen.getByRole( 'heading', { name: 'Page introuvable' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: '← Retour à l’accueil' } ) ).toBeInTheDocument();
	} );
} );

describe( 'hardcoded UI string guard', () => {
	const HERE = path.dirname( fileURLToPath( import.meta.url ) );
	const SRC = path.resolve( HERE, '..' );

	// Text that is technology, not prose: allowed as literal JSX text.
	const ALLOWED_TEXT = new Set<string>( [ 'docs/' ] );

	// User-facing attributes that must go through __() / format().
	const ATTR_LITERAL = /\b(aria-label|placeholder|title|alt)\s*=\s*(?:"([^"]*)"|'([^']*)')/g;
	const ATTR_EXPR_LITERAL = /\b(aria-label|placeholder|title|alt)\s*=\s*\{\s*['"`]/g;
	// JSX text node between tags, e.g. `<p>Some copy</p>`. Code punctuation is
	// excluded so TypeScript generics (`useState<Foo>`) never match.
	const JSX_TEXT = />([^<>{}()=;\[\]\n]*[A-Za-z]{3,}[^<>{}()=;\[\]\n]*)</g;
	// String literal rendered directly inside a JSX expression.
	const JSX_DIRECT_STRING = />\s*\{\s*(['"])([^'"\n]*[A-Za-z]{3,}[^'"\n]*)\1\s*\}/g;

	function collectTsx( dir: string ): string[] {
		const out: string[] = [];
		for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
			if ( entry.name === '__tests__' ) {
				continue;
			}
			const full = path.join( dir, entry.name );
			if ( entry.isDirectory() ) {
				out.push( ...collectTsx( full ) );
			} else if ( entry.name.endsWith( '.tsx' ) ) {
				out.push( full );
			}
		}
		return out;
	}

	function stripComments( source: string ): string {
		return source
			.replace( /\/\*[\s\S]*?\*\//g, '' )
			.replace( /(^|[^:])\/\/.*$/gm, '$1' );
	}

	it( 'finds no hardcoded English UI text in src/**/*.tsx', () => {
		const violations: string[] = [];

		for ( const file of collectTsx( SRC ) ) {
			const source = stripComments( fs.readFileSync( file, 'utf8' ) );
			const rel = path.relative( SRC, file ).replace( /\\/g, '/' );

			for ( const match of source.matchAll( ATTR_LITERAL ) ) {
				const value = ( match[ 2 ] ?? match[ 3 ] ?? '' ).trim();
				if ( /[A-Za-z]{3,}/.test( value ) ) {
					violations.push( `${ rel }: literal ${ match[ 1 ] }="${ value }"` );
				}
			}
			for ( const match of source.matchAll( ATTR_EXPR_LITERAL ) ) {
				violations.push( `${ rel }: ${ match[ 1 ] } uses a quoted literal expression` );
			}
			for ( const match of source.matchAll( JSX_TEXT ) ) {
				const text = match[ 1 ].trim();
				if ( ! text || ALLOWED_TEXT.has( text ) ) {
					continue;
				}
				violations.push( `${ rel }: JSX text "${ text }"` );
			}
			for ( const match of source.matchAll( JSX_DIRECT_STRING ) ) {
				violations.push( `${ rel }: JSX string literal "${ match[ 2 ] }"` );
			}
		}

		expect( violations ).toEqual( [] );
	} );
} );
