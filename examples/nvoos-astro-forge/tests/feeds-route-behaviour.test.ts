// SPDX-License-Identifier: MIT
/**
 * @fileoverview The emitted feed route, EXECUTED.
 *
 * feeds-runtime.test.ts pins the emitted TEXT; this runs the route's logic
 * against a real fixture upstream, because the failure modes that matter are
 * runtime: the projection must drop unlisted keys, a slow upstream must not
 * hang the worker, and a failed upstream must serve the last good copy — never
 * a 500.
 *
 * The child process is the point: the route module imports `astro`'s type
 * only (erased), so Node strips the types the same way it does inside a
 * generated project.
 */

import { spawn } from 'node:child_process';
import { mkdtemp, writeFile } from 'node:fs/promises';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { renderFeedRouteTs } from '../lib/feeds-runtime.ts';
import { resolveFeed } from '../lib/feeds.ts';

const servers: http.Server[] = [];
const dirs: string[] = [];

afterEach( async () => {
	for ( const server of servers.splice( 0 ) ) {
		await new Promise< void >( ( resolve ) => server.close( () => resolve() ) );
	}
	for ( const dir of dirs.splice( 0 ) ) {
		await ( await import('node:fs/promises') ).rm( dir, { recursive: true, force: true } ).catch( () => undefined );
	}
} );

/** A fixture upstream that answers one JSON body (or hangs / fails on cue). */
function upstream( options: { body?: unknown; delayMs?: number; status?: number } ): Promise< string > {
	return new Promise( ( resolve ) => {
		const server = http.createServer( ( _req, res ) => {
			const send = () => {
				res.writeHead( options.status ?? 200, { 'content-type': 'application/json' } );
				res.end( JSON.stringify( options.body ?? {} ) );
			};
			if ( options.delayMs ) {
				setTimeout( send, options.delayMs );
			} else {
				send();
			}
		} );
		servers.push( server );
		server.listen( 0, '127.0.0.1', () => {
			const address = server.address() as { port: number };
			resolve( `http://127.0.0.1:${ address.port }/feed` );
		} );
	} );
}

/** Run the emitted route's GET in a child process, return its response. */
async function callFeed( url: string, feed: ReturnType< typeof resolveFeed > ): Promise< { status: number; headers: Record< string, string >; body: string } > {
	const dir = await mkdtemp( path.join( os.tmpdir(), 'forge-feed-' ) );
	dirs.push( dir );
	await writeFile( path.join( dir, 'route.ts' ), renderFeedRouteTs( feed ), 'utf8' );
	await writeFile(
		path.join( dir, 'driver.mjs' ),
		[
			"import { GET } from './route.ts';",
			"const response = await GET({ request: new Request('https://public.example.com/api/feed/x') });",
			'process.stdout.write(JSON.stringify({ status: response.status, headers: Object.fromEntries(response.headers), body: await response.text() }));',
		].join( '\n' ),
		'utf8'
	);
	return new Promise( ( resolve, reject ) => {
		const child = spawn( process.execPath, ['driver.mjs'], { cwd: dir, env: { ...process.env } } );
		let out = '';
		let err = '';
		child.stdout.on( 'data', ( chunk ) => ( out += chunk ) );
		child.stderr.on( 'data', ( chunk ) => ( err += chunk ) );
		child.on( 'error', reject );
		child.on( 'close', () => {
			try {
				resolve( JSON.parse( out ) );
			} catch {
				reject( new Error( `child failed: ${ err || out }` ) );
			}
		} );
	} );
}

describe( 'feeds — emitted route behaviour (Phase 2)', () => {
	it( 'projects the allowlist and drops unlisted keys', async () => {
		const url = await upstream( {
			body: {
				items: [
					{ id: 'a', title: 'A', category: 'cannabis', secret: 'drop-me' },
					{ id: 'b', title: 'B', category: 'crypto' },
				],
			},
		} );
		const feed = { name: 'wire', url, ttl: 300, maxItems: 120, shape: 'envelope' as const, render: 'island' as const, fields: [ 'id', 'title', 'category' ], topics: [ 'cannabis' ] };
		const res = await callFeed( url, feed );
		expect( res.status ).toBe( 200 );
		const body = JSON.parse( res.body ) as { items: Array< Record< string, unknown > > };
		expect( body.items ).toHaveLength( 1 );
		expect( body.items[ 0 ] ).toEqual( { id: 'a', title: 'A', category: 'cannabis' } );
	} );

	it( 'carries the RFC 5861 Cache-Control directives', async () => {
		const url = await upstream( { body: { items: [] } } );
		const feed = { name: 'wire', url, ttl: 300, maxItems: 120, shape: 'envelope' as const, render: 'island' as const };
		const res = await callFeed( url, feed );
		const header = res.headers[ 'cache-control' ] ?? '';
		expect( header ).toContain( 'max-age=300' );
		expect( header ).toContain( 'stale-while-revalidate=' );
		expect( header ).toContain( 'stale-if-error=86400' );
	} );

	it( 'fail-soft: a dead upstream answers 502 with no copy, never 500', async () => {
		const feed = { name: 'wire', url: 'http://127.0.0.1:1/feed', ttl: 300, maxItems: 120, shape: 'envelope' as const, render: 'island' as const };
		const res = await callFeed( 'http://127.0.0.1:1/feed', feed );
		expect( res.status ).toBe( 502 );
		expect( JSON.parse( res.body ) ).toEqual( { error: 'feed unavailable', items: [], stale: true } );
	} );

	it( 'a slow upstream hits the timeout and answers 502 (no hang)', async () => {
		const url = await upstream( { body: { items: [] }, delayMs: 8000 } );
		const feed = { name: 'wire', url, ttl: 300, maxItems: 120, shape: 'envelope' as const, render: 'island' as const };
		const start = Date.now();
		const res = await callFeed( url, feed );
		expect( res.status ).toBe( 502 );
		expect( Date.now() - start ).toBeLessThan( 7000 );
	}, 15000 );
} );
