// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Eligible-error matrix tests (Proposal 215).
 *
 * The matrix is the load-bearing rule of the ladder: failover is allowed
 * only when the request is safe to re-dispatch. Each row cites the rule it
 * enforces so a future change is a deliberate one.
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { isEligible, isPolicyError } from './eligible.js';

const fail = ( status, extra = {} ) => ( { ok: false, status, started: false, ...extra } );

test( '429 / 408 / 502 / 503 / 504 are transient → eligible', () => {
	for ( const status of [ 429, 408, 502, 503, 504 ] ) {
		assert.strictEqual( isEligible( fail( status ) ), true, `status ${ status }` );
	}
} );

test( 'a transport failure (status 0) is eligible — nothing was received', () => {
	assert.strictEqual( isEligible( fail( 0 ) ), true );
} );

test( '401 is NOT eligible by default (credential fault, RFC 9110 §15.5.2)', () => {
	assert.strictEqual( isEligible( fail( 401 ) ), false );
} );

test( '401 becomes eligible only when the rule opts in', () => {
	assert.strictEqual( isEligible( fail( 401 ), { allow401: true } ), true );
} );

test( '403 is terminal (refusal — retrying is a security anti-pattern)', () => {
	assert.strictEqual( isEligible( fail( 403 ) ), false );
} );

test( 'JSON-RPC policy effects are terminal regardless of HTTP status', () => {
	for ( const code of [ -32001, -32002, -32600, -32601, -32602 ] ) {
		assert.strictEqual( isEligible( fail( 503, { rpcCode: code } ) ), false, `code ${ code }` );
	}
} );

test( 'a response that already began (started=true) is terminal (idempotency)', () => {
	// Even a 503 that returned a body means the upstream executed something.
	assert.strictEqual( isEligible( fail( 503, { started: true } ) ), false );
	assert.strictEqual( isEligible( fail( 429, { started: true } ) ), false );
} );

test( 'a retry-safe tool (allowlist) may fail over even after a result', () => {
	// GATEWAY_RETRY_SAFE_TOOLS lets an idempotent read replay.
	assert.strictEqual( isEligible( fail( 503, { started: true } ), { safe: true } ), true );
	assert.strictEqual( isEligible( fail( 429, { started: true } ), { safe: true } ), true );
	// Without the allowlist, the same response is still terminal.
	assert.strictEqual( isEligible( fail( 503, { started: true } ), { safe: false } ), false );
} );

test( 'the safe allowlist does not override a policy denial', () => {
	assert.strictEqual(
		isEligible( fail( 503, { started: true, rpcCode: -32001 } ), { safe: true } ),
		false,
		'policy deny is terminal even for a retry-safe tool'
	);
} );

test( 'successful outcomes are never eligible', () => {
	assert.strictEqual( isEligible( { ok: true, status: 200, started: true } ), false );
} );

test( 'a 400 is terminal (caller error)', () => {
	assert.strictEqual( isEligible( fail( 400 ) ), false );
} );

test( 'isPolicyError detects gateway policy envelopes', () => {
	assert.strictEqual( isPolicyError( { error: { code: -32001 } } ), true );
	assert.strictEqual( isPolicyError( { error: { code: -32002 } } ), true );
	assert.strictEqual( isPolicyError( { error: { code: -32603 } } ), false );
	assert.strictEqual( isPolicyError( null ), false );
} );
