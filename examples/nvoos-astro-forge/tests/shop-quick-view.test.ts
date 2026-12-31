// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.44 — the Shopify product POPUP (quick view).
 *
 * The rail item opens a product dialog rebuilt to the source's `dr` shape: a
 * stage with prev/next + garment front/back, size/colour radiogroups,
 * add-to-cart and a buy-now permalink. These are SOURCE contract assertions
 * (the .astro compiles only inside a scaffolded project).
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname( fileURLToPath( import.meta.url ) );
const rail = path.join( here, '..', 'templates', 'blog', 'src', 'components', 'shop', 'ShopRail.astro' );
const css = path.join( here, '..', 'templates', 'blog', 'src', 'styles', 'global.css' );

describe( 'shop — the product quick-view popup (Proposal 229 §8.44)', () => {
	it( 'builds the source dialog shape: dialog-top + qv stage/info/sides/size/colour', async () => {
		const s = await readFile( rail, 'utf8' );
		expect( s ).toContain( 'quick-view-dialog' );
		expect( s ).toContain( 'class="dialog-top"' );
		expect( s ).toContain( 'class="qv"' );
		expect( s ).toContain( 'qv-stage' );
		expect( s ).toContain( 'qv-nav prev' );
		expect( s ).toContain( 'qv-nav next' );
		expect( s ).toContain( 'data-quick-view-sides' );
		expect( s ).toContain( 'data-quick-view-colors' );
		expect( s ).toContain( 'data-quick-view-sizes' );
		expect( s ).toContain( 'data-quick-view-add' );
		expect( s ).toContain( 'data-quick-view-buy' );
	} );

	it( 'carries the variant payload + wires the popup interactions', async () => {
		const s = await readFile( rail, 'utf8' );
		expect( s ).toContain( 'data-product-qv' );
		expect( s ).toContain( 'qvPayload' );
		expect( s ).toContain( 'data-product-vendor' );
		expect( s ).toContain( 'data-product-compare' );
		expect( s ).toContain( 'data-product-back' );
		// the interactions: prev/next, colour, size, add, bag
		expect( s ).toContain( 'data-quick-view-prev' );
		expect( s ).toContain( 'data-quick-view-color' );
		expect( s ).toContain( 'data-quick-view-size' );
		expect( s ).toContain( 'data-quick-view-bag' );
		expect( s ).toContain( 'cartBase' );
	} );

	it( 'ships the .quick-view-dialog / .qv* CSS', async () => {
		const c = await readFile( css, 'utf8' );
		expect( c ).toContain( '.quick-view-dialog' );
		expect( c ).toContain( '.qv-stage' );
		expect( c ).toContain( '.qv-size' );
		expect( c ).toContain( '.qv-add' );
		expect( c ).toContain( '.qv-buy' );
	} );
} );
