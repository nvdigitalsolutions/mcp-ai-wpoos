// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview End-to-end harness for the built bridge UI.
 *
 * Serves the Vite output and mocks the four Frappe methods the SPA calls.
 * It is a test/dev tool only: no credential, no upstream and no Frappe.
 *
 * Run: node scripts/serve-harness.mjs
 */

import http from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const APP_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const DIST = path.join(APP_ROOT, 'nvoos_bridge', 'public', 'nvoos_bridge');
const PORT = Number(process.env.PORT || 4320);

// Mutable surface for manifest-gating specs (see the /__config route).
const state = { assistants: 1, media: false, chat: true };

const CONTENT_TYPES = {
	'.html': 'text/html; charset=utf-8',
	'.js': 'text/javascript; charset=utf-8',
	'.css': 'text/css; charset=utf-8',
	'.json': 'application/json; charset=utf-8',
	'.svg': 'image/svg+xml',
	'.png': 'image/png',
	'.woff2': 'font/woff2',
};

function sendJson(res, body, status = 200) {
	const payload = JSON.stringify(body);
	res.writeHead(status, {
		'Content-Type': 'application/json; charset=utf-8',
		'Content-Length': Buffer.byteLength(payload),
	});
	res.end(payload);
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

async function serveFile(res, filePath) {
	try {
		const body = await readFile(filePath);
		res.writeHead(200, {
			'Content-Type': CONTENT_TYPES[path.extname(filePath)] || 'application/octet-stream',
			'Content-Length': body.length,
		});
		res.end(body);
	} catch {
		sendJson(res, { error: 'not_found' }, 404);
	}
}

const server = http.createServer(async (req, res) => {
	const url = new URL(req.url, 'http://localhost');

	if (url.pathname === '/health') {
		sendJson(res, { ok: true });
		return;
	}

	// Test-only switchboard so a spec can exercise manifest gating without a
	// rebuild. Not part of the bridge contract and never reachable from a site.
	if (url.pathname === '/__config') {
		if (req.method === 'POST') {
			const body = JSON.parse((await readBody(req)) || '{}');
			for (const key of ['assistants', 'media', 'chat']) {
				if (key in body) state[key] = body[key];
			}
		}
		sendJson(res, { ok: true, state });
		return;
	}

	if (url.pathname.startsWith('/api/method/nvoos_bridge.api.')) {
		const method = url.pathname.slice('/api/method/nvoos_bridge.api.'.length);
		const body = req.method === 'POST' ? JSON.parse((await readBody(req)) || '{}') : {};

		if (method === 'boot') {
			sendJson(res, {
				message: {
					success: true,
					data: {
						user: 'harness@example.test',
						csrf_token: 'harness',
						backend: 'laravel',
						enabled: true,
						manager: false,
						roles: ['Nvoos Bridge User'],
						max_message_chars: 8000,
					},
				},
			});
			return;
		}

		if (method === 'features') {
			sendJson(res, {
				message: {
					success: true,
					data: {
						backend: 'laravel',
						contract: 'mcp-ai/v1',
						endpoints: { chat: state.chat, assistants: true, media: state.media },
						endpoint_gaps: [],
						endpoint_contract_version: 2,
					},
				},
			});
			return;
		}

		if (method === 'assistants') {
			const count = Math.max(0, Math.min(5, Number(state.assistants) || 0));
			sendJson(res, {
				message: {
					success: true,
					data: Array.from({ length: count }, (_, index) => ({
						id: String(index + 1),
						label: index === 0 ? 'Fixture Assistant' : `Fixture Assistant ${index + 1}`,
						provider: 'openai',
						model: 'gpt-4o-mini',
					})),
				},
			});
			return;
		}

		if (method === 'chat') {
			const message = String(body.message || '');
			sendJson(res, {
				message: {
					success: true,
					data: {
						reply: `Harness reply to "${message}"`,
						tool_calls: ['web_search'],
						iterations: 1,
						latency_ms: 12,
					},
				},
			});
			return;
		}

		sendJson(res, {
			message: { success: true, data: { status: 'ok', latency_ms: 12 } },
		});
		return;
	}

	if (url.pathname === '/nvoos' || url.pathname === '/nvoos/') {
		await serveFile(res, path.join(DIST, 'index.html'));
		return;
	}

	const prefix = '/assets/nvoos_bridge/nvoos_bridge/';
	if (url.pathname.startsWith(prefix)) {
		const relative = decodeURIComponent(url.pathname.slice(prefix.length));
		const target = path.resolve(DIST, relative);
		if (!target.startsWith(DIST + path.sep)) {
			sendJson(res, { error: 'not_found' }, 404);
			return;
		}
		await serveFile(res, target);
		return;
	}

	sendJson(res, { error: 'not_found', path: url.pathname }, 404);
});

server.listen(PORT, '127.0.0.1', () => {
	console.log(`nvoos bridge harness on http://127.0.0.1:${PORT}/nvoos`);
});
