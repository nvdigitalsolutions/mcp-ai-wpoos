// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins critical-resource settle, the quiet window, union
 * shapes, and honest timeouts.
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import { settlePage } from './render-settle.js';

function fakePage(responses) {
	let index = 0;
	return {
		createCDPSession: async () => ({
			send: async (method) => {
				const entry = responses[Math.min(index, responses.length - 1)];
				if (entry instanceof Error) {
					index += 1;
					throw entry;
				}
				if (method === 'Kitesurf.hasPendingCriticalResources') {
					return entry.pending;
				}
				if (method === 'Kitesurf.getPageState') {
					index += 1;
					return entry.state;
				}
				return {};
			},
		}),
	};
}

test('chromium keeps the existing wait and does no polling', async () => {
	const result = await settlePage(fakePage([]), 'chromium', { timeoutMs: 10 });
	assert.deepEqual(result, { strategy: 'networkidle', ms: 0, degraded: false });
});

test('settles when critical resources clear and the DOM is stable', async () => {
	const page = fakePage([
		{ pending: { pending: true }, state: { seq: 1 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
	]);

	const result = await settlePage(page, 'kitesurf', { timeoutMs: 1000, pollMs: 1, quietMs: 0 });
	assert.equal(result.strategy, 'kitesurf-critical-resources');
	assert.equal(result.degraded, false);
});

test('reports a timeout honestly instead of throwing', async () => {
	let seq = 0;
	const page = {
		createCDPSession: async () => ({
			send: async (method) => {
				if (method === 'Kitesurf.hasPendingCriticalResources') {
					return { pending: true };
				}
				seq += 1;
				return { seq };
			},
		}),
	};

	const result = await settlePage(page, 'kitesurf', { timeoutMs: 20, pollMs: 1 });
	assert.equal(result.strategy, 'kitesurf-timeout');
	assert.equal(result.degraded, true);
});

test('reports an unavailable engine primitive instead of throwing', async () => {
	const page = fakePage([new Error('method not found')]);
	const result = await settlePage(page, 'kitesurf', { timeoutMs: 1000, pollMs: 1 });
	assert.equal(result.strategy, 'kitesurf-unavailable');
	assert.equal(result.degraded, true);
});

test('handles the byTarget union shape', async () => {
	const page = fakePage([
		{ pending: { byTarget: { a: { pending: true } } }, state: { seq: 1 } },
		{ pending: { byTarget: { a: { pending: false } } }, state: { seq: 2 } },
		{ pending: { byTarget: { a: { pending: false } } }, state: { seq: 2 } },
		{ pending: { byTarget: { a: { pending: false } } }, state: { seq: 2 } },
	]);

	const result = await settlePage(page, 'kitesurf', { timeoutMs: 1000, pollMs: 1, quietMs: 0 });
	assert.equal(result.strategy, 'kitesurf-critical-resources');
});

test('a late DOM change restarts the quiet window', async () => {
	const page = fakePage([
		{ pending: { pending: false }, state: { seq: 1 } },
		{ pending: { pending: false }, state: { seq: 1 } },
		{ pending: { pending: false }, state: { seq: 1 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
		{ pending: { pending: false }, state: { seq: 2 } },
	]);

	const result = await settlePage(page, 'kitesurf', { timeoutMs: 2000, pollMs: 5, quietMs: 20 });
	assert.equal(result.strategy, 'kitesurf-critical-resources');
	assert.ok(result.ms >= 20, `expected a quiet window, got ${result.ms} ms`);
});
