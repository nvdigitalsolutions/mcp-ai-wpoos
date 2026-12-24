// SPDX-License-Identifier: MIT
/**
 * @fileoverview Gateway binding test: bind the Shed shim as a gateway site "shed".
 *
 * Starts:
 *   - the real shim (createShimServer) over the fake Shed MCP (SHED_CLIENT_BIN)
 *   - the real NV oOS gateway (addons/mcp-gateway createApp) with a config
 *     that binds the shim as site "shed"
 *
 * Proves the full path: gateway public key → site "shed" → shim → Shed MCP,
 * including the write gate (unconfirmed deploy is refused before Shed).
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { createShimServer } from '../src/shim.js';
import { createApp } from '../../mcp-gateway/src/index.js';
import { startTestServer } from '../../mcp-gateway/src/utils/test-server.js';

const FAKE = join( dirname( fileURLToPath( import.meta.url ) ), 'fake-shed-mcp.mjs' );
const SHIM_TOKEN = 'shim-shared-secret-for-test';
const GATEWAY_KEY = 'gateway-key-for-shed-test-123456';

/** POST a JSON-RPC body to the gateway's /mcp with the public key. */
async function gatewayPost( baseUrl, body ) {
	const res = await fetch( `${ baseUrl }/mcp`, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${ GATEWAY_KEY }` },
		body: JSON.stringify( body ),
	} );
	return { status: res.status, json: await res.json().catch( () => null ) };
}

test( 'gateway binds the Shed shim as site "shed" and forwards shed_whoami', async () => {
	process.env.SHED_CLIENT_BIN = `node:${ FAKE }`;

	const shim = createShimServer( { token: SHIM_TOKEN } );
	await new Promise( ( resolve ) => shim.listen( 0, '127.0.0.1', resolve ) );
	const { port: shimPort } = shim.address();
	const shimUrl = `http://127.0.0.1:${ shimPort }/mcp`;

	// Gateway config: one site, slug "shed", pointing at the shim.
	const config = {
		keys: new Map( [ [ GATEWAY_KEY, [ 'shed' ] ] ] ),
		previousKeys: new Map(),
		sites: new Map( [ [ 'shed', { slug: 'shed', url: shimUrl, token: SHIM_TOKEN } ] ] ),
		errors: [],
	};
	const { baseUrl, close } = await startTestServer( createApp( { config } ) );

	try {
		// tools/list through the gateway → shed_shed_whoami is exposed.
		const list = await gatewayPost( baseUrl, { jsonrpc: '2.0', id: 1, method: 'tools/list', params: {} } );
		assert.equal( list.status, 200 );
		const names = list.json.result.tools.map( ( t ) => t.name );
		assert.ok( names.includes( 'shed_shed_whoami' ), `expected shed_shed_whoami in ${ names.join( ',' ) }` );

		// tools/call shed_whoami through the gateway → forwarded to the shim.
		const who = await gatewayPost( baseUrl, {
			jsonrpc: '2.0',
			id: 2,
			method: 'tools/call',
			params: { name: 'shed_shed_whoami', arguments: {} },
		} );
		assert.equal( who.status, 200 );
		const text = who.json.result?.content?.[ 0 ]?.text || JSON.stringify( who.json );
		assert.match( text, /shedcloud\.dev/ );

		// Write gate holds through the gateway: unconfirmed deploy is refused.
		const deploy = await gatewayPost( baseUrl, {
			jsonrpc: '2.0',
			id: 3,
			method: 'tools/call',
			params: { name: 'shed_shed_deploy', arguments: { folder: '/tmp/x' } },
		} );
		const deployText = deploy.json?.result?.content?.[ 0 ]?.text || JSON.stringify( deploy.json );
		assert.match( deployText, /confirmed|write tool|confirm/i );
	} finally {
		await close();
		await new Promise( ( resolve ) => shim.close( resolve ) );
	}
} );
