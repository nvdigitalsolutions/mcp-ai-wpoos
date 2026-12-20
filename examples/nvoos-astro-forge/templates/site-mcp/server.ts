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
	/** Operator kill-switch (Proposal 216): false ⇒ /mcp answers 404. */
	enabled: boolean;
	/** Operator tool allowlist (Proposal 216); empty ⇒ no narrowing. */
	toolsAllowlist: Set<string>;
}

/** Parse a comma-separated allowlist into a set (empty ⇒ no narrowing). */
export function parseToolsAllowlist(value: string | undefined): Set<string> {
	const entries = (value ?? '')
		.split(',')
		.map((entry) => entry.trim())
		.filter(Boolean);
	return new Set(entries);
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
		enabled: (env.NVOOS_MCP_ENABLED ?? '').trim().toLowerCase() !== '0'
			&& (env.NVOOS_MCP_ENABLED ?? '').trim().toLowerCase() !== 'false',
		toolsAllowlist: parseToolsAllowlist(env.NVOOS_MCP_TOOLS),
	};
}

/** The tools this profile exposes to a principal with the given scopes. */
export function toolNamesFor(runtime: SiteMcpRuntime, scopes: ReadonlySet<Scope>): string[] {
	let names = ['site_status'];
	if (scopes.has('mcp:read')) {
		names.push('preview_url', 'eca_list', 'eca_get', 'eca_availability');
		names.push('content_list', 'content_get');
		names.push('tokens_get', 'contrast_check');
	}
	if (scopes.has('mcp:write')) {
		names.push('content_create', 'content_update', 'content_delete', 'rebuild_trigger');
	}
	if (runtime.toolsAllowlist.size > 0) {
		names = names.filter((tool) => runtime.toolsAllowlist.has(tool));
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
	const exposed = new Set(toolNamesFor(resolved, scopes));
	const allow = resolved.toolsAllowlist;
	const allowTool = (name: string): boolean =>
		(allow.size === 0 || allow.has(name)) && exposed.has(name);
	const toolCount = exposed.size;

	registerOpsTools(server, {
		name: resolved.name,
		toolCount,
		includeStatus: allowTool('site_status'),
		includePreview: allowTool('preview_url'),
		includeRebuild: allowTool('rebuild_trigger'),
	});

	if (exposed.has('eca_list') || exposed.has('eca_get') || exposed.has('eca_availability')) {
		registerEcaTools(server, allowTool);
	}
	if (exposed.has('tokens_get') || exposed.has('contrast_check')) {
		registerDesignTools(server, allowTool);
	}

	registerContentTools(server, {
		splitPublish: resolved.splitPublish,
		includeReads: allowTool('content_list') || allowTool('content_get'),
		includeWrites:
			allowTool('content_create') || allowTool('content_update') || allowTool('content_delete'),
		allow: allowTool,
	});

	return server;
}
