// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site MCP credential resolution (Proposal 182): the four
 * modes and their boundaries.
 */
import { createHash } from 'node:crypto';
import { describe, expect, it } from 'vitest';
import {
	parseSiteTokenRecords,
	resolvePrincipal,
	type CredentialPolicy,
} from '../templates/site-mcp/auth/credentials.ts';
import type { OAuthVerifier } from '../templates/site-mcp/auth/oauth.ts';
import { envelopeScopes, scopeSatisfied, type Scope } from '../templates/site-mcp/tools/scopes.ts';

const sha256 = (value: string) => createHash('sha256').update(value).digest('hex');

const ENVELOPE = new Set<Scope>(envelopeScopes('write'));
const WRITE_HASH = sha256('write-secret');
const READ_HASH = sha256('read-secret');

const POLICY: CredentialPolicy = {
	reads: 'public',
	siteToken: true,
	managerSession: true,
	managerBase: 'http://127.0.0.1:1/api',
	envelope: ENVELOPE,
	tokenRecords: parseSiteTokenRecords(
		`ops:${WRITE_HASH}:mcp:read+mcp:write, reader:${READ_HASH}:mcp:read`,
		ENVELOPE
	),
	splitPublish: false,
};

const managerOk = (async () => ({
	ok: true,
	json: async () => ({ canManage: true }),
})) as unknown as typeof fetch;

const managerStale = (async () => ({
	ok: false,
	json: async () => ({}),
})) as unknown as typeof fetch;

const oauthRead: OAuthVerifier = async () => ({
	ok: true,
	identity: { sub: 'user-read', scopes: ['mcp:read'], clientId: 'client-1', jti: 'jti-1' },
});

const oauthWrite: OAuthVerifier = async () => ({
	ok: true,
	identity: { sub: 'user-write', scopes: ['mcp:write'], clientId: 'client-2' },
});

const oauthBroken: OAuthVerifier = async () => ({ ok: false, reason: 'JWTClaimValidationFailed' });

function headers(extra: Record<string, string> = {}) {
	return { ...extra };
}

describe('parseSiteTokenRecords', () => {
	it('parses id:hash:scopes without splitting the scope colons', () => {
		const records = parseSiteTokenRecords(
			`ops:${WRITE_HASH}:mcp:read+mcp:write`,
			ENVELOPE
		);
		expect(records).toHaveLength(1);
		expect(records[0]).toMatchObject({ id: 'ops', hash: WRITE_HASH });
		expect(records[0].scopes.sort()).toEqual(['mcp:read', 'mcp:write']);
	});

	it('defaults scopes to the whole envelope and ignores malformed records', () => {
		const records = parseSiteTokenRecords(`ops:${WRITE_HASH},bad:xyz,also-bad`, ENVELOPE);
		expect(records).toHaveLength(1);
		expect(records[0].scopes.sort()).toEqual(['mcp:read', 'mcp:write']);
	});

	it('hashes a legacy raw secret', () => {
		const secret = 'velocity-style-token-1234567890';
		const records = parseSiteTokenRecords(undefined, ENVELOPE, secret);
		expect(records).toHaveLength(1);
		expect(records[0]).toMatchObject({ id: 'legacy', hash: sha256(secret) });
	});

	it('accepts a legacy id:hash pair', () => {
		const records = parseSiteTokenRecords(undefined, ENVELOPE, `legacy:${WRITE_HASH}`);
		expect(records[0]).toMatchObject({ id: 'legacy', hash: WRITE_HASH });
	});
});

describe('resolvePrincipal', () => {
	it('grants mcp:read to anonymous callers on a public-read site', async () => {
		const result = await resolvePrincipal({
			headers: headers(),
			policy: POLICY,
			requiredScope: 'mcp:read',
		});
		expect(result.ok).toBe(true);
		if (result.ok) {
			expect(result.principal.kind).toBe('anonymous');
			expect(result.principal.scopes.has('mcp:read')).toBe(true);
		}
	});

	it('returns a credential-less 401 for an anonymous write', async () => {
		const result = await resolvePrincipal({
			headers: headers(),
			policy: POLICY,
			requiredScope: 'mcp:write',
		});
		expect(result).toMatchObject({ ok: false, status: 401, credentialed: false });
	});

	it('accepts a scoped site token and rejects a read token on a write', async () => {
		const read = await resolvePrincipal({
			headers: headers({ authorization: `Bearer nvoos_mcp_ops_${'write-secret'}` }),
			policy: POLICY,
			requiredScope: 'mcp:write',
		});
		expect(read.ok).toBe(true);
		if (read.ok) {
			expect(read.principal.kind).toBe('site-token');
			expect(read.principal.id).toBe('ops');
		}

		const short = await resolvePrincipal({
			headers: headers({ authorization: `Bearer nvoos_mcp_reader_${'read-secret'}` }),
			policy: POLICY,
			requiredScope: 'mcp:write',
		});
		expect(short).toMatchObject({ ok: false, status: 403, error: 'insufficient_scope' });
	});

	it('rejects an unknown or tampered token as invalid_token', async () => {
		const unknown = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer nvoos_mcp_nobody_secret' }),
			policy: POLICY,
			requiredScope: 'mcp:read',
		});
		expect(unknown).toMatchObject({ ok: false, status: 401, error: 'invalid_token', credentialed: true });

		const tampered = await resolvePrincipal({
			headers: headers({ authorization: `Bearer nvoos_mcp_ops_${'wrong-secret'}` }),
			policy: POLICY,
			requiredScope: 'mcp:read',
		});
		expect(tampered).toMatchObject({ ok: false, status: 401, error: 'invalid_token' });
	});

	it('never falls back to a valid cookie when the Authorization header is invalid', async () => {
		const result = await resolvePrincipal({
			headers: headers({
				authorization: 'Bearer not-a-real-token',
				cookie: 'nvoos_forge_session=ok',
			}),
			policy: POLICY,
			requiredScope: 'mcp:write',
			fetcher: managerOk,
		});
		expect(result).toMatchObject({ ok: false, status: 401, error: 'invalid_token' });
	});

	it('accepts a verified manager session with the whole envelope', async () => {
		const result = await resolvePrincipal({
			headers: headers({ cookie: 'nvoos_forge_session=ok' }),
			policy: POLICY,
			requiredScope: 'mcp:write',
			fetcher: managerOk,
		});
		expect(result.ok).toBe(true);
		if (result.ok) {
			expect(result.principal.kind).toBe('manager');
			expect(result.principal.scopes.has('mcp:publish')).toBe(false);
			expect(scopeSatisfied(result.principal.scopes, 'mcp:publish', false)).toBe(true);
		}
	});

	it('ignores a stale cookie for public reads but rejects it for protected ones', async () => {
		const publicRead = await resolvePrincipal({
			headers: headers({ cookie: 'nvoos_forge_session=stale' }),
			policy: POLICY,
			requiredScope: 'mcp:read',
			fetcher: managerStale,
		});
		expect(publicRead.ok).toBe(true);

		const protectedWrite = await resolvePrincipal({
			headers: headers({ cookie: 'nvoos_forge_session=stale' }),
			policy: POLICY,
			requiredScope: 'mcp:write',
			fetcher: managerStale,
		});
		expect(protectedWrite).toMatchObject({ ok: false, status: 401, error: 'invalid_token' });
	});

	it('maps OAuth scopes to the envelope and rejects a shortfall with 403', async () => {
		const read = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer aaa.bbb.ccc' }),
			policy: { ...POLICY, oauth: oauthRead },
			requiredScope: 'mcp:read',
		});
		expect(read.ok).toBe(true);
		if (read.ok) {
			expect(read.principal.kind).toBe('oauth');
			expect(read.principal.clientId).toBe('client-1');
		}

		const write = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer aaa.bbb.ccc' }),
			policy: { ...POLICY, oauth: oauthRead },
			requiredScope: 'mcp:write',
		});
		expect(write).toMatchObject({ ok: false, status: 403, error: 'insufficient_scope' });
	});

	it('accepts a write-scoped OAuth token and rejects a broken one', async () => {
		const write = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer aaa.bbb.ccc' }),
			policy: { ...POLICY, oauth: oauthWrite },
			requiredScope: 'mcp:write',
		});
		expect(write.ok).toBe(true);

		const broken = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer aaa.bbb.ccc' }),
			policy: { ...POLICY, oauth: oauthBroken },
			requiredScope: 'mcp:read',
		});
		expect(broken).toMatchObject({ ok: false, status: 401, error: 'invalid_token' });
	});

	it('rejects a JWT when direct OAuth is not enabled', async () => {
		const result = await resolvePrincipal({
			headers: headers({ authorization: 'Bearer aaa.bbb.ccc' }),
			policy: POLICY,
			requiredScope: 'mcp:read',
		});
		expect(result).toMatchObject({ ok: false, status: 401, error: 'invalid_token' });
	});

	it('honours the publish hierarchy', () => {
		expect(scopeSatisfied(new Set<Scope>(['mcp:write']), 'mcp:publish', false)).toBe(true);
		expect(scopeSatisfied(new Set<Scope>(['mcp:write']), 'mcp:publish', true)).toBe(false);
		expect(scopeSatisfied(new Set<Scope>(['mcp:read']), 'mcp:write', false)).toBe(false);
	});
});
