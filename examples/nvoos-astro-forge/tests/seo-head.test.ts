// SPDX-License-Identifier: MIT
/**
 * @fileoverview The generated head contract (Base.astro).
 *
 * These are template-source assertions: the scaffold ships this file verbatim,
 * so a regression here is a regression in every forged site. They exist because
 * three head bugs shipped silently — a relative canonical, an article rendered
 * as `og:type=website`, and no article time signals.
 */

import { readFileSync } from 'node:fs';

import { describe, expect, it } from 'vitest';

const base = readFileSync(
	new URL( '../templates/blog/src/layouts/Base.astro', import.meta.url ),
	'utf8'
);

describe( 'Base.astro — head contract', () => {
	it( 'resolves a path-shaped canonical against the site', () => {
		expect( base ).toContain( 'new URL( canonical, Astro.site ?? Astro.url.origin ).href' );
	} );

	it( 'lets an explicit ogType win over the source facts', () => {
		expect( base ).toContain( 'ogType: ogTypeProp' );
		expect( base ).toContain( "const ogType = ogTypeProp ?? meta.ogType ?? 'website';" );
	} );

	it( 'emits the article time and section signals', () => {
		expect( base ).toContain( 'property="article:published_time"' );
		expect( base ).toContain( 'property="article:modified_time"' );
		expect( base ).toContain( 'property="article:section"' );
	} );
} );
