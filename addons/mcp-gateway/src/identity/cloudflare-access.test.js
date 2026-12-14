// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Cloudflare Access token verification tests.
 *
 * Real RSA keys, a fake JWKS transport and an injected clock — no network,
 * no dependencies. The token shapes come from Cloudflare's application-token
 * documentation: identity tokens carry `sub` + `email`; service tokens carry
 * `common_name` with `sub` as an empty string (or absent on newer tokens).
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { generateKeyPairSync, sign } from 'crypto';
import {
	accessEnabled,
	accessJwksUri,
	audienceHasTag,
	accessIdentity,
	verifyAccessToken,
} from './cloudflare-access.js';

/** Base64url-encode a buffer. */
function b64url( input ) {
	return Buffer.from( input ).toString( 'base64url' );
}

/** Build an RS256 keypair + JWKS entry. */
function makeRsaKeys( kid = 'access-key' ) {
	const { publicKey, privateKey } = generateKeyPairSync( 'rsa', { modulusLength: 2048 } );
	const jwk = publicKey.export( { format: 'jwk' } );
	jwk.kid = kid;
	jwk.alg = 'RS256';
	jwk.use = 'sig';
	return { privateKey, jwk };
}

/** Sign a compact JWT. */
function signJwt( payload, privateKey, header = {} ) {
	const fullHeader = { alg: 'RS256', typ: 'JWT', kid: 'access-key', ...header };
	const encodedHeader = b64url( JSON.stringify( fullHeader ) );
	const encodedPayload = b64url( JSON.stringify( payload ) );
	const signature = sign( 'sha256', Buffer.from( `${ encodedHeader }.${ encodedPayload }` ), privateKey );
	return `${ encodedHeader }.${ encodedPayload }.${ b64url( signature ) }`;
}

const TEAM_DOMAIN = 'https://example-team.cloudflareaccess.com';
const AUD = '32eafc7626e974616deaf0dc3ce63d7bcbed58a2731e84d06bc3cdf1b53c4228';

const ACCESS_CFG = {
	enabled: true,
	issuer: TEAM_DOMAIN,
	aud: AUD,
	jwksUri: `${ TEAM_DOMAIN }/cdn-cgi/access/certs`,
};

const NOW = 1_800_000_000_000; // ms epoch.

/** Fake JWKS transport with a call counter. */
function fakeFetch( jwk ) {
	let calls = 0;
	const impl = async () => {
		calls += 1;
		return { ok: true, json: async () => ( { keys: [ jwk ] } ) };
	};
	impl.calls = () => calls;
	return impl;
}

/** An identity-based token payload, per Cloudflare's docs. */
function userPayload( overrides = {} ) {
	return {
		aud: [ AUD ],
		email: 'alice@client.example',
		exp: Math.floor( NOW / 1000 ) + 3600,
		iat: Math.floor( NOW / 1000 ),
		nbf: Math.floor( NOW / 1000 ),
		iss: TEAM_DOMAIN,
		type: 'app',
		identity_nonce: '6ei69kawdKzMIAPF',
		sub: '7335d417-61da-459d-899c-0a01c76a2f94',
		country: 'GB',
		...overrides,
	};
}

/** A service-token payload, per Cloudflare's docs. */
function servicePayload( overrides = {} ) {
	return {
		type: 'app',
		aud: [ AUD ],
		exp: Math.floor( NOW / 1000 ) + 3600,
		iss: TEAM_DOMAIN,
		common_name: 'e367826f93b8d71185e03fe518aff3b4.access',
		iat: Math.floor( NOW / 1000 ),
		sub: '',
		...overrides,
	};
}

/** Run a verification with a fresh cache and injected clock. */
function verify( token, cfg = ACCESS_CFG, deps = {} ) {
	return verifyAccessToken( token, cfg, { now: () => NOW, cache: new Map(), ...deps } );
}

test( 'accessEnabled and accessJwksUri follow the config shape', () => {
	assert.equal( accessEnabled( null ), false );
	assert.equal( accessEnabled( { access: { enabled: false } } ), false );
	assert.equal( accessEnabled( { access: { enabled: true } } ), true );
	assert.equal(
		accessJwksUri( 'https://team.cloudflareaccess.com/' ),
		'https://team.cloudflareaccess.com/cdn-cgi/access/certs'
	);
	assert.equal(
		accessJwksUri( 'https://team.cloudflareaccess.com' ),
		'https://team.cloudflareaccess.com/cdn-cgi/access/certs'
	);
} );

test( 'audienceHasTag is an exact membership test', () => {
	assert.equal( audienceHasTag( [ AUD ], AUD ), true );
	assert.equal( audienceHasTag( AUD, AUD ), true );
	assert.equal( audienceHasTag( [ 'other', AUD ], AUD ), true );
	assert.equal( audienceHasTag( [ AUD + 'x' ], AUD ), false );
	assert.equal( audienceHasTag( 'https://team.cloudflareaccess.com', AUD ), false );
	assert.equal( audienceHasTag( AUD, '' ), false );
	assert.equal( audienceHasTag( undefined, AUD ), false );
} );

test( 'accessIdentity distinguishes people, service tokens and neither', () => {
	const person = accessIdentity( userPayload() );
	assert.deepEqual( person, {
		id: 'access:7335d417-61da-459d-899c-0a01c76a2f94',
		label: 'alice@client.example',
		kind: 'user',
		email: 'alice@client.example',
	} );

	const service = accessIdentity( servicePayload() );
	assert.deepEqual( service, {
		id: 'access:svc:e367826f93b8d71185e03fe518aff3b4.access',
		label: 'svc:e367826f93b8d71185e03fe518aff3b4.access',
		kind: 'service',
		email: '',
	} );

	// Newer service tokens omit `sub` entirely.
	const omitted = accessIdentity( servicePayload( { sub: undefined } ) );
	assert.equal( omitted.kind, 'service' );

	// A person without an email still gets a stable id.
	const noEmail = accessIdentity( userPayload( { email: undefined } ) );
	assert.equal( noEmail.id, 'access:7335d417-61da-459d-899c-0a01c76a2f94' );
	assert.equal( noEmail.label, null );

	// Neither identity shape → fail closed.
	assert.equal( accessIdentity( { aud: [ AUD ], type: 'app' } ), null );
	assert.equal( accessIdentity( { sub: '   ', common_name: '' } ), null );
} );

test( 'a valid identity token returns claims and a person identity', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const fetchImpl = fakeFetch( jwk );
	const result = await verify( signJwt( userPayload(), privateKey ), ACCESS_CFG, { fetchImpl } );

	assert.equal( result.ok, true );
	assert.equal( result.identity.kind, 'user' );
	assert.equal( result.identity.id, 'access:7335d417-61da-459d-899c-0a01c76a2f94' );
	assert.equal( result.identity.label, 'alice@client.example' );
	assert.equal( result.claims.country, 'GB' );
	assert.equal( fetchImpl.calls(), 1 );
} );

test( 'a valid service token returns a service identity', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const result = await verify( signJwt( servicePayload(), privateKey ), ACCESS_CFG, {
		fetchImpl: fakeFetch( jwk ),
	} );

	assert.equal( result.ok, true );
	assert.equal( result.identity.kind, 'service' );
	assert.equal( result.identity.id, 'access:svc:e367826f93b8d71185e03fe518aff3b4.access' );
} );

test( 'a token signed with a different key fails closed', async () => {
	const { jwk } = makeRsaKeys();
	const { privateKey: evil } = makeRsaKeys();
	const result = await verify( signJwt( userPayload(), evil ), ACCESS_CFG, {
		fetchImpl: fakeFetch( jwk ),
	} );
	assert.equal( result.ok, false );
	assert.equal( result.error, 'bad_signature' );
} );

test( 'issuer, audience, type, expiry and nbf mismatches are rejected', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const deps = { fetchImpl: fakeFetch( jwk ) };

	const cases = [
		{ payload: userPayload( { iss: 'https://evil.cloudflareaccess.com' } ), error: 'invalid_issuer' },
		{ payload: userPayload( { aud: [ 'another-application' ] } ), error: 'invalid_audience' },
		{ payload: userPayload( { aud: undefined } ), error: 'invalid_audience' },
		{ payload: userPayload( { type: 'org' } ), error: 'invalid_type' },
		{ payload: userPayload( { exp: Math.floor( NOW / 1000 ) - 3600 } ), error: 'expired_token' },
		{ payload: userPayload( { exp: undefined } ), error: 'expired_token' },
		{ payload: userPayload( { nbf: Math.floor( NOW / 1000 ) + 3600 } ), error: 'invalid_token' },
		{ payload: { aud: [ AUD ], iss: TEAM_DOMAIN, type: 'app', exp: Math.floor( NOW / 1000 ) + 60 }, error: 'invalid_identity' },
	];

	for ( const { payload, error } of cases ) {
		const result = await verify( signJwt( payload, privateKey ), ACCESS_CFG, deps );
		assert.equal( result.ok, false, `expected failure for ${ error }` );
		assert.equal( result.error, error, `${ error } expected, got ${ result.error }` );
	}
} );

test( 'a type-less token is accepted; the audience still binds it', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const result = await verify( signJwt( userPayload( { type: undefined } ), privateKey ), ACCESS_CFG, {
		fetchImpl: fakeFetch( jwk ),
	} );
	assert.equal( result.ok, true );
} );

test( 'clock skew tolerates a just-expired token but not an old one', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const deps = { fetchImpl: fakeFetch( jwk ) };

	const withinSkew = await verify(
		signJwt( userPayload( { exp: Math.floor( NOW / 1000 ) - 30 } ), privateKey ),
		ACCESS_CFG,
		deps
	);
	assert.equal( withinSkew.ok, true );

	const beyondSkew = await verify(
		signJwt( userPayload( { exp: Math.floor( NOW / 1000 ) - 120 } ), privateKey ),
		ACCESS_CFG,
		deps
	);
	assert.equal( beyondSkew.error, 'expired_token' );
} );

test( 'only RS256 is accepted and a kid is required', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const deps = { fetchImpl: fakeFetch( jwk ) };

	const algNone = await verify( signJwt( userPayload(), privateKey, { alg: 'none' } ), ACCESS_CFG, deps );
	assert.equal( algNone.error, 'invalid_token' );

	const es256 = await verify( signJwt( userPayload(), privateKey, { alg: 'ES256' } ), ACCESS_CFG, deps );
	assert.equal( es256.error, 'invalid_token' );

	const noKid = await verify( signJwt( userPayload(), privateKey, { kid: '' } ), ACCESS_CFG, deps );
	assert.equal( noKid.error, 'invalid_token' );
} );

test( 'a failing JWKS transport fails closed', async () => {
	const { privateKey } = makeRsaKeys();
	const result = await verify( signJwt( userPayload(), privateKey ), ACCESS_CFG, {
		fetchImpl: async () => {
			throw new Error( 'network down' );
		},
	} );
	assert.equal( result.error, 'unknown_kid' );
} );

test( 'the JWKS cache serves repeat validations, and an unknown kid refetches', async () => {
	const { privateKey, jwk } = makeRsaKeys();
	const fetchImpl = fakeFetch( jwk );
	const cache = new Map();
	const deps = { now: () => NOW, fetchImpl, cache };

	const first = await verifyAccessToken( signJwt( userPayload(), privateKey ), ACCESS_CFG, deps );
	const second = await verifyAccessToken( signJwt( userPayload(), privateKey ), ACCESS_CFG, deps );
	assert.equal( first.ok, true );
	assert.equal( second.ok, true );
	assert.equal( fetchImpl.calls(), 1, 'cache serves the second validation' );

	// Pre-warm with a set that predates a rotation: one refetch, then fail.
	const rotated = new Map();
	rotated.set( ACCESS_CFG.jwksUri, { fetchedAt: NOW, keys: new Map( [ [ 'old-key', jwk ] ] ) } );
	const third = await verifyAccessToken(
		signJwt( userPayload(), privateKey, { kid: 'missing-key' } ),
		ACCESS_CFG,
		{ now: () => NOW, fetchImpl, cache: rotated }
	);
	assert.equal( third.error, 'unknown_kid' );
	assert.equal( fetchImpl.calls(), 3, 'one cache hit + one stale fetch + one rotation refetch' );
} );

test( 'verification is inert when Access is not configured', async () => {
	const result = await verifyAccessToken( 'anything', { enabled: false } );
	assert.equal( result.error, 'access_disabled' );
} );
