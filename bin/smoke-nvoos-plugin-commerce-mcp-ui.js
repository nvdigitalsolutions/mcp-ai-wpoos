#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Live smoke + wp.org screenshot capture for the Proposal 232 commerce + MCP
 * features across the four standalone NV oOS plugins.
 *
 * Run against a throwaway WordPress stack where the four plugins are active
 * (see bin/run-plugin-activation-smoke.sh / the smoke stack in the wporg
 * submission skill). It verifies, per plugin's settings screen:
 *
 *   1. the "Get NV oOS Complete" upsell button is rendered;
 *   2. js.stripe.com is NOT loaded before the user clicks (privacy posture);
 *   3. clicking the button injects the Stripe.js script + opens the modal;
 *   4. the mcp_enabled toggle (where present) is rendered.
 *
 * It also writes the new wp.org listing screenshots for the added UI
 * (upsell card + MCP toggle) into each plugin's .wordpress-org assets.
 *
 * Usage:
 *   BASE_URL=http://localhost:8099 ADMIN_USER=admin ADMIN_PASS=admin \
 *     node bin/smoke-nvoos-plugin-commerce-mcp-ui.js
 *
 * Env: CAPTURE=0 to skip screenshot writes (smoke only).
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );

const BASE_URL = process.env.BASE_URL || 'http://localhost:8099';
const ADMIN_USER = process.env.ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.ADMIN_PASS || 'admin';
const ROOT = path.join( __dirname, '..' );
const CAPTURE = '0' !== process.env.CAPTURE;

// Per-plugin: settings page URL + asset dir + screenshot name + viewport.
const PLUGINS = [
	{
		slug: 'nvoos-design-system',
		page: '/wp-admin/options-general.php?page=nvoos-nds-settings',
		button: '.nvoos-design-system-buy-complete',
		overlay: '.nvoos-nds-modal-overlay',
		mcp: 'input[name="nvoos_nds_mcp_enabled"]',
		assetDir: path.join( ROOT, 'addons/nvoos-design-system/.wordpress-org' ),
		shot: 'screenshot-7.png',
		viewport: { width: 1440, height: 1080 },
	},
	{
		slug: 'nvoos-media-studio',
		page: '/wp-admin/options-general.php?page=nvoos-media-studio',
		button: '.nvoos-media-studio-buy-complete',
		overlay: '.nvoos-media-studio-modal-overlay',
		mcp: null,
		assetDir: path.join( ROOT, 'addons/media-studio/.wordpress-org/assets' ),
		shot: 'screenshot-6.png',
		viewport: { width: 1680, height: 1260 },
	},
	{
		slug: 'nvoos-forge-bridge',
		page: '/wp-admin/options-general.php?page=nvoos-forge-bridge',
		button: '.nvoos-forge-bridge-buy-complete',
		overlay: '.nvoos-forge-bridge-modal-overlay',
		mcp: null,
		assetDir: path.join( ROOT, 'plugins/nvoos-forge-bridge/.wordpress-org/assets' ),
		shot: 'screenshot-5.png',
		viewport: { width: 1440, height: 1080 },
	},
	{
		slug: 'nvoos-content-graph',
		page: '/wp-admin/admin.php?page=nvoos-content-graph&tab=general',
		button: null, // CG already shipped its commerce UI (proposal 232 tests its MCP setting only).
		overlay: null,
		mcp: 'input[name="nvoos_content_graph_settings[mcp_enabled]"]',
		assetDir: path.join( ROOT, 'plugins/nvoos-content-graph/.wordpress-org/assets' ),
		shot: 'screenshot-10.png',
		viewport: { width: 1280, height: 830 },
	},
];

const results = [];

async function main() {
	const playwright = require( 'playwright' );
	const browser = await playwright.chromium.launch( { headless: true } );

	for ( const plugin of PLUGINS ) {
		const context = await browser.newContext( {
			viewport: plugin.viewport,
			deviceScaleFactor: 1,
		} );
		const page = await context.newPage();
		page.setDefaultTimeout( 120000 );
		page.setDefaultNavigationTimeout( 120000 );

		const row = { slug: plugin.slug, checks: {}, capture: null };

		try {
			// Login.
			await page.goto( `${ BASE_URL }/wp-login.php`, { waitUntil: 'domcontentloaded' } );
			await page.fill( '#user_login', ADMIN_USER );
			await page.fill( '#user_pass', ADMIN_PASS );
			await Promise.all( [
				page.waitForURL( /wp-admin/ ),
				page.click( '#wp-submit' ),
			] );

			// Open the plugin's settings screen.
			await page.goto( BASE_URL + plugin.page, { waitUntil: 'load' } );
			await page.waitForTimeout( 800 );

			// Capture the settings screen (upsell card + MCP toggle).
			// If the plugin has the upsell button, make sure it is in the
			// frame — on long settings pages it sits at the bottom.
			if ( CAPTURE && fs.existsSync( plugin.assetDir ) ) {
				if ( plugin.button ) {
					await page.locator( plugin.button ).first().scrollIntoViewIfNeeded().catch( () => {} );
					await page.waitForTimeout( 300 );
				}
				const out = path.join( plugin.assetDir, plugin.shot );
				await page.screenshot( { path: out, fullPage: false } );
				row.capture = `${ plugin.shot } (${ plugin.viewport.width }x${ plugin.viewport.height })`;
			}

			// 1. Upsell button present?
			if ( plugin.button ) {
				row.checks.upsell_button = await page.locator( plugin.button ).count() > 0;

				// 2. Stripe.js NOT loaded before click.
				row.checks.stripe_pre_click = await page.evaluate( () =>
					Array.from( document.querySelectorAll( 'script[src*="js.stripe.com"]' ) ).length === 0
				);

				// 3. Click → modal opens + Stripe.js injected.
				await page.click( plugin.button );
				await page.waitForTimeout( 1500 );
				row.checks.modal_open = await page.locator( plugin.overlay ).count() > 0;
				row.checks.stripe_post_click = await page.evaluate( () =>
					Array.from( document.querySelectorAll( 'script[src*="js.stripe.com"]' ) ).length > 0
				);
			}

			// 4. MCP toggle (where present).
			if ( plugin.mcp ) {
				row.checks.mcp_toggle = await page.locator( plugin.mcp ).count() > 0;
			}
		} catch ( err ) {
			row.error = String( err && err.message ? err.message : err );
		}

		results.push( row );
		await context.close();
	}

	await browser.close();

	// Report.
	let failed = false;
	for ( const r of results ) {
		const checks = Object.entries( r.checks );
		const bad = checks.filter( ( [ , v ] ) => ! v ).map( ( [ k ] ) => k );
		if ( bad.length || r.error ) {
			failed = true;
		}
		console.log( `\n${ r.slug }` );
		for ( const [ k, v ] of checks ) {
			console.log( `  ${ v ? 'PASS' : 'FAIL' }  ${ k }` );
		}
		if ( r.error ) {
			console.log( `  ERROR ${ r.error }` );
		}
		if ( r.capture ) {
			console.log( `  capture: ${ r.capture }` );
		}
	}

	console.log( `\n${ failed ? 'SMOKE FAILED' : 'SMOKE PASSED' }` );
	process.exit( failed ? 1 : 0 );
}

main().catch( ( err ) => {
	console.error( err );
	process.exit( 1 );
} );
