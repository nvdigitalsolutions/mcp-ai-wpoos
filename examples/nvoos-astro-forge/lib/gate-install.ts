// SPDX-License-Identifier: MIT
/**
 * @fileoverview Retrofit the managed publication gate onto an existing forge project without re-scaffolding.
 *
 * Emits the server.js front controller and forge-gate modules, switches the
 * Astro node adapter to middleware mode, writes the gate boot manifest,
 * refreshes the drift-manifest hash and keeps the deploy-tree scripts gate-aware.
 * Also mints the operator preview token with the runtime's HMAC recipe.
 */
// ---------------------------------------------------------------------------
// gate-install.ts — the operator path for enabling Proposal 165 on an existing
// managed project (NUGL, 2026-12-14). Re-scaffolding a hand-tuned frontend is
// forbidden: it swaps the whole target and discards custom pages, components
// and content wiring. This module writes ONLY the gate artifacts:
//
//   server.js                        the front controller (from gate-runtime.ts)
//   forge-gate/{runtime,static,redirects}.mjs
//   gate.generated.json              the boot state (from gate-publish.ts)
//   astro.config.mjs                 adapter: node({ mode: 'middleware' })
//   nvoos.generated.json             refresh the gate manifest hash when present
//   scripts/{sync,verify}-deploy-tree.mjs  refresh when they lack the gate blocks
//
// The runtime polls the CMS bridge unless `managed.enabled === false`. A mode
// forced here is NOT what the bridge reports, so polling defaults OFF: leaving
// it on flips the site back to `off` on the first 60 s poll.
// ---------------------------------------------------------------------------

import { createHash, createHmac } from 'node:crypto';
import { existsSync } from 'node:fs';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';

import { gateManifest, overridePublication, resolveGateConfig, type GateManifest } from './gate-publish.ts';
import { renderFrontController, renderGateRedirects, renderGateRuntime, renderGateStatic } from './gate-runtime.ts';
import { renderSyncDeployTree, renderVerifyDeployTree } from './managed-runtime.ts';
import type { ForgeGatePublish, GateMode } from './types.ts';

const MIN_TTL_SECONDS = 60;
const MAX_TTL_SECONDS = 86_400;
const DEFAULT_TTL_SECONDS = 43_200;

const ADAPTER_MIDDLEWARE = /\badapter\s*:\s*node\(\s*\{\s*mode\s*:\s*(['"])middleware\1\s*\}\s*\)/;
const ADAPTER_STANDALONE = /\badapter\s*:\s*node\(\s*\{\s*mode\s*:\s*(['"])standalone\1\s*\}\s*\)/;

export interface ApplyGateOptions {
	/** Existing forge project directory (must carry astro.config.mjs + package.json). */
	targetDir: string;
	/** The boot mode written to gate.generated.json. */
	mode: GateMode;
	/** Keep CMS bridge polling on. Default false (a forced mode would otherwise flip off). */
	poll?: boolean;
	/** Operator preview-link lifetime in seconds (60..86400; default 43200). */
	ttlSeconds?: number;
	honor?: ForgeGatePublish[ 'honor' ];
	trust?: ForgeGatePublish[ 'trust' ];
	now?: Date;
}

export interface ApplyGateResult {
	targetDir: string;
	mode: GateMode;
	manifest: GateManifest;
	/** Project-relative paths written. */
	written: string[];
	/** Whether astro.config.mjs moved from standalone to middleware. */
	adapter: 'patched' | 'already-middleware';
	/** Generated scripts refreshed because they lacked the gate wiring. */
	scripts: string[];
	/** True when nvoos.generated.json's gate manifest hash was refreshed. */
	driftUpdated: boolean;
}

function boundedTtl( value: number | undefined ): number {
	if ( value === undefined ) {
		return DEFAULT_TTL_SECONDS;
	}
	if ( ! Number.isFinite( value ) || value < MIN_TTL_SECONDS || value > MAX_TTL_SECONDS ) {
		throw new Error(
			`ttlSeconds must be between ${ MIN_TTL_SECONDS } and ${ MAX_TTL_SECONDS } (got ${ value }).`
		);
	}
	return Math.floor( value );
}

/**
 * Install or refresh the publication gate on an existing managed project.
 *
 * Writes only forge-owned artifacts; hand-written pages, components, routes and
 * content are untouched. The Astro adapter MUST be switched to middleware mode
 * because the front controller composes the handler itself (a standalone entry
 * binds its own listener and the gate would never run).
 */
export async function applyPublicationGate( options: ApplyGateOptions ): Promise< ApplyGateResult > {
	const targetDir = path.resolve( options.targetDir );
	const astroConfigPath = path.join( targetDir, 'astro.config.mjs' );
	const pkgPath = path.join( targetDir, 'package.json' );
	if ( ! existsSync( pkgPath ) || ! existsSync( astroConfigPath ) ) {
		throw new Error(
			`gate-install: ${ targetDir } is not a forge project (needs astro.config.mjs and package.json).`
		);
	}

	const astroConfig = await readFile( astroConfigPath, 'utf8' );
	if ( ! /output\s*:\s*['"]server['"]/.test( astroConfig ) ) {
		throw new Error( "gate-install: astro.config.mjs must declare output: 'server' for the managed front controller." );
	}
	let adapter: ApplyGateResult[ 'adapter' ];
	if ( ADAPTER_MIDDLEWARE.test( astroConfig ) ) {
		adapter = 'already-middleware';
	} else if ( ADAPTER_STANDALONE.test( astroConfig ) ) {
		await writeFile(
			astroConfigPath,
			astroConfig.replace( ADAPTER_STANDALONE, "adapter: node({ mode: 'middleware' })" ),
			'utf8'
		);
		adapter = 'patched';
	} else {
		throw new Error(
			'gate-install: astro.config.mjs has no `adapter: node({ mode: ... })` to switch to middleware — the front controller cannot compose this project.'
		);
	}

	const gateBlock: ForgeGatePublish = {
		...( options.honor ? { honor: options.honor } : {} ),
		...( options.trust ? { trust: options.trust } : {} ),
		bypass: { ttlSeconds: boundedTtl( options.ttlSeconds ) },
		managed: { enabled: options.poll === true },
	};
	const config = resolveGateConfig( { gatePublish: gateBlock } );
	const publication = overridePublication( options.mode, config, options.now ?? new Date() );
	const manifest = gateManifest( publication, config );
	const manifestText = JSON.stringify( manifest, null, '\t' ) + '\n';

	const written: string[] = [];
	if ( adapter === 'patched' ) {
		written.push( 'astro.config.mjs' );
	}

	const artifacts: Array< [ string, string ] > = [
		[ 'server.js', renderFrontController() ],
		[ 'forge-gate/runtime.mjs', renderGateRuntime() ],
		[ 'forge-gate/static.mjs', renderGateStatic() ],
		[ 'forge-gate/redirects.mjs', renderGateRedirects() ],
		[ 'gate.generated.json', manifestText ],
	];
	await mkdir( path.join( targetDir, 'forge-gate' ), { recursive: true } );
	for ( const [ relative, contents ] of artifacts ) {
		await writeFile( path.join( targetDir, relative ), contents, 'utf8' );
		written.push( relative );
	}

	// Generated deploy scripts: refresh ONLY when they predate the gate wiring.
	// A project already carrying the blocks keeps its copy (local tweaks stay).
	const scripts: string[] = [];
	const ensureScript = async ( name: string, render: () => string ): Promise< void > => {
		const relative = `scripts/${ name }`;
		const existing = await readFile( path.join( targetDir, relative ), 'utf8' ).catch( () => null );
		if ( existing !== null && existing.includes( 'forge-gate' ) ) {
			return;
		}
		await mkdir( path.join( targetDir, 'scripts' ), { recursive: true } );
		await writeFile( path.join( targetDir, relative ), render(), 'utf8' );
		scripts.push( relative );
		written.push( relative );
	};
	await ensureScript( 'sync-deploy-tree.mjs', renderSyncDeployTree );
	await ensureScript( 'verify-deploy-tree.mjs', renderVerifyDeployTree );

	// Keep the generated-artifact drift gate green: nvoos.generated.json pins
	// gate.generated.json's sha256, and check-generated.mjs fails on stale hashes.
	let driftUpdated = false;
	const driftPath = path.join( targetDir, 'nvoos.generated.json' );
	const driftRaw = await readFile( driftPath, 'utf8' ).catch( () => null );
	if ( driftRaw !== null ) {
		try {
			const drift = JSON.parse( driftRaw ) as { files?: Record< string, string > };
			if ( drift && typeof drift === 'object' && drift.files && typeof drift.files === 'object' ) {
				drift.files[ 'gate.generated.json' ] = createHash( 'sha256' ).update( manifestText ).digest( 'hex' );
				await writeFile( driftPath, JSON.stringify( drift, null, 2 ) + '\n', 'utf8' );
				driftUpdated = true;
				written.push( 'nvoos.generated.json' );
			}
		} catch {
			// An unreadable manifest is left alone; the caller reports the state.
		}
	}

	return {
		targetDir,
		mode: options.mode,
		manifest,
		written,
		adapter,
		scripts,
		driftUpdated,
	};
}

export interface BypassToken {
	token: string;
	/** Unix seconds the runtime compares against. */
	exp: number;
	/** ISO 8601 UTC expiry. */
	expiresAt: string;
	ttlSeconds: number;
}

/**
 * `<exp>.<sig>` — the exact token `forge-gate/runtime.mjs` accepts:
 * sig = HMAC-SHA256(secret, 'bypass.v1.' + exp).hex, exp = floor(now/1000) + ttl.
 */
export function mintBypassToken( options: {
	secret: string;
	ttlSeconds?: number;
	now?: Date;
} ): BypassToken {
	const secret = String( options.secret ?? '' ).trim();
	if ( ! secret ) {
		throw new Error(
			'gate-link: a signing secret is required (NVOOS_FORGE_GATE_SECRET, --secret-file, or .forge-gate-secret).'
		);
	}
	const ttlSeconds = boundedTtl( options.ttlSeconds );
	const exp = Math.floor( ( options.now ?? new Date() ).getTime() / 1000 ) + ttlSeconds;
	const sig = createHmac( 'sha256', secret ).update( 'bypass.v1.' + exp ).digest( 'hex' );
	return {
		token: `${ exp }.${ sig }`,
		exp,
		expiresAt: new Date( exp * 1000 ).toISOString(),
		ttlSeconds,
	};
}

/** Build the preview URL the front controller exchanges for the bypass cookie. */
export function bypassUrl( baseUrl: string, token: string ): string {
	const origin = String( baseUrl ?? '' ).trim().replace( /\/+$/, '' );
	if ( ! origin ) {
		throw new Error( 'gate-link: a site origin is required to build the preview URL.' );
	}
	return `${ origin }/?nvoos-gate=${ encodeURIComponent( token ) }`;
}
