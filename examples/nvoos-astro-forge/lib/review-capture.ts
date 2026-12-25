// SPDX-License-Identifier: MIT
/**
 * @fileoverview Review capture — deterministic screenshots per band per viewport
 * (Proposal 228 Phase 2/3).
 *
 * Reuses `lib/screenshot.ts` (`capturePage`, `captureDist`, the serve-a-dist
 * helper in `lib/geometry.ts`). The built side is captured automatically — the
 * operator no longer drops screenshots. Source capture is optional: when a
 * source URL is given, each band's selector is captured there too.
 *
 * Playwright is optional (same contract as `--pixel`): without it the capture
 * returns `undefined` and the review falls back to structural checks.
 */

import { capturePage, captureMotionFrame, type CaptureViewport, type CaptureResult } from './screenshot.ts';
import { builtStaticRoot, serveDir } from './geometry.ts';

interface Served {
	url: string;
	close: () => Promise< void >;
}

/** Serve a built dist (client/ or the raw dir) over an ephemeral port. */
async function serveBuilt( distDir: string ): Promise< Served > {
	const served = await serveDir( await builtStaticRoot( distDir ) );
	return {
		url: served.url,
		close: () => new Promise< void >( ( resolve ) => served.server.close( () => resolve() ) ),
	};
}

/** The selector a band is captured on: its declared selector, else its name. */
export function bandSelector( band: {name: string; selector?: string} ): string {
	return band.selector?.trim() || band.name;
}

/**
 * Capture every band (an element crop) at every viewport, both sides.
 *
 * Returns `Map<`${side}|${viewport}|${band}`, CaptureResult>`. A band whose
 * selector is absent in the built page is simply not in the map (the
 * structural check already named it missing).
 */
export async function captureBands( options: {
	distDir: string;
	bands: Array<{ name: string; selector?: string }>;
	viewports: CaptureViewport[];
	sourceUrl?: string;
	mode?: 'light' | 'dark';
	timeout?: number;
} ): Promise< Map<string, CaptureResult> > {
	const out = new Map<string, CaptureResult>();
	let built: Served;
	try {
		built = await serveBuilt( options.distDir );
	} catch {
		return out;
	}
	try {
		for ( const viewport of options.viewports ) {
			for ( const band of options.bands ) {
				const selector = bandSelector( band );
				// Built side.
				const builtShot = await capturePage( {
					url: new URL( '/', built.url ).toString(),
					viewport,
					mode: options.mode,
					clipSelector: selector,
					timeout: options.timeout,
				} ).catch( () => undefined );
				if ( builtShot ) {
					out.set( `built|${ viewport.name }|${ band.name }`, builtShot );
				}
				// Source side (optional).
				if ( options.sourceUrl ) {
					const sourceShot = await capturePage( {
						url: options.sourceUrl,
						viewport,
						mode: options.mode,
						clipSelector: selector,
						timeout: options.timeout,
					} ).catch( () => undefined );
					if ( sourceShot ) {
						out.set( `source|${ viewport.name }|${ band.name }`, sourceShot );
					}
				}
			}
		}
		return out;
	} finally {
		await built.close();
	}
}

/**
 * Capture a motion frame for a band (rest + mid-scroll), both sides.
 *
 * A missing frame is `undefined`; the motion verdict treats that as "the band
 * does not animate" (never a crash).
 */
export async function captureMotion( options: {
	distDir: string;
	bands: Array<{ name: string; selector?: string }>;
	viewport: CaptureViewport;
	sourceUrl?: string;
	atMs?: number;
} ): Promise< Map<string, CaptureResult> > {
	const out = new Map<string, CaptureResult>();
	let built: Served;
	try {
		built = await serveBuilt( options.distDir );
	} catch {
		return out;
	}
	try {
		const url = new URL( '/', built.url ).toString();
		for ( const band of options.bands ) {
			const selector = bandSelector( band );
			const builtFrame = await captureMotionFrame( {
				url,
				viewport: options.viewport,
				selector,
				atMs: options.atMs,
			} );
			if ( builtFrame ) {
				out.set( `built|${ band.name }`, builtFrame );
			}
			if ( options.sourceUrl ) {
				const sourceFrame = await captureMotionFrame( {
					url: options.sourceUrl,
					viewport: options.viewport,
					selector,
					atMs: options.atMs,
				} );
				if ( sourceFrame ) {
					out.set( `source|${ band.name }`, sourceFrame );
				}
			}
		}
		return out;
	} finally {
		await built.close();
	}
}
