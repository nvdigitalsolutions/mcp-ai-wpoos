// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Sidebar folder tree: nested collapsible folders built from page slugs.
 */

import { describe, it, expect } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import Sidebar, { buildSidebarTree, prettifySegment } from '../components/Sidebar';
import type { Manifest, ManifestEntry } from '../api/manifest-client';

function entry( slug: string, title: string ): ManifestEntry {
	return { slug, title, source: 'remote', plugin_name: 'NV oOS Docs', order: 999 };
}

const manifest: Manifest = {
	version: '0.14.0',
	built_at: 0,
	cache_version: 'x',
	tree: [
		{
			plugin_name: 'NV oOS Docs',
			source: 'remote',
			pages: [
				entry( 'readme', 'Documentation Home' ),
				entry( 'getting-started/readme', 'Getting Started Overview' ),
				entry( 'features/ai-providers/gemini/overview', 'Gemini Overview' ),
				entry( 'features/tools/crawl4ai', 'Crawl4AI' ),
			],
		},
	],
	slug_map: {},
	total_pages: 4,
	broken_links: [],
};

describe( 'Sidebar folder tree', () => {
	it( 'prettifies slug segments', () => {
		expect( prettifySegment( 'getting-started' ) ).toBe( 'Getting Started' );
		expect( prettifySegment( 'ai-providers' ) ).toBe( 'AI Providers' );
		expect( prettifySegment( 'user-guides' ) ).toBe( 'User Guides' );
	} );

	it( 'builds nested folders and keeps root pages separate', () => {
		const tree = buildSidebarTree( manifest.tree[ 0 ].pages );
		expect( tree.rootPages.map( ( page ) => page.slug ) ).toEqual( [ 'readme' ] );
		expect( tree.folders.map( ( folder ) => folder.path ) ).toEqual( [ 'features', 'getting-started' ] );
		const features = tree.folders[ 0 ];
		const childPaths = features.children.map( ( node ) =>
			node.kind === 'folder' ? node.path : node.page.slug
		);
		expect( childPaths ).toEqual( [ 'features/ai-providers', 'features/tools' ] );
	} );

	it( 'keeps folders collapsed until toggled', () => {
		render(
			<MemoryRouter>
				<Sidebar manifest={ manifest } />
			</MemoryRouter>
		);

		expect( screen.getByRole( 'link', { name: 'Documentation Home' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Gemini Overview' } ) ).not.toBeInTheDocument();

		const features = screen.getByRole( 'button', { name: 'Features' } );
		expect( features ).toHaveAttribute( 'aria-expanded', 'false' );
		fireEvent.click( features );
		expect( features ).toHaveAttribute( 'aria-expanded', 'true' );

		fireEvent.click( screen.getByRole( 'button', { name: 'AI Providers' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Gemini' } ) );
		expect( screen.getByRole( 'link', { name: 'Gemini Overview' } ) ).toBeInTheDocument();
	} );

	it( 'auto-expands the active page ancestors', () => {
		render(
			<MemoryRouter initialEntries={ [ '/features/ai-providers/gemini/overview' ] }>
				<Routes>
					<Route path="*" element={ <Sidebar manifest={ manifest } /> } />
				</Routes>
			</MemoryRouter>
		);

		expect( screen.getByRole( 'button', { name: 'Features' } ) ).toHaveAttribute( 'aria-expanded', 'true' );
		expect( screen.getByRole( 'button', { name: 'AI Providers' } ) ).toHaveAttribute( 'aria-expanded', 'true' );
		const link = screen.getByRole( 'link', { name: 'Gemini Overview' } );
		expect( link ).toHaveAttribute( 'aria-current', 'page' );
		expect( screen.getByRole( 'button', { name: 'Getting Started' } ) ).toHaveAttribute(
			'aria-expanded',
			'false'
		);
	} );
} );
