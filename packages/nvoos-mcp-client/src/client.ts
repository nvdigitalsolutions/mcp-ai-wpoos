// SPDX-License-Identifier: MIT
/**
 * @fileoverview MCP Streamable HTTP client for the 2026-07-28 dialect.
 *
 * The tool name is mirrored in three places per SEP-2243 — the `Mcp-Name`
 * header, `params.name`, and the body's `name` — because servers and
 * intermediaries route on the header without parsing the body. `Mcp-Method`
 * is required on every request; `Mcp-Name` only on the methods that address a
 * single resource.
 *
 * Defaults are deliberately the ones the Astro Bridge shipped with: endpoint
 * `/mcp`, protocol `2026-07-28`, and no explicit `credentials` key so fetch's
 * same-origin default carries the session cookie. The extraction from that
 * package is behaviour-preserving by design (Proposal 174 Phase 1.3): the
 * ported conformance test must pass without an assertion changing.
 *
 * @packageDocumentation
 */

/** Protocol revision this client speaks unless told otherwise. */
const DEFAULT_PROTOCOL = '2026-07-28';

/** Same-origin endpoint the Astro Bridge's `/manage` SPA serves. */
const DEFAULT_ENDPOINT = '/mcp';

/**
 * Retained verbatim from the Astro Bridge so its conformance test still
 * passes. Override per client with `unauthorizedMessage`; match on the
 * `McpAuthError` type rather than the text.
 */
const DEFAULT_UNAUTHORIZED_MESSAGE =
	'write tools require a manager session — sign in again';

/** JSON-RPC error object as carried in a response envelope. */
export interface JsonRpcError {
	code?: number;
	message?: string;
	data?: unknown;
}

/** The `result` of a `tools/call`. */
export interface ToolCallResult<T = unknown> {
	structuredContent?: T;
	content?: Array< { type?: string; text?: string } >;
	resultType?: string;
	requests?: unknown[];
	[key: string]: unknown;
}

/** JSON-RPC response envelope. */
export interface JsonRpcEnvelope<T = unknown> {
	jsonrpc: string;
	id: string;
	result?: ToolCallResult< T > | Record< string, unknown >;
	error?: JsonRpcError;
}

/** One entry of a `tools/list` page. */
export interface ToolDescriptor {
	name: string;
	title?: string;
	description?: string;
	inputSchema?: unknown;
	outputSchema?: unknown;
	annotations?: Record< string, unknown >;
	_meta?: Record< string, unknown >;
}

/** One page of `tools/list`. */
export interface ToolListPage {
	tools: ToolDescriptor[];
	nextCursor?: string;
}

/** Base class for every error this client throws. */
export class McpError extends Error {
	constructor( message: string ) {
		super( message );
		this.name = 'McpError';
	}
}

/** 401 — the caller is not authorised for this tool. */
export class McpAuthError extends McpError {
	constructor( message: string ) {
		super( message );
		this.name = 'McpAuthError';
	}
}

/** Transport or JSON-RPC protocol failure. */
export class McpProtocolError extends McpError {
	constructor( message: string ) {
		super( message );
		this.name = 'McpProtocolError';
	}
}

/** The server returned a JSON-RPC error object for the call. */
export class McpToolError extends McpError {
	readonly code?: number;

	constructor( message: string, code?: number ) {
		super( message );
		this.name = 'McpToolError';
		this.code = code;
	}
}

/**
 * MRTR (SEP-2322): the server needs answers before it can finish the call.
 * A client cannot invent them, so this is surfaced rather than retried.
 */
export class McpInputRequiredError extends McpProtocolError {
	readonly requests: unknown[];

	constructor( message: string, requests: unknown[] = [] ) {
		super( message );
		this.name = 'McpInputRequiredError';
		this.requests = requests;
	}
}

/** Construction options. Every field has a behaviour-preserving default. */
export interface McpClientOptions {
	/** Endpoint URL. Default `/mcp`. */
	endpoint?: string;
	/** fetch implementation. Defaults to the global at call time. */
	fetch?: typeof fetch;
	/** Protocol revision. Default `2026-07-28`. */
	protocolVersion?: string;
	/** Set only when a caller needs cross-origin cookies. Default: unset. */
	credentials?: RequestCredentials;
	/** JSON-RPC id generator. Default `crypto.randomUUID`. */
	generateId?: () => string;
	/** Extra headers (auth). Protocol headers always win. */
	headers?: Record< string, string >;
	/** Message carried by `McpAuthError`. */
	unauthorizedMessage?: string;
	/** Optional result validator, e.g. against a declared `outputSchema`. */
	validateResult?: ( tool: string, value: unknown ) => void;
}

/** The client surface. */
export interface McpClient {
	callTool< T = unknown >(
		tool: string,
		args?: Record< string, unknown >
	): Promise< T >;
	listTools( options?: { cursor?: string } ): Promise< ToolListPage >;
}

/**
 * Build a client.
 *
 * Nothing is captured at construction except plain values, so the global
 * `fetch` is resolved per call — which is what lets a test stub it after
 * import (and what a long-lived client in a browser wants anyway).
 *
 * @param options Construction options.
 * @return The client.
 */
export function createMcpClient( options: McpClientOptions = {} ): McpClient {
	const endpoint = options.endpoint ?? DEFAULT_ENDPOINT;
	const protocol = options.protocolVersion ?? DEFAULT_PROTOCOL;
	const extraHeaders = options.headers ?? {};
	const unauthorizedMessage =
		options.unauthorizedMessage ?? DEFAULT_UNAUTHORIZED_MESSAGE;
	// Injectable so conformance vectors can pin the id and compare a literal
	// body. In production the default is what ships.
	const generateId = options.generateId ?? ( () => crypto.randomUUID() );

	/**
	 * Perform one JSON-RPC request and apply status/error handling.
	 *
	 * @param method   JSON-RPC method.
	 * @param params   Method parameters.
	 * @param perCall  Headers specific to this method (`Mcp-Method`/`Mcp-Name`).
	 * @return The decoded envelope.
	 */
	async function request< T = unknown >(
		method: string,
		params: Record< string, unknown >,
		perCall: Record< string, string >
	): Promise< JsonRpcEnvelope< T > > {
		const doFetch = options.fetch ?? fetch;

		const response = await doFetch( endpoint, {
			method: 'POST',
			headers: {
				...extraHeaders,
				accept: 'application/json',
				'content-type': 'application/json',
				'MCP-Protocol-Version': protocol,
				...perCall,
			},
			body: JSON.stringify( {
				jsonrpc: '2.0',
				id: generateId(),
				method,
				params,
			} ),
			// Only present when the caller asked for it: the default
			// ('same-origin') must stay implicit.
			...( options.credentials !== undefined
				? { credentials: options.credentials }
				: {} ),
		} );

		if ( response.status === 401 ) {
			throw new McpAuthError( unauthorizedMessage );
		}
		if ( ! response.ok ) {
			throw new McpProtocolError(
				response.statusText || `HTTP ${ response.status }`
			);
		}

		const envelope = ( await response.json() ) as JsonRpcEnvelope< T >;

		if ( envelope.error ) {
			throw new McpToolError(
				envelope.error.message || 'MCP tool call failed',
				envelope.error.code
			);
		}

		return envelope;
	}

	return {
		async callTool< T = unknown >(
			tool: string,
			args: Record< string, unknown > = {}
		): Promise< T > {
			const envelope = await request< T >(
				'tools/call',
				{
					name: tool,
					arguments: args,
					_meta: {
						'io.modelcontextprotocol/protocolVersion': protocol,
						'io.modelcontextprotocol/clientCapabilities': {},
					},
				},
				{ 'Mcp-Method': 'tools/call', 'Mcp-Name': tool }
			);

			const result = envelope.result as ToolCallResult< T > | undefined;

			if ( result && result.resultType === 'input_required' ) {
				throw new McpInputRequiredError(
					'tool requires additional input',
					Array.isArray( result.requests ) ? result.requests : []
				);
			}

			let value: T;

			if ( result?.structuredContent != null ) {
				value = result.structuredContent as T;
			} else {
				const first = result?.content?.[ 0 ];
				value =
					typeof first?.text === 'string'
						? ( JSON.parse( first.text ) as T )
						: ( result as T );
			}

			options.validateResult?.( tool, value );

			return value;
		},

		async listTools(
			listOptions: { cursor?: string } = {}
		): Promise< ToolListPage > {
			const envelope = await request< ToolListPage >(
				'tools/list',
				{
					...( listOptions.cursor ? { cursor: listOptions.cursor } : {} ),
					_meta: {
						'io.modelcontextprotocol/protocolVersion': protocol,
						'io.modelcontextprotocol/clientCapabilities': {},
					},
				},
				// `Mcp-Name` is deliberately absent: the spec requires it only
				// on methods that address one resource.
				{ 'Mcp-Method': 'tools/list' }
			);

			const page = ( envelope.result ?? { tools: [] } ) as unknown as ToolListPage;

			return {
				tools: Array.isArray( page.tools ) ? page.tools : [],
				...( page.nextCursor ? { nextCursor: page.nextCursor } : {} ),
			};
		},
	};
}

const defaultClient = createMcpClient();

/**
 * Call one MCP tool over Streamable HTTP using the default client.
 *
 * @param tool Tool name to invoke.
 * @param args Tool arguments.
 * @return The tool's `structuredContent`, or its parsed text content.
 */
export function mcpCall< T = unknown >(
	tool: string,
	args: Record< string, unknown > = {}
): Promise< T > {
	return defaultClient.callTool< T >( tool, args );
}
