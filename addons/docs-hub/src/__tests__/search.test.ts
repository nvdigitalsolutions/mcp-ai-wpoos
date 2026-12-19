// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview FlexSearch adapter tests — enriched metadata (description, tags, keywords).
 */

import { describe, it, expect, afterEach } from 'vitest';
import { indexManifest, localSearch, resetIndex } from '../search/flexsearch-adapter';
import type { ManifestEntry } from '../api/manifest-client';

const ENTRIES: ManifestEntry[] = [
	{
		slug:         'alpha',
		title:        'Alpha Guide',
		source:       'base',
		plugin_name:  'Core',
		order:        1,
		description:  'How to frobnicate widgets safely.',
		tags:         [ 'billing' ],
		keywords:     [ 'invoice' ],
		excerpt:      'Alpha guide body text.',
		boost:        1,
	},
	{
		slug:         'beta',
		title:        'Beta Reference',
		source:       'addons',
		plugin_name:  'Addon',
		order:        2,
		description:  'Reference tables for the widget API.',
		tags:         [ 'developers' ],
		keywords:     [ 'schema' ],
		excerpt:      'Beta reference body text.',
		boost:        1,
	},
];

afterEach( () => {
	resetIndex();
} );

describe( 'flexsearch adapter (enriched metadata)', () => {
	it( 'matches on description text and exposes description/excerpt', async () => {
		await indexManifest( ENTRIES );
		const results = await localSearch( 'frobnicate' );

		expect( results.length ).toBeGreaterThan( 0 );
		expect( results[ 0 ].slug ).toBe( 'alpha' );
		expect( results[ 0 ].description ).toContain( 'frobnicate' );
		expect( results[ 0 ].excerpt.length ).toBeGreaterThan( 0 );
	} );

	it( 'matches on tags', async () => {
		await indexManifest( ENTRIES );
		const results = await localSearch( 'billing' );

		expect( results.map( ( r ) => r.slug ) ).toContain( 'alpha' );
	} );

	it( 'matches on keywords', async () => {
		await indexManifest( ENTRIES );
		const results = await localSearch( 'invoice' );

		expect( results.map( ( r ) => r.slug ) ).toContain( 'alpha' );
	} );

	it( 'matches on title', async () => {
		await indexManifest( ENTRIES );
		const results = await localSearch( 'Beta Reference' );

		expect( results.map( ( r ) => r.slug ) ).toContain( 'beta' );
	} );
} );
