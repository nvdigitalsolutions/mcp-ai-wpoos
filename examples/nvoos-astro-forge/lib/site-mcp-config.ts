// SPDX-License-Identifier: MIT
/**
 * @fileoverview Normalizes and validates `deploy.mcp` (Proposal 182).
 *
 * The profile surface is intentionally forgiving (`true` / `"read"` /
 * `"write"` / an options object), but the scaffold must fail closed on
 * configurations that cannot work: a static runtime, a manager-session
 * provider without `/manage`, a write envelope with no write-capable
 * credential, or an incomplete/unsafe OAuth configuration.
 */

import type { ForgeMcp, ForgeMcpOAuth } from './types.ts';

export interface NormalizedSiteMcpOAuth {
	issuer: string;
	jwksUri: string;
	audience: string;
	algorithms: string[];
}

export interface NormalizedSiteMcp {
	enabled: boolean;
	access: 'read' | 'write';
	reads: 'public' | 'auth';
	splitPublish: boolean;
	auth: {
		siteToken: boolean;
		managerSession: boolean;
		oauth: NormalizedSiteMcpOAuth | false;
	};
	/** Operator tool allowlist (Proposal 216); empty ⇒ no narrowing. */
	tools: string[];
}

export interface SiteMcpContext {
	/** `deploy.publicOrigin` (or the profile URL) with no trailing slash. */
	publicOrigin: string;
	/** `deploy.manage === true`. */
	manage: boolean;
}

const DEFAULT_ALGORITHMS = ['RS256', 'ES256'];

function trimBase(value: string): string {
	return value.replace(/\/+$/, '');
}

function isHttpsUrl(value: string): boolean {
	try {
		return new URL(value).protocol === 'https:';
	} catch {
		return false;
	}
}

function normalizeOAuth(
	oauth: ForgeMcpOAuth,
	context: SiteMcpContext
): NormalizedSiteMcpOAuth {
	if (!oauth || typeof oauth !== 'object') {
		throw new Error('deploy.mcp.auth.oauth must be an object with issuer and jwksUri.');
	}
	const issuer = (oauth.issuer ?? '').trim();
	const jwksUri = (oauth.jwksUri ?? '').trim();
	if (!isHttpsUrl(issuer)) {
		throw new Error('deploy.mcp.auth.oauth.issuer must be an https URL.');
	}
	if (!isHttpsUrl(jwksUri)) {
		throw new Error('deploy.mcp.auth.oauth.jwksUri must be an https URL.');
	}

	const audience = (oauth.audience ?? '').trim() || `${context.publicOrigin}/mcp`;
	if (!isHttpsUrl(audience)) {
		throw new Error(
			'deploy.mcp.auth.oauth.audience must be an https resource identifier (the site MCP audience).'
		);
	}
	const expected = `${context.publicOrigin}/mcp`;
	if (audience !== expected) {
		throw new Error(
			`deploy.mcp.auth.oauth.audience must equal the site MCP resource identifier "${expected}" — a token minted for another audience is rejected (RFC 9068).`
		);
	}

	const algorithms = (oauth.algorithms ?? DEFAULT_ALGORITHMS)
		.map((entry) => String(entry).trim())
		.filter(Boolean);
	if (algorithms.length === 0) {
		throw new Error('deploy.mcp.auth.oauth.algorithms must contain at least one algorithm.');
	}
	for (const algorithm of algorithms) {
		if (algorithm.toLowerCase() === 'none' || /^HS/i.test(algorithm)) {
			throw new Error(
				`deploy.mcp.auth.oauth.algorithms: "${algorithm}" is not allowed (JWT alg confusion; RFC 8725).`
			);
		}
	}

	return { issuer, jwksUri, audience, algorithms };
}

/**
 * Resolve `deploy.mcp` into the effective configuration.
 *
 * Throws an actionable error for a configuration the scaffold cannot honour.
 */
export function normalizeSiteMcp(
	value: ForgeMcp | undefined,
	context: SiteMcpContext
): NormalizedSiteMcp {
	const disabled: NormalizedSiteMcp = {
		enabled: false,
		access: 'read',
		reads: 'public',
		splitPublish: false,
		auth: { siteToken: false, managerSession: false, oauth: false },
		tools: [],
	};

	if (value === undefined || value === false) {
		return disabled;
	}

	let access: 'read' | 'write' = 'read';
	let reads: 'public' | 'auth' = 'public';
	let splitPublish = false;
	let siteToken = true;
	let managerSession = context.manage;
	let oauth: ForgeMcpOAuth | false = false;
	let tools: string[] = [];

	if (value === true || value === 'read' || value === 'write') {
		access = value === 'write' ? 'write' : 'read';
	} else if (typeof value === 'object') {
		access = value.access ?? 'read';
		reads = value.reads ?? 'public';
		splitPublish = value.splitPublish === true;
		siteToken = value.auth?.siteToken !== false;
		managerSession = value.auth?.managerSession ?? context.manage;
		oauth = value.auth?.oauth ?? false;
		if (value.tools !== undefined) {
			if (!Array.isArray(value.tools)) {
				throw new Error('deploy.mcp.tools must be an array of tool names.');
			}
			tools = value.tools
				.map((tool) => (typeof tool === 'string' ? tool.trim() : ''))
				.filter(Boolean);
		}
	} else {
		throw new Error('deploy.mcp must be false, true, "read", "write", or an options object.');
	}

	if (access !== 'read' && access !== 'write') {
		throw new Error('deploy.mcp.access must be "read" or "write".');
	}
	if (reads !== 'public' && reads !== 'auth') {
		throw new Error('deploy.mcp.reads must be "public" or "auth".');
	}
	if (managerSession && !context.manage) {
		throw new Error(
			'deploy.mcp.auth.managerSession requires deploy.manage: true — the /manage page is what mints the session.'
		);
	}

	const oauthConfig = oauth ? normalizeOAuth(oauth, context) : false;

	// Fail closed on a configuration with no way in (or no way to write).
	if (!siteToken && !managerSession && !oauthConfig) {
		throw new Error(
			'deploy.mcp enables no credential provider — turn on auth.siteToken, auth.managerSession, or auth.oauth.'
		);
	}
	if (access === 'write' && !siteToken && !managerSession && !oauthConfig) {
		throw new Error('deploy.mcp.access: "write" needs at least one write-capable credential provider.');
	}
	if (reads === 'auth' && !siteToken && !managerSession && !oauthConfig) {
		throw new Error('deploy.mcp.reads: "auth" needs at least one credential provider.');
	}

	return {
		enabled: true,
		access,
		reads,
		splitPublish,
		auth: {
			siteToken,
			managerSession,
			oauth: oauthConfig,
		},
		tools,
	};
}

/** The env lines the operator must set in Velocity for a given configuration. */
export function siteMcpEnvNotes(config: NormalizedSiteMcp, publicOrigin: string): string[] {
	if (!config.enabled) {
		return [];
	}
	const lines = [
		`NVOOS_MCP_ACCESS=${config.access}`,
		`NVOOS_MCP_READS=${config.reads}`,
		config.splitPublish ? 'NVOOS_MCP_SPLIT_PUBLISH=1' : '',
		config.tools.length > 0 ? `NVOOS_MCP_TOOLS=${config.tools.join(',')}` : '',
		config.auth.siteToken
			? 'NVOOS_MCP_TOKENS=<id>:<sha256hex>   # forge mcp-token --site <name>'
			: '',
		config.auth.managerSession ? 'NVOOS_MCP_AUTH_MANAGER=1' : '',
		`NVOOS_MCP_HOSTS=${trimBase(publicOrigin).replace(/^https?:\/\//, '')}`,
		`NVOOS_MCP_ORIGINS=${trimBase(publicOrigin)}`,
		config.auth.oauth
			? `NVOOS_MCP_OAUTH_ISSUER=${config.auth.oauth.issuer}`
			: '',
		config.auth.oauth ? `NVOOS_MCP_OAUTH_JWKS_URI=${config.auth.oauth.jwksUri}` : '',
		config.auth.oauth ? `NVOOS_MCP_OAUTH_AUDIENCE=${config.auth.oauth.audience}` : '',
	];
	return lines.filter((line) => line !== '');
}
