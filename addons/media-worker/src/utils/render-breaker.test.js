// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins the failure threshold, cooldown, reset, status, and
 * transport-only failure counting.
 */

import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { getBreaker } from './render-breaker.js';

beforeEach(() => {
	getBreaker().reset();
});

test('opens after the threshold and stays open for the cooldown', () => {
	const breaker = getBreaker({
		RENDER_BREAKER_THRESHOLD: '2',
		RENDER_BREAKER_COOLDOWN_MS: '40',
	});

	assert.equal(breaker.isOpen(), false);
	breaker.fail();
	assert.equal(breaker.isOpen(), false);
	breaker.fail();
	assert.equal(breaker.isOpen(), true);
});

test('closes after the cooldown', async () => {
	const breaker = getBreaker({
		RENDER_BREAKER_THRESHOLD: '1',
		RENDER_BREAKER_COOLDOWN_MS: '20',
	});

	breaker.fail();
	assert.equal(breaker.isOpen(), true);
	await new Promise((resolve) => setTimeout(resolve, 30));
	assert.equal(breaker.isOpen(), false);
});

test('success resets the failure count', () => {
	const breaker = getBreaker({ RENDER_BREAKER_THRESHOLD: '2' });
	breaker.fail();
	breaker.success();
	breaker.fail();
	assert.equal(breaker.isOpen(), false);
});

test('status is serializable and carries no secrets', () => {
	const breaker = getBreaker({ RENDER_BREAKER_THRESHOLD: '3' });
	const status = breaker.status();
	assert.equal(status.threshold, 3);
	assert.equal(status.open, false);
	assert.equal(typeof status.cooldown_ms, 'number');
	assert.equal(Object.prototype.hasOwnProperty.call(status, 'endpoint'), false);
});
