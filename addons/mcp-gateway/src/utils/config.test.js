// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tests for the OAuth configuration parsing (config.js).
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadConfig, parseOAuthConfig, parsePublicSlugs, normalizeIssuer, issuerUrl } from './config.js';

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
