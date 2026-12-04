// SPDX-License-Identifier: MIT
/**
 * @fileoverview The scope-filtered forged-site MCP registry: tool
 * definitions, annotation presets, and the per-principal filter.
 */
// ---------------------------------------------------------------------------
// server.ts — the forged-site MCP registry (Proposal 182).
//
// One server per request (the SDK's stateless model). The principal comes
// from the per-request context, so tools/list is filtered by the caller's
// scopes — the spec explicitly allows the tool set to vary by authorization.
// ---------------------------------------------------------------------------

import { McpServer } from '@modelcontextprotocol/server';
import { getMcpRequestContext } from './context.js';
import { envelopeScopes, type Scope } from './tools/scopes.js';
import { registerEcaTools } from './tools/eca.js';
import { registerOpsTools } from './tools/ops.js';
import { registerContentTools } from './tools/content.js';
import { registerDesignTools } from './tools/design.js';

export const SERVER_NAME = 'nvoos-site-mcp';
export const SERVER_VERSION = '1.0.0';

export interface SiteMcpRuntime {
	name: string;
	access: 'read' | 'write';
	reads: 'public' | 'auth';
	splitPublish: boolean;
	envelope: Set<Scope>;
}

function trimBase(value: string): string {
	return value.replace(/\/+$/, '');
}

/** Resolve the runtime envelope from env (shared by HTTP and stdio). */
export function runtimeFromEnv(env: Record<string, string | undefined>): SiteMcpRuntime {
	const access = env.NVOOS_MCP_ACCESS === 'write' ? 'write' : 'read';
	const reads = env.NVOOS_MCP_READS === 'auth' ? 'auth' : 'public';
	const splitPublish = env.NVOOS_MCP_SPLIT_PUBLISH === '1';

	let name = (env.NVOOS_SITE_NAME ?? '').trim();
	if (!name) {
		try {
			name = new URL(trimBase(env.ASTRO_SITE ?? '')).hostname;
		} catch {
			name = '';
		}
	}

	return {
		name: name || 'forged site',
		access,
		reads,
		splitPublish,
		envelope: new Set(envelopeScopes(access, splitPublish)),
	};
}

/** The tools this profile exposes to a principal with the given scopes. */
export function toolNamesFor(runtime: SiteMcpRuntime, scopes: ReadonlySet<Scope>): string[] {
	const names = ['site_status'];
	if (scopes.has('mcp:read')) {
		names.push('preview_url', 'eca_list', 'eca_get', 'eca_availability');
		names.push('content_list', 'content_get');
		names.push('tokens_get', 'contrast_check');
	}
	if (scopes.has('mcp:write')) {
		names.push('content_create', 'content_update', 'content_delete', 'rebuild_trigger');
	}
	return names;
}

/**
 * Build the registry for the current request.
 *
 * `runtime` may be omitted (stdio/local): it is then derived from env and the
 * absent principal is treated as the local operator (full envelope).
 */
export function buildServer(runtime?: SiteMcpRuntime): McpServer {
	const context = getMcpRequestContext();
	const resolved = runtime ?? runtimeFromEnv(context?.env ?? process.env);
	const principal = context?.principal ?? {
		kind: 'anonymous' as const,
		id: 'stdio',
		scopes: new Set(resolved.envelope),
	};

	const server = new McpServer({ name: SERVER_NAME, version: SERVER_VERSION });
	const scopes = principal.scopes;
	const toolCount = toolNamesFor(resolved, scopes).length;

	registerOpsTools(server, {
		name: resolved.name,
		toolCount,
		includePreview: scopes.has('mcp:read'),
		includeRebuild: scopes.has('mcp:write'),
	});

	if (scopes.has('mcp:read')) {
		registerEcaTools(server);
		registerDesignTools(server);
	}

	registerContentTools(server, {
		splitPublish: resolved.splitPublish,
		includeReads: scopes.has('mcp:read'),
		includeWrites: scopes.has('mcp:write'),
	});

	return server;
}
