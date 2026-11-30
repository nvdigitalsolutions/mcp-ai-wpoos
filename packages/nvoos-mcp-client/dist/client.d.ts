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
/** JSON-RPC error object as carried in a response envelope. */
export interface JsonRpcError {
    code?: number;
    message?: string;
    data?: unknown;
}
/** The `result` of a `tools/call`. */
export interface ToolCallResult<T = unknown> {
    structuredContent?: T;
    content?: Array<{
        type?: string;
        text?: string;
    }>;
    resultType?: string;
    requests?: unknown[];
    [key: string]: unknown;
}
/** JSON-RPC response envelope. */
export interface JsonRpcEnvelope<T = unknown> {
    jsonrpc: string;
    id: string;
    result?: ToolCallResult<T> | Record<string, unknown>;
    error?: JsonRpcError;
}
/** One entry of a `tools/list` page. */
export interface ToolDescriptor {
    name: string;
    title?: string;
    description?: string;
    inputSchema?: unknown;
    outputSchema?: unknown;
    annotations?: Record<string, unknown>;
    _meta?: Record<string, unknown>;
}
/** One page of `tools/list`. */
export interface ToolListPage {
    tools: ToolDescriptor[];
    nextCursor?: string;
}
/** Base class for every error this client throws. */
export declare class McpError extends Error {
    constructor(message: string);
}
/** 401 — the caller is not authorised for this tool. */
export declare class McpAuthError extends McpError {
    constructor(message: string);
}
/** Transport or JSON-RPC protocol failure. */
export declare class McpProtocolError extends McpError {
    constructor(message: string);
}
/** The server returned a JSON-RPC error object for the call. */
export declare class McpToolError extends McpError {
    readonly code?: number;
    constructor(message: string, code?: number);
}
/**
 * MRTR (SEP-2322): the server needs answers before it can finish the call.
 * A client cannot invent them, so this is surfaced rather than retried.
 */
export declare class McpInputRequiredError extends McpProtocolError {
    readonly requests: unknown[];
    constructor(message: string, requests?: unknown[]);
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
    headers?: Record<string, string>;
    /** Message carried by `McpAuthError`. */
    unauthorizedMessage?: string;
    /** Optional result validator, e.g. against a declared `outputSchema`. */
    validateResult?: (tool: string, value: unknown) => void;
}
/** The client surface. */
export interface McpClient {
    callTool<T = unknown>(tool: string, args?: Record<string, unknown>): Promise<T>;
    listTools(options?: {
        cursor?: string;
    }): Promise<ToolListPage>;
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
export declare function createMcpClient(options?: McpClientOptions): McpClient;
/**
 * Call one MCP tool over Streamable HTTP using the default client.
 *
 * @param tool Tool name to invoke.
 * @param args Tool arguments.
 * @return The tool's `structuredContent`, or its parsed text content.
 */
export declare function mcpCall<T = unknown>(tool: string, args?: Record<string, unknown>): Promise<T>;
