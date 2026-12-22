// SPDX-License-Identifier: MIT
/**
 * @fileoverview Negative gateway tests for the Shed site binding (Proposal 200).
 *
 * Proves the gateway's authorization and privacy boundaries for a key bound
 * (or not bound) to the `shed` site, using the real gateway app and the real
 * Shed shim over the fake MCP:
 *
 *   1. A missing or unknown bearer key is rejected with 401.
 *   2. A key bound to a different site cannot call a `shed_shed_*` tool.
 *   3. PUBLIC_SITE_SLUGS hides `shed` from the public /health surface.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { createShimServer } from '../src/shim.js';
import { createApp } from '../../mcp-gateway/src/index.js';
import { startTestServer } from '../../mcp-gateway/src/utils/test-server.js';
import { startOtherSite } from './fake-other-mcp.mjs';

const FAKE = join( dirname( fileURLToPath( import.meta.url ) ), 'fake-shed-mcp.mjs' );
const SHIM_TOKEN = 'shim-shared-secret-negative-test';
const KEY_SHED = 'gateway-key-shed-negative-test-1234';
const KEY_OTHER = 'gateway-key-other-negative-test-123';

/** Start the Shed shim over the fake MCP, return its /mcp URL + close. */
async function startShim() {
	process.env.SHED_CLIENT_BIN = `node:${ FAKE }`;
	const shim = createShimServer( { token: SHIM_TOKEN } );
	await new Promise( ( resolve ) => shim.listen( 0, '127.0.0.1', resolve ) );
	const { port } = shim.address();
	return {
		url: `http://127.0.0.1:${ port }/mcp`,
		close: () => new Promise( ( resolve ) => shim.close( resolve ) ),
	};
}

function gatewayConfig( shimUrl, otherUrl, { publicSlugs } = {} ) {
	return {
		keys: new Map( [
			[ KEY_SHED, [ 'shed' ] ],
			[ KEY_OTHER, [ 'other' ] ],
		] ),
		previousKeys: new Map(),
		sites: new Map( [
			[ 'shed', { slug: 'shed', url: shimUrl, token: SHIM_TOKEN } ],
			[ 'other', { slug: 'other', url: otherUrl, token: 'op_other.SECRET' } ],
		] ),
		publicSlugs,
		errors: [],
	};
}

/** POST JSON-RPC to the gateway with an optional bearer. */
async function post( baseUrl, body, key ) {
	const res = await fetch( `${ baseUrl }/mcp`, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			...( key ? { Authorization: `Bearer ${ key }` } : {} ),
		},
		body: JSON.stringify( body ),
	} );
	return { status: res.status, json: await res.json().catch( () => null ) };
}

test( 'missing bearer key is rejected with 401', async () => {
	const shim = await startShim();
	const other = await startOtherSite();
	const { baseUrl, close } = await startTestServer(
		createApp( { config: gatewayConfig( shim.url, other.url ) } )
	);
	try {
		const res = await post( baseUrl, { jsonrpc: '2.0', id: 1, method: 'tools/list', params: {} }, null );
		assert.equal( res.status, 401 );
		assert.equal( res.json.error, 'unauthorized' );
	} finally {
		await close();
		await shim.close();
		await other.close();
	}
} );

test( 'unknown bearer key is rejected with 401', async () => {
	const shim = await startShim();
	const other = await startOtherSite();
	const { baseUrl, close } = await startTestServer(
		createApp( { config: gatewayConfig( shim.url, other.url ) } )
	);
	try {
		const res = await post(
			baseUrl,
			{ jsonrpc: '2.0', id: 1, method: 'tools/list', params: {} },
			'not-a-configured-key-000000000'
		);
		assert.equal( res.status, 401 );
		assert.equal( res.json.error, 'unauthorized' );
	} finally {
		await close();
		await shim.close();
		await other.close();
	}
} );

test( 'a key bound to another site cannot call shed_shed_* tools', async () => {
	const shim = await startShim();
	const other = await startOtherSite();
	const { baseUrl, close } = await startTestServer(
		createApp( { config: gatewayConfig( shim.url, other.url ) } )
	);
	try {
		// KEY_OTHER is bound only to `other`; its tools/list must not include
		// any shed_* tool (the shed site is not bound to it).
		const list = await post(
			baseUrl,
			{ jsonrpc: '2.0', id: 1, method: 'tools/list', params: {} },
			KEY_OTHER
		);
		assert.equal( list.status, 200 );
		const names = ( list.json.result?.tools || [] ).map( ( t ) => t.name );
		assert.ok(
			! names.some( ( n ) => n.startsWith( 'shed_shed_' ) ),
			`key bound to "other" must not see shed tools: ${ names.join( ',' ) }`
		);

		// A key bound only to `other` calling a `shed_`-prefixed tool is now
		// rejected by the gateway with -32602 (Proposal 225 fix): the foreign
		// prefix is validated against the caller's bound sites. The shed site
		// must not be reached and its answer never leaks.
		const call = await post(
			baseUrl,
			{ jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'shed_shed_whoami', arguments: {} } },
			KEY_OTHER
		);
		assert.equal( call.json.error.code, -32602 );
		assert.match( call.json.error.message, /bound to site "shed"/ );
		const body = JSON.stringify( call.json );
		assert.ok(
			! body.includes( 'shedcloud.dev' ),
			`shed site must not have answered: ${ body }`
		);
	} finally {
		await close();
		await shim.close();
		await other.close();
	}
} );

test( 'PUBLIC_SITE_SLUGS hides shed from the public /health surface', async () => {
	const shim = await startShim();
	const other = await startOtherSite();
	const { baseUrl, close } = await startTestServer(
		createApp( { config: gatewayConfig( shim.url, other.url, { publicSlugs: new Set( [ 'other' ] ) } ) } )
	);
	try {
		const res = await fetch( `${ baseUrl }/health` );
		assert.equal( res.status, 200 );
		const body = await res.json();
		assert.ok( body.sites && ! ( 'shed' in body.sites ), 'shed must be hidden from public /health' );
		assert.ok( 'other' in body.sites, 'a public slug stays visible' );
	} finally {
		await close();
		await shim.close();
		await other.close();
	}
} );
