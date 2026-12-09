// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins backend selection, breaker-aware `auto`, fallback gating,
 * and the missing-endpoint error.
 */

import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { selectBackend, accessHeaders } from './render-backend.js';
import { getBreaker } from './render-breaker.js';

beforeEach(() => {
	getBreaker().reset();
});

test('defaults to chromium', () => {
	assert.equal(selectBackend({}), 'chromium');
});

test('selects kitesurf explicitly', () => {
	assert.equal(selectBackend({ RENDER_BACKEND: 'kitesurf' }), 'kitesurf');
});

test('an unknown backend falls back to chromium', () => {
	assert.equal(selectBackend({ RENDER_BACKEND: 'netscape' }), 'chromium');
});

test('auto selects kitesurf while the breaker is closed', () => {
	assert.equal(selectBackend({ RENDER_BACKEND: 'auto' }), 'kitesurf');
});

test('auto selects chromium while the breaker is open', () => {
	const env = {
		RENDER_BACKEND: 'auto',
		RENDER_BREAKER_THRESHOLD: '2',
		RENDER_BREAKER_COOLDOWN_MS: '50',
	};
	const breaker = getBreaker(env);
	breaker.fail();
	breaker.fail();
	assert.equal(selectBackend(env), 'chromium');
	breaker.reset();
});

test('access headers require both values', () => {
	assert.equal(accessHeaders({}), undefined);
	assert.equal(accessHeaders({ KITESURF_CDP_CLIENT_ID: 'id' }), undefined);
	assert.equal(accessHeaders({ KITESURF_CDP_CLIENT_SECRET: 'secret' }), undefined);
	assert.deepEqual(
		accessHeaders({ KITESURF_CDP_CLIENT_ID: 'id', KITESURF_CDP_CLIENT_SECRET: 'secret' }),
		{ 'CF-Access-Client-Id': 'id', 'CF-Access-Client-Secret': 'secret' }
	);
});
