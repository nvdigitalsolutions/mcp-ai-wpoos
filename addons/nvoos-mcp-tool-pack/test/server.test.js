// SPDX-License-Identifier: MIT
/**
 * @fileoverview Transport behaviour over a real socket.
 *
 * The gates are tested in the order they run, because the order is the security
 * property: an unauthenticated caller must not be able to reach the body reader,
 * and a browser origin that is not allow-listed must not be able to reach auth.
 * A unit test of `isAuthorized` would pass while the handler called it too late.
 */

import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';

import { loadConfig } from '../src/config.js';
import {
	META_CAPABILITIES_KEY,
	META_VERSION_KEY,
	PROTOCOL_VERSION,
} from '../src/rpc.js';
import { createServer } from '../src/server.js';

const TOKEN = 'test-token';
const ALLOWED_ORIGIN = 'http://allowed.test';

/** @type {import('node:http').Server} */
let server;

/** Base URL of the bound test server. */
let base;

before( async () => {
	const config = loadConfig( {
		MCP_TOOLPACK_TOKEN: TOKEN,
		MCP_TOOLPACK_ALLOWED_ORIGINS: ALLOWED_ORIGIN,
		MCP_TOOLPACK_MAX_BODY_BYTES: '600',
		HOST: '127.0.0.1',
	} );

	server = createServer( config );

	await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
	base = `http://127.0.0.1:${ server.address().port }`;
} );

after( async () => {
	await new Promise( ( resolve, reject ) =>
		server.close( ( error ) => ( error ? reject( error ) : resolve() ) )
	);
} );

/**
 * Build a modern request body.
 *
 * @param {string} method    Method.
 * @param {object} [params]  Params.
 * @return {object} Request body.
 */
function modernBody( method, params = {} ) {
	return {
		jsonrpc: '2.0',
		id: 1,
		method,
		params: {
			_meta: {
				[ META_VERSION_KEY ]: PROTOCOL_VERSION,
				[ META_CAPABILITIES_KEY ]: {},
			},
			...params,
		},
	};
}

/**
 * Modern request headers, minus the token.
 *
 * @param {string} method Method.
 * @param {string} [name] `Mcp-Name`.
 * @return {object} Headers.
 */
function modernHeaders( method, name ) {
	const headers = {
		'content-type': 'application/json',
		'mcp-protocol-version': PROTOCOL_VERSION,
		'mcp-method': method,
	};

	if ( undefined !== name ) {
		headers[ 'mcp-name' ] = name;
	}

	return headers;
}

/**
 * POST to the MCP endpoint.
 *
 * @param {object|string} body    Body, serialised unless already a string.
 * @param {object}        headers Extra headers.
 * @return {Promise<Response>} Response.
 */
function post( body, headers = {} ) {
	return fetch( `${ base }/mcp`, {
		method: 'POST',
		headers: { 'x-mcp-token': TOKEN, ...headers },
		body: 'string' === typeof body ? body : JSON.stringify( body ),
	} );
}

test( 'GET /healthz answers without a token and discloses only liveness', async () => {
	const res = await fetch( `${ base }/healthz` );

	assert.equal( res.status, 200 );
	assert.deepEqual( await res.json(), { status: 'ok' } );
} );

test( 'a write method on /healthz is refused', async () => {
	const res = await fetch( `${ base }/healthz`, { method: 'POST' } );

	assert.equal( res.status, 405 );
} );

test( 'an unknown path is 404', async () => {
	const res = await fetch( `${ base }/elsewhere` );

	assert.equal( res.status, 404 );
} );

test( 'GET on the MCP endpoint is 405 — this revision has no GET stream', async () => {
	const res = await fetch( `${ base }/mcp`, { headers: { 'x-mcp-token': TOKEN } } );

	assert.equal( res.status, 405 );
} );

test( 'DELETE on the MCP endpoint is 405 — there is no session to terminate', async () => {
	const res = await fetch( `${ base }/mcp`, {
		method: 'DELETE',
		headers: { 'x-mcp-token': TOKEN },
	} );

	assert.equal( res.status, 405 );
} );

test( 'a request with no token is 401', async () => {
	const res = await fetch( `${ base }/mcp`, {
		method: 'POST',
		headers: modernHeaders( 'server/discover' ),
		body: JSON.stringify( modernBody( 'server/discover' ) ),
	} );

	assert.equal( res.status, 401 );
	assert.match( res.headers.get( 'www-authenticate' ), /Bearer/ );
	assert.deepEqual( await res.json(), { error: 'unauthorized' } );
} );

test( 'a request with the wrong token is 401', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		'x-mcp-token': 'not-the-token',
		...modernHeaders( 'server/discover' ),
	} );

	assert.equal( res.status, 401 );
} );

test( 'a discover round-trip succeeds and echoes the id', async () => {
	const res = await post(
		{ ...modernBody( 'server/discover' ), id: 'abc-123' },
		modernHeaders( 'server/discover' )
	);

	assert.equal( res.status, 200 );
	assert.equal( res.headers.get( 'content-type' ), 'application/json; charset=utf-8' );

	const payload = await res.json();

	assert.equal( payload.id, 'abc-123' );
	assert.equal( payload.result.resultType, 'complete' );
	assert.equal( payload.result.cacheScope, 'public' );
} );

test( 'a presence of an unlisted Origin is 403', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		...modernHeaders( 'server/discover' ),
		origin: 'https://evil.test',
	} );

	assert.equal( res.status, 403 );

	const payload = await res.json();

	assert.equal( payload.jsonrpc, '2.0' );
	assert.equal( payload.error.code, -32600 );
	assert.equal( payload.id, undefined );
} );

test( 'the Origin check runs before the token check', async () => {
	// A bad origin with no token must report the origin, not the token, so an
	// operator debugging a proxy sees the real gate.
	const res = await fetch( `${ base }/mcp`, {
		method: 'POST',
		headers: {
			'content-type': 'application/json',
			origin: 'https://evil.test',
		},
		body: JSON.stringify( modernBody( 'server/discover' ) ),
	} );

	assert.equal( res.status, 403 );
} );

test( 'an allow-listed Origin is accepted', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		...modernHeaders( 'server/discover' ),
		origin: ALLOWED_ORIGIN,
	} );

	assert.equal( res.status, 200 );
} );

test( 'a non-JSON Content-Type is 415', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		'content-type': 'text/plain',
		'mcp-protocol-version': PROTOCOL_VERSION,
		'mcp-method': 'server/discover',
	} );

	assert.equal( res.status, 415 );
} );

test( 'a structured JSON suffix content type is accepted', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		...modernHeaders( 'server/discover' ),
		'content-type': 'application/vnd.api+json',
	} );

	assert.equal( res.status, 200 );
} );

test( 'an unparseable body is 400 with -32700', async () => {
	const res = await post( '{not json', modernHeaders( 'server/discover' ) );

	assert.equal( res.status, 400 );

	const payload = await res.json();

	assert.equal( payload.error.code, -32700 );
} );

test( 'a body over the cap is 413', async () => {
	const res = await post(
		JSON.stringify( { jsonrpc: '2.0', id: 1, method: 'x', pad: 'x'.repeat( 2000 ) } ),
		modernHeaders( 'x' )
	);

	assert.equal( res.status, 413 );
} );

test( 'a chunked body over the cap is also 413', async () => {
	// No Content-Length, so this exercises the streaming cap rather than the
	// declared-length short-circuit.
	const chunk = new TextEncoder().encode( 'x'.repeat( 2000 ) );
	const body = new ReadableStream( {
		start( controller ) {
			controller.enqueue( chunk );
			controller.close();
		},
	} );

	const res = await fetch( `${ base }/mcp`, {
		method: 'POST',
		body,
		duplex: 'half',
		headers: {
			'x-mcp-token': TOKEN,
			'content-type': 'application/json',
			'mcp-protocol-version': PROTOCOL_VERSION,
			'mcp-method': 'tools/list',
		},
	} );

	assert.equal( res.status, 413 );
} );

test( 'a notification answers 202 with no body', async () => {
	const res = await post(
		{ jsonrpc: '2.0', method: 'notifications/initialized' },
		modernHeaders( 'notifications/initialized' )
	);

	assert.equal( res.status, 202 );
	assert.equal( await res.text(), '' );
} );

test( 'no session id is minted or echoed', async () => {
	const res = await post( modernBody( 'server/discover' ), {
		...modernHeaders( 'server/discover' ),
		'mcp-session-id': 'client-supplied-session',
		'last-event-id': '42',
	} );

	assert.equal( res.status, 200 );
	assert.equal( res.headers.get( 'mcp-session-id' ), null );
} );

test( 'an unknown method answers 404 with -32601', async () => {
	const res = await post( modernBody( 'resources/list' ), modernHeaders( 'resources/list' ) );

	assert.equal( res.status, 404 );

	const payload = await res.json();

	assert.equal( payload.error.code, -32601 );
} );

test( 'a missing MCP-Protocol-Version header answers 400 with -32020', async () => {
	const res = await post( modernBody( 'tools/list' ), {
		'content-type': 'application/json',
		'mcp-method': 'tools/list',
	} );

	assert.equal( res.status, 400 );

	const payload = await res.json();

	assert.equal( payload.error.code, -32020 );
} );

test( 'an unsupported version answers 400 with -32022 and a supported list', async () => {
	const res = await post( modernBody( 'tools/list' ), {
		'content-type': 'application/json',
		'mcp-protocol-version': '2030-01-01',
		'mcp-method': 'tools/list',
	} );

	assert.equal( res.status, 400 );

	const payload = await res.json();

	assert.equal( payload.error.code, -32022 );
	assert.deepEqual( payload.error.data.supported, [ PROTOCOL_VERSION ] );
} );

test( 'an unknown tool answers 200 with -32602', async () => {
	const res = await post(
		modernBody( 'tools/call', { name: 'nope', arguments: {} } ),
		modernHeaders( 'tools/call', 'nope' )
	);

	assert.equal( res.status, 200 );

	const payload = await res.json();

	assert.equal( payload.error.code, -32602 );
} );

test( 'a tool that ran and failed answers 200 with isError', async () => {
	const res = await post(
		modernBody( 'tools/call', {
			name: 'crypto_digest',
			arguments: { text: 'abc', algorithm: 'md5' },
		} ),
		modernHeaders( 'tools/call', 'crypto_digest' )
	);

	assert.equal( res.status, 200 );

	const payload = await res.json();

	assert.equal( payload.error, undefined );
	assert.equal( payload.result.isError, true );
} );

test( 'a legacy request with no headers is served', async () => {
	const res = await post(
		{
			jsonrpc: '2.0',
			id: 9,
			method: 'tools/call',
			params: { name: 'crypto_digest', arguments: { text: 'abc' } },
		},
		{ 'content-type': 'application/json' }
	);

	assert.equal( res.status, 200 );

	const payload = await res.json();

	assert.equal( payload.id, 9 );
	assert.equal( payload.result.structuredContent.algorithm, 'sha256' );
} );

test( 'responses are not cacheable', async () => {
	const res = await post( modernBody( 'server/discover' ), modernHeaders( 'server/discover' ) );

	assert.equal( res.headers.get( 'cache-control' ), 'no-store' );
	assert.equal( res.headers.get( 'x-content-type-options' ), 'nosniff' );
} );
