// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tests for the OAuth configuration parsing (config.js).
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadConfig, parseOAuthConfig, parseAccessConfig, parseAccessHosts, parsePublicSlugs, normalizeIssuer, issuerUrl } from './config.js';

test( 'OAuth is inert when GATEWAY_OAUTH_ISSUER is unset', () => {
	const cfg = loadConfig( { AUTH_MODE: 'open' } );
	assert.equal( cfg.oauth.enabled, false );
	assert.equal( cfg.oauth.resource, 'https://mcp.nvoos.pro' );
	assert.deepEqual( cfg.errors, [] );
} );

test( 'normalizeIssuer strips whitespace and keeps one trailing slash', () => {
	assert.equal( normalizeIssuer( '  https://auth.example.com/  ' ), 'https://auth.example.com/' );
	assert.equal( normalizeIssuer( 'https://auth.example.com' ), 'https://auth.example.com/' );
	assert.equal( normalizeIssuer( '' ), '/' );
} );

test( 'issuerUrl joins without doubled slashes', () => {
	assert.equal( issuerUrl( 'https://auth.example.com/', '.well-known/jwks.json' ), 'https://auth.example.com/.well-known/jwks.json' );
} );

test( 'a configured issuer derives the default JWKS URI and enables OAuth', () => {
	const cfg = loadConfig( { GATEWAY_OAUTH_ISSUER: 'https://auth.example.com' } );
	assert.equal( cfg.oauth.enabled, true );
	assert.equal( cfg.oauth.issuer, 'https://auth.example.com/' );
	assert.equal( cfg.oauth.jwksUri, 'https://auth.example.com/.well-known/jwks.json' );
	assert.equal( cfg.oauth.resource, 'https://mcp.nvoos.pro' );
} );

test( 'GATEWAY_OAUTH_JWKS_URI and GATEWAY_OAUTH_RESOURCE override the defaults', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_OAUTH_ISSUER: 'https://auth.example.com/',
		GATEWAY_OAUTH_JWKS_URI: 'https://keys.example.com/jwks',
		GATEWAY_OAUTH_RESOURCE: 'https://mcp.example.org',
	} );
	assert.equal( cfg.oauth.jwksUri, 'https://keys.example.com/jwks' );
	assert.equal( cfg.oauth.resource, 'https://mcp.example.org' );
	assert.deepEqual( cfg.errors, [] );
} );

test( 'GATEWAY_OAUTH_DEFAULT_SITES parses slugs and rejects unknown sites', () => {
	const errors = [];
	const oauth = parseOAuthConfig(
		{ GATEWAY_OAUTH_ISSUER: 'https://auth.example.com', GATEWAY_OAUTH_DEFAULT_SITES: ' demo, ideabits ,, sascha ' },
		errors
	);
	assert.deepEqual( oauth.defaultSites, [ 'demo', 'ideabits', 'sascha' ] );
	assert.deepEqual( errors, [] );

	const ok = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
		GATEWAY_OAUTH_DEFAULT_SITES: 'demo',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.deepEqual( ok.oauth.defaultSites, [ 'demo' ] );
	assert.deepEqual( ok.errors, [] );

	const bad = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
		GATEWAY_OAUTH_DEFAULT_SITES: 'demo,ghost',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.ok( bad.errors.some( ( error ) => error.includes( 'GATEWAY_OAUTH_DEFAULT_SITES' ) ) );
} );

test( 'GATEWAY_OAUTH_PUBLIC_SITES narrows advertised sites and rejects unknown slugs', () => {
	const errors = [];
	const oauth = parseOAuthConfig(
		{
			GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
			GATEWAY_OAUTH_PUBLIC_SITES: ' site-a , site-b ',
		},
		errors
	);
	assert.deepEqual( oauth.publicSites, [ 'site-a', 'site-b' ] );
	assert.deepEqual( errors, [] );

	const bad = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
		GATEWAY_OAUTH_PUBLIC_SITES: 'demo,ghost',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.ok( bad.errors.some( ( error ) => error.includes( 'GATEWAY_OAUTH_PUBLIC_SITES' ) ) );
} );

test( 'GATEWAY_OAUTH_USER_SITES parses compact and JSON maps case-insensitively', () => {
	const errors = [];
	const compact = parseOAuthConfig(
		{
			GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
			GATEWAY_OAUTH_USER_SITES: ' Alice@Example.com = Site-A , site-b ; auth0|Bob = site-c ',
			GATEWAY_OAUTH_USER_SITE_CLAIM: 'https://nvoos.pro/sites',
		},
		errors
	);
	assert.deepEqual( errors, [] );
	assert.deepEqual( compact.userSites.get( 'alice@example.com' ), [ 'site-a', 'site-b' ] );
	assert.deepEqual( compact.userSites.get( 'auth0|bob' ), [ 'site-c' ] );
	assert.equal( compact.userSiteClaim, 'https://nvoos.pro/sites' );

	const json = parseOAuthConfig(
		{
			GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
			GATEWAY_OAUTH_USER_SITES: '{"user@example.com":["site-a"],"auth0|1":"site-b"}',
		},
		[]
	);
	assert.deepEqual( json.userSites.get( 'user@example.com' ), [ 'site-a' ] );
	assert.deepEqual( json.userSites.get( 'auth0|1' ), [ 'site-b' ] );

	const bad = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_OAUTH_ISSUER: 'https://auth.example.com',
		GATEWAY_OAUTH_USER_SITES: 'user@example.com=demo,ghost',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.ok( bad.errors.some( ( error ) => error.includes( 'GATEWAY_OAUTH_USER_SITES' ) ) );
} );

test( 'malformed GATEWAY_OAUTH_USER_SITES is a config error', () => {
	const errors = [];
	const oauth = parseOAuthConfig(
		{ GATEWAY_OAUTH_ISSUER: 'https://auth.example.com', GATEWAY_OAUTH_USER_SITES: 'not-an-entry' },
		errors
	);
	assert.equal( oauth.userSites.size, 0 );
	assert.ok( errors.some( ( error ) => error.includes( 'GATEWAY_OAUTH_USER_SITES' ) ) );
} );

test( 'invalid OAuth URLs are collected as config errors', () => {
	const errors = [];
	parseOAuthConfig( { GATEWAY_OAUTH_ISSUER: 'not a url' }, errors );
	// The garbage issuer also invalidates the derived JWKS URI.
	assert.equal( errors.length, 2 );
	assert.match( errors[ 0 ], /GATEWAY_OAUTH_ISSUER must be an absolute https URL/ );
	assert.match( errors[ 1 ], /GATEWAY_OAUTH_JWKS_URI must be an absolute https URL/ );

	const errors2 = [];
	parseOAuthConfig(
		{ GATEWAY_OAUTH_ISSUER: 'https://auth.example.com/', GATEWAY_OAUTH_RESOURCE: 'http://insecure.example' },
		errors2
	);
	assert.equal( errors2.length, 1 );
	assert.match( errors2[ 0 ], /GATEWAY_OAUTH_RESOURCE must be an absolute https URL/ );
} );

test( 'loadConfig carries OAuth errors through to assert-time', () => {
	const cfg = loadConfig( { GATEWAY_OAUTH_ISSUER: 'garbage' } );
	assert.equal( cfg.oauth.enabled, true, 'parsing continues but the error blocks boot' );
	assert.ok( cfg.errors.some( ( error ) => error.includes( 'GATEWAY_OAUTH_ISSUER' ) ) );
} );

test( 'parsePublicSlugs: unset, empty, and * mean all configured sites', () => {
	assert.equal( parsePublicSlugs( undefined ), null );
	assert.equal( parsePublicSlugs( '' ), null );
	assert.equal( parsePublicSlugs( ' * ' ), null );
} );

test( 'parsePublicSlugs splits and trims a comma list', () => {
	assert.deepEqual( parsePublicSlugs( ' demo, sascha ,demo' ), new Set( [ 'demo', 'sascha' ] ) );
} );

test( 'PUBLIC_SITE_SLUGS unknown slugs warn without failing boot', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		PUBLIC_SITE_SLUGS: 'ghost',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.ok( cfg.warnings.some( ( warning ) => warning.includes( '"ghost"' ) ) );
	assert.deepEqual( cfg.publicSlugs, new Set( [ 'ghost' ] ) );
} );

test( 'PUBLIC_SITE_SLUGS matching configured sites warns nothing', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		PUBLIC_SITE_SLUGS: 'demo',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.deepEqual( cfg.warnings, [] );
	assert.deepEqual( cfg.publicSlugs, new Set( [ 'demo' ] ) );
} );

test( 'PUBLIC_DEMO_KEY is optional, trimmed, and never fatal', () => {
	const unset = loadConfig( { AUTH_MODE: 'open' } );
	assert.strictEqual( unset.demoKey, '' );
	assert.deepEqual( unset.errors, [] );

	const set = loadConfig( {
		AUTH_MODE: 'open',
		PUBLIC_DEMO_KEY: '  demo-key-1234567890abcdef  ',
	} );
	assert.strictEqual( set.demoKey, 'demo-key-1234567890abcdef' );
	assert.deepEqual( set.errors, [] );
} );

test( 'GATEWAY_KEY_LABELS populates keyLabels without warnings', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		GATEWAY_KEY_LABELS: 'key-1234567890abcdef=demo-key',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.deepEqual( cfg.warnings, [] );
	assert.strictEqual( cfg.keyLabels.get( 'key-1234567890abcdef' ), 'demo-key' );
} );

test( 'GATEWAY_KEY_LABELS: an unconfigured key warns, a duplicate label errors', () => {
	const unknown = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		GATEWAY_KEY_LABELS: 'ghost-key-1234567890=ghost',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.deepEqual( unknown.errors, [] );
	assert.ok(
		unknown.warnings.some( ( warning ) => warning.includes( 'not configured' ) ),
		'stale key must warn, not fail the boot'
	);

	const duplicate = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo;key-b-1234567890abcdef=demo',
		GATEWAY_KEY_LABELS: 'key-1234567890abcdef=shared;key-b-1234567890abcdef=shared',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
	} );
	assert.ok( duplicate.errors.some( ( error ) => error.includes( 'must be unique' ) ) );
} );

test( 'a policy rule keyed on a raw public key warns about simulation', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
		GATEWAY_POLICY: JSON.stringify( {
			rules: [ { id: 'no-delete', effect: 'deny', tool: { match: 'delete_*' }, key: [ 'key-1234567890abcdef' ] } ],
		} ),
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.ok(
		cfg.warnings.some( ( warning ) => warning.includes( 'raw public key' ) ),
		'raw-key rules cannot replay — warn the operator'
	);
} );

test( 'a policy rule keyed on a label does not warn', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
		GATEWAY_KEY_LABELS: 'key-1234567890abcdef=demo-key',
		NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
		GATEWAY_POLICY: JSON.stringify( {
			rules: [ { id: 'no-delete', effect: 'deny', tool: { match: 'delete_*' }, key: [ 'demo-key' ] } ],
		} ),
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.deepEqual( cfg.warnings, [] );
} );

// ── Cloudflare Access ─────────────────────────────────────────────

const ACCESS_ENV = {
	AUTH_MODE: 'open',
	GATEWAY_PUBLIC_KEYS: 'key-1234567890abcdef=demo',
	NVOOS_SITE_DEMO_URL: 'https://demo.example.com/wp-json/mcp-ai/v1/mcp',
	NVOOS_SITE_DEMO_TOKEN: 'op_demo.SECRET',
};

test( 'Cloudflare Access is inert when unconfigured', () => {
	const cfg = loadConfig( ACCESS_ENV );
	assert.strictEqual( cfg.access.enabled, false );
	assert.deepEqual( cfg.errors, [] );
	assert.deepEqual( cfg.warnings, [] );
} );

test( 'Cloudflare Access config derives the JWKS URI and validates default sites', () => {
	const cfg = loadConfig( {
		...ACCESS_ENV,
		GATEWAY_ACCESS_TEAM_DOMAIN: 'https://team.cloudflareaccess.com/',
		GATEWAY_ACCESS_AUD: 'aud-tag-1234',
		GATEWAY_ACCESS_DEFAULT_SITES: ' demo , ',
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.deepEqual( cfg.warnings, [] );
	assert.strictEqual( cfg.access.enabled, true );
	assert.strictEqual( cfg.access.issuer, 'https://team.cloudflareaccess.com' );
	assert.strictEqual( cfg.access.aud, 'aud-tag-1234' );
	assert.strictEqual(
		cfg.access.jwksUri,
		'https://team.cloudflareaccess.com/cdn-cgi/access/certs'
	);
	assert.deepEqual( cfg.access.defaultSites, [ 'demo' ] );
} );

test( 'Cloudflare Access: a partial configuration is a boot error', () => {
	const errors = [];
	parseAccessConfig( { GATEWAY_ACCESS_TEAM_DOMAIN: 'https://team.cloudflareaccess.com' }, errors );
	assert.ok( errors.some( ( error ) => error.includes( 'must be set together' ) ) );

	const bad = [];
	parseAccessConfig(
		{ GATEWAY_ACCESS_TEAM_DOMAIN: 'http://team.cloudflareaccess.com', GATEWAY_ACCESS_AUD: 'aud' },
		bad
	);
	assert.ok( bad.some( ( error ) => error.includes( 'must be an absolute https URL' ) ) );
} );

test( 'Cloudflare Access: default sites must be configured sites, and none warns', () => {
	const unknown = loadConfig( {
		...ACCESS_ENV,
		GATEWAY_ACCESS_TEAM_DOMAIN: 'https://team.cloudflareaccess.com',
		GATEWAY_ACCESS_AUD: 'aud-tag-1234',
		GATEWAY_ACCESS_DEFAULT_SITES: 'ghost',
	} );
	assert.ok( unknown.errors.some( ( error ) => error.includes( 'GATEWAY_ACCESS_DEFAULT_SITES' ) ) );

	const none = loadConfig( {
		...ACCESS_ENV,
		GATEWAY_ACCESS_TEAM_DOMAIN: 'https://team.cloudflareaccess.com',
		GATEWAY_ACCESS_AUD: 'aud-tag-1234',
	} );
	assert.deepEqual( none.errors, [] );
	assert.ok( none.warnings.some( ( warning ) => warning.includes( 'no_sites_bound' ) ) );
} );

test( 'GATEWAY_ACCESS_REQUIRED_HOSTS normalises hostnames and rejects non-hosts', () => {
	const errors = [];
	const hosts = parseAccessHosts( ' MCP-Private.Test:443 , ok.example ,, ', errors );
	assert.deepEqual( [ ...hosts ], [ 'mcp-private.test', 'ok.example' ] );
	assert.deepEqual( errors, [] );

	const bad = [];
	parseAccessHosts( 'https://nope.example/path', bad );
	assert.strictEqual( bad.length, 1 );
	assert.match( bad[ 0 ], /not a bare hostname/ );
} );

test( 'GATEWAY_ROUTE_LADDER is parsed and unknown slugs are warnings, not errors', () => {
	const base = {
		AUTH_MODE: 'open',
		GATEWAY_PUBLIC_KEYS: 'key-example-1234567890abcd=site-a',
		NVOOS_SITE_SITE_A_URL: 'https://a.example.com/wp-json/mcp-ai/v1/mcp',
		NVOOS_SITE_SITE_A_TOKEN: 'op_a.SECRET',
	};
	const cfg = loadConfig( {
		...base,
		GATEWAY_ROUTE_LADDER: 'get_post:site-a>site-ghost',
	} );
	assert.deepEqual( cfg.errors, [] );
	assert.ok(
		cfg.warnings.some( ( w ) => w.includes( 'site-ghost' ) ),
		'unknown ladder candidate is a warning'
	);
	assert.strictEqual( cfg.routeLadder.length, 1 );
	assert.deepStrictEqual( cfg.routeLadder[ 0 ].candidates, [ 'site-a', 'site-ghost' ] );
} );

test( 'GATEWAY_BREAKER_* parse positive ints with defaults', () => {
	const cfg = loadConfig( { AUTH_MODE: 'open' } );
	assert.strictEqual( cfg.breakerThreshold, 5 );
	assert.strictEqual( cfg.breakerCooldownMs, 30000 );
	assert.strictEqual( cfg.routeLadderMaxAttempts, 3 );

	const custom = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_BREAKER_THRESHOLD: '2',
		GATEWAY_BREAKER_COOLDOWN_MS: '1000',
		GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS: '4',
	} );
	assert.strictEqual( custom.breakerThreshold, 2 );
	assert.strictEqual( custom.breakerCooldownMs, 1000 );
	assert.strictEqual( custom.routeLadderMaxAttempts, 4 );
} );

test( 'GATEWAY_RETRY_SAFE_TOOLS compiles glob matchers', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_RETRY_SAFE_TOOLS: 'get_*,read_*',
	} );
	assert.ok( Array.isArray( cfg.retrySafeTools ) );
	assert.strictEqual( cfg.retrySafeTools.length, 2 );
	assert.ok( cfg.retrySafeTools[ 0 ].test( 'get_post' ) );
} );

test( 'GATEWAY_ADMIN_TOKEN_PREVIOUS warns when set without the current token', () => {
	const cfg = loadConfig( {
		AUTH_MODE: 'open',
		GATEWAY_ADMIN_TOKEN_PREVIOUS: 'prev-admin-token-1234567890',
	} );
	assert.ok( cfg.warnings.some( ( w ) => w.includes( 'GATEWAY_ADMIN_TOKEN_PREVIOUS' ) ) );
	assert.strictEqual( cfg.adminTokenPrevious, 'prev-admin-token-1234567890' );
} );
