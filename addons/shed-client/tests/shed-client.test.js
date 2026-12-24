// SPDX-License-Identifier: MIT
/**
 * @fileoverview Tests for @nvdigitalsolutions/nvoos-shed-client.
 *
 * Uses tests/fake-shed-mcp.mjs (via SHED_CLIENT_BIN) so no real Shed CLI or
 * sign-in is required. Covers the tool policy mirror, the write gate, the
 * stdio transport round-trip, and the HTTP shim contract.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { SHED_TOOL_POLICY, SHED_TOOL_NAMES, isWriteTool, isDestructiveTool, diffTools } from '../src/shed-tools.js';
import { checkToolCall, forwardableArgs } from '../src/policy.js';
import { ShedStdioTransport } from '../src/stdio-transport.js';
import { createShimServer } from '../src/shim.js';
import { readFileSync } from 'node:fs';

const FAKE = join( dirname( fileURLToPath( import.meta.url ) ), 'fake-shed-mcp.mjs' );

/** Point the transport at the fake server. */
function useFake() {
	process.env.SHED_CLIENT_BIN = `node:${ FAKE }`;
}

test( 'policy mirror classifies read and write tools', () => {
	assert.equal( isWriteTool( 'shed_whoami' ), false );
	assert.equal( isWriteTool( 'shed_list' ), false );
	assert.equal( isWriteTool( 'shed_data' ), false );
	assert.equal( isWriteTool( 'shed_deploy' ), true );
	assert.equal( isWriteTool( 'shed_share' ), true );
	assert.equal( isWriteTool( 'shed_init' ), true );
	assert.equal( isDestructiveTool( 'shed_init' ), false );
	assert.equal( isDestructiveTool( 'shed_delete' ), true );
	assert.equal( isDestructiveTool( 'shed_remove_entries' ), true );
	assert.equal( isDestructiveTool( 'shed_deploy' ), false );
} );

test( 'write gate refuses unconfirmed writes and allows reads', () => {
	assert.deepEqual( checkToolCall( 'shed_whoami', {} ), { allowed: true } );
	const deploy = checkToolCall( 'shed_deploy', { folder: '/tmp/x' } );
	assert.equal( deploy.allowed, false );
	assert.match( deploy.reason, /confirmed/ );
	assert.deepEqual( checkToolCall( 'shed_deploy', { folder: '/tmp/x', confirmed: true } ), { allowed: true } );
} );

test( 'shed_delete requires confirm to equal the app name', () => {
	const bad = checkToolCall( 'shed_delete', { app: 'demo', confirmed: true } );
	assert.equal( bad.allowed, false );
	const ok = checkToolCall( 'shed_delete', { app: 'demo', confirm: 'demo', confirmed: true } );
	assert.deepEqual( ok, { allowed: true } );
} );

test( 'forwardableArgs strips the bridge-only confirmed flag', () => {
	assert.deepEqual( forwardableArgs( { folder: '/tmp/x', confirmed: true } ), { folder: '/tmp/x' } );
	assert.deepEqual( forwardableArgs( { app: 'demo' } ), { app: 'demo' } );
} );

test( 'diffTools detects drift against the live tool list', () => {
	const live = [ ...SHED_TOOL_NAMES, 'shed_new_thing' ];
	const { unknown, missing } = diffTools( live );
	assert.deepEqual( unknown, [ 'shed_new_thing' ] );
	assert.deepEqual( missing, [] );
} );

test( 'policy mirror matches the published shedcloud@0.10.0 tool surface (drift gate)', () => {
	const fixture = JSON.parse( readFileSync( new URL( './tools.fixture.json', import.meta.url ), 'utf8' ) );
	const live = fixture.tools;
	const { unknown, missing } = diffTools( live );
	// Any drift means SHED_VERSION and the mirror must be bumped together.
	assert.deepEqual( unknown, [], `Shed added tools not in the mirror: ${ unknown.join( ', ' ) }` );
	assert.deepEqual( missing, [], `Mirror lists tools Shed removed: ${ missing.join( ', ' ) }` );
} );

test( 'stdio transport initialize → tools/list → tools/call round-trips', async () => {
	useFake();
	const t = new ShedStdioTransport( { requestTimeoutMs: 5000 } );
	try {
		const init = await t.initialize();
		assert.equal( init.serverInfo.name, 'shed' );
		assert.equal( init.protocolVersion, '2025-06-18' );

		const tools = await t.listTools();
		assert.ok( tools.some( ( x ) => x.name === 'shed_deploy' ) );

		const who = await t.callTool( 'shed_whoami', {} );
		assert.equal( who.result.content[0].text.includes( 'shedcloud.dev' ), true );
	} finally {
		t.close();
	}
} );

test( 'stdio transport surfaces a JSON-RPC error without throwing', async () => {
	useFake();
	const t = new ShedStdioTransport( { requestTimeoutMs: 5000 } );
	try {
		const res = await t.callTool( 'shed_nope', {} );
		assert.equal( res.error.code, -32000 );
	} finally {
		t.close();
	}
} );

test( 'shim enforces the bearer token, forwards calls and blocks unconfirmed writes', async () => {
	useFake();
	const token = 'test-secret-token';
	const server = createShimServer( { token } );
	await new Promise( ( resolve ) => server.listen( 0, resolve ) );
	const { port } = server.address();
	const base = `http://127.0.0.1:${ port }/mcp`;

	const post = async ( body, auth = `Bearer ${ token }` ) => {
		const res = await fetch( base, {
			method: 'POST',
			headers: { 'content-type': 'application/json', ...( auth ? { authorization: auth } : {} ) },
			body: JSON.stringify( body ),
		} );
		return { status: res.status, json: await res.json().catch( () => null ) };
	};

	try {
		// Unauthorized is rejected.
		const unauth = await post( { jsonrpc: '2.0', id: 1, method: 'tools/list' }, '' );
		assert.equal( unauth.status, 401 );

		// Read tools are forwarded.
		const who = await post( { jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'shed_whoami', arguments: {} } } );
		assert.equal( who.status, 200 );
		assert.match( who.json.result.content[ 0 ].text, /shedcloud\.dev/ );

		// Unconfirmed write is refused by the gate before reaching Shed; MCP
		// convention: a tool-level refusal is a result with isError:true.
		const deploy = await post( { jsonrpc: '2.0', id: 3, method: 'tools/call', params: { name: 'shed_deploy', arguments: { folder: '/tmp/x' } } } );
		assert.equal( deploy.status, 200 );
		assert.equal( deploy.json.result.isError, true );
		assert.match( deploy.json.result.content[ 0 ].text, /confirmed/ );

		// Confirmed write is forwarded, and the confirmed flag is stripped.
		const ok = await post( { jsonrpc: '2.0', id: 4, method: 'tools/call', params: { name: 'shed_deploy', arguments: { folder: '/tmp/x', confirmed: true } } } );
		assert.equal( ok.status, 200 );
		assert.match( ok.json.result.content[ 0 ].text, /Deployed demo/ );
	} finally {
		await new Promise( ( resolve ) => server.close( resolve ) );
	}
} );
