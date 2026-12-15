// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Tests for the Cloudflare Access Worker front door.
 *
 * The suite injects a fake fetch and pins the two security-relevant
 * behaviours the owner runbook relies on: an unauthenticated request fails
 * closed without calling the upstream, and an authenticated request forwards
 * the signed assertion without leaking hop-by-hop headers or the Access
 * cookie. The response status, headers, and body must pass through unchanged.
 */

import test from 'node:test';
import assert from 'node:assert/strict';

import { handleRequest } from './index.js';

const PRIVATE_URL = 'https://mcp-private.nvoos.pro/mcp?trace=1';
const BODY = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';

/**
 * Build an incoming request with the headers Cloudflare would send.
 *
 * @param {object} [options] Request overrides.
 * @return {Request} Incoming request.
 */
function makeRequest( { method = 'POST', assertion = 'signed-token', headers = {} } = {} ) {
	const all = new Headers( headers );
	if ( assertion ) {
		all.set( 'cf-access-jwt-assertion', assertion );
	}
	const body = 'GET' === method || 'HEAD' === method ? undefined : BODY;
	return new Request( PRIVATE_URL, { method, headers: all, body } );
}

test( 'fails closed without a Cf-Access-Jwt-Assertion header', async () => {
	let called = false;
	const response = await handleRequest( makeRequest( { assertion: null } ), {
		fetchImpl: async () => {
			called = true;
			return new Response( 'should not reach upstream' );
		},
	} );

	assert.equal( response.status, 401 );
	assert.equal( await response.text(), 'Access required' );
	assert.equal( called, false, 'the upstream must not be called' );
} );

test( 'forwards the assertion, strips hop headers, and preserves the path and query', async () => {
	let seen;
	const response = await handleRequest(
		makeRequest( {
			headers: {
				host: 'mcp-private.nvoos.pro',
				cookie: 'CF_Authorization=secret',
				'content-type': 'application/json',
				'x-request-id': 'abc',
			},
		} ),
		{
			fetchImpl: async ( url, init ) => {
				seen = { url, init };
				return new Response( 'ok' );
			},
		}
	);

	assert.equal( response.status, 200 );
	assert.equal( seen.url, 'https://mcp.nvoos.pro/mcp?trace=1' );
	assert.equal( seen.init.method, 'POST' );
	assert.equal( seen.init.headers.get( 'cf-access-jwt-assertion' ), 'signed-token' );
	assert.equal( seen.init.headers.get( 'x-request-id' ), 'abc' );
	assert.equal( seen.init.headers.get( 'cookie' ), null );
	assert.equal( seen.init.headers.get( 'host' ), null );
	assert.equal( seen.init.headers.get( 'content-length' ), null );
	assert.equal( await new Response( seen.init.body ).text(), BODY );
} );

test( 'streams the upstream status, headers, and body through', async () => {
	const response = await handleRequest( makeRequest(), {
		fetchImpl: async () =>
			new Response( 'upstream-body', {
				status: 201,
				headers: {
					'content-type': 'text/plain',
					'x-upstream': 'yes',
				},
			} ),
	} );

	assert.equal( response.status, 201 );
	assert.equal( response.headers.get( 'content-type' ), 'text/plain' );
	assert.equal( response.headers.get( 'x-upstream' ), 'yes' );
	assert.equal( await response.text(), 'upstream-body' );
} );

test( 'does not send a body for GET', async () => {
	let init;
	await handleRequest( makeRequest( { method: 'GET' } ), {
		fetchImpl: async ( _url, options ) => {
			init = options;
			return new Response( 'ok' );
		},
	} );

	assert.equal( init.method, 'GET' );
	assert.equal( init.body, undefined );
} );

test( 'uses the configured upstream origin', async () => {
	let url;
	await handleRequest( makeRequest(), {
		upstreamOrigin: 'https://gateway.example.com',
		fetchImpl: async ( target ) => {
			url = target;
			return new Response( 'ok' );
		},
	} );

	assert.equal( url, 'https://gateway.example.com/mcp?trace=1' );
} );
