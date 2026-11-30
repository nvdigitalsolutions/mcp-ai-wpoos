// SPDX-License-Identifier: MIT
/**
 * @fileoverview The Streamable HTTP transport — one endpoint, POST only.
 *
 * The transport rules this file implements come from the specification, and the
 * security ordering is the point of the file:
 *
 *   1. **`Origin` is checked before anything else that could be expensive.**
 *      It is a MUST, and an invalid origin is HTTP 403. DNS rebinding works by
 *      making a browser on an attacker's page appear same-origin with a local
 *      server; the `Origin` header is the only thing in the request that the
 *      attacker cannot forge from a browser. A missing header is allowed
 *      because non-browser MCP clients do not send one.
 *   2. **Authentication follows.** The token comparison is constant time; see
 *      `auth.js` for why both sides are hashed first.
 *   3. **Only then is the body read**, under a byte cap, so an unauthenticated
 *      caller cannot make the process allocate.
 *
 * Deliberate omissions, all of them required by, or permitted by, the spec:
 *
 *   - `GET`/`DELETE` on the endpoint answer `405` — this revision has no GET
 *     stream and no session to terminate.
 *   - `Mcp-Session-Id` is ignored and never echoed; no session is minted.
 *   - `Last-Event-ID` is ignored; streams are not resumable.
 *   - There is no CORS support. The token travels in `X-MCP-Token`, which a
 *     browser must preflight, so a browser client is unsupported by
 *     construction rather than by accident.
 *   - Responses are JSON, never SSE. A single JSON object is one of the two
 *     shapes the spec allows the server to choose per request.
 */

import { createServer as createHttpServer } from 'node:http';

import { isAuthorized } from './auth.js';
import { dispatch, RpcError } from './rpc.js';

/** The one path that carries MCP traffic. */
const MCP_PATH = '/mcp';

/** The unauthenticated liveness path. */
const HEALTH_PATH = '/healthz';

/** Per-request wall-clock ceiling, in milliseconds. */
const REQUEST_TIMEOUT_MS = 30000;

/** Header-arrival ceiling; must not exceed the request timeout. */
const HEADERS_TIMEOUT_MS = 15000;

/**
 * Build a JSON-RPC error envelope that carries no id.
 *
 * Used for failures that occur before, or outside, a parseable request — where
 * the specification permits an error response without an id.
 *
 * @param {number} code    JSON-RPC code.
 * @param {string} message Message.
 * @param {object} [data]  Structured detail.
 * @return {object} Envelope.
 */
function errorEnvelope( code, message, data ) {
	const error = { code, message };

	if ( undefined !== data ) {
		error.data = data;
	}

	return { jsonrpc: '2.0', error };
}

/**
 * Write a JSON response.
 *
 * @param {import('node:http').ServerResponse} res    Response.
 * @param {number}                             status HTTP status.
 * @param {unknown}                            body   Serializable body.
 * @return {void}
 */
function sendJson( res, status, body ) {
	const payload = JSON.stringify( body );

	res.writeHead( status, {
		'Content-Type': 'application/json; charset=utf-8',
		'Content-Length': Buffer.byteLength( payload ),
		'Cache-Control': 'no-store',
		'X-Content-Type-Options': 'nosniff',
	} );
	res.end( payload );
}

/**
 * Write an empty response.
 *
 * @param {import('node:http').ServerResponse} res    Response.
 * @param {number}                             status HTTP status.
 * @return {void}
 */
function sendEmpty( res, status ) {
	res.writeHead( status, {
		'Cache-Control': 'no-store',
		'X-Content-Type-Options': 'nosniff',
	} );
	res.end();
}

/**
 * Whether the request declares a JSON media type.
 *
 * `application/json` and structured suffixes such as `application/*+json` are
 * accepted; anything else is refused rather than guessed at.
 *
 * @param {string} contentType Raw `Content-Type` value.
 * @return {boolean} Whether it is JSON.
 */
function isJsonContentType( contentType ) {
	const mediaType = contentType.split( ';' )[ 0 ].trim().toLowerCase();
	return 'application/json' === mediaType || /^application\/[a-z0-9.+-]+\+json$/u.test( mediaType );
}

/**
 * Read the request body under a byte cap.
 *
 * @param {import('node:http').IncomingMessage} req   Request.
 * @param {number}                              limit Cap in bytes.
 * @return {Promise<string>} Body text.
 */
function readBody( req, limit ) {
	return new Promise( ( resolve, reject ) => {
		const chunks = [];
		let size = 0;
		let settled = false;

		/**
		 * Fail once, whatever else the stream does afterwards.
		 *
		 * @param {Error} error Reason.
		 * @return {void}
		 */
		const fail = ( error ) => {
			if ( settled ) {
				return;
			}
			settled = true;
			reject( error );
		};

		req.on( 'data', ( chunk ) => {
			if ( settled ) {
				return;
			}

			size += chunk.length;

			if ( size > limit ) {
				fail(
					Object.assign( new Error( 'Request body too large' ), {
						code: 'BODY_TOO_LARGE',
					} )
				);
				return;
			}

			chunks.push( chunk );
		} );

		req.on( 'end', () => {
			if ( settled ) {
				return;
			}
			settled = true;
			resolve( Buffer.concat( chunks ).toString( 'utf8' ) );
		} );

		req.on( 'error', ( error ) => fail( error ) );
	} );
}

/**
 * Whether a browser origin may reach this server.
 *
 * @param {string} origin  Raw `Origin` value, or ''.
 * @param {string[]} allowed Lower-cased allow-list.
 * @return {boolean} Whether it is acceptable.
 */
function originAllowed( origin, allowed ) {
	if ( '' === origin ) {
		return true;
	}

	return allowed.includes( origin.toLowerCase() );
}

/**
 * Create the HTTP server.
 *
 * @param {object} config Config from `loadConfig`.
 * @param {object} [deps] Injection seams for tests.
 * @param {(line: string) => void} [deps.log] Logger.
 * @return {import('node:http').Server} Server, not yet listening.
 */
export function createServer( config, deps = {} ) {
	const log = deps.log ?? ( () => {} );

	const server = createHttpServer( async ( req, res ) => {
		const startedAt = Date.now();
		const path = ( req.url ?? '' ).split( '?' )[ 0 ];

		/**
		 * Record the outcome once.
		 *
		 * @param {number} status HTTP status.
		 * @return {void}
		 */
		const done = ( status ) => {
			log(
				`${ req.method ?? '-' } ${ path } ${ status } ${ Date.now() - startedAt }ms`
			);
		};

		if ( HEALTH_PATH === path ) {
			if ( 'GET' !== req.method ) {
				sendEmpty( res, 405 );
				done( 405 );
				return;
			}

			// Deliberately minimal: no version, no tool count. This surface is
			// unauthenticated, so it discloses nothing but liveness.
			sendJson( res, 200, { status: 'ok' } );
			done( 200 );
			return;
		}

		if ( MCP_PATH !== path ) {
			sendEmpty( res, 404 );
			done( 404 );
			return;
		}

		if ( 'POST' !== req.method ) {
			// No GET stream and no session to DELETE in this revision.
			sendEmpty( res, 405 );
			done( 405 );
			return;
		}

		const origin = req.headers.origin ?? '';

		if ( ! originAllowed( 'string' === typeof origin ? origin : '', config.allowedOrigins ) ) {
			sendJson( res, 403, errorEnvelope( -32600, 'Forbidden origin' ) );
			done( 403 );
			return;
		}

		if ( ! isAuthorized( req.headers, config ) ) {
			res.setHeader( 'WWW-Authenticate', 'Bearer realm="nvoos-mcp-tool-pack"' );
			sendJson( res, 401, { error: 'unauthorized' } );
			done( 401 );
			return;
		}

		const contentType = req.headers[ 'content-type' ] ?? '';

		if ( ! isJsonContentType( 'string' === typeof contentType ? contentType : '' ) ) {
			sendJson( res, 415, errorEnvelope( -32600, 'Content-Type must be application/json' ) );
			done( 415 );
			return;
		}

		const declaredLength = Number.parseInt( req.headers[ 'content-length' ] ?? '', 10 );

		if ( Number.isFinite( declaredLength ) && declaredLength > config.maxBodyBytes ) {
			sendJson( res, 413, errorEnvelope( -32600, 'Request body too large' ) );
			done( 413 );
			return;
		}

		let raw;

		try {
			raw = await readBody( req, config.maxBodyBytes );
		} catch ( error ) {
			const tooLarge = 'BODY_TOO_LARGE' === error.code;
			sendJson(
				res,
				tooLarge ? 413 : 400,
				errorEnvelope( -32600, tooLarge ? 'Request body too large' : 'Could not read request body' )
			);
			done( tooLarge ? 413 : 400 );
			return;
		}

		let request;

		try {
			request = JSON.parse( raw );
		} catch {
			sendJson( res, 400, errorEnvelope( -32700, 'Parse error' ) );
			done( 400 );
			return;
		}

		const id =
			request && 'object' === typeof request ? request.id : undefined;

		try {
			const outcome = dispatch( request, req.headers, {
				allowLegacy: config.allowLegacy,
			} );

			if ( outcome.notification ) {
				// 202 with no body, per the notification rules.
				sendEmpty( res, 202 );
				done( 202 );
				return;
			}

			sendJson( res, 200, {
				jsonrpc: '2.0',
				...( 'string' === typeof id || 'number' === typeof id ? { id } : {} ),
				result: outcome.result,
			} );
			done( 200 );
		} catch ( error ) {
			if ( ! ( error instanceof RpcError ) ) {
				// A defect in the server, not in the request. Do not leak the
				// stack to the caller; surface an internal error and log it.
				log( `error: ${ error && error.stack ? error.stack : String( error ) }` );
				sendJson( res, 500, {
					jsonrpc: '2.0',
					...( 'string' === typeof id || 'number' === typeof id ? { id } : {} ),
					error: { code: -32603, message: 'Internal error' },
				} );
				done( 500 );
				return;
			}

			sendJson( res, error.httpStatus, {
				jsonrpc: '2.0',
				...( 'string' === typeof id || 'number' === typeof id ? { id } : {} ),
				error: {
					code: error.code,
					message: error.message,
					...( undefined === error.data ? {} : { data: error.data } ),
				},
			} );
			done( error.httpStatus );
		}
	} );

	server.requestTimeout = REQUEST_TIMEOUT_MS;
	server.headersTimeout = HEADERS_TIMEOUT_MS;
	server.keepAliveTimeout = 5000;

	return server;
}
