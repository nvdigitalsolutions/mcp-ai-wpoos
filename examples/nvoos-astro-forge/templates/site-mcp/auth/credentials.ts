// SPDX-License-Identifier: MIT
/**
 * @fileoverview The single credential resolver: anonymous reads, site
 * tokens, the manager session, and OAuth JWTs.
 */
// ---------------------------------------------------------------------------
// credentials.ts — the single credential resolver for a forged-site MCP.
//
// Four credential types, one principal model, one failure mode:
//   anonymous · site bearer token · manager session · OAuth JWT
//
// Precedence is strict and never merges: an Authorization header beats the
// cookie, and an invalid Authorization never falls back to the cookie. This
// is what stops credential confusion between an operator token and a stale
// browser session.
// ---------------------------------------------------------------------------

import { createHash } from 'node:crypto';
import { constantTimeEqual, firstHeaderValue, verifyManagerSession } from '../auth.js';
import { scopeSatisfied, type Scope } from '../tools/scopes.js';
import type { OAuthVerifier } from './oauth.js';

export type PrincipalKind = 'anonymous' | 'site-token' | 'manager' | 'oauth';

export interface Principal {
	kind: PrincipalKind;
	id: string;
	scopes: Set<Scope>;
	clientId?: string;
	jti?: string;
	audience?: string | string[];
}

export interface SiteTokenRecord {
	id: string;
	/** sha256 hex of the secret (never the secret itself). */
	hash: string;
	scopes: Scope[];
}

export interface CredentialPolicy {
	reads: 'public' | 'auth';
	siteToken: boolean;
	managerSession: boolean;
	managerBase?: string;
	oauth?: OAuthVerifier;
	envelope: Set<Scope>;
	tokenRecords: SiteTokenRecord[];
	splitPublish: boolean;
}

export type ResolveFailure = {
	ok: false;
	status: 401 | 403;
	error: 'invalid_token' | 'insufficient_scope';
	message: string;
	requiredScope: Scope | null;
	/** Whether a credential was presented (drives the WWW-Authenticate error attr). */
	credentialed: boolean;
};

export type ResolveResult = { ok: true; principal: Principal } | ResolveFailure;

function sha256(value: string): string {
	return createHash('sha256').update(value).digest('hex');
}

function isScopeList(value: string): boolean {
	return value.split('+').every((entry) => entry === 'mcp:read' || entry === 'mcp:write' || entry === 'mcp:publish');
}

/**
 * Parse the site-token env into records.
 *
 * `NVOOS_MCP_TOKENS` is `id:sha256hex[:scope1+scope2],…`; scopes default to
 * the whole envelope. `NVOOS_MCP_TOKEN` is the legacy single value: an
 * `id:hash` pair, or a plaintext secret (velocity-style) which is hashed at
 * boot and accepted by hash of the whole bearer value.
 */
export function parseSiteTokenRecords(
	raw: string | undefined,
	envelope: Set<Scope>,
	legacy: string | undefined = undefined
): SiteTokenRecord[] {
	const records: SiteTokenRecord[] = [];
	const defaultScopes = [...envelope];

	const add = (id: string, hash: string, scopesRaw?: string) => {
		if (id === '' || !/^[A-Za-z0-9._-]{1,40}$/.test(id) || !/^[a-f0-9]{64}$/i.test(hash)) {
			return;
		}
		const scopes =
			scopesRaw && isScopeList(scopesRaw)
				? (scopesRaw.split('+') as Scope[]).filter((scope) => envelope.has(scope))
				: defaultScopes;
		records.push({ id, hash: hash.toLowerCase(), scopes });
	};

	for (const entry of (raw ?? '').split(',')) {
		const trimmed = entry.trim();
		if (!trimmed) {
			continue;
		}
		// Scopes contain colons (mcp:read), so split only the first two fields.
		const first = trimmed.indexOf(':');
		if (first <= 0) {
			continue;
		}
		const second = trimmed.indexOf(':', first + 1);
		const id = trimmed.slice(0, first);
		const hash = second >= 0 ? trimmed.slice(first + 1, second) : trimmed.slice(first + 1);
		const scopesRaw = second >= 0 ? trimmed.slice(second + 1) : undefined;
		add(id, hash, scopesRaw);
	}

	if (legacy) {
		const value = legacy.trim();
		const first = value.indexOf(':');
		if (first > 0) {
			const rest = value.slice(first + 1);
			const second = rest.indexOf(':');
			const hash = second >= 0 ? rest.slice(0, second) : rest;
			if (/^[a-f0-9]{64}$/i.test(hash)) {
				add(value.slice(0, first), hash);
			} else if (/^[A-Za-z0-9._~+/=-]+$/.test(value) && value.length >= 20) {
				// Not an id:hash pair — treat the whole value as a legacy raw secret.
				records.push({ id: 'legacy', hash: sha256(value), scopes: defaultScopes });
			}
		} else if (/^[A-Za-z0-9._~+/=-]+$/.test(value) && value.length >= 20) {
			// A raw velocity-style bearer secret: hash it at boot, and the resolver
			// also hashes the presented token to match it.
			records.push({ id: 'legacy', hash: sha256(value), scopes: defaultScopes });
		}
	}

	return records;
}

function principalFromToken(record: SiteTokenRecord): Principal {
	return { kind: 'site-token', id: record.id, scopes: new Set(record.scopes) };
}

/**
 * Resolve the request into a principal and enforce the required scope.
 *
 * `requiredScope` is null for anonymous-safe methods (`server/discover`,
 * `initialize`, `ping`) and for `tools/list` on a public-read site.
 */
export async function resolvePrincipal(input: {
	headers: Record<string, string | string[] | undefined>;
	policy: CredentialPolicy;
	requiredScope: Scope | null;
	fetcher?: typeof fetch;
}): Promise<ResolveResult> {
	const { headers, policy, requiredScope } = input;
	const fail = (
		status: 401 | 403,
		error: 'invalid_token' | 'insufficient_scope',
		message: string,
		credentialed = true
	): ResolveFailure => ({ ok: false, status, error, message, requiredScope, credentialed });

	const finish = (principal: Principal): ResolveResult => {
		if (
			requiredScope !== null &&
			!scopeSatisfied(principal.scopes, requiredScope, policy.splitPublish)
		) {
			// RFC 6750 §3.1: no credential → 401 without an error attribute;
			// a presented credential with a shortfall → 403 insufficient_scope.
			if (principal.kind === 'anonymous') {
				return fail(401, 'invalid_token', 'authentication is required', false);
			}
			return fail(
				403,
				'insufficient_scope',
				`scope "${requiredScope}" is required for this tool`
			);
		}
		return { ok: true, principal };
	};

	const authorization = firstHeaderValue(headers.authorization);
	if (authorization) {
		const match = /^Bearer\s+(.+)$/i.exec(authorization.trim());
		if (!match) {
			return fail(401, 'invalid_token', 'unsupported authorization scheme (use Bearer)');
		}
		const token = match[1].trim();

		if (policy.siteToken) {
			for (const record of policy.tokenRecords) {
				const prefix = `nvoos_mcp_${record.id}_`;
				if (record.id !== 'legacy' && token.startsWith(prefix)) {
					const secret = token.slice(prefix.length);
					if (!secret || !constantTimeEqual(sha256(secret), record.hash)) {
						return fail(401, 'invalid_token', 'site token is not valid');
					}
					return finish(principalFromToken(record));
				}
			}

			// Legacy raw bearer (velocity-style): hash the whole presented value.
			const legacy = policy.tokenRecords.find((record) => record.id === 'legacy');
			if (legacy && constantTimeEqual(sha256(token), legacy.hash)) {
				return finish(principalFromToken(legacy));
			}
		}

		if (token.split('.').length === 3) {
			if (!policy.oauth) {
				return fail(401, 'invalid_token', 'OAuth is not enabled on this site');
			}
			const result = await policy.oauth(token);
			if (!result.ok) {
				return fail(401, 'invalid_token', `token rejected (${result.reason})`);
			}
			const scopes = new Set(result.identity.scopes.filter((scope) => policy.envelope.has(scope)));
			return finish({
				kind: 'oauth',
				id: result.identity.sub,
				scopes,
				clientId: result.identity.clientId,
				jti: result.identity.jti,
				audience: result.identity.audience,
			});
		}

		return fail(401, 'invalid_token', 'token is not valid for this site');
	}

	const cookie = firstHeaderValue(headers.cookie);
	if (policy.managerSession && cookie) {
		const verified = await verifyManagerSession(cookie, policy.managerBase, input.fetcher);
		if (verified) {
			return finish({ kind: 'manager', id: 'manager', scopes: new Set(policy.envelope) });
		}
		// A stale cookie must not grant elevation. For operations that anonymous
		// access already satisfies (public reads) it is ignored; for a protected
		// operation the rejected credential is an error.
		const anonymousScopes: Scope[] =
			policy.reads === 'public' && policy.envelope.has('mcp:read') ? ['mcp:read'] : [];
		if (
			requiredScope !== null &&
			!scopeSatisfied(new Set(anonymousScopes), requiredScope, policy.splitPublish)
		) {
			return fail(401, 'invalid_token', 'manager session is not valid');
		}
		return finish({ kind: 'anonymous', id: 'anonymous', scopes: new Set(anonymousScopes) });
	}

	const publicScopes: Scope[] =
		policy.reads === 'public' && policy.envelope.has('mcp:read') ? ['mcp:read'] : [];
	return finish({ kind: 'anonymous', id: 'anonymous', scopes: new Set(publicScopes) });
}
