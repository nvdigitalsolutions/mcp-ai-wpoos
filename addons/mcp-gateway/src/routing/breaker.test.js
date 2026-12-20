// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Circuit breaker state-machine tests (Proposal 215).
 *
 * Deterministic clock: the store takes an injectable `now()`.
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { createBreakerStore, BREAKER_STATES } from './breaker.js';

function makeStore( opts = {} ) {
	let clock = 1000;
	const store = createBreakerStore( { now: () => clock, threshold: 3, cooldownMs: 1000, ...opts } );
	return { store, advance: ( ms ) => ( clock += ms ) };
}

test( 'closed until the threshold of eligible failures', () => {
	const { store } = makeStore();
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.CLOSED );
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.CLOSED );
	store.record( 'site-a', false, true );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.OPEN );
} );

test( 'a terminal (ineligible) failure never opens the breaker', () => {
	const { store } = makeStore();
	store.record( 'site-a', false, false );
	store.record( 'site-a', false, false );
	store.record( 'site-a', false, false );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.CLOSED );
} );

test( 'open transitions to half_open after the cooldown', () => {
	const { store, advance } = makeStore();
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	assert.strictEqual( store.isOpen( 'site-a' ), true );
	advance( 1000 );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.HALF_OPEN );
	assert.strictEqual( store.isOpen( 'site-a' ), false );
} );

test( 'a half-open probe success closes the breaker', () => {
	const { store, advance } = makeStore();
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	advance( 1000 );
	store.record( 'site-a', true, false );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.CLOSED );
} );

test( 'a half-open probe failure re-opens the breaker', () => {
	const { store, advance } = makeStore();
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	advance( 1000 );
	store.record( 'site-a', false, true );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.OPEN );
} );

test( 'a success resets the failure count', () => {
	const { store } = makeStore();
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	store.record( 'site-a', true, false );
	store.record( 'site-a', false, true );
	assert.strictEqual( store.state( 'site-a' ), BREAKER_STATES.CLOSED );
} );

test( 'snapshot exposes the breaker view per site', () => {
	const { store } = makeStore();
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	store.record( 'site-a', false, true );
	const snap = store.snapshot();
	assert.strictEqual( snap[ 'site-a' ].state, BREAKER_STATES.OPEN );
	assert.strictEqual( snap[ 'site-a' ].threshold, 3 );
	assert.strictEqual( snap[ 'site-a' ].cooldownMs, 1000 );
} );
