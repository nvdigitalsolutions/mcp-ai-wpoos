// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 226 §1.4 — the shared story vocabulary.
 *
 * The design's page types (home archive, `/latest`, section, category, search)
 * must share ONE set of presentational components, not each roll its own
 * markup: a shared component is what keeps the header/grid/card/meta/pagination
 * identical across routes. These tests pin the components exist in the
 * template, are wired into the routes, and that their classes have a CSS rule
 * (the class-coverage gate would otherwise report them inert).
 */

import { existsSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import path from 'node:path';

import { describe, expect, it } from 'vitest';

const TEMPLATE = path.join( import.meta.dirname, '..', 'templates', 'blog', 'src' );
const component = ( name: string ) => path.join( TEMPLATE, 'components', `${ name }.astro` );
const page = ( name: string ) => path.join( TEMPLATE, 'pages', name );

describe( 'story components — the shared design vocabulary', () => {
	it( 'exists for every §1.4 component', () => {
		for ( const name of [
			'StoryMeta',
			'StoryCard',
			'StoryGrid',
			'PageHeader',
			'PageToolbar',
			'Pagination',
			'CoverStory',
			'WireBand',
			'SectionFeed',
			'LegalPage',
			'EdibleDosageCalculator',
			'Contributors',
			'ShopLanding',
			'NewsPage',
		] ) {
			expect( existsSync( component( name ) ), `${ name }.astro missing` ).toBe( true );
		}
	} );

	it( 'wires StoryGrid into the posts index and the section landing', async () => {
		const posts = await readFile( page( 'posts/index.astro' ), 'utf8' );
		expect( posts ).toContain( 'StoryGrid' );
		const section = await readFile( path.join( TEMPLATE, 'pages', 'section', '[section].astro' ), 'utf8' );
		expect( section ).toContain( 'StoryGrid' );
		expect( section ).toContain( 'PageHeader' );
	} );

	it( 'ships the new route pages (§1.3)', () => {
		for ( const route of [
			'news.astro',
			'shop/[...parts].astro',
			'tools/edible-dosage-calculator.astro',
			'contributors/index.astro',
			'category/[...slug].astro',
		] ) {
			expect( existsSync( page( route ) ), `${ route } missing` ).toBe( true );
		}
	} );

	it( 'styles every vocabulary class in global.css (no inert classes)', async () => {
		const css = await readFile( path.join( TEMPLATE, 'styles', 'global.css' ), 'utf8' );
		for ( const selector of [
			'.story-grid',
			'.story-grid__heading',
			'.story-card',
			'.tiny-meta',
			'.page-header',
			'.page-toolbar',
			'.pagination',
			'.cover.cover-wire',
			'.cover__read',
			'.live-section',
			'.live-section__header',
			'.feed-island',
			'.section-feed',
			'.legal-page',
			'.contributors',
			'.shop-landing',
			'.news-page',
			'.tool-calculator',
		] ) {
			expect( css, `global.css lacks ${ selector }` ).toContain( selector );
		}
	} );

	it( 'links post cards through postPath (the flat shape is honored)', async () => {
		const card = await readFile( component( 'StoryCard' ), 'utf8' );
		expect( card ).toContain( 'postPath' );
		expect( card ).toContain( 'resolvePostRouteShape' );
	} );

	it( 'gives the grid its own h2 so card h3s never skip under the page h1', async () => {
		// StoryCard titles are h3. Without an h2 between the page's h1 and the
		// grid, the outline skips (h1→h3). StoryGrid emits an h2; a caller that
		// already renders its own h2 passes `heading={true}`.
		const grid = await readFile( component( 'StoryGrid' ), 'utf8' );
		expect( grid ).toContain( '<h2' );
		expect( grid ).toContain( 'heading' );
		const home = await readFile( path.join( TEMPLATE, 'components', 'home', 'NuglWireHome.astro' ), 'utf8' );
		expect( home ).toContain( 'heading={true}' );
		const section = await readFile( path.join( TEMPLATE, 'pages', 'section', '[section].astro' ), 'utf8' );
		expect( section ).toContain( 'heading={true}' );
	} );

	it( 'wires the designed home (Proposal 226 §1.2) behind the manifest switch', async () => {
		const index = await readFile( page( 'index.astro' ), 'utf8' );
		expect( index ).toContain( 'NuglWireHome' );
		expect( index ).toContain( 'nugl-wire' );
		expect( index ).toContain( 'manifest' );
		const home = await readFile( path.join( TEMPLATE, 'components', 'home', 'NuglWireHome.astro' ), 'utf8' );
		expect( home ).toContain( 'CoverStory' );
		expect( home ).toContain( 'WireBand' );
		expect( home ).toContain( 'StoryGrid' );
	} );

	it( 'styles the designed home archive band', async () => {
		const css = await readFile( path.join( TEMPLATE, 'styles', 'global.css' ), 'utf8' );
		for ( const selector of [ '.home-archive', '.home-archive__title' ] ) {
			expect( css, `global.css lacks ${ selector }` ).toContain( selector );
		}
	} );
} );
