// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.25 — the tabbed edible-dosage calculator page.
 *
 * `/tools/edible-dosage-calculator` is the design's interactive tool: a
 * WAI-ARIA tablist (THC / dose guide / CBD), the design's math, field errors,
 * aria-live results, a print-label dialog and the footer. These source-level
 * contract assertions pin the page's structure and the design's constants.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';

const root = path.join( import.meta.dirname, '..' );
const src = path.join( root, 'templates', 'blog', 'src' );
const read = ( rel: string ) => readFile( path.join( src, rel ), 'utf8' );

describe( 'tabbed dosage calculator page (Proposal 229 §8.25)', () => {
	it( 'the page renders the DosageCalculatorPage (not the plain 3-field island)', async () => {
		const page = await read( 'pages/tools/edible-dosage-calculator.astro' );
		expect( page ).toContain( 'DosageCalculatorPage' );
		expect( page ).not.toContain( '<EdibleDosageCalculator' );
	} );

	it( 'the page is a WAI-ARIA tablist with three tabs and three tabpanels', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		expect( cmp ).toContain( 'role="tablist"' );
		expect( cmp ).toContain( 'role="tab"' );
		expect( cmp ).toContain( 'role="tabpanel"' );
		expect( cmp ).toContain( 'aria-controls' );
		expect( cmp ).toContain( 'aria-labelledby' );
		// roving tabindex + the design's three tabs
		expect( cmp ).toContain( 'tabindex' );
		expect( cmp ).toContain( 'Homemade THC edibles' );
		expect( cmp ).toContain( 'Starting dose guide' );
		expect( cmp ).toContain( 'CBD products' );
		// ←/→ + Home/End
		expect( cmp ).toContain( 'ArrowRight' );
		expect( cmp ).toContain( 'ArrowLeft' );
		expect( cmp ).toContain( 'Home' );
		expect( cmp ).toContain( 'End' );
	} );

	it( 'the THC panel carries the full design fields and a live result', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		for ( const id of [ 'calc-flower', 'calc-thc', 'calc-decarb', 'calc-infusion', 'calc-fat', 'calc-used', 'calc-servings', 'calc-target' ] ) {
			expect( cmp ).toContain( `id="${ id }"` );
		}
		expect( cmp ).toContain( 'aria-live="polite"' );
		expect( cmp ).toContain( 'aria-invalid' );
		expect( cmp ).toContain( 'aria-describedby' );
		expect( cmp ).toContain( 'data-testid="thc-band"' );
		expect( cmp ).toContain( 'data-testid="thc-cap-callout"' );
		expect( cmp ).toContain( 'data-testid="thc-total"' );
		expect( cmp ).toContain( 'data-testid="thc-servings-needed"' );
		// the design's defaults
		expect( cmp ).toContain( 'flower: 7' );
		expect( cmp ).toContain( 'thc: 18' );
		expect( cmp ).toContain( 'decarb: 88' );
		expect( cmp ).toContain( 'infusion: 70' );
		expect( cmp ).toContain( 'servings: 12' );
	} );

	it( 'the guide and CBD panels carry the design profiles, safety list and fields', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		for ( const k of [ 'never', 'occasional', 'regular', 'high' ] ) {
			expect( cmp ).toContain( `data-testid="dose-${ k }"` );
		}
		expect( cmp ).toContain( '1–2.5 mg THC' );
		expect( cmp ).toContain( 'Wait at least 2 hours' );
		expect( cmp ).toContain( 'calc-safety' );
		expect( cmp ).toContain( 'cbd-bottleMg' );
		expect( cmp ).toContain( 'cbd-bottleMl' );
		expect( cmp ).toContain( 'cbd-drops' );
		expect( cmp ).toContain( 'cbd-pieceMg' );
		expect( cmp ).toContain( 'cbd-target' );
		expect( cmp ).toContain( 'data-testid="cbd-for-target"' );
	} );

	it( 'the design math: fat-unit conversions, flower oz, dose bands, the 10mg cap', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		// toTbsp: butter 14.2 g, oil 13.6 g; cup 16 / tbsp 1 / tsp 1/3 / ml 1/14.787 / g 1/14.2
		expect( cmp ).toContain( 'butter: 14.2, oil: 13.6' );
		expect( cmp ).toContain( 'cup: 16, tbsp: 1, tsp: 1 / 3, ml: 1 / 14.787, g: 1 / 14.2' );
		expect( cmp ).toContain( 'g: 1, oz: 28.3495' );
		// band thresholds: ≤2.5 low, ≤10 moderate, ≤20 strong, else very
		expect( cmp ).toContain( 'v <= 2.5' );
		expect( cmp ).toContain( 'v <= 10' );
		expect( cmp ).toContain( 'v <= 20' );
		expect( cmp ).toContain( 'Very strong' );
		// limits
		expect( cmp ).toContain( 'flowerMax: 2000' );
		expect( cmp ).toContain( 'thcMax: 40' );
		// the 10mg cap callout
		expect( cmp ).toContain( 'cap a single serving at 10 mg THC' );
	} );

	it( 'the print-label dialog is a native dialog with name/date/four-per-page', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		expect( cmp ).toContain( '<dialog' );
		expect( cmp ).toContain( 'data-dose-label' );
		expect( cmp ).toContain( 'data-testid="label-name"' );
		expect( cmp ).toContain( 'data-testid="label-date"' );
		expect( cmp ).toContain( 'data-testid="label-four"' );
		expect( cmp ).toContain( 'data-testid="label-print"' );
		expect( cmp ).toContain( 'data-testid="label-print-area"' );
		expect( cmp ).toContain( 'Contains THC' );
	} );

	it( 'the design footer, from-note and persistence/deep-link are wired', async () => {
		const cmp = await read( 'components/DosageCalculatorPage.astro' );
		expect( cmp ).toContain( 'data-testid="calc-footer"' );
		expect( cmp ).toContain( 'data-testid="calc-from-note"' );
		expect( cmp ).toContain( 'nugl-dosage-thc-v1' );
		expect( cmp ).toContain( "sp.set( 'tab', 'thc' )" ); // the share link targets the thc tab
	} );

	it( 'global.css covers the calc-page / calc-tabs / calc-choice / dose-label classes', async () => {
		const css = await read( 'styles/global.css' );
		for ( const cls of [ '.calc-page', '.calc-tabs', '.calc-tab', '.calc-panel', '.calc-choices', '.calc-choice', '.calc-safety', '.calc-helper', '.calc-from', '.dose-label-dialog', '.dose-label-panel', '.dose-label-big', '.dose-label-warn' ] ) {
			expect( css, `global.css lacks ${ cls }` ).toContain( cls );
		}
		expect( css ).toContain( '@media print' );
	} );
} );
