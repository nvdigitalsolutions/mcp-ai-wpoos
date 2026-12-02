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
const DEFAULT_UNAUTHORIZED_MESSAGE = 'write tools require a manager session — sign in again';
/** Base class for every error this client throws. */
export class McpError extends Error {
    constructor(message) {
        super(message);
        this.name = 'McpError';
    }
}
/** 401 — the caller is not authorised for this tool. */
export class McpAuthError extends McpError {
    constructor(message) {
        super(message);
        this.name = 'McpAuthError';
    }
}
/** Transport or JSON-RPC protocol failure. */
export class McpProtocolError extends McpError {
    constructor(message) {
        super(message);
        this.name = 'McpProtocolError';
    }
}
/** The server returned a JSON-RPC error object for the call. */
export class McpToolError extends McpError {
    code;
    constructor(message, code) {
        super(message);
        this.name = 'McpToolError';
        this.code = code;
    }
}
/**
 * MRTR (SEP-2322): the server needs answers before it can finish the call.
 * A client cannot invent them, so this is surfaced rather than retried.
 */
export class McpInputRequiredError extends McpProtocolError {
    requests;
    constructor(message, requests = []) {
        super(message);
        this.name = 'McpInputRequiredError';
        this.requests = requests;
    }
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
export function createMcpClient(options = {}) {
    const endpoint = options.endpoint ?? DEFAULT_ENDPOINT;
    const protocol = options.protocolVersion ?? DEFAULT_PROTOCOL;
    const extraHeaders = options.headers ?? {};
    const unauthorizedMessage = options.unauthorizedMessage ?? DEFAULT_UNAUTHORIZED_MESSAGE;
    // Injectable so conformance vectors can pin the id and compare a literal
    // body. In production the default is what ships.
    const generateId = options.generateId ?? (() => crypto.randomUUID());
    /**
     * Perform one JSON-RPC request and apply status/error handling.
     *
     * @param method   JSON-RPC method.
     * @param params   Method parameters.
     * @param perCall  Headers specific to this method (`Mcp-Method`/`Mcp-Name`).
     * @return The decoded envelope.
     */
    async function request(method, params, perCall) {
        const doFetch = options.fetch ?? fetch;
        const response = await doFetch(endpoint, {
            method: 'POST',
            headers: {
                ...extraHeaders,
                accept: 'application/json',
                'content-type': 'application/json',
                'MCP-Protocol-Version': protocol,
                ...perCall,
            },
            body: JSON.stringify({
                jsonrpc: '2.0',
                id: generateId(),
                method,
                params,
            }),
            // Only present when the caller asked for it: the default
            // ('same-origin') must stay implicit.
            ...(options.credentials !== undefined
                ? { credentials: options.credentials }
                : {}),
        });
        if (response.status === 401) {
            throw new McpAuthError(unauthorizedMessage);
        }
        if (!response.ok) {
            throw new McpProtocolError(response.statusText || `HTTP ${response.status}`);
        }
        const envelope = (await response.json());
        if (envelope.error) {
            throw new McpToolError(envelope.error.message || 'MCP tool call failed', envelope.error.code);
        }
        return envelope;
    }
    return {
        async callTool(tool, args = {}) {
            const envelope = await request('tools/call', {
                name: tool,
                arguments: args,
                _meta: {
                    'io.modelcontextprotocol/protocolVersion': protocol,
                    'io.modelcontextprotocol/clientCapabilities': {},
                },
            }, { 'Mcp-Method': 'tools/call', 'Mcp-Name': tool });
            const result = envelope.result;
            if (result && result.resultType === 'input_required') {
                throw new McpInputRequiredError('tool requires additional input', Array.isArray(result.requests) ? result.requests : []);
            }
            let value;
            if (result?.structuredContent != null) {
                value = result.structuredContent;
            }
            else {
                const first = result?.content?.[0];
                value =
                    typeof first?.text === 'string'
                        ? JSON.parse(first.text)
                        : result;
            }
            options.validateResult?.(tool, value);
            return value;
        },
        async listTools(listOptions = {}) {
            const envelope = await request('tools/list', {
                ...(listOptions.cursor ? { cursor: listOptions.cursor } : {}),
                _meta: {
                    'io.modelcontextprotocol/protocolVersion': protocol,
                    'io.modelcontextprotocol/clientCapabilities': {},
                },
            }, 
            // `Mcp-Name` is deliberately absent: the spec requires it only
            // on methods that address one resource.
            { 'Mcp-Method': 'tools/list' });
            const page = (envelope.result ?? { tools: [] });
            return {
                tools: Array.isArray(page.tools) ? page.tools : [],
                ...(page.nextCursor ? { nextCursor: page.nextCursor } : {}),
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
export function mcpCall(tool, args = {}) {
    return defaultClient.callTool(tool, args);
}
