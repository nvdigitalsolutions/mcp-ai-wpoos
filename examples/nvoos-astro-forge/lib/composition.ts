// SPDX-License-Identifier: MIT
/**
 * @fileoverview The composition and brand contract of a forged site (Proposal 172).
 *
 * Answers "is the rebuild well-composed, and does it carry a complete brand?",
 * which `verify` (source parity) cannot: a pixel-faithful site can still stack
 * panels, flush copy to an edge, or ship a token document with no accent role.
 * Deterministic and browser-free: it judges the PROFILE, not the rendered page.
 */
// ---------------------------------------------------------------------------
// composition.ts — the composition and brand contract of a forged site
// (Proposal 172).
//
// `verify` answers "does the rebuild match the source?". This module answers a
// different question: "is the rebuild well-composed, and does it carry a
// complete brand?" A site can be pixel-faithful and still ship three stacked
// panels, copy flush to a panel edge, a band with 300px of dead space, and a
// token document with no `accent` role — every one of which passed every
// existing gate on virtuallysrilanka (2026-11-29).
//
// Five deterministic, browser-free checks:
//
//   1. token contract   — the semantic roles a consumer binds to must exist
//                         (a missing role renders the template default: the
//                         "green button" on a red-brand site);
//   2. asset integrity  — no dead CMS paths (`wp-content`/`wp-includes`) survive
//                         in the built HTML;
//   3. band balance     — a band with a measured height floor declares a
//                         vertical intent, rather than dumping the leftover
//                         height under its copy;
//   4. rhythm           — band padding/margins sit on the 4px half-step;
//   5. lane gutters     — a painted lane declares an inner gutter, so copy
//                         cannot touch its panel edge.
//
// Pure: no I/O, no browser. The CLI (`forge compose`) supplies the documents.
// ---------------------------------------------------------------------------

import type { ForgeSection, SiteProfile } from './types.ts';

export type CompositionSeverity = 'error' | 'warn';

export interface CompositionFinding {
	/** Stable machine code, e.g. `tokens.missing-role`. */
	code: string;
	severity: CompositionSeverity;
	/** What the finding is about — a role name, a band id, a file. */
	subject: string;
	message: string;
}

export interface CompositionReport {
	/** True when no ERROR was found (warnings never fail unless `--strict`). */
	ok: boolean;
	findings: CompositionFinding[];
	stats: {
		documents: number;
		bands: number;
		laneColumns: number;
		errors: number;
		warnings: number;
	};
}

/**
 * The semantic roles a forged site must publish.
 *
 * Mirrors the NDS role set (`color_surface`, `color_text_primary`,
 * `color_accent`, `color_focus_ring`, …) under the forge's kebab names, and is
 * exactly what `DesignRenderer` binds. A role that is absent here is a role a
 * consumer invents for itself — which is how an omitted `accent` rendered the
 * template's green `#0f6b4f` on a site whose every measured surface is red.
 *
 * `focus-ring` is required because WCAG 2.4.11 (Focus Appearance, AA in 2.2)
 * needs a visible indicator that is not left to the UA default.
 */
export const REQUIRED_SEMANTIC_ROLES = [
	'surface',
	'ink',
	'muted',
	'accent',
	'accent-ink',
	'focus-ring',
] as const;

/** Roles the template can supply sensibly when the source states nothing. */
export const OPTIONAL_SEMANTIC_ROLES = [
	'cta',
	'cta-ink',
	'line',
	'line-strong',
	'surface-alt',
	'accent-hover',
] as const;

const HEX = /^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i;

type DtcgNode = { $value?: unknown; [ key: string ]: unknown };

/**
 * 1. Token contract — every required semantic role is present and resolves to a
 * colour. A missing role is an ERROR (fail closed); a missing optional role is a
 * warning, because the template has a defensible default.
 */
export function checkTokenContract( dtcg: unknown ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	const semantic = ( dtcg as { semantic?: { color?: Record< string, DtcgNode > } } | undefined )?.semantic;
	const colors = semantic?.color;
	if ( ! colors ) {
		return [
			{
				code: 'tokens.missing-semantic-layer',
				severity: 'error',
				subject: 'semantic.color',
				message:
					'tokens.dtcg.json has no semantic.color group — a consumer has no roles to bind and will fall back to its own defaults.',
			},
		];
	}
	const has = ( role: string ): boolean => {
		const value = colors[ role ]?.$value;
		return typeof value === 'string' && HEX.test( value.trim() );
	};
	const missingOptional: string[] = [];
	for ( const role of REQUIRED_SEMANTIC_ROLES ) {
		if ( ! has( role ) ) {
			findings.push( {
				code: 'tokens.missing-role',
				severity: 'error',
				subject: role,
				message: `Required semantic role \`${ role }\` is absent from tokens.dtcg.json — any component reading the contract renders the template default instead of the brand colour.`,
			} );
		}
	}
	for ( const role of OPTIONAL_SEMANTIC_ROLES ) {
		if ( ! has( role ) ) {
			missingOptional.push( role );
		}
	}
	// ONE warning for the whole optional group. A warning per role turned a clean
	// profile into six lines of noise and trains the reader to ignore the gate;
	// the template has a defensible default for every one of these.
	if ( missingOptional.length > 0 ) {
		findings.push( {
			code: 'tokens.missing-optional-roles',
			severity: 'warn',
			subject: missingOptional.join( ', ' ),
			message: `Optional semantic role(s) absent: ${ missingOptional.join( ', ' ) } — the template default applies.`,
		} );
	}
	return findings;
}

/**
 * 2. Asset integrity — a rebuilt site must not LOAD the source CMS.
 *
 * `wp-content` / `wp-includes` paths on an asset the page loads (img src, a
 * CSS `url()`, `video[poster]`, a `link[rel=icon]`, `og:image`, JSON-LD image)
 * are dead once the domain serves the forge build, and a dead `background-image`
 * fails silently (it renders nothing at all), so only an asset-aware scan
 * catches it. virtuallysrilanka shipped 16 of them: two hero photos, seven
 * hardware logos, two brand marks and a favicon.
 *
 * The scan is scoped to ASSET contexts — the same set the localizer mirrors
 * (`collectAssetUrls`: img/source/video/link-icon/meta-social/CSS url()/JSON-LD).
 * An `<a href="…/wp-content/…">` is an OUTBOUND LINK the author wrote, not an
 * asset the page loads: the localizer never rewrites anchors, and flagging one
 * was a false positive on a third-party host (greenbroz.com) and on a stale
 * old-domain link (nugl.com) — the img was correctly `/media/…` and the CMS
 * 404 is served as a placeholder by the `/media` route.
 */
const ASSET_TAG = /<(img|source|video|link)\b[^>]*>/gi;
const ASSET_ATTR = /\b(?:src|srcset|data-src|data-srcset|poster|href)\s*=\s*("([^"]*)"|'([^']*)')/gi;
const META_IMAGE_TAG = /<meta\b[^>]*>/gi;
const META_ATTR = /\b(?:property|name|content)\s*=\s*("([^"]*)"|'([^']*)')/gi;
const CSS_URL = /url\(\s*(?:'|")?([^'")]+?)(?:'|")?\s*\)/gi;
const JSON_LD_SCRIPT = /<script\b[^>]*application\/ld\+json[^>]*>[\s\S]*?<\/script>/gi;

/** Every asset URL value in a document that may point at a wp-content path. */
function assetReferences( html: string ): string[] {
	const values: string[] = [];
	const push = ( raw: string | undefined ): void => {
		if ( raw ) {
			values.push( raw.trim() );
		}
	};
	for ( const tag of html.matchAll( ASSET_TAG ) ) {
		const text = tag[ 0 ];
		const name = tag[ 1 ].toLowerCase();
		// Only a <link rel~=icon> href is an asset; an <a href> is a link.
		if ( name === 'link' && ! /\brel\s*=\s*["'][^"']*\bicon\b/i.test( text ) ) {
			continue;
		}
		for ( const attr of text.matchAll( ASSET_ATTR ) ) {
			push( attr[ 2 ] ?? attr[ 3 ] );
		}
	}
	for ( const tag of html.matchAll( META_IMAGE_TAG ) ) {
		const text = tag[ 0 ];
		const isImage =
			/\bproperty\s*=\s*["']og:image(?::url)?["']/i.test( text ) ||
			/\bname\s*=\s*["']twitter:image(?::src)?["']/i.test( text );
		if ( ! isImage ) {
			continue;
		}
		for ( const attr of text.matchAll( META_ATTR ) ) {
			push( attr[ 2 ] ?? attr[ 3 ] );
		}
	}
	for ( const match of html.matchAll( CSS_URL ) ) {
		push( match[ 1 ] );
	}
	for ( const script of html.matchAll( JSON_LD_SCRIPT ) ) {
		for ( const url of script[ 0 ].matchAll( /https?:\/\/[^"'\s<>\\]+/gi ) ) {
			push( url[ 0 ].replace( /\\\//g, '/' ) );
		}
	}
	return values;
}

export function checkAssetIntegrity( documents: ReadonlyArray< { file: string; html: string } > ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	const seen = new Set< string >();
	for ( const { file, html } of documents ) {
		for ( const value of assetReferences( html ) ) {
			// Absolute OR root-relative: `/wp-content/...` is just as dead as the
			// absolute form once the domain serves the rebuild.
			for ( const match of value.matchAll( /(?:[^"'\s)]*\/)?(wp-content|wp-includes)\/[^"'\s)]*/gi ) ) {
				const url = match[ 0 ];
				if ( seen.has( url ) ) {
					continue;
				}
				seen.add( url );
				findings.push( {
					code: 'assets.dead-cms-path',
					severity: 'error',
					subject: url,
					message: `Dead CMS asset referenced from ${ file } — the source's ${ match[ 1 ] } path is not served by the rebuild. Localize it under /media/.`,
				} );
			}
		}
	}
	return findings;
}

const pxOf = ( value: string ): number | undefined => {
	const trimmed = value.trim();
	if ( /^0(?:[a-z%]+)?$/i.test( trimmed ) ) {
		return 0;
	}
	const px = /^(-?\d+(?:\.\d+)?)px$/i.exec( trimmed );
	if ( px ) {
		return Number.parseFloat( px[ 1 ] );
	}
	const rem = /^(-?\d*\.?\d+)rem$/i.exec( trimmed );
	if ( rem ) {
		return Number.parseFloat( rem[ 1 ] ) * 16;
	}
	return undefined;
};

/** A band's declared spacing, flattened to every device it states. */
const spacingValues = ( value: string | Record< string, string > | undefined ): string[] => {
	if ( ! value ) {
		return [];
	}
	if ( typeof value === 'string' ) {
		return [ value ];
	}
	return Object.values( value ).filter( ( entry ): entry is string => typeof entry === 'string' );
};

/** Within 1px of a multiple of 4 — the 4/8pt half-step, tolerant of rounding. */
const onHalfStep = ( value: number, tolerance = 1 ): boolean => {
	const remainder = Math.abs( value ) % 4;
	return remainder <= tolerance || remainder >= 4 - tolerance;
};

/**
 * 3. Band balance — a band with a measured height floor must state how its
 * leftover height is distributed.
 *
 * A `min-height` with top-aligned content leaves the remainder as dead space
 * under the copy: virtuallysrilanka's five bands carried 170–330px of it, and
 * its contact heading sat flush enough to have its ascenders clipped. Any
 * declared vertical intent clears the warning — `valign`, a `padding`, a `box`,
 * `fullViewport`, or an explicit `centered` decision.
 */
export function checkBandBalance(
	sections: ReadonlyArray< ForgeSection >,
	bandFacts?: Record< string, { minHeight?: unknown } >
): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	for ( const section of sections ) {
		const id = section.id ?? '(unnamed)';
		const floor = section.minHeight ?? bandFacts?.[ section.id ?? '' ]?.minHeight;
		if ( ! floor ) {
			continue;
		}
		const hasIntent =
			section.valign !== undefined ||
			section.centered !== undefined ||
			section.fullViewport !== undefined ||
			section.padding !== undefined ||
			section.box !== undefined;
		if ( hasIntent ) {
			continue;
		}
		findings.push( {
			code: 'band.unbalanced-height',
			severity: 'warn',
			subject: id,
			message: `Band \`${ id }\` declares a height floor but no vertical intent — its content top-aligns and the leftover height renders as dead space. Set \`valign\`, or state a \`padding\`.`,
		} );
	}
	return findings;
}

/**
 * 4. Rhythm — band padding and margins sit on the 4px half-step (the 8pt grid's
 * half-unit), tolerant of ±1px so a measured 15.5938px is not noise.
 *
 * `calc()`/`clamp()`/percentage values are skipped: they are explicitly
 * responsive and cannot be judged against a fixed scale.
 */
export function checkRhythm( sections: ReadonlyArray< ForgeSection > ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	const check = ( id: string, property: string, values: string[] ): void => {
		for ( const raw of values ) {
			for ( const part of raw.trim().split( /\s+/ ) ) {
				const px = pxOf( part );
				if ( px === undefined ) {
					continue;
				}
				if ( onHalfStep( px ) ) {
					continue;
				}
				findings.push( {
					code: 'rhythm.off-scale',
					severity: 'warn',
					subject: id,
					message: `Band \`${ id }\` sets ${ property } to ${ part.trim() } — ${ Math.round( px ) }px is off the 4px half-step. Use the nearest step (8 / 16 / 24 / 32 / 48 …).`,
				} );
			}
		}
	};
	for ( const section of sections ) {
		const id = section.id ?? '(unnamed)';
		check( id, 'padding', spacingValues( section.padding ) );
		check( id, 'marginTop', spacingValues( section.marginTop ) );
		check( id, 'marginBottom', spacingValues( section.marginBottom ) );
	}
	return findings;
}

/**
 * 5. Lane gutters — a lane that paints its own surface must declare an inner
 * gutter, or its copy touches the panel edge.
 *
 * Kicked off by virtuallysrilanka's three services panels: 0 padding on
 * `.elementor-widget-wrap` (measured, and faithful to a source that really does
 * render flush) left the heading clipped against the lane's left edge.
 */
export function checkLaneGutters( sections: ReadonlyArray< ForgeSection > ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	for ( const section of sections ) {
		const id = section.id ?? '(unnamed)';
		const columns = section.columns ?? [];
		if ( columns.length < 2 || section.box ) {
			continue;
		}
		const painted = columns.some( ( column ) => column.bgColor || column.bgImage );
		if ( ! painted ) {
			continue;
		}
		findings.push( {
			code: 'band.flush-lane',
			severity: 'warn',
			subject: id,
			message: `Band \`${ id }\` paints a lane but declares no \`box\` — the lane's copy can touch its panel edge. Add a \`box\` gutter (24–50px).`,
		} );
	}
	return findings;
}

export interface ComposeInput {
	profile: SiteProfile;
	/** The parsed tokens.dtcg.json, when one was emitted. */
	dtcg?: unknown;
	/** The built HTML documents to scan. */
	documents: ReadonlyArray< { file: string; html: string } >;
}

/** Run every composition check and assemble the report. */
export function composeReport( input: ComposeInput ): CompositionReport {
	const sections = ( input.profile.design?.sections ?? [] ) as ForgeSection[];
	const bandFacts = input.profile.bandFacts as Record< string, { minHeight?: unknown } > | undefined;
	const findings = [
		...( input.dtcg ? checkTokenContract( input.dtcg ) : [] ),
		...checkAssetIntegrity( input.documents ),
		...checkBandBalance( sections, bandFacts ),
		...checkRhythm( sections ),
		...checkLaneGutters( sections ),
	];
	const errors = findings.filter( ( finding ) => finding.severity === 'error' );
	return {
		ok: errors.length === 0,
		findings,
		stats: {
			documents: input.documents.length,
			bands: sections.length,
			laneColumns: sections.reduce( ( total, section ) => total + ( section.columns?.length ?? 0 ), 0 ),
			errors: errors.length,
			warnings: findings.length - errors.length,
		},
	};
}
