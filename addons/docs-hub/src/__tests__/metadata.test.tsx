// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Page metadata (P0-05): PageMeta description/badge, ContentArea injection,
 * Sidebar sidebarTitle/icon.
 */

import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import PageMeta from '../components/PageMeta';
import ContentArea from '../components/ContentArea';
import Sidebar from '../components/Sidebar';
import type { Manifest } from '../api/manifest-client';

describe( 'PageMeta', () => {
	it( 'renders description and a verified badge with accessible label and tooltip', () => {
		render(
			<PageMeta
				description="A frontmatter summary."
				verification={ {
					status: 'verified',
					expiresAt: '2030-01-01',
					owner: 'docs-team',
				} }
				readingTime={ 3 }
			/>
		);

		expect( screen.getByText( 'A frontmatter summary.' ) ).toBeInTheDocument();
		const badge = screen.getByRole( 'status' );
		expect( badge ).toHaveAttribute( 'data-status', 'verified' );
		expect( badge ).toHaveAttribute( 'aria-label', 'Verification status: Verified' );
		expect( badge.getAttribute( 'title' ) ).toContain( 'docs-team' );
		expect( badge.getAttribute( 'title' ) ).toContain( '2030-01-01' );
		expect( screen.getByText( '3 min read' ) ).toBeInTheDocument();
	} );

	it( 'renders all verification states including not verified', () => {
		const { rerender } = render(
			<PageMeta verification={ { status: 'expired' } } />
		);
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Expired' );
		expect( screen.getByRole( 'status' ) ).toHaveAttribute( 'data-status', 'expired' );

		rerender( <PageMeta verification={ { status: 'outdated' } } /> );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Outdated' );

		rerender( <PageMeta verification={ { status: 'not_verified' } } /> );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Not verified' );
	} );

	it( 'renders nothing when there is no metadata', () => {
		const { container } = render( <PageMeta /> );
		expect( container.firstChild ).toBeNull();
	} );

	it( 'uses a localized string map when provided', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			strings: {
				Verified: 'Vérifié',
				'Verification status: %s': 'Statut de vérification : %s',
			},
		} );
		render( <PageMeta verification={ { status: 'verified' } } /> );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Vérifié' );
		expect( screen.getByRole( 'status' ) ).toHaveAttribute(
			'aria-label',
			'Statut de vérification : Vérifié'
		);
		vi.unstubAllGlobals();
	} );
} );

describe( 'ContentArea with page metadata', () => {
	it( 'injects the meta block immediately after the leading H1', () => {
		const { container } = render(
			<MemoryRouter>
				<ContentArea
					content="# Title\n\nBody text."
					meta={ <PageMeta description="Subtitle here." /> }
				/>
			</MemoryRouter>
		);

		const h1 = container.querySelector( 'h1' );
		expect( h1 ).not.toBeNull();
		expect( h1?.nextElementSibling?.className ).toContain( 'dh-page-meta' );
		expect( screen.getByText( 'Subtitle here.' ) ).toBeInTheDocument();
	} );

	it( 'renders the meta block before the article when content has no H1', () => {
		const { container } = render(
			<MemoryRouter>
				<ContentArea
					content="Body without a heading."
					meta={ <PageMeta description="Lead text." /> }
				/>
			</MemoryRouter>
		);

		const meta = container.querySelector( '.dh-page-meta' );
		const article = container.querySelector( 'article.dh-content' );
		expect( meta ).not.toBeNull();
		expect( article ).not.toBeNull();
		if ( ! meta || ! article ) {
			throw new Error( 'Expected meta and article nodes' );
		}
		expect( meta.compareDocumentPosition( article ) & Node.DOCUMENT_POSITION_FOLLOWING ).toBeTruthy();
	} );

	it( 'renders unchanged when no meta is supplied', () => {
		const { container } = render(
			<MemoryRouter>
				<ContentArea content="# Title\n\nBody." />
			</MemoryRouter>
		);
		expect( container.querySelector( '.dh-page-meta' ) ).toBeNull();
		expect( container.querySelector( 'article.dh-content' ) ).not.toBeNull();
	} );
} );

describe( 'Sidebar metadata', () => {
	const manifest: Manifest = {
		version:    '0.6.0',
		built_at:   0,
		cache_version: 'x',
		tree:       [
			{
				plugin_name: 'Core',
				source:      'base',
				pages:       [
					{
						slug: 'guide',
						title: 'Full Guide Title',
						source: 'base',
						plugin_name: 'Core',
						sidebarTitle: 'Guide',
						icon: '📘',
						order: 1,
					},
				],
			},
		],
		slug_map:    {},
		total_pages: 1,
		broken_links: [],
	};

	it( 'uses sidebarTitle and renders the icon', () => {
		render(
			<MemoryRouter>
				<Sidebar manifest={ manifest } />
			</MemoryRouter>
		);

		const link = screen.getByRole( 'link', { name: /Guide/ } );
		expect( link ).toHaveTextContent( 'Guide' );
		expect( link ).not.toHaveTextContent( 'Full Guide Title' );
		expect( link.querySelector( '.dh-sidebar-icon' ) ).toHaveTextContent( '📘' );
	} );

	it( 'falls back to title when sidebarTitle is absent', () => {
		const fallback: Manifest = {
			...manifest,
			tree: [
				{
					plugin_name: 'Core',
					source: 'base',
					pages: [ { slug: 'guide', title: 'Visible Title', source: 'base', plugin_name: 'Core', order: 1 } ],
				},
			],
		};
		render(
			<MemoryRouter>
				<Sidebar manifest={ fallback } />
			</MemoryRouter>
		);
		expect( screen.getByRole( 'link', { name: 'Visible Title' } ) ).toBeInTheDocument();
	} );
} );
