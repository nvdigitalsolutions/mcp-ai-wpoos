// SPDX-License-Identifier: MIT
/**
 * @fileoverview Per-request ambient context for the site MCP tool handlers,
 * carried through the async call chain without globals.
 */
// ---------------------------------------------------------------------------
// context.ts — per-request ambient context for the site MCP tool handlers.
//
// AsyncLocalStorage carries the inbound cookie, the serving env and the
// resolved principal across async boundaries. The BFF wraps every /mcp
// request; the stdio entry wraps the connect call. (Ported from velocity's
// context.ts; `principal` is the site-MCP addition.)
// ---------------------------------------------------------------------------

import { AsyncLocalStorage } from 'node:async_hooks';
import type { Principal } from './auth/credentials.js';

export interface McpRequestContext {
	cookie?: string;
	/** The inbound request origin (scheme + Host), set by the BFF; absent in stdio mode. */
	origin?: string;
	env: Record<string, string | undefined>;
	/** The resolved credential for this request (absent in stdio mode). */
	principal?: Principal;
}

export const mcpRequestContext = new AsyncLocalStorage<McpRequestContext>();

export function getMcpRequestContext(): McpRequestContext | undefined {
	return mcpRequestContext.getStore();
}
