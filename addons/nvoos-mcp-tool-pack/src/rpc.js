// SPDX-License-Identifier: MIT
/**
 * @fileoverview JSON-RPC dispatch for the stateless `2026-07-28` dialect.
 *
 * Every rule below is taken from the published specification, not invented:
 *
 *   - **No sessions, no handshake.** `initialize` was removed in `2026-07-28`;
 *     `server/discover` replaced it. We answer both, from one URL, because the
 *     spec's own Backward Compatibility section asks clients to probe one era
 *     and fall back to the other.
 *   - **`resultType` is mandatory** on every result. Absent, clients are told to
 *     treat it as `"complete"`, but a `2026-07-28` server must send it.
 *   - **`serverInfo` travels in `_meta`**, under
 *     `io.modelcontextprotocol/serverInfo` — not as a top-level field.
 *   - **Header validation is a MUST.** `MCP-Protocol-Version` and `Mcp-Method`
 *     are required on every modern request, `Mcp-Name` additionally on
 *     `tools/call`. A missing or disagreeing header is `-32020`
 *     (`HeaderMismatch`) with HTTP 400 — because a proxy that routes on the
 *     header and a server that executes the body would otherwise disagree.
 *   - **Missing `_meta` fields are `-32602`** with HTTP 400; a `_meta` version
 *     that disagrees with the header is `-32020`.
 *   - **An unsupported version is `-32022`** with `data.supported` and HTTP 400,
 *     so the client can retry at a version we do speak. It is a negotiation
 *     move, not a dead end.
 *   - **An unknown method is `-32601` with HTTP 404.** An unknown *tool* is
 *     `-32602` with HTTP 200: the method exists, the name does not.
 *   - **Two error channels.** A *broken call* (unknown tool, malformed
 *     envelope) is a JSON-RPC error. A *valid call that failed* (input too
 *     large, pattern did not compile) is a result with `isError: true`, so the
 *     model can read the reason and correct itself.
 *   - **List and discover results carry `ttlMs` and `cacheScope`.**
 *
 * The legacy lane is deliberate and narrow: a request with neither an
 * `MCP-Protocol-Version` header nor `params._meta` is answered in the
 * `2025-11-25` body shape, POST-only and session-less. We never mint or echo
 * `Mcp-Session-Id`, never open a GET stream, and never resume a stream.
 */

import { readFileSync } from 'node:fs';

import { getTool, listTools } from './tools/index.js';

/**
 * Package metadata, read from disk rather than imported with an import
 * attribute: `with { type: 'json' }` needs Node 22 while this package
 * declares Node 20 as its floor.
 *
 * @type {{name: string, version: string}}
 */
const PKG = JSON.parse(
	readFileSync( new URL( '../package.json', import.meta.url ), 'utf8' )
);

/** The revision this server prefers. */
export const PROTOCOL_VERSION = '2026-07-28';

/** Revisions served over the modern, per-request-metadata dialect. */
export const SUPPORTED_VERSIONS = [ PROTOCOL_VERSION ];

/** Revisions answered only through the legacy `initialize` handshake. */
export const LEGACY_VERSIONS = [ '2025-11-25' ];

/** `_meta` keys that carry per-request context. */
export const META_VERSION_KEY = 'io.modelcontextprotocol/protocolVersion';
export const META_CAPABILITIES_KEY = 'io.modelcontextprotocol/clientCapabilities';

/** `_meta` key that carries server identity on every result. */
export const META_SERVER_INFO_KEY = 'io.modelcontextprotocol/serverInfo';

/** Identity reported to clients. */
export const SERVER_INFO = {
	name: PKG.name,
	version: PKG.version,
};

/** Cache hint on `server/discover`. */
const DISCOVER_TTL_MS = 60000;

/** Cache hint on `tools/list`. */
const LIST_TTL_MS = 60000;

/**
 * Whether a cached result may be shared across callers. This pack's catalogue
 * is identical for every caller that holds the token, so `public` is literal
 * truth rather than an optimistic default.
 */
const CACHE_SCOPE = 'public';

/** Guidance shown to clients that render server instructions. */
const INSTRUCTIONS =
	'Deterministic text utilities: digest a string, resolve a JSON Pointer, ' +
	'extract regex matches. All tools are read-only and closed-domain.';

/** Matches the spec's Base64 sentinel for header values. */
const BASE64_SENTINEL = /^=\?base64\?(.*)\?=$/u;

/**
 * A protocol-level failure carrying the HTTP status the transport must use.
 */
export class RpcError extends Error {
	/**
	 * @param {number}      code       JSON-RPC error code.
	 * @param {string}      message    Human-readable message.
	 * @param {object}      [data]     Optional structured detail.
	 * @param {number}      [httpStatus] HTTP status to answer with.
	 */
	constructor( code, message, data, httpStatus = 200 ) {
		super( message );
		this.name = 'RpcError';
		this.code = code;
		this.data = data;
		this.httpStatus = httpStatus;
	}
}

/**
 * The `_meta` block every result carries.
 *
 * @return {object} Result `_meta`.
 */
function serverMeta() {
	return { [ META_SERVER_INFO_KEY ]: SERVER_INFO };
}

/**
 * Decode a header value that used the spec's Base64 sentinel.
 *
 * A value that starts and ends with the sentinel but is not valid Base64 is
 * treated as malformed, not as a literal string: guessing here would compare
 * the wrong two things.
 *
 * @param {string} value Raw header value.
 * @return {string|null} Decoded value, or null when the encoding is invalid.
 */
export function decodeHeaderValue( value ) {
	const match = BASE64_SENTINEL.exec( value );

	if ( null === match ) {
		return value;
	}

	const encoded = match[ 1 ];
	const decoded = Buffer.from( encoded, 'base64' );

	// `Buffer.from(..., 'base64')` silently ignores invalid characters, so
	// round-trip the result to reject a value that was not really Base64.
	if ( decoded.toString( 'base64' ) !== encoded ) {
		return null;
	}

	return decoded.toString( 'utf8' );
}

/**
 * Read one header, case-insensitively, and require it to be a string.
 *
 * @param {object} headers Request headers keyed by lower-cased name.
 * @param {string} name    Lower-cased header name.
 * @return {string} Value, or '' when absent.
 */
function header( headers, name ) {
	const value = headers[ name ];
	return 'string' === typeof value ? value : '';
}

/**
 * Validate the modern request contract.
 *
 * Order matters: the transport-level headers are checked before the body
 * fields, because the spec assigns the transport failures to `-32020` and the
 * body failures to `-32602`, and a caller deserves the outermost problem first.
 *
 * @param {object} request Parsed JSON-RPC request.
 * @param {object} headers Lower-cased request headers.
 * @return {void}
 * @throws {RpcError} On any header or `_meta` failure.
 */
function requireModernRequest( request, headers ) {
	const declared = header( headers, 'mcp-protocol-version' );

	if ( '' === declared ) {
		throw new RpcError(
			-32020,
			'Header mismatch: the MCP-Protocol-Version header is required',
			{ header: 'MCP-Protocol-Version' },
			400
		);
	}

	const declaredMethod = header( headers, 'mcp-method' );

	if ( '' === declaredMethod ) {
		throw new RpcError(
			-32020,
			'Header mismatch: the Mcp-Method header is required',
			{ header: 'Mcp-Method' },
			400
		);
	}

	if ( declaredMethod !== request.method ) {
		throw new RpcError(
			-32020,
			`Header mismatch: Mcp-Method is "${ declaredMethod }" but the body method is "${ request.method }"`,
			{ header: declaredMethod, body: request.method },
			400
		);
	}

	if ( ! SUPPORTED_VERSIONS.includes( declared ) ) {
		throw new RpcError(
			-32022,
			`Unsupported protocol version: ${ declared }`,
			{ supported: SUPPORTED_VERSIONS, requested: declared },
			400
		);
	}

	const params = request.params;

	if ( ! params || 'object' !== typeof params || Array.isArray( params ) ) {
		throw new RpcError(
			-32602,
			'Invalid params: this revision requires params._meta',
			{ required: [ `params._meta["${ META_VERSION_KEY }"]` ] },
			400
		);
	}

	const meta = params._meta;

	if ( ! meta || 'object' !== typeof meta || Array.isArray( meta ) ) {
		throw new RpcError(
			-32602,
			'Invalid params: params._meta is required',
			{
				required: [
					`params._meta["${ META_VERSION_KEY }"]`,
					`params._meta["${ META_CAPABILITIES_KEY }"]`,
				],
			},
			400
		);
	}

	const bodyVersion = meta[ META_VERSION_KEY ];

	if ( 'string' !== typeof bodyVersion || '' === bodyVersion ) {
		throw new RpcError(
			-32602,
			`Invalid params: params._meta["${ META_VERSION_KEY }"] is required`,
			{ required: [ `params._meta["${ META_VERSION_KEY }"]` ] },
			400
		);
	}

	if ( bodyVersion !== declared ) {
		throw new RpcError(
			-32020,
			'Header mismatch: MCP-Protocol-Version disagrees with params._meta',
			{ header: declared, body: bodyVersion },
			400
		);
	}

	if ( ! ( META_CAPABILITIES_KEY in meta ) ) {
		throw new RpcError(
			-32602,
			`Invalid params: params._meta["${ META_CAPABILITIES_KEY }"] is required`,
			{ required: [ `params._meta["${ META_CAPABILITIES_KEY }"]` ] },
			400
		);
	}
}

/**
 * Validate the `Mcp-Name` mirror on a `tools/call`.
 *
 * @param {string} name  Tool name from the body.
 * @param {object} headers Lower-cased request headers.
 * @return {void}
 * @throws {RpcError} When the header is missing, malformed, or disagrees.
 */
function requireNameHeader( name, headers ) {
	const raw = header( headers, 'mcp-name' );

	if ( '' === raw ) {
		throw new RpcError(
			-32020,
			'Header mismatch: tools/call requires the Mcp-Name header',
			{ header: 'Mcp-Name' },
			400
		);
	}

	const decoded = decodeHeaderValue( raw );

	if ( null === decoded ) {
		throw new RpcError(
			-32020,
			'Header mismatch: Mcp-Name is not valid Base64',
			{ header: 'Mcp-Name' },
			400
		);
	}

	if ( decoded !== name ) {
		throw new RpcError(
			-32020,
			`Header mismatch: Mcp-Name is "${ decoded }" but params.name is "${ name }"`,
			{ header: decoded, body: name },
			400
		);
	}
}

/**
 * The `server/discover` result.
 *
 * @return {object} Discover result.
 */
function discoverResult() {
	return {
		resultType: 'complete',
		supportedVersions: SUPPORTED_VERSIONS,
		capabilities: {
			tools: { listChanged: false },
		},
		instructions: INSTRUCTIONS,
		_meta: serverMeta(),
		ttlMs: DISCOVER_TTL_MS,
		cacheScope: CACHE_SCOPE,
	};
}

/**
 * The legacy `initialize` result, in the `2025-11-25` shape.
 *
 * No `resultType`: a legacy client has no rule for it, and adding it would be
 * noise rather than compatibility.
 *
 * @param {object|undefined} params Request params.
 * @return {object} Initialize result.
 * @throws {RpcError} When the requested version is unknown.
 */
function initializeResult( params ) {
	const requested =
		params && 'object' === typeof params && 'string' === typeof params.protocolVersion
			? params.protocolVersion
			: '';

	const known =
		SUPPORTED_VERSIONS.includes( requested ) || LEGACY_VERSIONS.includes( requested );

	if ( ! known ) {
		throw new RpcError(
			-32022,
			`Unsupported protocol version: ${ requested }`,
			{ supported: SUPPORTED_VERSIONS, requested },
			400
		);
	}

	return {
		protocolVersion: requested,
		serverInfo: SERVER_INFO,
		capabilities: {
			tools: { listChanged: false },
		},
	};
}

/**
 * Project a tool outcome into a `CallToolResult`.
 *
 * @param {{ok: true, value: unknown}|{ok: false, message: string}} outcome Tool outcome.
 * @return {object} CallToolResult.
 */
function callResult( outcome ) {
	if ( ! outcome.ok ) {
		return {
			resultType: 'complete',
			content: [ { type: 'text', text: outcome.message } ],
			isError: true,
			_meta: serverMeta(),
		};
	}

	let text;

	try {
		text = JSON.stringify( outcome.value );
	} catch {
		// A tool returning a cyclic value is a bug in the tool, not a reason to
		// fail the request with a protocol error the model cannot act on.
		return {
			resultType: 'complete',
			content: [ { type: 'text', text: 'Tool produced a value that is not JSON-serialisable.' } ],
			isError: true,
			_meta: serverMeta(),
		};
	}

	return {
		resultType: 'complete',
		content: [ { type: 'text', text } ],
		structuredContent: outcome.value,
		_meta: serverMeta(),
	};
}

/**
 * Dispatch one JSON-RPC request.
 *
 * @param {object} request Parsed JSON-RPC request.
 * @param {object} headers Lower-cased request headers.
 * @param {object} [options] Dispatch options.
 * @param {boolean} [options.allowLegacy] Answer header-less requests in the
 *   `2025-11-25` body shape. Default true.
 * @return {{result: unknown}|{notification: true}} Outcome.
 * @throws {RpcError} On a protocol-level failure.
 */
export function dispatch( request, headers, options = {} ) {
	const allowLegacy = options.allowLegacy !== false;

	if ( ! request || 'object' !== typeof request || Array.isArray( request ) ) {
		throw new RpcError( -32600, 'Invalid Request', undefined, 400 );
	}

	if ( '2.0' !== request.jsonrpc ) {
		throw new RpcError( -32600, 'Invalid Request: jsonrpc must be "2.0"', undefined, 400 );
	}

	const method = request.method;

	if ( 'string' !== typeof method || '' === method ) {
		throw new RpcError( -32600, 'Invalid Request: method is required', undefined, 400 );
	}

	// Notifications answer 202 with no body; header requirements for
	// notification POSTs are not defined by this revision.
	if ( method.startsWith( 'notifications/' ) ) {
		if ( undefined !== request.id && null !== request.id ) {
			throw new RpcError(
				-32600,
				'Invalid Request: a notification must not carry an id',
				undefined,
				400
			);
		}

		return { notification: true };
	}

	// Unlike base JSON-RPC, MCP forbids a null id and requires one on a request.
	if ( 'string' !== typeof request.id && 'number' !== typeof request.id ) {
		throw new RpcError(
			-32600,
			'Invalid Request: id must be a string or a number',
			undefined,
			400
		);
	}

	const params =
		request.params && 'object' === typeof request.params && ! Array.isArray( request.params )
			? request.params
			: undefined;

	if ( 'initialize' === method ) {
		return { result: initializeResult( params ) };
	}

	const meta = params ? params._meta : undefined;
	const legacyRequest =
		'' === header( headers, 'mcp-protocol-version' ) && undefined === meta;

	if ( legacyRequest ) {
		if ( ! allowLegacy ) {
			throw new RpcError(
				-32020,
				'Header mismatch: the MCP-Protocol-Version header is required',
				{ header: 'MCP-Protocol-Version' },
				400
			);
		}
	} else {
		requireModernRequest( request, headers );
	}

	switch ( method ) {
		case 'server/discover':
			return { result: discoverResult() };

		case 'ping':
			return { result: { resultType: 'complete', _meta: serverMeta() } };

		case 'tools/list':
			return {
				result: {
					resultType: 'complete',
					tools: listTools(),
					ttlMs: LIST_TTL_MS,
					cacheScope: CACHE_SCOPE,
					_meta: serverMeta(),
				},
			};

		case 'tools/call': {
			const name = params ? params.name : undefined;

			if ( 'string' !== typeof name || '' === name ) {
				throw new RpcError( -32602, 'Invalid params: name is required', undefined, 400 );
			}

			if ( ! legacyRequest ) {
				requireNameHeader( name, headers );
			}

			const tool = getTool( name );

			if ( null === tool ) {
				// The method resolved; the name did not. Protocol error, HTTP 200.
				throw new RpcError( -32602, `Unknown tool: ${ name }` );
			}

			const args = params.arguments;

			if (
				undefined !== args &&
				( null === args || 'object' !== typeof args || Array.isArray( args ) )
			) {
				throw new RpcError( -32602, 'Invalid params: arguments must be an object' );
			}

			return { result: callResult( tool.run( args ?? {} ) ) };
		}

		default:
			// The method does not exist at this URL: 404, per the transport spec.
			throw new RpcError( -32601, `Method not found: ${ method }`, undefined, 404 );
	}
}
