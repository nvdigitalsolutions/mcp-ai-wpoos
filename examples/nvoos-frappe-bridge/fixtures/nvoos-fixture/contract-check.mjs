// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Contract self-check for the fixture server.
 *
 * Spawns the fixture on an ephemeral port and asserts the two discovery
 * contracts, both chat shapes, the SSE fallback and the error variants.
 *
 * Run: node fixtures/nvoos-fixture/contract-check.mjs
 */

import { createFixtureServer } from './server.mjs';

const TOKEN = 'test-token';
const AUTH = { Authorization: `Bearer ${TOKEN}` };

function assert(condition, message) {
	if (!condition) {
		throw new Error(message);
	}
}

async function jsonFetch(url, init = {}) {
	const response = await fetch(url, init);
	const body = await response.text();
	let parsed = null;
	try {
		parsed = JSON.parse(body);
	} catch {
		parsed = null;
	}
	return { response, body, parsed };
}

async function main() {
	const server = createFixtureServer();
	await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
	const { port } = server.address();
	const base = `http://127.0.0.1:${port}`;

	try {
		// WordPress discovery.
		let { response, parsed } = await jsonFetch(`${base}/wp-json/mcp-ai/v1/features`, { headers: AUTH });
		assert(response.status === 200, `WP features status ${response.status}`);
		assert(parsed.backend === 'wordpress', 'WP backend');
		assert(parsed.contract === 'mcp-ai/v1', 'WP contract');
		assert(parsed.endpoints.chat === true, 'WP chat endpoint');
		assert(Array.isArray(parsed.endpoint_gaps), 'WP gaps is an array');

		// WordPress assistants.
		({ response, parsed } = await jsonFetch(`${base}/wp-json/mcp-ai/v1/assistants`, { headers: AUTH }));
		assert(response.status === 200, `WP assistants status ${response.status}`);
		assert(Array.isArray(parsed.assistants) && parsed.assistants.length === 1, 'WP assistant list');

		// WordPress chat (JSON).
		({ response, parsed } = await jsonFetch(`${base}/wp-json/mcp-ai/v1/chat`, {
			method: 'POST',
			headers: { ...AUTH, 'Content-Type': 'application/json' },
			body: JSON.stringify({ assistant_id: 1, messages: [{ role: 'user', content: 'hi' }], stream: false }),
		}));
		assert(response.status === 200, `WP chat status ${response.status}`);
		assert(parsed.reply === 'Fixture reply', 'WP chat reply');
		assert(Array.isArray(parsed.tool_calls) && parsed.tool_calls[0] === 'web_search', 'WP chat tools');

		// WordPress chat (SSE fallback).
		const sse = await fetch(`${base}/wp-json/mcp-ai/v1/chat`, {
			method: 'POST',
			headers: { ...AUTH, 'Content-Type': 'application/json', 'X-Fixture-Scenario': 'sse' },
			body: JSON.stringify({ assistant_id: 1, messages: [{ role: 'user', content: 'hi' }] }),
		});
		const sseText = await sse.text();
		assert(sse.status === 200, `WP SSE status ${sse.status}`);
		assert(sseText.includes('"content":"Fixture "'), 'WP SSE first frame');
		assert(sseText.includes('"content":"reply"'), 'WP SSE second frame');

		// Laravel discovery.
		({ response, parsed } = await jsonFetch(`${base}/api/v1/features`, { headers: AUTH }));
		assert(response.status === 200, `Laravel features status ${response.status}`);
		assert(parsed.backend === 'laravel', 'Laravel backend');
		assert(parsed.endpoints.assistants === true, 'Laravel assistant endpoint');

		// Laravel assistants.
		({ response, parsed } = await jsonFetch(`${base}/api/v1/assistants`, { headers: AUTH }));
		assert(response.status === 200, `Laravel assistants status ${response.status}`);
		assert(parsed.success === true && Array.isArray(parsed.data), 'Laravel assistant envelope');

		// Laravel non-streaming test turn.
		({ response, parsed } = await jsonFetch(`${base}/api/v1/assistants/1/test`, {
			method: 'POST',
			headers: { ...AUTH, 'Content-Type': 'application/json' },
			body: JSON.stringify({ message: 'hi' }),
		}));
		assert(response.status === 200, `Laravel test status ${response.status}`);
		assert(parsed.success === true, 'Laravel test success');
		assert(parsed.data.reply === 'Fixture reply', 'Laravel test reply');
		assert(parsed.data.tool_calls[0] === 'web_search', 'Laravel test tools');

		// 401.
		({ response } = await jsonFetch(`${base}/api/v1/features`, {
			headers: { 'X-Fixture-Scenario': '401' },
		}));
		assert(response.status === 401, `401 status ${response.status}`);

		// 429 + Retry-After.
		({ response } = await jsonFetch(`${base}/api/v1/features`, {
			headers: { ...AUTH, 'X-Fixture-Scenario': '429' },
		}));
		assert(response.status === 429, `429 status ${response.status}`);
		assert(response.headers.get('retry-after') === '30', '429 retry-after');

		// Malformed JSON.
		({ response } = await jsonFetch(`${base}/api/v1/features`, {
			headers: { ...AUTH, 'X-Fixture-Scenario': 'badjson' },
		}));
		assert(response.status === 200, 'badjson status stays 200');

		console.log('PASS — fixture contracts replay for WordPress and Laravel.');
	} finally {
		await new Promise((resolve) => server.close(resolve));
	}
}

main().catch((error) => {
	console.error(`FAIL — ${error.message}`);
	process.exitCode = 1;
});
