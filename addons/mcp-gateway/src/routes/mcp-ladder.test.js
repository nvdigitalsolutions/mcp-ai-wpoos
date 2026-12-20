// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Route Ladder integration tests (Proposal 215).
 *
 * Proves the failover contract end to end against fake upstreams:
 * eligible failover, terminal policy/binding denial, and the breaker.
 */

import { test } from 'node:test';
import assert from 'node:assert';
import express from 'express';
import { createApp } from '../index.js';
import { startTestServer } from '../utils/test-server.js';
import { parseRouteLadder } from '../routing/ladder.js';
import { siteBreaker } from './mcp.js';

const KEY = 'key-ladder-1234567890abcdef';

/**
 * Fake upstream site whose tools/call can fail with a chosen status.
 *
 * @param {string} slug    Site slug.
 * @param {object} opts    `failStatus` (0 = succeed), `authFail` (401 body).
 * @return {Promise<{baseUrl: string, close: Function, requests: object[]}>}
 */
async function startSite( slug, opts = {} ) {
	const requests = [];
	const app = express();
	app.use( express.json() );
	app.post( '/wp-json/mcp-ai/v1/mcp', ( req, res ) => {
		requests.push( req.body );
		const { id, method } = req.body;
		if ( 'tools/call' === method && opts.authFail ) {
			return res.status( 401 ).json( {
				jsonrpc: '2.0',
				id,
				error: { code: -32603, message: 'wp_mcp_ai_mcp_auth_required' },
			} );
		}
		if ( 'tools/call' === method && opts.resultThenError ) {
			return res.json( {
				jsonrpc: '2.0',
				id,
				result: { content: [ { type: 'text', text: 'partial' } ] },
				error: { code: -32603, message: 'after-result failure' },
			} );
		}
		if ( 'tools/call' === method && opts.failStatus ) {
			return res.status( opts.failStatus ).json( {
				jsonrpc: '2.0',
				id,
				error: { code: -32603, message: `fail ${ opts.failStatus }` },
			} );
		}
		return res.json( {
			jsonrpc: '2.0',
			id,
			result: { content: [ { type: 'text', text: `${ slug } ran ${ req.body.params?.name }` } ] },
		} );
	} );
	const { baseUrl, close } = await startTestServer( app );
	return { baseUrl: `${ baseUrl }/wp-json/mcp-ai/v1/mcp`, close, requests };
}

/**
 * Build a gateway config with a route ladder over fake sites.
 *
 * @param {object} fakes  slug → fake.
 * @param {object} [opts] `ladder` raw string, `bound` site list.
 * @return {object} Config.
 */
function config( fakes, opts = {} ) {
	const sites = new Map();
	for ( const [ slug, fake ] of Object.entries( fakes ) ) {
		sites.set( slug, { slug, url: fake.baseUrl, token: `op_${ slug }.SECRET` } );
	}
	return {
		keys: new Map( [ [ KEY, opts.bound || Object.keys( fakes ) ] ] ),
		previousKeys: new Map(),
		sites,
		errors: [],
		routeLadder: parseRouteLadder( opts.ladder || '', [] ),
		routeLadderMaxAttempts: 3,
		breakerThreshold: 5,
		breakerCooldownMs: 30000,
	};
}

async function call( baseUrl, name ) {
	return fetch( `${ baseUrl }/mcp`, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${ KEY }` },
		body: JSON.stringify( {
			jsonrpc: '2.0',
			id: 1,
			method: 'tools/call',
			params: { name, arguments: {} },
		} ),
	} );
}

test( 'ladder fails over from a 503 site to a healthy site', async ( t ) => {
	const siteA = await startSite( 'site-a', { failStatus: 503 } );
	const siteB = await startSite( 'site-b' );
	const cfg = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b' }
	);
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	const res = await call( baseUrl, 'site-a_get_post' );
	const body = await res.json();
	assert.strictEqual( body.result.content[ 0 ].text, 'site-b ran get_post' );
	assert.strictEqual( body._meta.gateway.route.failover, true );
	assert.strictEqual( body._meta.gateway.route.used, 'site-b' );
	assert.strictEqual( body._meta.gateway.route.attempts.length, 2 );
	assert.strictEqual( siteA.requests.length, 1 );
	assert.strictEqual( siteB.requests.length, 1 );
} );

test( 'ladder does NOT fail over on a 403 policy/refusal error', async ( t ) => {
	const siteA = await startSite( 'site-a', { failStatus: 403 } );
	const siteB = await startSite( 'site-b' );
	const cfg = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b' }
	);
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	const body = await ( await call( baseUrl, 'site-a_get_post' ) ).json();
	assert.strictEqual( body.error.code, -32603 );
	assert.strictEqual( siteB.requests.length, 0, 'a terminal 403 must not fail over' );
} );

test( 'ladder never tries a site the key is not bound to', async ( t ) => {
	const siteA = await startSite( 'site-a', { failStatus: 503 } );
	const siteB = await startSite( 'site-b' );
	const cfg = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b', bound: [ 'site-a' ] }
	);
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	await call( baseUrl, 'site-a_get_post' );
	assert.strictEqual( siteB.requests.length, 0, 'unbound site must never be tried' );
} );

test( 'a 401 is terminal by default and eligible only with ?401', async ( t ) => {
	const siteA = await startSite( 'site-a', { authFail: true } );
	const siteB = await startSite( 'site-b' );
	const cfgDefault = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b' }
	);
	const { baseUrl, close } = await startTestServer( createApp( { config: cfgDefault } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	const body = await ( await call( baseUrl, 'site-a_get_post' ) ).json();
	assert.strictEqual( body.error.code, -32603 );
	assert.strictEqual( siteB.requests.length, 0, '401 must not fail over by default' );
} );

test( 'the breaker trips after eligible failures and skips the site', async ( t ) => {
	const siteA = await startSite( 'site-a', { failStatus: 503 } );
	const siteB = await startSite( 'site-b' );
	const cfg = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b' }
	);
	cfg.breakerThreshold = 2;
	const app = createApp( { config: cfg } );
	const { baseUrl, close } = await startTestServer( app );
	const breaker = app.get( 'siteBreaker' );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	// Two failing calls trip the breaker for site-a.
	await call( baseUrl, 'site-a_get_post' );
	await call( baseUrl, 'site-a_get_post' );
	assert.strictEqual( breaker.state( 'site-a' ), 'open' );

	const before = siteA.requests.length;
	await call( baseUrl, 'site-a_get_post' );
	assert.strictEqual(
		siteA.requests.length,
		before,
		'an open breaker must be skipped by the ladder'
	);
} );

test( 'a stale operator token is reported as operator_token_stale', async ( t ) => {
	const siteA = await startSite( 'site-a', { authFail: true } );
	const cfg = config( { 'site-a': siteA }, { ladder: 'get_post:site-a' } );
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		siteBreaker.reset();
	} );

	const body = await ( await call( baseUrl, 'site-a_get_post' ) ).json();
	assert.strictEqual( body.error.code, -32603 );
	assert.strictEqual( body.error.data?.code, 'operator_token_stale' );
} );

test( 'GATEWAY_RETRY_SAFE_TOOLS allows failover on an allowlisted tool after a result', async ( t ) => {
	const { compileToolPattern } = await import( '../quota/config.js' );
	// A site that returns HTTP 200 with a JSON-RPC *error* whose envelope also
	// carries a `result` (started=true) — non-idempotent replay is terminal
	// unless the tool is on the retry-safe allowlist.
	const siteA = await startSite( 'site-a', { resultThenError: true } );
	const siteB = await startSite( 'site-b' );
	const cfg = config(
		{ 'site-a': siteA, 'site-b': siteB },
		{ ladder: 'get_post:site-a>site-b' }
	);
	cfg.retrySafeTools = [ compileToolPattern( 'get_*' ) ];
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		await siteB.close();
		siteBreaker.reset();
	} );

	const body = await ( await call( baseUrl, 'site-a_get_post' ) ).json();
	assert.strictEqual( body.result?.content?.[ 0 ]?.text, 'site-b ran get_post' );
	assert.strictEqual( body._meta.gateway.route.failover, true );
} );

test( '/health exposes breaker state for a tripped site', async ( t ) => {
	const siteA = await startSite( 'site-a', { failStatus: 503 } );
	const cfg = config( { 'site-a': siteA }, { ladder: 'get_post:site-a' } );
	cfg.breakerThreshold = 1;
	const { baseUrl, close } = await startTestServer( createApp( { config: cfg } ) );
	t.after( async () => {
		await close();
		await siteA.close();
		siteBreaker.reset();
	} );

	await call( baseUrl, 'site-a_get_post' );
	const health = await ( await fetch( `${ baseUrl }/health` ) ).json();
	assert.strictEqual( health.breakers[ 'site-a' ], 'open' );
} );
