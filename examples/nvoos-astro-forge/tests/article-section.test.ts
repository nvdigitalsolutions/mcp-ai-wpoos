// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.27 — the designed article's section derivation.
 *
 * The design's article header shows a section name (`Wellness / NUGL original`,
 * breadcrumb `Wellness`). The source's WordPress categories are free-form slugs
 * (`medical`, `cannabis-industry`, `policy-legalization`) while the manifest
 * declares the sections the site publishes. The profile declares aliases per
 * section; a post resolves to the first section (in its own category order)
 * that claims one of its categories, and the fallback is title-cased words
 * (`cannabis-industry` → "Cannabis Industry") rather than the raw hyphenated
 * slug.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import {
	resolveArticleSection,
	articleCategoryLinks,
	sectionClaimsCategory,
	titleCaseSlug,
	type ArticleSectionEntry,
} from '../templates/blog/src/lib/article-section.ts';

const SECTIONS: ArticleSectionEntry[] = [
	{ slug: 'business', category: 'business', title: 'Business', categories: [ 'business', 'cannabis-industry', 'policy-legalization', 'press-release' ] },
	{ slug: 'wellness', category: 'wellness', title: 'Wellness', categories: [ 'wellness', 'medical', 'cbd', 'science' ] },
	{ slug: 'culture', category: 'culture', title: 'Culture', categories: [ 'culture', 'entertainment', 'events' ] },
	{ slug: 'grow', category: 'grow', title: 'Grow' },
	{ slug: 'recipes', category: 'cooking', title: 'Recipes' },
];

describe( 'designed article — section derivation (Proposal 229 §8.27)', () => {
	it( 'matches a section by an alias, in the post\'s own category order', () => {
		// The real post: categories `cannabis-industry, featured, legalization,
		// medical, policy-legalization` → the design says "Wellness".
		const resolved = resolveArticleSection( [ 'cannabis-industry', 'featured', 'legalization', 'medical', 'policy-legalization' ], SECTIONS );
		// `cannabis-industry` is the first term and maps to business; but if the
		// post's primary term is `medical` it resolves to wellness.
		expect( resolved.slug ).toBe( 'business' );
		expect( resolved.title ).toBe( 'Business' );
		expect( resolved.href ).toBe( '/section/business/' );

		const wellnessFirst = resolveArticleSection( [ 'medical', 'cannabis-industry', 'policy-legalization' ], SECTIONS );
		expect( wellnessFirst.slug ).toBe( 'wellness' );
		expect( wellnessFirst.href ).toBe( '/section/wellness/' );
	} );

	it( 'matches the primary category (no alias needed)', () => {
		const resolved = resolveArticleSection( [ 'cooking' ], SECTIONS );
		expect( resolved.slug ).toBe( 'recipes' );
		expect( resolved.title ).toBe( 'Recipes' );
	} );

	it( 'falls back to a title-cased first category when no section claims the post', () => {
		const resolved = resolveArticleSection( [ 'vaping', 'legalization' ], SECTIONS );
		expect( resolved.slug ).toBeNull();
		expect( resolved.title ).toBe( 'Vaping' );
		expect( resolved.href ).toBe( '/latest/' );

		const hyphen = resolveArticleSection( [ 'cannabis-industry', 'legalization' ], [] );
		expect( hyphen.title ).toBe( 'Cannabis Industry' );
		expect( hyphen.href ).toBe( '/latest/' );
	} );

	it( 'empty categories fall back to "Story"', () => {
		const resolved = resolveArticleSection( [], SECTIONS );
		expect( resolved.title ).toBe( 'Story' );
		expect( resolved.slug ).toBeNull();
	} );

	it( 'titleCaseSlug splits hyphen/underscore words and capitalises each', () => {
		expect( titleCaseSlug( 'cannabis-industry' ) ).toBe( 'Cannabis Industry' );
		expect( titleCaseSlug( 'pmg_digital_magazine' ) ).toBe( 'Pmg Digital Magazine' );
		expect( titleCaseSlug( 'wellness' ) ).toBe( 'Wellness' );
		expect( titleCaseSlug( '' ) ).toBe( '' );
	} );

	it( 'sectionClaimsCategory checks the primary category and the aliases', () => {
		expect( sectionClaimsCategory( SECTIONS[ 1 ], 'medical' ) ).toBe( true );
		expect( sectionClaimsCategory( SECTIONS[ 1 ], 'vaping' ) ).toBe( false );
		expect( sectionClaimsCategory( SECTIONS[ 3 ], 'grow' ) ).toBe( true );
	} );

	it( 'category links point a mapped category at the section and others at /category/', () => {
		const links = articleCategoryLinks( [ 'medical', 'legalization' ], SECTIONS );
		expect( links[ 0 ] ).toEqual( { name: 'Medical', href: '/section/wellness/' } );
		expect( links[ 1 ] ).toEqual( { name: 'Legalization', href: '/category/legalization/' } );
	} );
} );

describe( 'designed article — section aliases in the profile + scaffold (Proposal 229 §8.27)', () => {
	it( 'the nugl profile declares category aliases on every section', async () => {
		const profile = JSON.parse( await readFile( path.join( import.meta.dirname, '..', 'sites', 'nugl.json' ), 'utf8' ) ) as {
			sections: Array<{ slug: string; category: string; categories?: string[] }>;
		};
		for ( const section of profile.sections ) {
			expect( Array.isArray( section.categories ), `${ section.slug } missing categories` ).toBe( true );
			expect( section.categories!.length, `${ section.slug } has an empty alias list` ).toBeGreaterThan( 0 );
			// The primary category is always included so `category` stays authoritative.
			expect( section.categories! ).toContain( section.category );
		}
		// Spot-check the mappings the design assigns server-side.
		const wellness = profile.sections.find( ( s ) => s.slug === 'wellness' )!;
		expect( wellness.categories ).toEqual( expect.arrayContaining( [ 'medical', 'cbd', 'science' ] ) );
		const business = profile.sections.find( ( s ) => s.slug === 'business' )!;
		expect( business.categories ).toEqual( expect.arrayContaining( [ 'cannabis-industry', 'press-release', 'policy-legalization' ] ) );
	} );

	it( 'the scaffold carries section alias lists into the manifest', async () => {
		const scaffold = await readFile( path.join( import.meta.dirname, '..', 'lib', 'scaffold.ts' ), 'utf8' );
		expect( scaffold ).toContain( 'section.categories.map( String )' );
	} );

	it( 'NuglArticle uses the shared resolver and category-link helper', async () => {
		const cmp = await readFile( path.join( import.meta.dirname, '..', 'templates', 'blog', 'src', 'components', 'NuglArticle.astro' ), 'utf8' );
		expect( cmp ).toContain( "from '../lib/article-section.ts'" );
		expect( cmp ).toContain( 'resolveArticleSection( categories, sections )' );
		expect( cmp ).toContain( 'articleCategoryLinks( categories, sections )' );
		expect( cmp ).not.toContain( "sectionMatch?.title ?? ( categories[ 0 ] ? String( categories[ 0 ] ).replace" );
	} );
} );
