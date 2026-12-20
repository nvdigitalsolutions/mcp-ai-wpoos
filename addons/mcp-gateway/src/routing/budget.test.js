// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Deadline helper tests (Proposal 215).
 *
 * One deadline per request: the ladder never multiplies the upstream
 * budget by its chain length.
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { createDeadline, canHonourRetryAfter } from './budget.js';

test( 'createDeadline reports the remaining budget', () => {
	let clock = 0;
	const deadline = createDeadline( 1000, () => clock );
	assert.strictEqual( deadline.total, 1000 );
	assert.strictEqual( deadline.remaining(), 1000 );
	clock = 400;
	assert.strictEqual( deadline.remaining(), 600 );
} );

test( 'createDeadline expires and never returns a negative remaining', () => {
	let clock = 0;
	const deadline = createDeadline( 1000, () => clock );
	clock = 1500;
	assert.strictEqual( deadline.expired(), true );
	assert.strictEqual( deadline.remaining(), 0 );
} );

test( 'canHonourRetryAfter refuses a wait past the deadline', () => {
	let clock = 0;
	const deadline = createDeadline( 1000, () => clock );
	assert.strictEqual( canHonourRetryAfter( 0.5, deadline ), true );
	assert.strictEqual( canHonourRetryAfter( 2, deadline ), false );
} );

test( 'createDeadline falls back to a sane default for a bad budget', () => {
	const deadline = createDeadline( 0, () => 0 );
	assert.strictEqual( deadline.total, 20000 );
} );
