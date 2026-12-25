// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.22 — the remaining chrome parity follow-ups.
 *
 * The class-set diff between the rendered design (nugl.com) and the forged
 * page named a set of design elements the template did not carry yet:
 *
 *   - the newsletter band under the archive index (`/latest/`);
 *   - the recipes "Check the dose →" link (`dose-link`) on recipe cards and on
 *     the article page, pointing at the edible dosage calculator;
 *   - the advertise page (`advertise-layout` / `format-grid` / `format-card` /
 *     `enquiry-panel` + the enquiry form).
 *
 * These are source-level contract assertions (the components only compile
 * inside a scaffolded project, like feeds-island.test.ts).
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';

const src = path.join( import.meta.dirname, '..', 'templates', 'blog', 'src' );

describe( 'parity follow-ups — archive newsletter, recipe dose link, advertise page', () => {
	it( 'the archive index renders the newsletter band under the grid', async () => {
		const latest = await readFile( path.join( src, 'pages', 'latest', '[...parts].astro' ), 'utf8' );
		// The design's archive page ends with the newsletter section (Nb()).
		expect( latest ).toContain( 'NewsletterBand' );
		expect( latest ).toContain( '<NewsletterBand' );
		expect( latest ).toContain( 'wire' );
	} );

	it( 'recipe cards and recipe articles carry the dose link to the calculator', async () => {
		const island = await readFile( path.join( src, 'components', 'FeedIsland.astro' ), 'utf8' );
		const detail = await readFile( path.join( src, 'components', 'PostDetail.astro' ), 'utf8' );
		// The design appends `<a class="dose-link" …>Check the dose →</a>` only to
		// recipes (the section feed's `art` flag; the article page's section).
		expect( island ).toContain( 'dose-link' );
		expect( island ).toContain( 'Check the dose' );
		expect( detail ).toContain( 'dose-link' );
		expect( detail ).toContain( 'Check the dose' );
		expect( island + detail ).toContain( '/tools/edible-dosage-calculator' );

		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		expect( css ).toContain( '.dose-link' );
	} );

	it( 'the advertise page carries the design layout, format cards and enquiry panel', async () => {
		const page = await readFile( path.join( src, 'components', 'AdvertisePage.astro' ), 'utf8' );
		for ( const cls of [ 'advertise-layout', 'format-grid', 'format-card', 'enquiry-panel', 'dialog-callout' ] ) {
			expect( page ).toContain( cls );
		}
		// The enquiry form is honeypot-guarded with a privacy acknowledgement.
		expect( page ).toContain( 'enquiry-form' );
		expect( page ).toContain( 'privacy_ack' );
		expect( page ).toContain( 'hp-field' );

		// PageDetail selects the designed component by slug (like LegalPage).
		const detail = await readFile( path.join( src, 'components', 'PageDetail.astro' ), 'utf8' );
		expect( detail ).toContain( 'AdvertisePage' );
		expect( detail ).toContain( 'DESIGNED_SLUGS' );

		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		for ( const cls of [ '.advertise-layout', '.format-grid', '.format-card', '.enquiry-panel', '.enquiry-form' ] ) {
			expect( css ).toContain( cls );
		}
	} );

	it( 'feed cards carry the design news-card alias and the has-img/is-text state', async () => {
		const card = await readFile( path.join( src, 'components', 'FeedCard.astro' ), 'utf8' );
		const island = await readFile( path.join( src, 'components', 'FeedIsland.astro' ), 'utf8' );
		expect( card ).toContain( 'news-card' );
		expect( card ).toContain( 'has-img' );
		expect( card ).toContain( 'is-text' );
		expect( island ).toContain( 'news-card' );
		expect( island ).toContain( 'has-img' );
	} );

	it( 'the archive index toolbar carries the design sort select', async () => {
		const toolbar = await readFile( path.join( src, 'components', 'PageToolbar.astro' ), 'utf8' );
		expect( toolbar ).toContain( 'data-archive-sort' );
		expect( toolbar ).toContain( 'select-wrap' );
		expect( toolbar ).toContain( 'Newest first' );
		expect( toolbar ).toContain( 'Oldest first' );

		const latest = await readFile( path.join( src, 'pages', 'latest', '[...parts].astro' ), 'utf8' );
		expect( latest ).toContain( 'sort' );

		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		expect( css ).toContain( '.select-wrap' );
	} );

	it( 'the designed article template carries the design reading page', async () => {
		const article = await readFile( path.join( src, 'components', 'NuglArticle.astro' ), 'utf8' );
		for ( const cls of [
			'article-page',
			'reading-progress',
			'breadcrumbs',
			'article-header',
			'article-byline',
			'article-author',
			'article-hero',
			'article-reading',
			'article-body',
			'article-content',
			'article-source',
			'article-aside',
			'more-stories',
		] ) {
			expect( article ).toContain( cls );
		}
		expect( article ).toContain( 'data-testid="article-title"' );
		expect( article ).toContain( 'Keep exploring.' );
		expect( article ).toContain( 'dose-link' );

		// PostDetail renders the designed template on the designed layout only.
		const detail = await readFile( path.join( src, 'components', 'PostDetail.astro' ), 'utf8' );
		expect( detail ).toContain( 'NuglArticle' );
		expect( detail ).toContain( "nugl-wire" );

		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		for ( const cls of [ '.article-reading', '.article-aside', '.article-hero', '.more-stories', '.reading-progress' ] ) {
			expect( css ).toContain( cls );
		}
	} );

	it( 'the recipes section page carries the calc-promo dosage calculator', async () => {
		const promo = await readFile( path.join( src, 'components', 'CalcPromo.astro' ), 'utf8' );
		for ( const cls of [
			'calc-promo',
			'calc-promo-head',
			'calc-compact',
			'calc-form',
			'calc-field',
			'calc-result',
			'calc-band',
			'calc-stats',
			'calc-footer',
		] ) {
			expect( promo ).toContain( cls );
		}
		expect( promo ).toContain( 'data-testid="dosage-promo"' );
		expect( promo ).toContain( 'Edible dosage calculator' );
		expect( promo ).toContain( '/tools/edible-dosage-calculator' );
		// The design's defaults + the dose band labels.
		expect( promo ).toContain( 'Low' );
		expect( promo ).toContain( 'Moderate' );
		expect( promo ).toContain( 'Very strong' );

		// SectionWirePage renders it only on the recipes section.
		const swp = await readFile( path.join( src, 'components', 'SectionWirePage.astro' ), 'utf8' );
		expect( swp ).toContain( 'CalcPromo' );
		expect( swp ).toContain( "sectionSlug === 'recipes'" );

		const css = await readFile( path.join( src, 'styles', 'global.css' ), 'utf8' );
		for ( const cls of [ '.calc-promo', '.calc-compact', '.calc-band.band-low', '.calc-footer' ] ) {
			expect( css ).toContain( cls );
		}
	} );
} );
