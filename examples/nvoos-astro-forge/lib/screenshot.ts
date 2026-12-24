// SPDX-License-Identifier: MIT
/**
 * @fileoverview Deterministic screenshots for the pixel gate.
 *
 * The pixel gate compares the SOURCE and the BUILD, so both sides must be
 * captured the same way or the diff measures the capture, not the site. Every
 * knob below is the documented anti-flake set (Playwright's `toHaveScreenshot`,
 * Percy/Chromatic guidance, Visual Sentinel 2026):
 *
 *  * `animations: 'disabled'` + a CSS kill switch — infinite animations reset,
 *    finite ones fast-forward (Playwright's own semantics).
 *  * `caret: 'hide'` — the blinking text cursor is pure noise.
 *  * `deviceScaleFactor: 1`, `scale: 'css'` — CSS pixels on every machine.
 *  * `reducedMotion: 'reduce'`, fixed `colorScheme`/`locale`/`timezoneId` —
 *    no media-query or locale-dependent variation.
 *  * `document.fonts.ready` + lazy-image scroll-through + image settle — the
 *    two classic "first paint differs from steady state" failures.
 *  * `mask` for regions that are genuinely dynamic (carousels, clocks,
 *    third-party widgets). Masking beats loosening the global threshold.
 *
 * Deliberate omission: the clock is NOT faked. Playwright's clock API replaces
 * timers, which can freeze hydration and produce a screenshot of a page that
 * never finished rendering. Determinism comes from the knobs above plus masks.
 *
 * Playwright is an optional dev dependency (same contract as geometry.ts).
 */

import type { Browser, Page } from 'playwright';

import { builtStaticRoot, serveDir } from './geometry.ts';
import type { GeometryViewport } from './geometry.ts';
import { gateContextOptions } from './gate.ts';

export type CaptureViewport = GeometryViewport;

export interface CaptureOptions {
	url: string;
	viewport: CaptureViewport;
	/** Colour scheme to render under (default `light`). */
	mode?: 'light' | 'dark';
	/** Full-page (tall) capture. Default false — viewport-sized, comparable. */
	fullPage?: boolean;
	/** CSS selectors for dynamic regions to mask out of the comparison. */
	masks?: string[];
	/** Clip the capture to one CSS selector's bounding box (a band crop, 228). */
	clipSelector?: string;
	timeout?: number;
}

export interface CaptureResult {
	png: Uint8Array;
	width: number;
	height: number;
}

type PlaywrightChromium = typeof import('playwright').chromium;

async function loadChromium(): Promise< PlaywrightChromium > {
	try {
		const playwright = await import('playwright');
		return playwright.chromium;
	} catch {
		throw new Error(
			'Pixel parity needs Playwright. Install it in the forge (npm i -D playwright).'
		);
	}
}

const FREEZE_CSS =
	'*,*::before,*::after{animation:none!important;transition:none!important;' +
	'caret-color:transparent!important;scroll-behavior:auto!important}' +
	'html{scroll-behavior:auto!important}';

/**
 * Wait for a stable frame: fonts loaded, every viewport scrolled through so
 * lazy images fetched, and every image either complete or timed out.
 */
async function settle( page: Page ): Promise< void > {
	await page.addStyleTag( { content: FREEZE_CSS } );
	await page.evaluate( async () => {
		const doc = document as Document & { fonts?: { ready: Promise< unknown > } };
		if ( doc.fonts ) {
			await doc.fonts.ready;
		}
		const height = document.body.scrollHeight;
		for ( let y = 0; y < height; y += window.innerHeight ) {
			window.scrollTo( 0, y );
			await new Promise( ( resolve ) => setTimeout( resolve, 60 ) );
		}
		window.scrollTo( 0, 0 );
		await Promise.all(
			Array.from( document.images )
				.filter( ( image ) => ! image.complete )
				.map(
					( image ) =>
						new Promise< void >( ( resolve ) => {
							image.addEventListener( 'load', () => resolve(), { once: true } );
							image.addEventListener( 'error', () => resolve(), { once: true } );
							setTimeout( resolve, 3000 );
						} )
				)
		);
	} );
}

/** Capture one URL at one viewport with the deterministic settings. */
export async function capturePage( options: CaptureOptions ): Promise< CaptureResult > {
	const chromium = await loadChromium();
	const browser: Browser = await chromium.launch( {
		args: [ '--force-device-scale-factor=1', '--font-render-hinting=none' ],
	} );
	try {
		const context = await browser.newContext( gateContextOptions( {
			viewport: { width: options.viewport.width, height: options.viewport.height },
			deviceScaleFactor: 1,
			colorScheme: options.mode === 'dark' ? 'dark' : 'light',
			reducedMotion: 'reduce',
			locale: 'en-US',
			timezoneId: 'UTC',
		} ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		const mask = ( options.masks ?? [] )
			.filter( ( selector ) => selector.trim().length > 0 )
			.map( ( selector ) => page.locator( selector ) );
		// A band crop (228) — screenshot only the selector's box, when it exists.
		let clip;
		if ( options.clipSelector ) {
			const box = await page.locator( options.clipSelector ).first().boundingBox().catch( () => null );
			if ( box && box.width > 0 && box.height > 0 ) {
				clip = { x: box.x, y: box.y, width: box.width, height: box.height };
			}
		}
		const buffer = await page.screenshot( {
			fullPage: options.fullPage === true,
			animations: 'disabled',
			caret: 'hide',
			scale: 'css',
			...( mask.length > 0 ? { mask } : {} ),
			...( clip ? { clip } : {} ),
		} );
		return {
			png: new Uint8Array( buffer ),
			width: clip ? clip.width : options.viewport.width,
			height: clip ? clip.height : options.viewport.height,
		};
	} finally {
		await browser.close();
	}
}

/**
 * Serve a built `dist/` and capture `/` at each viewport. Serving over HTTP is
 * mandatory: `file://` breaks absolute asset paths (same reason as geometry).
 *
 * The root is resolved through `builtStaticRoot` because a SERVER-output build
 * puts its prerendered HTML under `dist/client/` — serving `dist/` directly
 * answers `not found` and every capture is a blank page, which reads as a 95%
 * pixel difference rather than a build error (virtuallyjamaica, 2026-11-11).
 */
export async function captureDist(
	distDir: string,
	viewports: CaptureViewport[],
	options: {
		path?: string;
		fullPage?: boolean;
		masks?: string[];
		timeout?: number;
		mode?: 'light' | 'dark';
	} = {}
): Promise< Map< string, CaptureResult > > {
	const served = await serveDir( await builtStaticRoot( distDir ) );
	const out = new Map< string, CaptureResult >();
	try {
		for ( const viewport of viewports ) {
			const url = new URL( options.path ?? '/', served.url ).toString();
			out.set(
				viewport.name,
				await capturePage( {
					url,
					viewport,
					mode: options.mode,
					fullPage: options.fullPage,
					masks: options.masks,
					timeout: options.timeout,
				} )
			);
		}
		return out;
	} finally {
		await new Promise< void >( ( resolve ) => served.server.close( () => resolve() ) );
	}
}

/**
 * Capture a band at a point in its motion, not only its frozen end state (228).
 *
 * `capturePage` freezes animations to their end (`animations: 'disabled'`),
 * which is right for comparison but hides motion. This helper leaves the
 * animations running: it scrolls the band into view (so IntersectionObserver
 * classes apply), waits `atMs`, then screenshots the band's box. A band that
 * does not animate produces the same frame as `atMs = 0` — the caller compares
 * frames to see the difference.
 *
 * @param options.url     The page URL (built preview or source).
 * @param options.viewport The geometry viewport.
 * @param options.selector The band's CSS selector.
 * @param options.atMs     Milliseconds to wait after scrolling the band in view.
 */
export async function captureMotionFrame( options: {
	url: string;
	viewport: CaptureViewport;
	selector: string;
	atMs?: number;
	timeout?: number;
} ): Promise< CaptureResult | undefined > {
	const chromium = await loadChromium();
	const browser: Browser = await chromium.launch( {
		args: [ '--force-device-scale-factor=1', '--font-render-hinting=none' ],
	} );
	try {
		const context = await browser.newContext( gateContextOptions( {
			viewport: { width: options.viewport.width, height: options.viewport.height },
			deviceScaleFactor: 1,
			reducedMotion: 'no-preference',
			locale: 'en-US',
			timezoneId: 'UTC',
		} ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		await page.locator( options.selector ).first().scrollIntoViewIfNeeded().catch( () => undefined );
		await page.waitForTimeout( Math.max( 0, options.atMs ?? 300 ) );
		const box = await page
			.locator( options.selector )
			.first()
			.boundingBox()
			.catch( () => null );
		const buffer = await page.screenshot( {
			fullPage: false,
			caret: 'hide',
			scale: 'css',
			...( box && box.width > 0 && box.height > 0
				? { clip: { x: box.x, y: box.y, width: box.width, height: box.height } }
				: {} ),
		} );
		return {
			png: new Uint8Array( buffer ),
			width: box ? box.width : options.viewport.width,
			height: box ? box.height : options.viewport.height,
		};
	} catch {
		return undefined;
	} finally {
		await browser.close();
	}
}
