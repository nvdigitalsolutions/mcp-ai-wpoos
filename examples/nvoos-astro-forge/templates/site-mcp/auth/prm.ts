// SPDX-License-Identifier: MIT
/**
 * @fileoverview RFC 9728 protected-resource metadata and the RFC 6750
 * bearer challenge for the site MCP endpoint.
 */
// ---------------------------------------------------------------------------
// prm.ts — OAuth 2.0 Protected Resource Metadata (RFC 9728) + the
// WWW-Authenticate challenge builder (RFC 6750 / RFC 9728 §5).
//
// The document is served at the path-inserted well-known URL derived from the
// audience: https://site.example/mcp →
// https://site.example/.well-known/oauth-protected-resource/mcp
// ---------------------------------------------------------------------------

import type { IncomingMessage, ServerResponse } from 'node:http';
import { prmUrlFor } from './oauth.js';

export interface PrmConfig {
	resource: string;
	issuer: string;
	scopes: string[];
	resourceName?: string;
	documentation?: string;
	cacheMaxAgeSeconds?: number;
}

export interface ProtectedResourceMetadata {
	resource: string;
	authorization_servers: string[];
	scopes_supported: string[];
	bearer_methods_supported: string[];
	resource_name?: string;
	resource_documentation?: string;
}

export function buildPrm(config: PrmConfig): ProtectedResourceMetadata {
	const doc: ProtectedResourceMetadata = {
		resource: config.resource,
		authorization_servers: [config.issuer],
		scopes_supported: config.scopes,
		bearer_methods_supported: ['header'],
	};
	if (config.resourceName) {
		doc.resource_name = config.resourceName;
	}
	if (config.documentation) {
		doc.resource_documentation = config.documentation;
	}
	return doc;
}

/** The PRM URL the challenge advertises, derived from the audience. */
export function resourceMetadataUrl(audience: string): string {
	return prmUrlFor(audience);
}

/**
 * Build a Bearer challenge.
 *
 * Per RFC 6750 §3.1 the `error` attribute is omitted when no credential was
 * presented; when one was presented and rejected, `invalid_token` is named.
 * `resource_metadata` is included only when direct OAuth is enabled.
 */
export function buildBearerChallenge(options: {
	scope?: string | null;
	error?: 'invalid_token' | 'insufficient_scope';
	resourceMetadata?: string;
}): string {
	const parts = ['Bearer realm="site-mcp"'];
	if (options.resourceMetadata) {
		parts.push(`resource_metadata="${options.resourceMetadata}"`);
	}
	if (options.scope) {
		parts.push(`scope="${options.scope}"`);
	}
	if (options.error) {
		parts.push(`error="${options.error}"`);
	}
	return parts.join(', ');
}

/** Serve the PRM document (GET/HEAD only). */
export function createPrmHandler(config: PrmConfig) {
	const body = JSON.stringify(buildPrm(config));
	const maxAge = Math.max(0, config.cacheMaxAgeSeconds ?? 300);

	return (req: IncomingMessage, res: ServerResponse): void => {
		if (req.method !== 'GET' && req.method !== 'HEAD') {
			res.statusCode = 405;
			res.setHeader('allow', 'GET, HEAD');
			res.setHeader('cache-control', 'no-store');
			res.end();
			return;
		}
		res.statusCode = 200;
		res.setHeader('content-type', 'application/json; charset=utf-8');
		res.setHeader('content-length', String(Buffer.byteLength(body)));
		res.setHeader('cache-control', `public, max-age=${maxAge}`);
		res.end(req.method === 'HEAD' ? undefined : body);
	};
}
