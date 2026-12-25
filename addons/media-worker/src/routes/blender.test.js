// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Tests for the Blender worker forwarder (Proposal 233 §A1-11).
 *
 * Mirrors the Python forwarder tests: 503 when unset, 502 when upstream
 * throws, forward+relay on success.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { blenderWorkerBaseUrl, forwardToBlender } from './blender.js';

test( 'blenderWorkerBaseUrl returns null when unset', () => {
	assert.equal( blenderWorkerBaseUrl( {} ), null );
} );

test( 'blenderWorkerBaseUrl rejects non-http protocols', () => {
	assert.equal( blenderWorkerBaseUrl( { BLENDER_WORKER_URL: 'file:///etc/passwd' } ), null );
} );

test( 'blenderWorkerBaseUrl accepts http', () => {
	const url = blenderWorkerBaseUrl( { BLENDER_WORKER_URL: 'http://127.0.0.1:3300' } );
	assert.notEqual( url, null );
} );

test( 'forwardToBlender returns 503 when unset', async () => {
	const res = await forwardToBlender( 'api/blender/scene', {}, { baseUrl: null } );
	assert.equal( res.statusCode, 503 );
	assert.equal( res.body.error, 'service_not_configured' );
} );

test( 'forwardToBlender returns 502 when upstream throws', async () => {
	const res = await forwardToBlender(
		'api/blender/scene',
		{},
		{
			baseUrl: new URL( 'http://127.0.0.1:3300' ),
			fetchFn: async () => {
				throw new Error( 'boom' );
			},
		}
	);
	assert.equal( res.statusCode, 502 );
	assert.equal( res.body.error, 'upstream_unreachable' );
} );

test( 'forwardToBlender relays status and body verbatim', async () => {
	const res = await forwardToBlender(
		'api/blender/scene',
		{ floor_plan: {} },
		{
			baseUrl: new URL( 'http://127.0.0.1:3300' ),
			fetchFn: async () => ( {
				status: 200,
				json: async () => ( { success: true, result: { scene_id: 'x' } } ),
			} ),
		}
	);
	assert.equal( res.statusCode, 200 );
	assert.equal( res.body.success, true );
} );
