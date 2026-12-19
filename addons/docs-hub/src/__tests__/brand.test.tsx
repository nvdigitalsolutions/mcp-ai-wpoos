// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Brand identity (0.17.0): header brand link (logo + wordmark,
 * light/dark logo, fallback), branded footer, and the expanded NDS token
 * bridge in the stylesheet contract.
 */

import { describe, it, expect, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { BrandLink, BrandFooter, getBrand, isSafeUrl } from '../components/Brand';

const HERE = path.dirname( fileURLToPath( import.meta.url ) );
const CSS = fs.readFileSync( path.resolve( HERE, '../styles/main.css' ), 'utf8' );

describe( 'BrandLink', () => {
	afterEach( () => {
		cleanup();
		delete ( window as { NVOOS_DOCS_HUB?: unknown } ).NVOOS_DOCS_HUB;
	} );

	it( 'renders the configured logo and wordmark with an accessible link name', () => {
		window.NVOOS_DOCS_HUB = {
			apiUrl: '',
			nonce: '',
			config: {
				brand: {
					name: 'Acme Docs',
					logo_url: 'https://cdn.example.test/logo.svg',
					logo_dark_url: 'https://cdn.example.test/logo-dark.svg',
				},
			},
		} as never;

		render( <BrandLink href="#/" /> );

		const link = screen.getByRole( 'link', { name: 'Acme Docs' } );
		expect( link ).toHaveAttribute( 'href', '#/' );

		const light = link.querySelector< HTMLImageElement >( '.dh-header-brand-logo--light' );
		const dark = link.querySelector< HTMLImageElement >( '.dh-header-brand-logo--dark' );
		expect( light ).not.toBeNull();
		expect( light?.getAttribute( 'src' ) ).toBe( 'https://cdn.example.test/logo.svg' );
		expect( light?.getAttribute( 'alt' ) ).toBe( '' );
		expect( dark?.getAttribute( 'src' ) ).toBe( 'https://cdn.example.test/logo-dark.svg' );
		expect( screen.getByText( 'Acme Docs' ) ).toBeInTheDocument();
	} );

	it( 'falls back to the built-in "Docs" label when no brand is configured', () => {
		render( <BrandLink href="#/" /> );
		expect( screen.getByText( 'Docs' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link' ) ).toHaveAttribute( 'aria-label', 'Documentation home' );
	} );

	it( 'reads a nested brand object from the config', () => {
		window.NVOOS_DOCS_HUB = {
			apiUrl: '',
			nonce: '',
			config: { brand: { name: 'X', tagline: 'Y' } },
		} as never;
		expect( getBrand() ).toEqual( { name: 'X', tagline: 'Y' } );
	} );

	it( 'rejects unsafe logo URLs', () => {
		expect( isSafeUrl( 'javascript:alert(1)' ) ).toBe( false );
		expect( isSafeUrl( 'data:image/png;base64,AAAA' ) ).toBe( false );
		expect( isSafeUrl( '/wp-content/uploads/logo.png' ) ).toBe( true );
		expect( isSafeUrl( 'https://cdn.example.test/logo.png' ) ).toBe( true );
	} );
} );

describe( 'BrandFooter', () => {
	afterEach( () => {
		cleanup();
		delete ( window as { NVOOS_DOCS_HUB?: unknown } ).NVOOS_DOCS_HUB;
	} );

	it( 'renders nothing when neither name nor tagline is configured', () => {
		const { container } = render( <BrandFooter /> );
		expect( container.querySelector( '.dh-brand-footer' ) ).toBeNull();
	} );

	it( 'renders the name and tagline when configured', () => {
		window.NVOOS_DOCS_HUB = {
			apiUrl: '',
			nonce: '',
			config: { brand: { name: 'Acme', tagline: 'All the docs' } },
		} as never;
		render( <BrandFooter /> );
		expect( screen.getByText( 'Acme' ) ).toBeInTheDocument();
		expect( screen.getByText( 'All the docs' ) ).toBeInTheDocument();
	} );
} );

describe( 'Expanded NDS token bridge (stylesheet contract)', () => {
	beforeEach( () => {
		expect( CSS ).toContain( '--dh-accent-brand' );
	} );

	it( 'maps the expanded semantic tokens to NDS with literal fallbacks', () => {
		[
			'--dh-text-secondary: var(--nds-color-text-secondary, #374151)',
			'--dh-success: var(--nds-color-success, #16a34a)',
			'--dh-warning: var(--nds-color-warning, #d97706)',
			'--dh-spacing-lg: var(--nds-space-lg, 1.5rem)',
			'--dh-spacing-xl: var(--nds-space-xl, 2rem)',
			'--dh-font-size-sm: var(--nds-font-size-sm, 0.875rem)',
			'--dh-font-size-base: var(--nds-font-size-base, 1rem)',
			'--dh-line-height: var(--nds-line-height, 1.7)',
			'--dh-border-radius: var(--nds-radius-md, 6px)',
			'--dh-transition-normal: var(--nds-transition-normal, 250ms)',
			'--dh-focus-ring: var(--nds-color-focus-ring, rgba(37, 99, 235, 0.2))',
		].forEach( ( mapping ) => {
			expect( CSS ).toContain( mapping );
		} );
	} );

	it( 'provides a high-contrast block and brand chrome classes', () => {
		expect( CSS ).toContain( '@media (prefers-contrast: more)' );
		expect( CSS ).toContain( '.dh-header-brand-link' );
		expect( CSS ).toContain( '.dh-header-brand-logo--dark' );
		expect( CSS ).toContain( '.dh-brand-footer' );
	} );
} );
