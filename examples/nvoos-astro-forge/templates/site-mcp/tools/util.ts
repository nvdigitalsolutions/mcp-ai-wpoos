// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shared MCP tool helpers and annotation presets, kept
 * byte-compatible with the velocity runtime.
 */
// ---------------------------------------------------------------------------
// util.ts — shared MCP tool helpers for a forged managed site (Proposal 182).
//
// The annotation presets are byte-compatible with the velocity storefront's
// tools/util.ts (the parity gate compares the preset sets). The base
// resolvers differ: a forged site talks to its own BFF (/api) or the CMS
// origin directly, not to velocity's commerce client.
// ---------------------------------------------------------------------------

import type { ToolAnnotations } from '@modelcontextprotocol/server';
import { getMcpRequestContext } from '../context.js';

/**
 * Tool annotation presets (MCP spec tool annotations).
 *
 * The spec defaults are deliberately pessimistic (readOnlyHint false,
 * destructiveHint true), so every tool declares its hints explicitly —
 * clients gate read-only mode on these.
 */
export const READ_ONLY_TOOL: ToolAnnotations = {
	readOnlyHint: true,
	destructiveHint: false,
	idempotentHint: false,
	openWorldHint: false,
};
export const OPEN_WORLD_READ_TOOL: ToolAnnotations = {
	readOnlyHint: true,
	destructiveHint: false,
	idempotentHint: false,
	openWorldHint: true,
};
export const OPEN_WORLD_WRITE_TOOL: ToolAnnotations = {
	readOnlyHint: false,
	destructiveHint: false,
	idempotentHint: false,
	openWorldHint: true,
};
export const WRITE_TOOL: ToolAnnotations = {
	readOnlyHint: false,
	destructiveHint: false,
	idempotentHint: false,
	openWorldHint: false,
};
export const IDEMPOTENT_WRITE_TOOL: ToolAnnotations = {
	readOnlyHint: false,
	destructiveHint: false,
	idempotentHint: true,
	openWorldHint: false,
};
export const DESTRUCTIVE_WRITE_TOOL: ToolAnnotations = {
	readOnlyHint: false,
	destructiveHint: true,
	idempotentHint: false,
	openWorldHint: false,
};

/** Text tool result — plain-text content plus an optional structured payload. */
export function text(content: string, structured?: unknown) {
	return {
		content: [{ type: 'text' as const, text: content }],
		...(structured !== undefined ? { structuredContent: structured } : {}),
	};
}

/** Typed error tool result — isError: true so the SDK flags the call. */
export function errorResult(message: string, structured?: unknown) {
	return { ...text(message, structured), isError: true };
}

/** One env key from the per-request context (process.env in stdio mode). */
export function envValue(key: string): string | undefined {
	const ctx = getMcpRequestContext();
	return ctx ? ctx.env[key] : process.env[key];
}

function trimBase(value: string): string {
	return value.replace(/\/+$/, '');
}

/**
 * Resolve the CMS content contract base for content_* tool calls.
 *
 * Precedence: NVOOS_API_BASE (a full contract base), NVOOS_SSR_API_ORIGIN
 * (the site's own /api BFF, seeded by the front controller), then
 * NVOOS_TARGET_SITE + the nvoos-commerce/v1 path. Null when none is set.
 */
export function resolveApiBase(): string | null {
	const explicit = envValue('NVOOS_API_BASE');
	if (explicit) {
		return trimBase(explicit);
	}
	const ssrOrigin = envValue('NVOOS_SSR_API_ORIGIN');
	if (ssrOrigin) {
		return trimBase(ssrOrigin);
	}
	const target = envValue('NVOOS_TARGET_SITE');
	return target ? `${trimBase(target)}/wp-json/nvoos-commerce/v1` : null;
}

/** The WordPress origin (public REST reads such as the ECA catalogue). */
export function resolveCmsBase(): string | null {
	const target = envValue('NVOOS_TARGET_SITE') || envValue('NVOOS_CMS_BASE');
	return target ? trimBase(target) : null;
}

/** The site's own public origin (preview URLs, status). */
export function siteOrigin(): string {
	const origin =
		envValue('NVOOS_SITE_ORIGIN') || envValue('NVOOS_PUBLIC_ORIGIN') || envValue('ASTRO_SITE') || '';
	try {
		return trimBase(new URL(origin).origin);
	} catch {
		return '';
	}
}

/** JSON fetch with a bounded timeout; throws on transport failure. */
export async function fetchJson(
	url: string,
	init: RequestInit = {},
	timeoutMs = 5000
): Promise<Response> {
	return fetch(url, {
		...init,
		headers: {
			accept: 'application/json',
			...(init.headers ?? {}),
		},
		signal: AbortSignal.timeout(timeoutMs),
	});
}
