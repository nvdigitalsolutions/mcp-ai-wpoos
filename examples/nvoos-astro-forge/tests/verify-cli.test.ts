// SPDX-License-Identifier: MIT
/**
 * @fileoverview `forge verify --minimal` on a design-less profile: the CI
 * blocking step must run the browser-free gates instead of failing the run.
 *
 * A design-less profile is a legitimate shape — the Places preset forges a new
 * site, not a rebuild of a measured source. Before this regression test the
 * command exited 2 before any gate ran, which aborted every site after the
 * first design-less profile in the fleet workflow.
 */

import { spawnSync } from 'node:child_process';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { afterEach, describe, expect, it } from 'vitest';

const FORGE_ROOT = fileURLToPath( new URL( '..', import.meta.url ) );
const CLI = join( FORGE_ROOT, 'scripts', 'forge.mjs' );

const dirs: string[] = [];

async function fixture(): Promise< { profile: string; target: string } > {
	const dir = await mkdtemp( join( tmpdir(), 'forge-verify-cli-' ) );
	dirs.push( dir );
	const target = join( dir, 'project' );
	await mkdir( join( target, 'dist' ), { recursive: true } );
	await writeFile(
		join( target, 'dist', 'index.html' ),
		'<!doctype html><html lang="en"><head><title>Places</title><meta name="description" content="A directory of places."><link rel="canonical" href="https://example.com/"></head><body><h1>Places</h1></body></html>',
		'utf8',
	);
	const profile = join( dir, 'places.json' );
	await writeFile(
		profile,
		JSON.stringify(
			{
				name: 'Places fixture',
				url: 'https://example.com',
				collections: [ { slug: 'places', restBase: 'wp/v2/mcp_ai_place', fields: [] } ],
			},
			null,
			'\t',
		),
		'utf8',
	);
	return { profile, target };
}

afterEach( async () => {
	await Promise.all( dirs.splice( 0 ).map( ( dir ) => rm( dir, { recursive: true, force: true } ) ) );
} );

describe( 'forge verify --minimal on a design-less profile', () => {
	it( 'runs SEO and tracking instead of failing on the missing design block', async () => {
		const { profile, target } = await fixture();
		const result = spawnSync(
			process.execPath,
			[ CLI, 'verify', profile, '--target', target, '--minimal' ],
			{ cwd: FORGE_ROOT, encoding: 'utf8' },
		);
		const output = `${ result.stdout }\n${ result.stderr }`;

		// The old failure mode exited 2 before any gate ran.
		expect( [ 0, 1 ] ).toContain( result.status );
		expect( output ).not.toContain( 'The profile has no design block — run' );
		expect( output ).toContain( 'running the browser-free SEO and tracking gates only' );
		expect( output ).toContain( 'Parity scorecard' );
		expect( output ).toContain( 'SEO head' );
	} );
} );
