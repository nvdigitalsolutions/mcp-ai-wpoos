// SPDX-License-Identifier: MIT
/**
 * @fileoverview The emitted media endpoint route, EXECUTED.
 *
 * media-endpoints.test.ts pins the emitted TEXT; this runs the route's logic
 * against local fixture upstreams, because the failure modes that matter are
 * runtime: the allowlist must 400 an off-list source, a transform that answers
 * a holding page (text/html) must not be served as an image, and a transform
 * that is down (404/5xx) must fall back to the ORIGINAL photo — never a 404.
 *
 * The child process is the point: the route module imports `astro`'s type only
 * (erased), so Node strips the types the same way it does inside a generated
 * project.
 */

import { spawn } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { renderMediaEndpointTs } from '../lib/media-endpoints.ts';
import type { ResolvedMediaEndpoint } from '../lib/media-endpoints.ts';

/** One transparent 1x1 PNG — the fixture "photo". */
const PIXEL_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

const servers: http.Server[] = [];
const dirs: string[] = [];

afterEach( async () => {
	for ( const server of servers.splice( 0 ) ) {
		await new Promise< void >( ( resolve ) => server.close( () => resolve() ) );
	}
	for ( const dir of dirs.splice( 0 ) ) {
		await rm( dir, { recursive: true, force: true } ).catch( () => undefined );
	}
} );

type Handler = ( url: URL, res: http.ServerResponse ) => void;

/** A loopback fixture upstream; resolves to its origin. */
function upstream( handler: Handler ): Promise< string > {
	return new Promise( ( resolve ) => {
		const server = http.createServer( ( req, res ) => handler( new URL( req.url ?? '/', 'http://127.0.0.1' ), res ) );
		servers.push( server );
		server.listen( 0, '127.0.0.1', () => {
			const { port } = server.address() as { port: number };
			resolve( `http://127.0.0.1:${ port }` );
		} );
	} );
}

const png = ( _url: URL, res: http.ServerResponse ): void => {
	res.writeHead( 200, { 'content-type': 'image/png', 'content-length': String( PIXEL_PNG.length ) } );
	res.end( PIXEL_PNG );
};

interface RouteResponse {
	status: number;
	type: string;
	headers: Record< string, string >;
	b64: string;
}

/** Run the emitted route's GET in a child process, return its response. */
async function callRoute( endpoint: ResolvedMediaEndpoint, source: string ): Promise< RouteResponse > {
	const dir = await mkdtemp( path.join( os.tmpdir(), 'forge-media-endpoint-' ) );
	dirs.push( dir );
	await writeFile( path.join( dir, 'route.ts' ), renderMediaEndpointTs( endpoint ), 'utf8' );
	await writeFile(
		path.join( dir, 'driver.mjs' ),
		[
			"import { GET } from './route.ts';",
			"const url = 'https://public.example.com' + process.env.PROBE_PATH + '?src=' + encodeURIComponent( process.env.PROBE_SRC );",
			'const response = await GET({ request: new Request(url) });',
			'const buf = Buffer.from( await response.arrayBuffer() );',
			'process.stdout.write( JSON.stringify({ status: response.status, type: response.headers.get("content-type") ?? "", headers: Object.fromEntries( response.headers ), b64: buf.toString("base64") } ) );',
		].join( '\n' ),
		'utf8'
	);
	return new Promise( ( resolve, reject ) => {
		const child = spawn( process.execPath, [ 'driver.mjs' ], {
			cwd: dir,
			env: { ...process.env, PROBE_PATH: endpoint.path, PROBE_SRC: source },
		} );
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

const endpointFor = ( upstreamOrigin: string, over: Partial< ResolvedMediaEndpoint > = {} ): ResolvedMediaEndpoint => ( {
	path: '/api/v1/cutout',
	upstream: `${ upstreamOrigin }/cutout`,
	param: 'src',
	hosts: [ '127.0.0.1' ],
	ttl: 604800,
	fallback: true,
	...over,
} );

describe( 'media endpoint — emitted route behaviour (Proposal 229 §8.45)', () => {
	it( 'forwards src to the transform and serves the transformed image', async () => {
		const photo = await upstream( png );
		const transform = await upstream( ( url, res ) => {
			expect( url.searchParams.get( 'src' ) ).toBe( `${ photo }/wp-content/uploads/tee.jpg` );
			png( url, res );
		} );
		const res = await callRoute( endpointFor( transform ), `${ photo }/wp-content/uploads/tee.jpg` );
		expect( res.status ).toBe( 200 );
		expect( res.type ).toBe( 'image/png' );
		expect( res.headers[ 'x-media-endpoint' ] ).toBe( 'transform' );
		expect( res.headers[ 'cache-control' ] ).toContain( 'max-age=604800' );
		expect( res.headers[ 'cache-control' ] ).toContain( 'stale-while-revalidate=86400' );
		expect( res.b64 ).toBe( PIXEL_PNG.toString( 'base64' ) );
	} );

	it( 'refuses a source that is not on the allowlist (no open proxy)', async () => {
		const transform = await upstream( png );
		const endpoint = endpointFor( transform );
		expect( ( await callRoute( endpoint, 'https://evil.example.com/photo.jpg' ) ).status ).toBe( 400 );
		expect( ( await callRoute( endpoint, 'http://cdn.shopify.com/photo.jpg' ) ).status ).toBe( 400 );
		expect( ( await callRoute( endpoint, 'file:///etc/passwd' ) ).status ).toBe( 400 );
		expect( ( await callRoute( endpoint, '' ) ).status ).toBe( 400 );
	} );

	it( 'falls back to the original photo when the transform answers a 404', async () => {
		const photo = await upstream( png );
		const transform = await upstream( ( _url, res ) => {
			res.writeHead( 404, { 'content-type': 'application/json' } );
			res.end( '{}' );
		} );
		const res = await callRoute( endpointFor( transform ), `${ photo }/wp-content/uploads/tee.jpg` );
		expect( res.status ).toBe( 200 );
		expect( res.type ).toBe( 'image/png' );
		expect( res.headers[ 'x-media-endpoint' ] ).toBe( 'fallback' );
		expect( res.headers[ 'cache-control' ] ).toBe( 'public, max-age=600' );
		expect( res.b64 ).toBe( PIXEL_PNG.toString( 'base64' ) );
	} );

	it( 'rejects a holding page (200 text/html) and falls back to the photo', async () => {
		const photo = await upstream( png );
		const transform = await upstream( ( _url, res ) => {
			res.writeHead( 200, { 'content-type': 'text/html; charset=utf-8' } );
			res.end( '<!doctype html><html><body>Coming soon</body></html>' );
		} );
		const res = await callRoute( endpointFor( transform ), `${ photo }/wp-content/uploads/tee.jpg` );
		expect( res.status ).toBe( 200 );
		expect( res.type ).toBe( 'image/png' );
		expect( res.headers[ 'x-media-endpoint' ] ).toBe( 'fallback' );
	} );

	it( 'answers 502 when both the transform and the fallback fail', async () => {
		const photo = await upstream( ( _url, res ) => {
			res.writeHead( 404, { 'content-type': 'text/plain' } );
			res.end( 'gone' );
		} );
		const transform = await upstream( ( _url, res ) => {
			res.writeHead( 500, { 'content-type': 'text/plain' } );
			res.end( 'boom' );
		} );
		const res = await callRoute( endpointFor( transform ), `${ photo }/wp-content/uploads/tee.jpg` );
		expect( res.status ).toBe( 502 );
		expect( res.headers[ 'cache-control' ] ).toBe( 'no-store' );
	} );

	it( 'honours fallback:false (the transform failure is the answer)', async () => {
		const photo = await upstream( png );
		const transform = await upstream( ( _url, res ) => {
			res.writeHead( 500, { 'content-type': 'text/plain' } );
			res.end( 'boom' );
		} );
		const res = await callRoute( endpointFor( transform, { fallback: false } ), `${ photo }/wp-content/uploads/tee.jpg` );
		expect( res.status ).toBe( 502 );
	} );
} );
