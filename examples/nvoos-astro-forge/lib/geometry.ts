// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// geometry.ts — rendered box geometry, measured instead of inferred.
//
// `scoreParity` compares the design LANGUAGE (roles, scale, spacing); it cannot
// see that a card renders 903px tall because a width/height attribute beat
// `aspect-ratio`, or that a band pulls 170px on desktop where the source is
// flush. Both shipped. This module measures the boxes in a real browser and
// diffs build against source (Proposal 114 §3.6, the `--baselines` stub).
//
// Deliberate scope, per the visual-regression practice of comparing geometry
// rather than pixels: box metrics are stable across machines and fonts where
// pixel diffs are not, so no threshold tuning or Docker font pinning is needed.
// ---------------------------------------------------------------------------

import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { readFile, stat } from 'node:fs/promises';
import { extname, join, normalize, sep } from 'node:path';

import { inkForSurface } from './design.ts';
import { gateContextOptions } from './gate.ts';
import { settle } from './page-settle.ts';

import type {
	BandBoxDeclaration,
	BandBoxFacts,
	BandColumnFacts,
	BandCarouselFacts,
	BandTypeFact,
	BandTypeProperties,
	ForgeBandContainer,
	ForgeBandElement,
	ForgeBandCarouselFact,
	ForgeBandColumnFact,
	ForgeBandFacts,
	ForgeBandRowLayout,
	ForgeChromeBox,
	ForgeChrome,
	ForgeChromeGeometry,
	ForgeFooterBrand,
	ForgeGeometry,
	ForgeMeasuredHeaderAction,
	ForgeMobileNav,
	ForgeStickyHeader,
	ForgeTopbarFacts,
} from './types.ts';

export interface GeometryViewport {
	name: string;
	width: number;
	height: number;
}

/**
 * The three viewports the rebuild is judged at. The tablet/mobile widths sit
 * inside Elementor's own ranges (mobile ≤767, tablet 768–1024) so a device
 * -scoped rule is exercised on both sides of each breakpoint.
 */
export const DEFAULT_GEOMETRY_VIEWPORTS: GeometryViewport[] = [
	{ name: 'desktop', width: 1440, height: 900 },
	{ name: 'tablet', width: 834, height: 1112 },
	{ name: 'mobile', width: 390, height: 844 },
];

/** Allowable drift per metric, in CSS pixels. */
export interface GeometryTolerance {
	height: number;
	width: number;
	spacing: number;
}

/**
 * Small and justified: spacing declarations are exact, so they get 1px of
 * sub-pixel rounding; heights absorb line-box rounding and are the noisiest.
 * Beyond 2× the tolerance is a failure, not a warning.
 */
export const DEFAULT_GEOMETRY_TOLERANCE: GeometryTolerance = {
	height: 10,
	width: 2,
	spacing: 1,
};

export interface GeometryDeviation {
	sectionId: string;
	viewport: string;
	metric: string;
	expected: number | null;
	actual: number | null;
	delta: number;
	severity: 'warn' | 'fail';
}

type PlaywrightChromium = typeof import('playwright').chromium;

/** Load Playwright's chromium binding, or explain how to install it. Shared by
 *  the geometry pass and the band diff (`lib/band-diff.ts`). */
export async function loadChromium(): Promise< PlaywrightChromium > {
	try {
		const playwright = await import('playwright');
		return playwright.chromium;
	} catch {
		throw new Error(
			'Geometry measurement needs Playwright. Install it in the forge (npm i -D playwright).'
		);
	}
}

export interface MeasureOptions {
	url: string;
	/** The section ids to measure (the profile's bands). */
	ids: string[];
	/** `built` reads `[data-section-id]`; `source` reads Elementor's class. */
	kind: 'built' | 'source';
	/**
	 * An explicit SOURCE selector per band id. Elementor sites expose
	 * `.elementor-element-<id>`; outline-band builders (WPBakery/Brando, Bricks,
	 * Oxygen) expose no such class at all, so the id selector silently measures
	 * nothing and the whole baseline comes back empty. Those sources do carry
	 * the band's own anchor (`#about`, `#contact`… — the one the nav links to),
	 * which the caller passes here. Tried after the Elementor class so an
	 * Elementor profile keeps its exact match.
	 */
	selectors?: Record< string, string >;
	viewports?: GeometryViewport[];
	timeout?: number;
}

/** Measure each band's box at each viewport. */
export async function measureGeometry( options: MeasureOptions ): Promise< ForgeGeometry > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		const geometry: ForgeGeometry = {};
		for ( const viewport of options.viewports ?? DEFAULT_GEOMETRY_VIEWPORTS ) {
			await page.setViewportSize( { width: viewport.width, height: viewport.height } );
			await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
			await settle( page );
			const measured = await page.evaluate( ( { ids, kind, selectors } ) => {
				const out: Record<
					string,
					{
						height: number;
						width: number;
						paddingTop: number;
						paddingBottom: number;
						paddingLeft: number;
						paddingRight: number;
						marginTop: number;
						marginBottom: number;
						columns?: number[];
						columnWidths?: number[];
						content?: { width: number; x: number; padTop?: number; padBottom?: number };
						kind?: string;
						/** The build declares it renders this band shorter (see `BandGeometry.collapsed`). */
						collapsed?: boolean;
					}
				> = {};
				for ( const id of ids ) {
					// Candidate order is precise-first: the Elementor class is exact
					// when it exists, and the caller's selector covers outline-band
					// builders. No `#<id>` fallback — a profile id is a hash
					// (`45f5e88`), and `#45f5e88` is an INVALID selector that throws,
					// which used to abort the entire baseline on the first band.
					const candidates =
						kind === 'built'
							? [ `[data-section-id="${ id }"]` ]
							: [ `.elementor-element-${ id }`, selectors?.[ id ] ].filter(
									( value ): value is string => Boolean( value )
							  );
					// A malformed selector must cost one band, never the whole run.
					const pick = ( selector: string ): Element | null => {
						try {
							return document.querySelector( selector );
						} catch {
							return null;
						}
					};
					const matched = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
					// A source anchor can sit on a COLUMN rather than the band row
					// (Brando puts `id="wifi"` on a `wpb_column`). The rebuild draws the
					// BAND, so measuring the column compared a half-width box against a
					// full-width band and reported a phantom 720px/1440px failure.
					// Promote to the nearest band ancestor — the `<section>` the builder
					// wraps its rows in, or the row itself when there is no such
					// wrapper. `<section>` wins over `.row` because the row is an inner
					// grid that carries none of the band's own padding.
					const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
					const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
					let element = matched;
					if ( kind === 'source' && element && COLUMN.test( element.getAttribute( 'class' ) ?? '' ) ) {
						let row: Element | null = null;
						for ( let up = element.parentElement; up; up = up.parentElement ) {
							if ( up.tagName === 'SECTION' ) {
								element = up;
								row = null;
								break;
							}
							if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
								row = up;
							}
						}
						if ( row ) {
							element = row;
						}
					}
					if ( ! element ) {
						continue;
					}
					const rect = element.getBoundingClientRect();
					const style = getComputedStyle( element );
					// The band's direct COLUMNS (see `collectBandColumnFacts`): a row
					// whose children sit side by side and tile the row. Recorded so a
					// rebuilt grid that stretches equal-height columns is a reported
					// deviation (virtuallyjamaica's 700px + 948px pair).
					/**
					 * The band's painted SLAB, when it fills only part of the band.
					 *
					 * A builder paints the slab on a column's INNER wrapper and the sibling
					 * column can collapse, so the lane pass never sees a row — the paint is the
					 * only fact (`collectBandPanelFacts` records it for the scaffold). Here it
					 * lets the content box describe the SAME box on both sides: the rebuild
					 * constrains its section to the slab, the source keeps its container.
					 * One slab only; two or more are per-column panels and say nothing about
					 * the band's content box.
					 */
					const slabOf = ( band: Element, bandRect: DOMRect ): DOMRect | undefined => {
						const solid = ( node: Element ): boolean => {
							const value = getComputedStyle( node ).backgroundColor;
							const match = /^rgba?\(([^)]*)\)$/i.exec( value );
							if ( ! match ) {
								return false;
							}
							const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() );
							return ( parts.length >= 4 ? Number.parseFloat( parts[ 3 ] ) : 1 ) >= 0.95;
						};
						const found: DOMRect[] = [];
						for ( const node of [ band, ...Array.from( band.querySelectorAll( '*' ) ) ] ) {
							if ( /^(style|script|link|template|noscript|img|svg|path|source)$/i.test( node.tagName ) ) {
								continue;
							}
							const rect = node.getBoundingClientRect();
							if ( rect.width < bandRect.width * 0.25 || rect.height < bandRect.height * 0.5 ) {
								continue;
							}
							if ( solid( node ) ) {
								found.push( rect );
							}
						}
						// Nested boxes of the same fill are ONE slab; count distinct boxes.
						const outer = found.filter(
							( rect ) =>
								! found.some(
									( other ) =>
										other !== rect &&
										other.width >= rect.width &&
										other.height >= rect.height &&
										other.left <= rect.left &&
										other.right >= rect.right &&
										other.top <= rect.top &&
										other.bottom >= rect.bottom
								)
						);
						if ( outer.length !== 1 ) {
							return undefined;
						}
						// A full-bleed slab IS the band; it says nothing about the container.
						return outer[ 0 ].width < bandRect.width - 8 ? outer[ 0 ] : undefined;
					};

					const columnsOf = ( band: Element ): { heights: number[]; widths: number[] } | undefined => {
						let row: Element = band;
						for ( let guard = 0; guard < 6 && row.children.length === 1; guard++ ) {
							row = row.children[ 0 ] as Element;
						}
						const kids = [ ...row.children ].filter( ( child ) => {
							const box = child.getBoundingClientRect();
							const style = getComputedStyle( child );
							// A column narrower than 40px or shorter than 8px is not a lane —
							// it is a spacer (virtuallyjamaica's contact band has a pair of
							// 2px-tall spacer columns that read as a 2px "row" and then
							// disagree with the facts pass, which skips them).
							return box.width >= 40 && box.height >= 8 && style.display !== 'none';
						} );
						if ( kids.length < 2 ) {
							return undefined;
						}
						const rects = kids.map( ( child ) => child.getBoundingClientRect() );
						const sameTop = rects.every(
							( box ) => Math.abs( box.top - rects[ 0 ].top ) <= Math.max( 8, box.height * 0.25 )
						);
						const tiled =
							rects.reduce( ( sum, box ) => sum + box.width, 0 ) >= row.getBoundingClientRect().width * 0.9;
						// A grid stays a grid when it stacks (see `collectBandColumnFacts`).
						const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
						const isGrid =
							ROW.test( row.getAttribute( 'class' ) ?? '' ) ||
							kids.some( ( child ) => /column|e-con/i.test( child.getAttribute( 'class' ) ?? '' ) );
						if ( ! isGrid && ( ! sameTop || ! tiled ) ) {
							return undefined;
						}
						return {
							heights: rects.map( ( box ) => Math.round( box.height ) ),
							widths: rects.map( ( box ) => Math.round( box.width ) ),
						};
					};
					/**
					 * The band's CONTENT column — the box the copy sits in (see
					 * `BandGeometry.content`).
					 *
					 * The FIRST descendant that is narrower than the band: that is the
					 * container, on both sides — `.elementor-top-section > .elementor-container`
					 * on a builder, `.ds-section-wrap > .ds-section` on the rebuild. A band that
					 * shrink-wrapped to its text is caught here even though its WRAPPER still
					 * spans the viewport, and the probe stops before a band's own inner padding
					 * can read as a narrowing.
					 *
					 * A band whose content sits on a PARTIAL slab reports the SLAB instead:
					 * the slab, not the container, is what the rebuild constrains, so both
					 * sides then describe the same box (virtuallysrilanka's "How it Works" is
					 * a #dd3333 right half, 720 of 1440) — and a slab that regressed to
					 * full-bleed reports the container and fails.
					 */
					const contentOf = ( band: Element ): { width: number; x: number; padTop?: number; padBottom?: number } | undefined => {
						const bandRect = band.getBoundingClientRect();
						if ( bandRect.width <= 0 ) {
							return undefined;
						}
						// The CONTENT STAGE's own block padding travels with the box: builders
						// inset the copy with `e-con-inner { padding: 60px 0 80px }` rather than
						// the band, so a rebuild that reads only the band's padding starts the
						// copy 60–80px high (eca.directory's benefits band, 2026-11-25).
						const stagePadding = ( node: Element ): { padTop?: number; padBottom?: number } => {
							const style = getComputedStyle( node );
							const padTop = Math.round( parseFloat( style.paddingTop ) || 0 );
							const padBottom = Math.round( parseFloat( style.paddingBottom ) || 0 );
							return padTop > 0 || padBottom > 0 ? { padTop, padBottom } : {};
						};
						const slab = slabOf( band, bandRect );
						if ( slab ) {
							return { width: Math.round( slab.width ), x: Math.round( slab.x - bandRect.x ) };
						}
						let node: Element = band;
						let best: { width: number; x: number } | undefined;
						// The block padding is the SUM of every container in the chain: a builder
						// nests `e-con-inner` (padding 60) > `e-con-inner` (padding 0) and the copy
						// sits 60 below the band, whichever one states it.
						let padTop = 0;
						let padBottom = 0;
						const visibleChildren = ( parent: Element ): Element[] =>
							[ ...parent.children ].filter(
								( child ) =>
									! /^(style|script|link|template|noscript)$/i.test( child.tagName ) &&
									getComputedStyle( child ).display !== 'none'
							);
						for ( let guard = 0; guard < 8; guard++ ) {
							const next = visibleChildren( node );
							if ( next.length === 0 ) {
								break;
							}
							// Several element children means the band stacks SEVERAL stages (a rebuilt
							// hardware band is a heading section plus a logo row). The band's content is
							// as wide as its WIDEST stage — the same container the source states once.
							const candidate =
								next.length > 1
									? next.reduce( ( widest, child ) =>
											child.getBoundingClientRect().width > widest.getBoundingClientRect().width ? child : widest
									  )
									: next[ 0 ];
							const box = candidate.getBoundingClientRect();
							if ( box.width <= 0 || box.height < 8 ) {
								break;
							}
							// A NARROWING that keeps most of the band is a container — and a builder
							// nests them (`e-con-boxed > e-con-inner` at 1280 inside `e-con-inner` at
							// 1100), so keep the DEEPEST substantial one. Below 60% it is a column or
							// a slab, not the band's container, and deeper reads are the copy box.
							if ( box.width < bandRect.width - 2 ) {
								if ( box.width < bandRect.width * 0.6 ) {
									break;
								}
								// Keep the DEEPEST substantial container, but never let an EQUAL-WIDTH
								// wrapper overwrite the box that stated the block padding — a builder
								// nests `e-con-inner > e-con-full` at the same width, and the inner one
								// carries none (eca.directory's stats band lost its 60px inset this way).
								if ( ! best || box.width < best.width - 2 ) {
									best = { width: Math.round( box.width ), x: Math.round( box.x - bandRect.x ) };
								}
								const stage = stagePadding( candidate );
								padTop += stage.padTop ?? 0;
								padBottom += stage.padBottom ?? 0;
							}
							// Descend through a SINGLE stage only. A full-bleed stage with one child
							// is a wrapper (Elementor's `e-con-boxed`); anything else is ambiguous
							// and the deepest box we recorded stays the answer.
							if ( next.length !== 1 ) {
								if ( next.length > 1 && box.width >= bandRect.width - 2 && visibleChildren( candidate ).length === 1 ) {
									node = candidate;
									continue;
								}
								break;
							}
							node = candidate;
						}
						return best
							? {
									...best,
									...( padTop > 0 ? { padTop } : {} ),
									...( padBottom > 0 ? { padBottom } : {} ),
							  }
							: undefined;
					};
					const columns = columnsOf( element );
					const content = contentOf( element );
					// A COMPONENT band is forged from a component, so its DOM has no
					// builder columns even when the source row did. Tag the kind so the
					// column diff can tell that apart from a row that went missing.
					const bandKind = kind === 'built' ? element.getAttribute( 'data-section' ) : null;
					// The build declares a band it deliberately renders SHORTER (its grid
					// folded away or its list is empty) — see `BandGeometry.collapsed`.
					const collapsed = kind === 'built' && element.hasAttribute( 'data-section-collapsed' );
					out[ id ] = {
						height: rect.height,
						width: rect.width,
						paddingTop: parseFloat( style.paddingTop ) || 0,
						paddingBottom: parseFloat( style.paddingBottom ) || 0,
						paddingLeft: parseFloat( style.paddingLeft ) || 0,
						paddingRight: parseFloat( style.paddingRight ) || 0,
						marginTop: parseFloat( style.marginTop ) || 0,
						marginBottom: parseFloat( style.marginBottom ) || 0,
						...( columns ? { columns: columns.heights, columnWidths: columns.widths } : {} ),
						...( content ? { content } : {} ),
						...( bandKind ? { kind: bandKind } : {} ),
						...( collapsed ? { collapsed: true } : {} ),
					};
				}
				return out;
			}, { ids: options.ids, kind: options.kind, selectors: options.selectors } );
			for ( const [ id, band ] of Object.entries( measured ) ) {
				geometry[ id ] ??= {};
				geometry[ id ][ viewport.name ] = {
					height: Math.round( band.height ),
					width: Math.round( band.width ),
					paddingTop: Math.round( band.paddingTop ),
					paddingBottom: Math.round( band.paddingBottom ),
					paddingLeft: Math.round( band.paddingLeft ),
					paddingRight: Math.round( band.paddingRight ),
					marginTop: Math.round( band.marginTop ),
					marginBottom: Math.round( band.marginBottom ),
					...( band.columns ? { columns: band.columns } : {} ),
					...( band.columnWidths ? { columnWidths: band.columnWidths } : {} ),
					...( band.collapsed ? { collapsed: true } : {} ),
					...( band.content ? { content: band.content } : {} ),
					...( band.kind ? { kind: band.kind } : {} ),
				};
			}
		}
		return geometry;
	} finally {
		await browser.close();
	}
}

/** The device passes the band facts are measured at (the template's breakpoints). */
export const BAND_FACT_VIEWPORTS = {
	desktop: { width: 1440, height: 900 },
	tablet: { width: 834, height: 1112 },
	mobile: { width: 390, height: 844 },
} as const;

type DeviceKey = keyof typeof BAND_FACT_VIEWPORTS;

/**
 * The viewports the header box is measured at. `wide` is the only one where a
 * large container cap (jayainc: 1670px) is narrower than the viewport, so it is
 * the fact that distinguishes "boxed" from "full width" on a wide monitor.
 */
export const GEOMETRY_VIEWPORTS = {
	wide: { width: 1920, height: 1080 },
	desktop: { width: 1440, height: 900 },
	tablet: { width: 834, height: 1112 },
	mobile: { width: 390, height: 844 },
} as const;

/**
 * One band's typography at the CURRENT viewport.
 *
 * Module scope on purpose: Playwright serialises the function, so it can close
 * over nothing. Called once per device by `measureBandFacts`.
 */
function collectBandTypeFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record<
		string,
		{
				containerWidth: number;
				containerPadX: number;
				containerPadTop: number;
				containerPadBottom: number;
				containerInner: boolean;
				containerFlush: boolean;
				headings: Record< string, BandTypeProperties >;
				body?: BandTypeProperties;
				/** The largest heading's text — the band's real title. */
				titleText?: string;
				/** The small label the source stacks ABOVE that title. */
				eyebrow?: BandTypeProperties & { text: string; level?: number };
			}
	> {
const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
	const fact = ( node: Element ): BandTypeProperties => {
		const style = getComputedStyle( node );
		return {
			size: style.fontSize,
			weight: style.fontWeight,
			lineHeight: style.lineHeight,
			letterSpacing: style.letterSpacing,
			transform: style.textTransform,
			align: style.textAlign,
			family: ( style.fontFamily || '' ).split( ',' )[ 0 ].replace( /["']/g, '' ).trim(),
			// The source's own ink. Builder colours live in inline `style` that
			// sanitisation drops, so the computed value is the only surviving copy.
			color: style.color,
			// A builder can deliberately NARROW a heading (jayainc's services title
			// is `max-width: 473px` inside a 640px column, so it wraps to three
			// lines). Without the fact the rebuild renders it full-width, two lines,
			// and the band's pinned height shows the shortfall as dead space.
			maxWidth: style.maxWidth,
			// The heading/paragraph RHYTHM. A builder writes it in the vendor sheet
			// (Flatsome's box headings are `margin: 0.1em 0`), and an UNCLASSSED
			// heading has no class for a box fact to hang on — so the rebuild fell back
			// to the template's prose defaults and every tile grew.
			marginTop: style.marginTop,
			marginBottom: style.marginBottom,
		};
	};
	const facts: Record<
		string,
		{
			containerWidth: number;
			containerPadX: number;
			containerPadTop: number;
			containerPadBottom: number;
			containerInner: boolean;
			containerFlush: boolean;
			headings: Record< string, BandTypeProperties >;
			body?: BandTypeProperties;
		}
> = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		let element = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		// The same column → band promotion the box pass uses: a source anchor can
		// sit on a `wpb_column`.
		if ( input.kind === 'source' && element && COLUMN.test( element.getAttribute( 'class' ) ?? '' ) ) {
			let row: Element | null = null;
			for ( let up = element.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					element = up;
					row = null;
					break;
				}
				if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
					row = up;
				}
			}
			if ( row ) {
				element = row;
			}
		}
		if ( ! element ) {
			continue;
		}
		// The band's inner container: `.container` boxes it, `.container-fluid` is
		// the viewport. Elementor's `.elementor-container` (and the 4.x
		// `.e-con-inner`) is the element that actually boxes its columns — without
		// it the SECTION itself was measured, so every band looked full-width
		// (jayainc's services band reported 1440 where its own container is the
		// same but the products band's cap is real). The CONTENT width is what the
		// columns get, so the band's own gutters are subtracted — and recorded,
		// because the rebuild needs them as its own `--ds-pad-x` (a constant was
		// wrong at every viewport but desktop).
		// The band's content container: the WIDEST `.container`/`.row` it owns,
		// not the first one in document order. A builder nests rows inside
		// columns (Flatsome's banner grids, WPBakery's inner rows), and the
		// first match is routinely a narrow inner row — monicarajiv.com's
		// accommodations band measured 438px against the source's own 1050px
		// row, which then clamped the rebuilt band to a strip.
		const containerPool = [
			...Array.from( element.querySelectorAll( '.container, .container-fluid' ) ),
			...Array.from( element.querySelectorAll( '.row, .vc_row, .wpb_row' ) ),
		];
		const widest = containerPool.reduce< { node: Element | null; width: number } >(
			( best, node ) => {
				const width = node.getBoundingClientRect().width;
				return width > best.width ? { node, width } : best;
			},
			{ node: null, width: 0 }
		);
		const container = widest.node ?? element;
		// Only a DESCENDANT container is a distinct inset. When the band itself is
		// the container, its padding already reaches the rebuild through the
		// measured band padding, and emitting it again would double the gutter.
		const containerInner = container !== element;
		const containerStyle = getComputedStyle( container );
		const padLeft = parseFloat( containerStyle.paddingLeft ) || 0;
		const padRight = parseFloat( containerStyle.paddingRight ) || 0;
		const containerWidth = Math.round(
			container.getBoundingClientRect().width - padLeft - padRight
		);
		const containerPadX = Math.round( Math.max( padLeft, padRight ) * 100 ) / 100;
		// The container's BLOCK padding. A builder insets the copy with
		// `e-con-inner { padding: 60px 0 80px }` rather than the band, so a rebuild
		// that reads only the band's own padding starts the copy 60–80px high
		// (eca.directory's benefits band, 2026-11-25).
		const containerPadTop = Math.round( ( parseFloat( containerStyle.paddingTop ) || 0 ) * 100 ) / 100;
		const containerPadBottom = Math.round( ( parseFloat( containerStyle.paddingBottom ) || 0 ) * 100 ) / 100;
		// Does the band's own grid cancel that gutter? A Bootstrap-family `.row`
		// carries a NEGATIVE horizontal margin that pulls its columns back out over
		// the container's padding. The rebuild's stylesheet never defines `.row`, so
		// it must compensate with a flush section — measuring the sign is the only
		// faithful way to know (Brando/Bootstrap: yes; a plain flex theme: no).
		const firstChild = containerInner ? container.firstElementChild : null;
		const childMarginLeft = firstChild
			? parseFloat( getComputedStyle( firstChild ).marginLeft ) || 0
			: 0;
		const containerFlush = firstChild !== null && childMarginLeft < 0;
		const headings: Record< string, BandTypeProperties > = {};
		for ( const tag of [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ] ) {
			const nodes = Array.from( element.querySelectorAll( tag ) ).filter(
				( node ) => ! node.closest( 'form' ) && ( node.textContent ?? '' ).trim().length > 0
			);
			if ( nodes.length === 0 ) {
				continue;
			}
			// The LARGEST rendered instance is the band's claim on that level.
			let best = nodes[ 0 ];
			let bestSize = parseFloat( getComputedStyle( nodes[ 0 ] ).fontSize ) || 0;
			for ( const node of nodes ) {
				const size = parseFloat( getComputedStyle( node ).fontSize ) || 0;
				if ( size > bestSize ) {
					best = node;
					bestSize = size;
				}
			}
			headings[ tag ] = fact( best );
		}
		// The body scale is the MOST COMMON paragraph size — an intro can be set
		// larger than the band's body copy.
		let body: BandTypeProperties | undefined;
		const paragraphs = Array.from( element.querySelectorAll( 'p' ) ).filter(
			( node ) => ! node.closest( 'form' ) && ( node.textContent ?? '' ).trim().length > 20
		);
		if ( paragraphs.length > 0 ) {
			const counts = new Map< string, number >();
			for ( const node of paragraphs ) {
				const size = getComputedStyle( node ).fontSize;
				counts.set( size, ( counts.get( size ) ?? 0 ) + 1 );
			}
			const common = Array.from( counts.entries() ).sort( ( a, b ) => b[ 1 ] - a[ 1 ] )[ 0 ][ 0 ];
			const sampled = paragraphs.find( ( node ) => getComputedStyle( node ).fontSize === common );
			if ( sampled ) {
				body = fact( sampled );
			}
		}
		// The band's TITLE is the LARGEST heading it renders, and its EYEBROW is a
		// clearly smaller heading stacked ABOVE that title in the SAME lane.
		//
		// The classifier can only read tag level, so its kicker heuristic gives up on
		// a kicker longer than six words and promotes the sentence to title.
		// virtuallysrilanka's hardware band is exactly that: a 14px all-caps
		// sentence above a 42px `SUPPORTED HARDWARE`, rebuilt with the sentence set
		// at 42px and the real title demoted to body copy. Rendered size is the only
		// signal that separates the two, and only the browser has it.
		const headingNodes = Array.from(
			element.querySelectorAll( 'h1,h2,h3,h4,h5,h6' )
		).filter(
			( node ) =>
				! node.closest( 'form' ) && ( node.textContent ?? '' ).trim().length > 0
		);
		let titleNode: Element | undefined;
		let titlePx = 0;
		for ( const node of headingNodes ) {
			const px = parseFloat( getComputedStyle( node ).fontSize ) || 0;
			if ( px > titlePx ) {
				titlePx = px;
				titleNode = node;
			}
		}
		let eyebrow: ( BandTypeProperties & { text: string; level?: number } ) | undefined;
		if ( titleNode ) {
			// The LANE is the nearest builder column. Two headings in DIFFERENT
			// columns are column headings (virtuallysrilanka's services band), never an
			// eyebrow/title stack — and painting one over the other would be a lie.
			const laneOf = ( node: Element ): Element | null =>
				node.closest( '.elementor-column, .e-con' );
			const titleLane = laneOf( titleNode );
			const titleTop = titleNode.getBoundingClientRect().top;
			let bestTop = -Infinity;
			for ( const node of headingNodes ) {
				if ( node === titleNode || laneOf( node ) !== titleLane ) {
					continue;
				}
				const px = parseFloat( getComputedStyle( node ).fontSize ) || 0;
				// "Clearly smaller": a sibling heading at the title's own size is a
				// second title (a two-line hero), not a label.
				if ( px <= 0 || px >= titlePx * 0.8 ) {
					continue;
				}
				const top = node.getBoundingClientRect().top;
				if ( top >= titleTop || top <= bestTop ) {
					continue;
				}
				bestTop = top;
				eyebrow = {
					...fact( node ),
					text: ( node.textContent ?? '' ).trim().replace( /\s+/g, ' ' ),
					level: Number( ( node.tagName || 'H6' ).slice( 1 ) ),
				};
			}
		}
		facts[ id ] = {
			containerWidth,
			containerPadX,
			containerPadTop,
			containerPadBottom,
			containerInner,
			containerFlush,
			headings,
			...( body ? { body } : {} ),
			...( titleNode
				? { titleText: ( titleNode.textContent ?? '' ).trim().replace( /\s+/g, ' ' ) }
				: {} ),
			...( eyebrow ? { eyebrow } : {} ),
		};
	}
	return facts;
}

/** The typography properties a device override may carry. */
const TYPE_PROPERTIES = [
	'size',
	'weight',
	'lineHeight',
	'letterSpacing',
	'transform',
	'align',
	'color',
	// The heading/paragraph rhythm. A builder scales it per device along with the
	// type (a 0.67em margin on a 55px hero is not the same gap on a 22px phone),
	// so it belongs in the per-device diff.
	'marginTop',
	'marginBottom',
] as const;

/** One class's measured box, as resolved declarations. */
export interface MeasuredBox {
	/** `padding` shorthand in px, when consistent across instances. */
	pad?: string;
	/** `margin` shorthand in px, when consistent across instances. */
	mar?: string;
	/** An explicitly-sized replaced element's height (a cropped source image). */
	height?: string;
	/**
	 * The `color` this class OVERRIDES on its element — recorded only when the
	 * class paints the text a colour other than the one it inherits, and only
	 * when every instance of the class in the band agrees.
	 *
	 * A builder declares text ink in its stylesheet (`ul.medium-gray-text {
	 * color:#929292 }`) and the sanitizer ships the class name without the
	 * vendor sheet, so the rebuilt copy inherits the panel's colour instead
	 * (virtuallyjamaica's four grey service bullets rendered white). An
	 * INHERITED colour is not a fact about the class and is never recorded, so
	 * restating it can never fight the parent that legitimately sets it.
	 */
	color?: string;
	/**
	 * A VISIBLE border, as a CSS shorthand (`2px solid rgba(0, 0, 0, 0.1)`), when
	 * all four sides agree.
	 *
	 * A border changes the rendered box: Flatsome frames a section title with a
	 * 2px hairline, and a rebuild without it is 4px narrow and 4px short at every
	 * breakpoint — inside a band whose height is otherwise exact, so no gate saw
	 * it (monicarajiv, 2026-11-20). A PER-SIDE border is not recorded: one
	 * shorthand cannot carry four different sides, and a wrong rule is worse
	 * than the template default.
	 */
	border?: string;
	/**
	 * The type this class DECLARES on its own element — a value that differs from
	 * what it inherits, which is the only thing a class fact can honestly claim.
	 *
	 * A band can hold two `h1`s that are styled apart by a class: Flatsome puts the
	 * accent line in `.alt-font` (Dancing Script, no caps, 1.3 leading) beside the
	 * real heading (Karma, uppercase, 1.2). The band's tag fact can only describe
	 * ONE of them, so the accent shipped in capitals with the heading's leading
	 * (monicarajiv's salon band, 2026-11-21). A class fact outranks the tag fact,
	 * so the outlier re-states itself.
	 *
	 * Recorded only when the computed value DIFFERS from the parent's: an
	 * inherited value says nothing about the class, and re-stating it would fight
	 * whatever legitimately sets it.
	 */
	fontSize?: string;
	lineHeight?: string;
	textTransform?: string;
	letterSpacing?: string;
}

/**
 * One band's measured boxes at the CURRENT viewport, keyed by class.
 *
 * Module scope on purpose: Playwright serialises the function, so it can close
 * over nothing. Called once per device by `measureBandFacts`.
 *
 * Why measure instead of transcribing the builder's spacing classes: Brando's
 * numeric scale is not a ladder (`margin-four-bottom` is 7.8px on an icon and
 * 21.6px on a paragraph) and its responsive variants are not the values their
 * names state at every width (`padding-four-all` is 3.4rem on desktop but
 * `40px 15.5938px` at 390px). The computed box is the only faithful source.
 *
 * Only classes that resolve to the SAME padding/margin on every instance in the
 * band are recorded — a shared class used at two sizes gets no rule rather than
 * an arbitrary one. Brando's per-column/per-module hashes appear once, so the
 * column padding the rebuild otherwise loses is always captured.
 */
export function collectBandBoxFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record<
	string,
	{
		boxes: Record< string, MeasuredBox >;
		media: Record< string, MeasuredBox >;
		mediaPosition?: string;
		/**
		 * Classes whose padding was DROPPED because the same token measured
		 * differently on a scaffolding row and on a content module.
		 *
		 * This is the shape of defect that silently doubles a band: the class rule
		 * is band-wide, so whichever box survived would be painted onto every
		 * element carrying the token. Reporting the drop makes the missing rule
		 * visible instead of leaving a rebuild to discover it as a height drift.
		 */
		ambiguous?: string[];
	}
> {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
	const round = ( value: string ): number => {
		const number = parseFloat( value );
		return Number.isFinite( number ) ? Math.round( number * 100 ) / 100 : 0;
	};
	// Units are mandatory: `padding:57.59 57.59 57.59 57.59` is an INVALID
	// declaration and the browser drops it silently, which is how the measured
	// column padding refilled nothing at all on the first pass.
	const px = ( value: string ): string => `${ round( value ) }px`;
	const boxesOf = ( node: Element ): string =>
		[ 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ]
			.map( ( side ) => px( getComputedStyle( node )[ side as 'paddingTop' ] ) )
			.join( ' ' );
	const marginsOf = ( node: Element ): string =>
		[ 'marginTop', 'marginRight', 'marginBottom', 'marginLeft' ]
			.map( ( side ) => px( getComputedStyle( node )[ side as 'marginTop' ] ) )
			.join( ' ' );
	/**
	 * A uniform, VISIBLE border as a shorthand, or `''`.
	 *
	 * Four sides must agree on width, style AND colour: a shorthand cannot express
	 * `border-bottom` alone, and emitting the wrong one would draw a frame the
	 * source never had. A zero-width or `none` side is not a border.
	 */
	const borderOf = ( node: Element ): string => {
		const style = getComputedStyle( node );
		const sides = [ 'Top', 'Right', 'Bottom', 'Left' ] as const;
		const width = style[ `border${ sides[ 0 ] }Width` ];
		const line = style[ `border${ sides[ 0 ] }Style` ];
		const ink = style[ `border${ sides[ 0 ] }Color` ];
		if ( ! width || parseFloat( width ) === 0 || line === 'none' || line === 'hidden' ) {
			return '';
		}
		for ( const side of sides ) {
			if (
				style[ `border${ side }Width` ] !== width ||
				style[ `border${ side }Style` ] !== line ||
				style[ `border${ side }Color` ] !== ink
			) {
				return '';
			}
		}
		return `${ px( width ) } ${ line } ${ ink }`;
	};
	/**
	 * The type this node DECLARES versus what it inherits, or `undefined` for each
	 * property it merely inherits.
	 *
	 * TEXT-LEVEL elements only. A wrapper (`div.text-box`, `.banner-layer`, `.x50`)
	 * also inherits a size that differs from its parent's, but re-stating it there
	 * buys nothing and hands the rule a chance to outrank something real. What a
	 * class fact is for is the OUTLIER: a heading or paragraph whose class styles
	 * it apart from the band's tag fact (`.alt-font` in the salon band).
	 *
	 * A computed `line-height` is px, so a node that keeps the parent's RATIO but
	 * changes its font-size reports both as different — correct: a class fact must
	 * carry the resolved leading it actually paints.
	 */
	const TEXT_LEVEL = /^(h[1-6]|p|a|span|strong|em|b|i|small|li|blockquote|figcaption|button|label)$/i;
	const ownTypeOf = ( node: Element ): { size?: string; leading?: string; transform?: string; tracking?: string } => {
		const parent = node.parentElement;
		if ( ! parent || ! TEXT_LEVEL.test( node.tagName ) ) {
			return {};
		}
		const style = getComputedStyle( node );
		const inherited = getComputedStyle( parent );
		// Did this element declare ANY type of its own? If not, the class says
		// nothing and its type is whatever it inherits — a fact that would fight
		// the band's tag rule for no reason.
		const declares =
			style.fontSize !== inherited.fontSize ||
			style.lineHeight !== inherited.lineHeight ||
			style.textTransform !== inherited.textTransform ||
			style.letterSpacing !== inherited.letterSpacing;
		if ( ! declares ) {
			return {};
		}
		// Complete, not partial: a class that changes its size also states the
		// transform and tracking it ends up with. `.alt-font` differs from its
		// parent only in SIZE, yet it must say `text-transform:none` or the band's
		// `h1{text-transform:uppercase}` still paints the accent in capitals.
		return {
			size: style.fontSize,
			leading: style.lineHeight,
			transform: style.textTransform,
			tracking: style.letterSpacing,
		};
	};
	// The Bootstrap grid is a COUPLED set: `.container-fluid` carries 15px of
	// side padding that `.row`'s -15px margin cancels. Restating one half without
	// the other shrinks the band (virtuallyjamaica's #wifi rendered 1376px wide
	// against the source's 1440 and grew 52px tall). The template owns the outer
	// grid, so the measured sheet restates the COLUMN and module boxes — which is
	// where the source's layout actually lives — and leaves the scaffolding alone.
	const SCAFFOLDING = /(^|\s)(container|container-fluid|row|vc_row|wpb_row|vc_row-fluid)(\s|$)/;
	// A CONTENT module can carry the grid utility too: Flatsome writes
	// `<div class="container section-title-container">`, and skipping the whole
	// node lost its own box (a 26.64px bottom margin the rebuild never had).
	// The scaffolding TOKENS are still excluded — `.container` is seen on pure
	// wrappers elsewhere, so it resolves to ambiguous and is dropped anyway.
	const CONTENT_MODULE = /(^|\s)(section-title-container|section-title|icon-box|icon-box-text|text-box)(\s|$)/;
	const out: Record<
		string,
		{
			boxes: Record< string, MeasuredBox >;
			media: Record< string, MeasuredBox >;
			mediaPosition?: string;
			ambiguous?: string[];
		}
	> = {};
	for ( const id of input.ids ) {
		// The band root — same ladder as `collectBandTypeFacts`, duplicated because
		// Playwright ships this function's source without any module scope.
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		let element = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		if ( input.kind === 'source' && element && COLUMN.test( element.getAttribute( 'class' ) ?? '' ) ) {
			let row: Element | null = null;
			for ( let up = element.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					element = up;
					row = null;
					break;
				}
				if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
					row = up;
				}
			}
			if ( row ) {
				element = row;
			}
		}
		if ( ! element ) {
			continue;
		}
		// class → the distinct values seen. Box facts and MEDIA heights are kept
		// apart on purpose: a class can sit on an image AND on a paragraph
		// (`padding-six-lr` does both), and a cropped image's fixed height applied
		// to the paragraph made it 712px tall (virtuallyjamaica, 2026-11-11).
		//
		// `onModule` records whether the class was seen on a NON-scaffolding node.
		// Every node is counted for CONSISTENCY, including the rows the facts are
		// not recorded from: Flatsome's `hide-for-small` sits on both a `.row`
		// (padding 0) and a `.banner` (padding 420px). Skipping the row before
		// counting left the class looking consistent and emitted
		// `.hide-for-small{padding-top:420px}` — which then gave every one of the
		// six elements carrying that class a 420px pad and doubled the band.
		const seen = new Map<
			string,
			{
				pads: Set< string >;
				mars: Set< string >;
				colors: Set< string >;
				borders: Set< string >;
				types: Map< string, Set< string > >;
				onModule: boolean;
				onScaffold: boolean;
			}
		>();
		const mediaHeights = new Map< string, Set< string > >();
		// The source's own crop anchor. A builder photo layer is `object-fit: cover`
		// plus an `object-position` written in a `<style>` block sanitisation drops
		// (Flatsome's hero is `63% 90%`), so copying the markup without this fact
		// re-crops every photo to the centre (monicarajiv.com, 2026-11-11).
		const mediaPositions = new Map< string, number >();
		// Computed ink, cached: siblings share a parent and this pass already
		// resolves style four times per node.
		const colorCache = new Map< Element, string >();
		const colorOf = ( target: Element | null ): string => {
			if ( ! target ) {
				return '';
			}
			const cached = colorCache.get( target );
			if ( cached !== undefined ) {
				return cached;
			}
			const value = getComputedStyle( target ).color;
			colorCache.set( target, value );
			return value;
		};
		for ( const node of Array.from( element.querySelectorAll( '*' ) ) ) {
			const classes = ( node.getAttribute( 'class' ) ?? '' ).split( /\s+/ ).filter( Boolean );
			if ( classes.length === 0 ) {
				continue;
			}
			const classAttribute = node.getAttribute( 'class' ) ?? '';
			const scaffolding = SCAFFOLDING.test( classAttribute ) && ! CONTENT_MODULE.test( classAttribute );
			const pad = boxesOf( node );
			const mar = marginsOf( node );
			const border = borderOf( node );
			const ownType = ownTypeOf( node );
			// The class's OWN ink: a colour that differs from the one the node
			// inherits. An inherited colour says nothing about the class (the parent
			// already painted it), so it is recorded as the empty string and a class
			// that overrides on one instance but inherits on another gets no rule.
			const nodeColor = colorOf( node );
			const parentColor = colorOf( node.parentElement );
			const ownColor = parentColor && nodeColor !== parentColor ? nodeColor : '';
			// A replaced element the source CROPS: its rendered aspect disagrees with
			// the file's. Recording the height is how the rebuild keeps the source's
			// band height when it swaps in a differently-sized rendition.
			let height: string | undefined;
			if ( node.tagName === 'IMG' ) {
				const img = node as HTMLImageElement;
				const rect = img.getBoundingClientRect();
				const imgStyle = getComputedStyle( img );
				const natural = img.naturalHeight / ( img.naturalWidth || 1 );
				const rendered = rect.height / ( rect.width || 1 );
				// A FILL image has no height of its own: `object-fit: cover` inside an
				// absolutely-positioned, inset-0 wrapper (Flatsome's `.banner-bg.fill`)
				// derives it from the container, which is `100vh` on a full-height
				// banner. Its rendered aspect therefore disagrees with the file's on
				// EVERY measurement, but the mismatch is a container fact, not a crop.
				// Baking the analyze-time px freezes a viewport-derived height — the
				// rebuild then fills 900px of a 1277px banner (monicarajiv hero,
				// 2026-11-15). The `height: 100%` shim is the correct rule here.
				const host = img.parentElement;
				const hostRect = host ? host.getBoundingClientRect() : null;
				const fillsHost =
					!! host &&
					!! hostRect &&
					imgStyle.objectFit === 'cover' &&
					getComputedStyle( host ).position === 'absolute' &&
					rect.height > 0 &&
					Math.abs( hostRect.height - rect.height ) < 1;
				if ( rect.height > 0 && img.naturalWidth > 0 && ! fillsHost && Math.abs( natural - rendered ) > 0.02 ) {
					height = `${ round( String( rect.height ) ) }px`;
				}
				// A cropped cover image carries the source's crop anchor.
				if ( rect.height > 0 && rect.width > 0 && imgStyle.objectFit === 'cover' ) {
					const position = imgStyle.objectPosition || '50% 50%';
					mediaPositions.set( position, ( mediaPositions.get( position ) ?? 0 ) + 1 );
				}
			}
			for ( const name of classes ) {
				if ( ! seen.has( name ) ) {
					seen.set( name, {
						pads: new Set(),
						mars: new Set(),
						colors: new Set(),
						borders: new Set(),
						types: new Map(),
						onModule: false,
						onScaffold: false,
					} );
				}
				const entry = seen.get( name ) as {
					pads: Set< string >;
					mars: Set< string >;
					colors: Set< string >;
					borders: Set< string >;
					types: Map< string, Set< string > >;
					onModule: boolean;
					onScaffold: boolean;
				};
				entry.pads.add( pad );
				entry.mars.add( mar );
				entry.colors.add( ownColor );
				entry.borders.add( border );
				for ( const [ property, value ] of Object.entries( ownType ) ) {
					if ( typeof value !== 'string' || value === '' ) {
						continue;
					}
					if ( ! entry.types.has( property ) ) {
						entry.types.set( property, new Set() );
					}
					( entry.types.get( property ) as Set< string > ).add( value );
				}
				if ( scaffolding ) {
					entry.onScaffold = true;
				} else {
					entry.onModule = true;
				}
				if ( height && ! scaffolding ) {
					// Recorded against the class but emitted as `img.<class>` ONLY — a
					// class shared with a paragraph must never carry the image's height.
					if ( ! mediaHeights.has( name ) ) {
						mediaHeights.set( name, new Set() );
					}
					( mediaHeights.get( name ) as Set< string > ).add( height );
				}
			}
		}
		const facts: Record< string, MeasuredBox > = {};
		const ambiguous: string[] = [];
		for ( const [ name, entry ] of seen ) {
			// A class that only ever appears on scaffolding (a row, a container) is
			// the template's business, not a measured fact.
			if ( ! entry.onModule ) {
				continue;
			}
			const box: MeasuredBox = {};
			const pad = [ ...entry.pads ][ 0 ];
			// ZERO IS A FACT, not noise: the source's `margin: 0` on a heading must
			// outrank the template's prose default, otherwise the rebuilt heading
			// carries 17px of margin the source never had. Only an INCONSISTENT
			// class is dropped.
			if ( entry.pads.size === 1 ) {
				box.pad = pad;
			} else if ( entry.onScaffold ) {
				// Dropped, and the drop is worth naming: the same token sizing both a
				// row and a module is exactly how a band-wide class rule ends up
				// painting one element's padding onto every other one.
				ambiguous.push( name );
			}
			const mar = [ ...entry.mars ][ 0 ];
			if ( entry.mars.size === 1 ) {
				box.mar = mar;
			}
			const color = [ ...entry.colors ][ 0 ];
			if ( entry.colors.size === 1 && color ) {
				box.color = color;
			}
			// Only a border every instance AGREES on, and only a visible one: an
			// empty string is “no border”, which is the template default and needs
			// no rule.
			const border = [ ...entry.borders ][ 0 ];
			if ( entry.borders.size === 1 && border ) {
				box.border = border;
			}
			// A type the class declares on every instance that carries it. One
			// dissenting instance means the token is not the cause, so the fact is
			// dropped — the same rule every other box property follows.
			for ( const [ property, values ] of entry.types ) {
				if ( values.size !== 1 ) {
					continue;
				}
				const value = [ ...values ][ 0 ];
				if ( property === 'size' ) {
					box.fontSize = value;
				} else if ( property === 'leading' ) {
					box.lineHeight = value;
				} else if ( property === 'transform' ) {
					box.textTransform = value;
				} else if ( property === 'tracking' ) {
					box.letterSpacing = value;
				}
			}
			if ( Object.keys( box ).length > 0 ) {
				facts[ name ] = box;
			}
		}
		const media: Record< string, MeasuredBox > = {};
		for ( const [ name, heights ] of mediaHeights ) {
			if ( heights.size === 1 ) {
				media[ name ] = { height: [ ...heights ][ 0 ] };
			}
		}
		out[ id ] = {
			boxes: facts,
			media,
			// Default is not a fact: the rebuild already centres.
			...( mediaPositions.size > 0
				? ( () => {
						const [ best ] = [ ...mediaPositions.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] );
						return best && best[ 0 ] !== '50% 50%' ? { mediaPosition: best[ 0 ] } : {};
				  } )()
				: {} ),
			...( ambiguous.length > 0 ? { ambiguous: ambiguous.sort() } : {} ),
		};
	}
	return out;
}

/**
 * Merge the per-device element lists into one entry per structural path.
 *
 * Desktop is the base; a device whose height differs becomes an override, so a
 * band whose tiles are 900px tall on desktop and 700px on a phone carries both
 * without recording a redundant map for the common case.
 */
export function mergeElementFacts(
	desktop?: Array< { path: string; bg?: string; veil?: string; height?: number; width?: number } >,
	tablet?: Array< { path: string; bg?: string; veil?: string; height?: number; width?: number } >,
	mobile?: Array< { path: string; bg?: string; veil?: string; height?: number; width?: number } >
): ForgeBandElement[] | undefined {
	if ( ! desktop || desktop.length === 0 ) {
		return undefined;
	}
	const byPath = new Map< string, ForgeBandElement >();
	for ( const fact of desktop ) {
		byPath.set( fact.path, {
			path: fact.path,
			...( fact.bg ? { bg: fact.bg } : {} ),
			...( fact.veil ? { veil: fact.veil } : {} ),
			...( typeof fact.height === 'number' ? { height: fact.height } : {} ),
			...( typeof fact.width === 'number' ? { width: fact.width } : {} ),
		} );
	}
	for ( const [ device, list ] of [
		[ 'tablet', tablet ],
		[ 'mobile', mobile ],
	] as const ) {
		for ( const fact of list ?? [] ) {
			const entry = byPath.get( fact.path );
			if ( ! entry ) {
				continue;
			}
			// Height and width merge the same way: keep the desktop value and
			// record a per-device override only where the source changes it.
			for ( const key of [ 'height', 'width' ] as const ) {
				const value = fact[ key ];
				if ( typeof value !== 'number' ) {
					continue;
				}
				const current = entry[ key ];
				const base = typeof current === 'number' ? current : current?.desktop;
				if ( value === base ) {
					continue;
				}
				entry[ key ] = {
					...( typeof current === 'object' ? current : current ? { desktop: current } : {} ),
					[ device ]: value,
				};
			}
		}
	}
	return [ ...byPath.values() ];
}

/**
 * Measure the header's labelled CTA pills (“Try Demo”, “Sign In”) as the
 * browser paints them.
 *
 * The stylesheet harvest reads DECLARATIONS: it resolves a builder var against
 * the first `--e-global-color-primary` it finds, and Elementor scopes a button's
 * colour to a rule that may live in a stylesheet the harvest never fetched.
 * eca.directory's accent pill came back `#d9534f` (a foreign Bootstrap red)
 * beside a correctly-resolved dark pill. Computed styles are the only faithful
 * source, exactly as they are for the nav's type and the footer's size.
 *
 * Desktop viewport on purpose: a builder hides conversion controls on phones
 * (`elementor-hidden-mobile`) and a hidden control measures 0×0.
 */
export async function measureHeaderActions( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeMeasuredHeaderAction[] > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		const actions = await page.evaluate( () => {
			const alphaOf = ( value: string ): number => {
				const match = /rgba?\(([^)]+)\)/.exec( value );
				if ( ! match ) {
					return value === 'transparent' ? 0 : 1;
				}
				const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() ).filter( Boolean );
				return parts.length >= 4 ? Number( parts[ 3 ] ) : 1;
			};
			// The profile stores colours as `#rrggbb` (the token/contrast passes
			// parse hex only), so an OPAQUE computed `rgb()` collapses here. A
			// translucent ink keeps its `rgba()` form — the alpha is the look.
			const toHex = ( value: string ): string => {
				const match = /rgba?\(([^)]+)\)/.exec( value );
				if ( ! match ) {
					return value;
				}
				const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() ).filter( Boolean );
				if ( parts.length >= 4 && Number( parts[ 3 ] ) < 0.95 ) {
					return value;
				}
				const channels = parts.slice( 0, 3 ).map( ( channel ) => Math.max( 0, Math.min( 255, Math.round( parseFloat( channel ) ) ) ) );
				return `#${ channels.map( ( channel ) => channel.toString( 16 ).padStart( 2, '0' ) ).join( '' ) }`;
			};
			// A gradient is a surface only when every stop is opaque: Elementor's
			// hover shade (`rgba(0,0,0,.35)` → transparent) is an overlay, and the
			// flat background-colour beneath it is the pill.
			const gradientIsSurface = ( image: string ): boolean => {
				if ( ! image || image === 'none' ) {
					return false;
				}
				if ( image.includes( 'url(' ) ) {
					return true;
				}
				const stops = image.match( /rgba?\([^)]+\)/g ) ?? [];
				return stops.length > 0 && stops.every( ( stop ) => alphaOf( stop ) >= 0.95 );
			};
			const header = document.querySelector( 'header, #masthead, #header, .site-header, .elementor-location-header, nav' );
			if ( ! header ) {
				return [];
			}
			const out: Array< {
				text: string;
				href?: string;
				fill?: string;
				ink?: string;
				hideMobile?: boolean;
				style?: { padding?: string; radius?: string; size?: string; weight?: string; transform?: string };
			} > = [];
			for ( const node of header.querySelectorAll( 'a, button' ) ) {
				const classes = typeof node.className === 'string' ? node.className : '';
				if ( ! /(?:^|\s)(?:elementor-button|btn|button|aux-button)(?:\s|$)/.test( classes ) ) {
					continue;
				}
				const text = ( node.textContent || '' ).replace( /\s+/g, ' ' ).trim();
				if ( ! text || out.some( ( action ) => action.text === text ) ) {
					continue;
				}
				const rect = node.getBoundingClientRect();
				const style = getComputedStyle( node );
				if ( rect.width < 1 || rect.height < 1 || style.visibility === 'hidden' || style.display === 'none' ) {
					continue;
				}
				const action: ( typeof out )[ number ] = { text };
				const href = node.getAttribute( 'href' );
				if ( href ) {
					action.href = href;
				}
				if ( alphaOf( style.backgroundColor ) >= 0.95 ) {
					action.fill = toHex( style.backgroundColor );
				} else if ( gradientIsSurface( style.backgroundImage ) ) {
					action.fill = style.backgroundImage;
				}
				if ( style.color && alphaOf( style.color ) >= 0.5 ) {
					action.ink = toHex( style.color );
				}
				const box: NonNullable< ( typeof out )[ number ][ 'style' ] > = {};
				const sides = [ style.paddingTop, style.paddingRight, style.paddingBottom, style.paddingLeft ];
				if ( new Set( sides ).size <= 2 ) {
					box.padding = sides[ 0 ] === sides[ 1 ] ? sides[ 0 ] : `${ sides[ 0 ] } ${ sides[ 1 ] }`;
				}
				if ( style.borderRadius && style.borderRadius !== '0px' ) {
					box.radius = style.borderRadius;
				}
				if ( style.fontSize ) {
					box.size = style.fontSize;
				}
				if ( style.fontWeight ) {
					box.weight = style.fontWeight;
				}
				if ( style.textTransform && style.textTransform !== 'none' ) {
					box.transform = style.textTransform;
				}
				if ( Object.keys( box ).length > 0 ) {
					action.style = box;
				}
				out.push( action );
				if ( out.length >= 2 ) {
					break;
				}
			}
			return out;
		} );
		// A builder hides its conversion pills on phones (`elementor-hidden-mobile`,
		// a `.hide-sm` utility). Measured at desktop only, the rebuild rendered them
		// at 390px too and the header row overflowed (eca.directory's “Try De…”).
		// One extra viewport records the fact instead of guessing it.
		if ( actions.length > 0 ) {
			await page.setViewportSize( { width: 390, height: 844 } );
			await page.waitForTimeout( 400 );
			const visibleMobile = await page.evaluate( ( texts: string[] ) => {
				const header = document.querySelector( 'header, #masthead, #header, .site-header, .elementor-location-header, nav' );
				if ( ! header ) {
					return texts.map( () => false );
				}
				return texts.map( ( text ) => {
					for ( const node of header.querySelectorAll( 'a, button' ) ) {
						if ( ( node.textContent || '' ).replace( /\s+/g, ' ' ).trim() !== text ) {
							continue;
						}
						const rect = node.getBoundingClientRect();
						const style = getComputedStyle( node );
						return rect.width > 1 && rect.height > 1 && style.display !== 'none' && style.visibility !== 'hidden';
					}
					return false;
				} );
			}, actions.map( ( action ) => action.text ) );
			actions.forEach( ( action, index ) => {
				if ( visibleMobile[ index ] === false ) {
					action.hideMobile = true;
				}
			} );
		}
		return actions;
	} finally {
		await browser.close();
	}
}

/**
 * Measure each band's grid COLUMNS — the rendered height of every direct child
 * of the band's row, plus a background photo's attachment and size.
 *
 * Why this cannot be read from the markup: the sanitizer keeps the classes and
 * drops inline layout (`min-height: 700px` — layout fights the band rhythm), and
 * the vendor sheet that declared `background-attachment: fixed` never ships. A
 * rebuilt column therefore sizes to its content and its fixed photo scrolls
 * (virtuallyjamaica's HOW IT WORKS band, 2026-11-12).
 *
 * The row is found by descending single-child wrappers (`section >
 * .container-fluid > .row`) until a node has 2+ element children. The children
 * only count as COLUMNS when they sit side by side (shared top) and tile at
 * least 90% of the row's width — otherwise a content block with two paragraphs
 * would be read as a grid.
 */
/**
 * Measure the elements INSIDE each band: the surface each one paints and the
 * height a stage was pinned to (see `ForgeBandElement`).
 *
 * Class-keyed facts cannot express this — a class repeats across bands and
 * elements — but a raw band keeps the source's markup verbatim, so a
 * structural path (`div:nth-child(2) > section:nth-child(1)`) resolves to the
 * same node in the rebuild.
 *
 * Only IN-FLOW elements that paint something are recorded: a background layer
 * (`section-bg`, `banner-bg`) is positioned absolutely and drives no height,
 * and a plain text block's height is its content, not a fact. A height is
 * captured only when the element paints a photo or declares one in px — a
 * card's height follows its copy and must stay free.
 */
function collectBandElementFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record< string, Array< { path: string; bg?: string; veil?: string; height?: number } > > {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const alphaOf = ( value: string ): number => {
		const match = /rgba?\(([^)]*)\)/.exec( value );
		if ( ! match ) {
			return value && value !== 'transparent' ? 1 : 0;
		}
		const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() );
		return parts.length >= 4 ? Number.parseFloat( parts[ 3 ] ) : 1;
	};
	const segmentOf = ( element: Element ): string => {
		const tag = element.tagName.toLowerCase();
		const parent = element.parentElement;
		const index = parent ? Array.prototype.indexOf.call( parent.children, element ) + 1 : 1;
		return `${ tag }:nth-child(${ index })`;
	};
	const out: Record< string, Array< { path: string; bg?: string; veil?: string; height?: number; width?: number } > > = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		const band = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) );
		if ( ! band ) {
			continue;
		}
		const facts: Array< { path: string; bg?: string; veil?: string; height?: number; width?: number } > = [];
		const walk = ( element: Element, depth: number, prefix: string ): void => {
			if ( depth > 7 || facts.length >= 48 ) {
				return;
			}
			for ( const child of [ ...element.children ] ) {
				const path = prefix ? `${ prefix } > ${ segmentOf( child ) }` : segmentOf( child );
				const style = getComputedStyle( child );
				const rect = child.getBoundingClientRect();
				const positioned = style.position !== 'static';
				const visible = style.display !== 'none' && style.visibility !== 'hidden';
				if ( visible && rect.width >= 40 && rect.height >= 24 ) {
					const alpha = alphaOf( style.backgroundColor );
					const hasImage = style.backgroundImage !== 'none';
					const paintsColor = alpha >= 0.95;
					// A builder sizes IMAGES through CSS, never through the attributes:
					// Flatsome ships `width="1" height="1"` and puts the real box on the
					// WRAPPER. The vendor rule that did it is keyed by an `#image_*` id the
					// source re-issues between analysis and build, so it lands on nothing;
					// the wrapper’s own MEASURED width, keyed by a structural path, still
					// resolves (monicarajiv’s hero chevron: 108x72 source, 1x1 rebuild).
					const wrapsImage = /^image_/.test( child.id ) || [ ...child.classList ].includes( 'img' );
					const holdsImage = wrapsImage && child.querySelector( 'img' ) !== null;
					// A VEIL is a translucent layer over the band's photo. Its alpha sits
					// below the solid-fill gate on purpose — that gate exists so a photo
					// scrim never becomes the band surface — but dropping the layer entirely
					// left the hero unshaded (monicarajiv, 2026-11-19). Gated on the
					// convention's class so a decorative translucent tile stays unrecorded.
					const isVeil = alpha > 0 && alpha < 0.95 && [ ...child.classList ].includes( 'overlay' );
					if ( paintsColor || hasImage || holdsImage || isVeil ) {
						const fact: { path: string; bg?: string; veil?: string; width?: number; height?: number } = { path };
						if ( isVeil ) {
							fact.veil = `background-color:${ style.backgroundColor }`;
						}
						if ( holdsImage ) {
							fact.width = Math.round( rect.width );
						}
						if ( paintsColor || hasImage ) {
							fact.bg = hasImage
								? `background-image:${ style.backgroundImage.slice( 0, 400 ) }`
								: `background-color:${ style.backgroundColor }`;
						}
						// A PINNED stage keeps its box; a card follows its copy. A builder's
						// tile grid is often ABSOLUTE-positioned (Flatsome's banner mosaic
						// gives every tile `position:absolute` and sizes it from the row), so
						// position is the signal that the height is authored, not content.
						const declared =
							positioned ||
							/^\d+(\.\d+)?px$/.test( style.minHeight ) ||
							( /^\d+(\.\d+)?px$/.test( style.height ) && style.height !== 'auto' );
						if ( declared ) {
							fact.height = Math.round( rect.height );
						}
						facts.push( fact );
					}
				}
				walk( child, depth + 1, path );
			}
		};
		walk( band, 0, '' );
		// IMAGE WRAPPERS get their own pass: a builder nests an image five levels
		// deep (banner > banner-layers > text-box > text-inner > .img), past the
		// walk’s depth limit, so the hero chevron was never seen. A wrapper is
		// identifiable outright (`#image_*` or `.img`), so a direct query is both
		// cheaper and complete.
		const seenPaths = new Set( facts.map( ( fact ) => fact.path ) );
		for ( const wrapper of [ ...band.querySelectorAll( '[id^="image_"], .img' ) ] ) {
			if ( facts.length >= 48 ) {
				break;
			}
			if ( wrapper.querySelector( 'img' ) === null ) {
				continue;
			}
			const wrapperRect = wrapper.getBoundingClientRect();
			if ( wrapperRect.width < 24 || wrapperRect.height < 16 ) {
				continue;
			}
			const segments: string[] = [];
			let node: Element | null = wrapper;
			while ( node && node !== band ) {
				const parent: Element | null = node.parentElement;
				if ( ! parent ) {
					break;
				}
				segments.unshift( segmentOf( node ) );
				node = parent;
			}
			const wrapperPath = segments.join( ' > ' );
			if ( node !== band || ! wrapperPath || seenPaths.has( wrapperPath ) ) {
				continue;
			}
			seenPaths.add( wrapperPath );
			facts.push( {
				path: wrapperPath,
				width: Math.round( wrapperRect.width ),
				height: Math.round( wrapperRect.height ),
			} );
		}
		if ( facts.length > 0 ) {
			out[ id ] = facts;
		}
	}
	return out;
}

function collectBandColumnFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record< string, ForgeBandColumnFact[] > {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
	// A class token the renderer can emit as `.token`: CSS-safe and UNIQUE in
	// the band (the first tag column's hash appears once; `wpb_column` is shared
	// by every column and would style them all).
	const tokenOf = ( band: Element, column: Element ): string | undefined => {
		const tokens = [ ...column.classList ].filter( ( token ) => /^[a-zA-Z_-][a-zA-Z0-9_-]*$/.test( token ) );
		const preferred = tokens.filter( ( token ) => /column|col-|e-con|vc_col/.test( token ) );
		for ( const token of [ ...preferred, ...tokens ] ) {
			try {
				if ( band.querySelectorAll( `.${ token }` ).length === 1 ) {
					return token;
				}
			} catch {
				// Not a valid selector — try the next token.
			}
		}
		return undefined;
	};
	const out: Record< string, ForgeBandColumnFact[] > = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		let band = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		if ( input.kind === 'source' && band && COLUMN.test( band.getAttribute( 'class' ) ?? '' ) ) {
			let row: Element | null = null;
			for ( let up = band.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					band = up;
					row = null;
					break;
				}
				if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
					row = up;
				}
			}
			if ( row ) {
				band = row;
			}
		}
		if ( ! band ) {
			continue;
		}
		let row: Element = band;
		for ( let guard = 0; guard < 6 && row.children.length === 1; guard++ ) {
			row = row.children[ 0 ] as Element;
		}
		// The chain only follows SINGLE-child wrappers, but a builder nests the
		// row beside its background layer (`section > section-bg + section-content
		// > .row`), so the chain stops at the band. Resolve the row explicitly.
		if ( ! ROW.test( row.getAttribute( 'class' ) ?? '' ) ) {
			const explicit = [ ...band.querySelectorAll( '[class~="row"],[class~="row-collapse"],[class~="banner-grid"]' ) ].find(
				( node ) => node.children.length >= 2
			);
			if ( explicit ) {
				row = explicit;
			}
		}
		const laneKids = ( node: Element ): Element[] =>
			[ ...node.children ].filter( ( child ) => {
				const rect = child.getBoundingClientRect();
				const style = getComputedStyle( child );
				// Not a lane: a spacer column (see the twin filter in
				// `measureGeometry`). virtuallyjamaica's contact band ships a pair of
				// 2px-tall spacers whose heights are not a layout fact.
				//
				// Nor is an ABSOLUTELY-POSITIONED child: Elementor paints its
				// decorative blobs and shapes on `elementor-absolute` spacers beside
				// the real lanes, and counting one as a lane put a 14.8% / 85.2%
				// "split" on eca.directory's about-us hero (2026-11-25). Lanes are
				// in-flow by definition.
				return (
					rect.width >= 40 &&
					rect.height >= 8 &&
					style.display !== 'none' &&
					style.position !== 'absolute' &&
					style.position !== 'fixed'
				);
			} );
		let kids = laneKids( row );
		// A container-mode band often puts its real row one level down
		// (`… .e-con-boxed > .e-con-inner > .e-child`), so the band's own children
		// are a decorative layer plus a wrapper. Descend to the shallowest row
		// that actually has two in-flow lanes.
		if ( kids.length < 2 ) {
			const queue: Element[] = [ ...band.querySelectorAll( '[class~="e-con-inner"],[class~="elementor-container"]' ) ];
			for ( const candidate of queue ) {
				if ( candidate !== band && laneKids( candidate ).length >= 2 ) {
					row = candidate;
					kids = laneKids( candidate );
					break;
				}
			}
		}
		if ( kids.length < 2 ) {
			continue;
		}
		const rects = kids.map( ( child ) => child.getBoundingClientRect() );
		// A GRID is a row even when it STACKS (the source's `col-md-12` columns at
		// tablet/mobile): the class family proves it, and their heights still have
		// to be recorded per device or a stacked photo panel loses its box.
		//
		// A FLEX ROW of plain widgets is a row too, even with no column classes: an
		// Elementor counter row (`e-con-full` with `justify-content: space-between`)
		// lays `elementor-widget`s side by side, and without its lanes the rebuild's
		// equal cells cannot state the source's 151 / 253 / 197 / 163 distribution
		// (eca.directory's about-us stats, 2026-11-25). The tile test is what keeps
		// a background layer plus a content stage out: those do not tile.
		const rowBox = row.getBoundingClientRect();
		const sameTop = rects.every(
			( box ) => Math.abs( box.top - rects[ 0 ].top ) <= Math.max( 8, box.height * 0.25 )
		);
		const tiled = rects.reduce( ( sum, box ) => sum + box.width, 0 ) >= rowBox.width * 0.9;
		const isGrid =
			ROW.test( row.getAttribute( 'class' ) ?? '' ) ||
			kids.some(
				( child ) =>
					COLUMN.test( child.getAttribute( 'class' ) ?? '' ) || /column|e-con/i.test( child.getAttribute( 'class' ) ?? '' )
			) ||
			( /flex|grid/.test( getComputedStyle( row ).display ) && ( sameTop || tiled ) );
		// Only a GRID has columns. A band whose single-child chain lands on a
		// wrapper (Flatsome's `section > section-bg + section-content`) has two
		// "children" that happen to tile the row and share a top — they are the
		// band's background layer and its content stage, not lanes. Recording them
		// pinned both to the band's full height and every nested tile inherited it
		// (monicarajiv's 900px quadrant became 1800).
		if ( ! isGrid ) {
			continue;
		}
		const facts: ForgeBandColumnFact[] = [];
		// A lane's POSITION is recorded as a PAIR (`nth-child` + `nth-last-child`), not
		// as a bare index. `[data-section-id] .col:nth-child(1)` matches the first
		// column of EVERY row in the band: airport-transfer's four-card row put a
		// 478px floor on the two single-column rows beside it and a 766px band
		// rendered 1494px (monicarajiv, 2026-11-20). The pair names a lane in a row of
		// exactly N lanes, so a row of another shape never matches.
		//
		// The count skips nodes the sanitizer drops (`<style>`, `<script>`): a builder
		// emits `<style>` inside its rows, and counting them would offset the pair
		// against the rebuilt markup, which carries none.
		const lanes = [ ...row.children ].filter(
			( node ) => ! /^(style|script|link|template|noscript)$/i.test( node.tagName )
		);
		kids.forEach( ( child, index ) => {
			// A unique class token when the band offers one; otherwise the
			// column’s POSITION in the row. Without the fallback a band whose
			// columns share every class (`medium-6 large-6` on both) recorded no
			// columns at all, so per-column facts had nowhere to live.
			const laneIndex = lanes.indexOf( child ) + 1;
			const selector =
				tokenOf( band!, child ) ??
				`col:nth-child(${ laneIndex }):nth-last-child(${ lanes.length - laneIndex + 1 })`;
			const style = getComputedStyle( child );
			// A SOLID fill only: a photo overlay is translucent by design, and a scrim
			// is never the slab the copy sits on.
			const solidFill = ( node: Element | null ): string | undefined => {
				if ( ! node ) {
					return undefined;
				}
				const value = getComputedStyle( node ).backgroundColor;
				const match = /^rgba?\(([^)]*)\)$/i.exec( value );
				if ( ! match ) {
					return undefined;
				}
				const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() );
				const alpha = parts.length >= 4 ? Number.parseFloat( parts[ 3 ] ) : 1;
				return alpha >= 0.95 ? value : undefined;
			};
			// The lane's PAINTED layer. A builder scopes the slab rule to a wrapper
			// (Elementor paints `.elementor-element-populated`), and that wrapper is
			// not always the column's FIRST element child — a `<style>` or a link
			// wrapper can sit ahead of it, which is how virtuallysrilanka's black
			// third column and its photo column both went unrecorded. Find the first
			// FULL-SIZE painted box instead: a button or a badge inside the lane is
			// small, and must never be mistaken for the lane's own surface.
			const paintedOf = ( column: Element ): {
				fill?: string;
				image?: string;
				attachment?: string;
				size?: string;
			} => {
				const box = column.getBoundingClientRect();
				const minW = box.width * 0.8;
				const minH = box.height * 0.5;
				for ( const node of [ column, ...Array.from( column.querySelectorAll( '*' ) ) ] ) {
					if ( /^(style|script|link|template|noscript)$/i.test( node.tagName ) ) {
						continue;
					}
					const rect = node.getBoundingClientRect();
					if ( rect.width < minW || rect.height < minH ) {
						continue;
					}
					const computed = getComputedStyle( node );
					const fill = solidFill( node );
					const image = computed.backgroundImage !== 'none' ? computed.backgroundImage : undefined;
					if ( fill || image ) {
						return {
							fill,
							image,
							attachment: computed.backgroundAttachment,
							size: computed.backgroundSize,
						};
					}
				}
				return {};
			};
			const painted = paintedOf( child );
			const fact: ForgeBandColumnFact = {
				selector,
				height: Math.round( rects[ index ].height ),
				// The rendered WIDTH — the lane's share of the row. The source's three
				// services lanes are 432 / 432 / 571, not equal thirds, and a grid built
				// on the CSS `col-33` declaration renders them equal.
				width: Math.round( rects[ index ].width ),
			};
			if ( painted.fill ) {
				fact.bg = painted.fill;
			}
			// The column’s INNER padding: per column, so it cannot live in the
			// class-keyed box map.
			const inner = child.querySelector( ':scope > .col-inner' ) ?? child.querySelector( ':scope > div' );
			if ( inner ) {
				const innerPad = getComputedStyle( inner ).padding;
				if ( innerPad && ! /^0px( 0px)*$/.test( innerPad.trim() ) ) {
					fact.pad = innerPad.trim();
				}
			}
			if ( painted.image ) {
				fact.image = true;
				fact.attachment = ( painted.attachment ?? '' ).includes( 'fixed' ) ? 'fixed' : 'scroll';
				if ( painted.size && painted.size !== 'auto' ) {
					fact.size = painted.size;
				}
			}
			facts.push( fact );
		} );
		if ( facts.length >= 2 ) {
				out[ id ] = facts;
			}
		}
		return out;
	}

	/**
	 * How the band's OWN row lays its lanes out, per device (`ForgeBandRowLayout`).
	 *
	 * The column pass records each lane's rendered WIDTH. Width alone cannot say
	 * whether the lanes are side by side or stacked: two 1280px lanes inside a
	 * 1280px content column describe a COLUMN, and normalising them into a
	 * two-track grid laid eca.directory's about-us CTA beside itself and pushed
	 * the copy 319px left (2026-11-25). The row's computed `flex-direction` is the
	 * fact that settles it; `row-gap` is the space between the stacked lanes (the
	 * band's empty middle child still takes a gap, so the band height is
	 * 60 + 135 + 40 + 0 + 40 + 53 + 60).
	 *
	 * Resolves the row exactly as `collectBandColumnFacts` does, so both facts
	 * describe the same container.
	 */
	function collectBandRowLayoutFacts( input: {
		ids: string[];
		kind: 'built' | 'source';
		selectors?: Record< string, string >;
	} ): Record< string, ForgeBandRowLayout > {
		const pick = ( selector: string ): Element | null => {
			try {
				return document.querySelector( selector );
			} catch {
				return null;
			}
		};
		const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
		const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
		const out: Record< string, ForgeBandRowLayout > = {};
		for ( const id of input.ids ) {
			const candidates =
				input.kind === 'built'
					? [ `[data-section-id="${ id }"]` ]
					: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
							( value ): value is string => Boolean( value )
					  );
			let band = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
			if ( input.kind === 'source' && band && COLUMN.test( band.getAttribute( 'class' ) ?? '' ) ) {
				let parentRow: Element | null = null;
				for ( let up = band.parentElement; up; up = up.parentElement ) {
					if ( up.tagName === 'SECTION' ) {
						band = up;
						parentRow = null;
						break;
					}
					if ( ! parentRow && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
						parentRow = up;
					}
				}
				if ( parentRow ) {
					band = parentRow;
				}
			}
			if ( ! band ) {
				continue;
			}
			let row: Element = band;
			for ( let guard = 0; guard < 6 && row.children.length === 1; guard++ ) {
				row = row.children[ 0 ] as Element;
			}
			if ( ! ROW.test( row.getAttribute( 'class' ) ?? '' ) ) {
				const explicit = [ ...band.querySelectorAll( '[class~="row"],[class~="row-collapse"],[class~="banner-grid"]' ) ].find(
					( node ) => node.children.length >= 2
				);
				if ( explicit ) {
					row = explicit;
				}
			}
			const laneKids = ( node: Element ): Element[] =>
				[ ...node.children ].filter( ( child ) => {
					const rect = child.getBoundingClientRect();
					const style = getComputedStyle( child );
					return (
						rect.width >= 40 &&
						rect.height >= 8 &&
						style.display !== 'none' &&
						style.position !== 'absolute' &&
						style.position !== 'fixed'
					);
				} );
			if ( laneKids( row ).length < 2 ) {
				const queue: Element[] = [ ...band.querySelectorAll( '[class~="e-con-inner"],[class~="elementor-container"]' ) ];
				for ( const candidate of queue ) {
					if ( candidate !== band && laneKids( candidate ).length >= 2 ) {
						row = candidate;
						break;
					}
				}
			}
			if ( laneKids( row ).length < 2 ) {
				continue;
			}
			const style = getComputedStyle( row );
			const gap = Math.round( parseFloat( style.rowGap ) || 0 );
			// `normal` is the initial value for both axes; a `space-between` row and a
			// `center` stack ARE layout facts and travel with the row. Chromium
			// serialises the flow-relative keywords (`align-items: end` computes to
			// `flow-end`), so map them to the flex keywords the rebuild can emit — an
			// unknown keyword would be dropped by the browser as invalid.
			const flexKeyword = ( value: string ): string | undefined => {
				switch ( value ) {
					case 'start':
					case 'self-start':
					case 'flex-start':
						return 'flex-start';
					case 'end':
					case 'self-end':
					case 'flow-end':
					case 'flex-end':
						return 'flex-end';
					case 'center':
						return 'center';
					default:
						return undefined;
				}
			};
			const justifyRaw = style.justifyContent;
			const justify =
				justifyRaw === 'normal' || justifyRaw === 'start' || justifyRaw === 'flex-start'
					? undefined
					: [ 'space-between', 'space-around', 'space-evenly', 'center' ].includes( justifyRaw )
						? justifyRaw
						: flexKeyword( justifyRaw );
			const align = flexKeyword( style.alignItems );
			// The band's LABEL ink: a counter title (`dd` / `.elementor-counter-title`)
			// carries the source's own muted colour, which is white on a dark panel.
			const labelNode = band.querySelector( '.elementor-counter-title, dd, small' );
			const labelInk =
				labelNode && getComputedStyle( labelNode ).color !== 'rgb(0, 0, 0)'
					? getComputedStyle( labelNode ).color
					: undefined;
			out[ id ] = {
				direction: style.flexDirection === 'column' ? 'column' : 'row',
				...( gap > 0 ? { gap } : {} ),
				...( justify ? { justify } : {} ),
				...( align ? { align } : {} ),
				...( labelInk ? { labelInk } : {} ),
			};
		}
		return out;
	}

/**
 * The band's PANEL as the browser PAINTS it — the slab's own box
 * (`ForgeBandFacts.panel`).
 *
 * `collectBandColumnFacts` finds the slab through the LANE it fills, which
 * needs two lanes to read as a row. A builder can paint the slab on a column
 * whose sibling collapses to a 1px spacer: the lane pass then sees one lane,
 * records no columns, and the rebuild received the slab's COLOUR from the
 * static parse and no box at all — so it painted a full-bleed slab where the
 * source fills half the band and centres the band's heading on it
 * (virtuallysrilanka's "How it Works" red right half, 2026-11-20).
 *
 * The PAINT is the fact. A band whose content sits on ONE slab yields exactly
 * one opaque, near-full-height filled box; two or more are per-column panels
 * (the services band's red / photo / black trio), which the flat rebuilt markup
 * still cannot address, so they record nothing. A slab that spans the band
 * records nothing either — the rebuild already draws that.
 */
export function collectBandPanelFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record< string, { bg: string; width: number; bandWidth: number; x: number } > {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const out: Record< string, { bg: string; width: number; bandWidth: number; x: number } > = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		const band = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) );
		if ( ! band ) {
			continue;
		}
		const bandRect = band.getBoundingClientRect();
		if ( bandRect.width <= 0 || bandRect.height <= 0 ) {
			continue;
		}
		const solid = ( node: Element ): string | undefined => {
			const value = getComputedStyle( node ).backgroundColor;
			const match = /^rgba?\(([^)]*)\)$/i.exec( value );
			if ( ! match ) {
				return undefined;
			}
			const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() );
			const alpha = parts.length >= 4 ? Number.parseFloat( parts[ 3 ] ) : 1;
			return alpha >= 0.95 ? value : undefined;
		};
		const filled: Array< { el: Element; rect: DOMRect; bg: string } > = [];
		for ( const node of [ band, ...Array.from( band.querySelectorAll( '*' ) ) ] ) {
			if ( /^(style|script|link|template|noscript|img|svg|path|source)$/i.test( node.tagName ) ) {
				continue;
			}
			const rect = node.getBoundingClientRect();
			// A slab, not a chip: wide enough to hold the band's copy and tall
			// enough to be its stage.
			if ( rect.width < bandRect.width * 0.25 || rect.height < bandRect.height * 0.5 ) {
				continue;
			}
			const bg = solid( node );
			if ( bg ) {
				filled.push( { el: node, rect, bg } );
			}
		}
		// Nested boxes that share the same fill are ONE slab — keep the outermost.
		const slabs = filled.filter(
			( entry ) =>
				! filled.some(
					( other ) =>
						other !== entry &&
						other.bg === entry.bg &&
						other.el.contains( entry.el ) &&
						other.rect.width >= entry.rect.width &&
						other.rect.height >= entry.rect.height
				)
		);
		if ( slabs.length !== 1 ) {
			continue;
		}
		const slab = slabs[ 0 ];
		// A full-bleed slab is already what the rebuild paints.
		if ( slab.rect.width >= bandRect.width - 8 ) {
			continue;
		}
		out[ id ] = {
			bg: slab.bg,
			width: Math.round( slab.rect.width ),
			bandWidth: Math.round( bandRect.width ),
			x: Math.round( slab.rect.x - bandRect.x ),
		};
	}
	return out;
}

/**
 * The band's PAGED carousels, per device (`ForgeBandFacts.carousel`).
 *
 * A slider keeps its geometry in the vendor's JS options — `items: 5`,
 * `margin: 0`, `responsive: { 834: { items: 2 } }` — so neither the markup nor
 * the sanitized stylesheet knows how many slides are on screen. The shim had to
 * guess, and its guess (`flex: 1 1 0`, one lane of marks) is right for a logo
 * strip and wrong for a gallery: virtuallyjamaica's seven slides rendered as
 * seven 129px columns at 1440 where the source shows five 222px slides.
 *
 * `perView` is the ratio the browser resolves, rounded because Owl distributes
 * the last pixel (838 / 279 = 3.003 → 3). `gap` is measured from the slides
 * themselves: the track's `column-gap` is 0 in every builder seen so far, and
 * the visual gutter is the slide's OWN padding (a box fact). `dots` is read from
 * the source's pagination so the rebuild can reproduce it rather than invent it.
 *
 * Scope: OWL carousels, which is what both measured builders ship. Another
 * library needs its own track/slide selectors — extend `ROOT` deliberately
 * rather than widening it to `[class*="carousel"]`, which would also match
 * `.carousel-control` and the per-slide wrappers inside the same track.
 *
 * Module scope on purpose: Playwright serialises the function, so it can close
 * over nothing.
 */
export function collectBandCarouselFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record< string, ForgeBandCarouselFact[] > {
	// The slider ROOTS we can read. Owl and Elementor's Swiper publish the same
	// geometry under different class names; a logo wall is as often one as the
	// other (virtuallysrilanka's hardware band is a 7-slide Swiper that the
	// rebuild rendered as a static strip, because `.swiper` was not read at all).
	const ROOT = '.owl-carousel, .swiper';
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
	// The same unique-token rule the column collector uses: a class that appears
	// ONCE in the band, so the emitted rule cannot style a sibling.
	const tokenOf = ( band: Element, node: Element ): string | undefined => {
		const tokens = [ ...node.classList ].filter( ( token ) => /^[a-zA-Z_-][a-zA-Z0-9_-]*$/.test( token ) );
		const preferred = tokens.filter( ( token ) => /carousel|slider|gallery|owl/.test( token ) );
		for ( const token of [ ...preferred, ...tokens ] ) {
			try {
				if ( band.querySelectorAll( `.${ token }` ).length === 1 ) {
					return token;
				}
			} catch {
				// Not a valid selector — try the next token.
			}
		}
		return undefined;
	};
	const out: Record< string, ForgeBandCarouselFact[] > = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		let band = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		if ( input.kind === 'source' && band && COLUMN.test( band.getAttribute( 'class' ) ?? '' ) ) {
			let row: Element | null = null;
			for ( let up = band.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					band = up;
					row = null;
					break;
				}
				if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
					row = up;
				}
			}
			if ( row ) {
				band = row;
			}
		}
		if ( ! band ) {
			continue;
		}
		const facts: ForgeBandCarouselFact[] = [];
		for ( const root of [ ...band.querySelectorAll( ROOT ) ] ) {
			const selector = tokenOf( band, root );
			if ( ! selector ) {
				continue;
			}
			// The VIEWPORT is the carousel root (Owl's `.owl-stage-outer` only ever
			// clips it); the SLIDES live one level down when Owl has wrapped them.
			const track = root;
			const slideParent =
				root.querySelector( '.owl-stage' ) ?? root.querySelector( '.swiper-wrapper' ) ?? root;
			const slides = [ ...slideParent.children ].filter( ( child ) => {
				const rect = child.getBoundingClientRect();
				return rect.width >= 20 && getComputedStyle( child ).display !== 'none';
			} );
			const trackWidth = track.getBoundingClientRect().width;
			if ( slides.length < 2 || trackWidth < 40 ) {
				continue;
			}
			const first = slides[ 0 ].getBoundingClientRect();
			const second = slides[ 1 ].getBoundingClientRect();
			const fact: ForgeBandCarouselFact = {
				selector,
				count: slides.length,
				perView: Math.max( 1, Math.round( trackWidth / first.width ) ),
				gap: Math.max( 0, Math.round( second.left - first.right ) ),
			};
			// Owl and Elementor BOTH render pagination as a SIBLING of the track
			// (`.owl-dots` / `.swiper-pagination`), so it is searched from the parent.
			// A single dot is a "no pagination" control (one page) — recorded as-is
			// and read that way.
			const dotCount =
				( root.parentElement?.querySelectorAll( '.owl-dot' ).length ?? 0 ) +
				( root.parentElement?.querySelectorAll( '.swiper-pagination-bullet' ).length ?? 0 );
			if ( dotCount > 0 ) {
				fact.dots = dotCount;
			}
			facts.push( fact );
		}
		if ( facts.length > 0 ) {
			out[ id ] = facts;
		}
	}
	return out;
}

/**
 * The hero track's column SPLIT and the band's VERTICAL-CENTRING mechanism,
 * measured.
 *
 * The structural hero rule in the template (`:has(> div > h1):has(> div > img)`)
 * recognises the source's copy + illustration row, but its ratio was a guess
 * (`1.15fr / 0.95fr`). virtuallyjamaica's copy column is 60% of the track (691px
 * of 1152) and the illustration 40%; at the guessed ratio the H1 wrapped to four
 * lines where the source has three, which also moved the vertically-centred
 * copy. The ratio lives only in the vendor stylesheet — there is no width class
 * in the markup — so the browser is the only source.
 *
 * `centered` records the source's own centring DEVICE: a `table-cell` with
 * `vertical-align: middle` (Brando's slider) or a flex/grid container that
 * fills half the band with centred items (Elementor's `e-con`). Merely being a
 * full-height band does NOT mean the content is centred — virtuallyjamaica's
 * contact band is top-aligned under 130px of padding, and centring it moved the
 * copy 151px down.
 *
 * The split is recorded only when the track's children actually sit SIDE BY
 * SIDE: a stacked layout at the measured breakpoint is not a split. Fractions
 * are normalised to the children's own widths, so gutters and gaps cancel out.
 */
export function collectBandLayoutFacts( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record<
	string,
	{
		split?: number[];
		centered?: boolean;
		rows?: Array< { id: string; widths: number[] } >;
		copyWidth?: number;
		narrowBoxes?: Array< { parentId: string; width: number; align: 'start' | 'center' | 'end'; alignItems?: string } >;
	}
> {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const ROW = /(^|\s)(row|vc_row|wpb_row)(\s|$)|brando[_-](inner[_-])?row/;
	// The SAME structural signature the template's hero rule uses, so a measured
	// ratio always lands on the element the rule will lay out.
	const TRACK = ':is(div, section):has(> div > h1):has(> div > img)';
	const out: Record<
		string,
		{
			split?: number[];
			centered?: boolean;
			rows?: Array< { id: string; widths: number[] } >;
			copyWidth?: number;
			narrowBoxes?: Array< { parentId: string; width: number; align: 'start' | 'center' | 'end'; alignItems?: string } >;
		}
	> = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter(
						( value ): value is string => Boolean( value )
				  );
		let element = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		if ( input.kind === 'source' && element && COLUMN.test( element.getAttribute( 'class' ) ?? '' ) ) {
			let row: Element | null = null;
			for ( let up = element.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					element = up;
					row = null;
					break;
				}
				if ( ! row && ROW.test( up.getAttribute( 'class' ) ?? '' ) ) {
					row = up;
				}
			}
			if ( row ) {
				element = row;
			}
		}
		if ( ! element ) {
			continue;
		}
		const bandRect = element.getBoundingClientRect();
		// Recorded for EVERY resolved band — `false` is a measurement too. The
		// renderer keeps its historical default for a profile that has no fact
		// (older profiles, unmeasured pages) and only opts OUT on an explicit
		// `false`.
		const entry: {
			split?: number[];
			centered?: boolean;
			rows?: Array< { id: string; widths: number[] } >;
			copyWidth?: number;
			narrowBoxes?: Array< { parentId: string; width: number; align: 'start' | 'center' | 'end'; alignItems?: string } >;
		} = { centered: false };
		for ( const node of Array.from( element.querySelectorAll( '*' ) ) ) {
			const style = getComputedStyle( node );
			if ( style.display === 'table-cell' && style.verticalAlign === 'middle' ) {
				entry.centered = true;
				break;
			}
			const isFlexOrGrid = style.display.includes( 'flex' ) || style.display.includes( 'grid' );
			const centresItems =
				style.alignItems === 'center' ||
				style.alignContent === 'center' ||
				style.placeItems.startsWith( 'center' );
			if ( isFlexOrGrid && centresItems && node.getBoundingClientRect().height >= bandRect.height * 0.5 ) {
				entry.centered = true;
				break;
			}
		}
		let track: Element | null = null;
		try {
			track = element.querySelector( TRACK );
		} catch {
			track = null;
		}
		// The structural TRACK signature is the TEMPLATE's rule, so a measured ratio
		// always lands where the rebuild will lay it out — but it only recognises a
		// copy column holding an h1 beside an image column two levels down. An
		// Elementor hero nests the h1 inside a widget (`e-con-inner > e-con-full >
		// widget > div > h1`), so the row is resolved the SAME way the column probe
		// resolves it: the shallowest container with two in-flow lanes.
		const laneKids = ( node: Element ): Element[] =>
			[ ...node.children ].filter( ( child ) => {
				const rect = child.getBoundingClientRect();
				const style = getComputedStyle( child );
				return (
					rect.width >= 40 &&
					rect.height >= 8 &&
					style.display !== 'none' &&
					style.position !== 'absolute' &&
					style.position !== 'fixed'
				);
			} );
		if ( ! track || laneKids( track ).length < 2 ) {
			const queue: Element[] = [ ...element.querySelectorAll( '[class~="e-con-inner"],[class~="elementor-container"]' ) ];
			const found = queue.find( ( candidate ) => candidate !== element && laneKids( candidate ).length >= 2 );
			if ( found ) {
				track = found;
			}
		}
		if ( track ) {
			const children = laneKids( track ).filter( ( child ) => {
				const rect = child.getBoundingClientRect();
				return rect.width > 0 && rect.height > 0;
			} );
			const rects = children.map( ( child ) => child.getBoundingClientRect() );
			// Side by side: the first two boxes are adjacent HORIZONTALLY. Their tops
			// need not agree — a centred track aligns the columns on their middle
			// (virtuallyjamaica: the copy starts at y=351 while the illustration,
			// taller, starts at 277). A stacked layout fails the right-edge test.
			const sideBySide =
				rects.length >= 2 && ! ( rects[ 0 ].right > rects[ 1 ].left + 2 );
			const total = rects.reduce( ( sum, rect ) => sum + rect.width, 0 );
			if ( sideBySide && total > 0 ) {
				entry.split = rects.map( ( rect ) => Math.round( ( rect.width / total ) * 1000 ) / 1000 );
			}
			// The COPY lane's inner MEASURE. A builder pins a split hero's lede to a
			// fraction of its lane (`elementor-widget__width-initial`), and the vendor
			// sheet that stated it never ships — so the rebuilt paragraph ran the full
			// lane and wrapped one line longer (eca.directory's about-us hero: 610 of
			// an 811px lane, 2026-11-25). Recorded only when it is genuinely narrower
			// than the lane; an unconstrained lane needs no rule.
			if ( sideBySide && children.length >= 2 ) {
				const textLength = ( node: Element ): number => ( node.textContent ?? '' ).replace( /\s+/g, ' ' ).trim().length;
				const copy = children.reduce( ( best, child ) => ( textLength( child ) > textLength( best ) ? child : best ) );
				const laneWidth = copy.getBoundingClientRect().width;
				let measure = 0;
				for ( const node of Array.from( copy.querySelectorAll( 'p, ul, ol, blockquote' ) ) ) {
					if ( node.closest( 'nav, form, footer, header' ) ) {
						continue;
					}
					const rect = node.getBoundingClientRect();
					if ( rect.height < 8 || textLength( node ) < 40 ) {
						continue;
					}
					measure = Math.max( measure, rect.width );
				}
				if ( measure >= 200 && measure < laneWidth - 8 ) {
					entry.copyWidth = Math.round( measure );
				}
			}
		}
		// NESTED ROWS (see `ForgeBandRowFact`). A raw band loses the vendor's
		// flex layout, so every container inside it stacks — but only the rows
		// that carry their own element id can be addressed by a scoped rule. The
		// band's own row is excluded: the column facts already carry it.
		const rows: Array< { id: string; widths: number[] } > = [];
		for ( const node of Array.from( element.querySelectorAll( '*' ) ) ) {
			const id = /elementor-element-([0-9a-f]{4,})/i.exec( node.getAttribute( 'class' ) ?? '' )?.[ 1 ];
			if ( ! id ) {
				continue;
			}
			const lanes = Array.from( node.children ).filter( ( child ) => {
				const box = child.getBoundingClientRect();
				return box.width >= 40 && box.height >= 8 && getComputedStyle( child ).display !== 'none';
			} );
			if ( lanes.length < 2 ) {
				continue;
			}
			const boxes = lanes.map( ( lane ) => lane.getBoundingClientRect() );
			// Side by side, and together they TILE their container. Either test alone
			// is fooled: equal tops describe a 2-row grid as one row, and a tiled
			// sum describes a vertical stack whose children all span the width.
			const sameTop = boxes.every(
				( box ) => Math.abs( box.top - boxes[ 0 ].top ) <= Math.max( 8, box.height * 0.25 )
			);
			const tiled =
				boxes.reduce( ( sum, box ) => sum + box.width, 0 ) >= node.getBoundingClientRect().width * 0.9;
			if ( ! sameTop || ! tiled ) {
				continue;
			}
			rows.push( { id, widths: boxes.map( ( box ) => Math.round( box.width ) ) } );
		}
		if ( rows.length > 0 ) {
			entry.rows = rows;
		}
		// NARROW nested containers (see `ForgeBandNarrowBox`): a builder insets copy
		// by wrapping it in a smaller centred container — eca.directory's about-us
		// CTA puts the eyebrow, the title and the button in a 500px `e-con-inner`
		// inside a 1280px band, so the chip shrank to its text and the copy wrapped
		// at 500. The wrapper carries no id, so the fact names its PARENT.
		const narrowBoxes: Array< {
			parentId: string;
			width: number;
			align: 'start' | 'center' | 'end';
			alignItems?: string;
		} > = [];
		for ( const node of Array.from(
			element.querySelectorAll( '[class~="e-con-inner"], [class~="elementor-container"]' )
		) ) {
			const parent = node.parentElement;
			if ( ! parent ) {
				continue;
			}
			const parentId = /elementor-element-([0-9a-f]{4,})/i.exec( parent.getAttribute( 'class' ) ?? '' )?.[ 1 ];
			if ( ! parentId ) {
				continue;
			}
			const rect = node.getBoundingClientRect();
			const parentRect = parent.getBoundingClientRect();
			// A full-width stage is not an inset; a tiny one is a widget, not a lane.
			// The band-relative floor keeps the band's own content box out of the list.
			const bandWidth = element.getBoundingClientRect().width;
			if ( rect.width < 120 || rect.width > parentRect.width - 8 || rect.width >= bandWidth * 0.85 ) {
				continue;
			}
			const gapLeft = Math.round( rect.left - parentRect.left );
			const gapRight = Math.round( parentRect.right - rect.right );
			const align = Math.abs( gapLeft - gapRight ) <= 2 ? 'center' : gapLeft <= 2 ? 'start' : 'end';
			const alignItems = ( ( value: string ): string | undefined => {
				switch ( value ) {
					case 'start':
					case 'self-start':
					case 'flex-start':
						return 'flex-start';
					case 'end':
					case 'self-end':
					case 'flow-end':
					case 'flex-end':
						return 'flex-end';
					case 'center':
						return 'center';
					default:
						return undefined;
				}
			} )( getComputedStyle( node ).alignItems );
			narrowBoxes.push( {
				parentId,
				width: Math.round( rect.width ),
				align,
				...( alignItems ? { alignItems } : {} ),
			} );
		}
		if ( narrowBoxes.length > 0 ) {
			entry.narrowBoxes = narrowBoxes;
		}
		if ( entry.split || entry.centered !== undefined || entry.rows ) {
			out[ id ] = entry;
		}
	}
	return out;
}

/** Render one measured box as a declaration string (empty when nothing to say). */
export function boxDeclarations( box: MeasuredBox ): string {
	return [
		box.pad && `padding:${ box.pad }`,
		box.mar && `margin:${ box.mar }`,
		// A uniform border changes the rendered box on every side (see
		// `MeasuredBox.border`), so it is emitted before the size facts.
		box.border && `border:${ box.border }`,
		// The class's own ink override (see `MeasuredBox.color`). Last on purpose:
		// a declaration string is diffed per device by `mergeBoxFacts`, so the
		// order only has to be stable.
		box.color && `color:${ box.color }`,
		// The type the class DECLARES (see `MeasuredBox.fontSize`). Emitted after
		// the box so a reader sees the box first, and before `height` because a
		// pinned height is the most specific statement in the list.
		box.fontSize && `font-size:${ box.fontSize }`,
		box.lineHeight && `line-height:${ box.lineHeight }`,
		box.textTransform && `text-transform:${ box.textTransform }`,
		box.letterSpacing && `letter-spacing:${ box.letterSpacing }`,
		box.height && `height:${ box.height }`,
	]
		.filter( Boolean )
		.join( ';' );
}

/**
 * Merge three devices' measured boxes into per-class `{ base, tablet, mobile }`
 * declarations, recording a device only where it CHANGES a value.
 *
 * Pure and exported so the merge is testable without a browser.
 */
export function mergeBoxFacts(
	desktop: Record< string, MeasuredBox > | undefined,
	tablet: Record< string, MeasuredBox > | undefined,
	mobile: Record< string, MeasuredBox > | undefined
): BandBoxFacts | undefined {
	const out: BandBoxFacts = {};
	const names = new Set< string >( [
		...Object.keys( desktop ?? {} ),
		...Object.keys( tablet ?? {} ),
		...Object.keys( mobile ?? {} ),
	] );
	for ( const name of names ) {
		const base = boxDeclarations( desktop?.[ name ] ?? {} );
		const tabletDecl = boxDeclarations( tablet?.[ name ] ?? {} );
		const mobileDecl = boxDeclarations( mobile?.[ name ] ?? {} );
		const entry: BandBoxDeclaration = {};
		if ( base ) {
			entry.base = base;
		}
		// A device override is emitted only when it differs from the BASE — the
		// same rule the typography facts use, so an unchanged value never doubles
		// the stylesheet.
		if ( tabletDecl && tabletDecl !== base ) {
			entry.tablet = tabletDecl;
		}
		if ( mobileDecl && mobileDecl !== base ) {
			entry.mobile = mobileDecl;
		}
		if ( Object.keys( entry ).length > 0 ) {
			out[ name ] = entry;
		}
	}
	return Object.keys( out ).length > 0 ? out : undefined;
}

/**
 * One measured column's declarations: a rendered height FLOOR plus the paint of
 * a fixed photo (`background-attachment`/`size`). The sanitizer drops the
 * source's inline `min-height`, and the vendor sheet that declared the fixed
 * attachment never ships, so these are the only faithful source.
 *
 * `--ds-col-min-h` rides along with `min-height` on purpose. The builder shim in
 * `global.css` gives a photo column a guessed `clamp()` floor so an unmeasured
 * panel never collapses; that shim rule is more specific than any band-scoped
 * rule can be without escalating a specificity war. The shim reads this property
 * with the clamp as its FALLBACK instead, so a measured height wins on value
 * rather than on selector weight — no `!important`, no order dependency.
 */
export function columnDeclarations(
	fact: ForgeBandColumnFact | undefined,
	unequal: boolean,
	/** An AUTHORED fit for a declared lane photo. Outranks the measured value,
	 * because the measurement records what the source's builder COMPUTED — and a
	 * builder that never set a size computes `auto`, which tiles the panel. */
	fit?: string
): string {
	if ( ! fact ) {
		return '';
	}
	const parts: string[] = [];
	if ( typeof fact.height === 'number' && fact.height > 0 ) {
		parts.push( `--ds-col-min-h:${ fact.height }px` );
		parts.push( `min-height:${ fact.height }px` );
	}
	// The builder's row is a grid here, and grid items STRETCH by default. The
	// source's columns are floats: unequal heights stay unequal (virtuallyjamaica
	// 700 beside 946), so a stretched row shows height the source does not have.
	if ( unequal && typeof fact.height === 'number' && fact.height > 0 ) {
		parts.push( 'align-self:start' );
	}
	if ( fact.image ) {
		// Both are emitted on EVERY device, including the values that look like
		// no-ops. A media query that omits `background-attachment` does not undo
		// the base rule's `fixed` — the desktop declaration would leak into the
		// tablet viewport, where the source is deliberately `scroll` (iOS ignores
		// fixed panels). A missing `size` means the computed value was `auto`.
		if ( fact.attachment ) {
			parts.push( `background-attachment:${ fact.attachment }` );
		}
		parts.push( `background-size:${ fit ?? fact.size ?? 'auto' }` );
		if ( fit ) {
			// An authored FIT means "fill this panel", so the crop anchors centre and
			// never tiles. Left at their initial values a `cover` photo crops from
			// the TOP-LEFT corner (virtuallysrilanka's illustration lost its subject).
			parts.push( 'background-position:center center' );
			parts.push( 'background-repeat:no-repeat' );
		}
	}
	return parts.join( ';' );
}

/**
 * The band's measured columns as band-scoped CSS facts, keyed by class.
 *
 * Per breakpoint on purpose: the source's desktop column is a 700px photo
 * panel, but a stacked mobile column must NOT inherit that floor (the band
 * would grow by the photo's height on every phone). A device whose fact says
 * nothing while the base declares a height gets an explicit `min-height:0`.
 *
 * Pure and exported so the merge is testable without a browser.
 */
/**
 * The per-column INNER padding, as a box map keyed by the column’s unique
 * class. The renderer targets `.<class> > .col-inner` with it.
 *
 * It cannot live in the class-keyed box map: the padding differs on every
 * column, so `.col-inner` is dropped as ambiguous and each column rendered
 * flush (monicarajiv ’s Rajiv column: 50/180/60/108 in the source, 0 in the
 * rebuild, 2026-11-20).
 */
export function columnInnerFacts( columns: BandColumnFacts ): BandBoxFacts {
	const bySelector = new Map< string, { desktop?: string; tablet?: string; mobile?: string } >();
	for ( const device of [ 'desktop', 'tablet', 'mobile' ] as const ) {
		for ( const column of columns[ device ] ?? [] ) {
			if ( ! column.pad ) {
				continue;
			}
			const entry = bySelector.get( column.selector ) ?? {};
			entry[ device ] = column.pad;
			bySelector.set( column.selector, entry );
		}
	}
	const out: BandBoxFacts = {};
	for ( const [ selector, entry ] of bySelector ) {
		const base = entry.desktop;
		if ( ! base ) {
			continue;
		}
		const declaration: BandBoxDeclaration = { base: `padding:${ base }` };
		for ( const device of [ 'tablet', 'mobile' ] as const ) {
			const value = entry[ device ];
			if ( value && value !== base ) {
				declaration[ device ] = `padding:${ value }`;
			}
		}
		out[ selector ] = declaration;
	}
	return out;
}

export function columnBoxFacts( columns: BandColumnFacts, fitBySelector?: Record< string, string > ): BandBoxFacts {
	const bySelector = new Map<
		string,
		{ desktop?: ForgeBandColumnFact; tablet?: ForgeBandColumnFact; mobile?: ForgeBandColumnFact }
	>();
	for ( const device of [ 'desktop', 'tablet', 'mobile' ] as const ) {
		for ( const column of columns[ device ] ?? [] ) {
			const entry = bySelector.get( column.selector ) ?? {};
			entry[ device ] = column;
			bySelector.set( column.selector, entry );
		}
	}
	const out: BandBoxFacts = {};
	for ( const [ selector, entry ] of bySelector ) {
		const unequalAt = ( device: 'desktop' | 'tablet' | 'mobile' ): boolean => {
			const heights = ( columns[ device ] ?? [] )
				.map( ( column ) => column.height )
				.filter( ( height ): height is number => typeof height === 'number' && height > 0 );
			return heights.length >= 2 && Math.max( ...heights ) - Math.min( ...heights ) > 8;
		};
		const fit = fitBySelector?.[ selector ];
		const base = columnDeclarations( entry.desktop, unequalAt( 'desktop' ), fit );
		const baseHasHeight = /min-height:/.test( base );
		const declaration: BandBoxDeclaration = {};
		if ( base ) {
			declaration.base = base;
		}
		for ( const device of [ 'tablet', 'mobile' ] as const ) {
			const value = columnDeclarations( entry[ device ], unequalAt( device ), fit );
			if ( value && value !== base ) {
				declaration[ device ] = value;
			} else if ( baseHasHeight && ! value ) {
				// `initial` (not 0) on the property: the device has no measured
				// height, so the shim's own clamp is the right fallback for a photo
				// panel. A literal 0 would be inherited by no one but would also
				// pin a non-panel column flat.
				declaration[ device ] = '--ds-col-min-h:initial;min-height:0';
			}
		}
		if ( Object.keys( declaration ).length > 0 ) {
			out[ selector ] = declaration;
		}
	}
	return out;
}

/**
 * One carousel's declarations: the per-view slide count and gutter as custom
 * properties, plus the track's own scroll behaviour.
 *
 * The SLIDES are sized by the renderer, not here — a `flex` on the track's
 * root would be a flex item of the band. `--ds-carousel-per` / `--ds-carousel-gap`
 * are still emitted because the pagination script reads them and because a
 * single place should hold the two numbers the width is derived from.
 */
export function carouselDeclarations( fact: ForgeBandCarouselFact | undefined, withScroll: boolean ): string {
	if ( ! fact ) {
		return '';
	}
	const per = Math.max( 1, Math.round( fact.perView ) );
	// A builder pads the SLIDE, so the measured gutter is usually 0 — but a
	// negative value (overlapping slides) is not a lane and would invert the
	// width math.
	const gap = Math.max( 0, Math.round( fact.gap ?? 0 ) );
	// `0 0` (no grow, no SHRINK) is load-bearing in the slide width: with the
	// default `shrink: 1` the seven slides would compress into the track
	// instead of overflowing it, so there would be nothing to swipe.
	const parts = [
		`--ds-carousel-per:${ per }`,
		`--ds-carousel-gap:${ gap }px`,
		`--ds-carousel-item-flex:0 0 calc((100% - ${ per - 1 } * ${ gap }px) / ${ per })`,
	];
	if ( withScroll ) {
		// A paged slider SCROLLS: Owl moved a track with a transform, the rebuild
		// moves the same track with the platform's own scrolling, which is what
		// makes it swipeable on touch without shipping the vendor's JS. The
		// scrollbar is hidden because the source draws pagination dots instead.
		parts.push( 'overflow-x:auto' );
		parts.push( 'scroll-snap-type:x mandatory' );
		parts.push( 'overscroll-behavior-x:contain' );
		parts.push( 'scrollbar-width:none' );
	}
	return parts.join( ';' );
}

/**
 * The band's measured carousels as band-scoped CSS facts, keyed by class.
 *
 * Same shape as `columnBoxFacts`: desktop is the base, and a device that differs
 * gets its own media query. The scroll behaviour is emitted with the BASE only —
 * it is the same at every viewport — so a tablet override carries just the two
 * numbers that changed.
 *
 * Pure and exported so the merge is testable without a browser.
 */
export function carouselBoxFacts( carousels: BandCarouselFacts ): BandBoxFacts {
	const bySelector = new Map<
		string,
		{ desktop?: ForgeBandCarouselFact; tablet?: ForgeBandCarouselFact; mobile?: ForgeBandCarouselFact }
	>();
	for ( const device of [ 'desktop', 'tablet', 'mobile' ] as const ) {
		for ( const carousel of carousels[ device ] ?? [] ) {
			const entry = bySelector.get( carousel.selector ) ?? {};
			entry[ device ] = carousel;
			bySelector.set( carousel.selector, entry );
		}
	}
	const out: BandBoxFacts = {};
	for ( const [ selector, entry ] of bySelector ) {
		const base = carouselDeclarations( entry.desktop, true );
		const declaration: BandBoxDeclaration = {};
		if ( base ) {
			declaration.base = base;
		}
		for ( const device of [ 'tablet', 'mobile' ] as const ) {
			const value = carouselDeclarations( entry[ device ], false );
			if ( value ) {
				declaration[ device ] = value;
			}
		}
		if ( Object.keys( declaration ).length > 0 ) {
			out[ selector ] = declaration;
		}
	}
	return out;
}

/** What `other` changes relative to `base`, or undefined when nothing differs.
 * Only the differences are recorded, so a band whose headings do not scale per
 * device emits no media query at all.
 */
export function diffTypeFact(
	base: BandTypeProperties,
	other?: BandTypeProperties
): BandTypeProperties | undefined {
	if ( ! other ) {
		return undefined;
	}
	const out: BandTypeProperties = {};
	for ( const property of TYPE_PROPERTIES ) {
		const next = other[ property ];
		if ( next && next !== base[ property ] ) {
			out[ property ] = next;
		}
	}
	return Object.keys( out ).length > 0 ? out : undefined;
}

/**
 * Attach the tablet/mobile differences to a band's desktop facts.
 *
 * Pure and exported so the merge is testable without a browser. The source
 * scaling a 55px hero headline to 22px on a phone is a FACT about that band, and
 * the rebuild has to carry it or every band renders taller than its source at
 * 390px (virtuallyjamaica: features 1808 vs 1525, services 1633 vs 1281).
 */
export function attachDeviceOverrides(
	desktop: { headings?: Record< string, BandTypeFact >; body?: BandTypeFact },
	tablet?: { headings: Record< string, BandTypeProperties >; body?: BandTypeProperties },
	mobile?: { headings: Record< string, BandTypeProperties >; body?: BandTypeProperties }
): void {
	for ( const [ tag, fact ] of Object.entries( desktop.headings ?? {} ) ) {
		const tabletDiff = diffTypeFact( fact, tablet?.headings[ tag ] );
		const mobileDiff = diffTypeFact( fact, mobile?.headings[ tag ] );
		if ( tabletDiff ) {
			fact.tablet = tabletDiff;
		}
		if ( mobileDiff ) {
			fact.mobile = mobileDiff;
		}
	}
	if ( desktop.body ) {
		const tabletDiff = diffTypeFact( desktop.body, tablet?.body );
		const mobileDiff = diffTypeFact( desktop.body, mobile?.body );
		if ( tabletDiff ) {
			desktop.body.tablet = tabletDiff;
		}
		if ( mobileDiff ) {
			desktop.body.mobile = mobileDiff;
		}
	}
}

/**
 * Measure the per-band presentation facts that are not box geometry: the inner
 * container width, the band's own heading/body typography (per device), the
 * subtrees the source hides at rest, and the class inventory.
 *
 * Why this exists: a non-Elementor source's bands are rebuilt as the classifier
 * found them, and a band with no structural kind renders through the raw-HTML
 * path. That path has no heading scale of its own, so the browser's default
 * `h3 { font-size: 1.17em }` scaled the 13px body to 15.21px against the
 * source's 40px — every band's hierarchy collapsed while the box-geometry gate
 * passed. Computed styles are the only faithful source: the sizes live in
 * builder classes and theme variables, never in the sanitized markup.
 *
 * Measured at all three template breakpoints. The desktop pass is the base; the
 * tablet and mobile passes contribute only the properties the source CHANGES
 * (`attachDeviceOverrides`) — a rebuild that keeps the desktop size at 390px
 * makes every band taller than its source.
 */
export async function measureBandFacts( options: MeasureOptions ): Promise< {
	bands: Record< string, ForgeBandFacts >;
	pageBackground?: string;
} > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		const measureTypeAt = async (
			device: DeviceKey
		): Promise< Record<
			string,
			{
				containerWidth: number;
				containerPadX: number;
				containerPadTop: number;
				containerPadBottom: number;
				containerInner: boolean;
				containerFlush: boolean;
				headings: Record< string, BandTypeProperties >;
				body?: BandTypeProperties;
				titleText?: string;
				eyebrow?: BandTypeProperties & { text: string; level?: number };
			}
		> > => {
			const { width, height } = BAND_FACT_VIEWPORTS[ device ];
			await page.setViewportSize( { width, height } );
			// A resize re-runs the source's media queries; give the layout a frame.
			await page.waitForTimeout( 350 );
			return page.evaluate( collectBandTypeFacts, {
				ids: options.ids,
				kind: options.kind,
				selectors: options.selectors,
			} );
		};

		const desktop = BAND_FACT_VIEWPORTS.desktop;
		await page.setViewportSize( { width: desktop.width, height: desktop.height } );
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );

		const base = await measureTypeAt( 'desktop' );
		// The PAGE background. A builder paints the body, and every band with a
		// transparent surface (and every margin between bands) shows it —
		// jayainc's body is #e5e5e5, so the rebuild's white body turned the
		// source's own band margins into bright white strips while scrolling.
		const pageBackground = await page.evaluate( () => {
			const pick = ( value: string ) =>
				value && value !== 'rgba(0, 0, 0, 0)' && value !== 'transparent' ? value : undefined;
			const body = pick( getComputedStyle( document.body ).backgroundColor );
			if ( body ) {
				return body;
			}
			return pick( getComputedStyle( document.documentElement ).backgroundColor );
		} );
		// The computed BOX (padding/margin/cropped-media height) per class — the
		// only faithful source for a builder's numeric spacing scale. Read at each
		// device while its viewport is still current.
		const desktopBox = await page.evaluate( collectBandBoxFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// Per-ELEMENT surfaces and pinned stage heights (structural paths).
		const desktopElements = await page.evaluate( collectBandElementFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// The band's grid columns (rendered heights + fixed-photo attachment), per
		// device — read while each device's viewport is still current.
		const desktopColumns = await page.evaluate( collectBandColumnFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// Whether the band's row is a ROW or a STACK, and the gap between its
		// lanes (see `collectBandRowLayoutFacts`).
		const desktopRowLayout = await page.evaluate( collectBandRowLayoutFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// The band's painted SLAB and its own box (a panel that fills only part of
		// the band) — see `collectBandPanelFacts`.
		const desktopPanels = await page.evaluate( collectBandPanelFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// The band's paged carousels (slides-per-view, gap, dots), per device — a
		// vendor slider's `items` option exists nowhere else (see
		// `collectBandCarouselFacts`).
		const desktopCarousels = await page.evaluate( collectBandCarouselFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// The hero track's column split + the band's centring device (see
		// `collectBandLayoutFacts`). Desktop only: a split hero collapses to one
		// column below the breakpoint, and the rebuild's mobile rule stacks.
		const desktopLayout = await page.evaluate( collectBandLayoutFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		// The source's RESTING visibility. A builder hides its accordion panels,
		// tab panes, mega-menus and mobile drawers with a class the sanitizer keeps
		// but the rebuilt stylesheet never reaches — so every panel rendered open
		// (virtuallyjamaica's features band: 2352 characters against 486). Measured
		// at both end breakpoints and INTERSECTED: an element hidden only on
		// desktop is a responsive state, not a resting one.
		const desktopHidden = await page.evaluate( collectHiddenSignatures, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const tablet = await measureTypeAt( 'tablet' );
		const tabletBox = await page.evaluate( collectBandBoxFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const tabletElements = await page.evaluate( collectBandElementFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const tabletColumns = await page.evaluate( collectBandColumnFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const tabletRowLayout = await page.evaluate( collectBandRowLayoutFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const tabletCarousels = await page.evaluate( collectBandCarouselFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobile = await measureTypeAt( 'mobile' );
		const mobileBox = await page.evaluate( collectBandBoxFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobileElements = await page.evaluate( collectBandElementFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobileColumns = await page.evaluate( collectBandColumnFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobileRowLayout = await page.evaluate( collectBandRowLayoutFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobileCarousels = await page.evaluate( collectBandCarouselFacts, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );
		const mobileHidden = await page.evaluate( collectHiddenSignatures, {
			ids: options.ids,
			kind: options.kind,
			selectors: options.selectors,
		} );

		const facts: Record< string, ForgeBandFacts > = {};
		// The container fact is per device, and only for a container that is a
		// strict descendant of the band (see `collectBandTypeFacts`): when the band
		// itself is the container its padding is already the band padding fact.
		const containerAt = (
			entry:
				| {
						containerWidth: number;
						containerPadX: number;
						containerPadTop: number;
						containerPadBottom: number;
						containerInner: boolean;
						containerFlush: boolean;
				  }
				| undefined
		): ForgeBandContainer | undefined =>
			entry && entry.containerInner && entry.containerWidth > 0
				? {
						content: entry.containerWidth,
						padX: entry.containerPadX,
						padTop: entry.containerPadTop,
						padBottom: entry.containerPadBottom,
						flush: entry.containerFlush,
				  }
				: undefined;
		for ( const [ id, desktopFacts ] of Object.entries( base ) ) {
			const band: ForgeBandFacts = {
				containerWidth: desktopFacts.containerWidth,
				headings: { ...desktopFacts.headings },
				...( desktopFacts.body ? { body: { ...desktopFacts.body } } : {} ),
				// The measured eyebrow/title pair is TEXT, so it is taken once from the
				// desktop pass — the label's own scale is the desktop one, and the
				// title's per-device scaling already rides `headings`.
				...( desktopFacts.titleText ? { titleText: desktopFacts.titleText } : {} ),
				...( desktopFacts.eyebrow ? { eyebrow: { ...desktopFacts.eyebrow } } : {} ),
			};
			const container = {
				desktop: containerAt( desktopFacts ),
				tablet: containerAt( tablet[ id ] ),
				mobile: containerAt( mobile[ id ] ),
			};
			if ( container.desktop || container.tablet || container.mobile ) {
				band.container = Object.fromEntries(
					Object.entries( container ).filter( ( [ , value ] ) => value !== undefined )
				) as ForgeBandFacts[ 'container' ];
			}
			attachDeviceOverrides( band, tablet[ id ], mobile[ id ] );
			// The hero track's measured split + the source's centring device (see
			// `collectBandLayoutFacts`).
			const layout = desktopLayout[ id ];
			if ( layout?.split && layout.split.length >= 2 ) {
				band.splitColumns = layout.split;
			}
			// The copy lane's inner MEASURE (see `collectBandLayoutFacts`): the
			// widest paragraph block, when the builder pins it narrower than the lane.
			if ( layout?.copyWidth ) {
				band.copyWidth = layout.copyWidth;
			}
			if ( layout?.centered ) {
				band.centeredContent = true;
			}
			// The rows NESTED inside the band, so a RAW band can get its row back
			// (see `ForgeBandRowFact`).
			if ( layout?.rows && layout.rows.length > 0 ) {
				band.rows = layout.rows;
			}
			// The NARROW, centred containers inside the band (see
			// `ForgeBandNarrowBox`) — the copy lane a component band rebuilds.
			if ( layout?.narrowBoxes && layout.narrowBoxes.length > 0 ) {
				band.narrowBoxes = layout.narrowBoxes;
			}
			const box = mergeBoxFacts( desktopBox[ id ]?.boxes, tabletBox[ id ]?.boxes, mobileBox[ id ]?.boxes );
			if ( box ) {
				band.box = box;
			}
			// A class dropped for measuring differently on a row and a module. Unioned
			// across devices: a token can be ambiguous at one width and consistent at
			// another, and the operator only needs it named once.
			const ambiguousBoxClasses = [
				...new Set( [
					...( desktopBox[ id ]?.ambiguous ?? [] ),
					...( tabletBox[ id ]?.ambiguous ?? [] ),
					...( mobileBox[ id ]?.ambiguous ?? [] ),
				] ),
			].sort();
			if ( ambiguousBoxClasses.length > 0 ) {
				band.boxWarnings = ambiguousBoxClasses;
			}
			// Cropped-media heights are their own map, emitted as `img.<class>`.
			const media = mergeBoxFacts( desktopBox[ id ]?.media, tabletBox[ id ]?.media, mobileBox[ id ]?.media );
			if ( media ) {
				band.media = media;
			}
			// Per-element surfaces + pinned stage heights, keyed by structural path.
			const elements = mergeElementFacts( desktopElements[ id ], tabletElements[ id ], mobileElements[ id ] );
			if ( elements ) {
				band.elements = elements;
			}
			// The band's grid columns per device: rendered heights and the
			// background attachment/size of a fixed photo (see
			// `collectBandColumnFacts`).
			const columns = {
				desktop: desktopColumns[ id ],
				tablet: tabletColumns[ id ],
				mobile: mobileColumns[ id ],
			};
			// The SLAB the content sits on: exactly one coloured column and no photo
			// column. Two or more DIFFERENT surfaces are per-column panels, which the
			// flat rebuilt markup cannot address — left unpainted rather than painted
			// wrongly. This is the sub-page counterpart of the `design.ts` rule, whose
			// absence made alpha’s panel-surface fix homepage-only.
			{
				const measuredColumns = columns.desktop ?? [];
				const filled = measuredColumns.filter( ( column ) => column.bg );
				const photos = measuredColumns.filter( ( column ) => column.image );
				if ( filled.length === 1 && photos.length === 0 && filled[ 0 ].bg ) {
					band.panel = { bg: filled[ 0 ].bg, ink: inkForSurface( filled[ 0 ].bg ) };
				}
			}
			// The slab's own BOX, when it fills only part of the band. The lane rule
			// above needs two lanes to see a row at all, so a builder that halves the
			// band and collapses the other half records no slab — the paint pass is
			// the one that sees it (see `collectBandPanelFacts`).
			{
				const slab = desktopPanels[ id ];
				if ( slab && slab.bandWidth > 0 && slab.width > 0 ) {
					const shared = slab.bandWidth - slab.width;
					const align =
						slab.x <= 2 ? 'start' : Math.abs( slab.x - shared ) <= 2 ? 'end' : 'center';
					band.panel = {
						bg: slab.bg,
						ink: inkForSurface( slab.bg ),
						width: `${ slab.width }px`,
						align,
					};
				}
			}
			if ( columns.desktop || columns.tablet || columns.mobile ) {
				band.columns = Object.fromEntries(
					Object.entries( columns ).filter( ( [ , value ] ) => value !== undefined )
				) as ForgeBandFacts[ 'columns' ];
			}
			// Whether the row is a ROW or a STACK, per device — the fact the lane
			// widths alone cannot state (see `ForgeBandRowLayout`).
			const rowLayout = {
				desktop: desktopRowLayout[ id ],
				tablet: tabletRowLayout[ id ],
				mobile: mobileRowLayout[ id ],
			};
			if ( rowLayout.desktop || rowLayout.tablet || rowLayout.mobile ) {
				band.rowLayout = Object.fromEntries(
					Object.entries( rowLayout ).filter( ( [ , value ] ) => value !== undefined )
				) as ForgeBandFacts[ 'rowLayout' ];
			}
			// The band's paged carousels per device: slides-per-view, gap and the
			// source's own dot count (see `collectBandCarouselFacts`).
			const carousel = {
				desktop: desktopCarousels[ id ],
				tablet: tabletCarousels[ id ],
				mobile: mobileCarousels[ id ],
			};
			if ( carousel.desktop || carousel.tablet || carousel.mobile ) {
				band.carousel = Object.fromEntries(
					Object.entries( carousel ).filter( ( [ , value ] ) => value !== undefined )
				) as ForgeBandFacts[ 'carousel' ];
			}
			// The source's crop anchor (desktop wins; the crop rarely changes per
			// device, and a per-device map would need its own scoped CSS).
			const mediaPosition =
				desktopBox[ id ]?.mediaPosition ?? tabletBox[ id ]?.mediaPosition ?? mobileBox[ id ]?.mediaPosition;
			if ( mediaPosition ) {
				band.mediaPosition = mediaPosition;
			}
			const hidden = signaturesHiddenAtBoth( desktopHidden[ id ], mobileHidden[ id ] );
			if ( hidden.length > 0 ) {
				band.hidden = hidden;
			}
			// The class inventory is the union of the viewports: an element that only
			// exists when stacked still counts as used.
			const classes = [
				...new Set( [ ...( desktopHidden[ id ]?.classes ?? [] ), ...( mobileHidden[ id ]?.classes ?? [] ) ] ),
			].sort();
			if ( classes.length > 0 ) {
				band.classes = classes;
			}
			facts[ id ] = band;
		}
		return { bands: facts, ...( pageBackground ? { pageBackground } : {} ) };
	} finally {
		await browser.close();
	}
}

/**
 * Measure the header's BOX at each viewport — does the source constrain its
 * brand/nav row to a container, and with what gutter?
 *
 * Two container shapes matter:
 *   • a declared cap — jayainc's `.aux-container { max-width:1670px; padding:0
 *     35px; margin:auto }`;
 *   • a per-breakpoint width — virtuallyjamaica's Bootstrap `.container`
 *     (1170px at 1440, 970 at 1024, 100% below 992) with 15px padding.
 *
 * The first is read from computed `max-width` (the design constant, stable
 * across viewports); the second from the measured box. `measure` is recorded
 * only where the cap is BINDING (box narrower than the header) so a 1670px cap
 * at a 1440px viewport reads as "full-bleed here" on both sides of the gate.
 * The 1920px viewport exists to make a cap that large visible at all.
 *
 * `padX` is the container's INLINE PADDING, not the brand's offset: it stays
 * true for a source that centres its brand under a breakpoint (jayainc centres
 * it at 1024/834), where a brand-relative inset would be nonsense.
 *
 * FAIL-SOFT: no header or no brand returns `{}` and the template keeps its own
 * gutter.
 */
export async function measureChromeGeometry( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeChromeGeometry > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		const out: ForgeChromeGeometry = {};
		for ( const device of [ 'wide', 'desktop', 'tablet', 'mobile' ] as const ) {
			const { width, height } = GEOMETRY_VIEWPORTS[ device ];
			await page.setViewportSize( { width, height } );
			await page.waitForTimeout( 300 );
			const box = await page.evaluate( () => {
				const header = document.querySelector( 'header, #masthead, #header, .site-header, nav.navbar, nav' );
				if ( ! header ) {
					return null;
				}
				const headerRect = header.getBoundingClientRect();
				const brand =
					header.querySelector(
						'a[rel="home"], .site-logo, .navbar-brand, a.logo, .logo a, a[href="/"]'
					) ?? header.querySelector( 'a' );
				if ( ! brand ) {
					return null;
				}
				const brandRect = brand.getBoundingClientRect();
				const read = ( node: Element ) => {
					const style = getComputedStyle( node );
					const rect = node.getBoundingClientRect();
					return {
						node,
						rect,
						maxWidth: Number.parseFloat( style.maxWidth ),
						padLeft: Number.parseFloat( style.paddingLeft ) || 0,
					};
				};
				const chain = [];
				for ( let node = brand.parentElement; node && node !== header; node = node.parentElement ) {
					chain.push( read( node ) );
				}
				// A `max-width` below ~60% of the header (or 480px) is a logo cell, not
				// the row container. `.aux-logo-anchor` itself computes `max-width:226px`.
				const plausible = Math.max( 480, headerRect.width * 0.6 );
				const capped = chain.find(
					( entry ) => Number.isFinite( entry.maxWidth ) && entry.maxWidth >= plausible
				);
				const binding = capped && capped.maxWidth <= headerRect.width - 8 ? capped : null;
				// The container is the OUTERMOST padded ancestor wide enough to be the
				// row — walking up, not down: a Bootstrap row and its `.container`
				// share a width, and the row is the one without the gutter. Reversing
				// also skips the logo COLUMN (virtuallyjamaica's 785px `.col-lg-2` at
				// tablet), which is padded but is not the header's box.
				const padded = [ ...chain ]
					.reverse()
					.find( ( entry ) => entry.padLeft > 0 && entry.rect.width >= headerRect.width * 0.6 );
				const boxed = padded && padded.rect.width <= headerRect.width - 8 ? padded : null;
				// The brand MARK. A builder sizes it through CSS, so the tag attributes
				// say nothing; the rendered box is the only truth. `logoHeight` sizes the
				// rebuilt mark (a pinned 40px default rendered monicarajiv’s 74px mark
				// 2.4x too small); `logoAlign` is its STATION across the bar, read from
				// the mark’s CENTRE against the header’s thirds so a wide logo cell still
				// reads as the position a reader sees.
				// The mark is inside the brand anchor on most builders; when the anchor
				// itself is unidentifiable it is still the header’s logo-marked image.
				// A builder ships SEVERAL logo variants (sticky, dark, light) and hides
				// all but one, so the first match is usually a 0x0 `display:none` sticky
				// variant. Take the first mark that actually has a box.
				const markImgs = [
					...brand.querySelectorAll( 'img, svg' ),
					...header.querySelectorAll(
						'img[class*="logo"], img[id*="logo"], img[src*="logo"], img[src*="brand"]'
					),
				];
				const markImg = markImgs.find( ( node ) => {
					const rect = node.getBoundingClientRect();
					return rect.width > 0 && rect.height > 0;
				} );
				const markRect = ( markImg ?? brand ).getBoundingClientRect();
				const stationOf = ( rect: DOMRect ): 'start' | 'center' | 'end' => {
					const centre = rect.x + rect.width / 2;
					if ( centre < headerRect.x + headerRect.width / 3 ) {
						return 'start';
					}
					if ( centre > headerRect.x + ( headerRect.width * 2 ) / 3 ) {
						return 'end';
					}
					return 'center';
				};
				return {
					measure: binding ? Math.round( binding.maxWidth ) : boxed ? Math.round( boxed.rect.width ) : undefined,
					padX: Math.round( ( padded ?? capped )?.padLeft ?? brandRect.x - headerRect.x ),
					logoHeight: markRect.height > 0 ? `${ Math.round( markRect.height ) }px` : undefined,
					logoAlign: markRect.width > 0 ? stationOf( markRect ) : undefined,
					// The nav LINK's type, computed. The static CSS resolver reads a
					// relative `font-size` against the 16px root and reported 16px
					// where the browser paints 14.208px (`.888em`), so a whole site's
					// menu rebuilt one step too large (monicarajiv, 2026-11-21). A
					// browser is already open for the box facts — ask it.
					navStyle: ( () => {
						// A builder's menu is a <nav>, a <ul class="nav"> or a `.mobile-nav`:
						// Flatsome ships `ul.nav.nav-left` and a plain `nav a` probe found
						// nothing, which is how the type fact stayed silently unmeasured.
						const NAV_LINKS = 'nav a, ul.nav a, .nav a, [class*="-nav"] a';
						// VISIBLE links only, and a MAJORITY per property. The same builder
						// ships a mobile menu that is `display:none` at this viewport and
						// computes `text-transform:none` on its <a>, so "first match"
						// recorded the hidden copy's transform.
						const links = [ ...header.querySelectorAll( NAV_LINKS ) ].filter( ( anchor ) => {
							const text = ( anchor.textContent ?? '' ).trim();
							if ( text.length === 0 || /^(?:tel|mailto|javascript):/i.test( anchor.getAttribute( 'href' ) ?? '' ) ) {
								return false;
							}
							const rect = anchor.getBoundingClientRect();
							return rect.width > 0 && rect.height > 0;
						} );
						if ( links.length === 0 ) {
							return undefined;
						}
						const majority = ( pick: ( style: CSSStyleDeclaration ) => string ): string => {
							const votes = new Map< string, number >();
							for ( const link of links ) {
								const value = pick( getComputedStyle( link ) );
								votes.set( value, ( votes.get( value ) ?? 0 ) + 1 );
							}
							return [ ...votes.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] )[ 0 ][ 0 ];
						};
						const tracking = majority( ( style ) => style.letterSpacing );
						return {
							size: majority( ( style ) => style.fontSize ),
							weight: majority( ( style ) => style.fontWeight ),
							transform: majority( ( style ) => style.textTransform ),
							// `normal`/`0px` is NO tracking, and dropping it lets the shim
							// default stand rather than pinning an explicit nothing.
							letterSpacing: /^(?:normal|0px|0)$/i.test( tracking ) ? undefined : tracking,
							family: majority( ( style ) => ( style.fontFamily || '' ).split( ',' )[ 0 ].replace( /["']/g, '' ).trim() ),
						};
					} )(),
					// The footer COPYRIGHT's computed size (see
					// `ForgeChromeGeometry.chromeSize`). The builder's own class names are
					// the only hint, so the ladder ends at the last short paragraph in the
					// footer — no paragraph at all means no fact.
					chromeSize: ( () => {
						const COPYRIGHT =
							'.copyright-footer, .site-copyright, .copyright, .site-credit, .absolute-footer p';
						const candidates = [ ...document.querySelectorAll( COPYRIGHT ) ];
						for ( const node of candidates ) {
							const text = ( node.textContent ?? '' ).trim();
							if ( text.length === 0 || text.length > 120 ) continue;
							const rect = node.getBoundingClientRect();
							if ( rect.width === 0 || rect.height === 0 ) continue;
							return getComputedStyle( node ).fontSize;
						}
						return undefined;
					} )(),

					// The trailing ICON links: an anchor with no text whose glyph is a font
					// icon (`<i class="icon-envelop">`). The vendor font never ships, so the
					// rebuild re-draws it instead of emitting a missing-glyph box.
					actions: ( () => {
						const found: Array< { icon?: string; label?: string; href?: string } > = [];
						for ( const anchor of [ ...header.querySelectorAll( 'a' ) ] ) {
							const rect = anchor.getBoundingClientRect();
							if ( rect.width < 8 || rect.height < 8 ) {
								continue;
							}
							const glyph = anchor.querySelector( 'i[class*="icon-"], span[class*="icon-"]' );
							const text = ( anchor.textContent ?? '' ).trim();
							if ( ! glyph || text.length > 0 ) {
								continue;
							}
							const glyphClass = [ ...glyph.classList ].find( ( name ) => /^icon-/.test( name ) );
							found.push( {
								icon: glyphClass ? glyphClass.replace( /^icon-/, '' ) : undefined,
								label: anchor.getAttribute( 'aria-label' ) ?? anchor.getAttribute( 'title' ) ?? undefined,
								href: anchor.getAttribute( 'href' ) ?? undefined,
							} );
						}
						return found.slice( 0, 4 );
					} )(),
				};
			} );
			if ( ! box ) {
				continue;
			}
			const entry: ForgeChromeBox = {};
			if ( typeof box.measure === 'number' && box.measure > 0 ) {
				entry.measure = box.measure;
			}
			if ( typeof box.padX === 'number' && box.padX >= 0 ) {
				entry.padX = box.padX;
			}
			if ( typeof box.logoHeight === 'string' && /^\d+px$/.test( box.logoHeight ) ) {
				entry.logoHeight = box.logoHeight;
			}
			// The mark’s station: a centred logo cannot be reproduced by the
			// template’s `space-between` row, which leaves it at the left edge.
			if ( box.logoAlign === 'start' || box.logoAlign === 'center' || box.logoAlign === 'end' ) {
				entry.logoAlign = box.logoAlign;
			}
			// The trailing controls are one desktop fact, like the mark.
			if ( device === 'desktop' && Array.isArray( box.actions ) && box.actions.length > 0 ) {
				out.actions = box.actions;
			}
			// The menu's type is one desktop fact too: it is chrome, not content.
			if ( device === 'desktop' && typeof box.chromeSize === 'string' && /^\d+(\.\d+)?px$/.test( box.chromeSize ) ) {
				out.chromeSize = box.chromeSize;
			}
			if ( device === 'desktop' && box.navStyle && typeof box.navStyle.size === 'string' ) {
				out.navStyle = {
					...( box.navStyle.size ? { size: box.navStyle.size } : {} ),
					...( box.navStyle.weight ? { weight: box.navStyle.weight } : {} ),
					...( box.navStyle.transform ? { transform: box.navStyle.transform } : {} ),
					...( box.navStyle.letterSpacing ? { letterSpacing: box.navStyle.letterSpacing } : {} ),
				};
				if ( box.navStyle.family ) {
					out.navFamily = box.navStyle.family;
				}
			}
			if ( Object.keys( entry ).length > 0 ) {
				out[ device ] = entry;
			}
		}
		return out;
	} finally {
		await browser.close();
	}
}

/**
 * Measure the footer's BRAND ROW — where the brand mark and the social icons
 * sit inside it, per viewport.
 *
 * virtuallyjamaica's Brando footer is an 8/4 row: six social icons in a
 * `text-left` column, the logo in a `text-right` column, both `xs-text-center`
 * at mobile. A rebuild that stacks the logo under the icons reads wrong at
 * every width while passing the colour and band gates (2026-11-12).
 *
 * Alignment is relative to the ROW (the social group's and the logo's common
 * ancestor), not the viewport: a third of the row each side is `start`/`end`,
 * the middle third `center`. Needs a social row of at least two icon links —
 * a footer with no social icons has no row to align and returns `{}`.
 */
export async function measureFooterBrand( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeFooterBrand > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		const out: ForgeFooterBrand = {};
		for ( const device of [ 'wide', 'desktop', 'tablet', 'mobile' ] as const ) {
			const { width, height } = GEOMETRY_VIEWPORTS[ device ];
			await page.setViewportSize( { width, height } );
			await page.waitForTimeout( 300 );
			const measured = await page.evaluate( () => {
				const footer = document.querySelector(
					'footer, .site-footer, #footer, .brando-footer, [role="contentinfo"]'
				);
				if ( ! footer ) {
					return null;
				}
				const box = ( element: Element ) => element.getBoundingClientRect();
				// Icon-only links: a compact anchor around an icon glyph or an svg/img.
				const iconLinks = [ ...footer.querySelectorAll( 'a' ) ].filter( ( anchor ) => {
					const rect = box( anchor );
					return (
						rect.width > 8 &&
						rect.width < 80 &&
						rect.height > 8 &&
						rect.height < 80 &&
						Boolean( anchor.querySelector( 'i, svg, img' ) )
					);
				} );
				if ( iconLinks.length < 2 ) {
					return null;
				}
				// The social GROUP: the links' SMALLEST common ancestor (their strip).
				// `parentElement.parentElement` picked the whole 8/12 column on
				// virtuallyjamaica and read a left-aligned strip as centred.
				const firstChain = new Set< Element >();
				for ( let node: Element | null = iconLinks[ 0 ]; node; node = node.parentElement ) {
					firstChain.add( node );
				}
				let socials: Element | null = iconLinks[ iconLinks.length - 1 ];
				while ( socials && ! firstChain.has( socials ) ) {
					socials = socials.parentElement;
				}
				if ( ! socials ) {
					return null;
				}
				// The VISIBLE social strip: the union of its icon links' boxes. The
				// wrapper is often a full-width block with the icons left-aligned
				// inside it (virtuallyjamaica's `.footer-social`), so the wrapper's own
				// box reads as centred even when the icons hug the left edge.
				const groupLinks = iconLinks.filter( ( anchor ) => socials.contains( anchor ) );
				const union = ( elements: Element[] ) => {
					const rects = elements.map( box );
					if ( rects.length === 0 ) {
						return null;
					}
					const left = Math.min( ...rects.map( ( rect ) => rect.x ) );
					const right = Math.max( ...rects.map( ( rect ) => rect.x + rect.width ) );
					const top = Math.min( ...rects.map( ( rect ) => rect.y ) );
					const bottom = Math.max( ...rects.map( ( rect ) => rect.y + rect.height ) );
					return { x: left, y: top, width: right - left, height: bottom - top };
				};
				const socialsRect = union( groupLinks.length > 0 ? groupLinks : iconLinks );
				const logo =
					[ ...footer.querySelectorAll( 'img' ) ].find( ( img ) =>
						/logo|brand/i.test( img.getAttribute( 'src' ) ?? '' )
					) ?? footer.querySelector( '.site-footer-logo img' );
				// The ROW: the social group's and the logo's common ancestor.
				const ancestors = new Set< Element >();
				for ( let node: Element | null = logo ?? socials; node; node = node.parentElement ) {
					ancestors.add( node );
				}
				let row: Element | null = socials;
				while ( row && ! ancestors.has( row ) ) {
					row = row.parentElement;
				}
				const rowRect = ( row ?? footer ).getBoundingClientRect();
				const alignOf = ( rect: DOMRect | ReturnType< typeof union > | null ): 'start' | 'center' | 'end' | undefined => {
					if ( ! rect || rect.width <= 0 ) {
						return undefined;
					}
					const centre = rect.x + rect.width / 2;
					if ( centre < rowRect.x + rowRect.width / 3 ) {
						return 'start';
					}
					if ( centre > rowRect.x + ( rowRect.width * 2 ) / 3 ) {
						return 'end';
					}
					return 'center';
				};
				const entry: {
					logo?: string;
					socials?: string;
					logoHeight?: string;
					divider?: boolean;
					social?: { size?: string; radius?: string; bg?: string; ink?: string };
					text?: {
						size?: string;
						weight?: string;
						ink?: string;
						linkInk?: string;
						align?: 'start' | 'center' | 'end';
					};
				} = {};
				const logoAlign = alignOf( logo ? box( logo ) : null );
				if ( logoAlign ) {
					entry.logo = logoAlign;
				}
				// The mark's RENDERED height: the template caps it at 3rem, while a
				// builder footer often renders the full asset (virtuallyjamaica: 62px).
				if ( logo ) {
					const height = Math.round( box( logo ).height );
					if ( height > 0 ) {
						entry.logoHeight = `${ height }px`;
					}
				}
				const socialsAlign = alignOf( socialsRect );
				if ( socialsAlign ) {
					entry.socials = socialsAlign;
				}
				// The social BADGE box. A builder's filled style is a rounded SQUARE
				// (Kadence: 51px, r3, palette-7 bg) — the template's default 2.25rem
				// circle is a different component, not a tuning difference.
				const badge = groupLinks[ 0 ] ?? iconLinks[ 0 ];
				if ( badge ) {
					const badgeStyle = getComputedStyle( badge );
					const badgeRect = box( badge );
					const side = Math.round( Math.min( badgeRect.width, badgeRect.height ) );
					const social: { size?: string; radius?: string; bg?: string; ink?: string } = {};
					if ( side > 0 ) {
						social.size = `${ side }px`;
					}
					// `0px` is the answer for a bare icon strip — record it as-is so the
					// rebuild does not paint a chip the source does not have.
					if ( badgeStyle.borderTopLeftRadius ) {
						social.radius = badgeStyle.borderTopLeftRadius;
					}
					const badgeBg = badgeStyle.backgroundColor;
					if ( badgeBg && badgeBg !== 'rgba(0, 0, 0, 0)' && badgeBg !== 'transparent' ) {
						social.bg = badgeBg;
					}
					if ( badgeStyle.color ) {
						social.ink = badgeStyle.color;
					}
					if ( Object.keys( social ).length > 0 ) {
						entry.social = social;
					}
				}
				// The footer's TEXT line (the © row). A builder centres its `footer-html`
				// block at its own small type scale; the rebuild renders footer blocks as
				// left-aligned body copy, so the © line lands a size and a weight off.
				const textNode =
					footer.querySelector(
						'.footer-html-inner p, .footer-html p, .site-info p, .site-copyright, [class*="copyright" i], small'
					);
				if ( textNode ) {
					const textStyle = getComputedStyle( textNode );
					const text: {
						size?: string;
						weight?: string;
						ink?: string;
						linkInk?: string;
						align?: 'start' | 'center' | 'end';
					} = {};
					if ( textStyle.fontSize ) {
						text.size = textStyle.fontSize;
					}
					if ( textStyle.fontWeight ) {
						text.weight = textStyle.fontWeight;
					}
					if ( textStyle.color ) {
						text.ink = textStyle.color;
					}
					// The ink a LINK inside the line wears — a builder's palette highlight,
					// not necessarily the site accent.
					const textLink = textNode.querySelector( 'a' );
					if ( textLink ) {
						const linkInk = getComputedStyle( textLink ).color;
						if ( linkInk ) {
							text.linkInk = linkInk;
						}
					}
					const align = textStyle.textAlign;
					if ( align === 'center' || align === 'right' || align === 'end' ) {
						text.align = align === 'right' || align === 'end' ? 'end' : 'center';
					} else if ( align === 'left' || align === 'start' ) {
						text.align = 'start';
					}
					if ( Object.keys( text ).length > 0 ) {
						entry.text = text;
					}
				}
				// The hairline above the copyright bar. A builder puts it on the row's
				// bottom edge (virtuallyjamaica's `.row.footer-border.border-bottom`); a
				// rebuild carries it as the copyright bar's top border. Either counts,
				// on either side.
				let divider = false;
				if ( row && row !== footer ) {
					divider = Number.parseFloat( getComputedStyle( row ).borderBottomWidth ) > 0;
				}
				if ( ! divider ) {
					const copyrightNode =
						footer.querySelector( '.site-copyright, [class*="copyright" i], small' ) ?? null;
					for ( let node = copyrightNode; node && node !== footer; node = node.parentElement ) {
						if ( Number.parseFloat( getComputedStyle( node ).borderTopWidth ) > 0 ) {
							divider = true;
							break;
						}
					}
				}
				entry.divider = divider;
				return entry;
			} );
			if ( ! measured ) {
				continue;
			}
			const entry: {
				logo?: 'start' | 'center' | 'end';
				socials?: 'start' | 'center' | 'end';
				logoHeight?: string;
			} = {};
			if ( measured.logo === 'start' || measured.logo === 'center' || measured.logo === 'end' ) {
				entry.logo = measured.logo;
			}
			if ( measured.socials === 'start' || measured.socials === 'center' || measured.socials === 'end' ) {
				entry.socials = measured.socials;
			}
			if ( typeof measured.logoHeight === 'string' && /^\d+px$/.test( measured.logoHeight ) ) {
				entry.logoHeight = measured.logoHeight;
			}
			if ( Object.keys( entry ).length > 0 ) {
				out[ device ] = entry;
			}
			if ( device === 'desktop' && typeof measured.divider === 'boolean' ) {
				out.divider = measured.divider;
			}
			// The badge box and the © line's type are whole-element facts (they do
			// not migrate with the viewport the way the row's alignment does).
			if ( device === 'desktop' ) {
				if ( measured.social ) {
					out.social = measured.social;
				}
				if ( measured.text ) {
					out.text = measured.text;
				}
			}
		}
		return out;
	} finally {
		await browser.close();
	}
}

/**
 * Measure the source's footer SOCIAL links — every icon-only anchor in the
 * footer's social group, with its href, icon class and a readable label.
 *
 * The old `chrome.social` fact was never written by a harvester (the four links
 * on virtuallyjamaica were hand-seeded), so two of the source's six networks
 * were dropped. The browser is the right reader: it sees the rendered anchors,
 * their resolved hrefs and the source's own `fab fa-*` classes, which the
 * rebuild can draw with the source's FontAwesome sheet (`socialIconCss`).
 *
 * FAIL-SOFT: no footer or no icon links returns an empty array.
 */
export async function measureFooterSocials( options: {
	url: string;
	timeout?: number;
} ): Promise< NonNullable< ForgeChrome[ 'social' ] > > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		return await page.evaluate( () => {
			const footer = document.querySelector(
				'footer, .site-footer, #footer, .brando-footer, [role="contentinfo"]'
			);
			if ( ! footer ) {
				return [];
			}
			const readable = ( value: string ): string => {
				const words = value
					.replace( /^(?:fab|fas|far|fal|fa)\s+/i, '' )
					.replace( /^fa-/, '' )
					.replace( /-(?:g|in|alt|square|f)$/i, '' )
					.split( /[-_\s]+/ )
					.filter( Boolean );
				const key = words.join( ' ' ).toLowerCase();
				const known: Record< string, string > = {
					facebook: 'Facebook',
					twitter: 'Twitter',
					x: 'X',
					youtube: 'YouTube',
					linkedin: 'LinkedIn',
					instagram: 'Instagram',
					dribbble: 'Dribbble',
					'google plus': 'Google Plus',
					googleplus: 'Google Plus',
					pinterest: 'Pinterest',
					tiktok: 'TikTok',
					whatsapp: 'WhatsApp',
				};
				if ( known[ key ] ) {
					return known[ key ];
				}
				return words
					.map( ( part ) => part.charAt( 0 ).toUpperCase() + part.slice( 1 ) )
					.join( ' ' );
			};
			const links: Array< { label?: string; href: string; icon?: string } > = [];
			const seen = new Set< string >();
			for ( const anchor of [ ...footer.querySelectorAll( 'a' ) ] ) {
				const rect = anchor.getBoundingClientRect();
				if ( rect.width < 8 || rect.width > 80 || rect.height < 8 || rect.height > 80 ) {
					continue;
				}
				const glyph = anchor.querySelector( 'i' );
				const hasGraphic = Boolean( glyph || anchor.querySelector( 'svg, img' ) );
				if ( ! hasGraphic ) {
					continue;
				}
				const href = anchor.getAttribute( 'href' ) ?? '';
				const icon = glyph ? String( glyph.getAttribute( 'class' ) ?? '' ).trim() : undefined;
				const label =
					anchor.getAttribute( 'aria-label' )?.trim() ||
					anchor.getAttribute( 'title' )?.trim() ||
					( icon ? readable( icon ) : undefined );
				const key = `${ href }|${ icon ?? '' }|${ label ?? '' }`;
				if ( seen.has( key ) ) {
					continue;
				}
				seen.add( key );
				links.push( { ...( label ? { label } : {} ), href, ...( icon ? { icon } : {} ) } );
				if ( links.length >= 12 ) {
					break;
				}
			}
			return links;
		} );
	} finally {
		await browser.close();
	}
}

/**
 * Measure the source's OPENED mobile menu — the surface, ink and rhythm of the
 * panel a collapsed nav reveals.
 *
 * Toggling `display` is not enough: a builder paints the panel on its own layer.
 * virtuallyjamaica's Brando menu is an absolutely positioned
 * `rgba(0,0,0,0.95)` panel under a fixed TRANSPARENT header, so a rebuild that
 * only shows the links paints white text straight onto the hero photo — the
 * menu is unreadable on any band that is not dark (2026-11-12).
 *
 * Method: load at 390×844, click the measured toggle, then find the panel as the
 * EYE does — the painted box that starts at the header's bottom edge (or covers
 * the screen) and carries an opaque surface or a gradient. Everything else (the
 * link pitch, the inset, the overlay behaviour) is read off that box.
 *
 * FAIL-SOFT: no toggle → `undefined`; a toggle whose panel stays invisible →
 * `{ overlay: false }`, and the rebuild derives a readable surface instead.
 */
export async function measureMobileNav( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeMobileNav | undefined > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( {
			viewport: { width: 390, height: 844 },
			deviceScaleFactor: 1,
			isMobile: true,
			hasTouch: true,
		} ) );
		const page = await context.newPage();
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );
		const closed = await page.evaluate( () => {
			const TOGGLE = /(?:^|\s)(?:navbar-toggle|menu-toggle|nav-toggle|mobile-toggle|hamburger|burger|aux-menu-toggle|toggle-menu)(?:\s|$)/i;
			const header = document.querySelector( 'header, #masthead, #header, .site-header, nav' ) ?? document.body;
			for ( const node of header.querySelectorAll( 'button, a, [role="button"]' ) ) {
				const element = node as HTMLElement;
				const classes = typeof element.className === 'string' ? element.className : '';
				const declared =
					element.hasAttribute( 'aria-expanded' ) ||
					element.hasAttribute( 'data-toggle' ) ||
					element.hasAttribute( 'data-bs-toggle' );
				if ( ! declared && ! TOGGLE.test( classes ) ) {
					continue;
				}
				const style = getComputedStyle( element );
				const box = element.getBoundingClientRect();
				if ( style.display === 'none' || style.visibility === 'hidden' || box.width < 1 || box.height < 1 ) {
					continue;
				}
				// Measure the CLOSED layout first, then open it: the panel can grow the
				// header (in-flow disclosure) and the header's bottom edge would move.
				const before = {
					headerBottom: Math.round( header.getBoundingClientRect().bottom ),
					scrollHeight: document.documentElement.scrollHeight,
				};
				element.click();
				return before;
			}
			return null;
		} );
		if ( ! closed ) {
			return undefined;
		}
		await page.waitForTimeout( 800 );
		const facts = await page.evaluate( ( closed ) => {
			const alpha = ( value: string ): number => {
				const match = /rgba?\(([^)]+)\)/.exec( value );
				if ( ! match ) {
					return value === 'transparent' ? 0 : 1;
				}
				const parts = match[ 1 ].split( /[,/]/ ).map( ( part ) => part.trim() ).filter( Boolean );
				return parts.length >= 4 ? Number( parts[ 3 ] ) : 1;
			};
			// The panel is found the way the EYE finds it: the container of the menu
			// links, then the first ancestor that actually PAINTS a surface. Picking
			// the biggest painted box instead caught the page band behind the header
			// (virtuallyjamaica's red hero, 8302px tall).
			const header = document.querySelector( 'header, #masthead, #header, .site-header, nav' ) ?? document.body;
			const toggle = ( () => {
				for ( const node of header.querySelectorAll( 'button, a, [role="button"]' ) ) {
					const element = node as HTMLElement;
					const classes = typeof element.className === 'string' ? element.className : '';
					const declared =
						element.hasAttribute( 'aria-expanded' ) ||
						element.hasAttribute( 'data-toggle' ) ||
						element.hasAttribute( 'data-bs-toggle' );
					if ( declared || /(?:^|\s)(?:navbar-toggle|menu-toggle|nav-toggle|mobile-toggle|hamburger|burger|aux-menu-toggle|toggle-menu)(?:\s|$)/i.test( classes ) ) {
						return element;
					}
				}
				return null;
			} )();
			const menuLinks = [ ...header.querySelectorAll( 'a' ) ].filter( ( link ) => {
				const box = link.getBoundingClientRect();
				return (
					box.height >= 8 &&
					box.width >= 20 &&
					box.top >= closed.headerBottom - 4 &&
					box.top < innerHeight &&
					link.textContent.trim().length > 0
				);
			} );
			// A builder may TELEPORT the opened menu out of the header (Flatsome
			// clones it into an `.mfp-wrap` off-canvas appended to <body>). The
			// in-header walk then finds nothing and used to report `overlay: false` —
			// "the source pushes the page down" — for a full-screen fixed sheet
			// (krishandramikasavethe.world, 2026-11-19: a 390×844 `#0a0a0a` overlay
			// against `#main` at y=0). Re-find the links in the document when the
			// header holds none: they must sit inside a POSITIONED sheet that covers
			// a real part of the viewport, so a cookie bar or a stray positioned link
			// is not mistaken for the menu.
			if ( menuLinks.length === 0 ) {
				for ( const link of document.querySelectorAll( 'a' ) ) {
					const box = link.getBoundingClientRect();
					if ( box.height < 8 || box.width < 20 || ! link.textContent.trim() ) {
						continue;
					}
					for ( let node = link.parentElement; node && node !== document.body; node = node.parentElement ) {
						const position = getComputedStyle( node ).position;
						if ( position !== 'fixed' && position !== 'absolute' ) {
							continue;
						}
						const sheet = node.getBoundingClientRect();
						if ( sheet.width >= innerWidth * 0.5 && sheet.height >= innerHeight * 0.4 ) {
							menuLinks.push( link );
						}
						break;
					}
				}
			}
			if ( menuLinks.length === 0 ) {
				return { overlay: false };
			}
			// The deepest node containing EVERY menu link — the list/panel wrapper.
			const shared = new Set< Element >();
			for ( let node: Element | null = menuLinks[ 0 ]; node; node = node.parentElement ) {
				shared.add( node );
			}
			for ( const link of menuLinks.slice( 1 ) ) {
				for ( const node of [ ...shared ] ) {
					if ( ! node.contains( link ) ) {
						shared.delete( node );
					}
				}
			}
			let list: Element | null = null;
			for ( let node = menuLinks[ 0 ].parentElement; node; node = node.parentElement ) {
				if ( shared.has( node ) ) {
					list = node;
					break;
				}
			}
			if ( ! list ) {
				return { overlay: false };
			}
			// Walk UP for the painted surface, and stop at the disclosure's own row:
			// past it lies the page, and the page is not the menu.
			const stopAt = toggle ? ( toggle.parentElement ?? header ) : header;
			let panel: Element | null = null;
			for ( let node: Element | null = list; node; node = node.parentElement ) {
				const style = getComputedStyle( node );
				const hasGradient = Boolean( style.backgroundImage ) && style.backgroundImage !== 'none';
				if ( alpha( style.backgroundColor ) >= 0.9 || hasGradient ) {
					panel = node;
					break;
				}
				if ( node === stopAt || node === header ) {
					break;
				}
			}
			const surface = panel ?? list;
			const surfaceStyle = getComputedStyle( surface );
			const surfaceBox = surface.getBoundingClientRect();
			const opaque = alpha( surfaceStyle.backgroundColor ) >= 0.9;
			const boxes = menuLinks.map( ( link ) => {
				const box = link.getBoundingClientRect();
				return {
					top: box.top,
					color: getComputedStyle( link ).color,
					area: box.width * box.height,
				};
			} );
			const pitches: number[] = [];
			for ( let i = 1; i < boxes.length; i += 1 ) {
				const pitch = boxes[ i ].top - boxes[ i - 1 ].top;
				if ( pitch > 4 ) {
					pitches.push( pitch );
				}
			}
			pitches.sort( ( a, b ) => a - b );
			// The drawer's ink is the colour the MENU uses, not its largest (or
			// first) row — the current page's row is painted in the accent
			// (eca.directory's "Home"), so taking one link reported the ACTIVE
			// state as the menu colour and the rebuild painted every drawer link
			// accent (2026-11-23). Vote by AREA so one highlighted row cannot
			// outvote the rest.
			const areaByColor = new Map< string, number >();
			for ( const box of boxes ) {
				areaByColor.set( box.color, ( areaByColor.get( box.color ) ?? 0 ) + box.area );
			}
			const dominantInk = [ ...areaByColor.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] )[ 0 ]?.[ 0 ];
			const position = getComputedStyle( panel ?? list ).position;
			return {
				...( opaque
					? { background: surfaceStyle.backgroundColor }
					: panel && surfaceStyle.backgroundImage !== 'none'
						? { background: surfaceStyle.backgroundImage }
						: {} ),
				...( dominantInk ? { ink: dominantInk } : {} ),
				padX: Math.round( Number.parseFloat( surfaceStyle.paddingLeft ) || 0 ),
				padY: Math.round( Number.parseFloat( surfaceStyle.paddingTop ) || 0 ),
				...( pitches.length > 0 ? { itemPitch: Math.round( pitches[ Math.floor( pitches.length / 2 ) ] ) } : {} ),
				overlay: position === 'absolute' || position === 'fixed' || document.documentElement.scrollHeight <= closed.scrollHeight + 4,
				fullWidth: surfaceBox.width >= innerWidth - 2,
			};
		}, closed );
		return facts;
	} finally {
		await browser.close();
	}
}

/**
 * Measure the source's mobile nav disclosure: the button a builder shows at
 * narrow widths to open its menu.
 *
 * Presence is a markup fact (`design.ts` reads the control and its label);
 * WHERE it appears is only knowable from a browser. Brando collapses its nav
 * below 991px, Bootstrap's default is 768px, and a builder can pick anything —
 * so the rebuild collapses at the widths the source measured, rather than at a
 * guessed breakpoint that would either strand links behind a hidden menu on a
 * wide screen or render a wrapped stack where the source shows a hamburger
 * (virtuallyjamaica at 390px: 6 links over 3 rows).
 *
 * FAIL-SOFT: a page with no toggle returns `undefined` and the rebuild keeps
 * the nav inline at every width, which is what the source does too.
 */
export async function measureNavToggle( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeChrome[ 'navToggle' ] > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		await settle( page );

		const visibleAt = async ( device: DeviceKey ): Promise< boolean > => {
			const { width, height } = BAND_FACT_VIEWPORTS[ device ];
			await page.setViewportSize( { width, height } );
			await page.waitForTimeout( 250 );
			return page.evaluate( () => {
				const TOGGLE = /(?:^|\s)(?:navbar-toggle|menu-toggle|nav-toggle|mobile-toggle|hamburger|burger|aux-menu-toggle|toggle-menu)(?:\s|$)/i;
				const header = document.querySelector( 'header, #masthead, #header, .site-header, nav' ) ?? document.body;
				for ( const node of header.querySelectorAll( 'button, a, [role="button"]' ) ) {
					const element = node as HTMLElement;
					const classes = typeof element.className === 'string' ? element.className : '';
					const declared =
						element.hasAttribute( 'aria-expanded' ) ||
						element.hasAttribute( 'data-toggle' ) ||
						element.hasAttribute( 'data-bs-toggle' );
					if ( ! declared && ! TOGGLE.test( classes ) ) {
						continue;
					}
					const style = getComputedStyle( element );
					const box = element.getBoundingClientRect();
					if ( style.display === 'none' || style.visibility === 'hidden' || box.width < 1 || box.height < 1 ) {
						continue;
					}
					return true;
				}
				return false;
			} );
		};

		const visible = {
			desktop: await visibleAt( 'desktop' ),
			tablet: await visibleAt( 'tablet' ),
			mobile: await visibleAt( 'mobile' ),
		};
		if ( ! visible.desktop && ! visible.tablet && ! visible.mobile ) {
			return undefined;
		}
		return { visible };
	} finally {
		await browser.close();
	}
}

/**
 * The source's top contact strip, as the browser sees it.
 *
 * `analyzeChrome` can only read the strip's TEXT (two `<p>` lines). The
 * structure around that text is what makes the strip recognisable: each line
 * sits beside an icon glyph (`auxicon-location`, `auxicon-phone-classic-on`),
 * the address is two lines from a `<br>`, the items are a right-floated flex
 * group, and the icons are large and painted in the site accent. None of that
 * is in the text, and none of it is knowable from CSS (the rules live in
 * vendor classes) — so it is measured, like every other chrome fact.
 *
 * FAIL-SOFT: a page with no top strip returns `undefined` and the rebuild keeps
 * the text-only lines it always rendered.
 */
export async function measureTopbar( options: {
	url: string;
	timeout?: number;
} ): Promise< ForgeTopbarFacts | undefined > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		// A transition/scroll animation mid-flight moves the strip's box.
		await page.addStyleTag( {
			content: '*,*::before,*::after{transition:none!important;animation-duration:0s!important}',
		} );
		await settle( page );
		return await page.evaluate( () => {
			const TOPBAR = [
				'#top-header',
				'[id*="top-header"]',
				'[class*="top-header"]',
				'[class*="topbar"]',
				'[class*="top-bar"]',
			];
			let bar: Element | null = null;
			for ( const selector of TOPBAR ) {
				try {
					const node = document.querySelector( selector );
					if ( node && node.getBoundingClientRect().height >= 10 ) {
						bar = node;
						break;
					}
				} catch {
					// Invalid selector — try the next.
				}
			}
			if ( ! bar ) {
				return undefined;
			}
			const barRect = bar.getBoundingClientRect();
			const barStyle = getComputedStyle( bar );
			let contentLeft = barRect.left + ( parseFloat( barStyle.paddingLeft ) || 0 );
			let contentRight = barRect.right - ( parseFloat( barStyle.paddingRight ) || 0 );
			// The bar itself is usually flush; the GUTTER lives on its inner
			// container (jayainc: `.aux-container { padding: 0 35px }`). Walk up from
			// the first item to the nearest padded ancestor, or the alignment
			// comparison measures against the viewport edge and finds nothing.
			const paddedAncestor = ( start: Element | null ): Element | null => {
				for ( let node = start; node && node !== bar; node = node.parentElement ) {
					const style = getComputedStyle( node );
					if ( ( parseFloat( style.paddingLeft ) || 0 ) > 0 || ( parseFloat( style.paddingRight ) || 0 ) > 0 ) {
						return node;
					}
				}
				return null;
			};

			const isIcon = ( el: Element ): boolean =>
				/i(?:con|co|glyph)/i.test( el.getAttribute( 'class' ) ?? '' ) && ! ( el.textContent ?? '' ).trim();
			const itemText = ( el: Element ): string => {
				const raw = ( ( el as HTMLElement ).innerText ?? el.textContent ?? '' )
					.replace( /[\t\u00a0 ]+/g, ' ' )
					.replace( / *\n */g, '\n' )
					.trim();
				return raw;
			};

			// The INNERMOST containers that hold an icon AND real text: the strip's
			// items. A wrapper above them (the group) holds neither a direct icon
			// nor text of its own, so it never wins.
			const itemNodes: Element[] = [];
			for ( const el of Array.from( bar.querySelectorAll( '*' ) ) ) {
				if ( itemNodes.some( ( item ) => item.contains( el ) ) ) {
					continue;
				}
				const icon = Array.from( el.children ).find( isIcon );
				if ( ! icon || itemText( el ).length === 0 ) {
					continue;
				}
				itemNodes.push( el );
			}
			// No icons in the source strip — the paragraphs ARE the items.
			if ( itemNodes.length === 0 ) {
				for ( const p of Array.from( bar.querySelectorAll( 'p, a' ) ) ) {
					if ( itemText( p ).length > 0 ) {
						itemNodes.push( p );
					}
				}
			}

			const items = itemNodes.map( ( el ) => {
				const icon = Array.from( el.children ).find( isIcon );
				const link = el.matches( 'a[href]' ) ? el : el.querySelector( 'a[href]' ) ?? el.closest( 'a[href]' );
				return {
					text: itemText( el ),
					...( icon?.getAttribute( 'class' ) ? { icon: ( icon.getAttribute( 'class' ) ?? '' ).trim() } : {} ),
					...( link?.getAttribute( 'href' ) ? { href: link.getAttribute( 'href' ) as string } : {} ),
				};
			} );
			if ( items.length === 0 ) {
				return undefined;
			}
			// Icon-only links (the source's leading social glyphs). They are not
			// items — no text — and they sit at the bar's other end.
			const socials: Array< { icon: string; href?: string } > = [];
			for ( const link of Array.from( bar.querySelectorAll( 'a[href]' ) ) ) {
				if ( itemNodes.some( ( item ) => item.contains( link ) ) ) {
					continue;
				}
				if ( ( link.textContent ?? '' ).trim().length > 0 ) {
					continue;
				}
				const icon = Array.from( link.querySelectorAll( 'i, span' ) ).find( isIcon );
				if ( ! icon ) {
					continue;
				}
				socials.push( {
					icon: ( icon.getAttribute( 'class' ) ?? '' ).trim(),
					href: link.getAttribute( 'href' ) as string,
				} );
			}

			const rects = itemNodes.map( ( el ) => el.getBoundingClientRect() );
			const gutterNode = paddedAncestor( itemNodes[ 0 ]?.parentElement ?? null );
			if ( gutterNode ) {
				const gutterRect = gutterNode.getBoundingClientRect();
				const gutterStyle = getComputedStyle( gutterNode );
				contentLeft = gutterRect.left + ( parseFloat( gutterStyle.paddingLeft ) || 0 );
				contentRight = gutterRect.right - ( parseFloat( gutterStyle.paddingRight ) || 0 );
			}
			const groupLeft = Math.min( ...rects.map( ( rect ) => rect.left ) );
			const groupRight = Math.max( ...rects.map( ( rect ) => rect.right ) );
			const groupCenter = ( groupLeft + groupRight ) / 2;
			const contentCenter = ( contentLeft + contentRight ) / 2;
			const snap = ( value: number ): string => `${ Math.round( value * 100 ) / 100 }px`;
			const align =
				Math.abs( groupRight - contentRight ) <= 40
					? 'end'
					: Math.abs( groupLeft - contentLeft ) <= 40
						? 'start'
						: Math.abs( groupCenter - contentCenter ) <= 40
							? 'center'
							: undefined;

			const firstIcon = bar.querySelector( 'i, span' );
			const iconStyle = firstIcon ? getComputedStyle( firstIcon ) : null;
			const ordered = [ ...rects ].sort( ( a, b ) => a.left - b.left );
			const gaps = ordered
				.slice( 1 )
				.map( ( rect, index ) => rect.left - ordered[ index ].right )
				.filter( ( gap ) => gap > 0 );

			return {
				items,
				...( socials.length > 0 ? { socials } : {} ),
				...( align ? { align } : {} ),
				height: snap( barRect.height ),
				...( iconStyle && firstIcon && isIcon( firstIcon )
					? {
							iconSize: iconStyle.fontSize,
							iconInk: iconStyle.color,
							iconGap: snap( parseFloat( iconStyle.marginRight ) || 0 ),
						}
					: {} ),
				...( gaps.length > 0 ? { itemGap: snap( Math.max( ...gaps ) ) } : {} ),
			};
		} );
	} finally {
		await browser.close();
	}
}

/**
 * Measure the sticky header: does the source pin it, and does its appearance
 * change once the page scrolls?
 *
 * Why a measurement rather than a stylesheet read: the theme adds a class on
 * scroll (`shrink`, `is-sticky`, `navbar-fixed`, `aux-logo-sticky`) and that
 * class carries no colours in the markup — the background lives in a selector
 * the analyzer would have to guess at. Scrolling a real page and reading the
 * computed style is the only faithful source, and it is the same discipline the
 * band boxes use.
 *
 * Header candidates are structural (a `<header>`, the masthead, or the nav),
 * never a theme class, so the pass works on any builder. The pass is
 * FAIL-SOFT: a page with no header returns `{ sticky: false }`.
 */
export async function measureStickyHeader( options: { url: string; timeout?: number } ): Promise< ForgeStickyHeader > {
	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const context = await browser.newContext( gateContextOptions( { deviceScaleFactor: 1 } ) );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.goto( options.url, { waitUntil: 'load', timeout: options.timeout ?? 90000 } );
		// Fonts decide the header height; transitions would make the pinned
		// snapshot read a mid-animation colour.
		await page.addStyleTag( {
			content:
				'*,*::before,*::after{transition:none!important;animation-duration:0s!important}',
		} );
		await page.evaluate( async () => {
			const doc = document as Document & { fonts?: { ready: Promise< unknown > } };
			if ( doc.fonts ) {
				await doc.fonts.ready;
			}
		} );
		return await page.evaluate( async () => {
			const CANDIDATES = [
				'header.site-header',
				'header',
				'#masthead',
				'#header',
				'.site-header',
				'[class*="masthead"]',
				'[class*="site-header"]',
				'nav.navbar',
				'[class*="navbar"]',
				'nav',
			];
			let header: Element | null = null;
			for ( const selector of CANDIDATES ) {
				let node: Element | null = null;
				try {
					node = document.querySelector( selector );
				} catch {
					node = null;
				}
				if ( node && node.getBoundingClientRect().height >= 30 && node.querySelector( 'a' ) ) {
					header = node;
					break;
				}
			}
			if ( ! header ) {
				return { sticky: false };
			}
			const read = ( el: Element ) => {
				const style = getComputedStyle( el );
				const rect = el.getBoundingClientRect();
				return {
					bg: style.backgroundColor,
					shadow: style.boxShadow,
					height: Math.round( rect.height ),
					position: style.position,
					classes: el.getAttribute( 'class' ) ?? '',
				};
			};
			// The chrome ink lives on the TEXT nodes, never on the header element
			// itself (a transparent header computes black) nor on the first anchor
			// (Flatsome's first anchor is an empty banner link that computes the
			// accent red). The most frequent colour among text-bearing nodes is the
			// ink the source actually renders.
			const inkOf = ( el: Element | null ): string | undefined => {
				if ( ! el ) {
					return undefined;
				}
				const counts = new Map< string, number >();
				for ( const node of [ el, ...el.querySelectorAll( '*' ) ] ) {
					const carriesText = [ ...node.childNodes ].some(
						( child ) => child.nodeType === 3 && ( child.textContent ?? '' ).trim().length > 0
					);
					if ( ! carriesText ) {
						continue;
					}
					const rect = node.getBoundingClientRect();
					if ( rect.width < 2 || rect.height < 2 ) {
						continue;
					}
					const color = getComputedStyle( node ).color;
					counts.set( color, ( counts.get( color ) ?? 0 ) + 1 );
				}
				const best = [ ...counts.entries() ].sort( ( a, b ) => b[ 1 ] - a[ 1 ] )[ 0 ];
				if ( best ) {
					return best[ 0 ];
				}
				const link = el.querySelector( 'a' );
				return link ? getComputedStyle( link ).color : undefined;
			};
			// The strip itself is often a painted CHILD, not the header element
			// (Flatsome's `.header-bg-color` paints #0a0a0a; the header stays
			// transparent). Returns the first full-width painted descendant.
			const fillOf = ( el: Element | null, minHeight = 30 ) => {
				if ( ! el ) {
					return undefined;
				}
				return [ ...el.querySelectorAll( '*' ) ]
					.map( ( node ) => ( { style: getComputedStyle( node ), rect: node.getBoundingClientRect() } ) )
					.filter(
						( { style, rect } ) =>
							!/^rgba\(0, 0, 0, 0\)$/.test( style.backgroundColor ) &&
							rect.height >= minHeight &&
							rect.width >= window.innerWidth * 0.8
					)
					.map( ( { style, rect } ) => ( { bg: style.backgroundColor, height: Math.round( rect.height ) } ) )[ 0 ];
			};
			// Header-ish nodes only — a `position: fixed` ad bar must never win.
			const headerish = [ ...document.querySelectorAll( 'header, [class*="header"], [class*="masthead"], [class*="navbar"], [class*="sticky"], [class*="stuck"]' ) ];
			const fixedAtRest = new Set(
				headerish.filter( ( node ) => {
					try {
						return getComputedStyle( node ).position === 'fixed';
					} catch {
						return false;
					}
				} )
			);

			const rest = read( header );
			const restInk = inkOf( header );
			// A fill only stands for the header's OWN surface when it covers most of
			// the header box — the topbar is a 30px strip inside a 158px header and
			// must not repaint the whole chrome red.
			const restFill = fillOf( header, Math.max( 30, rest.height * 0.6 ) );
			window.scrollTo( 0, Math.min( 600, Math.max( 200, window.innerHeight ) ) );
			window.dispatchEvent( new Event( 'scroll' ) );
			await new Promise( ( resolve ) => setTimeout( resolve, 1200 ) );
			const pinned = read( header );
			// The pinned strip can be a JS-injected CLONE in another subtree: Flatsome's
			// `sticky-jump` duplicates the header into a fixed `.header-wrapper.stuck`
			// (70px, #0a0a0a) and leaves the original where it was. Anything header-ish
			// that is fixed/sticky at the top of the viewport after scrolling and was
			// not fixed at rest IS the source's pinned header.
			const strip = headerish
				.filter( ( node ) => {
					if ( fixedAtRest.has( node ) ) {
						return false;
					}
					let style: CSSStyleDeclaration;
					let rect: DOMRect;
					try {
						style = getComputedStyle( node );
						rect = node.getBoundingClientRect();
					} catch {
						return false;
					}
					return (
						( style.position === 'fixed' || style.position === 'sticky' ) &&
						rect.height >= 30 &&
						rect.width >= window.innerWidth * 0.6 &&
						rect.top <= 8 &&
						Boolean( node.querySelector( 'a' ) )
					);
				} )
				.sort( ( a, b ) => a.getBoundingClientRect().top - b.getBoundingClientRect().top )[ 0 ];
			const stripInfo = strip ? read( strip ) : undefined;
			const stripInk = inkOf( strip );
			const stripFill = stripInfo ? fillOf( strip, Math.max( 30, stripInfo.height * 0.5 ) ) : undefined;
			window.scrollTo( 0, 0 );

			const gained = ( from: ReturnType< typeof read >, to: ReturnType< typeof read > ) =>
				to.classes
					.split( /\s+/ )
					.some( ( name ) => name && !from.classes.split( /\s+/ ).includes( name ) && /sticky|shrink|pinned|scrolled|scroll-nav|is-scroll|stuck/i.test( name ) );
			const classGained = gained( rest, pinned );
			const pinsByStyle =
				[ rest, pinned, stripInfo ]
					.filter( ( value ): value is NonNullable< typeof value > => Boolean( value ) )
					.some( ( value ) => value.position === 'fixed' || value.position === 'sticky' );
			// OUT OF FLOW at rest (`absolute` / `fixed`) is a different fact from
			// PINNING on scroll. An `absolute` header sits at y=0 with the first band
			// flowing beneath it — the source's overlay — and it never pins. The early
			// return below used to discard every resting fact for it (virtuallysrilanka:
			// `position:absolute` over a red hero), so the rebuild kept the header in
			// the flow: the band started one header-height lower and a white+grey SVG
			// wordmark sat on the near-white page background instead of the red band.
			const floats = rest.position === 'absolute' || rest.position === 'fixed';
			const sticky = pinsByStyle || classGained;
			if ( ! sticky && ! floats ) {
				return { sticky: false };
			}
			const clean = ( value: string | undefined ) => ( value === undefined || /^rgba\(0, 0, 0, 0\)$/.test( value ) ? undefined : value );
			const shadow = ( stripInfo?.shadow ?? pinned.shadow ) === 'none' ? undefined : stripInfo?.shadow ?? pinned.shadow;
			// Background: the injected strip's fill wins, then the strip, then the header.
			const restBg = clean( restFill?.bg ) ?? clean( rest.bg );
			const pinnedBg = clean( stripFill?.bg ) ?? clean( stripInfo?.bg ) ?? clean( pinned.bg );
			const bgChanged = Boolean( pinnedBg ) && pinnedBg !== restBg;
			// Height: the strip's own box when a clone exists, else a shrunk header.
			const headerShrank = Math.abs( pinned.height - rest.height ) >= 2;
			const pinnedHeight = stripInfo
				? stripInfo.height
				: headerShrank
					? pinned.height
					: stripFill?.height;
			return {
				sticky,
				// `fixed` / `absolute` is the source's own overlay: the header floats
				// OVER the first band, so a rebuild that keeps it in the flow pushes
				// that band down and leaves chrome sitting on the page background.
				position: rest.position,
				...( restBg ? { restBg } : {} ),
				...( clean( restInk ) ? { restInk: clean( restInk ) } : {} ),
				// The resting height is a fact whether or not the header also shrinks:
				// the rebuild renders the header at REST and shrinks it when pinned, so
				// omitting it left a 47px header where the source has 75px (and the
				// opened mobile panel then sat 28px too high, 2026-11-12).
				restHeight: rest.height,
				// Only a header that actually PINS has a pinned state; an overlay-only
				// header that scrolled out of view is not a transition.
				...( sticky && bgChanged && pinnedBg ? { pinnedBg } : {} ),
				...( sticky && bgChanged && stripInk && stripInk !== restInk ? { pinnedInk: stripInk } : {} ),
				...( sticky && pinnedHeight ? { pinnedHeight } : {} ),
				...( sticky && shadow ? { shadow } : {} ),
				bgChanged: sticky && bgChanged,
				heightChanged: sticky && ( headerShrank || Boolean( stripInfo && Math.abs( stripInfo.height - rest.height ) >= 2 ) ),
			};
		} );
	} finally {
		await browser.close();
	}
}

/**
 * Collect the class signatures of elements the SOURCE hides at rest.
 *
 * Module scope on purpose: Playwright serialises the function, so it can close
 * over nothing. Returns `{ hidden, visible }` per band as class-token arrays —
 * a signature is the sorted class list, which is exactly what the sanitised
 * markup still carries.
 */
function collectHiddenSignatures( input: {
	ids: string[];
	kind: 'built' | 'source';
	selectors?: Record< string, string >;
} ): Record< string, { hidden: string[][]; visible: string[][]; classes: string[] } > {
	const pick = ( selector: string ): Element | null => {
		try {
			return document.querySelector( selector );
		} catch {
			return null;
		}
	};
	const COLUMN = /(^|\s)(wpb_column|vc_column_container)(\s|$)/;
	const out: Record< string, { hidden: string[][]; visible: string[][]; classes: string[] } > = {};
	for ( const id of input.ids ) {
		const candidates =
			input.kind === 'built'
				? [ `[data-section-id="${ id }"]` ]
				: [ `.elementor-element-${ id }`, input.selectors?.[ id ] ].filter( ( value ): value is string => Boolean( value ) );
		let element = candidates.map( pick ).find( ( node ): node is Element => Boolean( node ) ) ?? null;
		if ( input.kind === 'source' && element && COLUMN.test( element.getAttribute( 'class' ) ?? '' ) ) {
			// The same column → band promotion the box pass uses.
			for ( let up = element.parentElement; up; up = up.parentElement ) {
				if ( up.tagName === 'SECTION' ) {
					element = up;
					break;
				}
			}
		}
		if ( ! element ) {
			continue;
		}
		const signature = ( node: Element ): string[] =>
			( node.getAttribute( 'class' ) ?? '' )
				.split( /\s+/ )
				.map( ( token ) => token.trim() )
				.filter( Boolean )
				.sort();
		const hidden: string[][] = [];
		const visible: string[][] = [];
		// Every class the band carries — the trim key for the builder's utility pack.
		const classTokens = new Set< string >( signature( element ) );
		const seenHidden = new Set< string >();
		const seenVisible = new Set< string >();
		const nodes = Array.from( element.querySelectorAll( '*' ) );
		for ( const node of nodes ) {
			const classes = signature( node );
			for ( const token of classes ) {
				classTokens.add( token );
			}
			// A selector needs a class to key on; an unclassed hidden node (a
			// `type=hidden` input) is hidden for other reasons.
			if ( classes.length === 0 ) {
				continue;
			}
			const display = getComputedStyle( node ).display;
			if ( display !== 'none' ) {
				const key = classes.join( '.' );
				if ( ! seenVisible.has( key ) ) {
					seenVisible.add( key );
					visible.push( classes );
				}
				continue;
			}
			// Only the OUTERMOST hidden node: a hidden child of a hidden parent is
			// already covered, and emitting it would multiply every rule.
			let parentHidden = false;
			for ( let up = node.parentElement; up && up !== element; up = up.parentElement ) {
				if ( getComputedStyle( up ).display === 'none' ) {
					parentHidden = true;
					break;
				}
			}
			if ( parentHidden ) {
				continue;
			}
			const key = classes.join( '.' );
			if ( ! seenHidden.has( key ) ) {
				seenHidden.add( key );
				hidden.push( classes );
			}
		}
		out[ id ] = { hidden, visible, classes: [ ...classTokens ].sort() };
	}
	return out;
}

/** Escape a class token for inside an attribute selector value. */
function cssAttributeValue( token: string ): string {
	return token.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' );
}

/**
 * Turn a class signature into a selector that matches EXACTLY that class set.
 *
 * `exclude` holds the tokens a VISIBLE sibling carries and the hidden one does
 * not — the acccordion's `.in`. Without them `[class~="collapse"]` would hide
 * the open panel too, which is the one thing worse than hiding nothing.
 */
function signatureSelector( signature: string[], exclude: string[] = [] ): string {
	const own = signature.map( ( token ) => `[class~="${ cssAttributeValue( token ) }"]` ).join( '' );
	const not = exclude.map( ( token ) => `:not([class~="${ cssAttributeValue( token ) }"])` ).join( '' );
	return `${ own }${ not }`;
}

/**
 * Selectors for the subtrees the source hides at rest in BOTH viewports.
 *
 * A hidden element is keyed by its class signature. When a VISIBLE sibling in
 * the same band carries the same classes plus one or two more (the accordion's
 * `.in`), the extra classes become `:not(…)` — otherwise the rule would hide the
 * open panel too, which is the one outcome worse than hiding nothing.
 *
 * Conservative by construction: a signature that is hidden in one viewport and
 * visible in the other, or that appears both hidden and visible in the same
 * band, is skipped rather than guessed at.
 */
export function signaturesHiddenAtBoth(
	desktop?: { hidden: string[][]; visible: string[][] },
	mobile?: { hidden: string[][]; visible: string[][] }
): string[] {
	if ( ! desktop && ! mobile ) {
		return [];
	}
	const keyOf = ( signature: string[] ): string => [ ...signature ].sort().join( '.' );
	const desktopHidden = desktop ? new Set( desktop.hidden.map( keyOf ) ) : undefined;
	const mobileHidden = mobile ? new Set( mobile.hidden.map( keyOf ) ) : undefined;
	const hiddenKeys =
		desktopHidden && mobileHidden
			? [ ...desktopHidden ].filter( ( key ) => mobileHidden.has( key ) )
			: [ ...( desktopHidden ?? mobileHidden ?? [] ) ];
	const visibleKeys = new Set(
		[ ...( desktop?.visible ?? [] ), ...( mobile?.visible ?? [] ) ].map( keyOf )
	);
	const selectors: string[] = [];
	const seen = new Set< string >();
	for ( const key of hiddenKeys ) {
		if ( visibleKeys.has( key ) ) {
			continue;
		}
		const signature = key.split( '.' ).sort();
		// The tightest visible superset: its extra classes are what distinguishes
		// the hidden state from the open one.
		const extras = [ ...visibleKeys ]
			.map( ( other ) => other.split( '.' ) )
			.filter( ( other ) => other.length > signature.length && signature.every( ( token ) => other.includes( token ) ) )
			.map( ( other ) => other.filter( ( token ) => ! signature.includes( token ) ) )
			.filter( ( difference ) => difference.length > 0 && difference.length <= 2 )
			.sort( ( a, b ) => a.length - b.length );
		const selector = signatureSelector( signature, extras[ 0 ] ?? [] );
		if ( ! seen.has( selector ) ) {
			seen.add( selector );
			selectors.push( selector );
		}
		if ( selectors.length >= 12 ) {
			break;
		}
	}
	return selectors;
}

const MIME: Record< string, string > = {
	'.html': 'text/html; charset=utf-8',
	'.css': 'text/css; charset=utf-8',
	'.js': 'text/javascript; charset=utf-8',
	'.json': 'application/json',
	'.svg': 'image/svg+xml',
	'.png': 'image/png',
	'.jpg': 'image/jpeg',
	'.jpeg': 'image/jpeg',
	'.webp': 'image/webp',
	'.avif': 'image/avif',
	'.woff': 'font/woff',
	'.woff2': 'font/woff2',
	'.pdf': 'application/pdf',
};

/**
 * The directory to serve a build from.
 *
 * Astro writes the browser-facing tree to `dist/client` whenever the project
 * uses a server output (`output: 'server'` — the managed/SSR template behind
 * `server.js`). Serving `dist` itself then 404s at `/`, every band measures as
 * missing, and the geometry/colour/pixel gates report a total wipe-out that
 * looks like a rebuild regression. Prefer the client tree when it carries a
 * page, otherwise the flat static build.
 */
export async function builtStaticRoot( distDir: string ): Promise< string > {
	try {
		await stat( join( distDir, 'client', 'index.html' ) );
		return join( distDir, 'client' );
	} catch {
		return distDir;
	}
}

/**
 * Serve a built `dist/` on an ephemeral port. The gate must load the build over
 * HTTP: `file://` breaks absolute asset paths, and an unstyled page measures
 * nothing like the real one.
 */
export async function serveDir( root: string ): Promise<{ url: string; server: Server } > {
	const server = createServer( async ( request, response ) => {
		try {
			// Collapse repeated slashes: `//` reaches here from any caller that joins a
			// base that already ends in `/` with a path that starts with one, and it
			// 404s a request the plain path serves.
			const pathname = decodeURIComponent( new URL( request.url ?? '/', 'http://localhost' ).pathname ).replace( /\/{2,}/g, '/' );
			const relative = normalize( pathname ).replace( /^([/\\])+/, '' );
			const target = relative === '' || relative.endsWith( sep ) || ! extname( relative )
				? join( root, relative, 'index.html' )
				: join( root, relative );
			const body = await readFile( target );
			response.writeHead( 200, { 'content-type': MIME[ extname( target ) ] ?? 'application/octet-stream' } );
			response.end( body );
		} catch {
			response.writeHead( 404, { 'content-type': 'text/plain' } );
			response.end( 'not found' );
		}
	} );
	await new Promise< void >( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
	const { port } = server.address() as AddressInfo;
	return { url: `http://127.0.0.1:${ port }/`, server };
}

const METRICS: Array<{ key: keyof GeometryTolerance; metric: string } > = [
	{ key: 'height', metric: 'height' },
	{ key: 'width', metric: 'width' },
	{ key: 'spacing', metric: 'paddingTop' },
	{ key: 'spacing', metric: 'paddingBottom' },
	{ key: 'spacing', metric: 'marginTop' },
	{ key: 'spacing', metric: 'marginBottom' },
];

/**
 * How a diff treats a band's COLUMNS (the row's lane heights).
 *
 * `fail` (the default) keeps the cascade to a failure once a column is more
 * than 3× the height tolerance out: the reader sees a gap where the source had
 * a matched pair, which is a real defect on a band whose lanes are deliberately
 * unequal (virtuallyjamaica's 700px photo beside 948px of copy).
 *
 * `warn` is for the RAW-BUILDER sub-page case. A builder row states its lanes
 * with `padding`, and the shim deliberately moves that vertical rhythm onto the
 * band (`.post-body.ds-section` is a flex column with the band's padding) — so
 * a correct rebuild's lane boxes are systematically one padding apart from the
 * source's while the BAND height is exact. Comparing them as failures made the
 * per-page gate report 15 "failures" on a build whose every band matched, which
 * is how the whole gate ended up parked as opt-in advisory.
 */
export interface GeometryDiffOptions {
	columns?: 'fail' | 'warn';
}

/**
 * Diff the build against the source geometry. Missing bands fail; a metric
 * beyond tolerance warns, beyond 2× tolerance fails — the pass/warn/fail split
 * the geometry-oracle tooling uses, so a real regression is never buried in
 * warnings.
 *
 * The BAND metrics (height, width, padding, margin) always keep that cascade:
 * band height is what a reader perceives, and it is the one number a
 * measured-fact defect cannot hide from. `options.columns` decides only how a
 * lane mismatch is graded (see `GeometryDiffOptions`).
 */
export function diffGeometry(
	source: ForgeGeometry,
	built: ForgeGeometry,
	tolerance: GeometryTolerance = DEFAULT_GEOMETRY_TOLERANCE,
	options: GeometryDiffOptions = {}
): GeometryDeviation[] {
	const deviations: GeometryDeviation[] = [];
	for ( const [ id, viewports ] of Object.entries( source ) ) {
		for ( const [ viewport, expected ] of Object.entries( viewports ) ) {
			const actual = built[ id ]?.[ viewport ];
			if ( ! actual ) {
				deviations.push( {
					sectionId: id,
					viewport,
					metric: 'band',
					expected: expected.height,
					actual: null,
					delta: 0,
					severity: 'fail',
				} );
				continue;
			}
			if ( actual.collapsed ) {
				// The build DECLARED this band shorter: its grid folded away (every card
				// was the band's own sub-heading) or its query loop has nothing
				// published. The source's height is the height WITH that content, so a
				// comparison here reports drift where the build made a decision. The
				// wrapper's `data-section-collapsed` is the record of why.
				continue;
			}
			for ( const { key, metric } of METRICS ) {
				const expectedValue = expected[ metric as keyof typeof expected ] as number;
				const actualValue = actual[ metric as keyof typeof actual ] as number;
				const delta = actualValue - expectedValue;
				const limit = tolerance[ key ];
				if ( Math.abs( delta ) <= limit ) {
					continue;
				}
				deviations.push( {
					sectionId: id,
					viewport,
					metric,
					expected: expectedValue,
					actual: actualValue,
					delta,
					severity: Math.abs( delta ) > limit * 2 ? 'fail' : 'warn',
				} );
			}
			// The band's COLUMNS: a row whose columns are deliberately unequal
			// (virtuallyjamaica's 700px photo beside 948px of copy) is a worse
			// defect than a band-height drift — the reader sees a gap. Compare
			// pairwise, with the height tolerance (a column's content reflows a
			// few px even when the layout is right).
			const expectedColumns = expected.columns;
			// A COMPONENT band (hero / split / icon-list / …) is forged from a
			// component, so it has no builder columns by design — comparing its
			// absence against the source row would flag every hero on the site.
			const rebuiltComponent = actual.kind !== undefined && actual.kind !== 'text' && actual.kind !== 'raw';
			if ( expectedColumns && expectedColumns.length >= 2 && ! rebuiltComponent ) {
				const actualColumns = actual.columns;
				if ( ! actualColumns || actualColumns.length !== expectedColumns.length ) {
					deviations.push( {
						sectionId: id,
						viewport,
						metric: 'columns',
						expected: expectedColumns.length,
						actual: actualColumns?.length ?? null,
						delta: 0,
						severity: 'warn',
					} );
				} else {
					const limit = tolerance.height;
					expectedColumns.forEach( ( height, index ) => {
						const delta = actualColumns[ index ] - height;
						if ( Math.abs( delta ) <= limit ) {
							return;
						}
						deviations.push( {
							sectionId: id,
							viewport,
							metric: `column ${ index + 1 }`,
							expected: height,
							actual: actualColumns[ index ],
							delta,
							severity:
								options.columns === 'warn'
									? 'warn'
									: Math.abs( delta ) > limit * 3
										? 'fail'
										: 'warn',
						} );
					} );
				}
			}
			// The band's CONTENT box. The wrapper spans the viewport on both sides, so
		// it can never see the mistake that matters: a boxed band whose section
		// shrink-wrapped to its text kept a full-width wrapper while its copy
		// rendered 989px against the source's 1280px (virtuallysrilanka's hardware
		// row). A content WIDTH drift is a whole-class failure, so it fails; a
		// shifted box is a warning (a full-bleed source row has no inset to match).
		//
		// Compared at DESKTOP only: below it the template deliberately floors the
		// side gutter on a phone (see the `max(forge-space, --ds-pad-x)` rule) and
		// the source has no such floor, so a 20–32px difference there is the
		// template's choice rather than a lost container.
		if ( viewport === 'desktop' && expected.content && ! actual.content ) {
			// The source's band sits in a container and the build's does not — a
			// full-bleed slab where the source halves the band, or a container the
			// rebuild dropped. Silence here would hide the whole class.
			deviations.push( {
				sectionId: id,
				viewport,
				metric: 'content width',
				expected: expected.content.width,
				actual: null,
				delta: -expected.content.width,
				severity: 'fail',
			} );
		}
		if ( viewport === 'desktop' && expected.content && actual.content ) {
			const widthDelta = actual.content.width - expected.content.width;
			if ( Math.abs( widthDelta ) > Math.max( tolerance.width, 4 ) ) {
				deviations.push( {
					sectionId: id,
					viewport,
					metric: 'content width',
					expected: expected.content.width,
					actual: actual.content.width,
					delta: widthDelta,
					severity: 'fail',
				} );
			}
			const xDelta = actual.content.x - expected.content.x;
			if ( Math.abs( xDelta ) > Math.max( tolerance.width, 8 ) ) {
				deviations.push( {
					sectionId: id,
					viewport,
					metric: 'content offset',
					expected: expected.content.x,
					actual: actual.content.x,
					delta: xDelta,
					severity: 'warn',
				} );
			}
		}
		// The lane WIDTHS. A row of 432 / 432 / 571 rebuilt as equal thirds kept
		// every lane's height and passed the column diff above, while the reader
		// saw the black slab shrink by a third (virtuallysrilanka's services
		// band). Compared only when BOTH sides measured a row of the same length,
		// and never for a COMPONENT band — a component lays its own lanes out (the
		// split-hero's 16px gap is a template choice, not the source's row).
		const expectedWidths = expected.columnWidths;
		const actualWidths = actual.columnWidths;
		if (
			! rebuiltComponent &&
			expectedWidths &&
			actualWidths &&
			expectedWidths.length >= 2 &&
			expectedWidths.length === actualWidths.length
		) {
			const limit = Math.max( tolerance.width, 6 );
			expectedWidths.forEach( ( width, index ) => {
				const delta = actualWidths[ index ] - width;
				if ( Math.abs( delta ) <= limit ) {
					return;
				}
				deviations.push( {
					sectionId: id,
					viewport,
					metric: `lane ${ index + 1 } width`,
					expected: width,
					actual: actualWidths[ index ],
					delta,
					severity: Math.abs( delta ) > limit * 2 ? 'fail' : 'warn',
				} );
			} );
		}
	}
	}
	return deviations;
}
