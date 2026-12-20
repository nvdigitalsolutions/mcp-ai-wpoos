// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site identity and operational tools: status, preview URL,
 * rebuild trigger, and the token summary.
 */
// ---------------------------------------------------------------------------
// ops.ts — site identity and operational tools (Proposal 182 P0/P1).
//
// site_status returns a reduced projection to anonymous callers and the full
// one to an authenticated principal. preview_url composes a URL only (it
// mints nothing). rebuild_trigger is the one write and is registered only
// when the capability envelope is `write`.
// ---------------------------------------------------------------------------

import type { McpServer } from '@modelcontextprotocol/server';
import { z } from 'zod';
import { getMcpRequestContext } from '../context.js';
import {
	IDEMPOTENT_WRITE_TOOL,
	READ_ONLY_TOOL,
	envValue,
	errorResult,
	fetchJson,
	resolveApiBase,
	siteOrigin,
	text,
} from './util.js';

export interface OpsOptions {
	name: string;
	toolCount: number;
	includeStatus: boolean;
	includePreview: boolean;
	includeRebuild: boolean;
}

export function registerOpsTools(server: McpServer, options: OpsOptions): void {
	if ( options.includeStatus ) {
	server.registerTool(
		'site_status',
		{
			title: 'Storefront status',
			description:
				'Operational status for this forged site: runtime, MCP capability envelope and tool count. Anonymous callers get the public projection; an authenticated caller also gets the build id and CMS contract reachability. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({}),
		},
		async () => {
			const principal = getMcpRequestContext()?.principal;
			const publicPayload = {
				name: options.name,
				runtime: 'managed',
				tool_count: options.toolCount,
			};

			if (!principal || principal.kind === 'anonymous') {
				return text(JSON.stringify(publicPayload, null, 2), publicPayload);
			}

			const base = resolveApiBase();
			let contract: { ok: boolean; status: number | null; message?: string };
			if (!base) {
				contract = { ok: false, status: null, message: 'contract base is not configured' };
			} else {
				try {
					const response = await fetchJson(`${base}/health`, {}, 2000);
					contract = { ok: response.ok, status: response.status };
				} catch (error) {
					contract = { ok: false, status: null, message: (error as Error).message };
				}
			}

			const payload = {
				...publicPayload,
				principal: principal.kind,
				build_id: envValue('NVOOS_BUILD_ID') || null,
				contract,
				rebuild_webhook_configured: Boolean(envValue('NVOOS_REBUILD_WEBHOOK_URL')),
			};
			return text(JSON.stringify(payload, null, 2), payload);
		}
	);
	}

	if ( options.includePreview ) {
	server.registerTool(
		'preview_url',
		{
			title: 'Storefront preview URL',
			description:
				'Compose a URL on this site for a path (path-only input, must start with /). Returns the URL only; it mints no token. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({ path: z.string().min(1).max(500) }),
		},
		async (args) => {
			if (!args.path.startsWith('/')) {
				return errorResult('preview_url requires an absolute path starting with /', {
					error: 'invalid_path',
				});
			}
			const origin = siteOrigin();
			if (!origin) {
				return errorResult('the site origin is not configured (set ASTRO_SITE)', {
					error: 'not_configured',
				});
			}
			const url = origin + args.path;
			return text(JSON.stringify({ url }, null, 2), { url });
		}
	);
	}

	if (!options.includeRebuild) {
		return;
	}

	server.registerTool(
		'rebuild_trigger',
		{
			title: 'Trigger mirror rebuild',
			description:
				'Trigger the mirror rebuild webhook (POST {} to NVOOS_REBUILD_WEBHOOK_URL, optional NVOOS_REBUILD_WEBHOOK_TOKEN as a bearer credential). Write-gated and idempotent.',
			annotations: IDEMPOTENT_WRITE_TOOL,
			inputSchema: z.object({}),
		},
		async () => {
			const webhook = envValue('NVOOS_REBUILD_WEBHOOK_URL');
			if (!webhook) {
				return errorResult('rebuild webhook is not configured (set NVOOS_REBUILD_WEBHOOK_URL)', {
					error: 'not_configured',
				});
			}
			const token = envValue('NVOOS_REBUILD_WEBHOOK_TOKEN');
			let response: Response;
			try {
				response = await fetch(webhook, {
					method: 'POST',
					headers: {
						accept: 'application/json',
						'content-type': 'application/json',
						...(token ? { authorization: `Bearer ${token}` } : {}),
					},
					body: '{}',
					signal: AbortSignal.timeout(10000),
				});
			} catch (error) {
				return errorResult(`rebuild webhook failed: ${(error as Error).message}`, {
					error: 'webhook_error',
				});
			}
			const payload = { ok: response.ok, status: response.status };
			if (!response.ok) {
				return errorResult(`rebuild webhook responded ${response.status}`, {
					...payload,
					error: 'webhook_error',
				});
			}
			return text(JSON.stringify(payload, null, 2), payload);
		}
	);
}
