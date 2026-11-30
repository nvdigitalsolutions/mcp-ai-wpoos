// SPDX-License-Identifier: MIT
/**
 * @fileoverview The managed tier's redirect stage.
 *
 * `/redirects.json` was authored and shipped, but nothing served it: Velocity
 * runs Node, not a static host. So every URL the map promised to preserve —
 * eca.directory's 105 legacy `/eca/<slug>/` routes among them — answered 404 on
 * the live site (2026-11-30). These tests pin the semantics that make the map
 * true again, and the one rule that keeps it safe: a live file wins.
 */

import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { createRedirects } from '../lib/gate-runtime.ts';

let dir = '';

/** A response stub that records what the stage would have sent. */
function fakeRes() {
	const headers: Record< string, string > = {};
	return {
		statusCode: 200,
		headers,
		body: '',
		setHeader( name: string, value: string ) {
			headers[ name.toLowerCase() ] = value;
		},
		end( body?: string ) {
			this.body = body ?? '';
		},
	};
}

async function writeClient( files: Record< string, string > ) {
	for ( const [ relative, contents ] of Object.entries( files ) ) {
		const file = path.join( dir, 'dist', 'client', relative );
		await mkdir( path.dirname( file ), { recursive: true } );
		await writeFile( file, contents, 'utf8' );
	}
}

async function run( url: string, method = 'GET' ) {
	const stage = createRedirects( dir );
	const res = fakeRes();
	const handled = await stage.handle( { method, url }, res );
	return { handled, res };
}

beforeEach( async () => {
	dir = await mkdtemp( path.join( tmpdir(), 'forge-redirects-' ) );
} );

afterEach( async () => {
	await rm( dir, { recursive: true, force: true } );
} );

describe( 'createRedirects — the map it serves', () => {
	it( 'serves a 301 with the declared target', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/eca/art-society/', to: '/activities/art-society/', status: 301 } ] ) } );
		const { handled, res } = await run( '/eca/art-society/' );
		expect( handled ).toBe( true );
		expect( res.statusCode ).toBe( 301 );
		expect( res.headers.location ).toBe( '/activities/art-society/' );
	} );

	it( 'matches the bare form of a legacy URL', async () => {
		// A WordPress inbound link may or may not carry the trailing slash; both
		// were one URL before the cutover.
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/eca/dance/', to: '/activities/dance/' } ] ) } );
		const { handled, res } = await run( '/eca/dance' );
		expect( handled ).toBe( true );
		expect( res.headers.location ).toBe( '/activities/dance/' );
	} );

	it( 'ignores the query string when matching', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/old/', to: '/new/' } ] ) } );
		const { handled } = await run( '/old/?utm_source=newsletter' );
		expect( handled ).toBe( true );
	} );

	it( 'defaults a missing status to 301', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/a/', to: '/b/' } ] ) } );
		expect( ( await run( '/a/' ) ).res.statusCode ).toBe( 301 );
	} );

	it( 'serves a 410 with no location', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/gone/', status: 410 } ] ) } );
		const { handled, res } = await run( '/gone/' );
		expect( handled ).toBe( true );
		expect( res.statusCode ).toBe( 410 );
		expect( res.headers.location ).toBeUndefined();
	} );

	it( 'reads a map at dist/redirects.json too', async () => {
		await mkdir( path.join( dir, 'dist' ), { recursive: true } );
		await writeFile( path.join( dir, 'dist', 'redirects.json' ), JSON.stringify( [ { from: '/x/', to: '/' } ] ), 'utf8' );
		expect( ( await run( '/x/' ) ).handled ).toBe( true );
	} );
} );

describe( 'createRedirects — the rules that keep it safe', () => {
	it( 'lets a LIVE file win over a row', async () => {
		// A mis-authored row must never shadow a page the build actually serves.
		await writeClient( {
			'redirects.json': JSON.stringify( [ { from: '/keep/', to: '/elsewhere/' } ] ),
			'keep/index.html': '<!doctype html><title>keep</title>',
		} );
		expect( ( await run( '/keep/' ) ).handled ).toBe( false );
	} );

	it( 'does nothing when there is no map', async () => {
		expect( ( await run( '/anything/' ) ).handled ).toBe( false );
	} );

	it( 'does nothing when the map is malformed', async () => {
		await writeClient( { 'redirects.json': '{ not json' } );
		expect( ( await run( '/anything/' ) ).handled ).toBe( false );
	} );

	it( 'never redirects a non-GET request', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/a/', to: '/b/' } ] ) } );
		expect( ( await run( '/a/', 'POST' ) ).handled ).toBe( false );
	} );

	it( 'skips a row that points at itself', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: '/a/', to: '/a/' } ] ) } );
		expect( ( await run( '/a/' ) ).handled ).toBe( false );
	} );

	it( 'ignores rows without a leading slash', async () => {
		await writeClient( { 'redirects.json': JSON.stringify( [ { from: 'relative/', to: '/b/' } ] ) } );
		expect( ( await run( '/relative/' ) ).handled ).toBe( false );
	} );
} );
