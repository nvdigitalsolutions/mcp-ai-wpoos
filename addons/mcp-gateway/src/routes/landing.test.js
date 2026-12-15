// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Landing page tests — OAuth-first own-site story, placeholder
 * behavior without a sandbox key, and the `PUBLIC_DEMO_KEY` sandbox section
 * (single occurrence + HTML escaping).
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { createApp } from '../index.js';
import { startTestServer } from '../utils/test-server.js';

const KEY = 'key-1234567890abcdef';

function makeConfig( demoKey = '' ) {
	return {
		keys: new Map( [ [ KEY, [ 'site-a' ] ] ] ),
		previousKeys: new Map(),
		sites: new Map( [
			[ 'site-a', { slug: 'site-a', url: 'https://a.example.com/wp-json/mcp-ai/v1/mcp', token: 'op_a.SECRET' } ],
		] ),
		demoKey,
		errors: [],
	};
}

test( 'GET / without a sandbox key serves the OAuth-first page', async () => {
	const { baseUrl, close } = await startTestServer( createApp( { config: makeConfig() } ) );
	const res = await fetch( `${ baseUrl }/` );
	assert.strictEqual( res.status, 200 );
	assert.match( res.headers.get( 'content-type' ), /text\/html/ );
	const body = await res.text();
	assert.match( body, /OAuth 2\.1/ );
	assert.match( body, /oauth-protected-resource/ );
	assert.match( body, /Each signed-in account reaches only the NV oOS sites bound to it/ );
	assert.match( body, /Keys are issued by the operator/ );
	assert.match( body, /Bearer &lt;your-key&gt;/ );
	assert.match( body, /YOUR_KEY/ );
	assert.doesNotMatch( body, /public demo key/i );
	assert.doesNotMatch( body, /Sandbox — read-only key/ );
	assert.doesNotMatch( body, /__DEMO_SECTION__/ );
	assert.doesNotMatch( body, /demo_get_environment_status/ );
	assert.doesNotMatch( body, /Bearer key-1234567890abcdef/ );
	await close();
} );

test( 'GET / with a sandbox key renders it only in the sandbox section', async () => {
	const demoKey = 'demo-key-1234567890abcdef';
	const { baseUrl, close } = await startTestServer( createApp( { config: makeConfig( demoKey ) } ) );
	const res = await fetch( `${ baseUrl }/` );
	assert.strictEqual( res.status, 200 );
	const body = await res.text();
	assert.match( body, /OAuth 2\.1/ );
	assert.match( body, /Sandbox — read-only key/ );
	assert.match( body, /demo_get_environment_status/ );
	assert.match( body, /demo_deep_research/ );
	assert.match( body, /Authorization: Bearer demo-key-1234567890abcdef/ );
	// The sandbox key appears once and is never substituted into the
	// primary OAuth / API-key examples.
	assert.strictEqual( body.split( demoKey ).length - 1, 1 );
	assert.match( body, /"Authorization": "Bearer YOUR_KEY"/ );
	assert.match( body, /MCP_AI_TOKEN=&lt;your-key&gt;/ );
	assert.doesNotMatch( body, /__DEMO_KEY__/ );
	await close();
} );

test( 'GET / escapes HTML metacharacters in the sandbox key', async () => {
	const raw = 'demo<>&"\'';
	const { baseUrl, close } = await startTestServer( createApp( { config: makeConfig( raw ) } ) );
	const body = await ( await fetch( `${ baseUrl }/` ) ).text();
	assert.match( body, /Authorization: Bearer demo&lt;&gt;&amp;&quot;&#39;/ );
	assert.doesNotMatch( body, /Authorization: Bearer demo<>&"\'/ );
	await close();
} );
