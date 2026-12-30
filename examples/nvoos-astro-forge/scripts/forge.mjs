#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Forge CLI (Proposal 096; commander + @clack/prompts since Proposal 104 §4.3).
 *
 *   node scripts/forge.mjs analyze <url> [--write <site.json>]
 *   node scripts/forge.mjs [forge] <site.json|name> --target <dir> [--check]
 *   node scripts/forge.mjs site add|remove|list|use …
 *   node scripts/forge.mjs vault set|delete|list …
 *   node scripts/forge.mjs deploy <site.json|name> --target <dir> --to <mode>
 *     [--mirror-repo owner/repo --site-branch site/<name>]  (velocity shared mirror — branch per site)
 *   node scripts/forge.mjs wizard <url> --target <dir> [--preset …] [--build]
 *
 * `analyze` performs the polite discovery pass (site_analyze). The scaffold
 * command (bare or the explicit `forge` word) materializes the Astro project
 * from an operator-written SiteProfile (by file path, or by name when
 * registered via `site add`). `deploy` scaffolds if needed, emits the deploy
 * pipeline (Phase 3.3), creates a PRIVATE repo by default, and pushes the
 * source with per-invocation auth (GITHUB_TOKEN env or the vault entry
 * `github` — never persisted, always masked in output).
 *
 * `wizard` gains `--preset blog|storefront|minimal` (104 §4.3); without it
 * the preset is suggested from the site_analyze report — interactively via
 * @clack/prompts on a TTY, deterministically (suggestPreset) otherwise, so
 * CI/e2e runs stay non-interactive.
 *
 * This file is PLAIN JavaScript — `.mjs` gets NO type stripping: `import
 * type` and inline `type` specifiers are syntax errors here.
 *
 * Requires Node >= 22.6 (native TypeScript type stripping).
 */

import { readFile, readdir, mkdir, stat, writeFile } from 'node:fs/promises';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { execFileSync, spawn } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { join, resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

import { confirm, isCancel, password as passwordPrompt, select, spinner, text } from '@clack/prompts';
import { Command } from 'commander';

import { analyzeBandContinuity, analyzeBuiltCss, analyzeDesignInput, applyMeasuredChromeSize, applyMeasuredHeader, applyMeasuredHeaderActions, applyMeasuredNavStyle, diffDesignFacts, fetchDesignInput, renderableBands, scoreParity, verifyBandFlow } from '../lib/design.ts';
import { auditBands, formatBandReport } from '../lib/band-audit.ts';
import { compareBuildIdentity, parseBuildMarker } from '../lib/build-identity.ts';
import { countAnimations, diffAnimations, measureAnimations, planAnimationRebuild } from '../lib/animations.ts';
import { auditClassCoverage } from '../lib/class-audit.ts';
import { auditA11yPages, fetchAuditPages, parseSitemapUrls } from '../lib/a11y-audit.ts';
import { assertSafeHttpUrl } from '../lib/ssrf.ts';
import { composeReport } from '../lib/composition.ts';
import { auditRendered } from '../lib/rendered-audit.ts';
import { applyInkRepairs, planInkRepairs } from '../lib/ink-fix.ts';
import { detectLocalModel, extractFromHtml, llmFindings, reviewContent, reviewWithLocalModel } from '../lib/content-review.ts';
import { isMaterializedContent, resolveContentDir, resolveMediaDir, resolveFeedSnapshotDir } from '../lib/content-source.ts';
import { computeLock, describeLock, isLocked, lockDrift, readLock, removeLock, writeLock } from '../lib/lock.ts';
import { DEPLOY_RUNTIMES, emitDeployConfig, resolveBuildEnv, resolveRuntime, resolveSiteUrl } from '../lib/deploy-config.ts';
import { analyzeSite, mergeProfileDraft, profileFromDiscovery, renderReport } from '../lib/discovery.ts';
import { openGate } from '../lib/gate.ts';
import { offPublication, resolveLivePublication } from '../lib/gate-publish.ts';
import { applyPublicationGate, bypassUrl, mintBypassToken } from '../lib/gate-install.ts';
import { applyDesignPins, findDroppedPins } from '../lib/pins.ts';
import { resolveSiteShape, siteNavAnchors } from '../lib/inventory.ts';
import { DEFAULT_GEOMETRY_VIEWPORTS, builtStaticRoot, diffGeometry, measureBandFacts, measureChromeGeometry, measureFooterBrand, measureFooterSocials, measureGeometry, measureHeaderActions, measureMobileNav, loadChromium, measureNavToggle, measureStickyHeader, measureTopbar, serveDir } from '../lib/geometry.ts';
import { measurePageBands } from '../lib/page-bands.ts';
import { countInteractionStates, describeInteractionDeviation, diffInteractionStates, measureInteractions } from '../lib/interactions.ts';
import { describePropertyCoverage, propertyCoverage } from '../lib/property-coverage.ts';
import { collectAmbiguousBoxes, describeAmbiguousBoxes } from '../lib/box-ambiguity.ts';
import { describeInertDeclarations, findInertDeclarations } from '../lib/css-lint.ts';
import { bandCoverage, describeBandCoverage } from '../lib/band-coverage.ts';
import { auditChromeFacts, describeChromeFacts } from '../lib/chrome-fact-audit.ts';
import { compareFacts, describeCompare, describeCompareVerdict, measureCompareSpecs } from '../lib/compare.ts';
import { measureBandDiff } from '../lib/band-diff.ts';
import { gateNote, resolveGateMode, resolvePixelMasks, validateVerifyBlock } from '../lib/gate-policy.ts';
import { measureIconFonts, usedDroppedFamilies } from '../lib/font-audit.ts';
import { auditFacts } from '../lib/fact-audit.ts';
import { captureEndpoint, captureRemote, listArtifacts, readArtifact } from '../lib/capture.ts';
import { comparePngBuffers, encodeDiff } from '../lib/pixel.ts';
import { ecaDataPages } from '../lib/eca-ui.ts';
import { applyBandSurfaces, applyChromeSurfaces, bandRegionName, bandRegionSelector, builtBandSelectors, compareRegionColorModes, DEFAULT_COLOR_REGIONS, measureRegionColors, measureRegionColorsDetailed, normalizeColorModes, unresolvedChromeRegions } from '../lib/region-colors.ts';
import { compareChromeGeometry, compareFooterBrand, compareMobileNav } from '../lib/chrome-audit.ts';
import { duplicateIds, inPageTargets } from '../lib/html-ids.ts';
import { auditFormBands, describeFormProblems } from '../lib/forms-gate.ts';
import { describeHealth, fetchFormsHealth, sendFormProbe } from '../lib/forms-check.ts';
import { captureDist, capturePage } from '../lib/screenshot.ts';
import { parseStructureCache, runStructurePass, serializeStructureCache, STRUCTURE_DEVICES } from '../lib/structure-pass.ts';
import { analyzePageDesigns } from '../lib/page-design.ts';
import { auditSurfaces, describeSurfaceCoverage } from '../lib/surface-coverage.ts';
import { boxGateFailures, runBoxGate } from '../lib/box-parity.ts';
import { compareText, extractSectionTexts, textBaselineFromHtml, textFromHtml } from '../lib/text-parity.ts';
import { createOctokitClient, GitHubDeploy } from '../lib/github.ts';
import { discoverInventory, fetchText } from '../lib/inventory.ts';
import { PRESETS, PRESET_NAMES, RENDER_MODES, isValidThemePolicy, suggestedVariant } from '../lib/presets.ts';
import { collectProjectFiles, slugify } from '../lib/project-files.ts';
import { accentFamilyOf, auditTokenBlock, mergeTokens, REGEN_MODULES, regenGenerated, rewriteGlobalCss, scaffold, TEMPLATE_VARIANTS } from '../lib/scaffold.ts';
import { auditSeo, scanSeoHtml } from '../lib/seo-audit.ts';
import { analyzeTracking, mergeTrackingDraft, renderTrackingReport, trackingFromReport } from '../lib/tracking.ts';
import { auditTracking } from '../lib/tracking-audit.ts';
import { auditFeeds } from '../lib/feed-audit.ts';
import { SitesStore } from '../lib/sites.ts';
import { maskSecret, Vault } from '../lib/vault.ts';
import { COMPARE_PROMPT, resolveVisionConfig, visionCompare } from '../lib/vision.ts';
import { runReview } from '../lib/review-run.ts';
import { runParityGate, checkParity, measureParity, reportOk } from '../lib/parity-contract.ts';
import { runParityLoop, measureBandSsim, passScore } from '../lib/parity-loop.ts';
import { buildTriage } from '../lib/parity-triage.ts';
import { buildEditorProposal } from '../lib/parity-editor.ts';
import { classSetFindings, diffRenderedClassSets } from '../lib/class-set-diff.ts';
import { namedDefects, regressions } from '../lib/review.ts';
import { extractWireframes } from '../lib/wireframes.ts';
import { learnVocabulary } from '../lib/vocabulary.ts';
import { setupWizard } from '../lib/wizard.ts';
import { WpClient } from '../lib/wp-client.ts';

const DEPLOY_MODES = [ 'github-pages', 'cloudflare-pages', 'velocity' ];

function fail( message ) {
	console.error( message );
	process.exit( 2 );
}

/**
 * The endpoint the profile's forms should post to — the same default the
 * scaffold bakes into `manifest.forms` (`<url>/wp-json/nvoos-forge/v1`).
 *
 * `undefined` when the profile declares no `forms` block: the bands then degrade
 * to contact cards BY DESIGN, and the forms gates report that instead of failing.
 */
function profileFormsEndpoint( profile ) {
	const forms = profile?.forms;
	if ( ! forms ) {
		return undefined;
	}
	const declared = typeof forms.endpoint === 'string' ? forms.endpoint.trim() : '';
	if ( declared !== '' ) {
		return declared;
	}
	const origin = String( profile.url ?? '' ).trim().replace( /\/+$/, '' );
	return origin === '' ? undefined : `${ origin }/wp-json/nvoos-forge/v1`;
}

/** Every built `.html` file under `<target>/dist`, recursively. */
function builtHtmlFiles( target ) {
	const found = [];
	const walk = ( dir ) => {
		if ( ! existsSync( dir ) ) {
			return;
		}
		for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
			const path = `${ dir }/${ entry.name }`;
			if ( entry.isDirectory() ) {
				walk( path );
				continue;
			}
			if ( /\.html$/i.test( entry.name ) ) {
				found.push( path );
			}
		}
	};
	walk( join( target, 'dist' ) );
	return found;
}

function failDeployMode( mode ) {
	fail( `Unknown deploy mode "${ mode }" — use one of: ${ DEPLOY_MODES.join( ', ' ) }` );
}

function failRuntime( runtime ) {
	fail( `Unknown deploy runtime "${ runtime }" — use one of: ${ DEPLOY_RUNTIMES.join( ', ' ) }` );
}

/** The deploy-runtime guard — the CLI fails before anything is emitted. */
function assertRuntime( options ) {
	if ( options.runtime && ! DEPLOY_RUNTIMES.includes( options.runtime ) ) {
		failRuntime( options.runtime );
	}
}

/** Shared-mirror deploy validation — the two flags travel together and the
 * repo must be owner/repo shaped (it becomes the clone URL). */
function assertMirrorOptions( options ) {
	if ( options.siteBranch && ! options.mirrorRepo ) {
		fail( '--site-branch requires --mirror-repo.' );
	}
	if ( options.mirrorRepo ) {
		if ( ! options.siteBranch ) {
			fail( '--mirror-repo requires --site-branch (the per-site branch, e.g. site/jayainc).' );
		}
		if ( ! /^[a-z0-9][a-z0-9-]*\/[a-z0-9._-]+$/i.test( options.mirrorRepo ) ) {
			fail( `Invalid --mirror-repo "${ options.mirrorRepo }" — use owner/repo.` );
		}
	}
}

function failPreset( preset ) {
	fail( `Unknown preset "${ preset }" — use one of: ${ PRESET_NAMES.join( ', ' ) }` );
}

function failRender( render ) {
	fail( `Unknown render mode "${ render }" — use one of: ${ RENDER_MODES.join( ', ' ) }` );
}

function failThemePolicy( policy ) {
	fail( `Unknown theme policy "${ policy }" — use one of: auto, light, dark, brand:<slug> (slug: a-z0-9-, e.g. brand:lenas-chair)` );
}

/** The clack-side policy validator mirrors presets.ts (the slug regex pair). */
const THEME_POLICY_SLUG_REGEX = /^[a-z0-9-]+$/;

function assertThemePolicy( policy ) {
	if ( policy !== undefined && ! isValidThemePolicy( policy ) ) {
		failThemePolicy( policy );
	}
	if ( policy === undefined ) {
		return undefined;
	}
	// brand:<slug> — the slug half is re-checked here so a malformed value
	// fails with the clack message even if the enum half passed.
	if ( policy.startsWith( 'brand:' ) ) {
		const slug = policy.slice( 'brand:'.length );
		if ( ! slug || ! THEME_POLICY_SLUG_REGEX.test( slug ) ) {
			failThemePolicy( policy );
		}
	}
	return policy;
}

/** clack prompts only make sense on a real terminal — never in CI/e2e. */
function isInteractive() {
	return Boolean( process.stdin.isTTY && process.stdout.isTTY );
}

// -- profile resolution ------------------------------------------------------

async function loadProfile( ref ) {
	// A path on disk wins; otherwise treat the ref as a registered site name.
	const fileProfile = await readFile( ref, 'utf8' ).then(
		( raw ) => JSON.parse( raw ),
		( error ) => {
			if ( error.code !== 'ENOENT' ) {
				console.error( `Cannot read profile ${ ref }: ${ error.message }` );
				process.exit( 1 );
			}
			return undefined;
		}
	);
	if ( fileProfile !== undefined ) {
		return fileProfile;
	}
	const sites = new SitesStore();
	try {
		const resolved = await sites.resolve( ref );
		console.log( `\u2713 Site "${ ref }" -> ${ resolved.ref.url } (${ resolved.ref.profile })` );
		return resolved.profile;
	} catch {
		console.error( `No profile file or registered site named "${ ref }".` );
		process.exit( 1 );
	}
}

function assertProfile( profile ) {
	if ( ! profile.url || ! Array.isArray( profile.collections ) || profile.collections.length === 0 ) {
		console.error( 'site.json must contain { url, collections: [...] }' );
		process.exit( 1 );
	}
	// A typo in the policy block is otherwise SILENT: the site would keep the
	// default policy while the operator believes they changed it.
	const verifyProblems = validateVerifyBlock( profile.verify );
	if ( verifyProblems.length > 0 ) {
		console.error( `site.json verify block: ${ verifyProblems.join( '; ' ) }` );
		process.exit( 1 );
	}
	// The transport cap is baked into the generated content.config as a fallback,
	// so a typo here would silently ship the 15s default to a source that needs
	// 26s — the exact failure this field exists to prevent.
	if ( profile.fetch !== undefined ) {
		const timeoutMs = profile.fetch?.timeoutMs;
		if ( timeoutMs !== undefined ) {
			if ( ! Number.isFinite( timeoutMs ) || timeoutMs <= 0 || timeoutMs > 600000 ) {
				console.error( 'site.json fetch.timeoutMs must be a positive number of milliseconds (max 600000)' );
				process.exit( 1 );
			}
		}
	}
}

// -- modes -------------------------------------------------------------------

/** Representative pages for --tracking: the inventory's nav pages, bounded
 *  and junk-free. The homepage is always page 1. */
function trackingPageUrls( profile, options ) {
	const total = Number( options.trackingPages ?? 3 );
	if ( ! Number.isFinite( total ) || total <= 1 ) {
		return [];
	}
	const base = String( profile.url ).replace( /\/+$/, '' );
	const junk = new Set( [ 'cart', 'checkout', 'my-account', 'login', 'search' ] );
	const paths = ( profile.inventory?.navPages ?? [] ).filter( ( path ) => {
		const slug = String( path ).split( '/' ).filter( Boolean ).pop() ?? '';
		return slug && ! junk.has( slug );
	} );
	return [ ...new Set( paths ) ]
		.slice( 0, total - 1 )
		.map( ( path ) => new URL( path, base ).href );
}

/**
 * The pages a `--pages` run measures: the pages collection's live entries,
 * minus the front page (it renders at `/`) and the operator's exclusions.
 * Wireframe placeholders are not here — they 404 on the source.
 */
async function listSourcePages( profile ) {
	const collection = ( profile.collections ?? [] ).find( ( entry ) => entry.slug === 'pages' );
	const restBase = collection?.restBase ?? 'wp/v2/pages';
	const excluded = new Set( collection?.exclude ?? [] );
	const base = String( profile.url ).replace( /\/+$/, '' );
	const response = await fetch( `${ base }/wp-json/${ restBase }?per_page=100&_fields=slug,link` );
	if ( ! response.ok ) {
		throw new Error( `page listing returned HTTP ${ response.status }` );
	}
	const items = await response.json();
	if ( ! Array.isArray( items ) ) {
		return [];
	}
	return items
		.filter( ( item ) => item && item.slug && item.link && item.slug !== profile.frontPage && ! excluded.has( item.slug ) )
		.map( ( item ) => ( { slug: String( item.slug ), url: String( item.link ) } ) );
}

/**
 * Apply the operator's top-level `pins` to a freshly analyzed design block.
 * Used by `analyze` BEFORE the measurement passes so a pinned band anchor is
 * addressable (`--geometry`, `--text`, `--colors`) in the same run that
 * re-extracts the design. Absent/unreadable profile = no pins.
 */
async function applyWritePins( design, writePath ) {
	if ( ! writePath ) {
		return design;
	}
	try {
		const existing = JSON.parse( await readFile( writePath, 'utf8' ) );
		const pins = Array.isArray( existing?.pins ) ? existing.pins : [];
		return pins.length > 0 ? applyDesignPins( design, pins ) : design;
	} catch {
		return design;
	}
}

/** Print the gate probe — evidence + remediation, never a secret (152). */
function printGateProbe( gate, indent = '' ) {
	const { probe } = gate;
	const { mechanism } = gate.describe();
	if ( probe.state === 'open' && mechanism.length === 0 ) {
		return;
	}
	console.log(
		`${ indent }gate: ${ probe.state }${ probe.fingerprint ? ` (${ probe.fingerprint })` : '' }` +
			` \u2014 HTTP ${ probe.status }` +
			`${ probe.retryAfter !== undefined ? `, Retry-After ${ probe.retryAfter }s` : '' }` +
			`${ probe.restHealthy ? ', /wp-json/ 200' : '' }`
	);
	for ( const line of probe.evidence.slice( 0, 4 ) ) {
		console.log( `${ indent }  \u00b7 ${ line }` );
	}
	if ( probe.remediation.length > 0 ) {
		console.log( `${ indent }  remediation:` );
		probe.remediation.forEach( ( line, index ) => console.log( `${ indent }    ${ index + 1 }. ${ line }` ) );
	}
}

async function runAnalyze( url, options ) {
	if ( ! url || ! /^https?:\/\//.test( url ) ) {
		fail( 'analyze needs an https?:// URL.' );
	}

	// --no-cms: a bot-protected source answers 403 on /wp-json, so CMS discovery
	// cannot run. The design/colour/text baselines only need the RENDERED
	// homepage, which normally is not blocked — so analyze that alone rather
	// than dying before any baseline is recorded (virtuallyjamaica.com).
	let profile;
	if ( options.cms === false ) {
		const host = new URL( url ).hostname.replace( /^www\./, '' );
		console.log(
			`\u26a0 --no-cms: skipping WordPress discovery for ${ host } \u2014 analyzing the rendered page only (no content collections).`
		);
		profile = { name: slugify( host ), url: url.replace( /\/+$/, '' ) };
	} else {
		const report = await analyzeSite( new WpClient( { baseUrl: url.replace( /\/+$/, '' ) } ) );
		console.log( renderReport( report ) );
		profile = profileFromDiscovery( report );
	}

	// Proposal 152 — the page gate. A pre-launch site gates its RENDERED HTML
	// (503 + Retry-After, or a 200 holding page) while /wp-json/ stays open, so
	// every pass below would silently measure the coming-soon page. Open ONE
	// session here; when it cannot be opened, STOP — a warning plus a scaffold
	// ships the holding page, the one artifact this pipeline must never produce.
	const gate = await openGate( profile, {
		allowLoopback: process.env.NVOOS_FORGE_ALLOW_LOOPBACK === '1',
	} );
	printGateProbe( gate, '  ' );
	// Record what was ACTUALLY measured. A gated source measured without
	// credentials yields a plausible-looking but wrong design block, and nothing
	// downstream can tell afterwards — this is the only trace.
	if ( profile.gateProbe === undefined || gate.probe.state !== 'open' ) {
		profile.gateProbe = {
			state: gate.probe.state,
			...( gate.probe.fingerprint ? { fingerprint: gate.probe.fingerprint } : {} ),
			...( typeof gate.probe.status === 'number' ? { status: gate.probe.status } : {} ),
			restHealthy: gate.probe.restHealthy === true,
			measuredAt: new Date().toISOString(),
		};
	}
	if ( gate.blocked ) {
		if ( ! options.allowBlocked ) {
			console.error(
				`The source is ${ gate.probe.state } and could not be opened \u2014 refusing to forge the holding page.\n` +
					'  Re-run with --allow-blocked to continue anyway (the design block will be empty),\n' +
					'  or follow the remediation above.'
			);
			// Graceful exit: process.exit() races undici's teardown on Windows
			// (UV_HANDLE_CLOSING / 0xC0000409) after the probe's requests.
			process.exitCode = 2;
			gate.close();
			return;
		}
		console.warn( '  \u26a0 --allow-blocked: continuing with a gated source \u2014 the design/geometry blocks may be empty.' );
	}

	// --design (114 P1): run the design-language extraction and attach the v2
	// design block to the drafted profile. Extraction failures never block the
	// draft (the operator can still scaffold content-only).
	let designCss; // The --design stylesheets, fed to breakpoint extraction (115).
	let designInput; // Reused by --tracking so the homepage is fetched once.
	if ( options.design ) {
		try {
			const input = await fetchDesignInput( profile.url, fetch, {
				// The CLI-only loopback opt-in (local dev sites) — mirrors the
				// wizard's allowLoopback plumbing.
				allowLoopback: process.env.NVOOS_FORGE_ALLOW_LOOPBACK === '1',
			} );
			designInput = input;
			// The source's own head description (Proposal 131 §2.5). wp/v2 does not
			// expose rank_math_description on every install (jayainc returns only
			// id/slug/title/excerpt), so the rendered homepage head is the only
			// exact source. It becomes the front page's description fallback.
			const headFacts = scanSeoHtml( input.html ?? '' );
			if ( headFacts.metas.description ) {
				profile.seo = { ...( profile.seo ?? {} ), description: headFacts.metas.description };
				console.log( `\u2713 Head description captured: ${ headFacts.metas.description.slice( 0, 60 ) }${ headFacts.metas.description.length > 60 ? '\u2026' : '' }` );
			}
			const design = analyzeDesignInput( input );
			// Operator pins apply to the FRESH design before the measurement passes
			// run: `--geometry`/`--text` address a band by its anchor, and an
			// outline-only builder (Flatsome, WPBakery…) carries none until the
			// operator pins one. Applying them at merge time was too late — the
			// baseline had already measured nothing (2026-11-11).
			profile.design = await applyWritePins( design, options.write );
			designCss = ( input.css ?? [] ).join( '\n' );
			console.log( `\u2713 Design language extracted: ${ design.concept }` );
			const roles = Object.keys( design.palette.roles );
			console.log(
				`  roles: ${ roles.length > 0 ? roles.join( ', ' ) : '(none confident)' }; unassigned pool: ${ design.palette.unassigned.length } color(s); type: ${ design.typography.display ?? design.typography.body ?? 'system' }`
			);
			// The band-continuity report (124 §7) — the source's own transition
			// signature: continuous flows meet at their gradient edges; a hard
			// cut here is the source's design (the verify gate later treats any
			// built/source MISMATCH of this signature as the defect).
			const bandSections = design.sections ?? [];
			if ( bandSections.length > 0 ) {
				console.log( `  bands: ${ bandSections.length } section(s) with band facts` );
				const seams = analyzeBandContinuity( bandSections );
				if ( seams.length === 0 ) {
					console.log( '  transitions: continuous — every adjacent band meets its neighbor.' );
				} else {
					for ( const seam of seams ) {
						console.log(
							`  hard cut: ${ seam.fromId ?? '?' } ${ seam.fromEdge ?? '' } → ${ seam.toId ?? '?' } ${ seam.toEdge ?? '' } (ΔE ${ seam.distance })`
						);
					}
				}
			}
		} catch ( error ) {
			console.error( `\u26a0 Design extraction failed (continuing without): ${ error instanceof Error ? error.message : error }` );
		}
	}

	// --inventory / --wireframes (115): the site-shape analysis (one-pager vs
	// multi-page), the missing-page diff, and per-page wireframes for every
	// path the source exposes but the REST collections do not cover.
	if ( options.inventory || options.wireframes ) {
		try {
			const inventory = await discoverInventory( profile, { fetch, wayback: options.wayback === true } );
			profile.inventory = inventory;
			console.log( `\u2713 Site shape: ${ inventory.shape } (${ inventory.navAnchors.length } nav anchor(s), ${ inventory.navPages.length } nav page(s))` );
			// The verdict is not a decision. `profile.shape` drives the build; the
			// analysis only proposes it, so say so instead of letting an inference
			// quietly become the setting on a new site.
			if ( ! profile.shape ) {
				console.warn(
					`\u26a0 Site shape is not declared — add "shape": "${ inventory.shape }" to the profile to make this a decision (the verdict is used until then).`
				);
			} else if ( profile.shape !== inventory.shape ) {
				console.warn(
					`\u26a0 Site shape: the profile declares ${ profile.shape } but the source reads ${ inventory.shape }. The setting wins — confirm it is deliberate.`
				);
			}
			console.log( `  covered ${ inventory.covered.length }, excluded ${ inventory.excluded.length }, missing ${ inventory.missing.length }: ${ inventory.missing.slice( 0, 12 ).join( ' ' ) || '(none)' }` );
			for ( const anchor of inventory.danglingAnchors ) {
				console.warn( `\u26a0 Nav anchor #${ anchor } has no matching section id on the homepage.` );
			}
		} catch ( error ) {
			console.error( `\u26a0 Inventory failed (continuing without): ${ error instanceof Error ? error.message : error }` );
		}
	}
	if ( options.wireframes ) {
		const missing = profile.inventory?.missing ?? [];
		if ( missing.length === 0 ) {
			console.log( '\u2713 No missing pages — nothing to wireframe.' );
		} else {
			try {
				profile.wireframes = await extractWireframes( profile, missing, { fetch, css: designCss } );
				for ( const wireframe of Object.values( profile.wireframes ) ) {
					console.log( `\u2713 Wireframe ${ wireframe.slug } (${ wireframe.status }, ${ wireframe.sections.length } section(s))` );
				}
			} catch ( error ) {
				console.error( `\u26a0 Wireframe extraction failed (continuing without): ${ error instanceof Error ? error.message : error }` );
			}
		}
	}

	// --vocabulary (116 §3): learn the widget/block vocabulary — the block
	// registry from the WP REST API + every elementor-widget-* name on the
	// rendered homepage. Unknown names are REPORTED (they still classify as
	// `content`, never dropped) so the operator can pin them.
	if ( options.vocabulary ) {
		try {
			const home = await fetchText( fetch, profile.url, {} );
			profile.vocabulary = await learnVocabulary( profile, {
				fetch,
				htmls: home.status === 200 ? [ home.text ] : [],
			} );
			console.log(
				`\u2713 Vocabulary learned: ${ Object.keys( profile.vocabulary.blockRoles ).length } block role(s), ${ profile.vocabulary.unknownWidgets.length } unknown widget(s), ${ profile.vocabulary.unknownBlocks.length } unknown block(s).`
			);
			for ( const name of profile.vocabulary.unknownWidgets.slice( 0, 12 ) ) {
				console.warn( `  \u26a0 Unknown widget "${ name }" — pin it via profile.vocabulary.widgetRoles (no forge release needed).` );
			}
		} catch ( error ) {
			console.error( `\u26a0 Vocabulary learning failed (continuing without): ${ error instanceof Error ? error.message : error }` );
		}
	}

	// --animations (2026-11-12): inventory the source's animated effects. The
	// static pass reads @keyframes + library signatures from the HTML/CSS the
	// design pass already fetched; the browser pass uses document.getAnimations()
	// at rest and after scrolling. The browser is the only standards-based way to
	// see CSS *and* script-driven Web Animations. Fail-soft: an unavailable
	// browser or a WAF block never stops the draft.
	if ( options.animations ) {
		try {
			let animationInput = designInput;
			if ( ! animationInput ) {
				try {
					animationInput = await fetchDesignInput( profile.url, fetch, {
						allowLoopback: process.env.NVOOS_FORGE_ALLOW_LOOPBACK === '1',
					} );
				} catch ( error ) {
					console.warn(
						`\u26a0 Animated effects: the homepage stylesheets could not be fetched (${ error instanceof Error ? error.message : error }); the browser probe still runs.`
					);
				}
			}
			const inventory = await measureAnimations( {
				url: profile.url,
				html: animationInput?.html ?? '',
				css: animationInput?.css ?? [],
				timeout: 90000,
			} );
			if ( inventory.error ) {
				console.warn( `\u26a0 Animated effects: ${ inventory.error }` );
			} else {
				// A fresh `--animations` run may not carry `--design`; the site's
				// committed profile still owns the reveal/parallax entries, so use them
				// for the rebuild decision (the merge at --write keeps the design).
				let animationBehavior = profile.design?.behavior;
				if ( ! animationBehavior && options.write ) {
					try {
						const existing = JSON.parse( await readFile( options.write, 'utf8' ) );
						animationBehavior = existing.design?.behavior;
					} catch {
						// Fresh draft — no existing design to map against.
					}
				}
				const planned = planAnimationRebuild( inventory.facts, animationBehavior, { allowInfinite: true } );
				profile.animations = { ...inventory, facts: planned, counts: countAnimations( planned ) };
				const counts = countAnimations( planned );
				console.log(
					`\u2713 Animated effects: ${ planned.length } measured \u2014 ${ counts[ 'rebuild:css' ] ?? 0 } CSS rebuild, ${ counts[ 'rebuild:mapped' ] ?? 0 } mapped, ${ counts[ 'rebuild:deferred' ] ?? 0 } deferred; runtimes: ${ ( inventory.libraries ?? [] ).join( ', ' ) || '(none)' }.`
				);
				for ( const fact of planned.filter( ( entry ) => entry.rebuild === 'deferred' ).slice( 0, 8 ) ) {
					console.log( `  \u2013 ${ fact.bandId ?? '?' } ${ fact.name } (${ fact.target ?? '?' }): ${ fact.note ?? 'deferred' }` );
				}
				// Per-page inventory (opt-in): the homepage drives the generated CSS;
				// a sub-page's facts are reported in MOTION.md so the operator can see
				// what moves there without pretending the homepage band ids apply.
				const pageLimit = Number( options.animationsPages ?? 0 );
				if ( Number.isFinite( pageLimit ) && pageLimit > 0 ) {
					try {
						const pages = await listSourcePages( profile );
						profile.pageAnimations = {};
						for ( const page of pages.slice( 0, pageLimit ) ) {
							const pageInventory = await measureAnimations( { url: page.url, timeout: 90000 } );
							if ( pageInventory.error ) {
								console.warn( `  \u26a0 /${ page.slug }/: ${ pageInventory.error }` );
								continue;
							}
							const pagePlanned = planAnimationRebuild( pageInventory.facts, animationBehavior, {
								allowInfinite: true,
							} );
							profile.pageAnimations[ page.slug ] = {
								...pageInventory,
								facts: pagePlanned,
								counts: countAnimations( pagePlanned ),
							};
							console.log( `  \u2013 /${ page.slug }/: ${ pagePlanned.length } animated fact(s)` );
						}
					} catch ( error ) {
						console.warn(
							`\u26a0 Per-page animation inventory skipped: ${ error instanceof Error ? error.message : error }`
						);
					}
				}
			}
		} catch ( error ) {
			console.error( `\u26a0 Animated effects failed (continuing without): ${ error instanceof Error ? error.message : error }` );
		}
	}

	// --geometry (114 §3.6): measure the SOURCE bands so `verify --geometry` can
	// diff the build against real boxes instead of inferred CSS. Browser-backed,
	// so it stays opt-in (the parity gate above never needs a browser).
	if ( options.geometry || options.pages ) {
		let bands = profile.design?.sections ?? [];
		// `--geometry` must not force a design re-analysis: re-extracting the
		// design block overwrites the hand-tuned chrome/tokens an operator has
		// already pinned. When the fresh draft has no design block (the common
		// case — the site is already profiled), read the bands from the profile
		// being written, exactly as `--text` does below.
		if ( bands.length === 0 && options.write ) {
			try {
				const existing = JSON.parse( await readFile( options.write, 'utf8' ) );
				bands = existing.design?.sections ?? [];
			} catch {
				// No existing profile — nothing to measure.
			}
		}
		const ids = bands.map( ( section ) => section.id ).filter( Boolean );
		// Outline-band builders (WPBakery/Brando here) emit no Elementor class, so
		// the id selector alone measures nothing. The band's own anchor is the one
		// stable handle the source does expose — the nav links to it.
		const selectors = Object.fromEntries(
			bands.filter( ( band ) => band.id && band.anchor ).map( ( band ) => [ band.id, `#${ band.anchor }` ] )
		);
		if ( ids.length === 0 ) {
			console.warn(
				'\u26a0 --geometry needs a design block to know which bands to measure — pass --design, or --write an existing profile that already has one.'
			);
		} else {
			try {
				profile.geometry = await measureGeometry( {
					url: profile.url,
					ids,
					kind: 'source',
					selectors,
				} );
				const measured = Object.keys( profile.geometry ).length;
				console.log(
					`\u2713 Geometry baseline: ${ measured }/${ ids.length } band(s) at ${ DEFAULT_GEOMETRY_VIEWPORTS.length } viewports.`
				);
				// The band presentation facts ride the same pass (container width +
				// the band's own heading/body typography). Without them a raw-HTML
				// band renders at the browser's default heading scale.
				try {
					const bandFacts = await measureBandFacts( {
						url: profile.url,
						ids,
						kind: 'source',
						selectors,
					} );
					profile.bandFacts = bandFacts.bands;
					// FAIL LOUD: a pass that resolved nothing measured NOTHING, which is
					// not the same as a homepage with no facts.
					{
						const coverage = describeBandCoverage( 'band facts (front page)', bandCoverage( ids, bandFacts.bands ) );
						if ( coverage ) {
							console.warn( `  ${ coverage }` );
						}
					}
					if ( bandFacts.pageBackground ) {
						profile.pageBackground = bandFacts.pageBackground;
					}
					console.log(
						`\u2713 Band facts: ${ Object.keys( bandFacts.bands ).length } band(s) — container width + typography.`
					);
					// A class whose box was DROPPED for measuring differently on a row and a
					// module is invisible otherwise: the rebuilt band simply has no rule
					// for it, and the symptom (a band at twice its source height) points
					// everywhere except the silent omission.
					for ( const [ id, band ] of Object.entries( bandFacts.bands ) ) {
						if ( ! band.boxWarnings || band.boxWarnings.length === 0 ) {
							continue;
						}
						console.warn(
							`  \u26a0 Band ${ id }: no box fact for ${ band.boxWarnings.map( ( name ) => `\`${ name }\`` ).join( ', ' ) } \u2014 the class sits on a row AND on content with a different box, so no single rule is safe (its padding is the band\u2019s job).`
						);
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Band facts skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// Interaction states (hover / focus / focus-visible / active) ride the
				// same pass. The vendor sheet never ships, so a rebuilt control loses
				// every state effect the source expressed in CSS — the flatness a
				// reader notices first. Forced pseudo-classes are the only faithful
				// source (the rules live behind builder classes and theme variables).
				try {
					const { facts: interactions, skippedChildStates } = await measureInteractions( {
						url: profile.url,
						ids,
						selectors,
					} );
					const bandsWithStates = Object.keys( interactions ).length;
					if ( profile.bandFacts ) {
						for ( const [ id, facts ] of Object.entries( interactions ) ) {
							profile.bandFacts[ id ] = { ...( profile.bandFacts[ id ] ?? {} ), interactions: facts };
						}
					}
					{
						const coverage = describeBandCoverage( 'interaction states (front page)', bandCoverage( ids, interactions ) );
						if ( coverage ) {
							console.warn( `  ${ coverage }` );
						}
					}
				const states = countInteractionStates( interactions );
					if ( states > 0 ) {
						console.log(
							`\u2713 Interaction states: ${ states } state(s) on ${ bandsWithStates } band(s) — hover, focus, focus-visible, active.`
						);
					} else {
						console.log( '  Interaction states: none (the source declares no hover/focus/active effect).' );
					}
					if ( skippedChildStates > 0 ) {
						console.log(
							`  \u2139 ${ skippedChildStates } child effect(s) NOT recorded \u2014 the child is a bare slot whose fill lives on a pseudo-element (an overlay ::after), which a rebuild does not ship.`
						);
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Interaction states skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// The sticky header rides the same pass: pinning, the scrolled
				// background and the shrink are all browser facts.
				try {
					profile.stickyHeader = await measureStickyHeader( { url: profile.url } );
					const sticky = profile.stickyHeader;
					if ( sticky.sticky ) {
						const state = sticky.bgChanged
							? `bg ${ sticky.restBg ?? 'transparent' } \u2192 ${ sticky.pinnedBg }`
							: 'bg unchanged';
						console.log(
							`\u2713 Sticky header: pinned, ${ state }${ sticky.heightChanged ? `, ${ sticky.restHeight }px \u2192 ${ sticky.pinnedHeight }px` : '' }`
						);
					} else {
						console.log( '  Sticky header: none (the source header does not pin).' );
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Sticky header skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// The mobile nav disclosure: presence comes from the markup (design.ts),
				// the widths it appears at from a browser. Without it the rebuild wraps
				// the nav into a stack where the source shows a hamburger.
				try {
					const toggle = await measureNavToggle( { url: profile.url } );
					if ( toggle ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						profile.design.chrome.navToggle = {
							...profile.design.chrome.navToggle,
							visible: toggle.visible,
						};
						const at = Object.entries( toggle.visible )
							.filter( ( [ , shown ] ) => shown )
							.map( ( [ device ] ) => device )
							.join( ', ' );
						console.log( `\u2713 Nav toggle: visible at ${ at }.` );
					} else {
						console.log( '  Nav toggle: none (the source nav never collapses).' );
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Nav toggle skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// The header's BOX per device: a builder wraps the brand/nav row in its
				// grid container (virtuallyjamaica: 1170px centred; jayainc: 1670px with
				// 35px gutters), so a rebuild that keeps a full-width flex row pins the
				// logo to the viewport edge and stretches the bar on a wide monitor.
				try {
					const geometry = await measureChromeGeometry( { url: profile.url } );
					if ( Object.keys( geometry ).length > 0 ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						profile.design.chrome.geometry = geometry;
						// The nav LINK’s type, computed. The stylesheet harvest reads a
						// relative size against the 16px root, so a menu defined in `em`
						// shipped one step too large (monicarajiv, 2026-11-21).
						if ( applyMeasuredNavStyle( profile.design.chrome, geometry ) ) {
							const measured = geometry.navStyle;
							console.log( `✓ Nav type: ${ measured.size } ${ measured.weight }${ measured.transform ? ` ${ measured.transform }` : "" }${ measured.letterSpacing ? `, ${ measured.letterSpacing } tracking` : "" }.` );
						}
							// The header's labelled CTA pills, computed. The harvest resolves a
							// builder var against the first declaration it finds, so a pill's real
							// colour can be a foreign palette entry (eca.directory's accent pill
							// read `#d9534f`).
							try {
								const actions = await measureHeaderActions( { url: profile.url } );
								if ( actions.length > 0 ) {
									profile.chromeActions = actions;
									if ( applyMeasuredHeaderActions( profile.design?.chrome, actions ) ) {
										console.log( `✓ Header pills measured: ${ actions.map( ( action ) => `${ action.text } (${ action.fill ?? 'no fill' })` ).join( ', ' ) }.` );
									}
								}
							} catch ( error ) {
								console.warn( `\u26a0 Header pills skipped: ${ error instanceof Error ? error.message : error }` );
							}
						// The copyright bar’s computed size — the stylesheet harvest reads a
						// DECLARATION, so `1.125rem` shipped the footer 2px large
						// (monicarajiv, 2026-11-21).
						if ( applyMeasuredChromeSize( profile.design.chrome, geometry ) ) {
							console.log( `✓ Chrome type: ${ geometry.chromeSize }.` );
						}
						// A distinct menu face is a DESIGN ROLE: it reaches the shim through
						// `--forge-font-ui`, and the webfont builder then loads the family.
						const navFamily = ( geometry.navFamily ?? "" ).trim();
						if ( navFamily ) {
							const roles = [ profile.design.typography?.body, profile.design.typography?.display ]
								.map( ( name ) => String( name ?? "" ).trim().toLowerCase() )
								.filter( Boolean );
							if ( ! roles.includes( navFamily.toLowerCase() ) ) {
								profile.design.typography = { ...( profile.design.typography ?? {} ), ui: navFamily };
								console.log( `✓ Menu face: ${ navFamily } (design.typography.ui).` );
							}
						}
						const describe = ( box ) =>
							`${ box.measure ? `${ box.measure }px box` : 'full-bleed' }${ box.padX !== undefined ? `, ${ box.padX }px inset` : '' }`;
						// `wide` carries the cap when it only binds above 1440 (jayainc's 1670).
						const parts = [ 'desktop', 'tablet', 'mobile' ]
							.filter( ( device ) => geometry[ device ] )
							.map( ( device ) => `${ device } ${ describe( geometry[ device ] ) }` );
						if ( geometry.wide ) {
							parts.unshift( `wide ${ describe( geometry.wide ) }` );
						}
						console.log( `\u2713 Header box: ${ parts.join( ', ' ) }.` );
					} else {
						console.log( '  Header box: not measurable (no header/brand found).' );
					}
				} catch ( error ) {
					console.warn( `\u26A0 Header box skipped: ${ error instanceof Error ? error.message : error }` );
				}
				// The footer's BRAND ROW: the logo sits in its own column on a builder
				// footer (virtuallyjamaica: socials `text-left`, logo `text-right`), so a
				// rebuild that stacks them left puts the mark on the wrong side.
				try {
					const footerBrand = await measureFooterBrand( { url: profile.url } );
					if ( Object.keys( footerBrand ).length > 0 ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						profile.design.chrome.footerBrand = footerBrand;
						const desktop = footerBrand.desktop ?? footerBrand.wide ?? {};
						console.log(
							`\u2713 Footer brand: logo ${ desktop.logo ?? '—' }, socials ${ desktop.socials ?? '—' }${ desktop.logoHeight ? `, ${ desktop.logoHeight } tall` : '' }${ footerBrand.divider ? ', hairline above the copyright bar' : '' }.`
						);
					} else {
						console.log( '  Footer brand: no social row to measure (a footer with no icon links).' );
					}
				} catch ( error ) {
					console.warn( `\u26A0 Footer brand skipped: ${ error instanceof Error ? error.message : error }` );
				}
				// The footer's SOCIAL links: every icon-only anchor, with the source's
				// own glyph class. The legacy fact carried only the networks with inline
				// paths, so two of virtuallyjamaica's six were dropped.
				try {
					const socials = await measureFooterSocials( { url: profile.url } );
					if ( socials.length > 0 ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						profile.design.chrome.social = socials;
						console.log( `\u2713 Footer socials: ${ socials.length } link(s) \u2014 ${ socials.map( ( link ) => link.label ?? link.href ).join( ', ' ) }.` );
					}
				} catch ( error ) {
					console.warn( `\u26A0 Footer socials skipped: ${ error instanceof Error ? error.message : error }` );
				}
				// The OPENED mobile menu: its surface, ink and row rhythm. A collapsed nav
				// that only toggles `display` paints white links onto whatever band is
				// behind it (virtuallyjamaica's transparent header over a photo hero).
				try {
					const mobileNav = await measureMobileNav( { url: profile.url } );
					if ( mobileNav ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						profile.design.chrome.mobileNav = mobileNav;
						const surface = mobileNav.background ?? 'no measured surface (the source panel is transparent too)';
						console.log(
							`\u2713 Mobile menu: ${ surface }${ mobileNav.overlay ? ', overlays the page' : ', in flow' }${ mobileNav.itemPitch ? `, ${ mobileNav.itemPitch }px rows` : '' }.`
						);
					} else {
						console.log( '  Mobile menu: none (the source never collapses its nav).' );
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Mobile menu skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// The top contact strip's STRUCTURE (icons, two-line address, right
				// alignment, item gap). `analyzeChrome` only sees its text lines; the
				// glyphs and the layout are browser facts.
				try {
					const topbar = await measureTopbar( { url: profile.url } );
					if ( topbar ) {
						profile.design = profile.design ?? {};
						profile.design.chrome = profile.design.chrome ?? {};
						const chrome = profile.design.chrome;
						chrome.topbarItems = topbar.items;
						if ( topbar.align ) chrome.topbarAlign = topbar.align;
						if ( topbar.height ) chrome.topbarHeight = topbar.height;
						if ( topbar.iconSize ) chrome.topbarIconSize = topbar.iconSize;
						if ( topbar.iconInk ) chrome.topbarIconInk = topbar.iconInk;
						if ( topbar.iconGap ) chrome.topbarIconGap = topbar.iconGap;
						if ( topbar.itemGap ) chrome.topbarItemGap = topbar.itemGap;
						if ( topbar.socials && topbar.socials.length > 0 ) chrome.topbarSocials = topbar.socials;
						console.log(
							`\u2713 Topbar: ${ topbar.items.length } item(s), ${ topbar.align ?? 'start' }-aligned${ topbar.iconSize ? `, ${ topbar.iconSize } icons` : '' }.`
						);
					} else {
						console.log( '  Topbar: none (the source has no top contact strip).' );
					}
				} catch ( error ) {
					console.warn(
						`\u26a0 Topbar skipped: ${ error instanceof Error ? error.message : error }`
					);
				}
				// A baseline that measured nothing used to report success, which left
				// `verify --geometry` with no expectations and silently passing.
				if ( measured === 0 ) {
					console.warn(
						'\u26a0 No band boxes matched — the source uses a builder whose elements carry neither an Elementor class nor the profile anchor. Geometry is NOT recorded.'
					);
				} else if ( measured < ids.length ) {
					const missed = ids.filter( ( id ) => ! profile.geometry[ id ] );
					console.warn( `\u26a0 ${ missed.length } band(s) measured nothing: ${ missed.join( ', ' ) }` );
				}
			} catch ( error ) {
				console.warn( `\u26a0 Geometry baseline skipped: ${ error instanceof Error ? error.message : error }` );
			}
		}

		// --pages: the same measurement for EVERY page the rebuild renders. A
		// positional band list is per-PAGE data — the front page's heights and
		// surfaces applied to a sub-page pinned a 7,497px article band.
		if ( options.pages ) {
			try {
				const targets = await listSourcePages( profile );
				const measured = await measurePageBands( {
					pages: targets,
					limit: Number( options.pagesLimit ?? 8 ),
					onPage: ( slug, result, error ) => {
						if ( error ) {
							console.warn( `  \u26a0 /${ slug }/: skipped (${ error instanceof Error ? error.message : error }).` );
						} else if ( ! result ) {
							console.log( `  \u2013 /${ slug }/: no bands found (nothing to measure).` );
						} else {
							console.log( `  \u2713 /${ slug }/: ${ Object.keys( result.geometry ).length }/${ result.sections.length } band(s).` );
						}
					},
				} );
				profile.pageBands = measured;
				console.log( `\u2713 Per-page bands: ${ Object.keys( measured ).length } page(s) measured.` );
				// Every page's own per-element rules ride the same scoped sheet (see
				// `ForgePageBands.elementCss`): a sub-page's layer classes differ from the
				// front page's even when the layout is identical, so the homepage harvest
				// alone leaves its copy at full width.
				if ( profile.design ) {
					const merged = new Map();
					for ( const rule of profile.design.elementCss ?? [] ) {
						merged.set( `${ rule.media ?? '' }|${ rule.selector }|${ rule.declarations }`, rule );
					}
					for ( const page of Object.values( measured ) ) {
						for ( const rule of page.elementCss ?? [] ) {
							merged.set( `${ rule.media ?? '' }|${ rule.selector }|${ rule.declarations }`, rule );
						}
					}
					if ( merged.size > 0 ) {
						profile.design.elementCss = [ ...merged.values() ];
					}
				}
				// A class whose box was dropped is invisible in the rebuild — the band
				// simply has no rule for it and the symptom (a band at twice its source
				// height) points everywhere except the silent omission. Named here,
				// across the SUB-pages too, because that is where a class-keyed box fact
				// leaks: the front page's four bands are the ones a rebuild is tuned
				// against, so a shared class usually shows up on an inner page first.
				for ( const [ slug, page ] of Object.entries( measured ) ) {
					for ( const [ id, band ] of Object.entries( page.bandFacts ?? {} ) ) {
						if ( ! band.boxWarnings || band.boxWarnings.length === 0 ) {
							continue;
						}
						console.warn(
							`  \u26a0 /${ slug }/ band ${ id }: no box fact for ${ band.boxWarnings
								.map( ( name ) => `\`${ name }\`` )
								.join( ', ' ) } \u2014 the class sits on a row AND on content with a different box, so no single rule is safe (the band carries its padding).`
						);
					}
				}
			} catch ( error ) {
				console.warn( `\u26a0 Per-page bands skipped: ${ error instanceof Error ? error.message : error }` );
			}
		}
	}

	// --text: record the source's normalised visible text so `verify --text`
	// can diff the build's content without any network at verify time (the
	// same baseline discipline `--geometry` uses). Pure extraction — no model,
	// no browser.
	if ( options.text ) {
		let bands = profile.design?.sections ?? [];
		// `--text` should not force a design re-analysis: when the fresh draft
		// has no design block, take the bands from the profile being written.
		if ( bands.length === 0 && options.write ) {
			try {
				const existing = JSON.parse( await readFile( options.write, 'utf8' ) );
				bands = existing.design?.sections ?? [];
			} catch {
				// No existing profile — page-level text only.
			}
		}
		const ids = bands.map( ( section ) => section.id ).filter( Boolean );
		// An outline band's source node carries the vendor DOM id, never the
		// stable hash — pass the anchor as a locator alias so the baseline keeps
		// per-band text (Proposal 115's band check) instead of going page-level.
		const selectors = Object.fromEntries(
			bands
				.filter( ( section ) => section.id && section.anchor )
				.map( ( section ) => [ section.id, section.anchor ] )
		);
		try {
			const home = designInput?.html
				? { status: 200, text: designInput.html }
				: await fetchText( fetch, profile.url, {} );
			if ( home.status !== 200 || ! home.text ) {
				console.warn( `\u26a0 Text baseline skipped: the homepage returned ${ home.status }.` );
			} else {
				profile.text = textBaselineFromHtml( home.text, {
					url: profile.url,
					ids,
					selectors,
					includeAlt: options.textAlt === true,
				} );
				console.log(
					`\u2713 Text baseline: ${ profile.text.page.length } chars, ${ profile.text.sections.length } band(s), ${ profile.text.skipped.length } band(s) skipped.`
				);
				if ( profile.text.sections.length === 0 && ( profile.design?.outline ?? [] ).length > 0 ) {
					console.log(
						'  per-band text needs addressable band ids (design.sections + an anchor/domId); this site is outline-only and unanchored, so the baseline is page-level.'
					);
				}
			}
		} catch ( error ) {
			console.warn( `\u26a0 Text baseline skipped: ${ error instanceof Error ? error.message : error }` );
		}
	}

	// --colors: record the RENDERED background/text colour of the page regions
	// (body, header, footer). Computed styles are machine-stable, so the
	// baseline is plain data — the same discipline as --geometry.
	if ( options.colors ) {
		try {
			const modes = parseColorModes( options.colorsModes );
			// The band surfaces matter as much as the chrome: measure one region per
			// renderable band (its anchor, else its vendor id), with the composited
			// background.
			const regions = [ ...DEFAULT_COLOR_REGIONS, ...bandColorRegions( renderableBands( profile.design ) ) ];
			const measured = await measureRegionColorsDetailed( { url: profile.url, modes, regions, effective: true } );
			profile.colors = measured.modes;
			for ( const mode of Object.keys( profile.colors ) ) {
				const regions = Object.keys( profile.colors[ mode ] );
				console.log( `\u2713 Colour baseline (${ mode }): ${ regions.length } region(s) \u2014 ${ regions.join( ', ' ) || 'none' }.` );
			}
			// A region that resolved to the WRONG element measures nothing, and the gate
			// then skips it — which reads as a pass. Name it at record time.
			for ( const finding of unresolvedChromeRegions( measured.resolutions ) ) {
				const why =
					finding.reason === 'missing'
						? 'no selector in the ladder matched'
						: finding.reason === 'empty'
							? 'matched an element with no box'
							: 'matched an element that carries no text (check the ladder — an empty post-meta footer can win it)';
				console.warn( `  \u26a0 ${ finding.region }: ${ why } \u2014 every colour metric on it will be skipped.` );
			}
			// Bake the measured band SURFACES into the homepage's band facts: a
			// gradient painted on a child layer is invisible to the CSS harvest (the
			// sanitizer drops the `<style>` that declared it), and the harvest can
			// read a rule for a layer or variant the page never renders. Measurement
			// WINS; operator pins are re-applied after the analysis (`applyDesignPins`
			// on merge), so a pin still beats it.
			const light = profile.colors.light ?? {};
			if ( profile.design ) {
				// A pinned surface is operator-owned: `applyDesignPins` re-applies it on
				// every merge, but this pass runs BEFORE the merge, so name the pinned
				// bands here rather than letting the measurement win and lose the pin.
				const pinnedBands = new Set(
					( profile.pins ?? [] )
						.map( ( pin ) => /^sections\.([^.]+)\.(?:bgColor|bgGradient|bgImage)$/.exec( pin.path )?.[ 1 ] )
						.filter( Boolean )
				);
				applyBandSurfaces(
					profile.design.sections ?? [],
					( section ) => {
						const name = bandRegionName( section );
						return name ? light[ name ] : undefined;
					},
					light.body?.background,
					{ preserve: ( section ) => Boolean( section.id && pinnedBands.has( section.id ) ) }
				);
				// The same rule for CHROME: the stylesheet harvest reads declarations a
				// layer or variant may never paint (eca.directory's `#d30c5c` header and
				// footer bar, its accent footer ink), while the browser reads the paint.
				// Pins survive through `preserve` and `applyDesignPins` on the merge.
				const pinnedChrome = new Set(
					( profile.pins ?? [] )
						.map( ( pin ) => /^chrome\.(\w+)$/.exec( pin.path )?.[ 1 ] )
						.filter( Boolean )
						.map( ( field ) => `chrome.${ field }` )
				);
				const chromeApplied = applyChromeSurfaces( profile.design.chrome, profile.colors, {
					preserve: ( path ) => pinnedChrome.has( path ),
				} );
				if ( chromeApplied.length > 0 ) {
					console.log( `\u2713 Chrome surfaces from the browser: ${ chromeApplied.join( ', ' ) }.` );
				}
			}
		} catch ( error ) {
			console.warn( `\u26a0 Colour baseline skipped: ${ error instanceof Error ? error.message : error }` );
		}
	}

	// --tracking (130): detect the source's measurement surface — analytics,
	// ad pixels, a CMP and the ownership-verification tokens — and draft the
	// tracking block with every tracker DISABLED. Detection is never consent
	// to ship a tag; the operator promotes what the client keeps.
	if ( options.tracking ) {
		try {
			const report = await analyzeTracking( {
				url: profile.url,
				fetchImpl: fetch,
				html: designInput?.html,
				pageUrls: trackingPageUrls( profile, options ),
				probe: options.probe === true,
			} );
			profile.tracking = trackingFromReport( report, {
				hasCommerce: profile.collections.some( ( collection ) => collection.slug === 'products' ),
			} );
			console.log( renderTrackingReport( report ) );
			if ( profile.tracking.trackers.length > 0 ) {
				console.log(
					`\u2713 Tracking drafted: ${ profile.tracking.trackers.length } vendor(s), all DISABLED — enable what the client keeps, then re-scaffold.`
				);
			}
		} catch ( error ) {
			console.error( `\u26a0 Tracking analysis failed (continuing without): ${ error instanceof Error ? error.message : error }` );
		}
	}

	// The MEASURED sticky header outranks the stylesheet harvest, and it has to be
	// reconciled on the profile that is actually written: a `--geometry` run
	// without `--design` carries no fresh design block, so the chrome that ships
	// comes from the merged EXISTING profile (Brando declares a red `.navbar`
	// background that a transparent variation overrides — only the browser knows).
	const reconcileHeader = ( target ) => {
		applyMeasuredHeader( target?.design?.chrome, target?.stickyHeader ?? profile.stickyHeader );
		// The measured menu type outranks the stylesheet harvest on every re-forge,
		// not only on the analyze pass that recorded it.
		applyMeasuredNavStyle( target?.design?.chrome, target?.design?.chrome?.geometry );
		// The copyright bar's measured size outranks the stylesheet harvest for the
		// same reason the menu's does.
		applyMeasuredChromeSize( target?.design?.chrome, target?.design?.chrome?.geometry );
		// The header pills' paint, measured. A `--design`-only re-harvest re-reads
		// the stylesheets and re-resolves a builder var against the wrong
		// declaration (eca.directory's accent pill → `#d9534f`), so the stored
		// measurement must win again here.
		applyMeasuredHeaderActions( target?.design?.chrome, target?.chromeActions ?? profile.chromeActions );
		return target;
	};
	reconcileHeader( profile );
	const profileJson = `${ JSON.stringify( profile, null, '\t' ) }\n`;
	if ( options.write ) {
		// Merge into an existing profile by default (Proposal 118 §3): the
		// operator's hand-tuned collections/tokens/frontPage/forms survive;
		// the analyzed blocks refresh. `--fresh` forces a clean draft.
		let text = profileJson;
		let mode = 'Draft profile written to';
		try {
			const existing = JSON.parse( await readFile( options.write, 'utf8' ) );
			if ( existing && typeof existing === 'object' ) {
				const pins = Array.isArray( existing.pins ) ? existing.pins : [];
				if ( options.fresh ) {
					if ( pins.length > 0 ) {
						console.warn( `  \u26a0 --fresh drops ${ pins.length } operator pin(s) in ${ options.write } — re-add them, or drop the flag to merge.` );
					}
				} else {
					const merged = mergeProfileDraft( existing, profile );
					// `reconcileHeader` runs LAST, so the diff must too: it can re-add
					// header facts, and reporting those as dropped would be a false alarm.
					const reconciled = reconcileHeader( merged );
					text = `${ JSON.stringify( reconciled, null, '\t' ) }\n`;
					mode = 'Draft profile MERGED into';
					// Pins are re-applied by the merge, so anything still dropped
					// means the source no longer has that section — say so instead
					// of letting the operator assume the pin held.
					for ( const pin of findDroppedPins( reconciled.design, pins ) ) {
						console.warn( `  \u26a0 Pin "${ pin.path }" could not be re-applied — its section is gone from the source.` );
					}
					// Unpinned facts the refresh failed to re-extract. Mostly that is a
					// REAL source change, but it is not always: virtuallyjamaica's #wifi
					// anchor was silently lost this way (2026-11-11). Name what went so
					// the operator can tell the two apart and pin what still exists.
					for ( const dropped of diffDesignFacts( existing.design, reconciled.design ) ) {
						console.warn( `  \u26a0 Design refresh dropped ${ dropped } — pin it (pins) if the source still has it.` );
					}
				}
			}
		} catch {
			// No existing file — a fresh write.
		}
		await writeFile( options.write, text, 'utf8' );
		console.log( `\u2713 ${ mode } ${ options.write } — review excludes/frontPage, then scaffold.` );
	} else {
		console.log( '--- draft site.json ---' );
		console.log( profileJson.trimEnd() );
	}
	// Graceful exit — process.exit() races undici's teardown on Windows and
	// dies with the libuv UV_HANDLE_CLOSING assertion (0xC0000409).
	gate.close();
}

/** `forge gate <profile>` — diagnose the page gate (Proposal 152). */
async function runGate( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const allowLoopback = process.env.NVOOS_FORGE_ALLOW_LOOPBACK === '1';

	// Interactive entry: values live in THIS process's env and, with --vault,
	// in the encrypted vault. They are never written to the profile.
	if ( options.login ) {
		if ( ! isInteractive() ) {
			fail( '--login needs an interactive terminal — set WP_GATE_USERNAME/WP_GATE_PASSWORD instead.' );
		}
		const username = await text( { message: 'WordPress username', placeholder: 'forge-reader' } );
		if ( isCancel( username ) ) {
			fail( 'Cancelled.' );
		}
		const secret = await passwordPrompt( { message: 'WordPress password' } );
		if ( isCancel( secret ) ) {
			fail( 'Cancelled.' );
		}
		process.env.WP_GATE_USERNAME = String( username );
		process.env.WP_GATE_PASSWORD = String( secret );
		if ( options.vault ) {
			const vault = new Vault();
			const host = new URL( profile.url ).hostname.replace( /[^a-z0-9.-]/gi, '-' );
			await vault.set( `gate.${ host }.username`, String( username ) );
			await vault.set( `gate.${ host }.password`, String( secret ) );
			console.log( `\u2713 Stored the gate credential in the vault (gate.${ host }.password = ${ maskSecret( String( secret ) ) }).` );
		}
	}

	const gate = await openGate( profile, { allowLoopback } );
	const description = gate.describe();
	if ( options.json ) {
		console.log( JSON.stringify( { ...gate.probe, ...description }, null, '\t' ) );
	} else {
		console.log( `site:      ${ profile.url }` );
		console.log( `gate:      ${ gate.probe.state }${ gate.probe.fingerprint ? ` (${ gate.probe.fingerprint })` : '' }` );
		console.log( `http:      ${ gate.probe.status }${ gate.probe.retryAfter !== undefined ? ` (Retry-After ${ gate.probe.retryAfter }s)` : '' }` );
		console.log( `rest:      ${ gate.probe.restHealthy ? '200 ( /wp-json/ is open )' : 'not 200' }` );
		console.log( `mechanism: ${ description.mechanism.join( ', ' ) }` );
		for ( const line of gate.probe.evidence ) {
			console.log( `  \u00b7 ${ line }` );
		}
		if ( gate.probe.remediation.length > 0 ) {
			console.log( 'remediation:' );
			gate.probe.remediation.forEach( ( line, index ) => console.log( `  ${ index + 1 }. ${ line }` ) );
		}
	}
	const exitCode =
		gate.probe.state === 'open'
			? 0
			: gate.probe.state === 'gated'
			? 3
			: gate.probe.state === 'edge-auth'
			? 4
			: gate.probe.state === 'rate-limited'
			? 5
			: 6;
	gate.close();
	// Set the code, do not call process.exit(): an explicit exit after the
	// probe's requests trips the Windows libuv assertion (0xC0000409).
	process.exitCode = exitCode;
}

/** `forge gate-install` — retrofit/refresh the publication gate on an existing project. */
async function runGateInstall( options ) {
	const mode = String( options.mode ?? 'coming_soon' )
		.trim()
		.toLowerCase()
		.replace( /-/g, '_' );
	if ( ! [ 'off', 'coming_soon', 'maintenance' ].includes( mode ) ) {
		fail( `--mode must be off | coming_soon | maintenance (got "${ options.mode }").` );
	}
	if ( options.honor !== undefined && ! [ 'auto', 'coming_soon-only', 'off' ].includes( options.honor ) ) {
		fail( `--honor must be auto | coming_soon-only | off (got "${ options.honor }").` );
	}
	if ( options.trust !== undefined && ! [ 'bridge', 'probe' ].includes( options.trust ) ) {
		fail( `--trust must be bridge | probe (got "${ options.trust }").` );
	}
	let ttlSeconds;
	if ( options.ttl !== undefined ) {
		ttlSeconds = Number( options.ttl );
		if ( ! Number.isFinite( ttlSeconds ) || ttlSeconds < 60 || ttlSeconds > 86400 ) {
			fail( '--ttl must be a number of seconds between 60 and 86400.' );
		}
	}
	const result = await applyPublicationGate( {
		targetDir: options.target,
		mode,
		poll: options.poll === true,
		ttlSeconds,
		honor: options.honor,
		trust: options.trust,
	} );
	console.log( `\u2713 Publication gate applied to ${ result.targetDir }` );
	console.log( `  boot mode: ${ result.manifest.mode } (source: ${ result.manifest.source })` );
	console.log(
		`  managed polling: ${ result.manifest.managed.enabled ? 'on \u2014 the CMS bridge can change the verdict' : 'off \u2014 the boot state stays until you change it' }`
	);
	console.log(
		`  astro adapter: ${ result.adapter === 'patched' ? 'switched standalone \u2192 middleware' : 'already middleware' }`
	);
	for ( const file of result.written ) {
		console.log( `  wrote ${ file }` );
	}
	for ( const file of result.scripts ) {
		console.log( `  refreshed ${ file } (added the gate wiring)` );
	}
	if ( result.manifest.mode !== mode ) {
		console.warn( `\u26a0 The honor policy declined "${ mode }" \u2014 the manifest boots ${ result.manifest.mode }.` );
	}
	if ( result.manifest.mode !== 'off' && ! result.manifest.managed.enabled ) {
		console.log( '  note: re-run with --poll to follow the CMS bridge (only when the CMS reports the same mode).' );
	}
	console.log( '\nNext: npm run build, then node scripts/sync-deploy-tree.mjs && node scripts/verify-deploy-tree.mjs.' );
	if ( result.adapter === 'patched' ) {
		console.log( 'The adapter switch changes the server bundle \u2014 rebuild before publishing.' );
	}
}

/** `forge gate-link` — mint the operator preview URL (?nvoos-gate=). */
async function runGateLink( options ) {
	const target = options.target ? resolve( options.target ) : '';
	let manifest = null;
	if ( target ) {
		try {
			manifest = JSON.parse( await readFile( join( target, 'gate.generated.json' ), 'utf8' ) );
		} catch {
			manifest = null;
		}
	}
	let ttlSeconds = Number( manifest?.bypass?.ttlSeconds ) || 43200;
	if ( options.ttl !== undefined ) {
		ttlSeconds = Number( options.ttl );
		if ( ! Number.isFinite( ttlSeconds ) || ttlSeconds < 60 || ttlSeconds > 86400 ) {
			fail( '--ttl must be a number of seconds between 60 and 86400.' );
		}
	}
	let secret = String( process.env.NVOOS_FORGE_GATE_SECRET ?? '' ).trim();
	let secretSource = 'NVOOS_FORGE_GATE_SECRET';
	if ( ! secret && options.secretFile ) {
		secret = String( await readFile( resolve( options.secretFile ), 'utf8' ).catch( () => '' ) ).trim();
		secretSource = options.secretFile;
	}
	if ( ! secret && target ) {
		secret = String( await readFile( join( target, '.forge-gate-secret' ), 'utf8' ).catch( () => '' ) ).trim();
		secretSource = join( target, '.forge-gate-secret' );
	}
	if ( ! secret ) {
		fail( 'No signing secret: set NVOOS_FORGE_GATE_SECRET, pass --secret-file <path>, or point --target at a project carrying .forge-gate-secret.' );
	}
	const minted = mintBypassToken( { secret, ttlSeconds } );
	const site = String( options.site ?? process.env.ASTRO_SITE ?? '' ).trim();
	const url = site ? bypassUrl( site, minted.token ) : '';
	if ( options.json ) {
		console.log(
			JSON.stringify(
				{ ...minted, url: url || null, secretSource, gateMode: manifest?.mode ?? null },
				null,
				'\t'
			)
		);
		return;
	}
	console.log( `Preview token (${ minted.ttlSeconds }s, expires ${ minted.expiresAt }):` );
	console.log( `  ${ minted.token }` );
	if ( url ) {
		console.log( 'Preview URL:' );
		console.log( `  ${ url }` );
	} else {
		console.log( 'Add --site https://\u2026 (or set ASTRO_SITE) to print the full ?nvoos-gate= URL.' );
	}
}

async function runSiteAdd( name, profilePath, options ) {
	if ( ! name || ! profilePath ) {
		fail( 'site add needs <name> <profile.json>.' );
	}
	let url = options.url;
	const isDefault = options.default === true;
	const profile = JSON.parse( await readFile( profilePath, 'utf8' ) );
	if ( ! url && profile.url ) url = profile.url;
	if ( ! url ) {
		console.error( 'No URL — pass --url <url> or include "url" in the profile.' );
		process.exit( 1 );
	}
	const sites = new SitesStore();
	await sites.add( name, { url, profile: profilePath }, { isDefault } );
	console.log( `\u2713 Registered site "${ name }" -> ${ url } (${ profilePath })` );
}

async function runSiteRemove( name ) {
	if ( ! name ) {
		fail( 'site remove needs <name>.' );
	}
	await ( new SitesStore() ).remove( name );
	console.log( `\u2713 Removed site "${ name }".` );
}

async function runSiteList() {
	const sites = new SitesStore();
	const listed = await sites.list();
	const defaultName = await sites.defaultName();
	if ( Object.keys( listed ).length === 0 ) {
		console.log( 'No registered sites.' );
		return;
	}
	for ( const [ name, ref ] of Object.entries( listed ) ) {
		console.log( `${ name === defaultName ? '*' : ' ' } ${ name } -> ${ ref.url } (${ ref.profile })` );
	}
}

async function runSiteUse( name ) {
	if ( ! name ) {
		fail( 'site use needs <name>.' );
	}
	await ( new SitesStore() ).setDefault( name );
	console.log( `\u2713 Default site is now "${ name }".` );
}

async function runVaultSet( name ) {
	if ( ! name ) {
		fail( 'vault set needs <name>.' );
	}
	const vault = new Vault();
	// The secret arrives on stdin (never argv, never the shell history).
	const value = await new Promise( ( resolvePromise ) => {
		let input = '';
		process.stdin.setEncoding( 'utf8' );
		process.stdin.on( 'data', ( chunk ) => ( input += chunk ) );
		process.stdin.on( 'end', () => resolvePromise( input.replace( /[\r\n]+$/, '' ) ) );
		process.stdin.resume();
	} );
	if ( ! value ) {
		console.error( 'No value on stdin — nothing stored.' );
		process.exit( 1 );
	}
	await vault.set( name, value );
	console.log( `\u2713 Stored vault entry "${ name }" (${ maskSecret( value ) }).` );
}

async function runVaultDelete( name ) {
	if ( ! name ) {
		fail( 'vault delete needs <name>.' );
	}
	await ( new Vault() ).delete( name );
	console.log( `\u2713 Deleted vault entry "${ name }".` );
}

async function runVaultList() {
	console.log( ( await new Vault().list() ).join( '\n' ) || '(empty)' );
}

async function runDeploy( profileRef, options ) {
	const mode = options.to ?? 'github-pages';
	if ( ! DEPLOY_MODES.includes( mode ) ) {
		failDeployMode( mode );
	}
	assertMirrorOptions( options );
	assertRuntime( options );
	if ( options.preset && ! PRESET_NAMES.includes( options.preset ) ) {
		failPreset( options.preset );
	}
	if ( options.render && ! RENDER_MODES.includes( options.render ) ) {
		failRender( options.render );
	}
	assertThemePolicy( options.themePolicy );
	const profile = await loadProfile( profileRef );
	assertProfile( profile );

	// The MEASURED chrome facts outrank the stylesheet harvest on a re-forge too —
	// see runScaffold for why the design block alone is not enough.
	applyMeasuredChromeSize( profile.design?.chrome, profile.design?.chrome?.geometry );

	// 1. Scaffold (idempotent — an existing forge project is reused).
	//    The preset (when passed) applies its collection profile + surfaces
	//    inside scaffold() — no pre-application needed here.
	try {
		await stat( join( options.target, 'nvoos.json' ) );
		console.log( `\u2713 Target ${ options.target } is already a forge project — reusing.` );
	} catch {
		const result = await scaffold( {
			profile,
			targetDir: options.target,
			preset: options.preset,
			render: options.render,
			surfaces: options.ogImages ? { ogImages: true } : undefined,
			agents: options.agents,
			themePolicy: options.themePolicy,
			strictContrast: options.strictContrast === true,
			demoContent: options.demoContent === true,
			unlock: options.unlock === true,
		} );
		console.log( `\u2713 Scaffolded ${ result.collections.length } collection(s) into ${ result.targetDir }` );
		for ( const warning of result.warnings ) {
			console.warn( `\u26a0 ${ warning }` );
		}
	}

	// 2. Emit the deploy pipeline (adapter-generic — rebuild wrapper, deploy
	//    workflow, and the fail-closed dispatch verifier).
	//    The runtime is derived from the profile: a site that names a
	//    managed-only feature must never be emitted as a static tree.
	const runtime = resolveRuntime( profile, options.runtime );
	const buildEnv = resolveBuildEnv( profile );
	const emitted = await emitDeployConfig( options.target, {
		mode,
		siteUrl: resolveSiteUrl( profile, options.siteUrl ),
		cloudflareProject: options.cloudflareProject,
		mirrorRepo: options.mirrorRepo,
		siteBranch: options.siteBranch,
		runtime,
		buildEnv,
	} );
	for ( const file of emitted.files ) {
		console.log( `  + ${ file }` );
	}

	// 2b. Shared-mirror deploy: no per-site repo. The generated source lives
	//     wherever the operator keeps it (the monorepo sites/ convention); the
	//     workflow ships dist/ to the mirror branch. Here we mirror a prebuilt
	//     dist/ directly — the operator staging path. Same emitted script as
	//     the workflow, so the two paths cannot drift.
	if ( options.mirrorRepo ) {
		const dist = join( options.target, 'dist' );
		if ( ! existsSync( dist ) ) {
			console.log( `\u26a0 No dist/ under ${ options.target } — run \`npm install && npm run build\` in the project (ASTRO_SITE=${ String( profile.url ) }), then re-run this command to mirror it.` );
			return;
		}
		const token = process.env.GITHUB_TOKEN ?? ( await new Vault().get( 'github' ).catch( () => undefined ) );
		if ( ! token ) {
			console.error( 'No GitHub token — set GITHUB_TOKEN or store one via `node scripts/forge.mjs vault set github` (value on stdin).' );
			process.exit( 1 );
		}
		console.log( `\u2713 Mirroring dist/ -> ${ options.mirrorRepo }@${ options.siteBranch }` );
		try {
			execFileSync( 'node', [ join( options.target, 'scripts', 'mirror-push.mjs' ) ], {
				stdio: 'inherit',
				env: {
					...process.env,
					MIRROR_URL: `https://github.com/${ options.mirrorRepo }.git`,
					MIRROR_TOKEN: token,
					SITE_BRANCH: options.siteBranch,
					SOURCE_DIR: dist,
				},
			} );
		} catch ( error ) {
			console.error( error instanceof Error ? error.message : error );
			process.exitCode = 1;
		}
		return;
	}

	// 3. Resolve per-invocation auth — env first, then the vault. Never
	//    persisted here, never printed.
	const token = process.env.GITHUB_TOKEN ?? ( await new Vault().get( 'github' ).catch( () => undefined ) );
	if ( ! token ) {
		console.error( 'No GitHub token — set GITHUB_TOKEN or store one via `node scripts/forge.mjs vault set github` (value on stdin).' );
		process.exit( 1 );
	}
	console.log( `\u2713 GitHub auth: ${ maskSecret( token ) } (per-invocation, not persisted)` );

	// 4. Collect the source payload (binary + build artifacts excluded).
	const files = await collectProjectFiles( options.target );

	// 5. Create (private by default) + push.
	const deploy = new GitHubDeploy( await createOctokitClient( token ) );
	const repoName = options.repo ?? slugify( String( profile.name ?? profile.url ) );
	const owner = options.org;
	let repoResult;
	try {
		repoResult = await deploy.createRepo( {
			name: repoName,
			description: `Generated frontend for ${ String( profile.url ) } (NV oOS Astro Forge).`,
			org: owner,
			isPrivate: ! options.public,
		} );
	} catch ( error ) {
		// The repo may already exist — reuse it (user account only) when the
		// name is taken; anything else fails the command.
		const message = error instanceof Error ? error.message : String( error );
		if ( owner || ! /name already exists|422/i.test( message ) ) {
			console.error( message );
			process.exitCode = 1;
			return;
		}
		try {
			const login = await deploy.login();
			repoResult = { owner: login, name: repoName, isPrivate: true, htmlUrl: '' };
			console.log( `\u2713 Repository ${ login }/${ repoName } already exists — reusing.` );
		} catch ( loginError ) {
			console.error( loginError instanceof Error ? loginError.message : loginError );
			process.exitCode = 1;
			return;
		}
	}
	console.log( `\u2713 Repository ${ repoResult.owner }/${ repoResult.name } (${ repoResult.isPrivate ? 'private' : 'PUBLIC' })` );

	try {
		const pushed = await deploy.commitFiles( {
			owner: owner ?? repoResult.owner,
			repo: repoResult.name,
			files,
			message: 'Forge: generated site (Phase 3 deploy)',
		} );
		console.log( `\u2713 Pushed ${ pushed.files } files -> ${ pushed.owner }/${ pushed.repo }@${ pushed.branch } (${ pushed.commitSha.slice( 0, 8 ) })` );
		console.log( `Next: configure repo secrets (FORGE_WEBHOOK_SECRET${ mode === 'velocity' ? ', VELOCITY_*' : '' }${ mode === 'cloudflare-pages' ? ', CLOUDFLARE_*' : '' }${ buildEnv.some( ( entry ) => entry.secret ) ? `, ${ buildEnv.filter( ( entry ) => entry.secret ).map( ( entry ) => entry.secret ).join( ', ' ) }` : '' }) and enable the Pages/mirror target.` );
	} catch ( error ) {
		console.error( error instanceof Error ? error.message : error );
		process.exitCode = 1;
	}
}

/**
 * Re-apply the profile's design tokens to an EXISTING forged project.
 *
 * The token block is rewritten only inside the scaffold pipeline, so a project
 * whose `global.css` was replaced or hand-copied (the usual way a template CSS
 * fix reaches a built site) silently loses every `--forge-*` token and builds
 * with the template defaults. A full re-scaffold fixes it but also wipes
 * `node_modules`; this rewrites just the FORGE:tokens span.
 */
async function runTokens( profileRef, options ) {
	if ( ! options.target ) {
		fail( '--target <dir> is required.' );
	}
	const profile = await loadProfile( profileRef );
	assertProfile( profile );
	const cssPath = join( options.target, 'src', 'styles', 'global.css' );
	const css = await readFile( cssPath, 'utf8' ).catch( () => null );
	if ( css === null ) {
		fail( `Cannot read ${ cssPath} — is that a forged project?` );
	}
	const tokens = mergeTokens( profile.design, profile.tokens, profile.colors, accentFamilyOf( profile ) );
	const audit = auditTokenBlock( css, tokens );
	if ( ! audit.markers ) {
		fail( 'global.css has no FORGE:tokens span — re-scaffold the project.' );
	}
	if ( options.check ) {
		if ( audit.drifted.length === 0 ) {
			console.log( `\u2713 Token block: all ${ Object.keys( tokens ).length } token(s) match the profile.` );
			return;
		}
		for ( const drift of audit.drifted ) {
			console.error( `\u2717 --forge-${ drift.name }: on disk ${ drift.actual ?? '(missing)' }, profile ${ drift.expected }` );
		}
		process.exitCode = 1;
		return;
	}
	await writeFile( cssPath, rewriteGlobalCss( css, tokens ), 'utf8' );
	console.log( `\u2713 Re-applied ${ Object.keys( tokens ).length } token(s) to ${ cssPath }` );
	for ( const drift of audit.drifted ) {
		console.log( `  ${ drift.name }: ${ drift.actual ?? '(missing)' } \u2192 ${ drift.expected }` );
	}
}

async function runScaffold( profileRef, options ) {
	if ( ! options.target ) {
		fail( '--target <dir> is required.' );
	}
	if ( options.preset && ! PRESET_NAMES.includes( options.preset ) ) {
		failPreset( options.preset );
	}
	if ( options.render && ! RENDER_MODES.includes( options.render ) ) {
		failRender( options.render );
	}
	assertThemePolicy( options.themePolicy );
	const profile = await loadProfile( profileRef );
	assertProfile( profile );
	// The MEASURED chrome facts outrank the stylesheet harvest on a re-scaffold
	// too: a `--geometry` pass stores them on `chrome.geometry`, but the design
	// block keeps the harvested guess (`chromeSizeFrom` reads `body {
	// font-size: 1.125rem }` — a declaration, not a computed value), so a
	// scaffold that only reads the design block shipped the wrong footer type
	// (monicarajiv, 2026-11-21).
	applyMeasuredChromeSize( profile.design?.chrome, profile.design?.chrome?.geometry );

	if ( options.check ) {
		await assertFlatPostRoutes( profile );
		const clean = await checkProfile( profile );
		console.log( clean ? 'All collections fit within their page caps.' : 'Some collections exceed their caps — raise maxPages in the profile.' );
		// Graceful exit — see the analyze branch (Windows libuv teardown).
		process.exitCode = clean ? 0 : 1;
		return;
	}

	// The flat-post namespace guard (Proposal 223 §8b.8) runs BEFORE the
	// scaffold: a flat slug that collides with a page or a template route would
	// otherwise publish one document and drop the other.
	await assertFlatPostRoutes( profile );

	// scaffold() applies the preset's collection profile + surface toggles.
	// The profile reference doubles as the report's site slug
	// (`sites/<slug>.json` -> `<slug>`), so the generated README can print an
	// exact rebuild command instead of guessing one from the display name.
	const siteSlug =
		typeof profileRef === 'string'
			? profileRef.replace( /\\/g, '/' ).split( '/' ).pop().replace( /\.json$/, '' )
			: undefined;
	// A materialized profile carries its content beside itself
	// (`sites/<name>.content/`, written by `forge materialize`): resolve it
	// automatically so a CI build needs no extra flag. `content.snapshot`
	// resolves the SAME directory for a site that keeps its CMS — the loader
	// decides at build time whether the CMS or the snapshot wins.
	const contentDirFor = () =>
		resolveContentDir( {
			content: profile.content,
			profilePath: profilePathOf( profileRef ),
			explicit: options.content,
		} );
	// A committed media snapshot (`sites/<name>.media/`, written by
	// `forge media-snapshot`) resolves the same way: env/flag first, else the
	// profile's `media.snapshot` flag beside the profile.
	const mediaDirFor = () =>
		resolveMediaDir( {
			media: profile.media,
			profilePath: profilePathOf( profileRef ),
			explicit: options.mediaSnapshot,
		} );
	// Proposal 223 — a committed feed snapshot (`sites/<name>.feeds/`) resolves
	// the same way: any feed with `snapshot: true` derives it from the profile
	// path unless `--feed-snapshot` overrides.
	const feedSnapshotDirFor = () =>
		resolveFeedSnapshotDir( {
			feeds: profile.feeds,
			profilePath: profilePathOf( profileRef ),
			explicit: options.feedSnapshot,
		} );
	// Proposal 229 §4.3 — a committed product snapshot (`sites/<name>.products/`)
	// is the shopify loader's fallback when the live /products.json is
	// rate-limited. Derived from the profile path unless `--products-snapshot`
	// overrides; copied only when a shopify collection is declared.
	const productsSnapshotDirFor = () => {
		if ( options.productsSnapshot ) {
			return options.productsSnapshot;
		}
		const hasShopify = ( profile.collections ?? [] ).some( ( collection ) => collection.source === 'shopify' );
		if ( ! hasShopify ) {
			return undefined;
		}
		const profilePath = profilePathOf( profileRef );
		return profilePath ? profilePath.replace( /\.json$/, '.products' ) : undefined;
	};
	// Proposal 230 §9.6 / §8.44 follow-up — the committed PIXEL SEAM (`sites/<name>.verify/`)
	// is `source-<viewport>[-<mode>].png` parity references; scaffold copies them into
	// verify-artifacts/ so `verify --pixel` has a source to diff in a fresh target.
	const pixelSeamDirFor = () => {
		if ( options.pixelSeam ) {
			return options.pixelSeam;
		}
		const profilePath = profilePathOf( profileRef );
		return profilePath ? profilePath.replace( /\.json$/, '.verify' ) : undefined;
	};
	// Proposal 165 — resolve the CMS's publication state into the artifact.
	// Offline unless the profile opted in (`gatePublish`) or `--gate` was given;
	// a bridge failure publishes the real site rather than blocking a build.
	const gate = await resolveGateForScaffold( profile, options.gate );
	// A forced mode is not what the CMS bridge reports: the runtime's poll would
	// flip coming_soon/maintenance back to off on the first 60 s tick unless the
	// profile disabled managed polling.
	if (
		( gate.mode === 'coming_soon' || gate.mode === 'maintenance' ) &&
		gate.source === 'override' &&
		profile.gatePublish?.managed?.enabled !== false
	) {
		console.warn(
			`\u26a0 --gate ${ gate.mode } forces the boot gate without the CMS reporting it; the managed runtime still polls the bridge and flips to off on the first poll unless gatePublish.managed.enabled is false.`
		);
	}

	const result = await scaffold( {
		profile,
		targetDir: options.target,
		template: options.template,
		variant: options.variant,
		overwrite: options.overwrite === true,
		preset: options.preset,
		render: options.render,
		surfaces: options.ogImages ? { ogImages: true } : undefined,
		agents: options.agents,
		themePolicy: options.themePolicy,
		strictContrast: options.strictContrast === true,
		demoContent: options.demoContent === true,
		unlock: options.unlock === true,
		contentDir: contentDirFor(),
		mediaDir: mediaDirFor(),
		feedSnapshotDir: feedSnapshotDirFor(),
		productsSnapshotDir: productsSnapshotDirFor(),
		pixelSeamDir: pixelSeamDirFor(),
		siteSlug,
		gate,
	} );
	console.log( `\u2713 Scaffolded ${ result.collections.length } collection(s) into ${ result.targetDir }` );
	const materialized = isMaterializedContent( profile );
	for ( const collection of result.manifest.collections ) {
		console.log( `  - ${ collection.slug } <- ${ materialized ? 'materialized content (no CMS)' : collection.restBase}` );
	}
	// A variant is never guessed (the probe cannot see a `model3d` field), so
	// surface the one this preset can carry instead of silently omitting it.
	const variantHint = suggestedVariant( options.preset ?? 'blog' );
	if ( variantHint && ! options.variant ) {
		console.log( `  hint: this preset can carry --variant ${ variantHint }` );
	}
	for ( const warning of result.warnings ) {
		console.warn( `\u26a0 ${ warning }` );
	}
	console.log( 'Next: cd into the project, `npm install`, `npm run dev` (or `npm run build`).' );
}

/**
 * Proposal 165 — the publication verdict for a scaffold.
 *
 * Only a profile that opted in (`gatePublish`) or an explicit `--gate` reads
 * the bridge. Everything else stays offline and publishes the real site, so a
 * legacy profile costs no network call and no behaviour change.
 */
async function resolveGateForScaffold( profile, override ) {
	const allowed = new Set( [ 'auto', 'off', 'maintenance', 'coming_soon' ] );
	const explicit = typeof override === 'string' && override !== '' ? override : 'auto';
	if ( ! allowed.has( explicit ) ) {
		fail( `--gate must be auto | off | maintenance | coming_soon (got "${ explicit }").` );
	}
	if ( ! profile.gatePublish && explicit === 'auto' ) {
		return offPublication();
	}
	return resolveLivePublication( {
		profile,
		override: explicit === 'auto' ? 'auto' : explicit,
	} );
}

async function checkProfile( profile ) {
	// A materialized profile declares the CMS GONE: there is no source to probe.
	// Hitting the dead origin only produces a confusing 404 — or a 200 carrying
	// whatever now serves the domain (run #102, 2026-11-15). The build itself
	// never fetches, so neither does the check.
	if ( isMaterializedContent( profile ) ) {
		console.log( `\u2713 ${ profile.url} — content is materialized (no CMS to check; ${ profile.collections.length } collection(s) read the committed snapshot).` );
		return true;
	}
	const client = WpClient.fromProfile( profile );
	let clean = true;
	try {
		const root = await client.root();
		console.log( `\u2713 ${ profile.url } — "${ root.name }" (${ root.namespaces.length } namespaces)` );
	} catch ( error ) {
		console.error( `\u2717 ${ profile.url } — unreachable: ${ error instanceof Error ? error.message : error }` );
		process.exit( 1 );
	}
	for ( const collection of profile.collections ) {
		const perPage = collection.perPage ?? 100;
		const maxPages = collection.maxPages ?? 50;
		try {
			const { headers } = await client.get( collection.restBase, { page: '1', per_page: '1' } );
			const total = Number( headers.get( 'x-wp-total' ) ?? '0' );
			const pages = Math.ceil( total / perPage );
			const state = pages > maxPages ? 'TRUNCATED' : 'ok';
			if ( pages > maxPages ) clean = false;
			console.log( `  ${ state === 'ok' ? '\u2713' : '\u26a0' } ${ collection.slug }: ${ total } entries / ${ pages } pages (cap ${ maxPages }) — ${ state }` );
		} catch ( error ) {
			clean = false;
			console.error( `  \u2717 ${ collection.slug }: fetch failed — ${ error instanceof Error ? error.message : error }` );
		}
	}
	return clean;
}

/**
 * Fetch one collection's slugs (the flat-post collision guard only needs the
 * slug list, not the documents).
 *
 * @param {object} client  The WpClient.
 * @param {object} collection The profile collection (restBase + exclude).
 * @returns {Promise<string[]>} Slugs.
 */
async function fetchCollectionSlugs( client, collection ) {
	const perPage = collection.perPage ?? 100;
	const maxPages = collection.maxPages ?? 50;
	const excluded = new Set( collection.exclude ?? [] );
	const slugs = [];
	for ( let page = 1; page <= maxPages; page++ ) {
		const { body } = await client.get( collection.restBase, {
			page: String( page ),
			per_page: String( perPage ),
			_fields: 'slug',
		} );
		if ( ! Array.isArray( body ) || body.length === 0 ) {
			break;
		}
		for ( const entry of body ) {
			if ( entry && entry.slug && ! excluded.has( String( entry.slug ) ) ) {
				slugs.push( String( entry.slug ) );
			}
		}
		if ( body.length < perPage ) {
			break;
		}
	}
	return slugs;
}

/**
 * The flat-post namespace guard (Proposal 223 §8b.8).
 *
 * `routes.posts: "flat"` puts every post at `/<slug>/`, sharing the root
 * namespace with pages and the template's own routes. Astro's default
 * conflict behaviour silently drops one document, so refuse the profile up
 * front with the FULL collision list (the directory precedent). No-op for the
 * default `id-slug` shape.
 */
async function assertFlatPostRoutes( profile ) {
	if ( profile.routes?.posts !== 'flat' ) {
		const problems = profile.routes && profile.routes.posts !== undefined && profile.routes.posts !== 'id-slug' ? [ 'routes.posts must be "id-slug" or "flat"' ] : [];
		if ( problems.length > 0 ) {
			console.error( `site.json routes block: ${ problems.join( '; ' ) }` );
			process.exit( 1 );
		}
		return;
	}
	const { flatPostCollisions } = await import( '../lib/post-routes.ts' );
	const client = WpClient.fromProfile( profile );
	const posts = profile.collections.find( ( c ) => c.slug === 'posts' );
	const pages = profile.collections.find( ( c ) => c.slug === 'pages' );
	const postSlugs = posts ? await fetchCollectionSlugs( client, posts ) : [];
	const pageSlugs = pages ? await fetchCollectionSlugs( client, pages ) : [];
	const collisions = flatPostCollisions( postSlugs, pageSlugs, 'flat' );
	if ( collisions.length > 0 ) {
		console.error(
			`\u2717 routes.posts: "flat" puts post URLs in the root namespace and ${ collisions.length } slug(s) collide:\n  ` +
				collisions.map( ( c ) => `/${ c.slug }/ (${ c.kind })` ).join( '\n  ' ) +
				'\nRename the page/route, or exclude the post from the flat set.'
		);
		process.exit( 1 );
	}
	console.log( `\u2713 routes.posts: "flat" — ${ postSlugs.length } post slug(s), no page/route collision.` );
}

/** Emit the deploy pipeline into a scaffolded target (no network, no token). */
async function runDeployConfig( profileRef, options ) {
	const mode = options.to ?? 'github-pages';
	if ( ! DEPLOY_MODES.includes( mode ) ) {
		failDeployMode( mode );
	}
	assertMirrorOptions( options );
	assertRuntime( options );
	let siteUrl = options.siteUrl;
	let runtime = options.runtime;
	let buildEnv;
	if ( profileRef ) {
		const profile = await loadProfile( profileRef );
		siteUrl = resolveSiteUrl( profile, options.siteUrl );
		// Refuse a static tree for a profile that needs the managed runtime.
		runtime = resolveRuntime( profile, options.runtime );
		buildEnv = resolveBuildEnv( profile );
	}
	try {
		const emitted = await emitDeployConfig( options.target, {
			mode,
			siteUrl,
			cloudflareProject: options.cloudflareProject,
			mirrorRepo: options.mirrorRepo,
			siteBranch: options.siteBranch,
			runtime,
			buildEnv,
		} );
		console.log( `\u2713 Emitted the deploy pipeline into ${ options.target }:` );
		for ( const file of emitted.files ) {
			console.log( `  + ${ file }` );
		}
		console.log( 'Next: configure the repo secrets (FORGE_WEBHOOK_SECRET, target-specific) and push.' + ( buildEnv?.some( ( entry ) => entry.secret ) ? ` Build env secrets: ${ buildEnv.filter( ( entry ) => entry.secret ).map( ( entry ) => entry.secret ).join( ', ' ) }.` : '' ) );
	} catch ( error ) {
		console.error( error instanceof Error ? error.message : error );
		process.exitCode = 1;
	}
}

async function runWizard( url, options ) {
	const mode = options.to ?? 'github-pages';
	if ( ! DEPLOY_MODES.includes( mode ) ) {
		failDeployMode( mode );
	}
	if ( options.preset && ! PRESET_NAMES.includes( options.preset ) ) {
		failPreset( options.preset );
	}
	if ( options.render && ! RENDER_MODES.includes( options.render ) ) {
		failRender( options.render );
	}
	assertThemePolicy( options.themePolicy );
	// Interactive target prompt (clack text) when the flag is missing on a
	// TTY; a hard error otherwise (the old CLI required it, and CI does).
	let target = options.target;
	if ( ! target && isInteractive() ) {
		const answer = await text( {
			message: 'Where should the project be scaffolded?',
			placeholder: './customer-frontend',
		} );
		if ( isCancel( answer ) ) {
			console.log( 'Wizard cancelled.' );
			process.exitCode = 0;
			return;
		}
		target = String( answer ?? '' ).trim();
	}
	if ( ! target ) {
		fail( '--target <dir> is required.' );
	}

	// Interactive preset + render choice and the final confirm (clack
	// select/confirm). Non-TTY (CI/e2e) runs stay deterministic:
	// suggestPreset() picks the preset, the render stays 'static', no
	// prompts.
	const ui = isInteractive()
		? {
				selectPreset: async ( suggested, report ) => {
					const chosen = await select( {
						message: `Preset (suggested: ${ suggested }${ report.woocommerce ? ' — WooCommerce detected' : '' }):`,
						initialValue: suggested,
						options: PRESET_NAMES.map( ( name ) => ( {
							value: name,
							label: name,
							hint: PRESETS[ name ].description,
						} ) ),
					} );
					if ( isCancel( chosen ) ) return null;
					return chosen;
				},
				selectRender: async ( suggested, preset ) => {
					// Only the storefront preset offers the choice (104 Q4) —
					// blogs stay static unless --render says otherwise.
					const chosen = await select( {
						message: `Render mode for the ${ preset } preset:`,
						initialValue: suggested,
						options: [
							{ value: 'static', label: 'static', hint: 'prerendered product pages (the default)' },
							{ value: 'ssr', label: 'ssr', hint: 'on-demand product route + server output' },
						],
					} );
					if ( isCancel( chosen ) ) return null;
					return chosen;
				},
				selectThemePolicy: async ( suggested ) => {
					// The site-level theme decision (105 §4), default auto.
					const chosen = await select( {
						message: 'Theme policy (site-level; auto respects the visitor preference):',
						initialValue: suggested,
						options: [
							{ value: 'auto', label: 'auto', hint: 'stored preference → system → default (the default)' },
							{ value: 'light', label: 'light', hint: 'forced light — the toggle disables' },
							{ value: 'dark', label: 'dark', hint: 'forced dark — the toggle disables' },
							{ value: 'brand', label: 'brand:<slug>', hint: 'force a registered brand theme' },
						],
					} );
					if ( isCancel( chosen ) ) return null;
					if ( chosen === 'brand' ) {
						const slugAnswer = await text( {
							message: 'Brand theme slug (a-z0-9-):',
							placeholder: 'lenas-chair',
						} );
						if ( isCancel( slugAnswer ) ) return null;
						const slug = String( slugAnswer ?? '' ).trim();
						if ( ! slug || ! THEME_POLICY_SLUG_REGEX.test( slug ) ) {
							fail( `Invalid brand slug "${ slug }" — must match a-z0-9- (e.g. lenas-chair).` );
						}
						return `brand:${ slug }`;
					}
					return chosen;
				},
				confirmScaffold: async ( preset, targetDir ) => {
					const ok = await confirm( {
						message: `Scaffold the ${ preset } preset into ${ targetDir }?`,
					} );
					return ok === true;
				},
				confirmDesign: async ( design ) => {
					// The design step (114 P6) — confirm the extracted language
					// before it becomes the rebuild theme.
					const ok = await confirm( {
						message: `Design language extracted: ${ design.concept } Apply it as the rebuild theme?`,
					} );
					return ok === true;
				},
			}
		: undefined;

	const s = isInteractive() ? spinner() : undefined;
	try {
		if ( s ) s.start( 'Running the setup wizard…' );
		const result = await setupWizard( {
			url,
			targetDir: target,
			name: options.name,
			mode,
			cloudflareProject: options.cloudflareProject,
			build: options.build === true,
			preset: options.preset,
			render: options.render,
			ogImages: options.ogImages === true,
			agents: options.agents,
			themePolicy: options.themePolicy,
			design: options.design === true,
			strictContrast: options.strictContrast === true,
			unlock: options.unlock === true,
			ui,
			// Local-dev opt-in only — the MCP surface never sets this.
			allowLoopback: process.env.NVOOS_FORGE_ALLOW_LOOPBACK === '1',
		} );
		if ( s ) s.stop( 'Setup wizard complete.' );
		console.log( `\u2713 Wizard complete — site "${ result.siteName }" -> ${ result.targetDir }` );
		console.log( `  built: ${ result.built }, git: ${ result.gitInitialized ? 'initialized' : 'skipped' }` );
		for ( const file of result.deployFiles ) {
			console.log( `  + ${ file }` );
		}
		for ( const warning of result.warnings ) {
			console.warn( `\u26a0 ${ warning }` );
		}
	} catch ( error ) {
		if ( s ) s.stop( 'Setup wizard failed.' );
		if ( error instanceof Error && error.message === 'Wizard cancelled.' ) {
			console.log( 'Wizard cancelled.' );
			process.exitCode = 0;
			return;
		}
		console.error( error instanceof Error ? error.message : error );
		process.exitCode = 1;
	}
}

// -- verify (114 P5) ---------------------------------------------------------

/**
 * One colour region per renderable band anchor. The default ladder only covers
 * body/header/footer, so a source whose SURFACES carry the design
 * (virtuallyjamaica's red #dd3333 hero band) was never measured — the gate read
 * a transparent header and skipped the very surface that was wrong.
 */
function bandColorRegions( bands ) {
	const regions = [];
	const named = new Set();
	for ( const band of bands ) {
		// An anchor when the source exposes one, else the vendor's element class:
		// a builder band with no anchor was previously unmeasurable, so its
		// harvested surface shipped unopposed.
		const selector = bandRegionSelector( band );
		const name = bandRegionName( band );
		if ( ! selector || ! name || named.has( name ) ) {
			continue;
		}
		named.add( name );
		regions.push( { name, selectors: [ selector ], descendantFill: true } );
	}
	return regions;
}

/**
 * Re-record the colour baseline on its own.
 *
 * `analyze --colors` re-harvests the whole profile, which is the wrong tool for
 * the two cases that actually come up: the ink METRIC changed (every baseline
 * recorded by the old one is stale), and the SOURCE domain moved (`jayainc.com`
 * serves the forged build while `cms.jayainc.com` is the WordPress site). Both
 * need boxes and ink re-read, not geometry re-measured.
 *
 * `--url` measures a different host without touching `profile.url`; `--write`
 * saves, otherwise the diff is printed for review.
 */
async function runColors( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	if ( ! profile.design ) {
		console.error( 'This profile has no design block \u2014 run `analyze <url> --write <profile>` first.' );
		process.exitCode = 1;
		return;
	}
	const url = options.url ?? profile.url;
	const modes = parseColorModes( options.modes );
	// The same region set `analyze --colors` and `verify --colors` use: the
	// defaults plus one region per renderable band anchor.
	const regions = [ ...DEFAULT_COLOR_REGIONS, ...bandColorRegions( renderableBands( profile.design ) ) ];
	const measured = await measureRegionColorsDetailed( { url, modes, regions, effective: true } );
	for ( const finding of unresolvedChromeRegions( measured.resolutions ) ) {
		console.warn( `  \u26a0 ${ finding.region }: ${ finding.reason } \u2014 its colour metrics will be skipped.` );
	}
	const previous = normalizeColorModes( profile.colors );
	for ( const mode of Object.keys( measured.modes ) ) {
		console.log( `\n${ mode } \u2014 ${ url }` );
		for ( const [ region, value ] of Object.entries( measured.modes[ mode ] ) ) {
			const before = previous[ mode ]?.[ region ];
			const was = before ? `  (was ${ before.background } / ${ before.text })` : '';
			const inks = ( value.inks ?? [] ).map( ( ink ) => `${ ink.color } ${ Math.round( ink.share * 100 ) }%` ).join( ', ' );
			console.log( `  ${ region.padEnd( 22 ) } bg ${ String( value.background ).padEnd( 12 ) } text ${ inks || '\u2014' }${ was }` );
		}
	}
	if ( options.write ) {
		const profilePath = profilePathOf( profileRef );
		if ( ! profilePath ) {
			console.error( 'Cannot write: pass a site.json path (not a registered name) or run from the forge root.' );
			process.exitCode = 1;
			return;
		}
		profile.colors = measured.modes;
		await writeFile( profilePath, `${ JSON.stringify( profile, null, '\t' ) }\n`, 'utf8' );
		console.log( `\n\u2713 Colour baseline written to ${ profilePath }` );
	} else {
		console.log( '\n(dry run \u2014 pass --write to save the baseline)' );
	}
}

/**
 * `forge structure` — the opt-in vision structure pass (Proposal 163 §P6).
 *
 * Labels the bands a deterministic detector could not measure, using a
 * screenshot per band at the two ends the template renders. Never a build step:
 * it runs after `build`, it is advisory, and it stores nothing without
 * `--write`. A missing vision endpoint or browser degrades to a printed skip.
 */
async function runStructure( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	if ( ! profile.design ) {
		console.error( 'This profile has no design block \u2014 run `analyze <url> --write <profile>` first.' );
		process.exitCode = 1;
		return;
	}
	const target = resolve( options.target );
	if ( ! existsSync( join( target, 'dist' ) ) ) {
		console.error( `No dist/ in ${ target } \u2014 run \`npm run build\` in the project first.` );
		process.exitCode = 1;
		return;
	}
	const wanted = String( options.devices ?? 'desktop,mobile' )
		.split( ',' )
		.map( ( name ) => name.trim() )
		.filter( Boolean );
	const viewports = STRUCTURE_DEVICES.filter( ( device ) => wanted.includes( device.name ) );
	if ( viewports.length === 0 ) {
		console.error( `Unknown --devices: ${ wanted.join( ', ' ) } (known: ${ STRUCTURE_DEVICES.map( ( d ) => d.name ).join( ', ' ) }).` );
		process.exitCode = 1;
		return;
	}
	const cachePath = options.cache
		? resolve( options.cache )
		: join( target, '.forge', 'structure-cache.json' );
	let cache = new Map();
	if ( existsSync( cachePath ) ) {
		cache = parseStructureCache( await readFile( cachePath, 'utf8' ) );
	}
	console.log( `\u2713 Structure pass \u2014 ${ profile.url } (${ viewports.map( ( d ) => d.name ).join( ', ' ) })` );
	const outcome = await runStructurePass( profile, {
		target,
		path: options.path ?? '/',
		viewports,
		minConfidence:
			options.minConfidence !== undefined && Number.isFinite( Number( options.minConfidence ) )
				? Number( options.minConfidence )
				: undefined,
		cache,
		onProgress: ( message ) => console.log( message ),
	} );
	if ( outcome.skipped ) {
		// Opt-in by contract: an unconfigured pass is not a failure.
		console.log( `\u2013 structure pass skipped (${ outcome.skipped })` );
		console.log( '  Set NVOOS_FORGE_VISION_KEY/BASE_URL/MODEL, or run a local Ollama model.' );
		return;
	}
	if ( options.json ) {
		console.log( JSON.stringify( { ...outcome, profile: undefined, cache: undefined }, null, 2 ) );
	} else {
		console.log( `  model ${ outcome.model } \u00b7 ${ outcome.shots } screenshot(s)` );
		for ( const band of outcome.bands ) {
			if ( band.skipped ) {
				console.log( `  = ${ band.id.padEnd( 10 ) } already measured${ band.type ? ` (${ band.type })` : '' } \u2014 detector wins` );
				continue;
			}
			const label = band.type === 'unknown' ? 'unknown' : `${ band.type } ${ Math.round( band.confidence * 100 ) }%`;
			// The model's own evidence, so a human can judge a label without
			// re-running the pass — the dry run is the product here.
			const note = band.note ? ` — ${ band.note.slice( 0, 90 ) }` : '';
			console.log( `  ${ band.type === 'unknown' ? '?' : '\u2022' } ${ band.id.padEnd( 10 ) } ${ band.device.padEnd( 8 ) } ${ label }${ band.cached ? ' (cached)' : '' }${ note }` );
		}
		console.log(
			`  ${ outcome.labelled } labelled \u00b7 ${ outcome.unknown } unnamed \u00b7 ${ outcome.asked } asked \u00b7 ${ outcome.cached } cached \u00b7 ${ outcome.failed } failed${ outcome.conflicts > 0 ? ` \u00b7 ${ outcome.conflicts } conflicted` : '' }`
		);
	}
	if ( ! options.write ) {
		console.log( '\n(dry run \u2014 pass --write to store the labels in the profile)' );
		return;
	}
	const profilePath = profilePathOf( profileRef );
	if ( ! profilePath ) {
		console.error( 'Cannot write: pass a site.json path (not a registered name) or run from the forge root.' );
		process.exitCode = 1;
		return;
	}
	await writeFile( profilePath, `${ JSON.stringify( outcome.profile, null, '\t' ) }\n`, 'utf8' );
	await mkdir( dirname( cachePath ), { recursive: true } );
	await writeFile( cachePath, `${ JSON.stringify( serializeStructureCache( outcome.cache ), null, '\t' ) }\n`, 'utf8' );
	console.log( `\n\u2713 ${ outcome.labelled } label(s) written to ${ profilePath }` );
	console.log( `  cache: ${ cachePath }` );
	console.log( '  Next: `forge regen <profile> --target <dir> --only sections` to emit them.' );
}

/** Every built HTML page (homepage first), bounded — the SEO gate walks them. */
async function collectDistHtml( target, limit = 8 ) {
	const root = existsSync( join( target, 'dist', 'index.html' ) )
		? join( target, 'dist' )
		: join( target, 'dist', 'client' );
	const pages = [];
	const rootIndex = join( root, 'index.html' );
	if ( existsSync( rootIndex ) ) {
		pages.push( { absolute: rootIndex, pathname: '/' } );
	}
	async function walk( dir ) {
		if ( pages.length >= limit ) {
			return;
		}
		for ( const entry of await readdir( dir, { withFileTypes: true } ) ) {
			if ( pages.length >= limit ) {
				return;
			}
			if ( entry.isDirectory() ) {
				if ( entry.name === '_astro' || entry.name === 'pagefind' ) {
					continue;
				}
				await walk( join( dir, entry.name ) );
				continue;
			}
			if ( ! entry.name.endsWith( '.html' ) || entry.name === '404.html' ) {
				continue;
			}
			const absolute = join( dir, entry.name );
			if ( absolute === rootIndex ) {
				continue;
			}
			let pathname = absolute.slice( root.length ).split( '\\' ).join( '/' ).replace( /index\.html$/, '' );
			if ( ! pathname.startsWith( '/' ) ) {
				pathname = `/${ pathname }`;
			}
			if ( ! pathname.endsWith( '/' ) ) {
				pathname = `${ pathname }/`;
			}
			pages.push( { absolute, pathname } );
		}
	}
	try {
		await walk( root );
	} catch {
		// Missing dist — the caller reports it.
	}
	return pages;
}

/** The Proposal 131 gate — title/branding, robots, social head, JSON-LD. */
async function runSeoVerify( profile, options ) {
	const pages = await collectDistHtml( options.target, Number( options.seoPages ?? 8 ) );
	if ( pages.length === 0 ) {
		fail( `Cannot read any built HTML under ${ options.target }/dist — run \`npm run build\` first.` );
	}
	const siteName = profile.name ?? 'Forge';
	const findings = [];
	for ( const page of pages ) {
		const html = await readFile( page.absolute, 'utf8' );
		for ( const finding of auditSeo( html, { siteName, pathname: page.pathname, structured: Boolean( options.structured ) } ) ) {
			findings.push( { ...finding, page: page.pathname } );
		}
	}
	const failures = findings.filter( ( finding ) => finding.severity === 'fail' );
	const warnings = findings.filter( ( finding ) => finding.severity === 'warn' );
	if ( findings.length === 0 ) {
		console.log( `\u2713 SEO: ${ pages.length } page(s) — title, robots, social head and JSON-LD all hold.` );
	}
	for ( const finding of failures ) {
		console.warn( `\u2717 SEO [${ finding.code }] ${ finding.page }: ${ finding.message }` );
	}
	// Warnings are usually site-wide — print each code once with a count.
	const grouped = new Map();
	for ( const finding of warnings ) {
		const entry = grouped.get( finding.code ) ?? { message: finding.message, count: 0, page: finding.page };
		entry.count += 1;
		grouped.set( finding.code, entry );
	}
	for ( const [ code, entry ] of grouped ) {
		console.log( `\u26a0 SEO [${ code }] ${ entry.count } page(s), first ${ entry.page }: ${ entry.message }` );
	}
	if ( failures.length > 0 || ( options.strictSeo === true && warnings.length > 0 ) ) {
		process.exitCode = 1;
	}
	return {
		status: failures.length > 0 ? 'fail' : warnings.length > 0 ? 'warn' : 'pass',
		note: `${ pages.length } page(s), ${ failures.length } fail, ${ warnings.length } warn`,
	};
}

/** The built front-page HTML (static: dist/index.html; server output:
 * dist/client/index.html) — the band-flow gate walks its section wraps. */
async function readBuiltHtml( target ) {
	for ( const candidate of [ join( target, 'dist', 'index.html' ), join( target, 'dist', 'client', 'index.html' ) ] ) {
		if ( existsSync( candidate ) ) {
			return await readFile( candidate, 'utf8' );
		}
	}
	return undefined;
}

/** The emitted `_headers` (the deploy CSP lives here) — optional. */
async function readBuiltHeaders( target ) {
	for ( const candidate of [ join( target, 'dist', '_headers' ), join( target, 'dist', 'client', '_headers' ) ] ) {
		if ( existsSync( candidate ) ) {
			return await readFile( candidate, 'utf8' );
		}
	}
	return undefined;
}

/** The Proposal 223 gate — the feed route answers, the origin never leaks, image hosts. */
async function runFeedsVerify( profile, options ) {
	const builtHtml = await readBuiltHtml( options.target );
	const pages = builtHtml ? [ builtHtml ] : [];
	const sitemap = await readFile( join( options.target, 'dist', 'sitemap.xml' ), 'utf8' ).catch( () => undefined );
	const llms = await readFile( join( options.target, 'dist', 'llms.txt' ), 'utf8' ).catch( () => undefined );
	// The route-answers + cache-header probes need a served build; with no
	// --serve URL those checks are SKIPPED (never passed).
	const serveBase = options.serve ? String( options.serve ).replace( /\/+$/, '' ) : '';
	const findings = await auditFeeds( profile.feeds, pages, {
		sitemap,
		llms,
		// A utility/partner link in the chrome is navigation, not a feed read —
		// its origin is exempt from the upstream leak check.
		allowedLinkOrigins: ( profile.design?.chrome?.utilityLinks ?? [] )
			.map( ( link ) => {
				try {
					return new URL( link?.href ).origin;
				} catch {
					return '';
				}
			} )
			.filter( Boolean ),
		...( serveBase
			? {
					routeStatus: async ( name ) => {
						try {
							const response = await fetch( `${ serveBase }/api/feed/${ name }` );
							return response.status;
						} catch {
							return 0;
						}
					},
					cacheControl: async ( name ) => {
						try {
							const response = await fetch( `${ serveBase }/api/feed/${ name }` );
							return response.headers.get( 'cache-control' );
						} catch {
							return null;
						}
					},
			  }
			: {} ),
	} );
	const failures = findings.filter( ( finding ) => finding.severity === 'fail' );
	const warnings = findings.filter( ( finding ) => finding.severity === 'warn' );
	if ( findings.length === 0 ) {
		console.log( '\u2713 Feeds: declared, non-leaking, allowlisted.' );
	}
	for ( const finding of failures ) {
		console.warn( `\u2717 Feeds [${ finding.code }]: ${ finding.message }` );
	}
	for ( const finding of warnings ) {
		console.log( `\u26a0 Feeds [${ finding.code }]: ${ finding.message }` );
	}
	if ( failures.length > 0 ) {
		process.exitCode = 1;
	}
	return {
		status: failures.length > 0 ? 'fail' : warnings.length > 0 ? 'warn' : 'pass',
		note: `${ failures.length } fail, ${ warnings.length } warn`,
	};
}

/** The Proposal 130 gate — consent ordering, verification, ownership, CSP. */
function runTrackingVerify( profile, html, options, headers ) {
	if ( ! profile.tracking ) {
		console.log( '\u2713 Tracking: the profile has no tracking block — nothing to verify.' );
		return { status: 'na', note: 'no tracking block on the profile' };
	}
	const findings = auditTracking( profile.tracking, html, {
		headers,
		hasDistFile: ( filePath ) => {
			const relative = String( filePath ).replace( /^\//, '' );
			return (
				existsSync( join( options.target, 'dist', relative ) ) ||
				existsSync( join( options.target, 'dist', 'client', relative ) )
			);
		},
	} );
	const failures = findings.filter( ( finding ) => finding.severity === 'fail' );
	const warnings = findings.filter( ( finding ) => finding.severity === 'warn' );
	if ( findings.length === 0 ) {
		console.log( '\u2713 Tracking: consent ordering, verification and event ownership all hold.' );
	}
	for ( const finding of failures ) {
		console.warn( `\u2717 Tracking [${ finding.code }]: ${ finding.message }` );
	}
	for ( const finding of warnings ) {
		console.log( `\u26a0 Tracking [${ finding.code }]: ${ finding.message }` );
	}
	if ( failures.length > 0 || ( options.strictTracking === true && warnings.length > 0 ) ) {
		process.exitCode = 1;
	}
	return {
		status: failures.length > 0 ? 'fail' : warnings.length > 0 ? 'warn' : 'pass',
		note: `${ failures.length } fail, ${ warnings.length } warn`,
	};
}

/** Concatenate the built CSS bundle under dist/ (bounded — parity only needs
 * the token layer + type/scale signals, never the full bundle). */
async function collectDistCss( target ) {
	const chunks = [];
	async function walk( dir ) {
		for ( const entry of await readdir( dir, { withFileTypes: true } ) ) {
			if ( entry.isDirectory() ) {
				// `media` holds the LOCALIZED source assets (Proposal 139) — an
				// imported theme sheet, not the rebuild's own styling, so folding
				// it into the parity sample would score the source against itself.
				if ( entry.name === 'node_modules' || entry.name === 'pagefind' || entry.name === 'media' ) {
					continue;
				}
				await walk( join( dir, entry.name ) );
				continue;
			}
			if ( entry.name.endsWith( '.css' ) ) {
				chunks.push( ( await readFile( join( dir, entry.name ), 'utf8' ) ).slice( 0, 1024 * 1024 ) );
			}
		}
	}
	await walk( join( target, 'dist' ) );
	return chunks.join( '\n' ).slice( 0, 4 * 1024 * 1024 );
}

/**
 * Every built HTML page, dist-relative. Static output lives under `dist/`,
 * server output under `dist/client/`; the deeper root wins so a server build is
 * never scanned twice. The a11y gate is the only consumer that needs the whole
 * set — the band gates deliberately read the front page alone.
 */
async function collectDistPages( target ) {
	const clientRoot = join( target, 'dist', 'client' );
	const root = existsSync( clientRoot ) ? clientRoot : join( target, 'dist' );
	const pages = [];
	async function walk( dir ) {
		let entries;
		try {
			entries = await readdir( dir, { withFileTypes: true } );
		} catch {
			return;
		}
		for ( const entry of entries ) {
			if ( entry.isDirectory() ) {
				// Pagefind writes its index as HTML-ish fragments under `pagefind/`;
				// those are not pages and would fail every landmark rule.
				if ( entry.name === 'node_modules' || entry.name === 'pagefind' || entry.name === '_astro' ) {
					continue;
				}
				await walk( join( dir, entry.name ) );
				continue;
			}
			if ( ! /\.html?$/i.test( entry.name ) ) {
				continue;
			}
			const absolute = join( dir, entry.name );
			pages.push( {
				path: absolute.slice( root.length ).replace( /\\/g, '/' ),
				html: await readFile( absolute, 'utf8' ),
			} );
		}
	}
	await walk( root );
	return pages.sort( ( a, b ) => a.path.localeCompare( b.path ) );
}

/**
 * The RENDERED pages for the a11y gate: `--a11y-url` plus whatever
 * `--a11y-sitemap` yields.
 *
 * A managed site is `output: 'server'`, so its routes are not on disk to scan.
 * `--a11y-sitemap` accepts a local path or an http(s) URL; a sitemap INDEX is
 * NOT recursed — pass each child sitemap — and the crawl is capped, skips
 * query-string URLs and refuses authenticated or destructive paths, which is
 * how pa11y-ci-style sweeps stay bounded and safe.
 */
async function collectA11yUrlPages( options ) {
	const urls = Array.isArray( options.a11yUrl ) ? [ ...options.a11yUrl ] : [];
	const failures = [];
	const timeoutMs = Number( options.a11yTimeout ?? 15000 );
	const source = options.a11ySitemap;

	if ( source ) {
		try {
			const remote = /^https?:\/\//i.test( String( source ) );
			const xml = remote
				? await ( async () => {
						const safe = assertSafeHttpUrl( String( source ), { allowLoopback: options.a11yAllowPrivate === true } );
						const response = await fetch( safe.toString(), {
							headers: { accept: 'application/xml,text/xml,*/*' },
							signal: AbortSignal.timeout( timeoutMs ),
						} );
						if ( ! response.ok ) {
							throw new Error( `HTTP ${ response.status }` );
						}
						return response.text();
				  } )()
				: await readFile( String( source ), 'utf8' );
			urls.push(
				...parseSitemapUrls( xml, {
					origin: remote ? String( source ) : undefined,
					limit: Number( options.a11yUrlLimit ?? 50 ),
					crawlableOnly: true,
				} )
			);
		} catch ( error ) {
			failures.push( { url: String( source ), reason: `sitemap unreadable — ${ error?.message ?? error }` } );
		}
	}

	if ( urls.length === 0 ) {
		return { pages: [], failures };
	}

	const fetched = await fetchAuditPages( urls, {
		allowLoopback: options.a11yAllowPrivate === true,
		timeoutMs,
		concurrency: Number( options.a11yConcurrency ?? 4 ),
	} );
	return { pages: fetched.pages, failures: [ ...failures, ...fetched.failures ] };
}

/**
 * Proposal 139 — the localizer's URL -> local-path map, when the build left
 * one. Absent (mirror/proxy mode, or localization disabled) means band flow
 * compares the raw URLs exactly as before.
 */
async function readLocalizedMedia( target ) {
	const raw = await readFile( join( target, '.forge-cache', 'media-localize.json' ), 'utf8' ).catch( () => null );
	if ( ! raw ) {
		return undefined;
	}
	try {
		const report = JSON.parse( raw );
		const entries = Array.isArray( report.localized ) ? report.localized : [];
		const pairs = entries
			.filter( ( entry ) => entry && typeof entry.url === 'string' && typeof entry.file === 'string' )
			.map( ( entry ) => [ entry.url, entry.file ] );
		return pairs.length > 0 ? new Map( pairs ) : undefined;
	} catch {
		return undefined;
	}
}

/**
 * Proposal 140 — the media budget gate.
 *
 * The localizer's report is the source of truth: every file the pass shipped,
 * its bytes, and which raster images re-encoding improved. A JPEG or PNG still
 * shipping means either the source could not be improved or the image pass
 * never ran — both worth surfacing, neither worth blocking a deploy over (a
 * source image that does not shrink is a legitimate outcome), so this warns by
 * default and fails under `--strict-media`.
 *
 * @param {string} target The forged project root.
 * @returns {Promise<{status: string, note: string, legacy?: Array}>} The verdict.
 */
async function runMediaBudgetVerify( target ) {
	const raw = await readFile( join( target, '.forge-cache', 'media-localize.json' ), 'utf8' ).catch( () => null );
	if ( ! raw ) {
		return { status: 'skip', note: 'no localization report (media not localized)' };
	}
	let report;
	try {
		report = JSON.parse( raw );
	} catch {
		return { status: 'skip', note: 'unreadable localization report' };
	}
	const entries = Array.isArray( report.localized ) ? report.localized : [];
	if ( entries.length === 0 ) {
		return { status: 'skip', note: `mode ${ report.mode ?? 'unknown' } localized nothing` };
	}
	const isImage = /\.(?:avif|webp|svg|ico|gif|jpe?g|png)$/i;
	const isLegacy = /\.(?:jpe?g|png)$/i;
	const images = entries.filter( ( entry ) => isImage.test( String( entry.file ?? '' ) ) );
	const legacy = images.filter( ( entry ) => isLegacy.test( String( entry.file ?? '' ) ) );
	// A SOCIAL image (og:image / twitter:image) keeps its original format by
	// design — some card scrapers do not read WebP — so it is not an
	// un-optimized leftover. The localizer marks those entries.
	const social = legacy.filter( ( entry ) => entry.social === true );
	const leftover = legacy.filter( ( entry ) => entry.social !== true );
	// Documents (Proposal 139 §documents) land in the same list; they are never
	// re-encoded, so they are reported by weight only — a 50 MB catalogue is a
	// deploy-size fact, not a failure.
	const isDocument = /\.(?:pdf|docx?|xlsx?|pptx?|od[ts]p?|csv|txt|rtf|epub|ics|zip)$/i;
	const documents = entries.filter( ( entry ) => isDocument.test( String( entry.file ?? '' ) ) );
	const documentBytes = documents.reduce( ( total, entry ) => total + ( Number( entry.bytes ) || 0 ), 0 );
	const bytes = images.reduce( ( total, entry ) => total + ( Number( entry.bytes ) || 0 ), 0 );
	const saved = Array.isArray( report.optimized )
		? report.optimized.reduce( ( total, entry ) => total + ( ( Number( entry.bytes ) || 0 ) - ( Number( entry.optimizedBytes ) || 0 ) ), 0 )
		: 0;
	const note =
		`${ images.length } image(s), ${ Math.round( bytes / 1024 ) } KB shipped` +
		( documents.length > 0 ? ` + ${ documents.length } document(s), ${ Math.round( documentBytes / 1024 ) } KB` : '' ) +
		( saved > 0 ? `, ${ Math.round( saved / 1024 ) } KB saved by re-encoding` : '' );
	if ( leftover.length === 0 ) {
		return {
			status: 'pass',
			note:
				note +
				( social.length > 0 ? `; ${ social.length } social image(s) kept in their original format` : '' ),
		};
	}
	return { status: 'warn', note: `${ note }; ${ leftover.length } JPEG/PNG still shipped`, legacy: leftover };
}

/**
 * Did an icon font the page still uses lose its last face?
 *
 * The localizer now records every pruned family and whether a built glyph
 * class references it (`media-localize.json` → `droppedFontFamilies`). That is
 * the browser-free half of the font gate: it runs in `verify --minimal`, where
 * the existing gates used to pass while every icon was a blank box
 * (virtuallyjamaica, 2026-11-15).
 *
 * Warn by default; `--strict-fonts` makes it blocking.
 *
 * @param {string} target The forged project root.
 * @returns {Promise<{status: string, note: string, dropped?: Array}>} The verdict.
 */
async function runFontCoverageVerify( target ) {
	const raw = await readFile( join( target, '.forge-cache', 'media-localize.json' ), 'utf8' ).catch( () => null );
	if ( ! raw ) {
		return { status: 'skip', note: 'no localization report (media not localized)' };
	}
	let report;
	try {
		report = JSON.parse( raw );
	} catch {
		return { status: 'skip', note: 'unreadable localization report' };
	}
	const dropped = usedDroppedFamilies( report );
	if ( dropped.length === 0 ) {
		return { status: 'pass', note: 'no used font family lost its last face' };
	}
	const names = dropped.map( ( entry ) => `"${ entry.family }"` ).join( ', ' );
	return {
		status: 'warn',
		note: `${ dropped.length } used font family/families lost every face: ${ names }`,
		dropped,
	};
}

const GATE_ORDER = [
	'design language',
	'token block',
	'band flow',
	'nav anchors',
	'built ids',
	'route keys',
	'forms',
	'fact consumption',
	'chrome facts',
	'font coverage',
	'media budget',
	'retired cms',
	'property coverage',
	'inert declarations',
	'font render',
	'deployed build',
	'text parity',
	'colour system',
	'mobile menu',
	'tracking',
	'SEO head',
	'box ambiguity',
	'box geometry',
	'interaction states',
	'pixel parity',
	'pixel regression',
	'visual parity',
	'parity contract',
];

const GATE_MARK = { pass: '\u2713', warn: '\u26a0', fail: '\u2717', skip: '\u2013', na: '\u00b7', advisory: '\u2139' };

/** Parse a comma list of colour schemes; unknown values are dropped. */
function parseColorModes( value, fallback = [ 'light', 'dark' ] ) {
	const list = String( value ?? '' )
		.split( ',' )
		.map( ( entry ) => entry.trim().toLowerCase() )
		.filter( ( mode ) => mode === 'light' || mode === 'dark' );
	return list.length > 0 ? list : fallback;
}

/**
 * The parity scorecard: every gate type that ran, its verdict, and the
 * pass rate. 100% means every gate was APPLIED and PASSED — a skipped gate
 * (no baseline) counts against it, which is what makes the number honest.
 */
function printGateScorecard( gates ) {
	if ( gates.length === 0 ) {
		return;
	}
	const ordered = [ ...gates ].sort(
		( a, b ) => ( GATE_ORDER.indexOf( a.name ) + 1 || 99 ) - ( GATE_ORDER.indexOf( b.name ) + 1 || 99 )
	);
	const counts = { pass: 0, warn: 0, fail: 0, skip: 0, na: 0, advisory: 0 };
	console.log( '\nParity scorecard' );
	for ( const gate of ordered ) {
		counts[ gate.status ] = ( counts[ gate.status ] ?? 0 ) + 1;
		const policy = gate.policy ? ` \u00b7 ${ gate.policy }` : '';
		console.log(
			`  ${ GATE_MARK[ gate.status ] ?? '?' } ${ gate.name }${ gate.note ? ` \u2014 ${ gate.note }` : '' }${ policy }`
		);
	}
	const total = gates.length;
	// `na` = structurally inapplicable (no bands to measure, no tracking block).
	// `skip` = applicable but not applied (no baseline) — it counts against 100%,
	// which is what keeps the percentage honest. `advisory` = measured AND
	// reported, downgraded by the site profile: excluded from the pass rate
	// precisely because the downgrade is printed on its own line, so the number
	// and the policy can never disagree in silence.
	const applicable = total - counts.na - counts.advisory;
	const percent = applicable <= 0 ? 100 : Math.round( ( counts.pass / applicable ) * 100 );
	const tail = [
		counts.warn > 0 ? `${ counts.warn } warn` : '',
		counts.fail > 0 ? `${ counts.fail } fail` : '',
		counts.skip > 0 ? `${ counts.skip } skipped` : '',
		counts.advisory > 0 ? `${ counts.advisory } advisory` : '',
		counts.na > 0 ? `${ counts.na } n/a` : '',
	]
		.filter( Boolean )
		.join( ', ' );
	console.log( `  ${ counts.pass }/${ applicable } applicable gates passed (${ percent }%)${ tail ? ` \u2014 ${ tail }` : '' }` );
	if ( percent === 100 && counts.advisory === 0 ) {
		console.log( '  \u2713 Every gate applied and passed.' );
	} else if ( percent === 100 ) {
		console.log( '  \u2713 Every applicable gate applied and passed \u2014 the advisory gate(s) above are measured, not enforced.' );
	} else {
		console.log( '  \u2192 100% needs every gate APPLIED (baselines recorded) and PASSING.' );
	}
}

/**
 * The browser-backed gates (geometry, colours, pixel) need Playwright AND its
 * downloaded Chromium build. A runner that installed the dependency but never
 * fetched the browser must not abort the whole verify run: the gate degrades to
 * `skip`, which still counts against 100% — the scorecard stays honest without
 * a missing binary killing a deploy. Probed once per process.
 */
let browserProbe;
async function browserAvailable() {
	if ( browserProbe === undefined ) {
		try {
			const { chromium } = await import( 'playwright' );
			const executable = chromium.executablePath();
			browserProbe = Boolean( executable ) && existsSync( executable );
		} catch {
			browserProbe = false;
		}
	}
	return browserProbe;
}

/** Any recorded screenshot to diff against (a baseline or a source capture). */
async function hasPixelArtifacts( dir ) {
	const files = await readdir( dir ).catch( () => [] );
	return files.some( ( file ) => /^(?:baseline|source)-.+\.png$/.test( file ) );
}

/**
 * Is the LIVE site the build that was just published?
 *
 * Reads the local artifact's `<meta name="forge-build">` and asks the public
 * URL for the same marker with a cache-buster. The comparison is pure
 * (`compareBuildIdentity`); this function only does I/O. A stale release, a
 * page that predates the marker, or an unstamped local build are distinct
 * verdicts — none of them is a silent pass.
 *
 * Never throws: a network failure is a `warn` (the caller decides whether
 * `--strict` makes it fatal).
 */
async function checkDeployedBuild( { target, url, expected, indexHtml, attempts = 1, delayMs = 0 } ) {
	const html = indexHtml ?? ( await readBuiltHtml( target ) );
	if ( ! html ) {
		return { status: 'warn', note: `no built index.html under ${ target }/dist — build first` };
	}
	const localMarker = parseBuildMarker( html );
	const wanted = expected || localMarker || process.env.FORGE_BUILD_ID || '';
	let probe;
	try {
		probe = new URL( url );
	} catch {
		return { status: 'warn', note: `invalid deployed URL: ${ url }` };
	}
	let verdict;
	for ( let attempt = 1; attempt <= Math.max( 1, attempts ); attempt++ ) {
		const attemptUrl = new URL( probe.href );
		// A cache-buster keeps a CDN from replaying the page this check exists to
		// detect. The marker is in the HTML, so no special headers are needed.
		attemptUrl.searchParams.set( 'forge-build-check', String( Date.now() ) );
		let liveHtml;
		try {
			const response = await fetch( attemptUrl, {
				redirect: 'follow',
				signal: AbortSignal.timeout( 20_000 ),
				headers: { accept: 'text/html', 'cache-control': 'no-cache' },
			} );
			if ( ! response.ok ) {
				verdict = { status: 'warn', note: `${ probe.origin } returned HTTP ${ response.status }`, expected: wanted };
			} else {
				liveHtml = await response.text();
				verdict = compareBuildIdentity( wanted, parseBuildMarker( liveHtml ) );
			}
		} catch ( error ) {
			verdict = {
				status: 'warn',
				note: `could not fetch ${ probe.origin } (${ error instanceof Error ? error.message : error })`,
				expected: wanted,
			};
		}
		if ( verdict.status === 'pass' || attempt >= attempts ) {
			return verdict;
		}
		// Velocity auto-deploy is asynchronous: a first read right after the push
		// can legitimately see the previous release. Poll before calling it stale.
		if ( delayMs > 0 ) {
			await sleep( delayMs );
		}
	}
	return verdict;
}

/**
 * Does a SOURCE seam exist? That is the parity gate's reference — as opposed to
 * a build regression baseline, which cannot prove fidelity (see gate-policy.ts).
 * `pixel parity` resolves `auto` off this answer.
 */
async function hasSourceSeam( dir ) {
	const files = await readdir( dir ).catch( () => [] );
	return files.some( ( file ) => /^source-.+\.png$/.test( file ) );
}

/**
 * `forge forms check` — the LIVE half of the enquiry contract.
 *
 * `verify --forms` can prove the build renders a form with a field, at the right
 * endpoint, with a carrier that can resolve. It cannot prove the endpoint ACCEPTS
 * it. On 2026-11-24 every forged Elementor form answered HTTP 200 with
 * `{"ok":false}` and recorded nothing, and every unit test missed it because they
 * all drive the dispatch-seam filters. This is the check that closes that gap.
 *
 * Read-only by default. `--send` posts one clearly-labelled probe, because the
 * dispatch question only has a live answer — and a real submission with real mail
 * is a decision, never a default.
 */
async function runFormsCheck( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const endpoint = profileFormsEndpoint( profile );
	if ( ! endpoint ) {
		fail(
			`The profile declares no \`forms\` block, so there is nothing to check. Add \`"forms": { "delivery": "bridge" }\` and re-scaffold (Proposal 163 ��6).`
		);
	}
	if ( ! existsSync( options.target ) ) {
		fail( `No build at ${ options.target } — run \`npm run build\` in the project first (or pass --target).` );
	}

	const origin = String( options.origin ?? profile?.deploy?.publicOrigin ?? profile.url ?? '' )
		.trim()
		.replace( /\/+$/, '' );
	if ( ! /^https?:\/\//i.test( origin ) ) {
		fail( `Cannot resolve the submitting origin (got "${ origin }") — pass --origin https://your.static.host` );
	}

	// `builtHtmlFiles` returns paths under `<target>/dist`; resolve the target so
	// a relative `--target .` still produces a matching prefix. Labels are then
	// build-root relative (`index.html` = the front page), which is also what the
	// probe records as its page.
	const buildRoot = `${ resolve( options.target ).replace( /\\/g, '/' ) }/dist/`;
	const built = builtHtmlFiles( options.target ).map( ( file ) => ( {
		file: resolve( file ).replace( /\\/g, '/' ).replace( buildRoot, '' ),
		html: readFileSync( file, 'utf8' ),
	} ) );
	const report = auditFormBands( built, { endpoint } );
	// Probe the FRONT PAGE's form first: it is the site's main enquiry path, and
	// `builtHtmlFiles` walks directories alphabetically (so `contact-us/` would
	// otherwise win). Everything else follows in document order.
	const surfaceRank = ( file ) => ( file === 'index.html' ? 0 : 1 );
	const submits = report.bands
		.flatMap( ( band ) =>
			band.forms.filter( ( form ) => form.method !== 'get' && form.fields.length > 0 ).map( ( form ) => ( { band, form } ) )
		)
		.sort( ( a, b ) => surfaceRank( a.band.file ) - surfaceRank( b.band.file ) );

	const health = await fetchFormsHealth( endpoint );
	const result = {
		endpoint,
		origin,
		surfaces: report.bands.length,
		submitForms: submits.length,
		contract: { status: report.status, note: report.note, problems: describeFormProblems( report ) },
		health,
		probe: null,
	};
	let blocking = report.status === 'fail' || health.formsEnabled === false || ! health.formsConfigured;

	if ( options.send ) {
		const first = submits[ 0 ];
		if ( ! first ) {
			result.probe = { status: 0, ok: false, message: 'no submit form in the build to probe' };
			blocking = true;
		} else {
			const carriers = first.form.carriers;
			const page = `${ origin }/${ first.band.file.replace( /index\.html$/i, '' ) }`;
			result.probe = await sendFormProbe( {
				endpoint,
				origin,
				form: carriers.form ?? '',
				postId: carriers.post_id ? Number( carriers.post_id ) : undefined,
				fields: first.form.fields,
				page,
			} );
			result.probe.surface = `${ first.band.file } ${ first.band.sectionId || '(no id)' }`;
			blocking = blocking || ! result.probe.ok;
		}
	}

	if ( options.json ) {
		console.log( JSON.stringify( result, null, 2 ) );
	} else {
		console.log( `Forms endpoint: ${ endpoint }` );
		console.log( `  origin  : ${ origin }` );
		console.log( `  surfaces: ${ result.surfaces } (${ result.submitForms } submit form(s))` );

		if ( report.problems.length > 0 ) {
			for ( const line of result.contract.problems ) {
				console.warn( `  \u2717 ${ line }` );
			}
		} else {
			console.log( `  \u2713 ${ report.note || 'contract intact' }` );
		}

		for ( const line of describeHealth( health ) ) {
			const bad = /DISABLED|no static origin|empty|unreachable/.test( line );
			console.log( `  ${ bad ? '\u2717' : '\u2713' } health: ${ line }` );
		}

		if ( options.send ) {
			const probe = result.probe;
			if ( probe?.ok ) {
				console.log( `  \u2713 probe: ${ probe.message || 'accepted' } (${ probe.surface })` );
			} else {
				const detail = probe?.code ? `${ probe.code }: ${ probe.message }` : probe?.message ?? 'no reply';
				console.warn( `  \u2717 probe: ${ detail }${ probe?.transportError ? ` (${ probe.transportError })` : '' }` );
			}
		} else {
			console.log( '  \u00b7 probe: skipped (pass --send to submit one labelled probe)' );
		}
	}

	if ( blocking ) {
		process.exitCode = 1;
	}
}

async function runVerify( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	assertProfile( profile );
	// A gated source measured WITHOUT credentials yields the holding page, and
	// the mismatch is invisible: the build is compared against a coming-soon
	// screen and every gate reports drift that is not drift. The analyze run
	// records what it measured (`gateProbe`); when this run has no credentials
	// for the same gate, say so before the scorecard rather than after it.
	if (
		profile.gateProbe &&
		profile.gateProbe.state !== 'open' &&
		! process.env.WP_GATE_USERNAME &&
		profile.gate?.mode !== 'off'
	) {
		console.warn(
			`⚠ The profile records this source as ${ profile.gateProbe.state }${ profile.gateProbe.fingerprint ? ` (${ profile.gateProbe.fingerprint })` : '' } and no gate credential is set.\n` +
				'  Any measurement below may be reading the holding page, not the site. Set WP_GATE_USERNAME/WP_GATE_PASSWORD.'
		);
	}
	// Every applicable gate runs by default: putting a site through the forge
	// should produce the complete scorecard without a human remembering six
	// flags. `--minimal` keeps only the deterministic, browser-free gates (the
	// CI blocking step uses it); `--all` survives as an explicit alias so
	// existing scripts keep working, and it outranks --minimal. --visual stays
	// opt-in: it needs credentials and is advisory.
	if ( options.all || ! options.minimal ) {
		options.tracking = true;
		options.seo = true;
		options.feeds = true;
		options.text = true;
		options.colors = true;
		options.geometry = true;
		options.interactions = true;
		options.pixel = true;
		options.fonts = true;
	}
	const gates = [];
	// `policy` is the human provenance of a DOWNGRADE (e.g. `advisory (default ·
	// auto · no source seam)`), printed on the gate's own scorecard line so an
	// advisory gate can never look like a pass.
	const record = ( name, status, note = '', policy = '' ) => {
		gates.push( { name, status, note, policy } );
	};
	if ( ! profile.design ) {
		// A design-less profile is a legitimate shape: the Places preset forges a
		// NEW site, not a rebuild of a measured source, so there is no source
		// design language to compare against. The CI blocking step runs
		// `verify --minimal`, which is documented to include the browser-free
		// SEO and tracking gates; failing here instead aborted the whole fleet
		// run on the first design-less profile (2026-12-03).
		options.seo = true;
		options.tracking = true;
		console.warn(
			'\u26a0 The profile has no design block \u2014 the language, token, band and geometry gates cannot run; running the browser-free SEO and tracking gates only. If this site should be rebuilt from a measured source, run `node scripts/forge.mjs analyze <url> --design --write <profile>`.'
		);
		const seo = await runSeoVerify( profile, options );
		record( 'SEO head', seo.status, seo.note );
		const html = await readBuiltHtml( options.target );
		if ( ! html ) {
			fail( `Cannot read the built HTML under ${ options.target }/dist — run \`npm run build\` in the project first.` );
		}
		const tracking = runTrackingVerify( profile, html, options, await readBuiltHeaders( options.target ) );
		record( 'tracking', tracking.status, tracking.note );
		printGateScorecard( gates );
		return;
	}
	let css;
	try {
		css = await collectDistCss( options.target );
	} catch ( error ) {
		fail(
			`Cannot read the built CSS under ${ options.target }/dist — run \`npm run build\` in the project first (${ error instanceof Error ? error.message : error }).`
		);
	}
	// Re-extract the BUILT site's design language with the same analyzer and
	// score it against the source design — language parity, never pixel parity.
	const built = analyzeBuiltCss( css, String( profile.url ) );
	const report = scoreParity( profile.design, built, Number( options.threshold ?? 0.6 ) );
	console.log(
		`\u2713 Language parity: ${ ( report.score * 100 ).toFixed( 0 ) }% (threshold ${ report.threshold }) — ${ report.pass ? 'PASS' : 'FAIL' }`
	);
	console.log( `  role distance: ${ report.metrics.roleDistance.toFixed( 2 ) } (0 = identical roles)` );
	console.log( `  family overlap: ${ ( report.metrics.familyOverlap * 100 ).toFixed( 0 ) }%` );
	console.log( `  scale overlap: ${ ( report.metrics.scaleOverlap * 100 ).toFixed( 0 ) }%` );
	console.log( `  spacing overlap: ${ ( report.metrics.spacingOverlap * 100 ).toFixed( 0 ) }%` );
	console.log( `  concept match: ${ report.metrics.conceptMatch === 1 ? 'yes' : 'no' }` );
	record(
		'design language',
		report.pass ? 'pass' : 'fail',
		`${ ( report.score * 100 ).toFixed( 0 ) }% (threshold ${ report.threshold })`
	);
	if ( options.baselines ) {
		// The baseline step is opt-in and browser-backed (114 §3.6): the
		// deterministic parity gate above runs without any browser.
		console.log(
			'\u26a0 Screenshot baselines need Playwright — install it in the forge (npm i -D playwright) to enable --baselines; the parity gate above already ran.'
		);
	}
	process.exitCode = report.pass ? 0 : 1;
	// Token block (114 §3.3 — the "buttons turned green" gate): the generated
	// project's global.css must carry the tokens scaffold would write for THIS
	// profile. When it does not, the site still builds — with the template
	// defaults (green accent, template CTA pad/radius) instead of the site's.
	const tokenSource = await readFile(
		join( options.target, 'src', 'styles', 'global.css' ),
		'utf8'
	).catch( () => null );
	if ( tokenSource === null ) {
		console.warn(
			`\u2717 Token block: cannot read ${ options.target }/src/styles/global.css.`
		);
		process.exitCode = 1;
		record( 'token block', 'fail', 'global.css unreadable' );
	} else {
		const audit = auditTokenBlock( tokenSource, mergeTokens( profile.design, profile.tokens, profile.colors, accentFamilyOf( profile ) ) );
		if ( ! audit.markers ) {
			console.warn(
				'\u2717 Token block: global.css has no FORGE:tokens span — the tokens were never applied (re-scaffold, or run tokens_apply).'
			);
			process.exitCode = 1;
			record( 'token block', 'fail', 'no FORGE:tokens span' );
		} else if ( audit.drifted.length === 0 ) {
			console.log( '\u2713 Token block: the project carries this profile\u2019s tokens.' );
			record( 'token block', 'pass', 'all tokens match the profile' );
		} else {
			for ( const drift of audit.drifted ) {
				console.warn(
					`\u2717 Token block: --forge-${ drift.name } is ${ drift.actual ?? 'missing' }, expected ${ drift.expected }.`
				);
			}
			process.exitCode = 1;
			record( 'token block', 'fail', `${ audit.drifted.length } token(s) drifted` );
		}
	}
	// 124 §7 — the band-flow gate: every source band with visual facts must
	// render in the built page carrying the baked background. A dropped
	// band is exactly the failure the source's continuous band flow depends
	// on (jayainc's gray bridge + flush contact band, pre-124 §5).
	const indexHtml = await readBuiltHtml( options.target );
	// Deployed identity (2026-11-15): every other gate judges the BUILD. This
	// one asks the public origin which build it is actually serving. A stale
	// release is a warning by default and a failure under --strict-deployed.
	if ( options.deployed ) {
		const deployed = await checkDeployedBuild( {
			target: options.target,
			url: options.deployed,
			expected: options.expectBuild,
			indexHtml,
		} );
		if ( deployed.status === 'pass' ) {
			console.log( `\u2713 Deployed build: ${ deployed.note }.` );
		} else {
			console.warn( `\u26a0 Deployed build: ${ deployed.note }.` );
			if ( deployed.status !== 'skip' && options.strictDeployed ) {
				process.exitCode = 1;
			}
		}
		record(
			'deployed build',
			deployed.status === 'pass' ? 'pass' : deployed.status === 'skip' ? 'skip' : options.strictDeployed ? 'fail' : 'warn',
			deployed.note
		);
	}
	// The bands a build can render: Elementor sections when present, else the
	// promoted outline (WPBakery/Divi/Bricks…). Band flow must check the same
	// set the renderer themes, or an outline-only site passes vacuously.
	const bands = renderableBands( profile.design );
	const positional =
		profile.design?.bandSource === 'outline' || ( profile.design?.sections?.length ?? 0 ) === 0;
	// A hand-designed front page has no measured outline to match: the forge
	// replaces the very bands the gate would compare against, so every band past
	// the hero reads as dropped and a correct build fails (eca.directory,
	// 2026-11-29). The profile opts out explicitly rather than faking an outline.
	const bandParity = profile.design?.bandParity !== false;
	if ( indexHtml && bandParity ) {
		const localizedMedia = await readLocalizedMedia( options.target );
		const flow = verifyBandFlow( bands, indexHtml, localizedMedia );
		if ( flow.dropped.length === 0 && flow.mismatched.length === 0 ) {
			console.log( '\u2713 Band flow: every source band renders with its baked background.' );
			record( 'band flow', 'pass', `${ bands.length } band(s)${ positional ? ' (positional)' : '' }` );
		} else {
			for ( const id of flow.dropped ) {
				console.warn( `\u2717 Band flow: source band ${ id } is missing from the built page (dropped or unclassified).` );
			}
			for ( const mismatch of flow.mismatched ) {
				console.warn( `\u2717 Band flow: band ${ mismatch.id } renders ${ mismatch.actual ?? 'nothing' }, expected ${ mismatch.expected }.` );
			}
			process.exitCode = positional ? process.exitCode : 1;
			record(
				'band flow',
				positional ? 'warn' : 'fail',
				`${ flow.dropped.length } dropped, ${ flow.mismatched.length } mismatched${ positional ? ' (positional outline)' : '' }`
			);
		}
		for ( const seam of flow.seams ) {
			console.log(
				`  source hard cut: ${ seam.fromId ?? '?' } ${ seam.fromEdge ?? '' } → ${ seam.toId ?? '?' } ${ seam.toEdge ?? '' } (ΔE ${ seam.distance })`
			);
		}
		// The per-band audit (band-audit.ts): presence, surface, content, facts,
		// and — when the baselines exist — text and geometry for EVERY band. The
		// page-level gates can pass while a single band ships empty, mis-painted
		// or with its facts unrendered; judging a band at a time is the
		// section-scoped guidance the visual-regression tooling converged on.
		if ( options.bands !== false ) {
			const audit = auditBands( {
				sections: bands,
				builtHtml: indexHtml,
				positional,
				localizedMedia,
				text: profile.text,
				geometry: profile.geometry,
			} );
			const reportPath = options.bandsJson ?? join( options.target, 'verify-artifacts', 'bands.json' );
			try {
				await mkdir( join( options.target, 'verify-artifacts' ), { recursive: true } );
				await writeFile( reportPath, `${ JSON.stringify( audit, null, 2 ) }\n`, 'utf8' );
			} catch ( error ) {
				console.warn( `\u26a0 Bands: could not write ${ reportPath } (${ error?.message ?? error }).` );
			}
			console.log( formatBandReport( audit ) );
			if ( audit.summary.fail === 0 ) {
				console.log( `\u2713 Bands: ${ audit.bands.length }/${ audit.bands.length } band(s) passed the per-band audit.` );
				record( 'bands', 'pass', `${ audit.summary.pass } pass, ${ audit.summary.warn } warn, ${ audit.summary.skip } skip` );
			} else {
				const failing = audit.bands.filter( ( band ) => band.status === 'fail' );
				for ( const band of failing ) {
					console.warn( `\u2717 Band ${ band.index + 1 }${ band.anchor ? ` (#${ band.anchor })` : ` (${ band.id })` }: ${ band.notes[ 0 ] ?? 'failed' }` );
				}
				if ( options.bandsWarn !== true ) {
					process.exitCode = 1;
				}
				record( 'bands', options.bandsWarn === true ? 'warn' : 'fail', `${ audit.summary.fail } of ${ audit.bands.length } band(s) failed` );
			}
		}
	} else if ( indexHtml ) {
		console.log( '\u2026 Band parity: skipped (design.bandParity is false — the front page is hand-designed).' );
		record( 'band flow', 'skip', 'hand-designed front page' );
		record( 'bands', 'skip', 'hand-designed front page' );
	}
	// Class coverage (report-only): every class name the rebuilt bands carry that
	// no stylesheet rule reaches — the inert-class inventory. The sanitizer keeps
	// the source's classes and the builder's sheet never ships, so this list is
	// where "why does this band look unstyled" is answered from data instead of
	// from a screenshot. A class is not REQUIRED to be styled, hence warn unless
	// `--strict-classes` asks for a gate.
	if ( options.classes !== false && indexHtml ) {
		const report = auditClassCoverage( indexHtml, await collectDistCss( options.target ) );
		const reportPath = options.classesJson ?? join( options.target, 'verify-artifacts', 'class-coverage.json' );
		try {
			await mkdir( join( options.target, 'verify-artifacts' ), { recursive: true } );
			await writeFile( reportPath, `${ JSON.stringify( report, null, 2 ) }\n`, 'utf8' );
		} catch ( error ) {
			console.warn( `\u26a0 Class coverage: could not write ${ reportPath } (${ error?.message ?? error }).` );
		}
		if ( report.unresolved.length === 0 ) {
			console.log( `\u2713 Class coverage: all ${ report.used } class name(s) in the rebuilt bands match a rule.` );
			record( 'class coverage', 'pass', `${ report.used } class name(s)` );
		} else {
			const limit = Number( options.classLimit ?? 15 );
			const ordered = report.unresolved.slice( 0, limit );
			for ( const entry of ordered ) {
				console.log(
					`  ${ entry.name } \u00d7${ entry.count }${ entry.bands.length > 0 ? ` (${ entry.bands.join( ', ' ) })` : '' }`
				);
			}
			if ( report.unresolved.length > limit ) {
				console.log( `  \u2026 ${ report.unresolved.length - limit } more; see ${ reportPath }` );
			}
			const mark = options.strictClasses === true ? '\u2717' : '\u26a0';
			console.warn(
				`${ mark } Class coverage: ${ report.unresolved.length } of ${ report.used } class name(s) match no stylesheet rule (${ report.resolved } resolved).`
			);
			if ( options.strictClasses === true ) {
				process.exitCode = 1;
			}
			record(
				'class coverage',
				options.strictClasses === true ? 'fail' : 'warn',
				`${ report.unresolved.length } inert of ${ report.used } class name(s)`
			);
		}
	}

	// One-pager nav (profile `shape`): every anchor the header links must land
	// somewhere. A source band the rebuild dropped — e.g. a section whose only
	// content was a contact form — leaves a dead nav link. Reported, never silent.
	if ( indexHtml && resolveSiteShape( profile ) === 'one-pager' ) {
		const anchors = siteNavAnchors( profile );
		const escape = ( value ) => value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		const dead = anchors.filter( ( anchor ) => ! new RegExp( `id="${ escape( anchor ) }"` ).test( indexHtml ) );
		if ( anchors.length > 0 && dead.length === 0 ) {
			console.log( `✓ Nav anchors: all ${ anchors.length } one-pager target(s) exist in the built page.` );
			record( 'nav anchors', 'pass', `${ anchors.length } target(s)` );
		}
		for ( const anchor of dead ) {
			console.warn( `⚠ Nav anchor: #${ anchor } has no matching element id in the built page.` );
		}
		if ( anchors.length > 0 && dead.length > 0 ) {
			record( 'nav anchors', 'warn', `dead: #${ dead.join( ', #' ) }` );
		}
	}
	// Id uniqueness. A builder's in-page anchor can live INSIDE the band
	// (`id="wifi"` on a half-column) and the wrapper emitted it a second time, so
	// `#wifi` resolved to the wrapper: links landed on the band instead of the
	// panel, and the colour gate then compared two different boxes and reported a
	// drift that did not exist (virtuallyjamaica, 2026-11-12). Duplicates are
	// invalid HTML everywhere; they BREAK the document where something links to
	// them, which is the case that must fail.
	if ( indexHtml ) {
		const duplicates = duplicateIds( indexHtml );
		const targets = inPageTargets( indexHtml );
		const broken = duplicates.filter( ( entry ) => targets.has( entry.id ) );
		const stray = duplicates.filter( ( entry ) => ! targets.has( entry.id ) );
		for ( const entry of broken ) {
			console.warn(
				`\u2717 Built ids: #${ entry.id } appears ${ entry.count }\u00d7 and is an in-page link target \u2014 the browser resolves every link to the FIRST one.`
			);
		}
		if ( stray.length > 0 ) {
			const named = stray.slice( 0, 6 ).map( ( entry ) => `#${ entry.id } \u00d7${ entry.count }` ).join( ', ' );
			console.warn( `\u26a0 Built ids: ${ stray.length } duplicated id(s) nothing links to: ${ named }` );
		}
		if ( duplicates.length === 0 ) {
			console.log( '\u2713 Built ids: every id in the page is unique.' );
			record( 'built ids', 'pass', 'all ids unique' );
		} else {
			if ( broken.length > 0 ) {
				process.exitCode = 1;
			}
			record(
				'built ids',
				broken.length > 0 ? 'fail' : 'warn',
				`${ duplicates.length } duplicate id(s), ${ broken.length } targeted`
			);
		}
	}
	// Page structure (a11y, 2026-11-30): the landmark, heading-order and
	// image-alt pass, over EVERY built page. It was a throwaway script in `tmp/`
	// for the eca.directory round, which meant the lesson never left that site and
	// any page not on the hand-written list was never checked. Browser-free, so it
	// belongs in `--minimal` — but ADVISORY by default: the fleet predates the
	// contract, and a warning that a reader can act on beats a release blocked by
		// a page nobody has had a chance to fix yet. `--strict-a11y` promotes it.
	if ( options.a11y !== false ) {
		const distPages = await collectDistPages( options.target );
		// A managed build keeps almost nothing on disk, so the operator can point
		// the same audit at RENDERED pages (`--a11y-url`, `--a11y-sitemap`). Those
		// win on a path collision: they are what a visitor actually receives.
		const rendered = await collectA11yUrlPages( options );
		const byPath = new Map( distPages.map( ( page ) => [ page.path, page ] ) );
		for ( const page of rendered.pages ) {
			byPath.set( page.path, page );
		}
		const pages = [ ...byPath.values() ].sort( ( a, b ) => a.path.localeCompare( b.path ) );
		// `output: 'server'` emits dist/server and prerenders only the handful of
		// routes the scaffold opted in (scaffold.ts §ssr). The pages below are
		// therefore a SHELL SET on a managed site, and a green line must say so —
		// unless the operator supplied the rendered URLs.
		const serverRendered =
			existsSync( join( options.target, 'dist', 'server' ) ) && rendered.pages.length === 0;
		if ( pages.length === 0 ) {
			record(
				'page structure',
				'skip',
				rendered.failures.length > 0
					? `${ rendered.failures.length } URL(s) could not be fetched`
					: 'no built HTML found'
			);
		} else {
			const audit = auditA11yPages( pages, {
				serverRendered,
				fromUrls: rendered.pages.length,
				failures: rendered.failures,
			} );
			const reportPath = options.a11yJson ?? join( options.target, 'verify-artifacts', 'a11y-pages.json' );
			try {
				await mkdir( join( options.target, 'verify-artifacts' ), { recursive: true } );
				await writeFile( reportPath, `${ JSON.stringify( audit, null, 2 ) }\n`, 'utf8' );
			} catch ( error ) {
				console.warn( `\u26a0 Page structure: could not write ${ reportPath } (${ error?.message ?? error }).` );
			}
			const limit = Number( options.a11yLimit ?? 12 );
			// An unreachable URL is an operational problem, not an accessibility
			// defect — report it, never fail the gate on it. A run that treats a 502
			// as a broken page teaches people to switch the gate off.
			if ( rendered.failures.length > 0 ) {
				console.warn( `\u26a0 Page structure: ${ rendered.failures.length } URL(s) could not be audited.` );
				for ( const failure of rendered.failures.slice( 0, 5 ) ) {
					console.warn( `  ${ failure.url } \u2014 ${ failure.reason }` );
				}
				if ( rendered.failures.length > 5 ) {
					console.log( `  \u2026 ${ rendered.failures.length - 5 } more; see ${ reportPath }` );
				}
			}
			// Precedence: `--strict-a11y` (the flag CI can see) → the site's own
			// `verify.gates["page structure"]` → advisory. A profile opts IN; the
			// flag can do either, which is the escape hatch a reviewer reads in the
			// pipeline file rather than in a data file.
			const resolution = resolveGateMode(
				'page structure',
				profile.verify,
				{},
				options.strictA11y === true ? 'gate' : undefined
			);
			const blocking = resolution.mode === 'gate';
			const provenance = gateNote( resolution );
			for ( const line of audit.errors.slice( 0, limit ) ) {
				console.warn( `${ blocking ? '\u2717' : '\u26a0' } ${ line }` );
			}
			if ( audit.errors.length > limit ) {
				console.log( `  \u2026 ${ audit.errors.length - limit } more error(s); see ${ reportPath }` );
			}
			if ( audit.summary.pass ) {
				console.log(
					`\u2713 Page structure: ${ audit.summary.pages } page(s)${ rendered.pages.length > 0 ? ` (${ rendered.pages.length } rendered)` : '' } \u2014 one main landmark, no heading gaps, every image described.`
				);
				if ( serverRendered ) {
					console.log(
						'  \u26a0 Server-rendered build: only PRERENDERED documents were audited. Astro 7 stops prerendering getStaticPaths pages in server mode, so the on-demand routes — most of a managed site — are NOT covered by this gate.'
					);
				}
				if ( audit.warnings.length > 0 ) {
					// Name each advisory note on the console (capped like errors): a
					// designed page can ship with no <h1> or a heading skip and the
					// gate still PASSES, so a bare count buries the very defect a
					// developer can fix in one line. The JSON report keeps the full list.
					console.log( `  \u26a0 ${ audit.warnings.length } advisory note(s); see ${ reportPath }` );
					for ( const line of audit.warnings.slice( 0, limit ) ) {
						console.log( `    \u26a0 ${ line }` );
					}
					if ( audit.warnings.length > limit ) {
						console.log( `    \u2026 ${ audit.warnings.length - limit } more advisory note(s); see ${ reportPath }` );
					}
				}
				record(
					'page structure',
					'pass',
					`${ audit.summary.pages } page(s)${ serverRendered ? ' (prerendered only)' : '' }`
				);
			} else {
				if ( blocking ) {
					process.exitCode = 1;
				}
				record(
					'page structure',
					blocking ? 'fail' : 'warn',
					`${ audit.summary.errors } defect(s) across ${ audit.summary.pages } page(s)${ blocking ? provenance : ` \u00b7 advisory (pass --strict-a11y to block)${ provenance ? ` \u00b7 ${ provenance }` : '' }` }`
				);
			}
		}
	}
	// Route keys (2026-11-22): a duplicate URL is INVISIBLE after a build — the
	// loser was overwritten. Astro's glob loader already warns and drops an
	// EXACT duplicate slug in one collection (a build failure under
	// `build.strictRoutes`); this gate reads the post-sync store, which still
	// holds what that check does not compare — case variants, WordPress-side
	// duplicates and two collections mapping one path. Skipped, never passed,
	// when the store is absent.
	try {
		const { findRouteKeyConflicts, readContentStore } = await import( '../lib/route-keys.ts' );
		const store = readContentStore( options.target );
		if ( 'error' in store ) {
			record( 'route keys', 'skip', store.error );
		} else {
			const report = findRouteKeyConflicts( store.root, profile.collections ?? [], profile.routes );
			if ( report.conflicts.length === 0 ) {
				console.log(
					`\u2713 Route keys: ${ report.entries } entr(ies) across ${ report.collections.length } collection(s) \u2014 every URL is claimed once.`
				);
				record( 'route keys', 'pass', `${ report.entries } entr(ies), no duplicate URL` );
			} else {
				for ( const conflict of report.conflicts.slice( 0, 8 ) ) {
					console.warn(
						`\u2717 Route keys: ${ conflict.collection } \u2014 ${ conflict.route } is claimed by ids ${ conflict.ids.join(
							', '
						) } (${ conflict.kind })`
					);
				}
				if ( report.conflicts.length > 8 ) {
					console.warn( `  \u2026 ${ report.conflicts.length - 8 } more.` );
				}
				process.exitCode = 1;
				record(
					'route keys',
					'fail',
					`${ report.conflicts.length } duplicate URL/document claim(s)`
				);
			}
		}
	} catch ( error ) {
		// A gate that cannot be evaluated is SKIPPED, never passed.
		record( 'route keys', 'skip', error instanceof Error ? error.message : String( error ) );
	}
	// Fact consumption (the "a component ignored the fact" class): every fact a
	// band declares must leave its marker in that band's built HTML — jayainc's
	// titleStyle/titleDivider/titleAlign were baked in and never rendered.
	if ( indexHtml ) {
		const unrendered = auditFacts( profile.design?.sections ?? [], indexHtml );
		if ( unrendered.length === 0 ) {
			console.log( '\u2713 Fact consumption: every declared band fact renders.' );
			record( 'fact consumption', 'pass', 'all declared facts rendered' );
		} else {
			for ( const item of unrendered ) {
				console.warn( `\u2717 Fact consumption: band ${ item.sectionId } declares ${ item.fact } but the build has no ${ item.marker }.` );
			}
			if ( options.strictFacts ) {
				process.exitCode = 1;
			}
			record(
				'fact consumption',
				options.strictFacts ? 'fail' : 'warn',
				`${ unrendered.length } unrendered fact(s)`
			);
		}
	}
	// The CHROME half of fact consumption. A chrome fact that reaches the profile
	// and stops is indistinguishable, to every other gate, from a fact the source
	// never had — which is how the header mark and then the header icons shipped
	// unrendered (2026-11-20).
	if ( indexHtml ) {
		const missingChrome = auditChromeFacts( profile.design?.chrome, indexHtml );
		const chromeNote = describeChromeFacts( missingChrome );
		if ( ! chromeNote ) {
			console.log( '\u2713 Chrome facts: every declared chrome fact renders.' );
			record( 'chrome facts', 'pass', 'all declared chrome facts rendered' );
		} else {
			console.warn( `\u2717 Chrome facts: ${ chromeNote }` );
			if ( options.strictFacts ) {
				process.exitCode = 1;
			}
			record( 'chrome facts', options.strictFacts ? 'fail' : 'warn', `${ missingChrome.length } unrendered chrome fact(s)` );
		}
	}

	// Proposal 140 — what the artifact actually ships. The design gates prove
	// the site LOOKS like the source; this one proves the bytes are local and
	// modern, which is what the CMS-independence promise depends on.
	const fontCoverage = await runFontCoverageVerify( options.target );
	if ( fontCoverage.status === 'pass' ) {
		console.log( `\u2713 Font coverage: ${ fontCoverage.note }.` );
	} else if ( fontCoverage.status === 'warn' ) {
		console.warn( `\u26a0 Font coverage: ${ fontCoverage.note }.` );
		for ( const entry of fontCoverage.dropped ?? [] ) {
			console.warn( `  \u2717 ${ entry.family }${ entry.sheet ? ` (${ entry.sheet })` : '' } — used by ${ ( entry.classes ?? [] ).slice( 0, 4 ).map( ( name ) => `.${ name }` ).join( ', ' ) || 'the page' }` );
		}
		if ( options.strictFonts ) {
			process.exitCode = 1;
		}
	} else {
		record( 'font coverage', 'skip', fontCoverage.note );
	}
	if ( fontCoverage.status !== 'skip' ) {
		record(
			'font coverage',
			fontCoverage.status === 'pass' ? 'pass' : options.strictFonts ? 'fail' : 'warn',
			fontCoverage.note
		);
	}
/**
 * Every CSS declaration string the profile carries.
 *
 * A fact that reaches the profile but not the stylesheet is invisible to the
 * band audit, which only knows what was DECLARED: `line-height` was measured at
 * rest and dropped by the paint allowlist, so an outline button shipped 41px
 * where the source is 43px and every gate stayed green (2026-11-20).
 */
function collectFactDeclarations( profile ) {
	const out = [];
	const push = ( value ) => {
		if ( typeof value === 'string' && value.length > 0 ) {
			out.push( value );
		}
	};
	const addBox = ( box ) => {
		if ( ! box ) {
			return;
		}
		for ( const device of [ 'base', 'tablet', 'mobile' ] ) {
			push( box[ device ] );
		}
	};
	const addBand = ( band ) => {
		if ( ! band ) {
			return;
		}
		for ( const value of Object.values( band.box ?? {} ) ) {
			addBox( value );
		}
		for ( const value of Object.values( band.media ?? {} ) ) {
			addBox( value );
		}
		for ( const element of band.elements ?? [] ) {
			push( element.bg );
			push( element.veil );
		}
		for ( const fact of band.interactions ?? [] ) {
			for ( const key of [ 'base', 'transition', 'hover', 'focus', 'focusVisible', 'active' ] ) {
				push( fact[ key ] );
			}
			for ( const child of fact.children ?? [] ) {
				for ( const key of [ 'base', 'pseudo', 'transition', 'hover', 'focus', 'focusVisible', 'active' ] ) {
					push( child[ key ] );
				}
			}
		}
	};
	for ( const band of Object.values( profile.bandFacts ?? {} ) ) {
		addBand( band );
	}
	for ( const page of Object.values( profile.pageBands ?? {} ) ) {
		for ( const band of Object.values( page.bandFacts ?? {} ) ) {
			addBand( band );
		}
	}
	return out;
}

/** Every built HTML file under `<target>/dist`, recursively (absolute paths). */
function readBuiltStyles( target ) {
	const parts = [];
	const walk = ( dir ) => {
		if ( ! existsSync( dir ) ) {
			return;
		}
		for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
			const path = `${ dir }/${ entry.name }`;
			if ( entry.isDirectory() ) {
				walk( path );
				continue;
			}
			if ( /\.(?:css|html)$/i.test( entry.name ) ) {
				parts.push( readFileSync( path, 'utf8' ) );
			}
		}
	};
	walk( target );
	return parts.join( '\n' );
}
	const media = await runMediaBudgetVerify( options.target );
	if ( media.status === 'skip' ) {
		record( 'media budget', 'skip', media.note );
	} else {
		const line = `Media budget: ${ media.note }`;
		if ( media.status === 'pass' ) {
			console.log( `\u2713 ${ line }` );
		} else {
			console.warn( `\u26a0 ${ line }` );
			for ( const entry of media.legacy ?? [] ) {
				console.warn( `  still shipping ${ entry.file }` );
			}
			if ( options.strictMedia ) {
				process.exitCode = 1;
			}
		}
		record( 'media budget', options.strictMedia && media.status !== 'pass' ? 'fail' : media.status, media.note );

		// A property the profile measured but the stylesheet never declares. Report
		// only: the emitter can legitimately drop a no-op (`line-height:normal`).
		try {
			const coverage = propertyCoverage( collectFactDeclarations( profile ), readBuiltStyles( options.target ) );
			const note = describePropertyCoverage( coverage );
			if ( note ) {
				console.warn( `\u26a0 Property coverage: ${ note }` );
				record( 'property coverage', 'warn', `${ coverage.unrendered.length } measured property(ies) unrendered` );
			} else if ( coverage.measured.length === 0 ) {
				record( 'property coverage', 'skip', 'the profile carries no declarations to check' );
			} else {
				console.log( `\u2713 Property coverage: all ${ coverage.measured.length } measured properties are declared.` );
				record( 'property coverage', 'pass', `${ coverage.measured.length } property(ies) covered` );
			}
		} catch {
			// A missing build directory is already reported by the gates above.
		}
	}

	// A box property on a `display: contents` element is INERT: the element has no
	// box to place, pad or paint, so the rule reads correctly and does nothing.
	// `.site-header--brand-center .site-nav-shell { grid-column: 1 }` was written to
	// put the header disclosure on the left and moved nothing (monicarajiv,
	// 2026-11-20). The stylesheet gets linted, not read.
	if ( typeof css === 'string' && css.length > 0 ) {
		const inert = findInertDeclarations( css );
		const note = describeInertDeclarations( inert );
		if ( ! note ) {
			console.log( '\u2713 Inert declarations: no box property sits on a box-less element.' );
			record( 'inert declarations', 'pass', 'no box property on a display:contents element' );
		} else {
			console.warn( `\u2717 Inert declarations: ${ note }` );
			if ( options.strictFacts ) {
				process.exitCode = 1;
			}
			record(
				'inert declarations',
				options.strictFacts ? 'fail' : 'warn',
				`${ inert.length } inert rule(s)`
			);
		}
	}

	// A measured box the profile could NOT record. `collectBandBoxFacts` drops a
	// class that measures differently on two instances of a band — one rule cannot
	// express both. The drop is right, but the value then vanishes: the rebuild
	// renders the template default, which no other gate can tell from a source that
	// never declared a box. `.col-inner` went this way and every column in the
	// Rajiv band rendered flush (monicarajiv, 2026-11-20).
	const hasBoxFacts =
		Object.keys( profile.bandFacts ?? {} ).length > 0 ||
		Object.values( profile.pageBands ?? {} ).some(
			( page ) => Object.keys( page?.bandFacts ?? {} ).length > 0
		);
	if ( hasBoxFacts ) {
		const ambiguous = collectAmbiguousBoxes( profile );
		const note = describeAmbiguousBoxes( ambiguous );
		if ( ! note ) {
			console.log( '\u2713 Box ambiguity: every measured box was recorded.' );
			record( 'box ambiguity', 'pass', 'no dropped box' );
		} else {
			// Reported, never silently absorbed. A utility that matches elements of
			// different shapes (Flatsome's `.hide-for-small` over a banner) is a
			// legitimate hit: the box belonged to the element, not the token.
			console.warn( `\u26a0 Box ambiguity: ${ note }` );
			if ( options.strictFacts ) {
				process.exitCode = 1;
			}
			record( 'box ambiguity', options.strictFacts ? 'fail' : 'warn', `${ ambiguous.length } band(s) with a dropped box` );
		}
	}


	// The enquiry contract — an OUTPUT gate, like the retired-CMS one below.
	// A `form` band can render a heading and no form, a form with nothing to
	// fill in, or a form posting nowhere, and the band/fact/text gates are all
	// blind to it: the ECA front end scored 13/14 gates with no enquiry form
	// anywhere on the site (2026-11-24). This judges the contract a browser or
	// a no-JS visitor would use. Whether the endpoint actually DISPATCHES is a
	// different question — `forge forms check --send`.
	if ( options.forms !== false ) {
		const declaredForms = profileFormsEndpoint( profile );
		const rootPrefix = `${ String( options.target ).replace( /\\/g, '/' ).replace( /\/+$/, '' ) }/`;
		const builtForms = builtHtmlFiles( options.target ).map( ( file ) => ( {
			file: String( file ).replace( /\\/g, '/' ).replace( rootPrefix, '' ),
			html: readFileSync( file, 'utf8' ),
		} ) );
		const formsReport = auditFormBands( builtForms, { endpoint: declaredForms } );
		if ( formsReport.status === 'fail' ) {
			for ( const line of describeFormProblems( formsReport ).slice( 0, 8 ) ) {
				console.warn( `\u2717 Forms: ${ line }` );
			}
			const hidden = describeFormProblems( formsReport ).length - 8;
			if ( hidden > 0 ) {
				console.warn( `  \u2026 ${ hidden } more.` );
			}
			process.exitCode = 1;
			record( 'forms', 'fail', formsReport.note );
		} else if ( formsReport.status === 'na' ) {
			record( 'forms', 'na', formsReport.note );
		} else {
			console.log( `\u2713 Forms: ${ formsReport.note }.` );
			record( 'forms', 'pass', formsReport.note );
		}
	}

	// A materialized profile is a PROMISE that the CMS is gone, so nothing the
	// build ships may still address it. The search is for ASSET paths, not the
	// host: every page legitimately points its canonical/og:url at the public
	// origin, which is usually the same hostname the CMS answered on. JSON-LD
	// `Organization.logo` went out pointing at the retired `wp-content` URL on
	// every page, and no gate looked (monicarajiv, 2026-11-21).
	if ( isMaterializedContent( profile ) ) {
		const RETIRED = /(?:https?:)?\/\/[^"'\s)]+\/wp-(?:content|includes)\//gi;
		const hits = [];
		const collectFrom = ( name, text ) => {
			for ( const match of String( text ?? "" ).matchAll( RETIRED ) ) {
				hits.push( `${ name }: ${ match[ 0 ] }` );
			}
		};
		if ( typeof css === "string" ) {
			collectFrom( "css", css );
		}
		for ( const file of builtHtmlFiles( options.target ) ) {
			collectFrom( file, readFileSync( file, "utf8" ) );
		}
		if ( hits.length === 0 ) {
			console.log( "\u2713 Retired cms: no asset path addresses the CMS this profile declared gone." );
			record( "retired cms", "pass", "no wp-content/wp-includes reference" );
		} else {
			for ( const hit of hits.slice( 0, 8 ) ) {
				console.warn( `\u2717 Retired cms: ${ hit }` );
			}
			if ( hits.length > 8 ) {
				console.warn( `  \u2026 ${ hits.length - 8 } more.` );
			}
			process.exitCode = 1;
			record( "retired cms", "fail", `${ hits.length } reference(s) to a retired CMS` );
		}
	}
	// Content parity (the words gate): the design-language score and the fact
	// audit both pass while copy goes missing. Coverage of the SOURCE is the
	// gate (w-shingles, Manning/Schütze §19.6); added copy only informs.
	if ( options.text && ! indexHtml ) {
		console.warn( '\u26a0 Text parity: no built index.html found — the gate did not run.' );
		if ( options.strictFacts ) {
			process.exitCode = 1;
		}
	}
	if ( options.text && indexHtml && ! profile.text ) {
		console.warn( '\u26a0 Text parity: no baseline on the profile — run `analyze <url> --design --text --write <profile>`.' );
		record( 'text parity', 'skip', 'no baseline (analyze --text)' );
	}
	if ( options.text && indexHtml && profile.text && ! bandParity ) {
		console.log( '  text parity: skipped \u2014 design.bandParity is false (hand-designed front page).' );
		record( 'text parity', 'skip', 'hand-designed front page' );
	} else if ( options.text && indexHtml && profile.text ) {
		const textOptions = {
			shingleSize: Number( options.textShingle ?? 3 ),
			passAt: Number( options.textPass ?? 0.9 ),
			warnAt: Number( options.textWarn ?? 0.75 ),
		};
		const includeAlt = options.textAlt === true;
		const pageReport = compareText(
			profile.text.page,
			textFromHtml( indexHtml, { includeAlt } ),
			textOptions
		);
		const pageMark = pageReport.verdict === 'fail' ? '\u2717' : pageReport.verdict === 'warn' ? '\u26a0' : '\u2713';
		console.log(
			`${ pageMark } Text parity (page): coverage ${ ( pageReport.coverage * 100 ).toFixed( 1 ) }% of the source — ${ pageReport.verdict.toUpperCase() }`
		);
		console.log(
			`  shingles: ${ pageReport.shared }/${ pageReport.sourceShingles } shared, precision ${ ( pageReport.precision * 100 ).toFixed( 1 ) }%, jaccard ${ ( pageReport.jaccard * 100 ).toFixed( 1 ) }%`
		);
		if ( pageReport.verdict !== 'pass' && pageReport.missing.length > 0 ) {
			console.log( `  missing from the build: ${ pageReport.missing.map( ( shingle ) => `"${ shingle }"` ).join( ', ' ) }` );
		}
		if ( pageReport.verdict === 'fail' ) {
			process.exitCode = 1;
		}
		const bandIds = profile.text.sections.map( ( section ) => section.id );
		const builtSections = extractSectionTexts( indexHtml, bandIds, { includeAlt } );
		let bandFailures = 0;
		for ( const section of profile.text.sections ) {
			const builtText = builtSections.texts[ section.id ];
			if ( builtText === undefined ) {
				console.warn( `\u26a0 Text: band ${ section.id } has no [data-section-id] node in the build — cannot diff its words.` );
				continue;
			}
			if ( builtText.length === 0 ) {
				console.warn( `\u2717 Text: band ${ section.id } renders no text (source band has ${ section.text.length } chars).` );
				bandFailures++;
				continue;
			}
			const bandReport = compareText( section.text, builtText, textOptions );
			if ( bandReport.verdict !== 'pass' ) {
				const bandMark = bandReport.verdict === 'fail' ? '\u2717' : '\u26a0';
				console.warn(
					`${ bandMark } Text: band ${ section.id } coverage ${ ( bandReport.coverage * 100 ).toFixed( 1 ) }% — ${ bandReport.verdict.toUpperCase() }${ bandReport.missing.length > 0 ? ` (missing: ${ bandReport.missing.map( ( shingle ) => `"${ shingle }"` ).join( ', ' ) })` : '' }`
				);
			}
			if ( bandReport.verdict === 'fail' ) {
				bandFailures++;
			}
		}
		if ( bandFailures > 0 ) {
			process.exitCode = 1;
		} else if ( profile.text.sections.length > 0 ) {
			console.log( `\u2713 Text parity (bands): ${ profile.text.sections.length } band(s) within tolerance.` );
		} else {
			console.log( '  text parity: page-level only (the baseline carries no addressable band text).' );
		}
		record(
			'text parity',
			pageReport.verdict === 'fail' || bandFailures > 0
				? 'fail'
				: pageReport.verdict === 'warn'
					? 'warn'
					: 'pass',
			`coverage ${ ( pageReport.coverage * 100 ).toFixed( 1 ) }%${ bandFailures > 0 ? `, ${ bandFailures } band(s) failing` : '' }`
		);
	}

	// Tracking (130 §3.3): consent ordering, verification, ownership and CSP.
	if ( options.tracking && indexHtml ) {
		const tracking = runTrackingVerify( profile, indexHtml, options, await readBuiltHeaders( options.target ) );
		record( 'tracking', tracking.status, tracking.note );
	}

	// Feeds (223): no upstream origin in HTML, allowlisted image hosts, the
	// route answers with RFC 5861 cache headers, the feed is not a collection.
	if ( profile.feeds && profile.feeds.length > 0 && indexHtml ) {
		const feeds = await runFeedsVerify( profile, options );
		record( 'feeds', feeds.status, feeds.note );
	}

	// Visual contract (Proposal 230 §2) — the catalogued presentation facts
	// (padding/gap/radius/overlay/z-index) measured from the source and checked
	// on the build. Advisory by default (see gate-policy): a site opts in to
	// blocking once its measured facts are clean. Browser-gated like the other
	// rendered gates.
	const parityPages = profile.parity?.pages ? Object.keys( profile.parity.pages ) : [];
	if ( profile.parity && ( ( Array.isArray( profile.parity.targets ) && profile.parity.targets.length > 0 ) || parityPages.length > 0 ) ) {
		if ( options.minimal ) {
			record( 'parity contract', 'skip', 'browser gate (not in --minimal)' );
		} else if ( ! ( await browserAvailable() ) ) {
			console.warn( '\u26a0 Parity contract: skipped \u2014 Playwright/Chromium is not available in this environment.' );
			record( 'parity contract', 'skip', 'browser unavailable' );
		} else {
			const policy = resolveGateMode( 'parity contract', profile.verify );
			const gate = await runParityGate( {
				contract: profile.parity,
				sourceUrl: profile.url,
				targetDir: options.target,
				...( options.parityViewports ? { viewports: String( options.parityViewports ).split( ',' ).map( ( v ) => v.trim() ).filter( Boolean ) } : {} ),
				...( options.parityPages ? { pageSlugs: String( options.parityPages ).split( ',' ).map( ( v ) => v.trim() ).filter( Boolean ) } : {} ),
			} );
			if ( gate.error ) {
				console.warn( `\u26a0 Parity contract: could not measure (${ gate.error }).` );
				record( 'parity contract', 'skip', 'measurement failed' );
			} else {
				const failures = gate.findings.filter( ( f ) => f.severity === 'fail' );
				const warnings = gate.findings.filter( ( f ) => f.severity === 'warn' );
				if ( gate.findings.length === 0 ) {
					console.log( `\u2713 Parity contract: every catalogued fact matches (${ gate.checked } checked).` );
				} else {
					for ( const finding of [ ...failures, ...warnings ].slice( 0, Number( options.parityLimit ?? 15 ) ) ) {
						const mark = finding.severity === 'fail' ? '\u2717' : '\u26a0';
						console.warn( `${ mark } Parity contract: ${ finding.note }` );
					}
					console.log( `  parity contract: ${ failures.length } fail, ${ warnings.length } warn across ${ gate.checked } check(s)` );
				}
				if ( failures.length > 0 && policy.mode === 'gate' ) {
					process.exitCode = 1;
				} else if ( failures.length > 0 ) {
					console.warn( `\u2139 Parity contract: ${ failures.length } failure(s) treated as ADVISORY \u2014 the profile downgraded this gate, so the run is not failed.` );
				}
				record(
					'parity contract',
					failures.length > 0
						? policy.mode === 'advisory'
							? 'advisory'
							: 'fail'
						: warnings.length > 0
							? 'warn'
							: 'pass',
					`${ failures.length } fail, ${ warnings.length } warn across ${ gate.checked } check(s)`,
					gateNote( policy )
				);
			}
		}
	}

	// SEO head (131 §2.6): title/branding, robots, social head, JSON-LD graph.
	if ( options.seo ) {
		const seo = await runSeoVerify( profile, options );
		record( 'SEO head', seo.status, seo.note );
	}

	// Geometry (114 §3.6): the build's real boxes against the recorded source
	// boxes. Language parity cannot see a 903px card or a flat 170px pull; this can.
	// `--diff` asks for the band diff, which needs the same baseline.
	const geometryRequested = options.geometry === true || options.diff === true;
	if ( geometryRequested && ( ! profile.geometry || Object.keys( profile.geometry ).length === 0 ) ) {
		const hasBands = ( profile.design?.sections ?? [] ).length > 0;
		if ( hasBands ) {
			console.warn( '\u26a0 Box geometry: no baseline on the profile — run `analyze <url> --geometry --write <profile>`.' );
			record( 'box geometry', 'skip', 'no baseline (analyze --geometry)' );
		} else {
			console.log( '  box geometry: n/a — the site has no addressable band ids to measure (outline-only).' );
			record( 'box geometry', 'na', 'no addressable band ids (outline-only site)' );
		}
	}
	if ( geometryRequested && profile.geometry && ! bandParity ) {
		console.log( '  box geometry: skipped \u2014 design.bandParity is false (hand-designed front page).' );
		record( 'box geometry', 'skip', 'hand-designed front page' );
	} else if ( geometryRequested && profile.geometry && ! ( await browserAvailable() ) ) {
		console.warn( '\u26a0 Box geometry: skipped \u2014 Playwright/Chromium is not available in this environment.' );
		record( 'box geometry', 'skip', 'browser unavailable' );
	} else if ( geometryRequested && profile.geometry ) {
		const ids = Object.keys( profile.geometry );
		// Box geometry is one of the three addressable gates: a band of long prose
		// can absorb sub-pixel font-metric drift that no CSS change fixes. A site
		// that accepts it downgrades the gate here instead of shipping a red CI.
		const geometryPolicy = resolveGateMode( 'box geometry', profile.verify );
		const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
		try {
			const built = await measureGeometry( { url: served.url, ids, kind: 'built' } );
			const deviations = diffGeometry( profile.geometry, built );
			const failures = deviations.filter( ( deviation ) => deviation.severity === 'fail' );
			const warnings = deviations.filter( ( deviation ) => deviation.severity === 'warn' );
			if ( deviations.length === 0 ) {
				console.log( '\u2713 Geometry: every band matches the source box at every viewport.' );
			} else {
				const limit = Number( options.geometryLimit ?? 12 );
				const ordered = [ ...failures, ...warnings ];
				for ( const deviation of ordered.slice( 0, limit ) ) {
					const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
					// The `columns` metric compares how MANY lanes the row has, not
					// their heights — printing "source 2px" read as a 2-pixel column.
					const countMetric = deviation.metric === 'columns';
					const unit = countMetric ? ' column(s)' : 'px';
					const actual =
						deviation.actual === null ? 'missing' : `${ deviation.actual }${ unit }`;
					console.warn( `${ mark } Geometry: band ${ deviation.sectionId } @ ${ deviation.viewport } ${ deviation.metric } — source ${ deviation.expected }${ unit }, build ${ actual }` );
				}
				if ( ordered.length > limit ) {
					console.warn( `  \u2026 ${ ordered.length - limit } more deviation(s); raise --geometry-limit to see them.` );
				}
				console.log( `  geometry: ${ failures.length } fail, ${ warnings.length } warn across ${ ids.length } band(s)` );
			}
			if ( failures.length > 0 ) {
				if ( geometryPolicy.mode === 'gate' ) {
					process.exitCode = 1;
				} else {
					console.warn(
						`\u2139 Box geometry: ${ failures.length } failure(s) treated as ADVISORY \u2014 the profile downgraded this gate, so the run is not failed.`
					);
				}
			}
			record(
				'box geometry',
				failures.length > 0
					? geometryPolicy.mode === 'advisory'
						? 'advisory'
						: 'fail'
					: warnings.length > 0
						? 'warn'
						: 'pass',
				`${ failures.length } fail, ${ warnings.length } warn across ${ ids.length } band(s)`,
				gateNote( geometryPolicy )
			);

			// Per-page bands (`analyze --pages`): every measured sub-page gets the
			// same box diff against its OWN recorded geometry — the homepage's boxes
			// are not a sub-page's (a 7,497px article band, 2026-11-11).
			//
			// This gate is ON BY DEFAULT and BAND HEIGHT BLOCKS. It was opt-in and
			// wholly advisory, and that is precisely how nineteen sub-page bands
			// drifted (one to 2× its source height) while eight gates reported green:
			// the homepage has four bands and every one of them was right. A
			// measured-fact defect shows up on a SUB-page first because the
			// front page is the one the rebuild was tuned against.
			//
			// COLUMNS stay advisory: a builder row states its lanes with `padding`,
			// and the shim deliberately moves that vertical rhythm onto the band, so
			// a correct rebuild's lane boxes sit one padding away from the source's
			// while the band height is exact. Gating on that reported 15 failures on
			// a pixel-perfect build and buried the real signal.
			const runsPageBands =
				profile.pageBands && options.pages !== false && options.bands !== false;
			if ( profile.pageBands && ! bandParity ) {
				console.log( '  page bands: skipped \u2014 design.bandParity is false (hand-designed front page).' );
				record( 'page bands', 'skip', 'hand-designed front page' );
			} else if ( runsPageBands ) {
				const pageBandsPolicy = resolveGateMode( 'page bands', profile.verify );
				// Pages the ECA preset REBUILDS as data views (a day timetable, a stage
				// list). The source's band ids do not exist in the build because the
				// route renders the catalogue, not the builder page — so this gate has
				// no opinion on them, and says so instead of reporting 3 "missing"
				// bands per page (eca.directory, 2026-11-24).
				const claimedPages = new Set( ecaDataPages( profile ).map( ( page ) => page.slug ) );
				let claimed = 0;
				let compared = 0;
				let pageFailures = 0;
				let pageWarnings = 0;
				let columnAdvisories = 0;
				for ( const [ slug, page ] of Object.entries( profile.pageBands ) ) {
					if ( claimedPages.has( slug ) ) {
						claimed += 1;
						console.log( `  \u2013 page bands /${ slug }/: data view (claimed by the eca preset \u2014 compared against the record set, not the builder's bands)` );
						continue;
					}
					const pageIds = Object.keys( page.geometry ?? {} );
					if ( pageIds.length === 0 ) {
						continue;
					}
					try {
						const builtPage = await measureGeometry( { url: `${ served.url }${ slug }/`, ids: pageIds, kind: 'built' } );
						const pageDeviations = diffGeometry( page.geometry, builtPage, undefined, {
							columns: options.strictPages ? 'fail' : 'warn',
						} );
						compared += pageIds.length;
						const failures = pageDeviations.filter( ( deviation ) => deviation.severity === 'fail' );
						const warnings = pageDeviations.filter( ( deviation ) => deviation.severity === 'warn' );
						const columnWarnings = warnings.filter( ( deviation ) => deviation.metric.startsWith( 'column ' ) );
						pageFailures += failures.length;
						pageWarnings += warnings.length - columnWarnings.length;
						columnAdvisories += columnWarnings.length;
						// Column advisories are summarised, never listed: they are one
						// padding constant repeated across every lane of the band.
						const reported = [ ...failures, ...warnings.filter( ( d ) => ! d.metric.startsWith( 'column ' ) ) ];
						if ( pageDeviations.length === 0 ) {
							console.log( `\u2713 Page bands /${ slug }/: every band matches its own source box.` );
						} else {
							for ( const deviation of reported.slice( 0, 6 ) ) {
								const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
								const actual = deviation.actual === null ? 'missing' : `${ deviation.actual }px`;
								console.warn(
									`${ mark } Page bands /${ slug }/ band ${ deviation.sectionId } @ ${ deviation.viewport } ${ deviation.metric } \u2014 source ${ deviation.expected }px, build ${ actual }`
								);
							}
							if ( reported.length === 0 ) {
								console.log( `\u2713 Page bands /${ slug }/: every band height matches its own source box.` );
							}
						}
					} catch ( error ) {
						console.warn( `  \u26a0 Page bands /${ slug }/: skipped (${ error instanceof Error ? error.message : error }).` );
					}
				}
				if ( compared > 0 ) {
					// Lane advisories ride the NOTE, not the status: the shim moves a raw
					// row's vertical rhythm onto the band by construction, so every
					// builder site carries them — a permanent `warn` would make the
					// warning colour mean nothing. The count stays visible here and the
					// run prints the explanation line below.
					const detail = `${ pageFailures } fail, ${ pageWarnings } warn across ${ compared } band(s)${
						columnAdvisories > 0 ? `, ${ columnAdvisories } lane advisory(ies)` : ''
					}`;
					if ( claimed > 0 ) {
						console.log(
							`  page bands: ${ claimed } page(s) rebuilt as data views (eca preset) — not band-compared`
						);
					}
					console.log( `  page bands: ${ detail }` );
					if ( columnAdvisories > 0 && ! options.strictPages ) {
						console.warn(
							`  \u2139 Page bands: ${ columnAdvisories } lane-height advisory(ies) \u2014 a builder row's vertical padding is carried by the band here, so lanes differ by that constant while the band height matches. Pass --strict-pages to fail on them.`
						);
					}
					if ( pageFailures > 0 && pageBandsPolicy.mode === 'gate' ) {
						process.exitCode = 1;
					} else if ( pageFailures > 0 ) {
						console.warn(
							`\u2139 Page bands: ${ pageFailures } failure(s) treated as ADVISORY \u2014 the profile downgraded this gate, so the run is not failed.`
						);
					}
					record(
						'page bands',
						pageFailures > 0
							? pageBandsPolicy.mode === 'advisory'
								? 'advisory'
								: 'fail'
							: pageWarnings > 0
								? 'warn'
								: 'pass',
						detail,
						gateNote( pageBandsPolicy )
					);
				}
			} else if ( geometryRequested && ! profile.pageBands ) {
				console.warn(
					"\u26a0 Page bands: the profile has no per-page baseline \u2014 the homepage's four bands are the only ones this run can vouch for. Re-run `analyze <url> --pages --write <profile>` to measure every sub-page."
				);
				record( 'page bands', 'skip', 'no baseline (analyze --pages)' );
			}

			// -----------------------------------------------------------------
			// The BAND DIFF: WHERE the delta comes from.
			//
			// "source 1525px, build 1540px" is the symptom; the diagnosis is
			// always "walk both band trees and compare the boxes", which is the
			// step every investigation re-invents. It runs automatically for
			// EVERY deviating band (so the answer is on screen the moment a gate
			// fails) and for every band with `--diff`. A clean run pays nothing.
			// -----------------------------------------------------------------
			const wantsDiff = options.diff === true || deviations.length > 0;
			if ( wantsDiff ) {
				const sectionsById = new Map(
					( profile.design?.sections ?? [] )
						.filter( ( section ) => section.id )
						.map( ( section ) => [ section.id, section ] )
				);
				const viewportNames = DEFAULT_GEOMETRY_VIEWPORTS.map( ( viewport ) => viewport.name );
				const perBand = new Map();
				const addTarget = ( id, viewport ) => {
					if ( ! perBand.has( id ) ) {
						perBand.set( id, { id, anchor: sectionsById.get( id )?.anchor, viewports: [] } );
					}
					const entry = perBand.get( id );
					if ( ! entry.viewports.includes( viewport ) ) {
						entry.viewports.push( viewport );
					}
				};
				if ( options.diff === true ) {
					for ( const id of ids ) {
						for ( const viewport of viewportNames ) {
							addTarget( id, viewport );
						}
					}
				} else {
					for ( const deviation of deviations ) {
						if ( deviation.metric === 'height' && deviation.sectionId ) {
							addTarget( deviation.sectionId, deviation.viewport );
						}
					}
				}
				if ( perBand.size > 0 ) {
					try {
						const reports = await measureBandDiff( {
							sourceUrl: profile.url,
							builtUrl: served.url,
							bands: [ ...perBand.values() ],
							viewports: DEFAULT_GEOMETRY_VIEWPORTS,
							limit: Number( options.diffLimit ?? 5 ),
						} );
						if ( reports.length === 0 ) {
							console.warn( '  \u26a0 Band diff: no comparable band trees (the source may be unreachable, or the band ids do not resolve).' );
						} else {
							const px = ( value ) => `${ value > 0 ? '+' : '' }${ Math.round( value ) }px`;
							const sigOf = ( key ) => key.split( '>' ).pop().replace( /\[\d+\]$/, '' );
							for ( const report of reports ) {
								const band = sectionsById.get( report.bandId );
								console.log(
									`  \u25b8 Band diff ${ report.bandId }${ band?.anchor ? ` (#${ band.anchor })` : '' } @ ${ report.viewport } \u2014 source ${ Math.round( report.sourceHeight ) }px \u00b7 build ${ Math.round( report.builtHeight ) }px (${ px( report.heightDelta ) })`
								);
								if ( report.hotPath.length > 0 ) {
									console.log( `    hot path  ${ report.hotPath.map( ( entry ) => sigOf( entry.key ) ).join( ' \u203a ' ) }` );
								}
								for ( const entry of report.contributors ) {
									const source = entry.source ? Math.round( entry.source.h ) : null;
									const built = entry.built ? Math.round( entry.built.h ) : null;
									// `added` = the build has it and the source does not; `removed` = the reverse.
									const detail =
										entry.status === 'added'
											? `not in source (build ${ built }px)`
											: entry.status === 'removed'
											? `missing from build (source ${ source }px)`
											: `build ${ built } \u00b7 source ${ source }`;
									console.log( `    ${ px( entry.dH ).padEnd( 8 ) } ${ sigOf( entry.key ).slice( 0, 44 ).padEnd( 44 ) } ${ detail.padEnd( 32 ) } \u00b7 ${ entry.cause }` );
								}
								for ( const hint of report.hints ) {
									console.log( `    hint: ${ hint }` );
								}
								if ( report.truncated ) {
									console.log( '    note: the tree walk hit its node/depth cap \u2014 deeper nodes were not compared.' );
								}
							}
							const diffPath = options.diffJson ?? join( options.target, 'verify-artifacts', 'band-diff.json' );
							try {
								await mkdir( join( options.target, 'verify-artifacts' ), { recursive: true } );
								await writeFile( diffPath, `${ JSON.stringify( reports, null, 2 ) }\n`, 'utf8' );
								console.log( `  band diff: ${ reports.length } report(s) \u2192 ${ diffPath }` );
							} catch ( error ) {
								console.warn( `  \u26a0 Band diff: could not write ${ diffPath } (${ error?.message ?? error }).` );
							}
						}
					} catch ( error ) {
						// The diff is a diagnostic, never a gate: a browser/source failure
						// must not change the geometry verdict.
						console.warn( `  \u26a0 Band diff skipped: ${ error instanceof Error ? error.message : error }` );
					}
				}
			}
		} finally {
			served.server.close();
		}
	}

	// Interaction states (hover / focus / focus-visible / active). The rebuilt
	// bands are the source's own markup with the vendor sheet gone, so a control
	// can look right at rest and be inert on hover — and a source's own stylesheet
	// is linked into the build, so a vendor selector can out-specify the emitted
	// state (which is exactly how the accordion titles once went grey). This
	// measures the BUILT page with the same forced-pseudo-class pass the analyzer
	// used, then compares state PRESENCE, not declaration strings: the template
	// legitimately adds things the source never had (the focus ring).
	if ( options.interactions ) {
		const expected = Object.fromEntries(
			Object.entries( profile.bandFacts ?? {})
				.map( ( [ id, facts ] ) => [ id, facts.interactions ?? [] ] )
				.filter( ( [ , list ] ) => list.length > 0 )
		);
		const ids = Object.keys( expected );
		if ( ids.length === 0 ) {
			console.warn(
				'\u26a0 Interaction states: no baseline on the profile \u2014 run `analyze <url> --geometry --write <profile>`.'
			);
			record( 'interaction states', 'skip', 'no baseline (analyze --geometry)' );
		} else if ( ! ( await browserAvailable() ) ) {
			console.warn( '\u26a0 Interaction states: skipped \u2014 Playwright/Chromium is not available in this environment.' );
			record( 'interaction states', 'skip', 'browser unavailable' );
		} else {
			const policy = resolveGateMode( 'interaction states', profile.verify );
			const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
			try {
				// The built page addresses its bands by data attribute (the anchor ids
				// survive sanitisation, but a one-pager repeats them on the wrapper).
				const selectors = Object.fromEntries(
					ids.map( ( id ) => [ id, `[data-section-id="${ id }"]` ] )
				);
				const { facts: built } = await measureInteractions( { url: served.url, ids, selectors, kind: 'built' } );
				const deviations = diffInteractionStates( expected, built );
				const failures = deviations.filter( ( deviation ) => deviation.severity === 'fail' );
				const warnings = deviations.filter( ( deviation ) => deviation.severity === 'warn' );
				const expectedStates = countInteractionStates( expected );
				// "Present" is measured against the EXPECTED set: the build legitimately
				// adds states the source never declared (the template's focus ring), so a
				// raw count of the built side reads 18-of-13 and says nothing. A state is
				// absent whether the control vanished or only lost the state.
				const presentStates =
					expectedStates -
					deviations.filter(
						( deviation ) =>
							deviation.kind === 'state-missing' || deviation.kind === 'control-missing'
					).length;
				if ( deviations.length === 0 ) {
					console.log(
						`\u2713 Interaction states: ${ expectedStates } state(s) across ${ ids.length } band(s) \u2014 every control keeps its hover/focus/press and shows a focus ring.`
					);
				} else {
					const limit = Number( options.interactionsLimit ?? 12 );
					for ( const deviation of deviations.slice( 0, limit ) ) {
						const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
						console.warn( `${ mark } Interaction states: ${ describeInteractionDeviation( deviation ) }` );
					}
					if ( deviations.length > limit ) {
						console.warn( `  \u2026 ${ deviations.length - limit } more finding(s); raise --interactions-limit to see them.` );
					}
					console.log(
						`  interaction states: ${ failures.length } fail, ${ warnings.length } warn (${ presentStates } of ${ expectedStates } expected state(s) present)`
					);
				}
				if ( failures.length > 0 ) {
					if ( policy.mode === 'gate' ) {
						process.exitCode = 1;
					} else {
						console.warn(
							`\u2139 Interaction states: ${ failures.length } failure(s) treated as ADVISORY \u2014 the profile downgraded this gate, so the run is not failed.`
						);
					}
				}
				record(
					'interaction states',
					failures.length > 0
						? policy.mode === 'advisory'
							? 'advisory'
							: 'fail'
						: warnings.length > 0
							? 'warn'
							: 'pass',
					`${ failures.length } fail, ${ warnings.length } warn across ${ ids.length } band(s)`,
					gateNote( policy )
				);
			} finally {
				served.server.close();
			}
		}
	}

	// Animated effects (2026-11-12): the source inventory's finite CSS keyframe
	// rebuilds should appear on the built page. Presence-based, like the
	// interaction gate: the generated animation name is deterministic, so a
	// `forge-anim-<hash>` missing from the build is a real regression. Mapped and
	// deferred facts are reported, never failed (a JS runtime cannot be rebuilt
	// by a no-JS template; infinite motion needs a pause control first).
	if ( options.animations ) {
		const inventory = profile.animations;
		const sourceFacts = planAnimationRebuild( inventory?.facts ?? [], profile.design?.behavior );
		const rebuiltFacts = sourceFacts.filter( ( fact ) => fact.rebuild === 'css' );
		if ( ! inventory || ( ( inventory.facts?.length ?? 0 ) === 0 && ( inventory.libraries?.length ?? 0 ) === 0 ) ) {
			console.warn(
				'\u26a0 Animated effects: no baseline on the profile \u2014 run `analyze <url> --animations --write <profile>`.'
			);
			record( 'animated effects', 'skip', 'no baseline (analyze --animations)' );
		} else if ( ! ( await browserAvailable() ) ) {
			console.warn( '\u26a0 Animated effects: skipped \u2014 Playwright/Chromium is not available in this environment.' );
			record( 'animated effects', 'skip', 'browser unavailable' );
		} else {
			const policy = resolveGateMode( 'animated effects', profile.verify );
			const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
			try {
				const built = await measureAnimations( { url: served.url, maxFacts: 400 } );
				if ( built.error ) {
					console.warn( `\u26a0 Animated effects: ${ built.error }` );
					record( 'animated effects', 'skip', built.error );
				} else {
					// The built HTML is the presence fallback for a finished animation
					// that getAnimations() no longer reports; it also carries the CSS for
					// the timing check. A failed fetch is non-fatal (facts still decide).
					let builtHtml = '';
					try {
						const response = await fetch( served.url );
						if ( response.ok ) {
							builtHtml = await response.text();
						}
					} catch {
						// Presence falls back to the measured facts only.
					}
					const diff = diffAnimations( sourceFacts, built.facts, builtHtml );
					if ( rebuiltFacts.length === 0 ) {
						console.log(
							`\u2713 Animated effects: ${ sourceFacts.length } fact(s) inventoried \u2014 none needs a CSS rebuild (mapped/deferred).`
						);
					} else if ( diff.missing.length === 0 ) {
						console.log( `\u2713 Animated effects: ${ diff.matched }/${ rebuiltFacts.length } CSS rebuild(s) present on the built page.` );
					} else {
						for ( const fact of diff.missing.slice( 0, 12 ) ) {
							console.warn(
								`\u2717 Animated effects: ${ fact.bandId ?? '?' } ${ fact.name } (${ fact.target ?? '?' }) is missing from the built page.`
							);
						}
						if ( diff.missing.length > 12 ) {
							console.warn( `  \u2026 ${ diff.missing.length - 12 } more missing rebuild(s).` );
						}
						if ( policy.mode === 'gate' ) {
							process.exitCode = 1;
						} else {
							console.warn(
								`\u2139 Animated effects: ${ diff.missing.length } missing rebuild(s) treated as ADVISORY \u2014 ${ gateNote( policy ) }.`
							);
						}
					}
					for ( const mismatch of diff.timing.slice( 0, 12 ) ) {
						console.warn(
							`\u26a0 Animated effects: ${ mismatch.fact.bandId ?? '?' } ${ mismatch.fact.name } ${ mismatch.property } ${ mismatch.expected } \u2192 ${ mismatch.actual }`
						);
					}
					if ( diff.timing.length > 12 ) {
						console.warn( `  \u2026 ${ diff.timing.length - 12 } more timing warning(s).` );
					}
					record(
						'animated effects',
						diff.missing.length > 0 ? ( policy.mode === 'advisory' ? 'advisory' : 'fail' ) : diff.timing.length > 0 ? 'warn' : 'pass',
						`${ diff.matched }/${ rebuiltFacts.length } rebuilt fact(s) present, ${ diff.timing.length } timing warning(s)`,
						gateNote( policy )
					);
				}
			} finally {
				served.server.close();
			}
		}
	}

	// Pixel gate (the renders gate): per-pixel delta with the anti-alias filter
	// plus SSIM. The SOURCE screenshot comes from `verify-artifacts/` (the
	// capture seam) or, with --pixel-live, from a headless capture of the
	// source — but both sides must be the SAME viewport or the diff measures
	// the capture, not the site.
	if ( options.pixel && ! ( await browserAvailable() ) ) {
		console.warn( '\u26a0 Pixel: skipped \u2014 Playwright/Chromium is not available in this environment.' );
		record( 'pixel parity', 'skip', 'browser unavailable' );
	} else if ( options.pixel && options.pixelRecordSource ) {
		// Record the SOURCE side of the pixel gate. `--pixel-baseline` captures the
		// BUILD (a regression baseline); real parity needs the source, and the
		// capture seam is `verify-artifacts/source-<viewport>.png`. Storing it once
		// keeps the gate repeatable and offline afterwards.
		const artifacts = join( options.target, 'verify-artifacts' );
		const masks = resolvePixelMasks( profile.verify, options.pixelMask );
		const sourceModes =
			options.pixelMode === 'both' ? [ 'light', 'dark' ] : [ options.pixelMode === 'dark' ? 'dark' : 'light' ];
		const multiMode = sourceModes.length > 1;
		await mkdir( artifacts, { recursive: true } ).catch( () => {} );
		let written = 0;
		for ( const colorMode of sourceModes ) {
			const suffix = multiMode ? `-${ colorMode }` : '';
			for ( const viewport of DEFAULT_GEOMETRY_VIEWPORTS ) {
				try {
					const shot = await capturePage( { url: profile.url, viewport, masks, mode: colorMode } );
					await writeFile( join( artifacts, `source-${ viewport.name }${ suffix }.png` ), shot.png );
					written++;
					console.log( `  source @ ${ viewport.name } [${ colorMode }] ${ viewport.width }\u00d7${ viewport.height } \u2014 recorded` );
				} catch ( error ) {
					console.warn( `\u26a0 Pixel: source capture failed @ ${ viewport.name } [${ colorMode }] \u2014 ${ error instanceof Error ? error.message : error }` );
				}
			}
		}
		if ( written > 0 ) {
			console.log( `\u2713 Pixel source: recorded ${ written } capture(s) under ${ artifacts } \u2014 run \`verify --pixel\` to diff against them.` );
		}
		record( 'pixel parity', 'skip', `source recorded (${ written } capture(s))` );
	} else if (
		options.pixel &&
		! options.pixelBaseline &&
		! options.pixelLive &&
		! ( await hasPixelArtifacts( join( options.target, 'verify-artifacts' ) ) )
	) {
		// Cheap preflight: with no baseline, no source capture and no
		// --pixel-live there is nothing to diff — do not pay for a capture.
		console.warn( '\u26a0 Pixel: no baseline under verify-artifacts \u2014 record one with --pixel-baseline. The gate is NOT a pass.' );
		if ( options.strictPixel ) {
			process.exitCode = 1;
		}
		record( 'pixel parity', 'skip', 'no baseline or source screenshots' );
	} else if ( options.pixel ) {
		const artifacts = join( options.target, 'verify-artifacts' );
		const masks = resolvePixelMasks( profile.verify, options.pixelMask );
		const pixelModes =
			options.pixelMode === 'both'
				? [ 'light', 'dark' ]
				: [ options.pixelMode === 'dark' ? 'dark' : 'light' ];
		const multiMode = pixelModes.length > 1;
		await mkdir( artifacts, { recursive: true } ).catch( () => {} );
		// A site whose source cannot be reached opts into the build-vs-build
		// comparison; everyone else gets parity (the only comparison that can prove
		// fidelity). The two are DIFFERENT gates with their own policies.
		const preferBuildBaseline = profile.verify?.pixel?.baseline === 'build';
		const seamExists = options.pixelLive === true || ( await hasSourceSeam( artifacts ) );
		// `--strict-pixel` is the CLI override: it force-enables blocking, which is
		// what its name has always promised. The profile still decides the default.
		const flagPolicy = options.strictPixel ? 'gate' : undefined;
		const parityPolicy = resolveGateMode( 'pixel parity', profile.verify, { hasSourceSeam: seamExists }, flagPolicy );
		const regressionPolicy = resolveGateMode( 'pixel regression', profile.verify, {}, flagPolicy );
		for ( const resolution of [ parityPolicy, regressionPolicy ] ) {
			if ( resolution.mode === 'advisory' ) {
				console.warn( `\u2139 Pixel: running as ADVISORY \u2014 ${ gateNote( resolution ) }. Findings are reported, not enforced.` );
			}
		}
		// Per-origin stats: a SOURCE comparison is parity, a BASELINE comparison is
		// regression, and they are recorded as separate scorecard lines.
		const pixelStats = {
			source: { compared: 0, fail: 0, warn: 0 },
			baseline: { compared: 0, fail: 0, warn: 0 },
		};
		let recorded = 0;
		for ( const colorMode of pixelModes ) {
			const suffix = multiMode ? `-${ colorMode }` : '';
			let captured;
			try {
				captured = await captureDist( join( options.target, 'dist' ), DEFAULT_GEOMETRY_VIEWPORTS, { masks, mode: colorMode } );
			} catch ( error ) {
				fail( `Pixel capture failed — ${ error instanceof Error ? error.message : error }` );
			}
			// Baseline update mode needs a second capture of the SAME build: if two
			// captures disagree the page is non-deterministic and a baseline would
			// encode noise as truth.
			const second = options.pixelBaseline
				? await captureDist( join( options.target, 'dist' ), DEFAULT_GEOMETRY_VIEWPORTS, { masks, mode: colorMode } )
				: undefined;
			for ( const viewport of DEFAULT_GEOMETRY_VIEWPORTS ) {
				const build = captured.get( viewport.name );
				const label = `source-${ viewport.name }${ suffix }`;
				if ( options.pixelBaseline ) {
					const again = second?.get( viewport.name );
					if ( again ) {
						const noise = comparePngBuffers( build.png, again.png, {
							maxDiffRatio: Number( options.pixelMaxDiff ?? 0.001 ),
						} );
						if ( noise.verdict === 'fail' ) {
							console.warn(
								`\u2717 Pixel baseline @ ${ viewport.name } [${ colorMode }]: two captures of the SAME build differ by ${ ( noise.diffRatio * 100 ).toFixed( 3 ) }% — capture is non-deterministic, baseline not written. Mask the dynamic region with --pixel-mask.`
							);
							process.exitCode = 1;
							continue;
						}
					}
					await writeFile( join( artifacts, `baseline-${ viewport.name }${ suffix }.png` ), build.png ).catch( () => {} );
					recorded++;
					continue;
				}
				// Suffixed name first; the unsuffixed name is the light-mode legacy.
				// PREFER the SOURCE capture: `--pixel` is the parity gate, and letting a
				// recorded regression baseline shadow it silently downgrades the run to
				// build-vs-build — which then reports SSIM 1.0000 and hides real drift
				// (virtuallyjamaica, 2026-11-11). The baseline is the fallback for sites
				// whose source cannot be reached, and `verify.pixel.baseline: build`
				// reverses the preference deliberately.
				const seamShot =
					( await readArtifact( artifacts, label ) ) ??
					( colorMode === 'light' ? await readArtifact( artifacts, `source-${ viewport.name }` ) : undefined );
				const regressionShot =
					( await readArtifact( artifacts, `baseline-${ viewport.name }${ suffix }` ) ) ??
					( colorMode === 'light' ? await readArtifact( artifacts, `baseline-${ viewport.name }` ) : undefined );
				const preferred = preferBuildBaseline ? regressionShot : seamShot;
				const fallback = preferBuildBaseline ? seamShot : regressionShot;
				const chosen = preferred ?? fallback;
				const origin = preferred ? ( preferBuildBaseline ? 'baseline' : 'source' ) : preferBuildBaseline ? 'source' : 'baseline';
				let source;
				if ( chosen ) {
					source = Buffer.from( chosen.data, 'base64' );
				} else if ( options.pixelLive ) {
					try {
						source = ( await capturePage( { url: profile.url, viewport, masks, mode: colorMode } ) ).png;
					} catch ( error ) {
						console.warn( `\u26a0 Pixel: live source capture failed @ ${ viewport.name } [${ colorMode }] — ${ error instanceof Error ? error.message : error }` );
					}
				}
				if ( ! source ) {
					console.warn(
						`\u26a0 Pixel: no comparison image for ${ viewport.name } [${ colorMode }] \u2014 run \`verify --pixel-record-source\` (the parity seam), drop verify-artifacts/${ label }.png (at ${ viewport.width }\u00d7${ viewport.height }), or pass --pixel-live.`
					);
					continue;
				}
				let result = comparePngBuffers( source, build.png, {
					threshold: Number( options.pixelThreshold ?? 0.1 ),
					maxDiffRatio: Number( options.pixelMaxDiff ?? 0.001 ),
					minSsim: Number( options.pixelMinSsim ?? 0.98 ),
					includeDiff: true,
				} );
				// One retry on failure: a lazy image or a font swap can land late even
				// after settle. Re-capture before calling it a regression — a real
				// change fails twice.
				if ( result.verdict === 'fail' ) {
					const retry = await captureDist( join( options.target, 'dist' ), DEFAULT_GEOMETRY_VIEWPORTS, {
						masks,
						mode: colorMode,
					} ).catch( () => undefined );
					const retried = retry?.get( viewport.name );
					if ( retried ) {
						const secondPass = comparePngBuffers( source, retried.png, {
							threshold: Number( options.pixelThreshold ?? 0.1 ),
							maxDiffRatio: Number( options.pixelMaxDiff ?? 0.001 ),
							minSsim: Number( options.pixelMinSsim ?? 0.98 ),
							includeDiff: true,
						} );
						if ( secondPass.verdict !== 'fail' ) {
							console.log( `  ${ viewport.name } [${ colorMode }]: first capture differed, re-capture matched — treating as transient.` );
							result = secondPass;
						}
					}
				}
				const stat = pixelStats[ origin ];
				const resolution = origin === 'baseline' ? regressionPolicy : parityPolicy;
				const advisory = resolution.mode === 'advisory';
				stat.compared++;
				const mark = result.verdict === 'fail' ? '\u2717' : result.verdict === 'warn' ? '\u26a0' : '\u2713';
				const verdictLabel =
					advisory && result.verdict === 'fail'
						? 'FAIL \u00b7 advisory, does not fail the run'
						: result.verdict.toUpperCase();
				const kind = origin === 'baseline' ? 'Pixel regression' : 'Pixel parity';
				console.log(
					`${ mark } ${ kind } @ ${ viewport.name } [${ colorMode }] (${ origin }): ${ ( result.diffRatio * 100 ).toFixed( 3 ) }% pixels differ, SSIM ${ result.ssim.toFixed( 4 ) } — ${ verdictLabel }`
				);
				for ( const reason of result.reasons ) {
					console.log( `  ${ reason }` );
				}
				const diff = encodeDiff( result );
				if ( diff ) {
					await writeFile( join( artifacts, `pixel-diff-${ viewport.name }${ suffix }.png` ), diff ).catch( () => {} );
				}
				if ( result.verdict === 'fail' ) {
					stat.fail++;
					if ( ! advisory ) {
						process.exitCode = 1;
					}
				} else if ( result.verdict === 'warn' ) {
					stat.warn++;
				}
			}
		}
		if ( recorded > 0 ) {
			console.log( `\u2713 Pixel baseline: recorded ${ recorded } capture(s) under ${ join( options.target, 'verify-artifacts' ) }.` );
		}
		const comparedTotal = pixelStats.source.compared + pixelStats.baseline.compared;
		const failureTotal = pixelStats.source.fail + pixelStats.baseline.fail;
		if ( comparedTotal === 0 && recorded === 0 ) {
			console.warn( '\u26a0 Pixel: nothing was compared (no source screenshots). The gate is NOT a pass.' );
			if ( options.strictPixel ) {
				process.exitCode = 1;
			}
		} else if ( comparedTotal > 0 && failureTotal === 0 ) {
			console.log( `\u2713 Pixel: ${ comparedTotal } capture(s) within tolerance.` );
		}
		// One scorecard line per comparison KIND, so a build-vs-build diff can never
		// be read as parity — the distinction the baseline-review discipline rests on.
		for ( const [ origin, gateName, resolution ] of [
			[ 'source', 'pixel parity', parityPolicy ],
			[ 'baseline', 'pixel regression', regressionPolicy ],
		] ) {
			const stat = pixelStats[ origin ];
			if ( stat.compared === 0 ) {
				continue;
			}
			const status =
				stat.fail > 0
					? resolution.mode === 'advisory'
						? 'advisory'
						: 'fail'
					: stat.warn > 0
						? 'warn'
						: 'pass';
			record(
				gateName,
				status,
				`${ stat.compared } capture(s) (${ pixelModes.join( '+' ) }), ${ stat.fail } fail, ${ stat.warn } warn`,
				gateNote( resolution )
			);
		}
		if ( comparedTotal === 0 ) {
			if ( recorded > 0 ) {
				record( 'pixel parity', 'skip', `baseline recorded (${ recorded } capture(s))` );
			} else {
				record( 'pixel parity', 'skip', 'no baseline or source screenshots' );
			}
		}
	}

	// Colour system (chrome + page surface): the computed background/text of
	// body, header and footer, diffed with CIEDE2000. The token block proves the
	// CSS carries the colours; this proves the browser RENDERS them.
	if ( options.colors && ! profile.colors ) {
		console.warn( '\u26a0 Colour system: no baseline on the profile — run `analyze <url> --colors --write <profile>`.' );
		record( 'colour system', 'skip', 'no baseline (analyze --colors)' );
	}
	if ( options.colors && profile.colors && ! ( await browserAvailable() ) ) {
		console.warn( '\u26a0 Colour system: skipped \u2014 Playwright/Chromium is not available in this environment.' );
		record( 'colour system', 'skip', 'browser unavailable' );
	} else if ( options.colors && profile.colors ) {
		const modes = parseColorModes( options.colorsModes );
		const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
		// Measure the same regions the baseline recorded — including the band
		// anchors (`band:home`) — so a band surface that stopped rendering is a
		// reported deviation, not a silent skip.
		const bandNames = [
			...new Set(
				Object.values( profile.colors ).flatMap( ( regions ) =>
					Object.keys( regions ).filter( ( name ) => name.startsWith( 'band:' ) )
				)
			),
		];
		const regions = [
			...DEFAULT_COLOR_REGIONS,
			// `descendantFill`: the source baseline was measured that way, so the
			// build must be too — a rebuilt band's surface can sit on the wrap or on
			// a child layer, and a gradient has no `background-color` at all.
			...bandNames.map( ( name ) => ( {
				name,
				// Built bands carry `data-section-id`, not `id`, and a builder hash
				// cannot be a CSS identifier anyway — `builtBandSelectors` is the one
				// place that decides how a rebuilt band is addressed.
				selectors: builtBandSelectors( name.slice( 5 ) ),
				descendantFill: true,
			} ) ),
		];
		let builtColors;
		let builtResolutions = {};
		try {
			const built = await measureRegionColorsDetailed( { url: served.url, modes, regions, effective: true } );
			builtColors = built.modes;
			builtResolutions = built.resolutions;
		} catch ( error ) {
			fail( `Colour measurement failed — ${ error instanceof Error ? error.message : error }` );
		} finally {
			served.server.close();
		}
		// A region that resolved to an EMPTY element on either side measures
		// nothing, and every metric on it is skipped — a blind spot, not a pass.
		const unresolved = unresolvedChromeRegions( builtResolutions );
		for ( const finding of unresolved ) {
			console.warn(
				`\u26a0 Colour: ${ finding.region } resolved to ${ finding.reason === 'missing' ? 'no element' : finding.reason === 'empty' ? 'an element with no box' : 'an element with no text' } in the build \u2014 its metrics are skipped, so this gate has no opinion on it.`
			);
		}
		if ( unresolved.length > 0 && options.strictColors ) {
			process.exitCode = 1;
		}
		const report = compareRegionColorModes( profile.colors, builtColors, {
			warnAt: Number( options.colorsWarn ?? 3 ),
			failAt: Number( options.colorsFail ?? 6 ),
		} );
		const failures = report.deviations.filter( ( deviation ) => deviation.severity === 'fail' );
		for ( const deviation of [ ...failures, ...report.deviations.filter( ( d ) => d.severity === 'warn' ) ] ) {
			const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
			const metric = deviation.deltaE === null ? '' : ` (\u0394E00 ${ deviation.deltaE })`;
			// An ink palette deviation names the SHARE it speaks for: a lost 8%
			// caption and a lost 40% body are not the same finding.
			const share = deviation.share === undefined ? '' : ` (${ Math.round( deviation.share * 100 ) }% of text)`;
			console.warn(
				`${ mark } Colour [${ deviation.mode }]: ${ deviation.region } ${ deviation.metric } \u2014 source ${ deviation.expected }${ share }, build ${ deviation.actual }${ metric }`
			);
		}
		for ( const region of report.missing ) {
			console.warn( `\u26a0 Colour: ${ region } exists in the source baseline but not in the build (dropped chrome, scheme or markup change).` );
		}
		if ( report.skipped.length > 0 ) {
			// Name them. "N skipped" hides WHERE the gate has no opinion — and a
			// gradient the source measured flat (a `::before` overlay is invisible to
			// a computed-style read) is the common case.
			const named = report.skipped.slice( 0, 8 ).join( ', ' );
			const more = report.skipped.length > 8 ? `, \u2026 +${ report.skipped.length - 8 }` : '';
			console.log( `  colour: ${ report.skipped.length } surface(s) not comparable (transparent, or a gradient against a flat source): ${ named }${ more }` );
		}
		if ( report.unimplemented.length > 0 ) {
			console.log(
				`  colour: ${ report.unimplemented.join( ', ' ) } not compared \u2014 the source defines no such scheme (a build-side dark theme is an addition, not a parity regression).`
			);
		}
		if ( failures.length > 0 || ( options.strictColors && report.missing.length > 0 ) ) {
			process.exitCode = 1;
		}
		if ( report.deviations.length === 0 && report.missing.length === 0 ) {
			console.log( `\u2713 Colour system: ${ report.compared } surface metric(s) across ${ modes.join( '+' ) } within \u0394E00 ${ options.colorsWarn ?? 3 }.` );
		}
			record(
			'colour system',
			failures.length > 0 ? 'fail' : report.deviations.length > 0 || report.missing.length > 0 ? 'warn' : 'pass',
			`${ report.compared } surface metric(s) (${ modes.join( '+' ) }), ${ report.deviations.length } drift, ${ report.missing.length } missing${ report.unimplemented.length > 0 ? `, ${ report.unimplemented.join( '/' ) } n/a (source has none)` : '' }${ unresolved.length > 0 ? `, ${ unresolved.length } unresolved` : '' }`
		);
	}

	// Font render (Proposal 140 follow-up): the coverage gate reads what the
	// localizer recorded; this proves the built page's icon markers have a
	// usable face in a real browser. A missing face still gives the element a
	// computed `font-family`, so only `document.fonts.check` can tell the two
	// apart. Browser-backed, like the other Playwright gates.
	if ( options.fonts && indexHtml && ! ( await browserAvailable() ) ) {
		console.warn( '\u26a0 Font render: skipped \u2014 Playwright/Chromium is not available in this environment.' );
		record( 'font render', 'skip', 'browser unavailable' );
	} else if ( options.fonts && indexHtml ) {
		const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
		let fontRender;
		try {
			fontRender = await measureIconFonts( { url: served.url } );
		} catch ( error ) {
			fail( `Font render measurement failed \u2014 ${ error instanceof Error ? error.message : error }` );
		} finally {
			served.server.close();
		}
		if ( fontRender.missing.length === 0 ) {
			console.log( `\u2713 Font render: ${ fontRender.checked } icon marker(s) checked; every referenced icon family has a usable face.` );
			record( 'font render', 'pass', `${ fontRender.checked } icon marker(s)` );
		} else {
			for ( const entry of fontRender.missing ) {
				console.warn(
					`\u2717 Font render: ${ entry.family } has no usable face \u2014 ${ entry.elements } marker(s), e.g. ${ entry.sampleClass }${ entry.glyph ? ` (glyph ${ JSON.stringify( entry.glyph ) })` : '' }.`
				);
			}
			if ( options.strictFonts ) {
				process.exitCode = 1;
			}
			record(
				'font render',
				options.strictFonts ? 'fail' : 'warn',
				`${ fontRender.missing.length } family/families without a face`
			);
		}
	}

	// The OPENED mobile menu: a chrome STATE the colour gate cannot see (that
	// one measures 1440px at rest). The profile carries the source's panel
	// (`analyze --geometry` → `chrome.mobileNav`); the build is measured the
	// same way, so the diff is like-for-like. Contrast alone would NOT catch
	// this: white links on virtuallyjamaica's red hero measure 4.57:1.
	if ( options.chrome ) {
		const expectedNav = profile.design?.chrome?.mobileNav;
		if ( ! expectedNav ) {
			console.log( '  Mobile menu: not measured on the source \u2014 run `analyze --geometry --write` to record it.' );
			record( 'mobile menu', 'skip', 'no measured fact (analyze --geometry)' );
		} else if ( ! ( await browserAvailable() ) ) {
			console.warn( '\u26a0 Mobile menu: skipped \u2014 Playwright/Chromium is not available in this environment.' );
			record( 'mobile menu', 'skip', 'browser unavailable' );
		} else {
			const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
			let actualNav;
			try {
				actualNav = await measureMobileNav( { url: served.url } );
			} catch ( error ) {
				fail( `Mobile-menu measurement failed — ${ error instanceof Error ? error.message : error }` );
			} finally {
				served.server.close();
			}
			const report = compareMobileNav( expectedNav, actualNav, {
				warnAt: Number( options.colorsWarn ?? 3 ),
				failAt: Number( options.colorsFail ?? 6 ),
			} );
			const failed = report.deviations.filter( ( deviation ) => deviation.severity === 'fail' );
			for ( const deviation of [ ...failed, ...report.deviations.filter( ( d ) => d.severity === 'warn' ) ] ) {
				const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
				const metric = deviation.deltaE === null ? '' : ` (\u0394E00 ${ deviation.deltaE })`;
				console.warn(
					`${ mark } Mobile menu: ${ deviation.fact } \u2014 source ${ deviation.expected ?? '\u2014' }, build ${ deviation.actual ?? '\u2014' }${ metric }${ deviation.note ? ` \u2014 ${ deviation.note }` : '' }`
				);
			}
			for ( const skipped of report.skipped ) {
				console.log( `  mobile menu: ${ skipped } not compared` );
			}
			if ( failed.length > 0 ) {
				process.exitCode = 1;
			}
			if ( report.deviations.length === 0 ) {
				console.log( `\u2713 Mobile menu: the opened panel keeps the source's surface and ink (${ report.compared } metric(s)).` );
			}
			record(
				'mobile menu',
				failed.length > 0 ? 'fail' : report.deviations.length > 0 ? 'warn' : 'pass',
				`${ report.compared } metric(s), ${ report.deviations.length } drift`
			);
		}

		// The header BOX: does the source constrain its brand/nav row to a
		// container, and does the build reproduce that container's cap and
		// gutter? The reported drift was "the logo is on the left, the header
		// should be boxed and not full width" — invisible at 1440 on a source
		// with a 1670px cap, obvious at 1920, where the build stretched.
		if ( profile.design?.chrome?.geometry ) {
			if ( ! ( await browserAvailable() ) ) {
				console.warn( '\u26a0 Header box: skipped \u2014 Playwright/Chromium is not available in this environment.' );
				record( 'header box', 'skip', 'browser unavailable' );
			} else {
				const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
				let actualBox;
				try {
					actualBox = await measureChromeGeometry( { url: served.url } );
				} catch ( error ) {
					fail( `Header-box measurement failed \u2014 ${ error instanceof Error ? error.message : error }` );
				} finally {
					served.server.close();
				}
				const boxReport = compareChromeGeometry( profile.design.chrome.geometry, actualBox );
				const failed = boxReport.deviations.filter( ( deviation ) => deviation.severity === 'fail' );
				for ( const deviation of [ ...failed, ...boxReport.deviations.filter( ( d ) => d.severity === 'warn' ) ] ) {
					const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
					console.warn(
						`${ mark } Header box: ${ deviation.fact } \u2014 source ${ deviation.expected ?? '\u2014' }, build ${ deviation.actual ?? '\u2014' }${ deviation.note ? ` \u2014 ${ deviation.note }` : '' }`
					);
				}
				for ( const skipped of boxReport.skipped ) {
					console.log( `  header box: ${ skipped } not compared` );
				}
				if ( failed.length > 0 ) {
					process.exitCode = 1;
				}
				if ( boxReport.deviations.length === 0 ) {
					console.log( `\u2713 Header box: the build keeps the source\u2019s container cap and gutter (${ boxReport.compared } metric(s)).` );
				}
				record(
					'header box',
					failed.length > 0 ? 'fail' : boxReport.deviations.length > 0 ? 'warn' : 'pass',
					`${ boxReport.compared } metric(s), ${ boxReport.deviations.length } drift`
				);
			}
		} else {
			console.log( '  Header box: not measured on the source \u2014 run `analyze --geometry --write` to record it.' );
			record( 'header box', 'skip', 'no measured fact (analyze --geometry)' );
		}

		// The footer's BRAND ROW: does the build put the logo and the social icons
		// where the source does? virtuallyjamaica's footer right-aligns the mark;
		// a rebuild that stacks it under the icons matches every colour and still
		// reads wrong.
		const footerExpected = profile.design?.chrome?.footerBrand;
		if ( footerExpected && profile.design?.chrome?.social?.length ) {
			if ( ! ( await browserAvailable() ) ) {
				console.warn( '\u26a0 Footer brand: skipped \u2014 Playwright/Chromium is not available in this environment.' );
				record( 'footer brand', 'skip', 'browser unavailable' );
			} else {
				const served = await serveDir( await builtStaticRoot( join( options.target, 'dist' ) ) );
				let actualFooter;
				try {
					actualFooter = await measureFooterBrand( { url: served.url } );
				} catch ( error ) {
					fail( `Footer-brand measurement failed \u2014 ${ error instanceof Error ? error.message : error }` );
				} finally {
					served.server.close();
				}
				const footerReport = compareFooterBrand( footerExpected, actualFooter );
				const footerFailed = footerReport.deviations.filter( ( deviation ) => deviation.severity === 'fail' );
				for ( const deviation of [ ...footerFailed, ...footerReport.deviations.filter( ( d ) => d.severity === 'warn' ) ] ) {
					const mark = deviation.severity === 'fail' ? '\u2717' : '\u26a0';
					console.warn(
						`${ mark } Footer brand: ${ deviation.fact } \u2014 source ${ deviation.expected ?? '\u2014' }, build ${ deviation.actual ?? '\u2014' }${ deviation.note ? ` \u2014 ${ deviation.note }` : '' }`
					);
				}
				for ( const skipped of footerReport.skipped ) {
					console.log( `  footer brand: ${ skipped } not compared` );
				}
				if ( footerFailed.length > 0 ) {
					process.exitCode = 1;
				}
				if ( footerReport.deviations.length === 0 ) {
					console.log( `\u2713 Footer brand: the logo and social icons keep the source\u2019s positions (${ footerReport.compared } metric(s)).` );
				}
				record(
					'footer brand',
					footerFailed.length > 0 ? 'fail' : footerReport.deviations.length > 0 ? 'warn' : 'pass',
					`${ footerReport.compared } metric(s), ${ footerReport.deviations.length } drift`
				);
			}
		}
	}

	if ( options.visual ) {
		// The vision layer (118 §4) — advisory unless --strict-visual; never
		// downgrades a parity failure, and stays out of the scorecard (it is
		// non-deterministic and needs credentials).
		await runVisualVerify( profile, options );
	}

	printGateScorecard( gates );
}

const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/** Boot the built site with `astro preview` (detached — survives the CLI). */
function servePreview( target, port ) {
	const bin = join( target, 'node_modules', 'astro', 'bin', 'astro.mjs' );
	const child = spawn( process.execPath, [ bin, 'preview', '--port', String( port ) ], {
		cwd: target,
		detached: true,
		stdio: 'ignore',
		windowsHide: true,
	} );
	child.unref();
	console.log( `\u27a1 Preview server started on http://localhost:${ port } (astro preview) — stop it by killing the process on that port.` );
}

/**
 * The visual comparison (118 §4): source + built screenshots through a
 * vision model. Sources: NVOOS_FORGE_CAPTURE_URL (source only — a remote
 * endpoint cannot reach the local build) and dropped artifacts under
 * <target>/verify-artifacts/<label>-{source,built}.{png,jpg,webp}.
 * Advisory by default; --strict-visual gates on the --min-fidelity score.
 */
async function runVisualVerify( profile, options ) {
	const config = await resolveVisionConfig();
	if ( ! config ) {
		if ( options.strictVisual ) {
			fail( '--strict-visual needs a vision model: set NVOOS_FORGE_VISION_BASE_URL / NVOOS_FORGE_VISION_KEY / NVOOS_FORGE_VISION_MODEL, or run a local Ollama daemon (autodetected on 127.0.0.1:11434).' );
		}
		console.log(
			'\u26a0 Visual verify skipped: no vision model. Set NVOOS_FORGE_VISION_* or start Ollama (autodetected at 127.0.0.1:11434, override with NVOOS_FORGE_OLLAMA_URL).'
		);
		return;
	}
	if ( ! process.env.NVOOS_FORGE_VISION_KEY ) {
		console.log( `  vision: local Ollama at ${ config.baseUrl } (${ config.model })` );
	}

	const target = options.target;
	const host = ( () => { try { return new URL( String( profile.url ) ).hostname; } catch { return ''; } } )();
	const bareHost = host.replace( /^www\./, '' );
	const label = slugify( profile.name ?? ( bareHost || 'site' ) );
	const dir = join( target, 'verify-artifacts' );
	const sourceLabel = `${ label }-source`;
	const builtLabel = `${ label }-built`;
	await mkdir( dir, { recursive: true } );

	// 1. Source screenshot: the capture endpoint when configured, else a
	//    dropped artifact.
	let source = undefined;
	const endpoint = captureEndpoint();
	if ( endpoint ) {
		source = await captureRemote( endpoint, String( profile.url ), sourceLabel );
	}
	source = source ?? await readArtifact( dir, sourceLabel );

	// 2. Built screenshot: a dropped artifact (the endpoint cannot reach
	//    localhost). --serve boots the preview so the operator can capture.
	let built = await readArtifact( dir, builtLabel );
	if ( ! built && options.serve ) {
		servePreview( target, Number( options.serve ?? 4173 ) );
	}
	if ( ! source || ! built ) {
		const missing = [];
		if ( ! source ) {
			missing.push( `${ sourceLabel }.png` );
		}
		if ( ! built ) {
			missing.push( `${ builtLabel }.png` );
		}
		console.log( `\u26a0 Visual verify needs screenshots: drop ${ missing.join( ', ' ) } in ${ dir } (${ options.serve ? 'the preview server is running,' : 'pass --serve <port> to boot the built site,' } set NVOOS_FORGE_CAPTURE_URL to auto-capture the source).` );
		const waitSeconds = Number( options.wait ?? 90 );
		console.log( `   Polling for the artifacts (${ waitSeconds }s)…` );
		const deadline = Date.now() + waitSeconds * 1000;
		while ( Date.now() < deadline ) {
			await sleep( 2000 );
			source = source ?? await readArtifact( dir, sourceLabel );
			built = await readArtifact( dir, builtLabel );
			if ( source && built ) {
				break;
			}
		}
	}
	if ( ! source || ! built ) {
		if ( options.strictVisual ) {
			fail( 'Visual verify could not obtain both screenshots (--strict-visual).' );
		}
		console.log( '\u26a0 Both screenshots were not available — the visual comparison did not run (advisory).' );
		return;
	}

	// 3. The vision comparison (one request, both images, data URLs).
	console.log( '\u27a1 Vision model comparing the source and built screenshots…' );
	const outcome = await visionCompare( config, source, built );
	if ( ! outcome.ok ) {
		console.warn( `\u26a0 Vision comparison failed: ${ outcome.error }` );
		if ( options.strictVisual ) {
			fail( 'Vision comparison failed (--strict-visual).' );
		}
		return;
	}
	const verdict = outcome.verdict;
	const fidelity = typeof verdict.fidelity === 'number' ? verdict.fidelity : null;
	if ( fidelity === null ) {
		console.warn( '\u26a0 The model returned no numeric fidelity — see the audit report.' );
	} else {
		console.log( `\u2713 Visual fidelity: ${ fidelity }/100` );
	}
	const divergences = Array.isArray( verdict.divergences ) ? verdict.divergences : [];
	for ( const divergence of divergences ) {
		const area = divergence && divergence.area ? divergence.area : 'general';
		const severity = divergence && divergence.severity ? divergence.severity : 'low';
		const note = divergence && divergence.note ? divergence.note : '';
		console.log( `  - [${ severity }] ${ area }: ${ note }` );
	}
	if ( typeof verdict.summary === 'string' && verdict.summary ) {
		console.log( `  summary: ${ verdict.summary }` );
	}
	await writeFile(
		join( dir, 'visual-audit.json' ),
		`${ JSON.stringify( { generatedAt: new Date().toISOString(), sourceUrl: profile.url, fidelity, verdict }, null, '\t' ) }\n`,
		'utf8'
	);
	console.log( `  audit: ${ join( dir, 'visual-audit.json' ) }` );

	// 4. The gate — strict mode only.
	if ( options.strictVisual ) {
		const min = Number( options.minFidelity ?? 70 );
		if ( fidelity === null || fidelity < min ) {
			console.error( `\u26a0 Visual fidelity ${ fidelity === null ? 'n/a' : fidelity } below the ${ min } gate — FAIL` );
			process.exitCode = 1;
		}
	}

	// Proposal 228 — also produce the per-band review report from the same
	// core, so `verify --visual` and `forge review` share one workflow. The
	// vision result above still gates on `--strict-visual`; the review is
	// written alongside it (advisory).
	try {
		const { report } = await runReview( {
			profile,
			targetDir: target,
			sourceUrl: String( profile.url ),
			noCapture: ! options.serve,
		} );
		await writeFile( join( dir, 'review.json' ), `${ JSON.stringify( report, null, '\t' ) }\n`, 'utf8' );
		console.log( `  review: ${ join( dir, 'review.json' ) }` );
	} catch {
		// advisory — the visual comparison above already ran
	}
}

/**
 * `forge review` — the visual review (Proposal 228):
 * structural band coverage → capture → rubric → motion → report.
 *
 * Advisory by default; `--strict --min-score` gates (exit 1). Structural
 * checks always run (no model, no browser); a missing Playwright/model
 * degrades the report to structural-only.
 */
async function runReviewCommand( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const target = options.target;
	const minScore = Number( options.minScore ?? profile.review?.minScore ?? 0.7 );
	const viewports = options.viewports
		? String( options.viewports )
			.split( ',' )
			.map( ( v ) => v.trim() )
			.filter( Boolean )
		: undefined;

	console.log( `\u25b6 Review: ${ profile.name ?? profile.url } (${ target })` );
	const { report } = await runReview( {
		profile,
		targetDir: target,
		sourceUrl: options.source,
		viewports,
		motion: Boolean( options.motion ),
		noCapture: options.capture === false,
	} );

	// Structural findings (the deterministic half — always present).
	const structuralFails = report.structural.filter( ( f ) => f.severity === 'fail' );
	const structuralWarns = report.structural.filter( ( f ) => f.severity === 'warn' );
	if ( structuralFails.length > 0 || structuralWarns.length > 0 ) {
		console.log( '\u2717 Structural findings:' );
		for ( const finding of [ ...structuralFails, ...structuralWarns ] ) {
			console.log( `  - [${ finding.severity }] ${ finding.kind }: ${ finding.note }` );
		}
	} else {
		console.log( '\u2713 Structural: every expected band is present.' );
	}

	// Per-band rubric matrix.
	const scored = report.bands.filter( ( b ) => b.criteria.length > 0 );
	if ( scored.length > 0 ) {
		console.log( `\n\u2713 Rubric scores (${ report.visionUsed ? 'vision' : 'structural only' }):` );
		for ( const band of report.bands ) {
			const score = band.criteria.length > 0 ? band.score.toFixed( 2 ) : 'n/a';
			console.log( `  ${ band.name } [${ band.viewport }] — ${ score }${ band.present ? '' : ' (missing)' }` );
			for ( const defect of namedDefects( band ) ) {
				console.log( `    \u2022 ${ defect }` );
			}
		}
	}

	// Motion verdicts.
	if ( report.motion.length > 0 ) {
		console.log( '\n\u25b6 Motion:' );
		for ( const verdict of report.motion ) {
			const line = verdict.note
				? verdict.note
				: `band '${ verdict.band }': sourceAnimated=${ verdict.sourceAnimated } present=${ verdict.present }`;
			console.log( `  ${ line }` );
		}
	}

	// Proposal 230 §9.6 — the design <-> build CLASS-SET DIFF: the rendered source
	// page’s class names vs the built page’s. Missing CHROME/overlay elements
	// (a live-refresh pill, a feed-state line, a disclaimer) are small; their
	// classes are a deterministic candidate list. ADVISORY (warn) by design.
	if ( options.classDiff ) {
		const sourceUrl = options.source ?? profile.url;
		if ( ! sourceUrl ) {
			console.warn( '⚠ Class-set diff: no source URL (pass --source <url> or set profile.url).' );
		} else if ( ! ( await browserAvailable() ) ) {
			console.warn( '⚠ Class-set diff: skipped — Playwright/Chromium is not available.' );
		} else {
			const served = await serveDir( await builtStaticRoot( join( target, 'dist' ) ) );
			try {
				const diff = await diffRenderedClassSets( {
					sourceUrl: String( sourceUrl ),
					builtUrl: served.url,
					viewport: { width: 1440, height: 900 },
					ignore: Array.isArray( profile.review?.classDiffIgnore ) ? profile.review.classDiffIgnore : undefined,
				} );
				if ( ! diff ) {
					console.warn( '⚠ Class-set diff: could not load both pages.' );
				} else {
					const findings = classSetFindings( diff );
					report.structural.push( ...findings );
					const outPath = join( options.out ?? join( target, 'review-artifacts' ), 'class-set-diff.json' );
					await mkdir( options.out ?? join( target, 'review-artifacts' ), { recursive: true } );
					await writeFile( outPath, `${ JSON.stringify( diff, null, '	' ) }
`, 'utf8' );
					if ( diff.missing.length === 0 ) {
						console.log( `✓ Class-set diff: the build emits every one of the ${ diff.sourceCount } source class name(s).` );
					} else {
						console.warn( `⚠ Class-set diff: ${ diff.missing.length } source class(es) absent from the build (${ diff.builtCount } built tokens).` );
						for ( const entry of diff.missing.slice( 0, 30 ) ) {
							console.warn( `  - ${ entry.name } ×${ entry.count }` );
						}
						if ( diff.missing.length > 30 ) {
							console.warn( `  … ${ diff.missing.length - 30 } more; see ${ outPath }` );
						}
					}
				}
			} finally {
				await served.server.close();
			}
		}
	}

	// Report writers.
	const outDir = options.out ?? join( target, 'review-artifacts' );
	await mkdir( outDir, { recursive: true } );
	await writeFile( join( outDir, 'review.json' ), `${ JSON.stringify( report, null, '\t' ) }\n`, 'utf8' );
	await writeFile( join( outDir, 'review.md' ), renderReviewMarkdown( report ), 'utf8' );
	console.log( `\n  report: ${ join( outDir, 'review.json' ) }` );
	console.log( `  report: ${ join( outDir, 'review.md' ) }` );

	// Baseline regression.
	if ( options.baseline ) {
		const previous = JSON.parse( await readFile( options.baseline, 'utf8' ) );
		const regs = regressions( previous, report.bands, minScore );
		if ( regs.length > 0 ) {
			console.warn( `\u26a0 Regressions vs baseline:` );
			for ( const r of regs ) {
				console.warn( `  - ${ r }` );
			}
		} else {
			console.log( '\u2713 No regressions vs baseline.' );
		}
	}

	// Gate.
	if ( options.strict ) {
		const failing = structuralFails.length > 0
			|| ( report.score !== null && report.score < minScore );
		if ( failing ) {
			console.error( `\u26a0 Review below the bar (${ report.score === null ? 'n/a' : report.score.toFixed( 2 ) } < ${ minScore }) — FAIL` );
			process.exitCode = 1;
		}
	}
}

/**
 * `forge review --loop` — the systematic, recursive parity loop (Proposal 230 §3).
 *
 * Runs the fixed cycle: MEASURE (the visual contract + per-band SSIM) → DIFF
 * (math gate) → TRIAGE (names the next fix; advisory) → NARROW (pass 2+
 * re-measures only failing bands) → SCORE, until it converges, stops improving,
 * or hits the pass cap. Writes `parity-pass-N.json` per pass to the out dir so
 * the loop is auditable.
 *
 * Advisory unless `--strict`: a band below the SSIM bar or a contract delta is
 * a named finding with its number, never a vague "looks off".
 */
async function runParityLoopCommand( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const target = options.target;
	const contract = profile.parity;
	const contractPages = contract?.pages ? Object.keys( contract.pages ) : [];
	if ( ! contract || ( ( ! Array.isArray( contract.targets ) || contract.targets.length === 0 ) && contractPages.length === 0 ) ) {
		console.warn(
			'\u26a0 No `parity` contract on the profile — add a `parity: { targets: [...] }` block (padding/gap/radius/overlay) to enable the loop. Falling back to the review.'
		);
		return runReviewCommand( profileRef, options );
	}
	const sourceUrl = options.source ?? profile.url;
	const outDir = options.out ?? join( target, 'review-artifacts' );
	await mkdir( outDir, { recursive: true } );
	const viewportNames = options.viewports
		? String( options.viewports ).split( ',' ).map( ( v ) => v.trim() ).filter( Boolean )
		: contract.viewports ?? [ 'desktop' ];

	// The band list to SSIM is the review's expected inventory (the design's
	// own band names/selectors); absent → the contract's own targets.
	const reviewBands = ( profile.review?.bands ?? [] ).map( ( band ) => ( {
		name: band.name,
		...( band.selector ? { selector: band.selector } : {} ),
	} ) );
	const bands = reviewBands.length > 0
		? reviewBands
		: contract.targets.map( ( target ) => ( { name: target.name, selector: target.selector } ) );
	const viewports = viewportNames
		.map( ( name ) => ( name === 'desktop' ? { name, width: 1440, height: 900 } : name === 'tablet' ? { name, width: 834, height: 1112 } : name === 'mobile' ? { name, width: 390, height: 844 } : undefined ) )
		.filter( Boolean );

	console.log( `\u25b6 Parity loop: ${ profile.name ?? profile.url } (${ target }) — max ${ options.maxPasses ?? 5 } pass(es)` );

	let lastPageFindings = {};
	let lastTriageNext;
	let lastEditNext;
	const result = await runParityLoop( {
		maxPasses: Number( options.maxPasses ?? 5 ),
		measure: async ( narrowBands ) => {
			const gate = await runParityGate( { contract, sourceUrl, targetDir: target, viewports: viewportNames } );
			lastPageFindings = gate.pageFindings ?? {};
			const bandList = narrowBands && narrowBands.length > 0
				? bands.filter( ( band ) => narrowBands.includes( band.name ) )
				: bands;
			const ssimScores = await measureBandSsim( {
				distDir: join( target, 'dist' ),
				sourceUrl,
				bands: bandList,
				viewports,
			} ).catch( () => [] );
			return {
				contractFailures: gate.findings.filter( ( f ) => f.severity === 'fail' ).length,
				findings: gate.findings,
				bands: ssimScores,
				failing: Array.from( new Set( ssimScores.filter( ( b ) => ! b.pass ).map( ( b ) => b.name ) ) ),
				score: passScore( ssimScores, gate.findings.filter( ( f ) => f.severity === 'fail' ).length, contract.targets.length ),
			};
		},
		onTriage: async ( outcome, pass ) => {
			const lines = [
				`# Parity pass ${ pass }`,
				'',
				`score: ${ outcome.score } · contract failures: ${ outcome.contractFailures} · failing bands: ${ outcome.failing.join( ', ' ) || 'none' }`,
				'',
			];
			for ( const band of outcome.bands ) {
				const state = band.pass ? 'pass' : 'fail';
				lines.push( `- ${ band.name } [${ band.viewport }] — ${ band.ssim === undefined ? 'n/a' : band.ssim.toFixed( 3 ) } (${ state })` );
			}
			// Proposal 230 §3.2 — the TRIAGE step: rank the findings and name the
			// single next fix (deterministic; a local model adds an advisory rationale).
			const triageModel = options.llm ? await detectLocalModel().catch( () => undefined ) : undefined;
			const triage = await buildTriage( outcome.findings ?? [], triageModel );
			if ( triage.findings.length > 0 ) {
				lines.push( '', '## Triage', '' );
				for ( const finding of triage.findings.slice( 0, 8 ) ) {
					lines.push( `- [${ finding.severity }] ${ finding.fix }` );
				}
				if ( triage.rationale ) { lines.push( '', `> ${ triage.rationale }` ); }
				lastTriageNext = triage.next;
			}
			// Proposal 230 §3.2 — the EDITOR step: turn the ranked findings into
			// ADVISORY CSS edits (selector + property + source value). Never applied:
			// the math gate re-measures after a human applies one.
			const editor = await buildEditorProposal( outcome.findings ?? [], triageModel );
			if ( editor.edits.length > 0 ) {
				lines.push( '', '## Edits (advisory)', '' );
				for ( const edit of editor.edits.slice( 0, 8 ) ) {
					lines.push( `- [${ edit.rank }] \`${ edit.selector }\` { ${ edit.property }: ${ edit.current ?? '—' } → ${ edit.suggested ?? '—' } } (${ edit.kind }) — ${ edit.reason }` );
				}
				if ( editor.rationale ) { lines.push( '', `> ${ editor.rationale }` ); }
				lastEditNext = editor.next;
			}
			await writeFile( join( outDir, 'parity-edits-pass-'+pass+'.json' ), JSON.stringify( editor, null, '\t' ) + '\n', 'utf8' );
			await writeFile( join( outDir, 'parity-triage-pass-'+pass+'.json' ), JSON.stringify( triage, null, '\t' ) + '\n', 'utf8' );
			await writeFile( join( outDir, `parity-pass-${ pass }.json` ), JSON.stringify( outcome, null, '\t' ) + '\n', 'utf8' );
			await writeFile( join( outDir, `parity-pass-${ pass }.md` ), lines.join( '\n' ) + '\n', 'utf8' );
		},
	} );

	const finalPass = result.final;
	console.log(
		`\n${ result.converged ? '\u2713' : '\u26a0' } Loop ${ result.stop } after ${ result.passes.length } pass(es) — final score ${ finalPass.score.toFixed( 3 ) }`
	);
	if ( finalPass.failing.length > 0 ) {
		console.log( `  failing bands: ${ finalPass.failing.join( ', ' ) }` );
	}
	console.log( `  report: ${ join( outDir, `parity-pass-${ finalPass.pass }.json` ) }` );

	const lastTriage = result.passes.length > 0 ? lastTriageNext : undefined;
	if ( lastTriage ) { console.log( `  next fix: ${ lastTriage }` ); }
	const lastEdit = result.passes.length > 0 ? lastEditNext : undefined;
	if ( lastEdit ) { console.log( `  next edit: ${ lastEdit }` ); }

	// Per-page contracts (Proposal 230 §2): write + print the page findings.
	const pageSlugs = Object.keys( lastPageFindings );
	if ( pageSlugs.length > 0 ) {
		await writeFile( join( outDir, 'parity-pages.json' ), JSON.stringify( lastPageFindings, null, '\t' ) + '\n', 'utf8' );
		const pageFails = Object.values( lastPageFindings ).flat().filter( ( f ) => f.severity === 'fail' );
		const pageWarns = Object.values( lastPageFindings ).flat().filter( ( f ) => f.severity === 'warn' );
		console.log( `  parity pages: ${ pageSlugs.length } page(s), ${ pageFails.length } fail, ${ pageWarns.length } warn — ${ join( outDir, 'parity-pages.json' ) }` );
		for ( const slug of pageSlugs ) {
			for ( const finding of lastPageFindings[ slug ].filter( ( f ) => f.severity === 'fail' ).slice( 0, 5 ) ) {
				console.warn( `✗ [${ slug }] ${ finding.note }` );
			}
		}
	}

	if ( options.strict && ! result.converged ) {
		process.exitCode = 1;
	}
}


/** Render the review report as Markdown (per-band matrix + defects). */
function renderReviewMarkdown( report ) {
	const lines = [
		`# Visual review — ${ report.site }`,
		'',
		`Generated: ${ report.generatedAt } · viewports: ${ report.viewports.join( ', ' ) } · score: ${ report.score === null ? 'n/a' : report.score.toFixed( 2 ) }`,
		'',
	];
	if ( report.structural.length > 0 ) {
		lines.push( '## Structural findings', '' );
		for ( const finding of report.structural ) {
			lines.push( `- **${ finding.severity }** (${ finding.kind }): ${ finding.note }` );
		}
		lines.push( '' );
	}
	if ( report.bands.length > 0 ) {
		lines.push( '## Bands', '', '| Band | Viewport | Score | Present |', '|---|---|---|---|' );
		for ( const band of report.bands ) {
			lines.push( `| ${ band.name } | ${ band.viewport } | ${ band.criteria.length > 0 ? band.score.toFixed( 2 ) : 'n/a' } | ${ band.present ? 'yes' : 'NO' } |` );
		}
		lines.push( '' );
		const defects = report.bands.flatMap( ( band ) => namedDefects( band ) );
		if ( defects.length > 0 ) {
			lines.push( '## Defects', '' );
			for ( const defect of defects ) {
				lines.push( `- ${ defect }` );
			}
			lines.push( '' );
		}
	}
	if ( report.motion.length > 0 ) {
		lines.push( '## Motion', '' );
		for ( const verdict of report.motion ) {
			lines.push( `- ${ verdict.note ?? `${ verdict.band }: sourceAnimated=${ verdict.sourceAnimated }, present=${ verdict.present }` }` );
		}
		lines.push( '' );
	}
	return lines.join( '\n' );
}

/**
 * `forge compare <profile> --target <dir> --elements <spec.json>`
 *
 * Measures the SAME selector list on the live source and on the built target,
 * then prints a property-by-property table. It reads computed styles and
 * bounding boxes, so it catches the three things a fact audit cannot:
 *
 *   - a rule that is declared but OUTRANKED (a measured `img.bg{height}` that
 *     ties the shim on specificity and wins on order);
 *   - a value dropped as ambiguous and silently rendered as 0;
 *   - a layout slot that never engages (`grid-column` on a `display:contents`
 *     wrapper).
 *
 * The spec is `{ "elements": [ { "name", "selector", "properties" } ] }`; a
 * property is a CSS name or `rect.width|height|left|centre`.
 */
async function runCompare( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const specPath = options.elements;
	if ( ! specPath ) {
		console.error( 'compare needs --elements <spec.json>' );
		process.exitCode = 1;
		return;
	}
	const spec = JSON.parse( await readFile( specPath, 'utf8' ) );
	const specs = Array.isArray( spec ) ? spec : spec.elements;
	if ( ! Array.isArray( specs ) || specs.length === 0 ) {
		console.error( `compare: ${ specPath } declares no elements` );
		process.exitCode = 1;
		return;
	}

	const chromium = await loadChromium();
	const browser = await chromium.launch( { args: [ '--force-device-scale-factor=1' ] } );
	try {
		const page = await browser.newPage( {
			viewport: { width: Number( options.width ?? 1440 ), height: Number( options.height ?? 900 ) },
		} );

		const against = options.against ?? profile.url;
		await page.goto( against, { waitUntil: 'load', timeout: 90000 } );
		await page.waitForTimeout( 600 );
		const source = await measureCompareSpecs( page, specs );

		const root = await builtStaticRoot( join( options.target, 'dist' ) );
		const served = await serveDir( root );
		try {
			// `served.url` already ends in `/`, so concatenating `--path` made `//`,
			// which the static server answers 404 — the rebuilt side then measured an
			// empty page and every property read as missing.
			const pageUrl = new URL( String( options.path ?? '/' ).replace( /^\/+/, '' ), served.url ).toString();
			await page.goto( pageUrl, { waitUntil: 'load', timeout: 90000 } );
			await page.waitForTimeout( 600 );
			const rebuilt = await measureCompareSpecs( page, specs );

			const rows = compareFacts( specs, source, rebuilt );
			console.log( `\ncompare ${ against } → ${ options.target }` );
			for ( const line of describeCompare( rows, Number( options.tolerance ?? 1 ) ) ) {
				console.log( line );
			}
			const verdict = describeCompareVerdict( rows, Number( options.tolerance ?? 1 ) );
			if ( verdict ) {
				console.warn( `\n\u26a0 ${ verdict }` );
				if ( ! options.soft ) {
					process.exitCode = 1;
				}
			} else {
				console.log( '\n\u2713 every compared property agrees' );
			}
		} finally {
			served.server.close();
		}
	} finally {
		await browser.close();
	}
}

// -- program -----------------------------------------------------------------

const pkg = JSON.parse( await readFile( new URL( '../package.json', import.meta.url ), 'utf8' ) );
/**
 * `forge compose` (Proposal 172) \u2014 the composition + brand contract gate.
 *
 * Deliberately separate from `verify`: `verify` scores PARITY against the source,
 * while this scores whether the rebuild is well-composed and brand-complete. A
 * site can score 100% parity and still ship stacked panels, flush copy, 300px of
 * dead space and a token document with no accent role.
 */
async function runCompose( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const root = resolve( options.target );
	const client = join( root, 'dist', 'client' );
	if ( ! existsSync( client ) ) {
		console.error( `No built site at ${ client } \u2014 run the build first.` );
		process.exit( 1 );
	}

	const dtcgPath = [ join( root, 'public', 'tokens.dtcg.json' ), join( client, 'tokens.dtcg.json' ) ].find( ( candidate ) =>
		existsSync( candidate )
	);
	let dtcg;
	if ( dtcgPath ) {
		try {
			dtcg = JSON.parse( readFileSync( dtcgPath, 'utf8' ) );
		} catch ( error ) {
			console.error( `Cannot parse ${ dtcgPath }: ${ error.message }` );
			process.exit( 1 );
		}
	} else {
		console.warn( '! no tokens.dtcg.json \u2014 skipping the token-contract check (the brand layer is missing entirely).' );
	}

	const documents = [];
	const walk = ( current ) => {
		let entries = [];
		try {
			entries = readdirSync( current, { withFileTypes: true } );
		} catch {
			return;
		}
		for ( const entry of entries ) {
			const full = join( current, entry.name );
			if ( entry.isDirectory() ) {
				walk( full );
			} else if ( entry.isFile() && entry.name.endsWith( '.html' ) ) {
				documents.push( { file: full.split( /[\\/]/ ).slice( -2 ).join( '/' ), html: readFileSync( full, 'utf8' ) } );
			}
		}
	};
	walk( client );

	const base = composeReport( { profile, dtcg, documents } );
	let findings = base.findings;
	let measured;
	if ( options.rendered ) {
		measured = await withRenderedPage( options, client, measureRendered );
		findings = findings.concat( auditRendered( measured ) );
	}

	// `--fix` closes the loop the rendered audit opened: it can see the surface an
	// element actually paints on, so it can propose the ink the scaffold was never
	// able to derive. Written as a PROFILE PIN, never into generated output.
	let repairs = [];
	if ( options.fix || options.fixDryRun ) {
		if ( ! measured ) {
			console.error( '--fix needs --rendered (the surfaces are a browser measurement).' );
			process.exit( 1 );
		}
		const designTokens = /** @type {{ ink?: string } | undefined} */ ( profile.design?.tokens );
		repairs = planInkRepairs( measured.contrast, typeof designTokens?.ink === 'string' ? designTokens.ink : undefined );
		for ( const repair of repairs ) {
			console.log(
				`  fix  ${ repair.band }/${ repair.role }: ${ repair.from } -> ${ repair.to } (${ repair.ratio.toFixed( 2 ) }:1 on ${ repair.background })`
			);
		}
		if ( repairs.length > 0 && ! options.fixDryRun ) {
			const profilePath = resolve( profileRef );
			if ( ! existsSync( profilePath ) ) {
				console.error( '--fix needs the profile PATH (not a registered site name) so it can write.' );
				process.exit( 1 );
			}
			const { profile: patched, pins } = applyInkRepairs( profile, repairs );
			await writeFile( profilePath, JSON.stringify( patched, null, '\t' ) + '\n' );
			console.log( `  wrote ${ pins.length } ink pin(s) to ${ profilePath } — rebuild and re-run to confirm.` );
		}
	}
	const errors = findings.filter( ( finding ) => finding.severity === 'error' );
	const report = {
		ok: errors.length === 0,
		findings,
		repairs,
		stats: {
			...base.stats,
			errors: errors.length,
			warnings: findings.length - errors.length,
			repairs: repairs.length,
			...( measured
				? { rendered: { bands: measured.bands.length, contrastSamples: measured.contrast.length, stylesheets: measured.stylesheets.sheets } }
				: {} ),
		},
	};
	const reportPath = options.report ?? join( root, 'verify-artifacts', 'composition.json' );
	await mkdir( dirname( reportPath ), { recursive: true } );
	await writeFile( reportPath, JSON.stringify( report, null, 2 ) + '\n' );

	if ( options.json ) {
		console.log( JSON.stringify( report, null, 2 ) );
	} else {
		const mark = report.ok ? '\u2713' : '\u2717';
		console.log(
			`${ mark } composition: ${ report.stats.bands } bands, ${ report.stats.documents } documents \u2014 ${ report.stats.errors } error(s), ${ report.stats.warnings } warning(s)`
		);
		for ( const finding of report.findings ) {
			const label = finding.severity === 'error' ? 'error' : 'warn ';
			console.log( `  ${ label } ${ finding.code } [${ finding.subject }] ${ finding.message }` );
		}
		console.log( `  report: ${ reportPath }` );
	}

	if ( report.stats.errors > 0 || ( options.strict && report.stats.warnings > 0 ) ) {
		process.exitCode = 1;
	}
}

/**
 * Boot a built target (or use an explicit URL) and hand a page to `fn`.
 *
 * The wait is deliberate: `--forge-ink` is defined by the token block at the top
 * of the template stylesheet, so polling for it is the cheapest proof that the
 * EXTERNAL bundle applied. Measuring before that is how a correct rule reads as
 * `flow-start` (the 2026-11-29 false alarm).
 */
async function withRenderedPage( options, client, fn ) {
	const chromium = await loadChromium();
	let server;
	let url = options.url;
	if ( ! url ) {
		const served = await serveDir( client );
		server = served.server;
		url = served.url;
	}
	const browser = await chromium.launch();
	try {
		const page = await browser.newPage( { viewport: { width: 1440, height: 900 } } );
		// `networkidle` is the wrong wait: a third-party widget (Turnstile, an
		// analytics beacon) holds a connection open and the navigation never settles.
		// Wait for `load`, then for the token block — which is the actual condition
		// the audit depends on. A slow beacon must not fail the run.
		await page.goto( url, { waitUntil: 'load', timeout: 45000 } ).catch( () => {} );
		await page
			.waitForFunction( () => getComputedStyle( document.documentElement ).getPropertyValue( '--forge-ink' ).trim() !== '', null, {
				timeout: 15000,
			} )
			.catch( () => {} );
		return await fn( page, url );
	} finally {
		await browser.close();
		if ( server ) {
			server.close();
		}
	}
}

/** The three in-page readings the rendered audit needs. */
async function measureRendered( page ) {
	const stylesheets = await page.evaluate( () => ( {
		sheets: document.styleSheets.length,
		forgeInk: getComputedStyle( document.documentElement ).getPropertyValue( '--forge-ink' ).trim(),
		links: document.querySelectorAll( 'link[rel="stylesheet"]' ).length,
	} ) );

	const bands = await page.evaluate( () =>
		Array.from( document.querySelectorAll( '[data-section-id]' ) ).map( ( element ) => {
			const box = element.getBoundingClientRect();
			const child = element.firstElementChild ? element.firstElementChild.getBoundingClientRect() : box;
			return {
				id: element.getAttribute( 'data-section-id' ),
				height: box.height,
				topGap: child.top - box.top,
				bottomGap: box.bottom - child.bottom,
			};
		} )
	);

	// Each text element judged against the background it ACTUALLY paints over.
	// `bandSurface()` cannot answer this: the same grey is 4.10:1 on white and
	// 1.75:1 on a dark card, which is why the band-type guard had to stay
	// conservative.
	const contrast = await page.evaluate( () => {
		const parse = ( value ) => {
			const match = /rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/.exec( value || '' );
			return match ? [ +match[ 1 ], +match[ 2 ], +match[ 3 ], match[ 4 ] === undefined ? 1 : +match[ 4 ] ] : null;
		};
		const toHex = ( channels ) =>
			'#' +
			channels
				.slice( 0, 3 )
				.map( ( channel ) => Math.round( channel ).toString( 16 ).padStart( 2, '0' ) )
				.join( '' );
		const effectiveBackground = ( element ) => {
			let node = element;
			while ( node ) {
				const style = getComputedStyle( node );
				const painted = parse( style.backgroundColor );
				if ( painted && painted[ 3 ] >= 0.95 ) {
					return { channels: painted, photo: false };
				}
				// An image BEFORE a solid means the text sits on a photo: the ratio is
				// unknowable from computed styles, so the sample is marked and skipped.
				if ( style.backgroundImage && style.backgroundImage !== 'none' ) {
					return { channels: [ 255, 255, 255, 1 ], photo: true };
				}
				node = node.parentElement;
			}
			return { channels: [ 255, 255, 255, 1 ], photo: false };
		};
		const out = [];
		const selector =
			'[data-section-id] p, [data-section-id] li, [data-section-id] h1, [data-section-id] h2, [data-section-id] h3, [data-section-id] h4, [data-section-id] a, [data-section-id] span';
		for ( const element of document.querySelectorAll( selector ) ) {
			const text = ( element.textContent || '' ).trim();
			if ( ! text || element.children.length > 1 ) {
				continue;
			}
			const style = getComputedStyle( element );
			if ( style.visibility === 'hidden' || style.display === 'none' || parseFloat( style.opacity ) === 0 ) {
				continue;
			}
			const rect = element.getBoundingClientRect();
			if ( rect.width < 2 || rect.height < 2 ) {
				continue;
			}
			const foreground = parse( style.color );
			if ( ! foreground ) {
				continue;
			}
			const band = element.closest( '[data-section-id]' );
			const surface = effectiveBackground( element );
			out.push( {
				band: band ? band.getAttribute( 'data-section-id' ) : '?',
				tag: element.tagName.toLowerCase(),
				text: text.slice( 0, 40 ),
				color: toHex( foreground ),
				background: toHex( surface.channels ),
				sizePx: parseFloat( style.fontSize ) || 16,
				weight: parseInt( style.fontWeight, 10 ) || 400,
				className: typeof element.className === 'string' ? element.className : '',
				...( surface.photo ? { photo: true } : {} ),
			} );
			if ( out.length >= 400 ) {
				break;
			}
		}
		return out;
	} );

	return { stylesheets, bands, contrast };
}

/**
 * `forge content-review` (Proposal 172 §5, Phase 4) — a NON-BLOCKING content pass.
 *
 * Deterministic metrics (title/meta length, heading outline, sentence length,
 * Flesch Reading Ease, word count, CTA presence) are the part a `--strict` run
 * may fail on. A local model (Ollama / LM Studio) adds editorial notes that are
 * advisory even under `--strict` unless `--strict-llm` is passed.
 */
async function runContentReview( profileRef, options ) {
	await loadProfile( profileRef );
	if ( ! options.url && ! options.target && ! options.fromHtml ) {
		console.error( 'Pass --target <dir> (a built project), --url <url> (a live site) or --from-html <file>.' );
		process.exit( 1 );
	}
	const root = resolve( options.target ?? process.cwd() );
	const client = join( root, 'dist', 'client' );
	if ( ! options.url && ! options.fromHtml && ! existsSync( client ) ) {
		console.error( `No built site at ${ client } — run the build first, or pass --url.` );
		process.exit( 1 );
	}

	const doc = options.fromHtml
		? await ( async () => {
				const file = resolve( options.fromHtml );
				if ( ! existsSync( file ) ) {
					console.error( `Cannot read ${ file }.` );
					process.exit( 1 );
				}
				// Static path: no browser, so the weekly pass runs anywhere. A forged
				// site is statically built, so the served HTML IS the page.
				return { ...extractFromHtml( await readFile( file, 'utf8' ) ), url: options.url ?? file };
		  } )()
		: await withRenderedPage( options, client, async ( page, url ) => {
				const extracted = await page.evaluate( () => {
			const text = ( element ) => ( element && element.textContent ? element.textContent.trim() : '' );
			const main = document.querySelector( 'main' ) || document.body;
			const ctaPattern = /contact|enquir|get started|learn more|book|request|quote|send|subscribe|buy|shop|call/i;
			const controls = Array.from( document.querySelectorAll( 'a, button' ) ).filter( ( element ) =>
				ctaPattern.test( text( element ) )
			);
			return {
				title: document.title || '',
				metaDescription: ( document.querySelector( 'meta[name=description]' ) || {} ).content || '',
				h1: Array.from( document.querySelectorAll( 'h1' ) ).map( text ).filter( Boolean ),
				headings: Array.from( document.querySelectorAll( 'h1, h2, h3, h4, h5, h6' ) )
					.map( ( element ) => ( { level: Number( element.tagName.charAt( 1 ) ), text: text( element ) } ) )
					.filter( ( heading ) => heading.text ),
				text: ( main.innerText || '' ).replace( /\s+/g, ' ' ).trim(),
				ctaCount: controls.length,
			};
		} );
		return { ...extracted, url };
	} );

	const findings = reviewContent( doc );
	const llmAdditions = [];
	let llm = null;
	let llmNote = null;
	if ( options.llm ) {
		const model =
			options.model && options.endpoint
				? { base: options.endpoint.replace( /\/+$/, '' ), model: options.model, runtime: 'custom' }
				: await detectLocalModel();
		if ( ! model ) {
			llmNote = 'no local model answered on :11434 (Ollama) or :1234 (LM Studio) — LLM review skipped.';
		} else {
			const result = await reviewWithLocalModel( doc, model );
			if ( result.review ) {
				llm = { model: `${ model.runtime }:${ model.model }`, ...result.review };
				llmAdditions.push( ...llmFindings( result.review ) );
			} else {
				llmNote = `LLM review failed — ${ result.error }`;
			}
		}
	}

	// Deterministic findings are the GATE; model findings are editorial. Keeping
	// them apart is what lets --strict fail on a measurable defect while a model's
	// opinion stays advisory unless --strict-llm is explicit.
	const allFindings = findings.concat( llmAdditions );
	const errors = findings.filter( ( finding ) => finding.severity === 'error' );
	const deterministicWarnings = findings.filter( ( finding ) => finding.severity === 'warn' );
	const words = doc.text.split( ' ' ).filter( Boolean ).length;
	const report = {
		ok: errors.length === 0,
		url: doc.url,
		document: {
			title: doc.title,
			metaDescription: doc.metaDescription,
			h1: doc.h1,
			headings: doc.headings,
			words,
			ctaCount: doc.ctaCount,
		},
		findings: allFindings,
		llm,
		llmNote,
		stats: { errors: errors.length, warnings: deterministicWarnings.length, llmIssues: llmAdditions.length },
	};

	const reportPath = options.report ?? join( root, 'verify-artifacts', 'content-review.json' );
	await mkdir( dirname( reportPath ), { recursive: true } );
	await writeFile( reportPath, JSON.stringify( report, null, 2 ) + '\n' );

	if ( options.json ) {
		console.log( JSON.stringify( report, null, 2 ) );
	} else {
		const mark = report.ok ? '\u2713' : '\u2717';
		console.log(
			`${ mark } content: ${ words } words, ${ doc.h1.length } h1, ${ doc.ctaCount } CTA — ${ errors.length } error(s), ${ deterministicWarnings.length } warning(s), ${ llmAdditions.length } model note(s)`
		);
		for ( const finding of allFindings ) {
			console.log( `  ${ finding.severity === 'error' ? 'error' : 'warn ' } ${ finding.code } [${ finding.subject }] ${ finding.message }` );
		}
		if ( llm ) {
			console.log( `  review by ${ llm.model } — tone: ${ llm.tone || 'n/a' }; clarity: ${ llm.clarity || 'n/a' }; cta: ${ llm.cta || 'n/a' }` );
		}
		if ( llmNote ) {
			console.log( `  ! ${ llmNote }` );
		}
		console.log( `  report: ${ reportPath }` );
	}

	const strictLlmFailed = Boolean( options.strictLlm ) && llmAdditions.length > 0;
	if ( errors.length > 0 || ( options.strict && deterministicWarnings.length > 0 ) || strictLlmFailed ) {
		process.exitCode = 1;
	}
}

const program = new Command();

program
	.name( 'nvoos-forge' )
	.description( 'Proposal 096 — the WP→Astro generator CLI (analyze, scaffold, wizard, site, vault, deploy).' )
	.version( pkg.version );

/**
 * Mint a site-MCP operator token (Proposal 182). Prints the secret once and
 * the exact env line; the repository never sees the secret, only its hash.
 */
function runMcpToken( options ) {
	const id = String(
		options.id ?? `ops-${ new Date().toISOString().slice( 0, 10 ).replace( /-/g, '' ) }`
	);
	if ( ! /^[A-Za-z0-9._-]{1,40}$/.test( id ) ) {
		throw new Error( '--id must be 1–40 characters of letters, digits, dot, underscore or hyphen.' );
	}

	const allowed = new Set( [ 'mcp:read', 'mcp:write', 'mcp:publish' ] );
	const scopes =
		typeof options.scopes === 'string' && options.scopes.trim()
			? options.scopes
					.split( /[,+]/ )
					.map( ( scope ) => scope.trim() )
					.filter( Boolean )
			: [];
	const unknown = scopes.filter( ( scope ) => ! allowed.has( scope ) );
	if ( unknown.length > 0 ) {
		throw new Error(
			`unknown scope(s): ${ unknown.join( ', ' ) } (allowed: mcp:read, mcp:write, mcp:publish)`
		);
	}
	if ( options.access === 'read' && scopes.some( ( scope ) => scope !== 'mcp:read' ) ) {
		throw new Error( '--access read only allows the mcp:read scope.' );
	}

	const secret = randomBytes( 32 ).toString( 'base64url' );
	const token = `nvoos_mcp_${ id }_${ secret }`;
	const hash = createHash( 'sha256' ).update( secret ).digest( 'hex' );
	const envValue = `${ id }:${ hash }${ scopes.length > 0 ? ':' + scopes.join( '+' ) : '' }`;

	if ( options.json ) {
		console.log( JSON.stringify( { token, env: `NVOOS_MCP_TOKENS=${ envValue }` }, null, 2 ) );
		return;
	}

	console.log( `Site MCP token for ${ options.site } (shown once — store it now):` );
	console.log( '' );
	console.log( `  ${ token }` );
	console.log( '' );
	console.log( 'Set this in the Velocity app environment (add another id to rotate):' );
	console.log( '' );
	console.log( `  NVOOS_MCP_TOKENS=${ envValue }` );
	console.log( '' );
	console.log( 'Only the sha256 hash above is stored; the secret is not written anywhere.' );
}

program
	.command( 'analyze' )
	.description( 'discover a WordPress site and draft a site.json (site_analyze)' )
	.argument( '<url>', 'the WordPress URL (https://…)' )
	.option( '--write <path>', 'write the draft profile to a file (MERGE into an existing profile — hand-tuned fields survive)' )
	.option( '--fresh', 'with --write: overwrite an existing profile with a clean draft instead of merging' )
	.option( '--design', 'extract the design language and attach the rebuild block (Proposal 114)' )
	.option( '--no-cms', 'skip WordPress (wp-json) discovery \u2014 for bot-protected sources; analyzes the rendered page only' )
	.option( '--inventory', 'discover the full page inventory + site shape (one-pager vs multi-page, Proposal 115)' )
	.option( '--wireframes', 'imply --inventory and extract wireframes for the missing pages (Proposal 115)' )
	.option( '--wayback', 'add Wayback CDX discovery to the inventory (deleted pages)' )
	.option( '--vocabulary', 'learn the widget/block vocabulary (block-types registry + rendered widget names, Proposal 116)' )
	.option( '--animations', 'inventory the source\'s animated effects (CSS keyframes, transitions, WAAPI, libraries, video/SMIL) with Playwright' )
	.option( '--animations-pages <n>', 'with --animations: also measure this many sub-pages (default 0 = homepage only)', '0' )
	.option( '--geometry', 'measure each source band\u0027s box at 3 viewports so `verify --geometry` can diff the build (needs --design; requires Playwright)' )
	.option( '--pages', 'measure EVERY page\u0027s bands too (per-page geometry + surfaces; implies --geometry)' )
	.option( '--pages-limit <n>', 'with --pages: how many pages to measure (default 8)', '8' )
	.option( '--text', 'record the homepage\u0027s normalised visible text so `verify --text` can diff the build\u0027s content (needs --design)' )
	.option( '--text-alt', 'with --text: include <img alt> text in the baseline' )
	.option( '--colors', 'record the computed background/text colour of body, header and footer so `verify --colors` can diff the build (requires Playwright)' )
	.option( '--colors-modes <modes>', 'with --colors: colour schemes to measure, comma-separated (default light,dark)', 'light,dark' )
	.option( '--tracking', 'detect analytics, ad pixels, a CMP and verification tokens; draft the tracking block with every tracker DISABLED (Proposal 130)' )
	.option( '--tracking-pages <n>', 'how many representative pages to scan for trackers (default 3)', '3' )
	.option( '--probe', 'with --tracking: also load the page in Playwright and record its network requests, globals and cookie NAMES' )
	.option( '--allow-blocked', 'forge a source whose page gate could not be opened (a gated source yields an empty design block)' )
	.action( async ( url, options ) => {
		await runAnalyze( url, options );
	} );

program
	.command( 'gate' )
	.description( 'diagnose a source\'s maintenance / coming-soon / staging gate (Proposal 152)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.option( '--login', 'prompt for WP_GATE_USERNAME/WP_GATE_PASSWORD, then probe' )
	.option( '--vault', 'with --login: store the credential in the encrypted vault' )
	.option( '--json', 'machine-readable probe output' )
	.action( async ( profileRef, options ) => {
		await runGate( profileRef, options );
	} );

program
	.command( 'gate-install' )
	.description( 'retrofit or refresh the managed publication gate on an existing project (no re-scaffold)' )
	.requiredOption( '--target <dir>', 'the existing forge project directory' )
	.option( '--mode <mode>', 'boot mode: off | coming_soon | maintenance', 'coming_soon' )
	.option( '--poll', 'keep CMS bridge polling on (default off: a forced mode the CMS does not report flips back to off on the first poll)' )
	.option( '--ttl <seconds>', 'operator preview-link lifetime, 60..86400 (default 43200)' )
	.option( '--honor <policy>', 'auto | coming_soon-only | off' )
	.option( '--trust <mode>', 'bridge | probe' )
	.action( async ( options ) => {
		await runGateInstall( options );
	} );

program
	.command( 'gate-link' )
	.description( 'mint an operator preview link (?nvoos-gate=) for a gated project' )
	.option( '--target <dir>', 'project directory (reads gate.generated.json and .forge-gate-secret)' )
	.option( '--secret-file <path>', 'file holding the signing secret (when NVOOS_FORGE_GATE_SECRET is unset)' )
	.option( '--site <url>', 'public origin to prefix the link with (default: ASTRO_SITE)' )
	.option( '--ttl <seconds>', 'lifetime in seconds (default: the manifest bypass.ttlSeconds)' )
	.option( '--json', 'machine-readable output' )
	.action( async ( options ) => {
		await runGateLink( options );
	} );

program
	.command( 'wizard' )
	.description( 'one command: URL → analyze → preset → scaffold → build (opt) → git → pipeline' )
	.argument( '<url>', 'the WordPress URL (https://…)' )
	.option( '--target <dir>', 'scaffold target directory (prompted on a TTY when missing)' )
	.option( '--name <name>', 'registry site name (default: derived from the hostname)' )
	.option( '--to <mode>', 'deploy mode', 'github-pages' )
	.option( '--preset <name>', `${ PRESET_NAMES.join( ' | ' ) } (default: suggested from the analysis)` )
	.option( '--render <mode>', 'static | ssr (default: static; prompted for storefront on a TTY)' )
	.option( '--theme-policy <policy>', 'auto | light | dark | brand:<slug> (default: auto)' )
	.option( '--og-images', 'scaffold the per-post OG card endpoint (adds satori/resvg deps)' )
	.option( '--design', 'extract the source design language and apply it as the rebuild theme' )
	.option( '--strict-contrast', 'fail the build when a rendered pair fails WCAG (designAudit: strict)' )
	.option( '--unlock', 're-forge a target that is LOCKED for hand-editing (destroys custom work)' )
	.option( '--build', 'run npm install + astro build before finishing' )
	.option( '--cloudflare-project <name>', 'Cloudflare Pages project name' )
	.option( '--no-agents', 'skip the AGENTS.md/.context agent stubs' )
	.action( async ( url, options ) => {
		await runWizard( url, options );
	} );

program
	.command( 'mcp-token' )
	.description( 'mint a site-MCP operator token (prints it once; writes nothing)' )
	.option( '--site <name>', 'site name printed in the output', 'this site' )
	.option( '--id <id>', 'token id for rotation (default ops-<date>)' )
	.option( '--scopes <list>', 'comma or + separated scopes (default: the site envelope)' )
	.option( '--access <mode>', 'read | write — used only to validate --scopes', 'write' )
	.option( '--json', 'machine-readable output' )
	.action( ( options ) => {
		runMcpToken( options );
	} );

program
	.command( 'deploy-config' )
	.description( 'emit the deploy pipeline into a scaffolded target (no network, no token)' )
	.argument( '[profileRef]', 'site.json path or registered site name (for the site URL)' )
	.requiredOption( '--target <dir>', 'scaffold target directory' )
	.option( '--to <mode>', 'deploy mode', 'github-pages' )
	.option( '--site-url <url>', 'site URL override' )
	.option( '--cloudflare-project <name>', 'Cloudflare Pages project name' )
	.option( '--mirror-repo <owner/repo>', 'velocity shared mirror — one repo, branch per site (no per-site repo)' )
	.option( '--site-branch <branch>', 'shared mirror site branch (e.g. site/jayainc; required with --mirror-repo)' )
	.option( '--runtime <mode>', 'static | managed — managed ships a Node entry + the BFF (Proposal 135)', 'static' )
	.action( async ( profileRef, options ) => {
		await runDeployConfig( profileRef, options );
	} );

program
	.command( 'deploy' )
	.description( 'scaffold if needed, emit the pipeline, create a private repo, push' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'scaffold target directory' )
	.option( '--to <mode>', 'deploy mode', 'github-pages' )
	.option( '--repo <name>', 'repository name (default: slugified site name)' )
	.option( '--org <org>', 'create the repository under an organization' )
	.option( '--public', 'make the repository public (default: private)' )
	.option( '--preset <name>', `${ PRESET_NAMES.join( ' | ' ) } (applied when scaffolding)` )
	.option( '--render <mode>', 'static | ssr (applied when scaffolding)' )
	.option( '--theme-policy <policy>', 'auto | light | dark | brand:<slug> (applied when scaffolding)' )
	.option( '--og-images', 'scaffold the per-post OG card endpoint (adds satori/resvg deps)' )
	.option( '--strict-contrast', 'fail the build when a rendered pair fails WCAG (applied when scaffolding)' )
	.option( '--unlock', 're-forge a LOCKED site (destroys hand-written work after a handoff)' )
	.option( '--no-agents', 'skip the AGENTS.md/.context agent stubs' )
	.option( '--cloudflare-project <name>', 'Cloudflare Pages project name' )
	.option( '--mirror-repo <owner/repo>', 'velocity shared mirror — skip repo creation, mirror prebuilt dist/ to the site branch' )
	.option( '--site-branch <branch>', 'shared mirror site branch (e.g. site/jayainc; required with --mirror-repo)' )
	.option( '--runtime <mode>', 'static | managed — applied to the emitted pipeline (Proposal 135)', 'static' )
	.action( async ( profileRef, options ) => {
		await runDeploy( profileRef, options );
	} );

program
	.command( 'regen' )
	.description( 'rewrite the generated modules from the profile — no re-scaffold, no template swap' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'an existing forge project directory' )
	.option(
		'--only <list>',
		`comma-separated modules (default: all of ${ REGEN_MODULES.join( ',' ) })`
	)
	.action( async ( profileRef, options ) => {
		const profile = await loadProfile( profileRef );
		const target = resolve( options.target );
		const only = String( options.only ?? '' )
			.split( ',' )
			.map( ( value ) => value.trim() )
			.filter( Boolean );
		const result = await regenGenerated( profile, target, only );
		if ( result.written.length > 0 ) {
			console.log( `✓ Rewrote ${ result.written.length } module(s) in ${ target }:` );
			for ( const name of result.written ) {
				console.log( `  · ${ name }` );
			}
		}
		if ( result.skipped.length > 0 ) {
			console.log( `  – not shipped by this project: ${ result.skipped.join( ', ' ) }` );
		}
		if ( result.written.length === 0 ) {
			console.log( 'Nothing to write — is --target a forge project?' );
		}
	} );

program
	.command( 'colors' )
	.description( 're-record the colour baseline (body, chrome and every band) without re-analyzing the site' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.option( '--url <url>', 'measure this URL instead of the profile\u2019s (e.g. the CMS host when the public domain serves the forge)' )
	.option( '--modes <modes>', 'colour schemes to measure, comma-separated', 'light,dark' )
	.option( '--write', 'save the measurement into the profile (default: dry run)' )
	.action( async ( profileRef, options ) => {
		await runColors( profileRef, options );
	} );

/**
 * `forge page-design` — give every measured sub-page the design facts the
 * homepage already has.
 *
 * The homepage runs two passes: the browser pass (geometry, band facts, region
 * colours) and the design pass (`analyzeSections`). Sub-pages only got the
 * first, so `pageBands[slug].sections` carried an id and a column list and the
 * rebuild lost the band's surfaces, media and layout — eca.directory's about-us
 * and contact-us (2026-11-25).
 */
async function runPageDesign( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const pages = Object.keys( profile.pageBands ?? {} );
	if ( pages.length === 0 ) {
		console.error( 'This profile has no pageBands \u2014 run `analyze <url> --geometry --pages` first.' );
		process.exitCode = 1;
		return;
	}
	const slugs = options.slugs
		? String( options.slugs )
				.split( ',' )
				.map( ( slug ) => slug.trim() )
				.filter( Boolean )
		: undefined;
	const gate = await openGate( profile, {} );
	console.log( `\u2713 Page design \u2014 ${ profile.url } (gate ${ gate.probe.state })` );
	if ( gate.blocked ) {
		console.error( 'The source is still gated \u2014 refusing to measure the holding page.' );
		gate.close();
		process.exitCode = 2;
		return;
	}
	try {
		const { profile: next, reports } = await analyzePageDesigns( profile, {
			slugs,
			fetchImpl: gate.fetch,
			onPage: ( report ) => {
				if ( report.error ) {
					console.log( `  ! ${ report.slug.padEnd( 18 ) } ${ report.error }` );
					return;
				}
				const added = report.added.length > 0 ? ` \u00b7 added ${ report.added.join( ', ' ) }` : '';
				const unnamed = report.unnamed.length > 0 ? ` \u00b7 unnamed ${ report.unnamed.join( ', ' ) }` : '';
				console.log(
					`  \u2022 ${ report.slug.padEnd( 18 ) } ${ report.bands } band(s) \u00b7 ${ report.matched } matched${ added }${ unnamed }`
				);
			},
		} );
		if ( options.json ) {
			console.log( JSON.stringify( reports, null, 2 ) );
		}
		if ( ! options.write ) {
			console.log( '\n(dry run \u2014 pass --write to store the page design facts)' );
			return;
		}
		const profilePath = profilePathOf( profileRef );
		if ( ! profilePath ) {
			console.error( 'Cannot write: pass a site.json path (not a registered name) or run from the forge root.' );
			process.exitCode = 1;
			return;
		}
		await writeFile( profilePath, `${ JSON.stringify( next, null, '\t' ) }\n`, 'utf8' );
		const total = reports.reduce( ( sum, report ) => sum + report.matched, 0 );
		console.log( `\n\u2713 ${ total } section(s) updated in ${ reports.length } page(s) \u2014 ${ profilePath }` );
		console.log( '  Next: `forge regen <profile> --target <dir> --only pages`, then rebuild.' );
	} finally {
		gate.close();
	}
}

/**
 * `forge surfaces` — did the build PAINT the surfaces the profile declares?
 *
 * The gate the pipeline was missing: every other check asked whether a fact was
 * present, so a dropped band image (or an invalid declaration the browser
 * discards) kept the scorecard green. Deterministic and browser-free.
 */
async function runSurfaces( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const target = resolve( options.target );
	const dist = existsSync( join( target, 'dist', 'index.html' ) )
		? join( target, 'dist' )
		: join( target, 'dist', 'client' );
	const readPage = ( page ) => {
		const file = page === '/' ? join( dist, 'index.html' ) : join( dist, page, 'index.html' );
		try {
			return readFileSync( file, 'utf8' );
		} catch {
			return undefined;
		}
	};
	const report = auditSurfaces( profile, readPage );
	console.log( `\u2713 Surface coverage \u2014 ${ profile.url } (${ dist })` );
	for ( const line of describeSurfaceCoverage( report ) ) {
		console.log( line );
	}
	if ( report.checked === 0 ) {
		console.log( '  no band image or panel is declared \u2014 nothing to check' );
		return;
	}
	const painted = report.checked - report.gaps.length;
	console.log( `\n${ painted }/${ report.checked } declared surface(s) painted` );
	if ( report.gaps.length > 0 ) {
		process.exitCode = 1;
	}
}

program
	.command( 'structure' )
	.description(
		'label band STRUCTURES with a vision model (opt-in, advisory; a deterministic detector always wins)'
	)
	.argument( '<profileRef>', 'site.json path or registered site name (must carry a design block)' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--path <path>', 'the built page to read', '/' )
	.option( '--devices <devices>', 'device ends to ask, comma-separated', 'desktop,mobile' )
	.option( '--min-confidence <n>', 'drop a label below this confidence (default: the merge contract\u2019s 0.7)' )
	.option( '--cache <file>', 'verdict cache (default <target>/.forge/structure-cache.json)' )
	.option( '--write', 'store the labels in the profile and the cache (default: report only)' )
	.option( '--json', 'print the machine-readable report' )
	.action( async ( profileRef, options ) => {
		await runStructure( profileRef, options );
	} );

program
	.command( 'page-design' )
	.description(
		'give measured sub-pages the design facts the homepage already has (surfaces, media, layout)'
	)
	.argument( '<profileRef>', 'site.json path or registered site name (must carry pageBands)' )
	.option( '--slugs <list>', 'only these page slugs, comma-separated' )
	.option( '--write', 'store the facts in the profile (default: dry run)' )
	.option( '--json', 'print the machine-readable report' )
	.action( async ( profileRef, options ) => {
		await runPageDesign( profileRef, options );
	} );

async function runBoxes( profileRef, options ) {
	const profile = await loadProfile( profileRef );
	const target = resolve( options.target );
	const tolerance = Number.parseFloat( options.tolerance ?? '2' );
	const slugs = options.pages ? String( options.pages ).split( ',' ).map( ( slug ) => slug.trim() ).filter( Boolean ) : undefined;
	console.log( `\u2713 Box parity \u2014 ${ profile.url } (tolerance ${ tolerance }px)` );
	const reports = await runBoxGate( profile, {
		target,
		slugs,
		tolerance,
		onPage: ( report ) => {
			if ( report.error ) {
				console.log( `  \u26a0 ${ report.slug }: ${ report.error }` );
				return;
			}
			const label = report.slug === 'home' ? '/' : `/${ report.slug }/`;
			const flag = report.deviations.length === 0 ? '\u2713' : '\u2717';
			console.log(
				`  ${ flag } ${ label } \u2014 ${ report.compared }/${ report.bands } band(s) compared` +
					( report.missing.length > 0 ? `, ${ report.missing.length } missing` : '' ) +
					( report.textless.length > 0 ? `, ${ report.textless.length } textless` : '' )
			);
			for ( const deviation of report.deviations ) {
				console.log(
					`      ${ deviation.id } ${ deviation.edge.padEnd( 6 ) } ${ String( deviation.source ).padStart( 5 ) } \u2192 ${ String( deviation.built ).padStart( 5 ) }  (${ deviation.delta >= 0 ? '+' : '' }${ deviation.delta })`
				);
			}
			for ( const id of report.missing ) {
				console.log( `      ${ id } MISSING in the build` );
			}
		},
	} );
	if ( options.json ) {
		await writeFile( resolve( options.json ), `${ JSON.stringify( reports, null, 2 ) }\n` );
		console.log( `\n  report written to ${ options.json }` );
	}
	const failures = boxGateFailures( reports );
	const compared = reports.reduce( ( total, report ) => total + report.compared, 0 );
	console.log(
		failures === 0
			? `\n\u2713 ${ compared } band(s) within ${ tolerance }px on every edge`
			: `\n\u2717 ${ failures } box deviation(s) over ${ tolerance }px across ${ reports.length } page(s)`
	);
	if ( failures > 0 && ! options.warn ) {
		process.exitCode = 1;
	}
}

program
	.command( 'surfaces' )
	.description( 'check that every band image / panel the profile declares is actually PAINTED in the build' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.action( async ( profileRef, options ) => {
		await runSurfaces( profileRef, options );
	} );

program
	.command( 'boxes' )
	.description(
		'diff each band\u2019s measured BOX (ink inset + height) between the source and the build'
	)
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--pages <list>', 'page slugs to compare, comma-separated (default: every measured page + home)' )
	.option( '--tolerance <px>', 'allowed per-edge difference in px', '2' )
	.option( '--warning', 'report deviations without failing the command' )
	.option( '--warn', 'alias for --warning' )
	.option( '--json <path>', 'write the per-page report as JSON' )
	.action( async ( profileRef, options ) => {
		await runBoxes( profileRef, { ...options, warn: options.warn || options.warning } );
	} );

program
	.command( 'compare' )
	.description( 'measure the same elements on the source and the rebuilt site, and print the difference' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'scaffold target directory (its dist/ is served)' )
	.requiredOption( '--elements <spec>', 'JSON spec: { elements: [{ name, selector, properties }] }' )
	.option( '--against <url>', 'measure this URL as the source (default: the profile URL)' )
	.option( '--path <path>', 'the built page to compare', '/' )
	.option( '--width <px>', 'viewport width', '1440' )
	.option( '--height <px>', 'viewport height', '900' )
	.option( '--tolerance <px>', 'px difference treated as agreement', '1' )
	.option( '--soft', 'report differences without failing the command' )
	.action( async ( profileRef, options ) => {
		await runCompare( profileRef, options );
	} );

const formsCommand = program
	.command( 'forms' )
	.description( 'inspect the enquiry path a forged site depends on (Proposal 163 §6)' );
formsCommand
	.command( 'check' )
	.description(
		'check the built forms and the live bridge — the contract the page emits, whether the endpoint accepts submissions, and with --send a real dispatch through the native handler'
	)
	.argument( '<profileRef>', 'site.json path or registered site name (must carry a forms block)' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--origin <url>', 'the static origin the bridge allowlists (default: deploy.publicOrigin, then the profile url)' )
	.option( '--send', 'POST one clearly-labelled probe submission — it creates a real record and may send real mail' )
	.option( '--json', 'print the machine-readable report' )
	.action( async ( profileRef, options ) => {
		await runFormsCheck( profileRef, options );
	} );

program
	.command( 'compose' )
	.description(
		'gate the composition and brand contract of a built forge project (Proposal 172) \u2014 token roles, dead CMS assets, band balance, spacing rhythm, lane gutters'
	)
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--json', 'print the machine-readable report' )
	.option( '--strict', 'fail on warnings too (default: warnings report only)' )
	.option( '--rendered', 'also audit the RENDERED page (needs Playwright): CSS applied, live dead space, element-surface contrast' )
	.option( '--url <url>', 'with --rendered: audit this URL instead of serving the local build' )
	.option( '--fix-dry-run', 'with --rendered: print the ink pins a fix would write, without writing them' )
	.option( '--fix', 'with --rendered: write the compliant ink as sections[].type.*.color pins in the profile' )
	.option( '--report <path>', 'where to write the report (default <target>/verify-artifacts/composition.json)' )
	.action( async ( profileRef, options ) => {
		await runCompose( profileRef, options );
	} );

program
	.command( 'content-review' )
	.description(
		'a NON-BLOCKING content pass (Proposal 172 §5) — deterministic readability/SEO metrics plus an advisory review from a local model (Ollama / LM Studio). Needs Playwright.'
	)
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.option( '--target <dir>', 'the built forge project directory (dist/ must exist unless --url)' )
	.option( '--url <url>', 'review this URL instead of serving the local build' )
	.option( '--from-html <file>', 'review a saved HTML document — NO browser needed, so this runs in CI and cron' )
	.option( '--llm', 'also ask a local model to review the copy (Ollama :11434, LM Studio :1234); skipped silently when neither answers' )
	.option( '--model <id>', 'with --llm: force this model id' )
	.option( '--endpoint <url>', 'with --llm: force this OpenAI-compatible base URL (requires --model)' )
	.option( '--strict', 'fail on deterministic warnings (model notes stay advisory)' )
	.option( '--strict-llm', 'also fail when the local model raises anything' )
	.option( '--json', 'print the machine-readable report' )
	.option( '--report <path>', 'where to write the report (default <target>/verify-artifacts/content-review.json)' )
	.action( async ( profileRef, options ) => {
		await runContentReview( profileRef, options );
	} );

program
	.command( 'verify' )
	.description( 'score design-language parity between the source site and the built frontend (Proposal 114)' )
	.argument( '<profileRef>', 'site.json path or registered site name (must carry a design block)' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--all', 'enable every gate (default \u2014 kept as an explicit alias)' )
	.option( '--minimal', 'run only the deterministic, browser-free gates (language, tokens, band flow, nav anchors, facts, page structure, route keys, forms, font coverage, text, SEO, tracking, feeds)' )
	.option( '--no-bands', 'skip the per-band audit (presence · surface · content · facts · text · geometry per band)' )
	.option( '--bands-warn', 'report per-band failures as warnings instead of failing the run' )
	.option( '--bands-json <path>', 'where to write the per-band report (default <target>/verify-artifacts/bands.json)' )
	.option( '--no-classes', 'skip the class-coverage audit (which class names in the rebuilt bands match no rule)' )
	.option( '--class-limit <n>', 'how many inert class names to print (default 15)', '15' )
	.option( '--classes-json <path>', 'where to write the class-coverage report (default <target>/verify-artifacts/class-coverage.json)' )
	.option( '--strict-classes', 'fail when any class name in the rebuilt bands matches no stylesheet rule (default: report-only)' )
	.option( '--no-a11y', 'skip the page-structure audit (landmarks, heading order, image alt, nav names, document lang) across every built page' )
	.option( '--strict-a11y', 'fail when the page-structure audit finds a defect (default: advisory \u2014 the fleet is being brought up to the contract one site at a time)' )
	.option( '--a11y-limit <n>', 'how many page-structure defects to print (default 12)', '12' )
	.option( '--a11y-json <path>', 'where to write the page-structure report (default <target>/verify-artifacts/a11y-pages.json)' )
	.option( '--a11y-url <url...>', 'also audit these RENDERED pages — the only way to cover an SSR build, whose routes live nowhere on disk', [] )
	.option( '--a11y-sitemap <source>', 'also read URLs from a sitemap (an http(s) URL or a local path); capped, and query-string / authenticated / destructive paths are skipped' )
	.option( '--a11y-url-limit <n>', 'with --a11y-sitemap: how many URLs to take (default 50)', '50' )
	.option( '--a11y-allow-private', 'permit loopback and private hosts in --a11y-url / --a11y-sitemap (for a local reproduction)' )
	.option( '--a11y-timeout <ms>', 'per-request timeout for the rendered-page audit (default 15000)', '15000' )
	.option( '--a11y-concurrency <n>', 'parallel requests for the rendered-page audit (default 4)', '4' )
	.option( '--threshold <n>', 'parity pass threshold 0-1 (default 0.6)', '0.6' )
	.option( '--geometry', 'diff the built bands\u0027 boxes against the recorded source geometry (needs `analyze --geometry`; requires Playwright)' )
	.option( '--pages', 'diff every page measured by `analyze --pages` (the default whenever the profile carries pageBands; kept as an explicit alias)' )
	.option( '--no-pages', 'skip the per-page band gate even when the profile carries a per-page baseline' )
	.option( '--strict-pages', 'with --pages: also fail on LANE-height differences (default: lanes are advisory \u2014 a builder row\u2019s vertical padding is carried by the band in the rebuild)' )
	.option( '--geometry-limit <n>', 'how many geometry deviations to print (default 12)', '12' )
	.option( '--parity-viewports <list>', 'with the parity contract gate: comma-separated viewport names to measure (default: the contract viewports)' )
	.option( '--parity-limit <n>', 'how many parity-contract findings to print (default 15)', '15' )
	.option( '--parity-pages <list>', 'with the parity contract gate: comma-separated page slugs to measure (default: every parity.pages key)' )
	.option( '--interactions', 'verify the rebuilt controls keep the source\'s hover / focus / focus-visible / active states and show a keyboard focus ring (needs `analyze --geometry`; requires Playwright)' )
	.option( '--interactions-limit <n>', 'how many interaction findings to print (default 12)', '12' )
	.option( '--animations', 'verify the source CSS keyframe rebuilds appear on the built page (needs `analyze --animations`; requires Playwright)' )
	.option( '--diff', 'with geometry: compare the box tree of EVERY band (not just the deviating ones) and print where the height delta comes from' )
	.option( '--diff-limit <n>', 'how many per-band contributor nodes to print (default 5)', '5' )
	.option( '--diff-json <path>', 'where to write the band-diff reports (default <target>/verify-artifacts/band-diff.json)' )
	.option( '--text', 'diff the build\u0027s visible text against the recorded baseline (needs `analyze --text`)' )
	.option( '--text-pass <n>', 'with --text: source coverage at/above this passes (default 0.9)', '0.9' )
	.option( '--text-warn <n>', 'with --text: coverage between warn and pass warns (default 0.75)', '0.75' )
	.option( '--text-shingle <n>', 'with --text: shingle width in words (default 3)', '3' )
	.option( '--text-alt', 'with --text: compare <img alt> text too' )
	.option( '--pixel', 'compare SOURCE and BUILT screenshots pixel-for-pixel (pixelmatch delta + SSIM; requires Playwright)' )
	.option( '--pixel-baseline', 'with --pixel: record THIS build as the pixel baseline (verify-artifacts/baseline-<viewport>.png); later runs diff against it' )
	.option( '--pixel-live', 'with --pixel: capture the SOURCE live instead of using verify-artifacts/source-<viewport>.png' )
	.option( '--pixel-record-source', 'capture the SOURCE screenshots into verify-artifacts/source-<viewport>.png (the parity seam) — no comparison; run `verify --pixel` afterwards' )
	.option( '--pixel-mask <selector...>', 'with --pixel: CSS selectors of dynamic regions to mask (carousels, clocks)', [] )
	.option( '--pixel-mode <mode>', 'with --pixel: colour scheme to capture — light, dark, or both (default light)', 'light' )
	.option( '--pixel-threshold <n>', 'with --pixel: per-pixel sensitivity 0-1 (default 0.1)', '0.1' )
	.option( '--pixel-max-diff <n>', 'with --pixel: fail above this differing-pixel ratio (default 0.001 = 0.1%)', '0.001' )
	.option( '--pixel-min-ssim <n>', 'with --pixel: fail below this SSIM (default 0.98)', '0.98' )
	.option( '--strict-pixel', 'with --pixel: force the parity gate to BLOCK, overriding verify.gates (also fails when nothing could be compared)' )
	.option( '--colors', 'diff the build\u0027s computed body/header/footer colours against the recorded baseline (CIEDE2000; needs `analyze --colors`; requires Playwright)' )
	.option( '--colors-warn <n>', 'with --colors: \u0394E00 at/above this warns (default 3)', '3' )
	.option( '--colors-fail <n>', 'with --colors: \u0394E00 at/above this fails (default 6)', '6' )
	.option( '--colors-modes <modes>', 'with --colors: colour schemes to measure, comma-separated (default light,dark)', 'light,dark' )
	.option( '--strict-colors', 'with --colors: fail when a region the source had is missing from the build, or resolved to an empty element' )
	.option( '--chrome', 'gate chrome STATES the colour gate cannot see \u2014 the opened mobile menu\u0027s surface and ink, and the header\u0027s container cap and gutter vs the source (needs `analyze --geometry`; requires Playwright)' )
	.option( '--forms', 'gate the enquiry contract in the built pages: a form band must render a form, with a fillable field, posting at the configured endpoint, and an Elementor carrier post that can dispatch (on by default)' )
	.option( '--no-forms', 'skip the enquiry-contract gate' )
	.option( '--strict-facts', 'fail when a declared band fact did not reach the built HTML (default: report only)' )
	.option( '--strict-media', 'fail when the artifact still ships a JPEG/PNG the localizer could not re-encode (Proposal 140)' )
	.option( '--fonts', 'render-check every icon font family the built page uses (requires Playwright; on by default outside --minimal)' )
	.option( '--strict-fonts', 'fail when an icon font family used by the page lost every face, or has no usable face in the browser (default: warn)' )
	.option( '--deployed <url>', 'fetch the live site and compare its forge-build marker to this build (the post-deploy stale-release check)' )
	.option( '--expect-build <id>', 'with --deployed: the id the live site should serve (default: the local build marker, then FORGE_BUILD_ID)' )
	.option( '--strict-deployed', 'with --deployed: fail on a missing or mismatched live marker (default: warn)' )
	.option( '--tracking', 'gate the tracking block: consent ordering, verification tokens/files, event ownership, CSP allowlist (Proposal 130)' )
	.option( '--strict-tracking', 'with --tracking: treat warnings as failures (a stale CSP host, a double-count risk)' )
	.option( '--seo', 'gate the SEO head: double-branded titles, robots directives, Open Graph/Twitter tags, JSON-LD graph (Proposal 131)' )
	.option( '--feeds', 'gate the live feeds: no upstream origin in HTML, allowlisted image hosts, route + RFC 5861 cache headers, not a collection (Proposal 223)' )
	.option( '--strict-seo', 'with --seo: treat warnings as failures (a missing canonical, an incomplete social head)' )
	.option( '--structured', 'with --seo: require every JSON-LD price/number/date to appear in the visible page text (Proposal 136)' )
	.option( '--seo-pages <n>', 'with --seo: how many built pages to audit (default 8)', '8' )
	.option( '--baselines', 'note the opt-in Playwright baseline step' )
	.option( '--visual', 'also compare SOURCE and BUILT screenshots with a vision model (Proposal 118)' )
	.option( '--serve <port>', 'with --visual: boot the built site with `astro preview` on <port> while you capture it' )
	.option( '--wait <seconds>', 'with --visual: poll for the dropped built screenshot this many seconds (default 90)', '90' )
	.option( '--min-fidelity <n>', 'with --visual --strict-visual: fail below this 0-100 score (default 70)', '70' )
	.option( '--strict-visual', 'fail the command when the visual comparison cannot run or scores below --min-fidelity' )
	.action( async ( profileRef, options ) => {
		await runVerify( profileRef, options );
	} );

program
	.command( 'deployed' )
	.description( 'check that the live site serves the build you just published (the forge-build marker)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the built forge project directory (its index.html carries the expected marker)' )
	.option( '--url <url>', 'live URL (default: the profile\u2019s deploy.publicOrigin or url)' )
	.option( '--expect-build <id>', 'expected marker (default: the local build marker, then FORGE_BUILD_ID)' )
	.option( '--strict', 'fail on a missing or mismatched live marker (default: warn)' )
	.action( async ( profileRef, options ) => {
		const profile = await loadProfile( profileRef );
		const url = options.url ?? resolveSiteUrl( profile );
		if ( ! url ) {
			console.error( 'No live URL \u2014 pass --url or set deploy.publicOrigin/url on the profile.' );
			process.exit( 1 );
		}
		const verdict = await checkDeployedBuild( {
			target: options.target,
			url,
			expected: options.expectBuild,
			attempts: 6,
			delayMs: 5_000,
		} );
		const mark = verdict.status === 'pass' ? '\u2713' : verdict.status === 'skip' ? '\u2013' : '\u26a0';
		console.log( `${ mark } Deployed build [${ url }]: ${ verdict.note }.` );
		if ( verdict.status !== 'pass' && verdict.status !== 'skip' && options.strict ) {
			process.exitCode = 1;
		}
	} );

// -- handoff lock ------------------------------------------------------------

/** The profile's on-disk path, when the ref is a file (registered sites have none). */
function profilePathOf( ref ) {
	return existsSync( ref ) ? ref : undefined;
}

async function generatorLabel() {
	try {
		const pkgUrl = new URL( '../package.json', import.meta.url );
		const pkg = JSON.parse( await readFile( fileURLToPath( pkgUrl ), 'utf8' ) );
		return `${ pkg.name }@${ pkg.version }`;
	} catch {
		return 'nvoos-astro-forge';
	}
}

/**
 * The profile's ownership record in lock shape (no fingerprint). The CI path
 * scaffolds into a fresh temp target, so `forge.lock.json` never exists there —
 * `forge lock` writes `locked: { at, by, reason }` on the committed profile
 * instead (see the scaffold guard's comment).
 */
function profileLockRecord( profile ) {
	const locked = profile.locked;
	if ( ! locked || typeof locked !== 'object' ) {
		return undefined;
	}
	return {
		version: 1,
		generator: 'site profile',
		site: profile.name ?? 'site',
		lockedAt: locked.at ?? 'unknown',
		lockedBy: locked.by,
		reason: locked.reason,
		fingerprint: {},
	};
}

program
	.command( 'lock' )
	.description( 'hand a forged project over to custom development (the forge will stop overwriting it, Proposal 141)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the scaffolded forge project to lock' )
	.option( '--by <name>', 'who is taking the site over (recorded in the lock)' )
	.option( '--reason <text>', 'why (recorded in the lock, e.g. "custom dev handoff")' )
	.option( '--force', 're-lock a project that is already locked (refreshes the fingerprint)' )
	.option( '--no-profile', 'do not mark the site profile as locked (project lock only)' )
	.action( async ( profileRef, options ) => {
		const profile = await loadProfile( profileRef );
		if ( ! existsSync( options.target ) ) {
			console.error( `No such target: ${ options.target }` );
			process.exit( 1 );
		}
		if ( isLocked( options.target ) && options.force !== true ) {
			const existing = await readLock( options.target );
			console.error( `Already locked: ${ describeLock( existing ) }` );
			console.error( 'Pass --force to re-lock and refresh the fingerprint.' );
			process.exit( 1 );
		}
		const lock = await computeLock( options.target, {
			site: profile.name ?? 'site',
			source: profile.url,
			generator: await generatorLabel(),
			by: options.by,
			reason: options.reason,
		} );
		await writeLock( options.target, lock );
		console.log( `\u2713 Locked ${ lock.fingerprint ? Object.keys( lock.fingerprint ).length : 0 } managed file(s) in ${ options.target }.` );
		console.log( `  ${ describeLock( lock ) }` );
		const profilePath = profilePathOf( profileRef );
		if ( profilePath && options.profile !== false ) {
			profile.locked = { at: lock.lockedAt, by: lock.lockedBy, reason: lock.reason };
			await writeFile( profilePath, `${ JSON.stringify( profile, null, '\t' ) }\n`, 'utf8' );
			console.log( `  Profile marked locked: ${ profilePath }` );
		}
		console.log( '\nWhat changes now:' );
		console.log( '  \u00b7 scaffold/deploy refuse to overwrite this target (pass --unlock to re-forge)' );
		console.log( '  \u00b7 the project\u2019s `npm run check` reports hand-edits as expected drift, not failures' );
		console.log( '  \u00b7 `forge status` shows the owner record and everything changed since handoff' );
	} );

program
	.command( 'unlock' )
	.description( 'return a locked project to the forge (destructive for hand-edits on the next re-forge)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the locked forge project' )
	.option( '--yes', 'required in non-interactive runs (CI, scripts)' )
	.option( '--no-profile', 'do not clear the site profile\u2019s locked flag' )
	.action( async ( profileRef, options ) => {
		const profilePath = profilePathOf( profileRef );
		const profile = profilePath ? await loadProfile( profileRef ) : null;
		const profileLocked = Boolean( profile ) && profile.locked && typeof profile.locked === 'object';
		const projectLocked = isLocked( options.target );

		if ( ! projectLocked && ! profileLocked ) {
			console.log( `${ options.target } is not locked \u2014 nothing to unlock.` );
			return;
		}

		if ( ! projectLocked && profileLocked && options.profile === false ) {
			console.log( `${ options.target } has no project lock; the profile lock was left in place (--no-profile).` );
			return;
		}

		if ( options.yes !== true ) {
			if ( ! isInteractive() ) {
				console.error( 'Refusing to unlock without --yes in a non-interactive run.' );
				process.exit( 1 );
			}
			const proceed = await confirm( {
				message: `Unlock ${ options.target }? The next re-forge will overwrite hand-written work.`,
				initialValue: false,
			} );
			if ( isCancel( proceed ) || proceed !== true ) {
				console.log( 'Cancelled.' );
				return;
			}
		}

		if ( projectLocked ) {
			const lock = await readLock( options.target );
			await removeLock( options.target );
			console.log( `\u2713 Unlocked ${ options.target } (${ describeLock( lock ) } removed).` );
		} else {
			console.log( `${ options.target } has no project lock; clearing the profile lock only.` );
		}

		if ( profilePath && options.profile !== false && profileLocked ) {
			delete profile.locked;
			await writeFile( profilePath, `${ JSON.stringify( profile, null, '\t' ) }\n`, 'utf8' );
			console.log( `  Profile flag cleared: ${ profilePath }` );
		}
	} );

program
	.command( 'status' )
	.description( 'report who owns a forged project and what changed since handoff' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the scaffolded project' )
	.action( async ( profileRef, options ) => {
		const profile = await loadProfile( profileRef );
		// The ownership record may live on the committed profile alone (the CI
		// path has no project tree to fingerprint). Without the fallback a locked
		// site with no local `forge.lock.json` reports as forge-owned.
		const projectLock = await readLock( options.target );
		const lock = projectLock ?? profileLockRecord( profile );
		console.log( `Site:   ${ profile.name ?? 'site' } (${ profile.url ?? 'unknown source' })` );
		console.log( `Target: ${ options.target }` );
		console.log( `Owner:  ${ describeLock( lock ) }` );
		if ( projectLock ) {
			const drift = await lockDrift( options.target, lock );
			const total = Object.keys( lock.fingerprint ).length;
			console.log( `Locked: ${ total } managed file(s), ${ lock.generator }` );
			console.log( `Since handoff: ${ drift.changed.length } edited, ${ drift.added.length } added, ${ drift.removed.length } removed.` );
			for ( const path of drift.changed.slice( 0, 10 ) ) {
				console.log( `  ~ ${ path }` );
			}
			for ( const path of drift.added.slice( 0, 10 ) ) {
				console.log( `  + ${ path }` );
			}
			for ( const path of drift.removed.slice( 0, 10 ) ) {
				console.log( `  - ${ path }` );
			}
		}
		const indexHtml = await readBuiltHtml( options.target );
		if ( indexHtml ) {
			const bands = renderableBands( profile.design );
			const audit = auditBands( {
				sections: bands,
				builtHtml: indexHtml,
				positional:
					profile.design?.bandSource === 'outline' || ( profile.design?.sections?.length ?? 0 ) === 0,
				localizedMedia: await readLocalizedMedia( options.target ),
				text: profile.text,
				geometry: profile.geometry,
			} );
			console.log( '\nBuilt bands:' );
			console.log( formatBandReport( audit ) );
		} else {
			console.log( '\n(No dist/ yet \u2014 run `npm run build` in the target to audit its bands.)' );
		}
	} );

const siteCommand = program
	.command( 'site' )
	.description( 'manage registered sites (the multi-site registry)' );
siteCommand
	.command( 'add' )
	.description( 'register a profile under a name' )
	.argument( '<name>' )
	.argument( '<profilePath>', 'path to the site.json profile' )
	.option( '--url <url>', 'site URL (defaults to the profile\'s url)' )
	.option( '--default', 'make this the default site' )
	.action( async ( name, profilePath, options ) => {
		await runSiteAdd( name, profilePath, options );
	} );
siteCommand
	.command( 'remove' )
	.description( 'remove a registered site' )
	.argument( '<name>' )
	.action( async ( name ) => {
		await runSiteRemove( name );
	} );
siteCommand
	.command( 'list' )
	.description( 'list registered sites' )
	.action( async () => {
		await runSiteList();
	} );
siteCommand
	.command( 'use' )
	.description( 'set the default site' )
	.argument( '<name>' )
	.action( async ( name ) => {
		await runSiteUse( name );
	} );

const vaultCommand = program
	.command( 'vault' )
	.description( 'manage the credential vault (AES-256-GCM)' );
vaultCommand
	.command( 'set' )
	.description( 'store a secret (value on stdin — never argv)' )
	.argument( '<name>' )
	.action( async ( name ) => {
		await runVaultSet( name );
	} );
vaultCommand
	.command( 'delete' )
	.description( 'delete a vault entry' )
	.argument( '<name>' )
	.action( async ( name ) => {
		await runVaultDelete( name );
	} );
vaultCommand
	.command( 'list' )
	.description( 'list vault entry names' )
	.action( async () => {
		await runVaultList();
	} );

/** Shared scaffold options — the default command and the `forge` alias. */
function scaffoldOptions( cmd ) {
	return cmd
		.argument( '<profileRef>', 'site.json path or registered site name' )
		.option( '--target <dir>', 'scaffold target directory' )
		.option( '--template <nameOrPath>', 'built-in template name or a directory path' )
		.option( '--variant <name>', `additive template variant: ${ TEMPLATE_VARIANTS.join( ' | ' ) }` )
		.option( '--preset <name>', PRESET_NAMES.join( ' | ' ) )
		.option( '--render <mode>', 'static | ssr (default: the preset\'s render mode, static)' )
		.option( '--theme-policy <policy>', 'auto | light | dark | brand:<slug> (default: auto)' )
		.option( '--og-images', 'scaffold the per-post OG card endpoint (adds satori/resvg deps)' )
		.option( '--overwrite', 'replace a non-forge target directory' )
		.option( '--content <dir>', 'materialized content directory copied into src/content (a site with no CMS)' )
		.option( '--media-snapshot <dir>', 'committed media snapshot copied into media-snapshot/ (default: sites/<name>.media when media.snapshot is true)' )
		.option( '--feed-snapshot <dir>', 'committed feed snapshot copied into src/content/<feed>.snapshot.json as the route zero-state (default: sites/<name>.feeds when a feed has snapshot: true)' )
		.option( '--products-snapshot <dir>', 'committed product snapshot copied into src/content/<slug>.snapshot.json as the shopify source fallback (default: sites/<name>.products)' )
		.option( '--pixel-seam <dir>', 'committed pixel seam (source-<viewport>.png) copied into verify-artifacts/ as the pixel parity reference (default: sites/<name>.verify)' )
		.option( '--unlock', 're-forge a target that is LOCKED for hand-editing (destroys custom work)' )
		.option( '--check', 'verify collection sizes against the page caps (no scaffold)' )
		.option( '--gate <mode>', 'publication gate: auto | off | maintenance | coming_soon (default: auto when the profile has gatePublish)' )
		.option( '--strict-contrast', 'fail the build when a rendered pair fails WCAG (designAudit: strict)' )
		.option( '--no-agents', 'skip the AGENTS.md/.context agent stubs' )
		.option( '--demo-content', 'keep the template placeholder post/page (off by default: a real site must not ship them)' );
}

// The scaffold is the DEFAULT command (`isDefault`), so the bare form
// `node scripts/forge.mjs site.json --target <dir> …` and the explicit
// `forge` word parse identically — and the scaffold options are scoped to
// this command (program-level options would shadow the wizard/deploy
// subcommands' own --target flags).
const forgeCommand = program
	.command( 'forge', { isDefault: true } )
	.description( 'scaffold the Astro project (the default command)' );
scaffoldOptions( forgeCommand ).action( async ( profileRef, options ) => {
	if ( ! profileRef ) {
		fail( 'Missing <site.json|name> — see --help.' );
	}
	await runScaffold( profileRef, options );
} );

program
	.command( 'tokens' )
	.description( 're-apply a profile\'s design tokens to an existing forged project (no re-scaffold)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.option( '--target <dir>', 'the forged project directory' )
	.option( '--check', 'report drift only; exit 1 when the block does not match the profile' )
	.action( async ( profileRef, options ) => {
		await runTokens( profileRef, options );
	} );

program
	.command( 'review' )
	.description( 'visual review: structural band coverage + per-band rubric + motion, into a report (Proposal 228)' )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--target <dir>', 'the built forge project directory (dist/ must exist)' )
	.option( '--source <url>', 'the source URL to compare against (optional; defaults to the profile url)' )
	.option( '--viewports <list>', 'comma-separated viewport names to capture (desktop,tablet,mobile)' )
	.option( '--motion', 'capture motion frames and pair them with the animation inventory' )
	.option( '--out <dir>', 'where to write review.json + review.md (default <target>/review-artifacts)' )
	.option( '--baseline <file>', 'a previous review.json to diff against (a band that regressed is named)' )
	.option( '--no-capture', 'skip Playwright capture (structural checks only)' )
	.option( '--min-score <n>', 'the --strict per-band score threshold (default 0.7)' )
	.option( '--strict', 'fail (exit 1) when a structural check fails or the score is below --min-score' )
	.option( '--loop', 'run the systematic parity loop (Proposal 230): visual contract + per-band SSIM, recursive narrowing, per-pass artifacts' )
	.option( '--max-passes <n>', 'with --loop: the maximum number of passes (default 5)' )
	.option( '--class-diff', 'also diff the rendered source class set against the built page (advisory; names candidate missing elements)' )
	.option( '--llm', 'with --loop: also ask a local model for an advisory triage rationale and edit (Ollama :11434, LM Studio :1234); skipped silently when neither answers' )
	.action( async ( profileRef, options ) => {
		if ( options.loop ) {
			await runParityLoopCommand( profileRef, options );
			return;
		}
		await runReviewCommand( profileRef, options );
	} );

program
	.command( 'text' )
	.description( "refresh a site's per-band text baseline from its OWN materialized page (no network by default)" )
	.argument( '<profileRef>', 'site.json path (writable) or registered site name' )
	.option( '--from <source>', 'the HTML document to extract from: a local file, or an http(s) URL (default: <profile>.content/pages/<frontPage>.html)' )
	.option( '--alt', 'include <img alt> text, mirroring `analyze --text-alt`' )
	.option( '--dry-run', 'print the per-band movement without writing the profile' )
	.option( '--force', 'write even when re-serialising the profile would reformat the file wholesale' )
	.action( async ( profileRef, options ) => {
		const { refreshTextBaseline } = await import( '../lib/text-refresh.ts' );
		const profilePath = profilePathOf( profileRef );
		const profile = await loadProfile( profileRef );

		// Resolve the document. The materialized front page is the SAME source a
		// build renders, so a refresh can never pick up copy the site moved away
		// from — the trap a re-analyze of the live URL sets.
		let html;
		let from;
		if ( options.from ) {
			if ( /^https?:\/\//i.test( options.from ) ) {
				const response = await fetchText( fetch, options.from, {} );
				if ( response.status !== 200 || ! response.text ) {
					fail( `${ options.from } returned ${ response.status } — nothing to extract.` );
				}
				html = response.text;
				from = options.from;
			} else {
				html = await readFile( options.from, 'utf8' ).catch( ( error ) => {
					fail( `Cannot read ${ options.from }: ${ error.message }` );
				} );
				from = options.from;
			}
		} else {
			if ( ! profilePath ) {
				fail( 'A refresh writes the profile, so pass the profile PATH (a registered name resolves to a read-only reference).' );
			}
			const contentDir = profilePath.replace( /\.json$/, '.content' );
			const candidates = [];
			if ( profile.frontPage ) {
				candidates.push( join( contentDir, 'pages', `${ profile.frontPage }.html` ) );
			}
			candidates.push( join( contentDir, 'pages', 'home.html' ), join( contentDir, 'pages', 'index.html' ) );
			from = candidates.find( ( candidate ) => existsSync( candidate ) );
			if ( ! from ) {
				fail(
					`No materialized front page under ${ join( contentDir, 'pages' ) } — pass --from <html file> (a snapshot) or --from <url> (only when the live site IS the source of truth).\nLooked for:\n  ${ candidates.join( '\n  ' ) }`
				);
			}
			html = await readFile( from, 'utf8' );
		}

		const result = refreshTextBaseline( profile, html, {
			includeAlt: options.alt === true,
			source: /^https?:\/\//i.test( from ) ? 'live' : 'materialized',
		} );

		if ( result.empty ) {
			fail(
				`${ from } yielded no per-band text for ${ ( profile.design?.sections ?? [] ).length } declared band(s) — refusing to replace a real baseline with an empty one.`
			);
		}

		console.log( `Text baseline ← ${ from }` );
		for ( const band of result.bands ) {
			const arrow = band.after === band.before ? '=' : band.after > band.before ? '↑' : '↓';
			console.log(
				`  ${ arrow } ${ band.id.padEnd( 8 ) } ${ String( band.before ).padStart( 4 ) } → ${ String( band.after ).padStart( 4 ) } chars \u00b7 keeps ${ ( band.coverage * 100 ).toFixed( 1 ) }% of the baseline it replaces`
			);
		}
		for ( const id of result.missing ) {
			console.warn( `  \u26a0 ${ id }: no text extracted (the band keeps no baseline)` );
		}
		for ( const id of result.dropped ) {
			console.warn( `  \u26a0 ${ id }: baseline entry dropped (the profile no longer declares this band)` );
		}
		console.log(
			`  page ${ result.text.page.length } chars \u00b7 ${ result.text.sections.length } band(s) \u00b7 ${ result.text.skipped.length } skipped`
		);

		if ( options.dryRun ) {
			console.log( 'Dry run — the profile was not written.' );
			return;
		}

		// A whole-file stringify must reproduce the file byte-for-byte, or this
		// rewrites formatting the operator owns (sites/eca.json is not tab-plain).
		// Refuse, and say why, rather than bury the baseline change in a 100 KB diff.
		const raw = await readFile( profilePath, 'utf8' );
		const canonical = JSON.stringify( profile, null, '\t' ) + '\n';
		if ( canonical !== raw && ! options.force ) {
			fail(
				`${ profilePath } is not formatted as tab-indented JSON, so writing it would reformat the whole file.\nRe-run with --force if that is acceptable, or apply the refreshed text block by hand (--dry-run prints it).`
			);
		}

		const next = { ...profile, text: result.text };
		await writeFile( profilePath, JSON.stringify( next, null, '\t' ) + '\n', 'utf8' );
		console.log( `\u2713 Wrote ${ profilePath }` );
		console.log( 'Next: forge verify <profile> --target <dir> --minimal (the per-band text gate now diffs against this baseline).' );
	} );

program
	.command( 'materialize' )
	.description( "recover a built artifact's baked content into local content files (a site that outlived its CMS)" )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.option( '--from <dir>', 'the built project that carries dist/server' )
	.option( '--from-wp', 'capture the LIVE WordPress instead (a static build carries no content store)' )
	.option( '--out <dir>', 'where to write (default: <profile>.content beside the profile)' )
	.action( async ( profileRef, options ) => {
		const { findContentStore, materializeContent, materializeFromWordPress } = await import( '../lib/materialize.ts' );
		const profilePath = profilePathOf( profileRef );
		const derivedOut = profilePath ? profilePath.replace( /\.json$/, '.content' ) : undefined;
		const outDir = options.out ?? derivedOut;
		if ( ! outDir ) {
			console.error( 'Could not derive the output directory from the profile — pass --out.' );
			process.exit( 1 );
		}
		if ( options.fromWp && options.from ) {
			console.error( 'Pass either --from <built project> or --from-wp, not both.' );
			process.exit( 1 );
		}
		if ( ! options.fromWp && ! options.from ) {
			console.error( 'Pass --from <built project> (recover a built artifact) or --from-wp (capture the live CMS).' );
			process.exit( 1 );
		}

		let documents;
		if ( options.fromWp ) {
			const profile = await loadProfile( profileRef );
			const auth =
				process.env.WP_APPLICATION_USER && process.env.WP_APPLICATION_PASSWORD
					? {
							type: 'basic',
							username: process.env.WP_APPLICATION_USER,
							password: process.env.WP_APPLICATION_PASSWORD,
						  }
					: undefined;
			console.log( `Capturing ${ profile.url } (live CMS) → ${ outDir }` );
			documents = await materializeFromWordPress( {
				profile,
				auth,
				outDir,
				log: ( line ) => console.log( `  ${ line }` ),
			} );
		} else {
			const storeFile = await findContentStore( options.from );
			if ( ! storeFile ) {
				console.error( `No baked content store under ${ options.from }/dist/server/chunks/ — is that a built forge project? A static build carries none: use --from-wp instead.` );
				process.exit( 1 );
			}
			documents = await materializeContent( { storeFile, outDir } );
		}

		console.log( `\u2713 Materialized ${ documents.length } document(s) into ${ outDir }` );
		for ( const doc of documents ) {
			// A shared slug is now renamed in BOTH the filename and the frontmatter,
			// so `file` always equals `slug`; the provenance field is the signal.
			const renamed = doc.slugRenamedFrom
				? ` (was "${ doc.slugRenamedFrom }" — the slug is shared; both documents kept)`
				: '';
			console.log( `  - ${ doc.collection }/${ doc.slug } — ${ doc.htmlBytes } B body${ renamed }` );
		}
		// The flag is the DECLARATION that the CMS is gone, so the operator makes
		// it deliberately: setting it turns every collection local-only.
		console.log( '\nNext: declare "content": { "source": "materialized" } in the profile (every collection then reads the snapshot and never fetches), then:' );
		console.log( `  forge ${ profileRef } --target <dir>${ outDir === derivedOut ? '' : ` --content ${ outDir }` }` );
	} );

program
	.command( 'media-snapshot' )
	.description( "freeze a localized build's media beside the profile (a CMS-less site's outage net)" )
	.argument( '<profileRef>', 'site.json path or registered site name' )
	.requiredOption( '--from <dir>', 'the built project carrying .forge-cache/media-localize.json' )
	.option( '--out <dir>', 'where to write (default: <profile>.media beside the profile)' )
	.option( '--strict', 'exit 1 when the snapshot carries advisory warnings (CI)' )
	.action( async ( profileRef, options ) => {
		const { writeMediaSnapshot } = await import( '../lib/media-snapshot.ts' );
		const profilePath = profilePathOf( profileRef );
		const outDir = options.out ?? ( profilePath ? profilePath.replace( /\.json$/, '.media' ) : undefined );
		if ( ! outDir ) {
			console.error( 'Could not derive the output directory from the profile — pass --out.' );
			process.exit( 1 );
		}
		try {
			const result = await writeMediaSnapshot( {
				projectDir: options.from,
				outDir,
				strict: Boolean( options.strict ),
			} );
			console.log(
				`\u2713 Snapshotted ${ result.count } URL(s) / ${ result.files } file(s) (${ ( result.bytes / 1024 / 1024 ).toFixed( 1 ) } MB) into ${ outDir }`
			);
			for ( const url of result.missing.slice( 0, 10 ) ) {
				console.warn( `  \u26a0 missing from the build: ${ url }` );
			}
			if ( result.missing.length > 10 ) {
				console.warn( `  \u2026and ${ result.missing.length - 10 } more (the build report names them).` );
			}
			for ( const warning of result.warnings.slice( 0, 10 ) ) {
				console.warn( `  \u26a0 ${ warning }` );
			}
			if ( result.warnings.length > 10 ) {
				console.warn( `  \u2026and ${ result.warnings.length - 10 } more warning(s).` );
			}
			console.log( '\nNext: set "media": { "snapshot": true } on the profile, then rebuild.' );
		} catch ( error ) {
			console.error( error instanceof Error ? error.message : error );
			process.exit( 1 );
		}
	} );

await program.parseAsync( process.argv );
