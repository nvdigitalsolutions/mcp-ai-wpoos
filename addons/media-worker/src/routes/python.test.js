// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Tests for the Python worker forwarder (Proposal 221 Phase 2).
 *
 * The forwarder mirrors the full-Crawl4AI proxy (routes/crawl.js): 503 when
 * MEDIA_WORKER_PY_URL is unset, 502 when the upstream fetch throws, and a
 * verbatim relay otherwise.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { forwardToPython, pythonWorkerBaseUrl } from './python.js';

/** Fake upstream fetch capturing calls. */
function fakeUpstreamFetch( responder ) {
	const calls = [];
	const fetchFn = async ( url, init ) => {
		calls.push( { url, init } );
		return responder( url, init, calls.length );
	};
	return { fetchFn, calls };
}

const bufferPayload = {
	geometry: { type: 'Polygon', coordinates: [[ [ 0, 0 ], [ 2, 0 ], [ 2, 2 ], [ 0, 2 ], [ 0, 0 ] ]] },
	distance: 1,
};

test( 'pythonWorkerBaseUrl returns null when unset or invalid', () => {
	assert.equal( pythonWorkerBaseUrl( {} ), null );
	assert.equal( pythonWorkerBaseUrl( { MEDIA_WORKER_PY_URL: 'ftp://x' } ), null );
	assert.equal( pythonWorkerBaseUrl( { MEDIA_WORKER_PY_URL: 'not a url' } ), null );
	assert.ok( pythonWorkerBaseUrl( { MEDIA_WORKER_PY_URL: 'http://media-worker-py:3200' } ) instanceof URL );
} );

test( 'forwardToPython answers 503 service_not_configured without MEDIA_WORKER_PY_URL', async () => {
	const { statusCode, body } = await forwardToPython( 'geometry', 'buffer', bufferPayload, { baseUrl: null } );
	assert.equal( statusCode, 503 );
	assert.equal( body.error, 'service_not_configured' );
} );

test( 'forwardToPython forwards to /api/py/geometry/buffer and relays the response', async () => {
	const { fetchFn, calls } = fakeUpstreamFetch( async () => new Response( JSON.stringify( { success: true, type: 'Polygon' } ), { status: 200 } ) );
	const { statusCode, body } = await forwardToPython(
		'geometry',
		'buffer',
		bufferPayload,
		{ baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn }
	);
	assert.equal( statusCode, 200 );
	assert.equal( body.success, true );
	assert.equal( calls.length, 1 );
	assert.equal( calls[ 0 ].url, 'http://media-worker-py:3200/api/py/geometry/buffer' );
	assert.equal( calls[ 0 ].init.method, 'POST' );
	const sent = JSON.parse( calls[ 0 ].init.body );
	assert.equal( sent.distance, 1 );
} );

test( 'forwardToPython relays an upstream 400 verbatim', async () => {
	const { fetchFn } = fakeUpstreamFetch( async () => new Response( JSON.stringify( { success: false, error: 'bad geometry' } ), { status: 400 } ) );
	const { statusCode, body } = await forwardToPython( 'geometry', 'buffer', {}, { baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn } );
	assert.equal( statusCode, 400 );
	assert.equal( body.error, 'bad geometry' );
} );

test( 'forwardToPython answers 502 upstream_unreachable when the fetch throws', async () => {
	const fetchFn = async () => {
		throw new Error( 'ECONNREFUSED' );
	};
	const { statusCode, body } = await forwardToPython(
		'geometry',
		'buffer',
		bufferPayload,
		{ baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn }
	);
	assert.equal( statusCode, 502 );
	assert.equal( body.error, 'upstream_unreachable' );
} );

test( 'forwardToPython forwards the X-Site-Token header when configured', async () => {
	const { fetchFn, calls } = fakeUpstreamFetch( async () => new Response( '{}', { status: 200 } ) );
	await forwardToPython( 'geometry', 'union', { a: {}, b: {} }, { baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn, token: 'secret-token' } );
	assert.equal( calls[ 0 ].init.headers[ 'X-Site-Token' ], 'secret-token' );
} );

test( 'base URL path prefix is preserved', async () => {
	const { fetchFn, calls } = fakeUpstreamFetch( async () => new Response( '{}', { status: 200 } ) );
	await forwardToPython( 'geometry', 'buffer', {}, { baseUrl: new URL( 'http://host/py' ), fetchFn } );
	assert.equal( calls[ 0 ].url, 'http://host/py/api/py/geometry/buffer' );
} );

// ── Ownership drift gate (Proposal 221 §4.2) ───────────────

test( 'pythonRouter route families do not overlap the Node-owned families', async () => {
	const { pythonRouter } = await import( './python.js' );
	const families = new Set();
	for ( const layer of pythonRouter.stack ) {
		if ( layer.route ) {
			const path = layer.route.path;
			const match = /^\/([a-z0-9_-]+)(\/|$)/i.exec( path );
			if ( match ) {
				families.add( match[ 1 ].toLowerCase() );
			}
		}
	}
	// The Node worker owns everything except the Python families. A Node-owned
	// family appearing here would be a second source of truth.
	const NODE_OWNED = new Set( [ 'image', 'video', 'document', 'pdf', 'email', 'social', 'crawl', 'browser', 'code', 'data', 'ocr', 'math', 'status' ] );
	for ( const family of families ) {
		assert.ok( ! NODE_OWNED.has( family ), `Python forwarder must not own Node family: ${ family }` );
	}
	assert.ok( families.has( 'geometry' ), 'geometry must be a Python-owned family' );
	assert.ok( families.has( 'crs' ), 'crs must be a Python-owned family' );
	assert.ok( families.has( 'barcode' ), 'barcode must be a Python-owned family' );
	assert.ok( families.has( 'audio' ), 'audio must be a Python-owned family' );
	assert.ok( families.has( 'transcribe' ), 'transcribe must be a Python-owned family' );
} );

test( 'forwardToPython forwards a base64 image payload for barcode decode', async () => {
	const { fetchFn, calls } = fakeUpstreamFetch( async () => new Response( JSON.stringify( { success: true, count: 1, results: [] } ), { status: 200 } ) );
	const { statusCode, body } = await forwardToPython(
		'barcode',
		'decode',
		{ image_base64: 'aGVsbG8=' },
		{ baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn }
	);
	assert.equal( statusCode, 200 );
	assert.equal( body.count, 1 );
	assert.equal( calls[ 0 ].url, 'http://media-worker-py:3200/api/py/barcode/decode' );
	const sent = JSON.parse( calls[ 0 ].init.body );
	assert.equal( sent.image_base64, 'aGVsbG8=' );
} );

test( 'forwardToPython relays a transcribe 503 capability_unavailable', async () => {
	const { fetchFn } = fakeUpstreamFetch( async () => new Response( JSON.stringify( { success: false, error: 'capability_unavailable', reason: 'faster_whisper not installed' } ), { status: 503 } ) );
	const { statusCode, body } = await forwardToPython( 'transcribe', 'transcribe', { audio_base64: 'AAAA' }, { baseUrl: new URL( 'http://media-worker-py:3200' ), fetchFn } );
	assert.equal( statusCode, 503 );
	assert.equal( body.error, 'capability_unavailable' );
} );

test( 'pythonRouter forwards the transcribe family at /api/py/transcribe', async () => {
	const { pythonRouter } = await import( './python.js' );
	const paths = pythonRouter.stack.filter( ( l ) => l.route ).map( ( l ) => l.route.path );
	assert.ok( paths.includes( '/transcribe' ), 'transcribe forwarder route must be registered' );
} );
