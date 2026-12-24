#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Capture wp.org screenshots for the 1.1.0 "continuous lens" features of the
 * standalone nvoos-content-graph plugin.
 *
 * Targets a clean WordPress install (e.g. a throwaway capture stack) where the
 * plugin is active and a graph has been built. Captures:
 *
 *   screenshot-7.png — Lens mode (full-bleed stage, admin chrome hidden, lens pill)
 *   screenshot-8.png — View presets + basis chips (Explore view, Community basis)
 *   screenshot-9.png — Cluster level-of-detail / auto-pilot tour in action
 *
 * Outputs:
 *   plugins/nvoos-content-graph/.wordpress-org/assets/screenshot-{7..9}.png
 *
 * Usage:
 *   BASE_URL=http://localhost:8098 ADMIN_USER=admin ADMIN_PASS=admin \
 *     node bin/capture-nvoos-content-graph-lens-screenshots.js
 */

const fs = require( 'fs' );
const path = require( 'path' );

const BASE_URL = process.env.BASE_URL || 'http://localhost:8098';
const ADMIN_USER = process.env.ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.ADMIN_PASS || 'admin';
const OUT_DIR = path.join( __dirname, '..', 'plugins', 'nvoos-content-graph', '.wordpress-org', 'assets' );

async function main() {
	const playwright = require( 'playwright' );
	const browser = await playwright.chromium.launch( { headless: true } );
	const context = await browser.newContext( {
		viewport: { width: 1440, height: 1080 },
		deviceScaleFactor: 1,
	} );
	const page = await context.newPage();

	page.setDefaultTimeout( 120000 );
	page.setDefaultNavigationTimeout( 120000 );

	try {
		// ── Login ────────────────────────────────────────────────
		console.log( 'Logging in...' );
		await page.goto( `${ BASE_URL }/wp-login.php`, { waitUntil: 'domcontentloaded' } );
		await page.fill( '#user_login', ADMIN_USER );
		await page.fill( '#user_pass', ADMIN_PASS );
		await Promise.all( [
			page.waitForURL( /wp-admin/ ),
			page.click( '#wp-submit' ),
		] );
		console.log( 'Logged in.' );

		// ── Open the explorer and let the layout settle ──────────
		await page.goto( `${ BASE_URL }/wp-admin/admin.php?page=nvoos-content-graph`, { waitUntil: 'load' } );
		await page.waitForSelector( '#nvoos-content-graph-explorer canvas', { timeout: 90000 } );
		await page.waitForTimeout( 6000 );

		// ── 7. Lens mode ─────────────────────────────────────────
		// Toggle the continuous lens (F / the Lens button). The admin chrome
		// hides and a floating Fit/Exit pill appears.
		console.log( 'Capturing screenshot-7.png (Lens mode)...' );
		await page.click( '#nvoos-content-graph-lens-btn' );
		await page.waitForTimeout( 2500 );
		await page.screenshot( { path: path.join( OUT_DIR, 'screenshot-7.png' ) } );

		// Exit lens via the floating pill's Exit button (the toolbar toggle is
		// hidden while lens is active).
		const lensExit = page.locator( '#nvoos-content-graph-lens-pill [data-lens-action="exit"]' );
		if ( await lensExit.count() ) {
			await lensExit.click();
		}
		await page.waitForTimeout( 1500 );

		console.log( 'Capturing screenshot-8.png (View preset + basis chip)...' );
		const viewSelect = page.locator( '#nvoos-content-graph-view-select' );
		const optionCount = await viewSelect.locator( 'option' ).count();
		if ( optionCount > 1 ) {
			await viewSelect.selectOption( { index: 1 } );
			await page.waitForTimeout( 2500 );
		}
		const communityChip = page.locator( '.nvoos-cg-basis-chip[data-basis="community"]' );
		if ( await communityChip.count() ) {
			await communityChip.click();
			await page.waitForTimeout( 2000 );
		}
		await page.locator( '.nvoos-content-graph-explorer-wrap' ).screenshot( {
			path: path.join( OUT_DIR, 'screenshot-8.png' ),
		} );

		// ── 9. Auto-pilot tour (focused node + neighbourhood) ────
		// The tour must be enabled in settings (visual_tour_enabled) and honors
		// prefers-reduced-motion. It focuses the top-degree nodes in turn and
		// the sidebar follows. Clip to the explorer so the focus reads clearly.
		console.log( 'Capturing screenshot-9.png (Auto-pilot tour)...' );
		const typeChip = page.locator( '.nvoos-cg-basis-chip[data-basis="type"]' );
		if ( await typeChip.count() ) {
			await typeChip.click();
			await page.waitForTimeout( 1200 );
		}
		const tourBtn = page.locator( '#nvoos-content-graph-tour-btn' );
		if ( await tourBtn.count() ) {
			await tourBtn.click();
			await page.waitForTimeout( 4500 );
		}
		await page.locator( '.nvoos-content-graph-explorer-wrap' ).screenshot( {
			path: path.join( OUT_DIR, 'screenshot-9.png' ),
		} );
		if ( await tourBtn.count() ) {
			await tourBtn.click(); // stop the tour
		}

		console.log( '\nNew screenshots captured:' );
		for ( let i = 7; i <= 9; i++ ) {
			const file = path.join( OUT_DIR, `screenshot-${ i }.png` );
			if ( fs.existsSync( file ) ) {
				console.log( `  ${ file } (${ ( fs.statSync( file ).size / 1024 ).toFixed( 1 ) } KB)` );
			}
		}
	} catch ( err ) {
		console.error( 'CAPTURE FAILED:', err.message );
		process.exitCode = 1;
	} finally {
		await browser.close();
	}
}

fs.mkdirSync( OUT_DIR, { recursive: true } );
main();
