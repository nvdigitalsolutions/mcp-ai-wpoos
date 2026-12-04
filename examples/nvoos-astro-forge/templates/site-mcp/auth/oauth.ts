// SPDX-License-Identifier: MIT
/**
 * @fileoverview OAuth 2.1 access-token verification (RFC 9068) against the
 * issuer JWKS, with the algorithm allowlist and clock-skew rules.
 */
// ---------------------------------------------------------------------------
// oauth.ts — OAuth 2.1 JWT access-token verification (RFC 9068 / RFC 8725).
//
// A forged site is an OAuth **resource server** only when it is configured
// with its own audience (`<origin>/mcp`). The token must be an access token
// (`typ: at+jwt`) issued by the configured issuer for THIS resource; a token
// minted for the NV oOS gateway is rejected by design (no token passthrough).
// ---------------------------------------------------------------------------

import { createRemoteJWKSet, jwtVerify, type JWTVerifyGetKey } from 'jose';
import { parseScopes, type Scope } from '../tools/scopes.js';

export interface OAuthConfig {
	issuer: string;
	jwksUri: string;
	audience: string;
	algorithms: string[];
	clockToleranceSeconds: number;
}

export interface OAuthIdentity {
	sub: string;
	scopes: Scope[];
	clientId?: string;
	jti?: string;
	audience?: string | string[];
	issuer?: string;
}

export type OAuthResult =
	| { ok: true; identity: OAuthIdentity }
	| { ok: false; reason: string };

export type OAuthVerifier = (token: string) => Promise<OAuthResult>;

const DEFAULT_ALGORITHMS = ['RS256', 'ES256'];
const DEFAULT_CLOCK_TOLERANCE = 60;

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

/**
 * Read the OAuth configuration from env.
 *
 * Absent (no issuer and no aud/jwks) = OAuth off. Partially configured or
 * unsafe (http JWKS, `none`/HMAC algorithms) = an error the caller logs and
 * treats as OAuth-off (fail closed for OAuth; the site still boots).
 */
export function oauthConfigFromEnv(env: Record<string, string | undefined>): {
	config?: OAuthConfig;
	error?: string;
} {
	const issuer = (env.NVOOS_MCP_OAUTH_ISSUER ?? '').trim();
	const jwksUri = (env.NVOOS_MCP_OAUTH_JWKS_URI ?? '').trim();
	const explicitAudience = (env.NVOOS_MCP_OAUTH_AUDIENCE ?? '').trim();
	const origin = (env.ASTRO_SITE ?? '').trim();
	const audience = explicitAudience || (origin ? `${trimBase(origin)}/mcp` : '');

	if (!issuer && !jwksUri && !explicitAudience) {
		return {};
	}
	if (!issuer || !jwksUri || !audience) {
		return {
			error:
				'direct OAuth needs NVOOS_MCP_OAUTH_ISSUER, NVOOS_MCP_OAUTH_JWKS_URI and an audience (NVOOS_MCP_OAUTH_AUDIENCE or ASTRO_SITE)',
		};
	}
	if (!isHttpsUrl(issuer) || !isHttpsUrl(jwksUri)) {
		return { error: 'OAuth issuer and JWKS URI must be https' };
	}

	const algorithms = (env.NVOOS_MCP_OAUTH_ALGS ?? DEFAULT_ALGORITHMS.join(','))
		.split(',')
		.map((entry) => entry.trim())
		.filter(Boolean);
	if (algorithms.length === 0) {
		return { error: 'OAuth algorithm allowlist is empty' };
	}
	for (const algorithm of algorithms) {
		if (algorithm.toLowerCase() === 'none' || /^HS/i.test(algorithm)) {
			return { error: `OAuth algorithm "${algorithm}" is not allowed` };
		}
	}

	const tolerance = Number(env.NVOOS_MCP_OAUTH_CLOCK_TOLERANCE);
	return {
		config: {
			issuer,
			jwksUri,
			audience,
			algorithms,
			clockToleranceSeconds:
				Number.isFinite(tolerance) && tolerance >= 0
					? Math.min(tolerance, 300)
					: DEFAULT_CLOCK_TOLERANCE,
		},
	};
}

/** The PRM URL derived from the audience (RFC 9728 path insertion). */
export function prmUrlFor(audience: string): string {
	try {
		const url = new URL(audience);
		const path = url.pathname.replace(/\/+$/, '');
		return `${url.origin}/.well-known/oauth-protected-resource${path}`;
	} catch {
		return '';
	}
}

/**
 * Build the verifier. `keySet` is injectable for tests (a local JWK set);
 * production uses a cached remote JWKS.
 */
export function createOAuthVerifier(
	config: OAuthConfig,
	keySet?: JWTVerifyGetKey
): OAuthVerifier {
	const keys =
		keySet ??
		createRemoteJWKSet(new URL(config.jwksUri), {
			timeoutDuration: 5000,
			cooldownDuration: 30000,
		});

	return async (token: string): Promise<OAuthResult> => {
		try {
			const { payload } = await jwtVerify(token, keys, {
				issuer: config.issuer,
				audience: config.audience,
				algorithms: config.algorithms,
				typ: 'at+jwt',
				clockTolerance: config.clockToleranceSeconds,
			});

			if (typeof payload.sub !== 'string' || payload.sub === '') {
				return { ok: false, reason: 'token has no subject' };
			}

			// RFC 9068 §2.2.3 — the scope claim is a space-delimited string (an
			// array is tolerated by some issuers).
			return {
				ok: true,
				identity: {
					sub: payload.sub,
					scopes: parseScopes(payload.scope),
					clientId: typeof payload.client_id === 'string' ? payload.client_id : undefined,
					jti: typeof payload.jti === 'string' ? payload.jti : undefined,
					audience: payload.aud,
					issuer: payload.iss,
				},
			};
		} catch (error) {
			const reason =
				typeof (error as { code?: unknown }).code === 'string'
					? (error as { code: string }).code
					: (error as Error).message;
			return { ok: false, reason };
		}
	};
}
