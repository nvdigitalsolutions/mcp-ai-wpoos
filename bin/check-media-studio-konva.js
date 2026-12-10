#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Verify Media Studio's canvas mounts against WordPress's React.
 *
 * Loads a page rendering [nvoos_media_studio_app mode="canvas-studio"] in the
 * local QA stack, then asserts that:
 *   - WordPress's React, ReactDOM and JSX runtime globals are present;
 *   - the externalised bundle mounted (window.NVoosMediaStudio);
 *   - Konva produced at least one <canvas> inside the app root;
 *   - no page error or React/Konva console error was emitted.
 *
 * Usage:
 *   QA_PAGE_ID=35 node bin/check-media-studio-konva.js
 *
 * Env:
 *   QA_URL       site URL           (default: http://localhost:8000)
 *   QA_PAGE_ID   page id            (required)
 *   QA_USER      admin login        (default: admin)
 *   QA_PASS      admin password     (default: password)
 *   SHOT_PATH    screenshot path    (default: none)
 *
 * Exit 0 when the canvas mounts and no React/Konva error is observed.
 */

'use strict';

const { chromium } = require( 'playwright' );

const BASE = process.env.QA_URL || 'http://localhost:8000';
const PAGE_ID = process.env.QA_PAGE_ID || '';
const USER = process.env.QA_USER || 'admin';
const PASS = process.env.QA_PASS || 'password';
const SHOT = process.env.SHOT_PATH || '';
const PAGE_PATH = process.env.QA_PAGE_PATH || `/?page_id=${ PAGE_ID }`;

if ( ! PAGE_ID ) {
	console.error( 'QA_PAGE_ID is required.' );
	process.exit( 2 );
}

const REACT_ERROR = /invalid hook call|cannot read propert|react|konva|minified react error|hooks can only be called/i;

( async () => {
	const browser = await chromium.launch( { headless: true } );
	const context = await browser.newContext( { viewport: { width: 1440, height: 1000 } } );
	const page = await context.newPage();

	// The QA stack boots the full NV oOS plugin; pages routinely take 20–60 s.
	page.setDefaultTimeout( 240000 );
	page.setDefaultNavigationTimeout( 240000 );

	const consoleErrors = [];
	const pageErrors = [];

	page.on( 'console', ( message ) => {
		if ( message.type() === 'error' ) {
			consoleErrors.push( message.text() );
		}
	} );
	page.on( 'pageerror', ( error ) => pageErrors.push( String( error ) ) );

	try {
		await page.goto( `${ BASE }/wp-login.php`, { waitUntil: 'domcontentloaded' } );
		await page.fill( '#user_login', USER );
		await page.fill( '#user_pass', PASS );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded', timeout: 180000 } ),
			page.click( '#wp-submit' ),
		] );

		const loggedIn = ! page.url().includes( 'wp-login.php' );

		await page.goto( `${ BASE }${ PAGE_PATH }`, { waitUntil: 'domcontentloaded' } );

		await page.waitForSelector( '.nvoos-media-studio-root', { timeout: 120000 } );

		let canvasReady = false;
		try {
			await page.waitForFunction(
				() => {
					const root = document.querySelector( '.nvoos-media-studio-root' );
					return root && root.querySelectorAll( 'canvas' ).length > 0;
				},
				{ timeout: 120000 }
			);
			canvasReady = true;
		} catch ( error ) {
			canvasReady = false;
		}

		const report = await page.evaluate( () => {
			const root = document.querySelector( '.nvoos-media-studio-root' );
			const canvases = root ? root.querySelectorAll( 'canvas' ) : [];

			return {
				react: typeof window.React,
				reactVersion: window.React ? window.React.version : '',
				reactDom: typeof window.ReactDOM,
				jsxRuntime: typeof window.ReactJSXRuntime,
				wpElement: typeof window.wp !== 'undefined' && window.wp.element ? 'object' : 'missing',
				createRoot: window.wp && window.wp.element ? typeof window.wp.element.createRoot : 'missing',
				island: typeof window.NVoosMediaStudio,
				rootHtmlLength: root ? root.innerHTML.length : 0,
				canvasCount: canvases.length,
				konvaGlobal: typeof window.Konva,
			};
		} );

		const reactish = [ ...consoleErrors, ...pageErrors ].filter( ( line ) => REACT_ERROR.test( line ) );

		if ( SHOT ) {
			await page.screenshot( { path: SHOT, fullPage: false } );
		}

		const pass =
			loggedIn &&
			canvasReady &&
			report.react === 'object' &&
			report.reactVersion.startsWith( '18.' ) &&
			report.jsxRuntime === 'object' &&
			report.island === 'object' &&
			report.canvasCount > 0 &&
			reactish.length === 0;

		console.log(
			JSON.stringify(
				{
					pass,
					loggedIn,
					canvasReady,
					report,
					reactishErrors: reactish,
					consoleErrors,
					pageErrors,
				},
				null,
				2
			)
		);

		await browser.close();
		process.exit( pass ? 0 : 1 );
	} catch ( error ) {
		console.log( JSON.stringify( { pass: false, fatal: String( error ), consoleErrors, pageErrors }, null, 2 ) );
		await browser.close();
		process.exit( 1 );
	}
} )();
