// SPDX-License-Identifier: MIT
/**
 * @fileoverview `forge gate-install` + `forge gate-link`: artifact emission, adapter switch, drift hash and preview token.
 *
 * Runs against temp project fixtures; no live CMS or network is required.
 */

import { createHash, createHmac } from 'node:crypto';
import { spawn } from 'node:child_process';
import { mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { afterEach, describe, expect, it } from 'vitest';

import { applyPublicationGate, bypassUrl, mintBypassToken } from '../lib/gate-install.ts';
import { renderFrontController, renderGateRedirects, renderGateRuntime, renderGateStatic } from '../lib/gate-runtime.ts';

const FORGE_ROOT = fileURLToPath( new URL( '..', import.meta.url ) );
const CLI = path.join( FORGE_ROOT, 'scripts', 'forge.mjs' );

const tempDirs: string[] = [];

async function makeProject( astroOverrides: { adapter?: string; output?: string } = {} ): Promise< string > {
	const dir = await mkdtemp( path.join( tmpdir(), 'forge-gate-install-' ) );
	tempDirs.push( dir );
	await writeFile(
		path.join( dir, 'package.json' ),
		JSON.stringify( { name: 'fixture', type: 'module' }, null, 2 ) + '\n',
		'utf8'
	);
	const adapter = astroOverrides.adapter ?? "adapter: node({ mode: 'standalone' }),";
	const output = astroOverrides.output ?? "output: 'server',";
	await writeFile(
		path.join( dir, 'astro.config.mjs' ),
		`import { defineConfig } from 'astro/config';\nimport node from '@astrojs/node';\n\nexport default defineConfig({\n\t${ output }\n\t${ adapter }\n});\n`,
		'utf8'
	);
	await writeFile(
		path.join( dir, 'nvoos.generated.json' ),
		JSON.stringify(
			{
				scaffoldedAt: '2026-12-01T00:00:00.000Z',
				files: { 'gate.generated.json': 'stale', 'src/styles/global.css': 'keep-me' },
			},
			null,
			2
		) + '\n',
		'utf8'
	);
	await mkdir( path.join( dir, 'scripts' ), { recursive: true } );
	await writeFile( path.join( dir, 'scripts', 'sync-deploy-tree.mjs' ), '// old syncer without gate wiring\n', 'utf8' );
	await writeFile( path.join( dir, 'scripts', 'verify-deploy-tree.mjs' ), '// old verifier without gate wiring\n', 'utf8' );
	return dir;
}

function runCli(
	args: string[],
	env: Record< string, string > = {}
): Promise< { status: number | null; stdout: string; stderr: string } > {
	return new Promise( ( resolve ) => {
		const child = spawn( process.execPath, [ CLI, ...args ], {
			cwd: FORGE_ROOT,
			env: { ...process.env, NVOOS_FORGE_ALLOW_LOOPBACK: '1', ...env },
		} );
		let stdout = '';
		let stderr = '';
		child.stdout.on( 'data', ( chunk ) => {
			stdout += chunk;
		} );
		child.stderr.on( 'data', ( chunk ) => {
			stderr += chunk;
		} );
		const timer = setTimeout( () => child.kill(), 60_000 );
		child.on( 'close', ( status ) => {
			clearTimeout( timer );
			resolve( { status, stdout, stderr } );
		} );
	} );
}

afterEach( async () => {
	while ( tempDirs.length > 0 ) {
		const dir = tempDirs.pop();
		if ( dir ) {
			await rm( dir, { recursive: true, force: true } );
		}
	}
} );

describe( 'applyPublicationGate', () => {
	it( 'emits the front controller, gate modules, middleware adapter and a closed boot manifest', async () => {
		const dir = await makeProject();
		const now = new Date( '2026-12-14T00:00:00.000Z' );
		const result = await applyPublicationGate( { targetDir: dir, mode: 'coming_soon', now } );

		expect( result.adapter ).toBe( 'patched' );
		expect( result.manifest.mode ).toBe( 'coming_soon' );
		expect( result.manifest.source ).toBe( 'override' );
		expect( result.manifest.page ).toBe( 'coming-soon' );
		expect( result.manifest.honored ).toBe( true );
		expect( result.manifest.managed.enabled ).toBe( false );
		expect( result.manifest.bypass.ttlSeconds ).toBe( 43200 );
		expect( result.manifest.session.cookieName ).toBe( 'nvoos_forge_session' );

		const astro = await readFile( path.join( dir, 'astro.config.mjs' ), 'utf8' );
		expect( astro ).toContain( "adapter: node({ mode: 'middleware' })" );
		expect( astro ).not.toContain( 'standalone' );

		expect( await readFile( path.join( dir, 'server.js' ), 'utf8' ) ).toBe( renderFrontController() );
		expect( await readFile( path.join( dir, 'forge-gate', 'runtime.mjs' ), 'utf8' ) ).toBe( renderGateRuntime() );
		expect( await readFile( path.join( dir, 'forge-gate', 'static.mjs' ), 'utf8' ) ).toBe( renderGateStatic() );
		expect( await readFile( path.join( dir, 'forge-gate', 'redirects.mjs' ), 'utf8' ) ).toBe(
			renderGateRedirects()
		);

		const manifestText = await readFile( path.join( dir, 'gate.generated.json' ), 'utf8' );
		const manifest = JSON.parse( manifestText );
		expect( manifest.mode ).toBe( 'coming_soon' );
		expect( manifest.managed.enabled ).toBe( false );

		const drift = JSON.parse( await readFile( path.join( dir, 'nvoos.generated.json' ), 'utf8' ) );
		expect( drift.files[ 'gate.generated.json' ] ).toBe(
			createHash( 'sha256' ).update( manifestText ).digest( 'hex' )
		);
		expect( drift.files[ 'src/styles/global.css' ] ).toBe( 'keep-me' );
		expect( result.driftUpdated ).toBe( true );

		expect( result.scripts ).toEqual( [ 'scripts/sync-deploy-tree.mjs', 'scripts/verify-deploy-tree.mjs' ] );
		expect( await readFile( path.join( dir, 'scripts', 'sync-deploy-tree.mjs' ), 'utf8' ) ).toContain(
			'forge-gate'
		);
		expect( await readFile( path.join( dir, 'scripts', 'verify-deploy-tree.mjs' ), 'utf8' ) ).toContain(
			'forge-gate'
		);
	} );

	it( 'is idempotent: already-middleware and gate-aware scripts are left alone', async () => {
		const dir = await makeProject();
		await applyPublicationGate( { targetDir: dir, mode: 'coming_soon' } );
		const second = await applyPublicationGate( { targetDir: dir, mode: 'maintenance' } );
		expect( second.adapter ).toBe( 'already-middleware' );
		expect( second.scripts ).toEqual( [] );
		expect( second.manifest.mode ).toBe( 'maintenance' );
		// maintenance carries Retry-After.
		expect( second.manifest.retryAfter ).toBe( 600 );
	} );

	it( 'keeps managed polling when poll is true, and enforces the ttl bounds', async () => {
		const dir = await makeProject();
		const polled = await applyPublicationGate( {
			targetDir: dir,
			mode: 'coming_soon',
			poll: true,
			ttlSeconds: 3600,
		} );
		expect( polled.manifest.managed.enabled ).toBe( true );
		expect( polled.manifest.bypass.ttlSeconds ).toBe( 3600 );
		await expect(
			applyPublicationGate( { targetDir: dir, mode: 'coming_soon', ttlSeconds: 10 } )
		).rejects.toThrow( /ttlSeconds/ );
		await expect(
			applyPublicationGate( { targetDir: dir, mode: 'coming_soon', ttlSeconds: 90000 } )
		).rejects.toThrow( /ttlSeconds/ );
	} );

	it( 'records a declined mode as off when honor refuses maintenance', async () => {
		const dir = await makeProject();
		const result = await applyPublicationGate( {
			targetDir: dir,
			mode: 'maintenance',
			honor: 'coming_soon-only',
		} );
		expect( result.manifest.mode ).toBe( 'off' );
		expect( result.manifest.honored ).toBe( false );
		expect( result.manifest.page ).toBeNull();
	} );

	it( 'writes mode off with no gate page', async () => {
		const dir = await makeProject();
		const result = await applyPublicationGate( { targetDir: dir, mode: 'off' } );
		expect( result.manifest.mode ).toBe( 'off' );
		expect( result.manifest.page ).toBeNull();
		expect( result.manifest.source ).toBe( 'override' );
	} );

	it( 'refuses targets without the node adapter or output server', async () => {
		const noAdapter = await makeProject( { adapter: 'adapter: somethingElse(),' } );
		await expect( applyPublicationGate( { targetDir: noAdapter, mode: 'coming_soon' } ) ).rejects.toThrow(
			/adapter/
		);
		const noServer = await makeProject( { output: "output: 'static'," } );
		await expect( applyPublicationGate( { targetDir: noServer, mode: 'coming_soon' } ) ).rejects.toThrow(
			/output/
		);
		const empty = await mkdtemp( path.join( tmpdir(), 'forge-gate-empty-' ) );
		tempDirs.push( empty );
		await expect( applyPublicationGate( { targetDir: empty, mode: 'coming_soon' } ) ).rejects.toThrow(
			/is not a forge project/
		);
	} );
} );

describe( 'mintBypassToken / bypassUrl', () => {
	it( 'follows the runtime bypass.v1 HMAC recipe', () => {
		const now = new Date( '2026-12-14T00:00:00.000Z' );
		const minted = mintBypassToken( { secret: 'test-secret', ttlSeconds: 600, now } );
		const exp = Math.floor( now.getTime() / 1000 ) + 600;
		const sig = createHmac( 'sha256', 'test-secret' ).update( `bypass.v1.${ exp }` ).digest( 'hex' );
		expect( minted.token ).toBe( `${ exp }.${ sig }` );
		expect( minted.exp ).toBe( exp );
		expect( minted.expiresAt ).toBe( new Date( exp * 1000 ).toISOString() );
	} );

	it( 'rejects a missing secret and out-of-range ttl', () => {
		expect( () => mintBypassToken( { secret: '  ' } ) ).toThrow( /secret/ );
		expect( () => mintBypassToken( { secret: 'x', ttlSeconds: 30 } ) ).toThrow( /ttlSeconds/ );
	} );

	it( 'builds the exchange URL without a trailing slash', () => {
		expect( bypassUrl( 'https://example.test/', 'a.b' ) ).toBe( 'https://example.test/?nvoos-gate=a.b' );
		expect( () => bypassUrl( '', 'a.b' ) ).toThrow( /origin/ );
	} );
} );

describe( 'forge gate-install / gate-link CLI', () => {
	it( 'applies the gate and mints a preview link without echoing the secret', async () => {
		const dir = await makeProject();
		await writeFile( path.join( dir, '.forge-gate-secret' ), 'file-secret\n', 'utf8' );
		const install = await runCli( [ 'gate-install', '--target', dir, '--mode', 'coming_soon' ] );
		expect( install.status ).toBe( 0 );
		expect( install.stdout ).toContain( 'Publication gate applied' );
		expect( install.stdout ).toContain( 'managed polling: off' );
		expect( install.stdout ).toContain( 'switched standalone' );

		const manifest = JSON.parse( await readFile( path.join( dir, 'gate.generated.json' ), 'utf8' ) );
		expect( manifest.mode ).toBe( 'coming_soon' );

		const link = await runCli(
			[ 'gate-link', '--target', dir, '--site', 'https://preview.example.test/', '--json' ],
			{ NVOOS_FORGE_GATE_SECRET: '' }
		);
		expect( link.status ).toBe( 0 );
		const payload = JSON.parse( link.stdout ) as {
			token: string;
			url: string;
			expiresAt: string;
			secretSource: string;
		};
		expect( payload.url ).toBe(
			`https://preview.example.test/?nvoos-gate=${ encodeURIComponent( payload.token ) }`
		);
		expect( payload.token ).toMatch( /^\d+\.[0-9a-f]{64}$/ );
		expect( payload.secretSource ).toContain( '.forge-gate-secret' );
		expect( link.stdout ).not.toContain( 'file-secret' );
	} );

	it( 'rejects an invalid --mode', async () => {
		const dir = await makeProject();
		const run = await runCli( [ 'gate-install', '--target', dir, '--mode', 'nonsense' ] );
		expect( run.status ).toBe( 2 );
		expect( run.stderr ).toContain( '--mode must be off | coming_soon | maintenance' );
	} );
} );
