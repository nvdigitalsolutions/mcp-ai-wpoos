// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shed stdio→streamable-HTTP shim.
 *
 * The NV oOS gateway binds upstreams over HTTP (`NVOOS_SITE_<SLUG>_URL`,
 * src/utils/upstream.js forwards JSON-RPC with a bearer token). Shed's MCP is
 * stdio-only, so this shim presents Shed as a normal streamable-HTTP upstream:
 *
 *   - POST <path>  JSON-RPC request  → forwards to the Shed child, returns the
 *                                     response envelope
 *   - GET  <path>  discovery          → server capabilities/serverInfo
 *
 * Bind it in the gateway as a site slug `shed`:
 *
 *   NVOOS_SITE_SHED_URL=https://<shim-host>/mcp
 *   NVOOS_SITE_SHED_TOKEN=<shared-secret>
 *
 * The shim authenticates its caller with the shared secret (constant-time
 * compare) so it is not an open relay. It holds no Shed credentials.
 */

import http from 'node:http';
import crypto from 'node:crypto';
import { ShedStdioTransport } from './stdio-transport.js';
import { checkToolCall, forwardableArgs } from './policy.js';

/** Default path and port. */
export const DEFAULT_PORT = Number( process.env.SHED_CLIENT_PORT || 8473 );
export const MCP_PATH = '/mcp';

/**
 * Constant-time string compare.
 *
 * @param {string} a First value.
 * @param {string} b Second value.
 * @return {boolean} True when equal.
 */
function safeEqual( a, b ) {
	const ab = Buffer.from( String( a ) );
	const bb = Buffer.from( String( b ) );
	if ( ab.length !== bb.length ) {
		return false;
	}
	return crypto.timingSafeEqual( ab, bb );
}

/**
 * Handle one JSON-RPC message.
 *
 * @param {ShedStdioTransport} shed Transport.
 * @param {object} msg JSON-RPC message.
 * @return {Promise<object>} Response envelope.
 */
async function handleRpc( shed, msg ) {
	const { id, method, params = {} } = msg || {};
	if ( method === 'initialize' ) {
		const result = await shed.initialize();
		return { jsonrpc: '2.0', id, result };
	}
	if ( method === 'tools/list' ) {
		const tools = await shed.listTools();
		return { jsonrpc: '2.0', id, result: { tools } };
	}
	if ( method === 'tools/call' ) {
		const name = params.name;
		const args = params.arguments || {};
		const gate = checkToolCall( name, args );
		if ( ! gate.allowed ) {
			// MCP convention: a tool-level refusal is a RESULT with isError:true,
			// not a JSON-RPC protocol error. The gateway treats an `error`
			// envelope as a failed upstream and masks the message; an isError
			// result passes through unchanged so the caller sees the reason.
			return {
				jsonrpc: '2.0',
				id,
				result: { isError: true, content: [ { type: 'text', text: gate.reason } ] },
			};
		}
		return shed.callTool( name, forwardableArgs( args ) );
	}
	if ( method === 'notifications/initialized' || method?.startsWith( 'notifications/' ) ) {
		return null; // Notification: no reply.
	}
	return { jsonrpc: '2.0', id, error: { code: -32601, message: `Method not found: ${ method }` } };
}

/**
 * Build the HTTP server.
 *
 * @param {object} [options]
 * @param {string} [options.token] Shared secret the caller must present.
 * @param {ShedStdioTransport} [options.transport] Injectable transport (tests).
 * @return {http.Server} Server.
 */
export function createShimServer( { token = process.env.SHED_CLIENT_TOKEN || '', transport } = {} ) {
	const shed = transport || new ShedStdioTransport();
	const server = http.createServer( async ( req, res ) => {
		const url = new URL( req.url, 'http://localhost' );
		if ( url.pathname !== MCP_PATH ) {
			res.writeHead( 404, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { error: 'not found' } ) );
			return;
		}
		if ( token && ! safeEqual( ( req.headers.authorization || '' ).replace( /^Bearer\s+/i, '' ), token ) ) {
			res.writeHead( 401, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { error: 'unauthorized' } ) );
			return;
		}

		if ( req.method === 'GET' ) {
			res.writeHead( 200, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { serverInfo: { name: 'shed', via: 'nvoos-shed-client' } } ) );
			return;
		}
		if ( req.method !== 'POST' ) {
			res.writeHead( 405, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { error: 'method not allowed' } ) );
			return;
		}

		let body = '';
		for await ( const chunk of req ) {
			body += chunk;
		}
		let msg;
		try {
			msg = JSON.parse( body );
		} catch {
			res.writeHead( 400, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { jsonrpc: '2.0', id: null, error: { code: -32700, message: 'Parse error' } } ) );
			return;
		}

		try {
			const reply = await handleRpc( shed, msg );
			if ( reply === null ) {
				res.writeHead( 202 );
				res.end();
				return;
			}
			res.writeHead( 200, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( reply ) );
		} catch ( err ) {
			res.writeHead( 502, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { jsonrpc: '2.0', id: msg?.id ?? null, error: { code: -32000, message: err.message } } ) );
		}
	} );
	server.on( 'close', () => shed.close() );
	return server;
}

/* istanbul ignore next */
if ( process.argv[ 1 ] && import.meta.url === `file://${ process.argv[ 1 ].replace( /\\/g, '/' ) }` ) {
	const server = createShimServer();
	server.listen( DEFAULT_PORT, () => {
		// eslint-disable-next-line no-console
		console.log( `[nvoos-shed-client] shim listening on :${ DEFAULT_PORT }${ MCP_PATH }` );
	} );
}
