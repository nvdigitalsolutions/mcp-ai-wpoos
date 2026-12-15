// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Public API-key authentication middleware.
 *
 * The gateway is a PUBLIC endpoint (directory-listed), so every /mcp
 * request must carry a valid public key. `GATEWAY_PUBLIC_KEYS` maps a key
 * to the site slugs it may reach (config in src/utils/config.js); the
 * middleware verifies the key timing-safely and attaches the resolved
 * identity for downstream namespacing and per-key rate limiting.
 *
 * Rotation: GATEWAY_PUBLIC_KEYS_PREVIOUS is accepted during rotation
 * windows with a one-time warning (the media-worker *_PREVIOUS pattern).
 *
 * When OAuth 2.1 is configured (GATEWAY_OAUTH_ISSUER), JWT bearer tokens
 * issued by the authorization server are accepted alongside static keys:
 * the middleware validates signature/issuer/audience/expiry, derives site
 * bindings from `site:<slug>` scopes, and emits RFC 9728 WWW-Authenticate
 * challenges so MCP clients can run the OAuth flow. OIDC-only tokens
 * (ChatGPT / Claude connectors request no resource scopes) resolve the
 * signed-in account's own sites via GATEWAY_OAUTH_USER_SITE_CLAIM or
 * GATEWAY_OAUTH_USER_SITES. When an account binding resolves, explicit
 * `site:<slug>` scopes are intersected with it, so requesting every
 * advertised scope can never widen a user beyond their own sites. Tokens
 * with neither fall back to GATEWAY_OAUTH_DEFAULT_SITES when set.
 *
 * Upstream op_ tokens are NOT accepted here and NEVER appear in responses.
 *
 * Identity: `req.gatewayKeyId` is always safe to log — the
 * `GATEWAY_KEY_LABELS` label when configured, otherwise a stable
 * `k_<digest>` fingerprint (src/utils/key-labels.js). The raw key survives
 * only on `req.gatewayKey`, where live policy matching and a static
 * `GEO_MAP` still need it.
 *
 * Cloudflare Access (private plane): a signed `Cf-Access-Jwt-Assertion` is a
 * third identity source. It arrives in its own header (browsers behind
 * Access send no `Authorization`), is verified per Cloudflare's
 * application-token contract (src/identity/cloudflare-access.js), and maps
 * to `access:<sub>` (people) or `access:svc:<client-id>` (service tokens).
 * A present-but-invalid token is rejected outright rather than falling
 * through to another path — silently ignoring it would hide a misconfigured
 * Access application. The legacy `Cf-Access-Authenticated-User-Email`
 * header is never read: it is unsigned and forgeable by anyone who reaches
 * the origin.
 */

import { timingSafeEqual, createHash } from 'crypto';
import {
	oauthEnabled,
	buildWwwAuthenticate,
	sitesFromScopes,
	sitesFromUserClaims,
	supportedScopes,
} from '../oauth/resource-server.js';
import { looksLikeJwt, validateAccessToken, tokenFingerprint } from '../oauth/jwt.js';
import { keyIdentity } from '../utils/key-labels.js';
import { accessEnabled, accessRequiredForHost, verifyAccessToken } from '../identity/cloudflare-access.js';

const MIN_KEY_LENGTH = 16;

let warnedPrevious = false;

/**
 * Constant-time SHA-256 digest used to normalise secret lengths before
 * timingSafeEqual (which requires equal-length buffers).
 *
 * @param {string} value Value to hash.
 * @return {Buffer} 32-byte digest.
 */
function digest( value ) {
	return createHash( 'sha256' ).update( String( value ) ).digest();
}

/**
 * Verify a provided key against a configured key, timing-safely.
 *
 * @param {string} provided The key from the Authorization header.
 * @param {string} expected The configured key.
 * @return {boolean} True on match.
 */
export function keyMatches( provided, expected ) {
	if ( 'string' !== typeof provided || ! provided ) {
		return false;
	}
	return timingSafeEqual( digest( provided ), digest( expected ) );
}

/**
 * Extract the bearer token from an Authorization header.
 *
 * @param {string} header Raw header value.
 * @return {string} Token, or ''.
 */
export function bearerToken( header ) {
	const match = /^Bearer\s+(.+)$/i.exec( String( header || '' ).trim() );
	return match ? match[ 1 ].trim() : '';
}

/**
 * Resolve a provided key to its key id (and site slugs) across current and
 * previous key maps, timing-safely across every configured key.
 *
 * @param {string} provided Key from the request.
 * @param {Map<string, string[]>} keys Current key map.
 * @param {Map<string, string[]>} previousKeys Rotation map.
 * @return {{keyId: string, slugs: string[]}|null}
 */
export function resolveKey( provided, keys, previousKeys ) {
	for ( const [ key, slugs ] of keys ) {
		if ( keyMatches( provided, key ) ) {
			return { keyId: key, slugs };
		}
	}
	for ( const [ key, slugs ] of previousKeys ) {
		if ( keyMatches( provided, key ) ) {
			if ( ! warnedPrevious ) {
				warnedPrevious = true;
				console.warn(
					'[Auth] Request authenticated with GATEWAY_PUBLIC_KEYS_PREVIOUS — remove it once rotation is complete.'
				);
			}
			return { keyId: key, slugs };
		}
	}
	return null;
}

/**
 * Express middleware enforcing a public API key.
 *
 * @param {import('express').Request}  req  Request.
 * @param {import('express').Response} res  Response.
 * @param {Function}                   next Next middleware.
 */
export function authMiddleware( req, res, next ) {
	const cfg = req.app.get( 'gatewayConfig' );
	const provided = bearerToken( req.get( 'Authorization' ) );
	const accessToken = String( req.get( 'Cf-Access-Jwt-Assertion' ) || '' ).trim();

	// Cloudflare Access identity wins when present: it is the stronger,
	// per-person credential and the only one that carries attribution.
	if ( accessEnabled( cfg ) && accessToken ) {
		return handleAccessToken( req, res, next, accessToken );
	}

	// A hostname configured as Access-only must not be reachable with a
	// static key alone — that is the origin-bypass path.
	if ( accessRequiredForHost( cfg, req ) ) {
		res.setHeader( 'WWW-Authenticate', 'Bearer realm="nvoos-mcp-gateway"' );
		return res.status( 401 ).json( {
			error: 'access_required',
			message:
				'This hostname requires Cloudflare Access — no Cf-Access-Jwt-Assertion header was presented.',
		} );
	}

	if ( ! provided ) {
		// OAuth-configured gateways challenge with RFC 9728 metadata so MCP
		// clients can discover the authorization server and link accounts.
		res.setHeader(
			'WWW-Authenticate',
			oauthEnabled( cfg ) ? buildWwwAuthenticate( cfg ) : 'Bearer realm="nvoos-mcp-gateway"'
		);
		return res.status( 401 ).json( {
			error: 'unauthorized',
			message: oauthEnabled( cfg )
				? 'Authentication required — send a gateway API key or an OAuth access token.'
				: 'Missing bearer key. Send the public API key as "Authorization: Bearer <key>".',
		} );
	}

	const resolved = resolveKey( provided, cfg.keys, cfg.previousKeys );
	if ( ! resolved ) {
		// Static key miss — try OAuth access tokens when configured.
		if ( oauthEnabled( cfg ) && looksLikeJwt( provided ) ) {
			return handleOAuthToken( req, res, next, provided );
		}
		res.setHeader(
			'WWW-Authenticate',
			oauthEnabled( cfg ) ? buildWwwAuthenticate( cfg ) : 'Bearer realm="nvoos-mcp-gateway"'
		);
		return res.status( 401 ).json( { error: 'unauthorized', message: 'Unknown API key.' } );
	}

	// Fail closed: a key bound to sites that are not fully configured cannot
	// be served (config validation already prevents this at boot; this is the
	// runtime backstop for keys added via *_PREVIOUS).
	const sites = resolved.slugs.filter( ( slug ) => cfg.sites.has( slug ) );
	if ( 0 === sites.length ) {
		return res.status( 503 ).json( {
			error: 'no_sites_bound',
			message: 'This key is not bound to any configured site.',
		} );
	}

	const identity = keyIdentity( resolved.keyId, cfg.keyLabels );
	req.gatewayKey = resolved.keyId;
	req.gatewayKeyId = identity.id;
	req.gatewayKeyLabel = identity.label;
	req.gatewaySites = sites;
	req.gatewayClaims = {};
	req.gatewayScopes = [];

	if ( resolved.keyId.length < MIN_KEY_LENGTH ) {
		console.warn(
			'[Auth] A public key shorter than 16 characters authenticated a request — rotate it to a strong random key.'
		);
	}

	return next();
}

/**
 * Validate a Cloudflare Access application token and attach its identity.
 *
 * @param {import('express').Request} req   Request.
 * @param {import('express').Response} res   Response.
 * @param {Function}                   next  Next middleware.
 * @param {string}                     token `Cf-Access-Jwt-Assertion` value.
 * @return {Promise<void>}
 */
async function handleAccessToken( req, res, next, token ) {
	const cfg = req.app.get( 'gatewayConfig' );

	let result;
	try {
		result = await verifyAccessToken( token, cfg.access );
	} catch ( err ) {
		// Never let an unexpected failure escape an auth gate as an
		// unhandled rejection (Express 4 does not await async middleware).
		console.error( `[Auth] Cloudflare Access verification failed: ${ err.message }` );
		return res.status( 500 ).json( { error: 'internal_error', message: 'Access verification failed.' } );
	}

	if ( ! result.ok ) {
		console.warn( `[Auth] Cloudflare Access token rejected (${ result.error }).` );
		return res.status( 401 ).json( {
			error: 'unauthorized',
			message: `Invalid Cloudflare Access token (${ result.error }).`,
		} );
	}

	// Access tokens carry no `site:<slug>` scopes; bindings are configured.
	const sites = ( cfg.access.defaultSites || [] ).filter( ( slug ) => cfg.sites.has( slug ) );
	if ( 0 === sites.length ) {
		return res.status( 403 ).json( {
			error: 'no_sites_bound',
			message:
				'This Access identity is not bound to any configured site — set GATEWAY_ACCESS_DEFAULT_SITES.',
		} );
	}

	req.gatewayKey = null;
	req.gatewayKeyId = result.identity.id;
	req.gatewayKeyLabel = result.identity.label;
	req.gatewaySites = sites;
	req.gatewayAuth = 'cf-access';
	req.gatewayClaims = result.claims;
	req.gatewayScopes = [];

	return next();
}

/**
 * Validate an OAuth access token and attach its identity.
 *
 * @param {import('express').Request} req   Request.
 * @param {import('express').Response} res   Response.
 * @param {Function}                   next  Next middleware.
 * @param {string}                     token Bearer token (JWT-shaped).
 * @return {Promise<void>}
 */
async function handleOAuthToken( req, res, next, token ) {
	const cfg = req.app.get( 'gatewayConfig' );
	const result = await validateAccessToken( token, cfg.oauth );

	if ( ! result.ok ) {
		console.warn(
			`[Auth] OAuth token rejected (${ result.error }) — ${ tokenFingerprint( token ) }`
		);
		res.setHeader( 'WWW-Authenticate', buildWwwAuthenticate( cfg ) );
		return res.status( 401 ).json( { error: 'unauthorized', message: `Invalid OAuth access token (${ result.error }).` } );
	}

	// Resolve reach: an account binding is authoritative and narrows explicit
	// site:<slug> scopes (a client that requests every advertised scope must
	// not widen beyond the user's own sites). Without a binding, explicit
	// scopes win over the shared sandbox fallback.
	const scopeSites = sitesFromScopes( result.scopes, cfg );
	const accountSites = sitesFromUserClaims( result.claims, cfg );
	let sites = [];
	if ( accountSites.length ) {
		sites = scopeSites.length
			? scopeSites.filter( ( slug ) => accountSites.includes( slug ) )
			: accountSites;
	} else if ( scopeSites.length ) {
		sites = scopeSites;
	}
	if ( 0 === sites.length && ! accountSites.length && cfg.oauth.defaultSites && cfg.oauth.defaultSites.length > 0 ) {
		sites = cfg.oauth.defaultSites;
		console.warn(
			`[Auth] OAuth account ${ result.claims.sub || result.claims.email || 'unknown' } is not bound to a site — granting GATEWAY_OAUTH_DEFAULT_SITES (${ sites.join( ', ' ) }).`
		);
	}
	if ( 0 === sites.length ) {
		res.setHeader(
			'WWW-Authenticate',
			buildWwwAuthenticate( cfg, 'insufficient_scope', supportedScopes( cfg ).join( ' ' ) )
		);
		return res.status( 403 ).json( {
			error: 'insufficient_scope',
			message:
				'This account is not bound to any gateway site — request a site:<slug> scope or ask the operator to bind your account.',
		} );
	}

	const subject = result.claims.sub || result.claims.client_id || tokenFingerprint( token );
	req.gatewayKey = null;
	req.gatewayKeyId = `oauth:${ subject }`;
	req.gatewayKeyLabel = null;
	req.gatewaySites = sites;
	req.gatewayAuth   = 'oauth';
	req.gatewayClaims = result.claims;
	req.gatewayScopes = result.scopes;
	return next();
}
