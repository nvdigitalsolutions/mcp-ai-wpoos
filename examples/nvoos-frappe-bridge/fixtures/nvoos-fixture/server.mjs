// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Zero-dependency contract fixture for the NV oOS backends.
 *
 * Replays the two chat/discovery contracts the bridge consumes:
 *
 *   WordPress  GET  /wp-json/mcp-ai/v1/features
 *              GET  /wp-json/mcp-ai/v1/assistants
 *              POST /wp-json/mcp-ai/v1/chat
 *   Laravel    GET  /api/v1/features
 *              GET  /api/v1/assistants
 *              POST /api/v1/assistants/:id/test
 *
 * Error scenarios are selected with `X-Fixture-Scenario` (or `?scenario=`):
 *   ok | 401 | 403 | 409 | 429 | 500 | badjson | timeout | sse
 *
 * Run directly:  node fixtures/nvoos-fixture/server.mjs --port 4319
 * Tests import:  import { createFixtureServer } from './server.mjs'
 */

import http from 'node:http';
import { fileURLToPath } from 'node:url';

const TOKEN = 'test-token';

const WP_FEATURES = {
	features: {
		chat: true,
		assistants: true,
		media: false,
		chatChannels: false,
	},
	endpoints: {
		chat: true,
		assistants: true,
		media: false,
		chatChannels: false,
	},
	endpoint_contract_version: 2,
	endpoint_reasons: {
		chat: 'route',
		assistants: 'route',
		media: 'runtime-adaptable',
		chatChannels: 'toolkit-shaped',
	},
	endpoint_gaps: [],
	backend: 'wordpress',
	contract: 'mcp-ai/v1',
};

const LARAVEL_FEATURES = {
	features: {
		chat: true,
		assistants: true,
		media: true,
	},
	endpoints: {
		chat: true,
		assistants: true,
		media: true,
	},
	endpoint_contract_version: 2,
	endpoint_reasons: {
		chat: 'route',
		assistants: 'route',
		media: 'route',
	},
	endpoint_gaps: [],
	backend: 'laravel',
	contract: 'mcp-ai/v1',
	contract_version: 1,
};

const ASSISTANTS = [
	{ id: 1, name: 'Fixture Assistant', slug: 'fixture-assistant', provider: 'openai', model: 'gpt-4o-mini' },
];

function json(res, status, body, headers = {}) {
	const payload = JSON.stringify(body);
	res.writeHead(status, {
		'Content-Type': 'application/json; charset=utf-8',
		'Content-Length': Buffer.byteLength(payload),
		...headers,
	});
	res.end(payload);
}

function sse(res, frames) {
	res.writeHead(200, {
		'Content-Type': 'text/event-stream; charset=utf-8',
		'Cache-Control': 'no-cache',
		Connection: 'keep-alive',
	});
	for (const frame of frames) {
		res.write(`data: ${JSON.stringify(frame)}\n\n`);
	}
	res.end();
}

function scenarioOf(req) {
	const url = new URL(req.url, 'http://localhost');
	return req.headers['x-fixture-scenario'] || url.searchParams.get('scenario') || 'ok';
}

function applyErrorScenario(res, scenario) {
	if (scenario === '401') {
		json(res, 401, { error: 'unauthorized' });
		return true;
	}
	if (scenario === '403') {
		json(res, 403, { error: 'forbidden' });
		return true;
	}
	if (scenario === '409') {
		json(res, 409, { error: 'tenant_required' });
		return true;
	}
	if (scenario === '429') {
		json(res, 429, { error: 'rate_limited' }, { 'Retry-After': '30' });
		return true;
	}
	if (scenario === '500') {
		json(res, 500, { error: 'upstream_error' });
		return true;
	}
	if (scenario === 'badjson') {
		res.writeHead(200, { 'Content-Type': 'application/json' });
		res.end('{"broken":');
		return true;
	}
	if (scenario === 'timeout') {
		setTimeout(() => json(res, 200, { error: 'late' }), 10_000);
		return true;
	}
	return false;
}

async function readBody(req) {
	return new Promise((resolve) => {
		let body = '';
		req.on('data', (chunk) => {
			body += chunk;
		});
		req.on('end', () => resolve(body));
	});
}

export function createFixtureServer({ token = TOKEN } = {}) {
	// Per-route hit counters. The bench cache check (Proposal 187, V1) needs to
	// prove that a second discovery call does not reach the target; a counter is
	// the only honest way to observe that from the client side.
	const stats = { features: 0, assistants: 0, chat: 0 };
	const server = http.createServer(async (req, res) => {
		// Dev-only convenience: the harness calls this from a browser.
		res.setHeader('Access-Control-Allow-Origin', '*');
		res.setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-Fixture-Scenario');
		res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');

		if (req.method === 'OPTIONS') {
			res.writeHead(204);
			res.end();
			return;
		}

		const url = new URL(req.url, 'http://localhost');
		if (url.pathname === '/health') {
			json(res, 200, { ok: true, backend: 'fixture' });
			return;
		}

		if (url.pathname === '/__stats' || url.pathname === '/__reset-stats') {
			if (req.headers.authorization !== `Bearer ${token}`) {
				json(res, 401, { error: 'unauthorized' });
				return;
			}
			if (url.pathname === '/__reset-stats') {
				for (const key of Object.keys(stats)) {
					stats[key] = 0;
				}
				json(res, 200, { reset: true });
				return;
			}
			json(res, 200, stats);
			return;
		}

		if (req.headers.authorization !== `Bearer ${token}`) {
			json(res, 401, { error: 'unauthorized' });
			return;
		}

		const scenario = scenarioOf(req);
		if (applyErrorScenario(res, scenario)) {
			return;
		}

		if (req.method === 'GET' && url.pathname === '/wp-json/mcp-ai/v1/features') {
			stats.features += 1;
			json(res, 200, WP_FEATURES);
			return;
		}

		if (req.method === 'GET' && url.pathname === '/wp-json/mcp-ai/v1/assistants') {
			stats.assistants += 1;
			json(res, 200, { assistants: ASSISTANTS, total: ASSISTANTS.length });
			return;
		}

		if (req.method === 'POST' && url.pathname === '/wp-json/mcp-ai/v1/chat') {
			stats.chat += 1;
			await readBody(req);
			if (scenario === 'sse') {
				sse(res, [
					{ choices: [{ delta: { content: 'Fixture ' } }] },
					{ choices: [{ delta: { content: 'reply' } }] },
					{ choices: [{ delta: {}, finish_reason: 'stop' }] },
				]);
				return;
			}
			json(res, 200, {
				reply: 'Fixture reply',
				tool_calls: ['web_search'],
				iterations: 1,
				latency_ms: 42,
				cost: { total: 0.001 },
			});
			return;
		}

		if (req.method === 'GET' && url.pathname === '/api/v1/features') {
			stats.features += 1;
			json(res, 200, LARAVEL_FEATURES);
			return;
		}

		if (req.method === 'GET' && url.pathname === '/api/v1/assistants') {
			stats.assistants += 1;
			json(res, 200, { success: true, data: ASSISTANTS });
			return;
		}

		const testMatch = url.pathname.match(/^\/api\/v1\/assistants\/(\d+)\/test$/);
		if (req.method === 'POST' && testMatch) {
			stats.chat += 1;
			await readBody(req);
			json(res, 200, {
				success: true,
				data: {
					reply: 'Fixture reply',
					tool_calls: ['web_search'],
					iterations: 1,
					latency_ms: 42,
					cost: { total: 0.001 },
					dry_run: false,
				},
			});
			return;
		}

		json(res, 404, { error: 'not_found', path: url.pathname });
	});

	server.stats = stats;
	return server;
}

const isMain = process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1];
if (isMain) {
	const flag = process.argv.indexOf('--port');
	const port = Number(flag >= 0 ? process.argv[flag + 1] : process.env.PORT || 4319);
	// --host lets a container host (or a bench) reach the fixture; the default
	// stays loopback so a developer machine does not expose it by accident.
	const hostFlag = process.argv.indexOf('--host');
	const host = hostFlag >= 0 ? process.argv[hostFlag + 1] : process.env.HOST || '127.0.0.1';
	// --token aligns the fixture with the seeded credential so the acceptance
	// run can grep for a unique value instead of a shared constant.
	const tokenFlag = process.argv.indexOf('--token');
	const token = tokenFlag >= 0 ? process.argv[tokenFlag + 1] : process.env.FIXTURE_TOKEN || TOKEN;
	const server = createFixtureServer({ token });
	server.listen(port, host, () => {
		const address = server.address();
		console.log(`nvoos fixture listening on http://${host}:${address.port}`);
		console.log(`bearer token: ${token}`);
	});
}
