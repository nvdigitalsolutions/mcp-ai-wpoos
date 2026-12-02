// SPDX-License-Identifier: MIT
/**
 * @fileoverview JSON-RPC dispatch.
 *
 * These are the conformance cases: each one corresponds to a MUST in the
 * transport or tools specification, and each asserts both the JSON-RPC code and
 * the HTTP status the transport must use. A test that only checked the code
 * would pass on a server that answered 200 to everything.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
	decodeHeaderValue,
	dispatch,
	META_CAPABILITIES_KEY,
	META_SERVER_INFO_KEY,
	META_VERSION_KEY,
	PROTOCOL_VERSION,
	RpcError,
	SERVER_INFO,
	SUPPORTED_VERSIONS,
} from '../src/rpc.js';

/** The legacy revision the server still answers via `initialize`. */
const LEGACY_VERSION = '2025-11-25';

/**
 * Build the `_meta` block a modern request must carry.
 *
 * @param {object} [overrides] Values to replace.
 * @return {object} `_meta`.
 */
function meta( overrides = {} ) {
	return {
		[ META_VERSION_KEY ]: PROTOCOL_VERSION,
		[ META_CAPABILITIES_KEY ]: {},
		...overrides,
	};
}

/**
 * Build a modern request.
 *
 * @param {string} method       Method name.
 * @param {object} [params]     Params, merged over `_meta`.
 * @param {number|string} [id]  Request id.
 * @return {object} Request.
 */
function modernRequest( method, params = {}, id = 1 ) {
	return {
		jsonrpc: '2.0',
		id,
		method,
		params: { _meta: meta(), ...params },
	};
}

/**
 * Build the headers a modern request must carry.
 *
 * @param {string} method Method name.
 * @param {string} [name] `Mcp-Name` value; omitted when undefined.
 * @return {object} Headers.
 */
function modernHeaders( method, name ) {
	const headers = {
		'mcp-protocol-version': PROTOCOL_VERSION,
		'mcp-method': method,
	};

	if ( undefined !== name ) {
		headers[ 'mcp-name' ] = name;
	}

	return headers;
}

/**
 * Assert that a call throws a specific RpcError.
 *
 * @param {Function} fn         Call.
 * @param {number}   code       Expected JSON-RPC code.
 * @param {number}   httpStatus Expected HTTP status.
 * @return {RpcError} The error.
 */
function expectRpcError( fn, code, httpStatus ) {
	try {
		fn();
	} catch ( error ) {
		assert.ok( error instanceof RpcError, `expected RpcError, got ${ error }` );
		assert.equal( error.code, code, `code for "${ error.message }"` );
		assert.equal( error.httpStatus, httpStatus, `HTTP status for "${ error.message }"` );
		return error;
	}

	return assert.fail( `expected an RpcError with code ${ code }` );
}

test( 'server/discover returns a complete result with cache hints', () => {
	const result = dispatch(
		modernRequest( 'server/discover' ),
		modernHeaders( 'server/discover' )
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.deepEqual( result.supportedVersions, SUPPORTED_VERSIONS );
	assert.deepEqual( result.capabilities, { tools: { listChanged: false } } );
	assert.equal( typeof result.instructions, 'string' );
	assert.equal( typeof result.ttlMs, 'number' );
	assert.equal( result.cacheScope, 'public' );
	assert.deepEqual( result._meta[ META_SERVER_INFO_KEY ], SERVER_INFO );
} );

test( 'server/discover no longer reports a top-level serverInfo', () => {
	// 2026-07-28 moved identity into _meta; a top-level field is the old shape.
	const result = dispatch(
		modernRequest( 'server/discover' ),
		modernHeaders( 'server/discover' )
	).result;

	assert.equal( result.serverInfo, undefined );
	assert.equal( result.protocolVersion, undefined );
} );

test( 'ping answers a complete result', () => {
	const result = dispatch( modernRequest( 'ping' ), modernHeaders( 'ping' ) ).result;

	assert.equal( result.resultType, 'complete' );
} );

test( 'tools/list carries resultType, ttlMs and cacheScope', () => {
	const result = dispatch(
		modernRequest( 'tools/list' ),
		modernHeaders( 'tools/list' )
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.equal( result.cacheScope, 'public' );
	assert.equal( typeof result.ttlMs, 'number' );
	assert.ok( Array.isArray( result.tools ) );
	assert.ok( result.tools.length >= 3 );
} );

test( 'tools/list is deterministically ordered across calls', () => {
	const first = dispatch(
		modernRequest( 'tools/list' ),
		modernHeaders( 'tools/list' )
	).result.tools.map( ( tool ) => tool.name );
	const second = dispatch(
		modernRequest( 'tools/list' ),
		modernHeaders( 'tools/list' )
	).result.tools.map( ( tool ) => tool.name );

	assert.deepEqual( first, second );
} );

test( 'every advertised tool declares an input schema and annotations', () => {
	const tools = dispatch(
		modernRequest( 'tools/list' ),
		modernHeaders( 'tools/list' )
	).result.tools;

	for ( const tool of tools ) {
		assert.equal( typeof tool.name, 'string' );
		assert.equal( tool.inputSchema.type, 'object' );
		assert.equal( tool.annotations.readOnlyHint, true, `${ tool.name } readOnlyHint` );
		assert.equal( tool.annotations.openWorldHint, false, `${ tool.name } openWorldHint` );
	}
} );

test( 'tools/call returns structuredContent and a serialised text block', () => {
	const result = dispatch(
		modernRequest( 'tools/call', {
			name: 'crypto_digest',
			arguments: { text: 'abc' },
		} ),
		modernHeaders( 'tools/call', 'crypto_digest' )
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.equal( result.isError, undefined );
	assert.equal( result.content[ 0 ].type, 'text' );
	assert.deepEqual( JSON.parse( result.content[ 0 ].text ), result.structuredContent );
	assert.equal( result.structuredContent.digest, 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad' );
} );

test( 'a valid call that failed is a result with isError, not a JSON-RPC error', () => {
	const result = dispatch(
		modernRequest( 'tools/call', {
			name: 'crypto_digest',
			arguments: { text: 'abc', algorithm: 'md5' },
		} ),
		modernHeaders( 'tools/call', 'crypto_digest' )
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.equal( result.isError, true );
	assert.match( result.content[ 0 ].text, /algorithm must be one of/ );
} );

test( 'an unknown tool is -32602 with HTTP 200', () => {
	// The method resolved; the name did not, so the transport succeeded.
	expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/call', { name: 'nope', arguments: {} } ),
				modernHeaders( 'tools/call', 'nope' )
			),
		-32602,
		200
	);
} );

test( 'an unknown method is -32601 with HTTP 404', () => {
	expectRpcError(
		() => dispatch( modernRequest( 'resources/list' ), modernHeaders( 'resources/list' ) ),
		-32601,
		404
	);
} );

test( 'a missing MCP-Protocol-Version header is -32020 with HTTP 400', () => {
	const error = expectRpcError(
		() =>
			dispatch( modernRequest( 'tools/list' ), {
				'mcp-method': 'tools/list',
			} ),
		-32020,
		400
	);

	assert.equal( error.data.header, 'MCP-Protocol-Version' );
} );

test( 'a missing Mcp-Method header is -32020 with HTTP 400', () => {
	expectRpcError(
		() =>
			dispatch( modernRequest( 'tools/list' ), {
				'mcp-protocol-version': PROTOCOL_VERSION,
			} ),
		-32020,
		400
	);
} );

test( 'an Mcp-Method that disagrees with the body is -32020', () => {
	const error = expectRpcError(
		() => dispatch( modernRequest( 'tools/list' ), modernHeaders( 'ping' ) ),
		-32020,
		400
	);

	assert.equal( error.data.header, 'ping' );
	assert.equal( error.data.body, 'tools/list' );
} );

test( 'a body version that disagrees with the header is -32020', () => {
	expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/list', {
					_meta: meta( { [ META_VERSION_KEY ]: LEGACY_VERSION } ),
				} ),
				modernHeaders( 'tools/list' )
			),
		-32020,
		400
	);
} );

test( 'an unsupported version is -32022 with data.supported and HTTP 400', () => {
	const error = expectRpcError(
		() =>
			dispatch( modernRequest( 'tools/list' ), {
				'mcp-protocol-version': '1900-01-01',
				'mcp-method': 'tools/list',
			} ),
		-32022,
		400
	);

	assert.deepEqual( error.data.supported, SUPPORTED_VERSIONS );
	assert.equal( error.data.requested, '1900-01-01' );
} );

test( 'a missing params._meta is -32602 with HTTP 400', () => {
	expectRpcError(
		() => dispatch( { jsonrpc: '2.0', id: 1, method: 'tools/list' }, modernHeaders( 'tools/list' ) ),
		-32602,
		400
	);
} );

test( 'a missing clientCapabilities field is -32602 with HTTP 400', () => {
	expectRpcError(
		() =>
			dispatch(
				{
					jsonrpc: '2.0',
					id: 1,
					method: 'tools/list',
					params: { _meta: { [ META_VERSION_KEY ]: PROTOCOL_VERSION } },
				},
				modernHeaders( 'tools/list' )
			),
		-32602,
		400
	);
} );

test( 'a missing protocolVersion field inside _meta is -32602', () => {
	expectRpcError(
		() =>
			dispatch(
				{
					jsonrpc: '2.0',
					id: 1,
					method: 'tools/list',
					params: { _meta: { [ META_CAPABILITIES_KEY ]: {} } },
				},
				modernHeaders( 'tools/list' )
			),
		-32602,
		400
	);
} );

test( 'tools/call without Mcp-Name is -32020 with HTTP 400', () => {
	const error = expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/call', { name: 'crypto_digest', arguments: { text: 'a' } } ),
				modernHeaders( 'tools/call' )
			),
		-32020,
		400
	);

	assert.equal( error.data.header, 'Mcp-Name' );
} );

test( 'an Mcp-Name that disagrees with the body is -32020', () => {
	expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/call', { name: 'crypto_digest', arguments: { text: 'a' } } ),
				modernHeaders( 'tools/call', 'json_pointer_query' )
			),
		-32020,
		400
	);
} );

test( 'an Mcp-Name in the Base64 sentinel form is decoded before comparison', () => {
	const encoded = `=?base64?${ Buffer.from( 'crypto_digest', 'utf8' ).toString( 'base64' ) }?=`;

	const result = dispatch(
		modernRequest( 'tools/call', { name: 'crypto_digest', arguments: { text: 'a' } } ),
		modernHeaders( 'tools/call', encoded )
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.equal( result.structuredContent.digest.length, 64 );
} );

test( 'a malformed Base64 sentinel is -32020, not a silent mismatch', () => {
	expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/call', { name: 'crypto_digest', arguments: { text: 'a' } } ),
				modernHeaders( 'tools/call', '=?base64?!!!not-base64!!!?=' )
			),
		-32020,
		400
	);
} );

test( 'decodeHeaderValue leaves a plain value alone', () => {
	assert.equal( decodeHeaderValue( 'crypto_digest' ), 'crypto_digest' );
	assert.equal( decodeHeaderValue( '' ), '' );
} );

test( 'decodeHeaderValue round-trips a non-ASCII value', () => {
	const original = 'héllo—世界';
	const encoded = `=?base64?${ Buffer.from( original, 'utf8' ).toString( 'base64' ) }?=`;

	assert.equal( decodeHeaderValue( encoded ), original );
} );

test( 'a notification answers the notification outcome', () => {
	assert.deepEqual(
		dispatch(
			{ jsonrpc: '2.0', method: 'notifications/initialized' },
			{}
		),
		{ notification: true }
	);
} );

test( 'a notification carrying an id is rejected', () => {
	expectRpcError(
		() => dispatch( { jsonrpc: '2.0', id: 1, method: 'notifications/initialized' }, {} ),
		-32600,
		400
	);
} );

test( 'a request with a null id is rejected', () => {
	expectRpcError(
		() =>
			dispatch(
				{ jsonrpc: '2.0', id: null, method: 'tools/list', params: { _meta: meta() } },
				modernHeaders( 'tools/list' )
			),
		-32600,
		400
	);
} );

test( 'a request with no id is rejected', () => {
	expectRpcError(
		() =>
			dispatch(
				{ jsonrpc: '2.0', method: 'tools/list', params: { _meta: meta() } },
				modernHeaders( 'tools/list' )
			),
		-32600,
		400
	);
} );

test( 'a batch array is rejected', () => {
	expectRpcError( () => dispatch( [], {} ), -32600, 400 );
} );

test( 'a non-2.0 jsonrpc field is rejected', () => {
	expectRpcError(
		() => dispatch( { jsonrpc: '1.0', id: 1, method: 'tools/list' }, {} ),
		-32600,
		400
	);
} );

test( 'a missing method is rejected', () => {
	expectRpcError( () => dispatch( { jsonrpc: '2.0', id: 1 }, {} ), -32600, 400 );
} );

test( 'a string id is accepted and preserved by the transport contract', () => {
	const outcome = dispatch(
		modernRequest( 'ping', {}, 'abc-123' ),
		modernHeaders( 'ping' )
	);

	assert.equal( outcome.result.resultType, 'complete' );
} );

test( 'legacy initialize answers in the 2025-11-25 shape', () => {
	const result = dispatch(
		{
			jsonrpc: '2.0',
			id: 1,
			method: 'initialize',
			params: { protocolVersion: LEGACY_VERSION, capabilities: {}, clientInfo: { name: 'x', version: '1' } },
		},
		{}
	).result;

	assert.equal( result.protocolVersion, LEGACY_VERSION );
	assert.deepEqual( result.serverInfo, SERVER_INFO );
	assert.deepEqual( result.capabilities, { tools: { listChanged: false } } );
	assert.equal( result.resultType, undefined );
} );

test( 'legacy initialize accepts the modern version too', () => {
	const result = dispatch(
		{ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: PROTOCOL_VERSION } },
		{}
	).result;

	assert.equal( result.protocolVersion, PROTOCOL_VERSION );
} );

test( 'legacy initialize rejects an unknown version with -32022 and HTTP 400', () => {
	expectRpcError(
		() =>
			dispatch(
				{ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '1999-01-01' } },
				{}
			),
		-32022,
		400
	);
} );

test( 'a header-less request with no _meta is served on the legacy lane', () => {
	const result = dispatch(
		{ jsonrpc: '2.0', id: 7, method: 'tools/call', params: { name: 'crypto_digest', arguments: { text: 'abc' } } },
		{}
	).result;

	assert.equal( result.resultType, 'complete' );
	assert.equal( result.structuredContent.algorithm, 'sha256' );
} );

test( 'the legacy lane is refused when allowLegacy is false', () => {
	expectRpcError(
		() =>
			dispatch(
				{ jsonrpc: '2.0', id: 7, method: 'tools/list' },
				{},
				{ allowLegacy: false }
			),
		-32020,
		400
	);
} );

test( 'a request that declares _meta but omits the header is modern and rejected', () => {
	// Sending _meta is a declaration of modern intent; a missing header is then
	// a malformed modern request, not a legacy one.
	expectRpcError(
		() =>
			dispatch(
				{ jsonrpc: '2.0', id: 1, method: 'tools/list', params: { _meta: meta() } },
				{}
			),
		-32020,
		400
	);
} );

test( 'arguments must be an object when present', () => {
	expectRpcError(
		() =>
			dispatch(
				modernRequest( 'tools/call', { name: 'crypto_digest', arguments: [ 'abc' ] } ),
				modernHeaders( 'tools/call', 'crypto_digest' )
			),
		-32602,
		200
	);
} );

test( 'omitted arguments default to an empty object', () => {
	// crypto_digest then fails as a *tool* error, not a protocol error, because
	// `text` is missing — which is the correct channel.
	const result = dispatch(
		modernRequest( 'tools/call', { name: 'crypto_digest' } ),
		modernHeaders( 'tools/call', 'crypto_digest' )
	).result;

	assert.equal( result.isError, true );
} );
