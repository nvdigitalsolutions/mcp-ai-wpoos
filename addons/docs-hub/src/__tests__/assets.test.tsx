// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview docs-hub — content-relative asset resolution tests (0.12.0).
 *
 * Covers the pure `resolveLocalAssetSrc` helper and the ContentArea image
 * override that rewrites relative Markdown image paths to the public asset
 * route (`{asset_base_url}/{relative_path}`) on local pages.
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import ContentArea, { resolveLocalAssetSrc } from '../components/ContentArea';

const BASE = 'http://example.org/docs/_assets';

afterEach( () => {
	vi.unstubAllGlobals();
} );

describe( 'resolveLocalAssetSrc', () => {
	it( 'resolves relative image paths against the page directory', () => {
		expect( resolveLocalAssetSrc( 'diagram.png', 'guides/setup.md', BASE ) ).toBe(
			`${ BASE }/guides/diagram.png`
		);
		expect( resolveLocalAssetSrc( './images/a.png', 'guides/setup.md', BASE ) ).toBe(
			`${ BASE }/guides/images/a.png`
		);
		expect( resolveLocalAssetSrc( '../assets/a.png', 'guides/setup.md', BASE ) ).toBe(
			`${ BASE }/assets/a.png`
		);
		expect( resolveLocalAssetSrc( 'assets/a.png', 'readme.md', BASE ) ).toBe(
			`${ BASE }/assets/a.png`
		);
	} );

	it( 'preserves query strings on relative sources', () => {
		expect( resolveLocalAssetSrc( 'diagram.png?v=2', 'guides/setup.md', BASE ) ).toBe(
			`${ BASE }/guides/diagram.png?v=2`
		);
	} );

	it( 'leaves absolute, root-relative, anchor and non-image sources untouched', () => {
		expect( resolveLocalAssetSrc( 'https://cdn.example.com/a.png', 'guides/setup.md', BASE ) ).toBe(
			'https://cdn.example.com/a.png'
		);
		expect( resolveLocalAssetSrc( '//cdn.example.com/a.png', 'guides/setup.md', BASE ) ).toBe(
			'//cdn.example.com/a.png'
		);
		expect( resolveLocalAssetSrc( '/wp-content/uploads/a.png', 'guides/setup.md', BASE ) ).toBe(
			'/wp-content/uploads/a.png'
		);
		expect( resolveLocalAssetSrc( '#section', 'guides/setup.md', BASE ) ).toBe( '#section' );
		expect( resolveLocalAssetSrc( 'spec.pdf', 'guides/setup.md', BASE ) ).toBe( 'spec.pdf' );
	} );

	it( 'returns the source unchanged when no asset base URL is configured', () => {
		expect( resolveLocalAssetSrc( 'diagram.png', 'guides/setup.md', '' ) ).toBe( 'diagram.png' );
	} );
} );

describe( 'ContentArea local image rendering', () => {
	it( 'rewrites relative image sources to the asset route and lazy-loads', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			apiUrl: 'http://example.org/wp-json/nvoos-docs/v1',
			nonce: '',
			config: { asset_base_url: BASE },
			strings: {},
		} );

		const { container } = render(
			<MemoryRouter>
				<ContentArea content="![Diagram](diagram.png)" pagePath="guides/setup.md" />
			</MemoryRouter>
		);

		const img = container.querySelector( 'article.dh-content img' );
		expect( img ).not.toBeNull();
		expect( img?.getAttribute( 'src' ) ).toBe( `${ BASE }/guides/diagram.png` );
		expect( img?.getAttribute( 'alt' ) ).toBe( 'Diagram' );
		expect( img?.getAttribute( 'loading' ) ).toBe( 'lazy' );
		expect( img?.getAttribute( 'decoding' ) ).toBe( 'async' );
	} );

	it( 'keeps absolute image sources unchanged on local pages', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			apiUrl: 'http://example.org/wp-json/nvoos-docs/v1',
			nonce: '',
			config: { asset_base_url: BASE },
			strings: {},
		} );

		const { container } = render(
			<MemoryRouter>
				<ContentArea content="![Abs](https://cdn.example.com/a.png)" pagePath="guides/setup.md" />
			</MemoryRouter>
		);

		const img = container.querySelector( 'article.dh-content img' );
		expect( img?.getAttribute( 'src' ) ).toBe( 'https://cdn.example.com/a.png' );
	} );
} );
