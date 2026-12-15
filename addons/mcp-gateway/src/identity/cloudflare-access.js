// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Cloudflare Access identity for the gateway's private plane.
 *
 * Access terminates identity in front of a hostname: the browser authenticates
 * to Cloudflare (SSO), and Cloudflare forwards a signed
 * `Cf-Access-Jwt-Assertion` header to the origin. The origin must verify that
 * token — "checking that the header exists is not sufficient" (Cloudflare's
 * own wording), because anything that can reach the origin without passing
 * through Access can set the same header.
 *
 * Verification follows Cloudflare's application-token contract:
 *
 *   - signature: RS256 only, keyed by `kid` from
 *     `https://<team>.cloudflareaccess.com/cdn-cgi/access/certs` (the JWKS
 *     `keys` array — never the `public_cert` shortcut, which can be a stale
 *     cached value);
 *   - `iss` equals the team domain;
 *   - `aud` contains this application's AUD tag (an opaque hex string, so the
 *     OAuth resource-URL variants do not apply);
 *   - `exp` in the future and `nbf` not in the future, with a small skew;
 *   - `type` is `app` (an `org` global-session token is not an
 *     application token);
 *   - an identity: a non-empty `sub` (a person) or a `common_name` (a service
 *     token, where `sub` is an empty string or absent).
 *
 * The legacy `Cf-Access-Authenticated-User-Email` header is NOT read: it is
 * unsigned and anyone reaching the origin can forge it.
 *
 * The cryptographic primitives are the ones already used for OAuth access
 * tokens (`src/oauth/jwt.js`) — one verifier, one JWKS cache, one set of
 * failure modes — so this module only adds the Access-specific claim policy.
 */

import { decodeJwt, resolveJwk, verifySignature } from '../oauth/jwt.js';

/** Cloudflare Access signs application tokens with RS256 only. */
const ACCESS_ALG = 'RS256';

/** Clock skew tolerated on `exp`/`nbf` comparisons (seconds). */
const CLOCK_SKEW_S = 60;

/**
 * Whether Cloudflare Access identity is configured.
 *
 * @param {object} cfg Gateway config.
 * @return {boolean} True when `cfg.access.enabled`.
 */
export function accessEnabled( cfg ) {
	return Boolean( cfg?.access?.enabled );
}

/**
 * Canonical JWKS URI for a team domain.
 *
 * @param {string} teamDomain Team domain, with or without a trailing slash.
 * @return {string} `…/cdn-cgi/access/certs`.
 */
export function accessJwksUri( teamDomain ) {
	return String( teamDomain || '' ).replace( /\/+$/, '' ) + '/cdn-cgi/access/certs';
}

/**
 * Whether an `aud` claim carries the application AUD tag.
 *
 * AUD tags are opaque hex strings, so this is an exact membership test — not
 * the resource-URL/trailing-slash matching used for OAuth audiences.
 *
 * @param {string|string[]} aud Decoded `aud` claim.
 * @param {string}          tag Configured AUD tag.
 * @return {boolean} True when present.
 */
export function audienceHasTag( aud, tag ) {
	if ( 'string' !== typeof tag || ! tag ) {
		return false;
	}
	const list = Array.isArray( aud ) ? aud : [ aud ];
	return list.includes( tag );
}

/**
 * Resolve the identity a verified Access payload represents.
 *
 * People carry a non-empty `sub` (and usually `email`). Service tokens carry
 * `common_name` (the Client ID, which is a public identifier — the secret is
 * separate) with `sub` as an empty string, or omitted on newer tokens.
 *
 * @param {object} payload Verified token payload.
 * @return {{id: string, label: string|null, kind: string, email: string}|null}
 *         Identity, or null when the token is neither a person nor a service
 *         token (fail closed).
 */
export function accessIdentity( payload ) {
	const sub = 'string' === typeof payload?.sub ? payload.sub.trim() : '';
	const email = 'string' === typeof payload?.email ? payload.email.trim() : '';

	if ( sub ) {
		return { id: `access:${ sub }`, label: email || null, kind: 'user', email };
	}

	const clientId = 'string' === typeof payload?.common_name ? payload.common_name.trim() : '';
	if ( clientId ) {
		return { id: `access:svc:${ clientId }`, label: `svc:${ clientId }`, kind: 'service', email: '' };
	}

	return null;
}

/**
 * Whether the request's hostname must present an Access token.
 *
 * Defence in depth: with an origin accidentally reachable off-Cloudflare, a
 * static key alone would otherwise still work on the private hostname. The
 * security boundary stays JWT verification plus a Cloudflare-only origin —
 * `X-Forwarded-Host` is client-controllable when the origin is exposed.
 *
 * @param {object}                    cfg Gateway config.
 * @param {import('express').Request} req Request.
 * @return {boolean} True when Access is mandatory for this host.
 */
export function accessRequiredForHost( cfg, req ) {
	const hosts = cfg?.access?.hosts;
	if ( ! hosts || 0 === hosts.size ) {
		return false;
	}
	const host = String( req?.hostname || '' )
		.toLowerCase()
		.replace( /:\d+$/, '' );
	return hosts.has( host );
}

/**
 * Verify a Cloudflare Access application token.
 *
 * Fail closed: any decode, fetch, signature, or claim failure rejects.
 *
 * @param {string} token     `Cf-Access-Jwt-Assertion` value.
 * @param {object} accessCfg `{ enabled, issuer, aud, jwksUri }`.
 * @param {object} [deps]    `{ now, fetchImpl, cache, ttlMs }` (tests).
 * @return {Promise<{ok: boolean, claims?: object, identity?: object, error?: string}>}
 */
export async function verifyAccessToken( token, accessCfg, deps = {} ) {
	const now = deps.now || Date.now;

	if ( ! accessCfg || ! accessCfg.enabled ) {
		return { ok: false, error: 'access_disabled' };
	}

	const decoded = decodeJwt( token );
	if ( ! decoded ) {
		return { ok: false, error: 'invalid_token' };
	}

	const { header, payload } = decoded;

	if ( ACCESS_ALG !== header.alg || ! header.kid ) {
		return { ok: false, error: 'invalid_token' };
	}

	const jwk = await resolveJwk( accessCfg.jwksUri, header.kid, deps );
	if ( ! jwk ) {
		return { ok: false, error: 'unknown_kid' };
	}

	if ( ! verifySignature( decoded, jwk ) ) {
		return { ok: false, error: 'bad_signature' };
	}

	// Issuer: the team domain, tolerating only a trailing slash.
	const issuer = String( accessCfg.issuer || '' ).replace( /\/+$/, '' );
	const tokenIssuer = String( payload.iss || '' ).replace( /\/+$/, '' );
	if ( ! issuer || tokenIssuer !== issuer ) {
		return { ok: false, error: 'invalid_issuer' };
	}

	// `org` tokens are global-session tokens, not application tokens.
	// Absence is tolerated for older token shapes; the `aud` check still
	// binds the token to this application.
	if ( payload.type && 'app' !== payload.type ) {
		return { ok: false, error: 'invalid_type' };
	}

	const nowS = now() / 1000;
	if ( ! Number.isFinite( payload.exp ) || payload.exp <= nowS - CLOCK_SKEW_S ) {
		return { ok: false, error: 'expired_token' };
	}
	if ( Number.isFinite( payload.nbf ) && payload.nbf > nowS + CLOCK_SKEW_S ) {
		return { ok: false, error: 'invalid_token' };
	}

	if ( ! audienceHasTag( payload.aud, accessCfg.aud ) ) {
		return { ok: false, error: 'invalid_audience' };
	}

	const identity = accessIdentity( payload );
	if ( ! identity ) {
		return { ok: false, error: 'invalid_identity' };
	}

	return { ok: true, claims: payload, identity };
}
