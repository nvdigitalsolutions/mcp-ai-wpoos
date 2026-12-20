// SPDX-License-Identifier: MIT
/**
 * @fileoverview The fail-closed /mcp request pipeline for a forged managed
 * site: rate limit, Host, Origin, credentials, then the MCP SDK.
 */
// ---------------------------------------------------------------------------
// bff.ts — the Streamable HTTP mount for a forged managed site (Proposal 182).
//
// Pipeline order (each step fails closed):
//   rate limit → Host → Origin → credential resolution → scope check → SDK
//
// The PRM document (RFC 9728) is served by a separate handler on the
// path-inserted well-known URL, only when direct OAuth is configured.
// ---------------------------------------------------------------------------

import { createMcpHandler } from '@modelcontextprotocol/server';
import { hostHeaderValidation, originValidation, toNodeHandler } from '@modelcontextprotocol/node';
import type { IncomingMessage, ServerResponse } from 'node:http';
import { buildServer, runtimeFromEnv, type SiteMcpRuntime } from './server.js';
import { firstHeaderValue } from './auth.js';
import { mcpRequestContext } from './context.js';
import { createRateLimiter } from './ratelimit.js';
import {
	parseSiteTokenRecords,
	resolvePrincipal,
	type CredentialPolicy,
} from './auth/credentials.js';
import { createOAuthVerifier, oauthConfigFromEnv, prmUrlFor } from './auth/oauth.js';
import { buildBearerChallenge, createPrmHandler, type PrmConfig } from './auth/prm.js';
import { TOOL_SCOPES, type Scope } from './tools/scopes.js';

type McpEnv = Record<string, string | undefined>;

interface JsonRpcBody {
	method?: unknown;
	params?: { name?: unknown; uri?: unknown };
}

function trimBase(value: string): string {
	return value.replace(/\/+$/, '');
}

function hostFromSite(env: McpEnv): string {
	try {
		return new URL(trimBase(env.ASTRO_SITE ?? '')).hostname.toLowerCase();
	} catch {
		return '';
	}
}

function allowedHosts(env: McpEnv): string[] {
	const hosts = (env.NVOOS_MCP_HOSTS ?? '')
		.split(',')
		.map((entry) => entry.trim().toLowerCase())
		.filter(Boolean);
	const siteHost = hostFromSite(env);
	if (siteHost && !hosts.includes(siteHost)) {
		hosts.push(siteHost);
	}
	for (const fallback of ['localhost', '127.0.0.1', '[::1]']) {
		if (!hosts.includes(fallback)) {
			hosts.push(fallback);
		}
	}
	return hosts;
}

function allowedOrigins(env: McpEnv): string[] {
	const origins = (env.NVOOS_MCP_ORIGINS ?? '')
		.split(',')
		.map((entry) => entry.trim())
		.filter(Boolean);
	const site = trimBase(env.ASTRO_SITE ?? '');
	if (site) {
		try {
			const origin = new URL(site).origin;
			if (!origins.includes(origin)) {
				origins.push(origin);
			}
		} catch {
			// Ignore a malformed ASTRO_SITE; host validation still fails closed.
		}
	}
	return origins;
}

async function readBody(req: IncomingMessage): Promise<unknown> {
	if (req.method !== 'POST' && req.method !== 'PUT') {
		return undefined;
	}
	const chunks: Buffer[] = [];
	for await (const chunk of req) {
		chunks.push(chunk as Buffer);
	}
	const raw = Buffer.concat(chunks).toString('utf8');
	if (!raw) {
		return undefined;
	}
	try {
		return JSON.parse(raw);
	} catch {
		return undefined;
	}
}

const DEFAULT_RATE_MAX = 120;
const DEFAULT_RATE_WINDOW_MS = 60000;
const DEFAULT_WRITE_RATE_MAX = 30;

function positiveInt(value: string | undefined, fallback: number): number {
	const parsed = Number.parseInt(value ?? '', 10);
	return Number.isInteger(parsed) && parsed > 0 ? parsed : fallback;
}

function methodOf(body: unknown): string {
	return typeof (body as JsonRpcBody | null)?.method === 'string'
		? String((body as JsonRpcBody).method)
		: '';
}

function toolNameOf(body: unknown): string {
	const name = (body as JsonRpcBody | null)?.params?.name;
	return typeof name === 'string' ? name : '';
}

function requiredScopeFor(body: unknown, runtime: SiteMcpRuntime): Scope | null {
	const method = methodOf(body);
	if (method === 'tools/list') {
		return runtime.reads === 'auth' ? 'mcp:read' : null;
	}
	if (method === 'tools/call') {
		const name = toolNameOf(body);
		if (name && Object.prototype.hasOwnProperty.call(TOOL_SCOPES, name)) {
			return TOOL_SCOPES[name];
		}
		return runtime.reads === 'auth' ? 'mcp:read' : null;
	}
	return null;
}

function isWriteCall(body: unknown): boolean {
	return methodOf(body) === 'tools/call' && TOOL_SCOPES[toolNameOf(body)] === 'mcp:write';
}

function isSameOrigin(req: IncomingMessage): boolean {
	const origin = firstHeaderValue(req.headers.origin);
	if (!origin) {
		return false;
	}
	try {
		const originHost = new URL(origin).hostname.toLowerCase();
		const host = (firstHeaderValue(req.headers.host) ?? '').split(':')[0].toLowerCase();
		return originHost === host;
	} catch {
		return false;
	}
}

function requestOrigin(req: IncomingMessage): string | undefined {
	const host = firstHeaderValue(req.headers.host);
	if (!host) {
		return undefined;
	}
	const forwarded = firstHeaderValue(req.headers['x-forwarded-proto']);
	const encrypted = (req.socket as { encrypted?: boolean }).encrypted === true;
	const proto = (forwarded ? forwarded.split(',')[0].trim().toLowerCase() : '') || (encrypted ? 'https' : 'http');
	try {
		return new URL(`${proto}://${host}`).origin;
	} catch {
		return undefined;
	}
}

function jsonRpcError(
	res: ServerResponse,
	status: number,
	code: number,
	message: string,
	headers: Record<string, string> = {}
): void {
	if (!res.headersSent) {
		res.writeHead(status, {
			'content-type': 'application/json; charset=utf-8',
			'cache-control': 'no-store',
			...headers,
		});
	}
	res.end(JSON.stringify({ jsonrpc: '2.0', error: { code, message }, id: null }));
}

function rateLimited(res: ServerResponse, retryAfterSeconds: number): void {
	res.setHeader('retry-after', String(Math.max(1, retryAfterSeconds)));
	jsonRpcError(res, 429, -32029, 'rate limit exceeded');
}

/** Build the `{ handler, prm? }` pair mounted at /mcp. */
export function createSiteMcp(env: McpEnv = process.env) {
	// Snapshot at construction: callers may mutate process.env after boot.
	const effectiveEnv: McpEnv = { ...env };
	const runtime = runtimeFromEnv(effectiveEnv);
	const allowlist = runtime.toolsAllowlist;
	const enabled = runtime.enabled;

	const oauthConfig = oauthConfigFromEnv(effectiveEnv);
	if (oauthConfig.error) {
		console.error(`[mcp] OAuth disabled: ${oauthConfig.error}`);
	}

	const tokenRecords = parseSiteTokenRecords(
		effectiveEnv.NVOOS_MCP_TOKENS,
		runtime.envelope,
		effectiveEnv.NVOOS_MCP_TOKEN
	);

	const policy: CredentialPolicy = {
		reads: runtime.reads,
		siteToken: tokenRecords.length > 0,
		managerSession:
			effectiveEnv.NVOOS_MCP_AUTH_MANAGER === '1' && Boolean(effectiveEnv.NVOOS_SSR_API_ORIGIN),
		managerBase: effectiveEnv.NVOOS_SSR_API_ORIGIN,
		oauth: oauthConfig.config ? createOAuthVerifier(oauthConfig.config) : undefined,
		envelope: runtime.envelope,
		tokenRecords,
		splitPublish: runtime.splitPublish,
	};

	const prmConfig: PrmConfig | undefined = oauthConfig.config
		? {
				resource: oauthConfig.config.audience,
				issuer: oauthConfig.config.issuer,
				scopes: [...runtime.envelope],
				resourceName: `${runtime.name} MCP`,
				documentation: effectiveEnv.NVOOS_MCP_DOCS_URL,
				cacheMaxAgeSeconds: positiveInt(effectiveEnv.NVOOS_MCP_PRM_CACHE_MAX_AGE, 300),
			}
		: undefined;
	const prm = prmConfig ? createPrmHandler(prmConfig) : undefined;
	const metadataUrl = oauthConfig.config ? prmUrlFor(oauthConfig.config.audience) : undefined;

	const handler = createMcpHandler(() => buildServer(runtime), {
		legacy: 'stateless',
		onerror: (error) => {
			console.error('[mcp] handler error:', error.message);
		},
	});
	const nodeHandler = toNodeHandler(handler);
	const validateHost = hostHeaderValidation(allowedHosts(effectiveEnv));
	const validateOrigin = originValidation(allowedOrigins(effectiveEnv));

	const preAuthLimiter = createRateLimiter({
		max: positiveInt(effectiveEnv.NVOOS_MCP_RATE_MAX, DEFAULT_RATE_MAX),
		windowMs: positiveInt(effectiveEnv.NVOOS_MCP_RATE_WINDOW_MS, DEFAULT_RATE_WINDOW_MS),
	});
	const writeLimiter = createRateLimiter({
		max: positiveInt(effectiveEnv.NVOOS_MCP_WRITE_RATE_MAX, DEFAULT_WRITE_RATE_MAX),
		windowMs: positiveInt(effectiveEnv.NVOOS_MCP_WRITE_RATE_WINDOW_MS, DEFAULT_RATE_WINDOW_MS),
	});
	const retryAfter = Math.ceil(
		positiveInt(effectiveEnv.NVOOS_MCP_RATE_WINDOW_MS, DEFAULT_RATE_WINDOW_MS) / 1000
	);

	const runHandler = async (req: IncomingMessage, res: ServerResponse): Promise<void> => {
		if (!enabled) {
			// Operator kill-switch (Proposal 216): the route is not advertised
			// or served — 404 with an empty body, before rate limit or auth.
			if (!res.headersSent) {
				res.writeHead(404, { 'cache-control': 'no-store' });
			}
			res.end();
			return;
		}
		const ip = req.socket.remoteAddress ?? 'unknown';

		if (!preAuthLimiter.allow(ip)) {
			rateLimited(res, retryAfter);
			return;
		}
		if (!validateHost(req, res)) {
			return;
		}
		if (!isSameOrigin(req) && !validateOrigin(req, res)) {
			return;
		}

		const body = await readBody(req);
		const requiredScope = requiredScopeFor(body, runtime);
		const auth = await resolvePrincipal({
			headers: req.headers,
			policy,
			requiredScope,
		});

		if (!auth.ok) {
			const challenge = buildBearerChallenge({
				scope: requiredScope,
				error: auth.credentialed ? auth.error : undefined,
				resourceMetadata: metadataUrl,
			});
			jsonRpcError(res, auth.status, -32001, auth.message, {
				'www-authenticate': challenge,
			});
			return;
		}

		if (methodOf(body) === 'tools/call' && allowlist.size > 0) {
			const name = toolNameOf(body);
			if (name && !allowlist.has(name)) {
				// Unknown tool contract (Proposal 182 §4.4): a valid, scope-satisfying
				// principal gets a JSON-RPC error at HTTP 200. The allowlist narrows
				// but never widens — auth and scope checks above still ran first.
				jsonRpcError(res, 200, -32601, 'unknown tool');
				return;
			}
		}

		if (isWriteCall(body)) {
			const key = `${auth.principal.kind}:${auth.principal.id}:${ip}`;
			if (!writeLimiter.allow(key)) {
				rateLimited(res, retryAfter);
				return;
			}
			console.log(
				'[mcp] audit ' +
					JSON.stringify({
						tool: toolNameOf(body),
						principal: auth.principal.kind,
						id: auth.principal.id,
						client_id: auth.principal.clientId,
						jti: auth.principal.jti,
						ip,
					})
			);
		}

		res.setHeader('cache-control', 'no-store');
		res.setHeader('x-accel-buffering', 'no');
		await mcpRequestContext.run(
			{
				cookie: firstHeaderValue(req.headers.cookie),
				origin: requestOrigin(req),
				env: effectiveEnv,
				principal: auth.principal,
			},
			() => nodeHandler(req, res, body)
		);
	};

	return { handler: runHandler, prm: enabled ? prm : undefined };
}
