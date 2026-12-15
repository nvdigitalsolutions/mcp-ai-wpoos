// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Resource-server pure helpers: advertised reach, per-user site
 * binding and the RFC 9728 metadata document.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
	advertisedSites,
	supportedScopes,
	sitesFromUserClaims,
	buildProtectedResourceDocument,
} from './resource-server.js';

function makeConfig( overrides = {} ) {
	const sites = new Map( [
		[ 'site-a', { slug: 'site-a', url: 'https://a.example/mcp', token: 'op_a.SECRET' } ],
		[ 'site-b', { slug: 'site-b', url: 'https://b.example/mcp', token: 'op_b.SECRET' } ],
	] );
	return {
		sites,
		oauth: {
			enabled: true,
			issuer: 'https://auth.example.com/',
			jwksUri: 'https://auth.example.com/.well-known/jwks.json',
			resource: 'https://mcp.nvoos.pro',
			defaultSites: [],
			publicSites: [],
			userSites: new Map(),
			userSiteClaim: '',
			...overrides,
		},
	};
}

test( 'supportedScopes advertises every configured site without an allowlist', () => {
	const cfg = makeConfig();
	assert.deepEqual( advertisedSites( cfg ), [ 'site-a', 'site-b' ] );
	assert.deepEqual( supportedScopes( cfg ), [ 'site:read', 'site:site-a', 'site:site-b' ] );
} );

test( 'GATEWAY_OAUTH_PUBLIC_SITES narrows advertised reach and the metadata document', () => {
	const cfg = makeConfig( { publicSites: [ 'site-b' ] } );
	assert.deepEqual( advertisedSites( cfg ), [ 'site-b' ] );
	assert.deepEqual( supportedScopes( cfg ), [ 'site:read', 'site:site-b' ] );
	const doc = buildProtectedResourceDocument( cfg );
	assert.deepEqual( doc.scopes_supported, [ 'site:read', 'site:site-b' ] );
} );

test( 'sitesFromUserClaims resolves the identity map by email, then subject', () => {
	const cfg = makeConfig( {
		userSites: new Map( [
			[ 'alice@example.com', [ 'site-a' ] ],
			[ 'auth0|carol', [ 'site-b' ] ],
		] ),
	} );
	assert.deepEqual( sitesFromUserClaims( { email: 'Alice@Example.com' }, cfg ), [ 'site-a' ] );
	assert.deepEqual( sitesFromUserClaims( { sub: 'auth0|carol' }, cfg ), [ 'site-b' ] );
	assert.deepEqual( sitesFromUserClaims( { sub: 'auth0|nobody' }, cfg ), [] );
} );

test( 'sitesFromUserClaims skips unverified emails but still uses the subject', () => {
	const cfg = makeConfig( {
		userSites: new Map( [ [ 'alice@example.com', [ 'site-a' ] ] ] ),
	} );
	assert.deepEqual(
		sitesFromUserClaims( { email: 'alice@example.com', email_verified: false, sub: 'auth0|x' }, cfg ),
		[]
	);
} );

test( 'sitesFromUserClaims gives the site claim precedence and drops unknown slugs', () => {
	const cfg = makeConfig( {
		userSites: new Map( [ [ 'alice@example.com', [ 'site-a' ] ] ] ),
		userSiteClaim: 'https://nvoos.pro/sites',
	} );
	assert.deepEqual(
		sitesFromUserClaims(
			{ email: 'alice@example.com', 'https://nvoos.pro/sites': [ 'site-b', 'ghost' ] },
			cfg
		),
		[ 'site-b' ]
	);
	assert.deepEqual(
		sitesFromUserClaims( { sub: 'x', 'https://nvoos.pro/sites': 'site-b ghost' }, cfg ),
		[ 'site-b' ]
	);
} );
