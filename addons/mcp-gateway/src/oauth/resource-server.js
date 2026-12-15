// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * OAuth 2.1 resource-server contract for the gateway (RFC 9728).
 *
 * The gateway is the protected resource; the authorization server (Auth0
 * tenant, per the platform convention) is advertised only when
 * GATEWAY_OAUTH_ISSUER is configured — everything here stays inert
 * otherwise, so static-key deployments are unaffected.
 *
 * Scope model (Phase 1): `site:<slug>` scopes grant access to one bound
 * site each (mirroring GATEWAY_PUBLIC_KEYS key → slugs semantics); the
 * read-only `site:read` scope is advertised for future fine-grained
 * enforcement. OIDC-only connectors leave `scope` empty, so an account can
 * also be bound to its own sites through GATEWAY_OAUTH_USER_SITE_CLAIM or
 * GATEWAY_OAUTH_USER_SITES (see sitesFromUserClaims).
 *
 * Advertised reach: GATEWAY_OAUTH_PUBLIC_SITES narrows the `site:<slug>`
 * scopes shown in metadata and challenges to the sites being listed for
 * review; unset advertises every configured site (legacy behaviour).
 */

/** Shared read scope advertised in metadata (future read/write split). */
const SCOPE_SITE_READ = 'site:read';

/**
 * Metadata document URL for a resource identifier (RFC 9728 §3): the
 * well-known suffix inserts between the host and any path component.
 *
 * @param {string} resource Resource identifier.
 * @return {string} Absolute metadata URL.
 */
export function resourceMetadataUrl( resource ) {
	const parsed = new URL( resource );
	const base = `${ parsed.protocol }//${ parsed.host }`;
	const path = parsed.pathname.replace( /\/$/, '' );
	return path ? `${ base }/.well-known/oauth-protected-resource${ path }` : `${ base }/.well-known/oauth-protected-resource`;
}

/**
 * Path-insertion variant of the metadata URL for the /mcp endpoint — some
 * clients (and ChatGPT) resolve the resource as the full endpoint URL and
 * fetch the document from the inserted path.
 *
 * @param {string} resource Resource identifier.
 * @return {string} Metadata URL for the /mcp variant.
 */
export function mcpMetadataUrl( resource ) {
	const parsed = new URL( resource );
	return `${ parsed.protocol }//${ parsed.host }/.well-known/oauth-protected-resource/mcp`;
}

/**
 * Sites advertised in the RFC 9728 document and WWW-Authenticate challenges.
 * `GATEWAY_OAUTH_PUBLIC_SITES` is an allowlist of reviewable reach; unset
 * advertises every configured site (legacy behaviour).
 *
 * @param {object} cfg Gateway config.
 * @return {string[]} Advertised site slugs.
 */
export function advertisedSites( cfg ) {
	const configured = Array.from( cfg.sites.keys() );
	const allow = cfg.oauth && cfg.oauth.publicSites;
	if ( Array.isArray( allow ) && allow.length ) {
		return configured.filter( ( slug ) => allow.includes( slug ) );
	}
	return configured;
}

/**
 * The scopes this resource advertises: the shared read scope plus one
 * `site:<slug>` scope per advertised site.
 *
 * @param {object} cfg Gateway config.
 * @return {string[]}
 */
export function supportedScopes( cfg ) {
	return [ SCOPE_SITE_READ, ...advertisedSites( cfg ).map( ( slug ) => `site:${ slug }` ) ];
}

/**
 * Map token scopes to the site slugs they grant.
 *
 * @param {string[]} scopes Token scopes.
 * @param {object}   cfg    Gateway config.
 * @return {string[]} Bound slugs (configured sites only).
 */
export function sitesFromScopes( scopes, cfg ) {
	const bound = new Set();
	for ( const scope of scopes ) {
		if ( ! scope.startsWith( 'site:' ) ) {
			continue;
		}
		const slug = scope.slice( 'site:'.length );
		if ( cfg.sites.has( slug ) ) {
			bound.add( slug );
		}
	}
	return Array.from( bound );
}

/**
 * Map authenticated token claims to site slugs through the configured
 * per-user binding: a claim-carried site list first, then the identity map
 * keyed by email or subject. Unknown/unconfigured slugs are ignored; an
 * empty result means "no binding" so the caller can apply its fallback.
 *
 * Unverified email claims are skipped — binding on them would let an
 * unverified sign-up reach another account's sites;
 * GATEWAY_OAUTH_USER_SITE_CLAIM and the subject lookup stay available.
 *
 * @param {object} claims Validated token claims.
 * @param {object} cfg    Gateway config.
 * @return {string[]} Bound configured slugs.
 */
export function sitesFromUserClaims( claims, cfg ) {
	const oauth = cfg.oauth || {};
	const found = new Set();

	if ( oauth.userSiteClaim && claims && 'object' === typeof claims ) {
		const raw = claims[ oauth.userSiteClaim ];
		let values = [];
		if ( Array.isArray( raw ) ) {
			values = raw;
		} else if ( 'string' === typeof raw ) {
			values = raw.split( /[\s,]+/ );
		}
		for ( const value of values ) {
			const slug = String( value ).trim().toLowerCase();
			if ( slug && cfg.sites.has( slug ) ) {
				found.add( slug );
			}
		}
	}
	if ( found.size ) {
		return Array.from( found );
	}

	const map = oauth.userSites;
	if ( map instanceof Map && map.size && claims && 'object' === typeof claims ) {
		const candidates = [];
		if ( 'string' === typeof claims.email && false !== claims.email_verified ) {
			candidates.push( claims.email );
		}
		if ( 'string' === typeof claims.sub ) {
			candidates.push( claims.sub );
		}
		for ( const candidate of candidates ) {
			const slugs = map.get( String( candidate ).trim().toLowerCase() );
			if ( Array.isArray( slugs ) ) {
				for ( const slug of slugs ) {
					if ( cfg.sites.has( slug ) ) {
						found.add( slug );
					}
				}
				if ( found.size ) {
					return Array.from( found );
				}
			}
		}
	}

	return [];
}

/**
 * Build the RFC 9728 protected-resource metadata document.
 *
 * @param {object} cfg Gateway config.
 * @param {string} [resource] Override the `resource` identifier (path variant).
 * @return {object} Metadata document.
 */
export function buildProtectedResourceDocument( cfg, resource = cfg.oauth.resource ) {
	return {
		resource,
		authorization_servers: [ cfg.oauth.issuer ],
		scopes_supported: supportedScopes( cfg ),
		bearer_methods_supported: [ 'header' ],
		resource_name: 'NV oOS MCP Gateway',
		resource_documentation: 'https://mcp.nvoos.pro/',
	};
}

/**
 * Build the WWW-Authenticate challenge value (RFC 9728 §5.1 + RFC 6750).
 *
 * The supported-scope list is included by default (the site-side contract
 * does the same) so clients can request the right scopes up front.
 *
 * @param {object} cfg         Gateway config.
 * @param {string} [error]     Optional RFC 6750 error code (e.g. insufficient_scope).
 * @param {string} [scope]     Required-scope list (defaults to all supported scopes).
 * @return {string} Challenge value.
 */
export function buildWwwAuthenticate( cfg, error = '', scope = '' ) {
	const parts = [ 'Bearer', `resource_metadata="${ resourceMetadataUrl( cfg.oauth.resource ) }"` ];
	if ( error ) {
		parts.push( `error="${ error }"` );
	}
	const scopeValue = scope || supportedScopes( cfg ).join( ' ' );
	if ( scopeValue ) {
		parts.push( `scope="${ scopeValue }"` );
	}
	return parts.join( ', ' );
}

/**
 * Whether OAuth is active for this gateway config (undefined-safe).
 *
 * @param {object} cfg Gateway config.
 * @return {boolean}
 */
export function oauthEnabled( cfg ) {
	return Boolean( cfg && cfg.oauth && cfg.oauth.enabled );
}
