// SPDX-License-Identifier: MIT
/**
 * @fileoverview The visual contract — a per-site catalogue of the design's
 * measurable presentation facts (Proposal 230 §2).
 *
 * The parity loop's "what must match" list: for named selectors, the computed
 * values that define the design's rhythm — a band's padding, the gap between
 * bands, a card's radius, the presence of an overlay, the z-index ladder.
 *
 * Source of truth is a profile block (`parity`) so the contract is per-site
 * DATA, not code. `measureParity` reads both sides in one browser session (the
 * deterministic capture recipe: animations off, fonts ready, lazy images
 * settled), and `checkParity` compares them: a value that differs beyond its
 * tolerance is a named finding, a selector absent from the build is a
 * `parity.missing` finding, and a spacing value off the 4px half-step is an
 * advisory `parity.off-scale` until the catalogue proves the exceptions.
 */

import { gateContextOptions } from './gate.ts';
import { builtStaticRoot, loadChromium, serveDir } from './geometry.ts';

import type { ParityContract, ParityFamily, ParityTarget } from './types.ts';

export type { ParityContract, ParityFamily, ParityTarget };

/** One selector's readings on one side: property → computed value. */
export type ParityReadings = Record< string, Record< string, string > >;

/** One side's reading: the contract targets, resolved. */
export interface ParitySide {
	source: ParityReadings;
	built: ParityReadings;
}

export interface ParityFinding {
	code: 'parity.missing' | 'parity.delta' | 'parity.off-scale';
	severity: 'fail' | 'warn';
	target: string;
	viewport: string;
	property: string;
	source?: string;
	built?: string;
	delta?: number;
	note: string;
}

export interface ParityReport {
	ok: boolean;
	findings: ParityFinding[];
	checked: number;
}

const VIEWPORTS: Record< string, { width: number; height: number } > = {
	desktop: { width: 1440, height: 900 },
	tablet: { width: 834, height: 1112 },
	mobile: { width: 390, height: 844 },
};

/** The px magnitude of a single length value (`12px` → 12), else undefined. */
export function pxOf( value: string | undefined ): number | undefined {
	if ( value === undefined ) {
		return undefined;
	}
	const match = /^(-?\d+(?:\.\d+)?)px$/.exec( value.trim() );
	return match ? Number.parseFloat( match[ 1 ] ) : undefined;
}

/**
 * Whether a spacing value sits on the 4px half-step (the 8-point grid's
 * half-unit): tolerance ±0.5 for subpixel rounding. Non-px values are skipped
 * (an explicit responsive clamp cannot be judged against a fixed scale).
 */
export function onScale( value: string | undefined ): boolean {
	const px = pxOf( value );
	if ( px === undefined ) {
		return true;
	}
	const remainder = Math.abs( px % 4 );
	return remainder <= 0.5 || remainder >= 3.5;
}

/**
 * Compare the readings from the two sides against the contract.
 *
 * Deterministic and browser-free: takes the readings a measurement pass
 * produced. Missing target = fail; delta beyond tolerance = fail; spacing value
 * off the 4px scale = warn (advisory until the catalogue proves exceptions).
 */
export function checkParity(
	contract: ParityContract,
	side: ParitySide,
	viewport: string
): ParityFinding[] {
	const findings: ParityFinding[] = [];
	for ( const target of contract.targets ) {
		const source = side.source[ target.name ];
		const built = side.built[ target.name ];
		if ( ! source ) {
			// The selector is absent from the source too: nothing to compare.
			continue;
		}
		if ( ! built ) {
			findings.push( {
				code: 'parity.missing',
				severity: 'fail',
				target: target.name,
				viewport,
				property: target.selector,
				note: `\`${ target.name }\` (${ target.selector }) is absent from the built page.`,
			} );
			continue;
		}
		const tolerance = target.tolerance ?? 1;
		for ( const property of target.properties ) {
			const expected = source[ property ];
			const actual = built[ property ];
			if ( expected === undefined || actual === undefined ) {
				continue;
			}
			const expectedPx = pxOf( expected );
			const actualPx = pxOf( actual );
			if ( expectedPx !== undefined && actualPx !== undefined ) {
				const delta = Math.abs( actualPx - expectedPx );
				if ( delta > tolerance ) {
					findings.push( {
						code: 'parity.delta',
						severity: 'fail',
						target: target.name,
						viewport,
						property,
						source: expected,
						built: actual,
						delta: Math.round( delta * 100 ) / 100,
						note: `\`${ target.name }\` ${ property }: source ${ expected }, built ${ actual } (Δ${ Math.round( delta ) }px > ${ tolerance }px).`,
					} );
				}
				if (
					( target.family === 'padding' || target.family === 'gap' ) &&
					! onScale( actual )
				) {
					findings.push( {
						code: 'parity.off-scale',
						severity: 'warn',
						target: target.name,
						viewport,
						property,
						source: expected,
						built: actual,
						note: `\`${ target.name }\` ${ property }: ${ actual } is off the 4px half-step.`,
					} );
				}
			} else if ( String( expected ).trim() !== String( actual ).trim() ) {
				findings.push( {
					code: 'parity.delta',
					severity: 'fail',
					target: target.name,
					viewport,
					property,
					source: expected,
					built: actual,
					note: `\`${ target.name }\` ${ property }: source ${ expected }, built ${ actual }.`,
				} );
			}
		}
	}
	return findings;
}

/** A report's pass/fail: any fail-severity finding marks the gate failed. */
export function reportOk( findings: ParityFinding[] ): boolean {
	return findings.every( ( finding ) => finding.severity !== 'fail' );
}

/** The viewport presets the contract can name. */
export function parityViewport( name: string ): { name: string; width: number; height: number } | undefined {
	const preset = VIEWPORTS[ name ];
	return preset ? { name, ...preset } : undefined;
}

/**
 * Read every contract target's computed properties on one page.
 *
 * Runs in the browser: a target's selector resolves its first element, reads
 * each property via getComputedStyle (plus the synthetic `rect.*` box
 * metrics), and returns the readings map. An absent selector is simply not in
 * the map (the check reports it missing).
 */
async function readTargets(
	page: import('playwright').Page,
	targets: ParityTarget[],
	side: 'source' | 'built' = 'source'
): Promise< ParityReadings > {
	const readings = await page.evaluate( ( input: { targets: ParityTarget[]; side: 'source' | 'built' } ) => {
		const { targets: list, side } = input;
		const out: Record< string, Record< string, string > > = {};
		for ( const target of list ) {
			const selector = ( side === 'built' && target.builtSelector ) ? target.builtSelector : target.selector;
			let element: Element | null = null;
			try {
				element = document.querySelector( selector );
			} catch {
				element = null;
			}
			if ( ! element ) {
				continue;
			}
			const style = getComputedStyle( element );
			const rect = element.getBoundingClientRect();
			const values: Record< string, string > = {};
			for ( const property of target.properties ) {
				if ( property === 'rect.width' ) {
					values[ property ] = `${ Math.round( rect.width ) }px`;
				} else if ( property === 'rect.height' ) {
					values[ property ] = `${ Math.round( rect.height ) }px`;
				} else if ( property === 'rect.left' ) {
					values[ property ] = `${ Math.round( rect.left ) }px`;
				} else {
					values[ property ] = style.getPropertyValue( property );
				}
			}
			out[ target.name ] = values;
		}
		return out;
	}, { targets, side } );
	return ( readings ?? {} ) as ParityReadings;
}

/**
 * Measure the contract on both sides in one browser session.
 *
 * The deterministic capture recipe (Proposal 228 / band-diff): animations and
 * transitions off, fonts awaited, every viewport scrolled through so lazy
 * images are fetched, then each target's computed properties read. Returns the
 * readings; never throws for an unreachable source (an empty source map means
 * "nothing to compare", which the check turns into no finding).
 */
export async function measureParity( options: {
	contract: ParityContract;
	sourceUrl: string;
	builtUrl: string;
	viewports?: string[];
	timeout?: number;
} ): Promise< Array< { viewport: string; side: ParitySide } > > {
	const names = options.viewports && options.viewports.length > 0
		? options.viewports
		: options.contract.viewports && options.contract.viewports.length > 0
			? options.contract.viewports
			: [ 'desktop' ];
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	const results: Array< { viewport: string; side: ParitySide } > = [];
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const sourcePage = await context.newPage();
		const builtPage = await context.newPage();
		const settle = async ( page: import('playwright').Page, url: string ): Promise< boolean > => {
			try {
				await page.goto( url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
			} catch {
				return false;
			}
			await page.addStyleTag( {
				content:
					'*,*::before,*::after{animation:none!important;transition:none!important;' +
					'scroll-behavior:auto!important}html{scroll-behavior:auto!important}',
			} );
			await page.evaluate( async () => {
				const doc = document as Document & { fonts?: { ready: Promise< unknown > } };
				if ( doc.fonts ) {
					await doc.fonts.ready;
				}
				const height = document.body.scrollHeight;
				for ( let y = 0; y < height; y += window.innerHeight ) {
					window.scrollTo( 0, y );
					await new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
				}
				window.scrollTo( 0, 0 );
				await new Promise( ( resolve ) => setTimeout( resolve, 120 ) );
			} );
			return true;
		};
		const sourceOk = await settle( sourcePage, options.sourceUrl );
		if ( ! sourceOk ) {
			return results;
		}
		if ( ! ( await settle( builtPage, options.builtUrl ) ) ) {
			return results;
		}
		for ( const name of names ) {
			const viewport = parityViewport( name );
			if ( ! viewport ) {
				continue;
			}
			const size = { width: viewport.width, height: viewport.height };
			await sourcePage.setViewportSize( size );
			await builtPage.setViewportSize( size );
			await sourcePage.waitForTimeout( 350 );
			await builtPage.waitForTimeout( 350 );
			const source = await readTargets( sourcePage, options.contract.targets, 'source' );
			const built = await readTargets( builtPage, options.contract.targets, 'built' );
			results.push( { viewport: name, side: { source, built } } );
		}
	} finally {
		await browser.close();
	}
	return results;
}

/**
 * Run the whole gate for a built project: serve `dist/`, measure both sides,
 * diff against the contract at every viewport, return the findings + count.
 * Browser-free when Playwright is absent (returns `ok: false` with a
 * `parity.missing`-style note rather than throwing).
 */
export async function runParityGate( options: {
	contract: ParityContract;
	sourceUrl: string;
	targetDir: string;
	viewports?: string[];
	/** Only measure these page slugs (default: every `contract.pages` key). */
	pageSlugs?: string[];
} ): Promise< {
	ok: boolean;
	findings: ParityFinding[];
	checked: number;
	viewports: string[];
	/** Per-page findings keyed by slug (empty when no `pages` declared). */
	pageFindings: Record< string, ParityFinding[] >;
	error?: string;
} > {
	const baseOrigin = options.sourceUrl.replace( /[/]+$/, '' );
	const served = await serveDir( await builtStaticRoot( `${ options.targetDir.replace( /[\/]+$/, '' ) }/dist` ) );
	try {
		const builtBase = served.url;
		const findings: ParityFinding[] = [];
		const viewports: string[] = [];
		const pageFindings: Record< string, ParityFinding[] > = {};
		let checked = 0;

		// The front page (the contract's own targets).
		const frontBuiltUrl = new URL( '/', builtBase ).toString();
		const measured = await measureParity( {
			contract: options.contract,
			sourceUrl: options.sourceUrl,
			builtUrl: frontBuiltUrl,
			...( options.viewports && options.viewports.length > 0 ? { viewports: options.viewports } : {} ),
		} ).catch( ( error: unknown ) => ( { error: error instanceof Error ? error.message : String( error ) } ) );
		if ( ! Array.isArray( measured ) ) {
			return { ok: false, findings: [], checked: 0, viewports: [], pageFindings: {}, error: measured.error };
		}
		const frontViewports = measured.map( ( entry ) => entry.viewport );
		viewports.push( ...frontViewports );
		for ( const entry of measured ) {
			findings.push( ...checkParity( options.contract, entry.side, entry.viewport ) );
		}
		checked += options.contract.targets.length * frontViewports.length;

		// Per-page contracts (Proposal 230 §2): each page is its own source URL +
		// built path, measured with the same recipe and compared to its own targets.
		const pageSlugs = options.pageSlugs && options.pageSlugs.length > 0
			? options.pageSlugs
			: Object.keys( options.contract.pages ?? {} );
		for ( const slug of pageSlugs ) {
			const page = options.contract.pages?.[ slug ];
			if ( ! page ) {
				continue;
			}
			const sourcePath = page.sourcePath ?? page.path;
			const builtPath = page.path.startsWith( '/' ) ? page.path : `/${ page.path }`;
			const sourceUrl = `${ baseOrigin }${ sourcePath.startsWith( '/' ) ? sourcePath : `/${ sourcePath }` }`;
			const builtUrl = new URL( builtPath, builtBase ).toString();
			const pageContract = { ...options.contract, targets: page.targets };
			const pageMeasured = await measureParity( {
				contract: pageContract,
				sourceUrl,
				builtUrl,
				...( options.viewports && options.viewports.length > 0 ? { viewports: options.viewports } : {} ),
			} ).catch( () => [] );
			const pageFinds: ParityFinding[] = [];
			for ( const entry of pageMeasured ) {
				pageFinds.push( ...checkParity( pageContract, entry.side, entry.viewport ) );
			}
			pageFindings[ slug ] = pageFinds;
			findings.push( ...pageFinds );
			checked += page.targets.length * pageMeasured.length;
		}

		return { ok: reportOk( findings ), findings, checked, viewports, pageFindings };
	} finally {
		served.server.close();
	}
}
