// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Tool-name preflight tests.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
	DEFAULT_MAX_TOOL_NAME_LENGTH,
	normalizePrefix,
	extractTools,
	validateToolNames,
	formatReport,
} from './tool-name-check.js';

test( 'normalizePrefix accepts bare and underscored values', () => {
	assert.equal( normalizePrefix( '' ), '' );
	assert.equal( normalizePrefix( 'nvoos' ), 'nvoos_' );
	assert.equal( normalizePrefix( ' nvoos_ ' ), 'nvoos_' );
	assert.equal( normalizePrefix( undefined ), '' );
} );

test( 'extractTools reads a JSON-RPC result.tools payload', () => {
	const payload = { jsonrpc: '2.0', id: 1, result: { tools: [ { name: 'demo_get_environment_status' } ] } };
	assert.deepEqual( extractTools( payload ), [ { name: 'demo_get_environment_status' } ] );
} );

test( 'extractTools reads a bare tools object and a bare array', () => {
	assert.deepEqual( extractTools( { tools: [ { name: 'x' } ] } ), [ { name: 'x' } ] );
	assert.deepEqual( extractTools( [ { name: 'x' } ] ), [ { name: 'x' } ] );
} );

test( 'extractTools reads an SSE data line', () => {
	const body = 'event: message\ndata: {"jsonrpc":"2.0","id":1,"result":{"tools":[{"name":"demo_deep_research"}]}}\n\n';
	assert.deepEqual( extractTools( body ), [ { name: 'demo_deep_research' } ] );
} );

test( 'extractTools throws a clear error when no tools array exists', () => {
	assert.throws( () => extractTools( { result: {} } ), /tools array/ );
	assert.throws( () => extractTools( '' ), /Empty response/ );
	assert.throws( () => extractTools( 'not-json' ), /SSE response/ );
} );

test( 'validateToolNames passes the live demo names with an aggregator prefix', () => {
	const tools = [ { name: 'demo_get_environment_status' }, { name: 'demo_deep_research' } ];
	const report = validateToolNames( tools, { prefix: 'nvoos' } );

	assert.equal( report.prefix, 'nvoos_' );
	assert.equal( report.maxLength, DEFAULT_MAX_TOOL_NAME_LENGTH );
	assert.equal( report.rows.length, 2 );
	assert.deepEqual( report.errors, [] );
	assert.deepEqual( report.duplicates, [] );
	assert.equal( report.rows[ 0 ].exposed, 'nvoos_demo_get_environment_status' );
	assert.equal( report.rows[ 0 ].valid, true );
} );

test( 'validateToolNames fails a name that exceeds the maximum after prefixing', () => {
	const longName = 'a'.repeat( 60 );
	const report = validateToolNames( [ { name: longName } ], { prefix: 'nvoos' } );

	assert.equal( report.rows[ 0 ].length, 66 );
	assert.equal( report.rows[ 0 ].valid, false );
	assert.match( report.errors[ 0 ], /max 64/ );
} );

test( 'validateToolNames fails invalid characters and duplicates', () => {
	const report = validateToolNames(
		[ { name: 'bad.name' }, { name: 'same' }, { name: 'same' } ],
		{ prefix: 'p' }
	);

	assert.equal( report.rows[ 0 ].valid, false );
	assert.ok( report.errors.some( ( error ) => error.includes( 'outside [a-zA-Z0-9_-]' ) ) );
	assert.deepEqual( report.duplicates, [ 'p_same' ] );
	assert.ok( report.errors.some( ( error ) => error.includes( 'more than once' ) ) );
} );

test( 'validateToolNames rejects missing names without throwing', () => {
	const report = validateToolNames( [ {}, { name: '' }, { name: 42 } ], {} );
	assert.equal( report.rows.length, 0 );
	assert.equal( report.errors.length, 3 );
} );

test( 'formatReport summaries pass and fail states', () => {
	const pass = formatReport( validateToolNames( [ { name: 'demo_x' } ], { prefix: 'nvoos' } ) );
	assert.match( pass, /RESULT: PASS/ );
	assert.match( pass, /nvoos_demo_x/ );

	const fail = formatReport( validateToolNames( [ { name: 'a'.repeat( 70 ) } ], { prefix: 'nvoos' } ) );
	assert.match( fail, /RESULT: FAIL/ );
} );
