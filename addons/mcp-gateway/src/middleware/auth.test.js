// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Auth middleware tests.
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { generateKeyPairSync, sign } from 'crypto';
import express from 'express';
import { authMiddleware, bearerToken, keyMatches, resolveKey } from './auth.js';
import { startTestServer } from '../utils/test-server.js';
import { keyFingerprint } from '../utils/key-labels.js';

const KEY_A = 'key-a-1234567890abcdef';
const KEY_B = 'key-b-1234567890abcdef';
const PREV = 'key-prev-1234567890ab';

// Cloudflare Access fixtures: a real RS256 keypair, signed tokens, and a
// local JWKS endpoint so the middleware exercises the real transport.
const ACCESS_ISSUER = 'https://team.cloudflareaccess.com';
const ACCESS_AUD = '32eafc7626e974616deaf0dc3ce63d7bcbed58a2731e84d06bc3cdf1b53c4228';

const accessKeys = generateKeyPairSync( 'rsa', { modulusLength: 2048 } );
const evilKeys = generateKeyPairSync( 'rsa', { modulusLength: 2048 } );

/** Export a public key as a JWKS entry. */
function jwksEntry( publicKey, kid = 'access-test' ) {
	const jwk = publicKey.export( { format: 'jwk' } );
	jwk.kid = kid;
	jwk.alg = 'RS256';
	jwk.use = 'sig';
	return jwk;
}

const ACCESS_JWK = jwksEntry( accessKeys.publicKey );

/** Base64url-encode a buffer. */
function b64url( input ) {
	return Buffer.from( input ).toString( 'base64url' );
}

/** Sign an Access-shaped token (RS256). */
function signAccessJwt( payload, privateKey = accessKeys.privateKey ) {
	const header = b64url( JSON.stringify( { alg: 'RS256', typ: 'JWT', kid: 'access-test' } ) );
	const body = b64url( JSON.stringify( payload ) );
	const signature = sign( 'sha256', Buffer.from( `${ header }.${ body }` ), privateKey );
	return `${ header }.${ body }.${ b64url( signature ) }`;
}

/** A Cloudflare identity-token payload. */
function accessPayload( overrides = {} ) {
	const nowS = Math.floor( Date.now() / 1000 );
	return {
		aud: [ ACCESS_AUD ],
		email: 'alice@client.example',
		exp: nowS + 3600,
		iat: nowS,
		nbf: nowS,
		iss: ACCESS_ISSUER,
		type: 'app',
		sub: 'user-1',
		country: 'GB',
		...overrides,
	};
}

/** A Cloudflare service-token payload (`sub` empty). */
function servicePayload( overrides = {} ) {
	return accessPayload( {
		email: undefined,
		sub: '',
		common_name: 'client-id.access',
		...overrides,
	} );
}

/** Serve the JWKS the middleware will fetch. */
async function startAccessJwks( jwk = ACCESS_JWK ) {
	const app = express();
	app.get( '/cdn-cgi/access/certs', ( _req, res ) => res.json( { keys: [ jwk ] } ) );
	return startTestServer( app );
}

/** Build a config wired to a local JWKS endpoint. */
async function accessConfig( overrides = {} ) {
	const jwks = await startAccessJwks();
	const cfg = makeConfig( {
		access: {
			enabled: true,
			issuer: ACCESS_ISSUER,
			aud: ACCESS_AUD,
			jwksUri: `${ jwks.baseUrl }/cdn-cgi/access/certs`,
			hosts: new Set(),
			defaultSites: [ 'site-a' ],
			...overrides,
		},
	} );
	return { jwks, cfg };
}

/**
 * Build a minimal config object for the middleware.
 *
 * @param {object} overrides Map overrides.
 * @return {object} Config.
 */
function makeConfig( overrides = {} ) {
	return {
		keys: new Map( [ [ KEY_A, [ 'site-a' ] ], [ KEY_B, [ 'site-b' ] ] ] ),
		previousKeys: new Map(),
		keyLabels: new Map(),
		sites: new Map( [
			[ 'site-a', { slug: 'site-a', url: 'https://a.example.com', token: 'op_a.SECRET' } ],
			[ 'site-b', { slug: 'site-b', url: 'https://b.example.com', token: 'op_b.SECRET' } ],
		] ),
		access: { enabled: false, issuer: '', aud: '', jwksUri: '', hosts: new Set(), defaultSites: [] },
		errors: [],
		...overrides,
	};
}

/**
 * Build an app exposing the authed identity.
 *
 * @param {object} cfg Config.
 * @return {Promise<{baseUrl: string, close: Function}>}
 */
async function startAuthedApp( cfg ) {
	const app = express();
	// `req.hostname` reads X-Forwarded-Host when the app trusts its proxy —
	// the same setting the gateway uses behind Cloudflare.
	app.set( 'trust proxy', true );
	app.set( 'gatewayConfig', cfg );
	app.use( '/mcp', authMiddleware );
	app.get( '/mcp', ( req, res ) =>
		res.json( {
			key: req.gatewayKeyId,
			label: req.gatewayKeyLabel,
			raw: req.gatewayKey,
			sites: req.gatewaySites,
		} )
	);
	return startTestServer( app );
}

test( 'bearerToken extracts and validates the header shape', () => {
	assert.strictEqual( bearerToken( 'Bearer abc' ), 'abc' );
	assert.strictEqual( bearerToken( 'bearer  abc ' ), 'abc' );
	assert.strictEqual( bearerToken( 'Basic abc' ), '' );
	assert.strictEqual( bearerToken( '' ), '' );
} );

test( 'keyMatches is timing-safe and case-sensitive', () => {
	assert.ok( keyMatches( 'abc', 'abc' ) );
	assert.ok( ! keyMatches( 'abc', 'ABC' ) );
	assert.ok( ! keyMatches( '', 'abc' ) );
	assert.ok( ! keyMatches( null, 'abc' ) );
} );

test( 'resolveKey finds current and previous keys', () => {
	const cfg = makeConfig( { previousKeys: new Map( [ [ PREV, [ 'site-a' ] ] ] ) } );
	assert.strictEqual( resolveKey( KEY_B, cfg.keys, cfg.previousKeys ).keyId, KEY_B );
	assert.strictEqual( resolveKey( PREV, cfg.keys, cfg.previousKeys ).keyId, PREV );
	assert.strictEqual( resolveKey( 'nope', cfg.keys, cfg.previousKeys ), null );
} );

test( 'authMiddleware: missing key → 401 with WWW-Authenticate', async () => {
	const { baseUrl, close } = await startAuthedApp( makeConfig() );
	const res = await fetch( `${ baseUrl }/mcp` );
	assert.strictEqual( res.status, 401 );
	assert.match( res.headers.get( 'www-authenticate' ), /^Bearer / );
	const body = await res.json();
	assert.strictEqual( body.error, 'unauthorized' );
	assert.strictEqual( typeof body.message, 'string' );
	await close();
} );

test( 'authMiddleware: wrong key → 401', async () => {
	const { baseUrl, close } = await startAuthedApp( makeConfig() );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: { Authorization: `Bearer ${ 'wrong'.repeat( 8 ) }` },
	} );
	assert.strictEqual( res.status, 401 );
	await close();
} );

test( 'authMiddleware: valid key resolves identity and bindings', async () => {
	const { baseUrl, close } = await startAuthedApp( makeConfig() );
	const res = await fetch( `${ baseUrl }/mcp`, { headers: { Authorization: `Bearer ${ KEY_A }` } } );
	assert.strictEqual( res.status, 200 );
	assert.deepStrictEqual( await res.json(), {
		// The logged identity is a fingerprint, never the key itself.
		key: keyFingerprint( KEY_A ),
		label: null,
		// The raw key stays available to live policy matching only.
		raw: KEY_A,
		sites: [ 'site-a' ],
	} );
	await close();
} );

test( 'authMiddleware: a GATEWAY_KEY_LABELS label becomes the identity', async () => {
	const cfg = makeConfig( { keyLabels: new Map( [ [ KEY_A, 'demo' ] ] ) } );
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, { headers: { Authorization: `Bearer ${ KEY_A }` } } );
	assert.strictEqual( res.status, 200 );
	assert.deepStrictEqual( await res.json(), {
		key: 'demo',
		label: 'demo',
		raw: KEY_A,
		sites: [ 'site-a' ],
	} );
	await close();
} );

test( 'authMiddleware: previous key is accepted during rotation', async () => {
	const cfg = makeConfig( { previousKeys: new Map( [ [ PREV, [ 'site-a' ] ] ] ) } );
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, { headers: { Authorization: `Bearer ${ PREV }` } } );
	assert.strictEqual( res.status, 200 );
	assert.strictEqual( ( await res.json() ).key, keyFingerprint( PREV ) );
	await close();
} );

test( 'authMiddleware: key bound to no configured site → 503 (runtime backstop)', async () => {
	const cfg = makeConfig( {
		keys: new Map( [ [ KEY_A, [ 'ghost-site' ] ] ] ),
	} );
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, { headers: { Authorization: `Bearer ${ KEY_A }` } } );
	assert.strictEqual( res.status, 503 );
	assert.deepStrictEqual( ( await res.json() ).error, 'no_sites_bound' );
	await close();
} );

// ── Cloudflare Access identity ────────────────────────────────────

test( 'authMiddleware: an Access token authenticates without a bearer key', async () => {
	const { jwks, cfg } = await accessConfig();
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: { 'Cf-Access-Jwt-Assertion': signAccessJwt( accessPayload() ) },
	} );
	assert.strictEqual( res.status, 200 );
	assert.deepStrictEqual( await res.json(), {
		key: 'access:user-1',
		label: 'alice@client.example',
		raw: null,
		sites: [ 'site-a' ],
	} );
	await close();
	await jwks.close();
} );

test( 'authMiddleware: a service token maps to a service identity', async () => {
	const { jwks, cfg } = await accessConfig();
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: { 'Cf-Access-Jwt-Assertion': signAccessJwt( servicePayload() ) },
	} );
	assert.strictEqual( res.status, 200 );
	const body = await res.json();
	assert.strictEqual( body.key, 'access:svc:client-id.access' );
	assert.strictEqual( body.label, 'svc:client-id.access' );
	await close();
	await jwks.close();
} );

test( 'authMiddleware: an invalid Access token is rejected, not downgraded to a valid key', async () => {
	const { jwks, cfg } = await accessConfig();
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: {
			Authorization: `Bearer ${ KEY_A }`,
			'Cf-Access-Jwt-Assertion': signAccessJwt( accessPayload(), evilKeys.privateKey ),
		},
	} );
	assert.strictEqual( res.status, 401, 'a bad Access token must not fall through to the static key' );
	assert.strictEqual( ( await res.json() ).error, 'unauthorized' );
	await close();
	await jwks.close();
} );

test( 'authMiddleware: an Access-only host rejects a static key without a token', async () => {
	const { jwks, cfg } = await accessConfig( { hosts: new Set( [ 'mcp-private.test' ] ) } );
	const { baseUrl, close } = await startAuthedApp( cfg );

	const bypass = await fetch( `${ baseUrl }/mcp`, {
		headers: { Authorization: `Bearer ${ KEY_A }`, 'X-Forwarded-Host': 'mcp-private.test' },
	} );
	assert.strictEqual( bypass.status, 401 );
	assert.strictEqual( ( await bypass.json() ).error, 'access_required' );

	const through = await fetch( `${ baseUrl }/mcp`, {
		headers: {
			'Cf-Access-Jwt-Assertion': signAccessJwt( accessPayload() ),
			'X-Forwarded-Host': 'mcp-private.test',
		},
	} );
	assert.strictEqual( through.status, 200 );

	// The public hostname keeps accepting the static key.
	const publicHost = await fetch( `${ baseUrl }/mcp`, {
		headers: { Authorization: `Bearer ${ KEY_A }`, 'X-Forwarded-Host': 'mcp.nvoos.pro' },
	} );
	assert.strictEqual( publicHost.status, 200 );

	await close();
	await jwks.close();
} );

test( 'authMiddleware: the unsigned Access email header is never trusted', async () => {
	const { jwks, cfg } = await accessConfig();
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: { 'Cf-Access-Authenticated-User-Email': 'alice@client.example' },
	} );
	assert.strictEqual( res.status, 401 );
	await close();
	await jwks.close();
} );

test( 'authMiddleware: an Access identity with no default sites fails closed', async () => {
	const { jwks, cfg } = await accessConfig( { defaultSites: [] } );
	const { baseUrl, close } = await startAuthedApp( cfg );
	const res = await fetch( `${ baseUrl }/mcp`, {
		headers: { 'Cf-Access-Jwt-Assertion': signAccessJwt( accessPayload() ) },
	} );
	assert.strictEqual( res.status, 403 );
	assert.strictEqual( ( await res.json() ).error, 'no_sites_bound' );
	await close();
	await jwks.close();
} );
