// SPDX-License-Identifier: MIT
/**
 * @fileoverview Smoke test for the @nvdigitalsolutions/nvoos-content-graph-client package.
 * Imports the built dist client and asserts configure() + request helpers work offline.
 */
// Smoke test for @nvdigitalsolutions/nvoos-content-graph-client — mock fetch, no deps.
import assert from 'node:assert/strict';
import { configure, getVisualConfig, listNodes, retrieve } from '../dist/nvoos-content-graph-client.js';

const calls = [];
const mockFetch = async (url, opts) => {
	calls.push({ url, opts });
	if (url.includes('/graph/visual-config')) {
		return { ok: true, status: 200, text: async () => JSON.stringify({ visual: { theme: 'dark', views: { explore: { label: 'Explore' } } }, presets: {}, height: '600px', max_nodes: 2000 }) };
	}
	if (url.endsWith('/nodes/does-not-exist')) {
		return { ok: false, status: 404, text: async () => JSON.stringify({ message: 'not found' }) };
	}
	if (url.includes('/nodes')) {
		return { ok: true, status: 200, text: async () => JSON.stringify([{ node_id: 'n1', label: 'Hello', type: 'post' }]) };
	}
	if (url.includes('/retrieve')) {
		return { ok: true, status: 200, text: async () => JSON.stringify({ results: [] }) };
	}
	return { ok: false, status: 404, text: async () => JSON.stringify({ message: 'not found' }) };
};

configure({ baseUrl: 'https://example.test/wp-json/nvoos-content-graph/v1', headers: { Authorization: 'Bearer cred_x' }, fetch: mockFetch });

const vc = await getVisualConfig();
assert.equal(vc.visual.theme, 'dark');
assert.ok(vc.visual.views.explore);

const nodes = await listNodes({ per_page: 10, type: 'post' });
assert.equal(nodes.length, 1);
assert.equal(calls.at(-1).url, 'https://example.test/wp-json/nvoos-content-graph/v1/nodes?per_page=10&type=post');
assert.equal(calls.at(-1).opts.headers.Authorization, 'Bearer cred_x');

await retrieve({ question: 'what is this' });
assert.equal(calls.at(-1).opts.method, 'POST');
assert.equal(JSON.parse(calls.at(-1).opts.body).question, 'what is this');

// Error path surfaces status.
await assert.rejects(() => getNodeMissing(), (e) => e.status === 404);

async function getNodeMissing() {
	const { getNode } = await import('../dist/nvoos-content-graph-client.js');
	return getNode('does-not-exist');
}

console.log('✅ nvoos-content-graph-client smoke test passed');
