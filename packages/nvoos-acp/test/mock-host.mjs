// SPDX-License-Identifier: MIT
/**
 * @fileoverview Minimal NV oOS host bridge (v1) for adapter tests.
 *
 * Serves the unary JSON-RPC endpoint, the SSE prompt stream and the permission
 * resolution endpoint under one or both host base paths. Prompt behaviour is
 * selected by the prompt's first text block:
 *   - "permission" → tool_call update, permission event, waits for POST /permission
 *   - "hang"       → one update, then holds the stream open until cancelled
 *   - "error"      → SSE `error` event
 *   - anything else → echoed agent_message_chunk + done end_turn
 */

import http from 'node:http';

const BASE_PATHS = {
	wp: '/wp-json/mcp-ai/v1',
	laravel: '/api/v1',
};

function writeJson(res, status, payload) {
	const body = JSON.stringify(payload);
	res.writeHead(status, {
		'Content-Type': 'application/json',
		'Content-Length': Buffer.byteLength(body),
	});
	res.end(body);
}

function rpcOk(res, id, result) {
	writeJson(res, 200, { jsonrpc: '2.0', id, result });
}

function rpcErr(res, id, code, message, data) {
	const error = { code, message };
	if (data !== undefined) {
		error.data = data;
	}
	writeJson(res, 200, { jsonrpc: '2.0', id, error });
}

function readBody(req) {
	return new Promise((resolve) => {
		const chunks = [];
		req.on('data', (chunk) => chunks.push(chunk));
		req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
		req.on('error', () => resolve(''));
	});
}

function sseWrite(res, event, payload) {
	if (res.writableEnded) {
		return;
	}
	res.write(`event: ${event}\ndata: ${JSON.stringify(payload)}\n\n`);
}

function assistantIdFrom(params) {
	const meta = params && typeof params._meta === 'object' && params._meta !== null ? params._meta : {};
	const nvoos = meta.nvoos && typeof meta.nvoos === 'object' ? meta.nvoos : {};
	return typeof nvoos.assistant_id === 'number' ? nvoos.assistant_id : 1;
}

function configOptions(assistantId) {
	return [
		{
			id: 'assistant',
			name: 'Assistant',
			type: 'select',
			currentValue: String(assistantId),
			options: [
				{ value: '1', name: 'Test Assistant' },
				{ value: '7', name: 'Seven Assistant' },
				{ value: '9', name: 'Nine Assistant' },
			],
		},
	];
}

export async function startMockHost(options = {}) {
	const state = {
		backend: options.backend ?? 'wp',
		token: options.token ?? 'cred_test.secret_123',
		bridgeVersion: options.bridgeVersion ?? 1,
		disabled: options.disabled ?? false,
		requests: [],
		calls: [],
		permissions: [],
		cancels: [],
		sessions: new Map(),
		activeStreams: new Map(),
		pendingPermissions: new Map(),
		nextSessionId: 1,
		nextPermissionId: 1,
	};

	const servesBase = (base) => {
		if (state.backend === 'both') {
			return base === BASE_PATHS.wp || base === BASE_PATHS.laravel;
		}
		return base === BASE_PATHS[state.backend];
	};

	const authenticate = (req) => {
		const auth = String(req.headers.authorization ?? '');
		return auth === `Bearer ${state.token}`;
	};

	const handleUnary = async (req, res, body, base) => {
		let parsed;
		try {
			parsed = JSON.parse(body);
		} catch {
			writeJson(res, 400, { code: 'invalid_json', message: 'Malformed JSON body' });
			return;
		}

		const id = parsed.id ?? null;
		const method = String(parsed.method ?? '');
		const params = parsed.params && typeof parsed.params === 'object' ? parsed.params : {};

		state.calls.push({ base, method, params, headers: req.headers });

		if (method === 'initialize') {
			rpcOk(res, id, {
				protocolVersion: 1,
				agentCapabilities: {
					loadSession: true,
					promptCapabilities: { embeddedContext: true },
				},
				agentInfo: { name: 'nv-oos', title: 'NV oOS', version: '0.1.3' },
				authMethods: [{ id: 'nvoos-connect', type: 'agent' }],
				_meta: { nvoos: { bridgeVersion: state.bridgeVersion } },
			});
			return;
		}

		if (method === 'authenticate') {
			if (params.methodId === 'nvoos-connect') {
				rpcOk(res, id, {});
			} else {
				rpcErr(res, id, -32602, 'Unsupported authentication method');
			}
			return;
		}

		if (method === 'logout') {
			rpcOk(res, id, {});
			return;
		}

		if (method === 'session/new') {
			if (params.mcpServers !== undefined && (!Array.isArray(params.mcpServers) || params.mcpServers.length > 0)) {
				rpcErr(res, id, -32602, 'Client MCP servers are not supported');
				return;
			}
			if (typeof params.cwd !== 'string' || params.cwd === '') {
				rpcErr(res, id, -32602, 'cwd is required');
				return;
			}
			const sessionId = `sess_${state.nextSessionId++}`;
			const assistantId = assistantIdFrom(params);
			state.sessions.set(sessionId, { sessionId, cwd: params.cwd, assistantId });
			rpcOk(res, id, {
				sessionId,
				configOptions: configOptions(assistantId),
			});
			return;
		}

		if (method === 'session/load') {
			const sessionId = typeof params.sessionId === 'string' ? params.sessionId : '';
			const session = state.sessions.get(sessionId);
			if (sessionId === 'unknown' || !session) {
				rpcErr(res, id, -32002, 'Resource not found', { sessionId });
				return;
			}
			rpcOk(res, id, {
				sessionId,
				configOptions: configOptions(session.assistantId),
				_meta: {
					nvoos: {
						replay: [
							{
								sessionUpdate: 'user_message_chunk',
								messageId: 'msg_user_1',
								content: { type: 'text', text: 'hello' },
							},
							{
								sessionUpdate: 'agent_message_chunk',
								messageId: 'msg_agent_1',
								content: { type: 'text', text: 'hi there' },
							},
						],
					},
				},
			});
			return;
		}

		if (method === 'session/list') {
			const cwdFilter = typeof params.cwd === 'string' && params.cwd !== '' ? params.cwd : undefined;
			const cursor = typeof params.cursor === 'string' && params.cursor !== '' ? params.cursor : undefined;

			if (cursor !== undefined && cursor !== 'cur_2') {
				rpcErr(res, id, -32602, 'Invalid params: unknown cursor', { cursor });
				return;
			}

			const staticSessions = [
				{ sessionId: 'sess_a', cwd: '/work', updated_at: 1700000000, title: 'First session' },
				{ id: 'sess_b', updatedAt: '2024-01-01T00:00:00.000Z' },
			];

			if (cwdFilter !== undefined) {
				const matching = [...state.sessions.values()]
					.filter((session) => session.cwd === cwdFilter)
					.map((session) => ({
						sessionId: session.sessionId,
						cwd: session.cwd,
						updatedAt: '2024-01-01T00:00:00.000Z',
					}));
				rpcOk(res, id, { sessions: matching });
				return;
			}

			const result = { sessions: staticSessions };
			if (cursor === undefined) {
				result.nextCursor = 'cur_2';
			}
			rpcOk(res, id, result);
			return;
		}

		if (method === 'session/delete') {
			state.sessions.delete(params.sessionId);
			rpcOk(res, id, {});
			return;
		}

		if (method === 'session/close') {
			const sessionId = typeof params.sessionId === 'string' ? params.sessionId : '';
			const streams = state.activeStreams.get(sessionId);
			if (streams) {
				for (const stream of [...streams]) {
					sseWrite(stream.res, 'done', { stopReason: 'cancelled' });
					if (!stream.res.writableEnded) {
						stream.res.end();
					}
				}
			}
			state.sessions.delete(sessionId);
			rpcOk(res, id, {});
			return;
		}

		if (method === 'session/resume') {
			const session = state.sessions.get(params.sessionId);
			if (!session) {
				rpcErr(res, id, -32002, 'Resource not found', { sessionId: params.sessionId });
				return;
			}
			rpcOk(res, id, { sessionId: session.sessionId, configOptions: configOptions(session.assistantId) });
			return;
		}

		if (method === 'session/set_config_option') {
			const sessionId = typeof params.sessionId === 'string' ? params.sessionId : '';
			const session = state.sessions.get(sessionId);
			if (!session) {
				rpcErr(res, id, -32002, 'Resource not found', { sessionId });
				return;
			}
			if (params.configId !== 'assistant') {
				rpcErr(res, id, -32602, 'Invalid params: unknown configId', { configId: params.configId });
				return;
			}
			const allowed = new Set(['1', '7', '9']);
			const value = typeof params.value === 'number' ? String(params.value) : params.value;
			if (typeof value !== 'string' || !allowed.has(value)) {
				rpcErr(res, id, -32602, 'Invalid params: unsupported value', { configId: 'assistant' });
				return;
			}
			session.assistantId = Number.parseInt(value, 10);
			rpcOk(res, id, { configOptions: configOptions(session.assistantId) });
			return;
		}

		if (method === 'session/cancel') {
			state.cancels.push(params.sessionId);
			const streams = state.activeStreams.get(params.sessionId);
			if (streams) {
				for (const stream of [...streams]) {
					sseWrite(stream.res, 'done', { stopReason: 'cancelled' });
					if (!stream.res.writableEnded) {
						stream.res.end();
					}
				}
			}
			rpcOk(res, id, {});
			return;
		}

		rpcErr(res, id, -32601, `Method not found: ${method}`);
	};

	const handlePrompt = async (req, res, body, base) => {
		let parsed;
		try {
			parsed = JSON.parse(body);
		} catch {
			writeJson(res, 400, { code: 'invalid_json', message: 'Malformed JSON body' });
			return;
		}

		const sessionId = String(parsed.sessionId ?? '');
		if (!state.sessions.has(sessionId)) {
			writeJson(res, 404, {
				ok: false,
				error: { code: -32002, message: 'Resource not found', data: { sessionId } },
			});
			return;
		}

		const blocks = Array.isArray(parsed.prompt) ? parsed.prompt : [];
		const textBlock = blocks.find((block) => block && block.type === 'text');
		const text = textBlock && typeof textBlock.text === 'string' ? textBlock.text.trim() : '';

		state.requests.push({ base, sessionId, prompt: parsed.prompt, text });

		res.writeHead(200, {
			'Content-Type': 'text/event-stream',
			'Cache-Control': 'no-cache',
			Connection: 'keep-alive',
		});
		res.flushHeaders?.();

		const entry = { res, sessionId };
		if (!state.activeStreams.has(sessionId)) {
			state.activeStreams.set(sessionId, new Set());
		}
		state.activeStreams.get(sessionId).add(entry);

		const cleanup = () => {
			const set = state.activeStreams.get(sessionId);
			if (set) {
				set.delete(entry);
				if (set.size === 0) {
					state.activeStreams.delete(sessionId);
				}
			}
		};
		res.on('close', cleanup);

		const closed = () => res.writableEnded || res.destroyed;

		if (text === 'permission') {
			const toolCall = {
				toolCallId: 'call_1',
				title: 'Run test tool',
				name: 'test_tool',
				kind: 'other',
				status: 'pending',
				rawInput: { query: 'test' },
			};

			sseWrite(res, 'update', {
				sessionUpdate: 'tool_call',
				...toolCall,
			});

			const requestId = `perm_${state.nextPermissionId++}`;
			sseWrite(res, 'permission', {
				requestId,
				toolCall,
				options: [
					{ optionId: 'allow_once', name: 'Allow once', kind: 'allow_once' },
					{ optionId: 'allow_always', name: 'Allow always', kind: 'allow_always' },
					{ optionId: 'reject_once', name: 'Reject once', kind: 'reject_once' },
					{ optionId: 'reject_always', name: 'Reject always', kind: 'reject_always' },
				],
			});

			const outcome = await new Promise((resolve) => {
				const timer = setTimeout(() => {
					state.pendingPermissions.delete(requestId);
					resolve({ outcome: 'cancelled' });
				}, 10000);
				timer.unref?.();
				state.pendingPermissions.set(requestId, (answer) => {
					clearTimeout(timer);
					resolve(answer);
				});
				res.on('close', () => {
					if (state.pendingPermissions.delete(requestId)) {
						clearTimeout(timer);
						resolve({ outcome: 'cancelled' });
					}
				});
			});

			if (closed()) {
				return;
			}

			let outcomeLabel = 'cancelled';
			if (outcome && outcome.outcome === 'selected' && typeof outcome.optionId === 'string') {
				outcomeLabel = outcome.optionId;
			}

			sseWrite(res, 'update', {
				sessionUpdate: 'agent_message_chunk',
				messageId: 'msg_agent_perm',
				content: { type: 'text', text: `Permission outcome: ${outcomeLabel}` },
			});
			sseWrite(res, 'done', { stopReason: 'end_turn' });
			res.end();
			return;
		}

		if (text === 'hang') {
			sseWrite(res, 'update', {
				sessionUpdate: 'agent_message_chunk',
				messageId: 'msg_agent_hang',
				content: { type: 'text', text: 'working...' },
			});
			return;
		}

		if (text === 'error') {
			sseWrite(res, 'error', {
				code: -32002,
				message: 'Resource not found',
				data: { sessionId },
			});
			res.end();
			return;
		}

		sseWrite(res, 'update', {
			sessionUpdate: 'agent_message_chunk',
			messageId: 'msg_agent_1',
			content: { type: 'text', text: `Echo: ${text}` },
		});
		sseWrite(res, 'done', { stopReason: 'end_turn' });
		res.end();
	};

	const handlePermission = async (req, res, body) => {
		let parsed;
		try {
			parsed = JSON.parse(body);
		} catch {
			writeJson(res, 422, { ok: false, error: { code: -32602, message: 'Malformed body' } });
			return;
		}

		const sessionId = String(parsed.sessionId ?? '');
		const requestId = String(parsed.requestId ?? '');
		const waiter = state.pendingPermissions.get(requestId);

		if (!waiter) {
			writeJson(res, 404, {
				ok: false,
				error: { code: -32002, message: 'Unknown or expired permission request', data: { sessionId } },
			});
			return;
		}

		state.pendingPermissions.delete(requestId);
		state.permissions.push({ sessionId, requestId, outcome: parsed.outcome ?? null });
		waiter(parsed.outcome ?? { outcome: 'cancelled' });
		writeJson(res, 200, { ok: true });
	};

	const server = http.createServer((req, res) => {
		void (async () => {
			const method = req.method ?? 'GET';
			const rawUrl = req.url ?? '/';
			const url = new URL(rawUrl, 'http://127.0.0.1');
			const pathname = url.pathname;

			state.requests.push({
				method,
				path: pathname,
				headers: req.headers,
			});

			let matchedBase;
			let suffix;
			for (const base of Object.values(BASE_PATHS)) {
				if (pathname === base || pathname.startsWith(`${base}/`)) {
					matchedBase = base;
					suffix = pathname.slice(base.length);
					break;
				}
			}

			if (!matchedBase || !servesBase(matchedBase)) {
				writeJson(res, 404, { code: 'not_found', message: 'Not found' });
				return;
			}

			if (state.disabled) {
				writeJson(res, 404, { code: 'acp_disabled', message: 'Not found' });
				return;
			}

			if (!authenticate(req)) {
				writeJson(res, 401, { code: 'unauthorized', message: 'Invalid credential' });
				return;
			}

			if (method === 'POST' && suffix === '/acp') {
				await handleUnary(req, res, await readBody(req), matchedBase);
				return;
			}

			if (method === 'POST' && suffix === '/acp/prompt') {
				await handlePrompt(req, res, await readBody(req), matchedBase);
				return;
			}

			if (method === 'POST' && suffix === '/acp/permission') {
				await handlePermission(req, res, await readBody(req));
				return;
			}

			if (method === 'POST' && suffix === '/acp/tool-result') {
				writeJson(res, 404, { code: 'not_found', message: 'Reserved in v1' });
				return;
			}

			if (method === 'GET' && suffix === '/acp/sse') {
				writeJson(res, 410, { code: 'gone', message: 'Use POST /acp/prompt' });
				return;
			}

			writeJson(res, 404, { code: 'not_found', message: 'Not found' });
		})().catch((error) => {
			if (!res.headersSent) {
				writeJson(res, 500, { code: 'internal_error', message: String(error) });
			} else if (!res.writableEnded) {
				res.end();
			}
		});
	});

	await new Promise((resolve, reject) => {
		server.once('error', reject);
		server.listen(0, '127.0.0.1', resolve);
	});

	const address = server.address();
	const port = typeof address === 'object' && address !== null ? address.port : 0;
	const url = `http://127.0.0.1:${port}`;

	return {
		url,
		port,
		state,
		async close() {
			for (const set of state.activeStreams.values()) {
				for (const entry of set) {
					if (!entry.res.writableEnded) {
						entry.res.end();
					}
				}
			}
			state.activeStreams.clear();
			await new Promise((resolve) => server.close(resolve));
		},
	};
}
