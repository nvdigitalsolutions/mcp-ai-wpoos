// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// server.ts — nvoos-astro-mcp registry factory (Proposal 095 §3.3).
// One McpServer per connection (the SDK's per-request model for HTTP); the
// token state lives in the process-wide designService singleton.
// ---------------------------------------------------------------------------

import { McpServer } from '@modelcontextprotocol/server';
import { registerDesignTools, designService } from './tools/design';
import { registerCmsTools } from './tools/cms';
import { registerContentTools } from './tools/content';
import { registerShopTools } from './tools/shop';
import { registerOpsTools } from './tools/ops';
import { APP_VERSION } from '../src/lib/version';
import type { TokenService } from '../src/lib/tokens/service';

export const SERVER_NAME = 'nvoos-astro-mcp';
export const SERVER_VERSION = APP_VERSION;

/** Parse the operator tool allowlist (empty ⇒ no narrowing). */
export function parseToolsAllowlist(value: string | undefined): Set<string> {
	return new Set(
		(value ?? '')
			.split(',')
			.map((entry) => entry.trim())
			.filter(Boolean)
	);
}

/** Operator kill-switch: unset or anything other than 0/false ⇒ enabled. */
export function isEnabled(value: string | undefined): boolean {
	const normalized = (value ?? '').trim().toLowerCase();
	return normalized !== '0' && normalized !== 'false';
}

/**
 * Wrap the server so registrars only register tools the allowlist permits.
 * Empty allowlist ⇒ registrar sees the real server unchanged.
 */
function withAllowlist(server: McpServer, allowlist: ReadonlySet<string>): McpServer {
	if (allowlist.size === 0) {
		return server;
	}
	return new Proxy(server, {
		get(target, prop, receiver) {
			if (prop === 'registerTool') {
				return (name: string, ...rest: unknown[]) => {
					if (!allowlist.has(name)) {
						return undefined;
					}
					return (target.registerTool as (...args: unknown[]) => unknown)(name, ...rest);
				};
			}
			const value = Reflect.get(target, prop, receiver);
			return typeof value === 'function' ? value.bind(target) : value;
		},
	});
}

export function buildServer(
	service: TokenService = designService,
	allowlist: ReadonlySet<string> = new Set()
): McpServer {
	const server = withAllowlist(
		new McpServer({ name: SERVER_NAME, version: SERVER_VERSION }),
		allowlist
	);
	registerDesignTools(server, service);
	registerCmsTools(server);
	registerContentTools(server);
	registerShopTools(server);
	registerOpsTools(server, service);
	return server;
}
