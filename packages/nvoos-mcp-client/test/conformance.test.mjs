// SPDX-License-Identifier: MIT
/**
 * @fileoverview Language-neutral conformance runner for the TypeScript client.
 *
 * Runs `conformance/wire.json` against the built client. The Python package runs
 * the same file byte-for-byte; neither language may edit the vectors to suit its
 * own behaviour, and a vector that only one language satisfies is a contract
 * defect rather than a passing test.
 *
 * Deliberately `node --test` rather than vitest: this package declares no
 * `devDependencies`, so `npm test` (vitest) cannot run from a clean checkout.
 * `node --test` needs nothing but Node, which is what makes the gate usable in
 * CI and on a fresh clone. The runner imports `dist/` because that is the
 * artefact consumers get; `npm run build` must run first.
 *
 * @packageDocumentation
 */

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import {
	createMcpClient,
	McpAuthError,
	McpInputRequiredError,
	McpProtocolError,
	McpToolError,
} from '../dist/client.js';

/** Vector file, read as data. Nothing here knows the client's internals. */
const VECTORS = JSON.parse(
	readFileSync( new URL( '../conformance/wire.json', import.meta.url ), 'utf8' )
);

/** Vector `type` string → the class that must be thrown. */
const ERROR_TYPES = {
	McpAuthError,
	McpInputRequiredError,
	McpProtocolError,
	McpToolError,
};

/**
 * Build a fetch stand-in that records the request and returns the vector's
 * mocked response.
 *
 * @param {object}   response     Vector response.
 * @param {object[]} captured     Call log to append to.
 * @return {Function} Fetch implementation.
 */
function mockFetch( response, captured ) {
	return async ( url, init ) => {
		captured.push( { url, init } );

		return {
			status: response.status,
			ok: response.status >= 200 && response.status < 300,
			statusText: response.statusText ?? '',
			json: async () => response.body,
		};
	};
}

test( 'the vector file is present and complete', () => {
	assert.equal( VECTORS.version, 1 );
	assert.equal( VECTORS.protocolVersion, '2026-07-28' );
	assert.ok( Array.isArray( VECTORS.cases ) );
	assert.ok(
		VECTORS.cases.length >= 20,
		`expected at least 20 cases, found ${ VECTORS.cases.length }`
	);
	assert.ok(
		Array.isArray( VECTORS.knownDeviations ) && VECTORS.knownDeviations.length > 0,
		'a deviation must be recorded, not silently conformed to'
	);

	for ( const vector of VECTORS.cases ) {
		assert.equal( typeof vector.name, 'string', 'every case is named' );
		assert.ok( [ 'call', 'list' ].includes( vector.op ), `${ vector.name }: op` );
		assert.equal( typeof vector.id, 'string', `${ vector.name }: id` );
		assert.ok( vector.expect, `${ vector.name }: expect` );
	}
} );

for ( const vector of VECTORS.cases ) {
	test( vector.name, async () => {
		const captured = [];
		const tool = vector.tool ?? vector.expectRequest?.body?.params?.name;

		if ( 'call' === vector.op ) {
			assert.equal( typeof tool, 'string', `${ vector.name }: tool name` );
		}

		const client = createMcpClient( {
			...( vector.options ?? {} ),
			generateId: () => vector.id,
			fetch: mockFetch( vector.response, captured ),
		} );

		/**
		 * Perform the vector's operation.
		 *
		 * @return {Promise<unknown>} Resolved value.
		 */
		const invoke = () =>
			'list' === vector.op
				? client.listTools( vector.args ?? {} )
				: client.callTool( tool, vector.args );

		if ( vector.expect.throws ) {
			const spec = vector.expect.throws;
			const expected = ERROR_TYPES[ spec.type ];

			assert.ok( expected, `${ vector.name }: unknown error type ${ spec.type }` );

			await assert.rejects( invoke, ( error ) => {
				assert.ok(
					error instanceof expected,
					`${ vector.name }: expected ${ spec.type }, got ${ error?.name }: ${ error?.message }`
				);
				assert.equal( error.message, spec.message, `${ vector.name }: message` );

				if ( 'code' in spec ) {
					assert.equal( error.code, spec.code, `${ vector.name }: code` );
				}

				if ( 'requests' in spec ) {
					assert.deepEqual( error.requests, spec.requests, `${ vector.name }: requests` );
				}

				return true;
			} );
		} else {
			assert.deepEqual( await invoke(), vector.expect.resolves, `${ vector.name }: value` );
		}

		if ( ! vector.expectRequest ) {
			return;
		}

		const expected = vector.expectRequest;

		assert.equal( captured.length, 1, `${ vector.name }: one request` );

		const [ { url, init } ] = captured;

		assert.equal( url, expected.url, `${ vector.name }: url` );
		assert.equal( init.method, expected.method, `${ vector.name }: method` );
		assert.deepEqual( init.headers, expected.headers, `${ vector.name }: headers` );
		assert.deepEqual( JSON.parse( init.body ), expected.body, `${ vector.name }: body` );

		for ( const key of expected.tsOnly?.absentTransportKeys ?? [] ) {
			assert.equal( init[ key ], undefined, `${ vector.name }: ${ key } must be absent` );
		}
	} );
}
