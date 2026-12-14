// SPDX-License-Identifier: MIT
/**
 * @fileoverview Protocol v1 tests: handshake, sessions, prompts, permissions and cancellation.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { loadConfig, saveProfile } from '../dist/config.js';
import { startMockHost } from './mock-host.mjs';
import { makeTempConfig, spawnAgent } from './helpers.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const MCP_STUB_PATH = path.join(HERE, 'mcp-stub.mjs');

function baseEnv(host, backend = 'wp') {
	return {
		NVOOS_SITE_URL: host.url,
		NVOOS_TOKEN: host.state.token,
		NVOOS_BACKEND: backend,
	};
}

function assertPurity(agent) {
	assert.deepEqual(agent.parseErrors, [], `stdout contained non-JSON lines: ${agent.parseErrors.join('\n')}`);
	for (const line of agent.rawLines) {
		const parsed = JSON.parse(line);
		assert.equal(parsed.jsonrpc, '2.0');
	}
}

test('initialize advertises truthful capabilities and gates terminal auth', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		const result = await agent.initialize({});
		assert.equal(result.protocolVersion, 1);
		assert.equal(result.agentInfo.name, 'nv-oos');
		assert.equal(result.agentInfo.title, 'NV oOS');
		assert.equal(result.agentInfo.version, '0.1.2');
		assert.equal(result.agentCapabilities.loadSession, true);
		assert.equal(result.agentCapabilities.promptCapabilities.embeddedContext, true);
		assert.equal(result.authMethods.length, 1);
		assert.deepEqual(result.authMethods[0], {
			id: 'nvoos-connect',
			name: 'Connect an NV oOS site',
			description: 'Open a local page to enter your site URL and credential',
			type: 'agent',
		});

		const second = await agent.request('initialize', {
			protocolVersion: 1,
			clientCapabilities: { auth: { terminal: true } },
		});
		assert.equal(second.error, undefined);
		assert.equal(second.result.authMethods.length, 2);
		assert.deepEqual(second.result.authMethods[1], {
			id: 'nvoos-setup',
			name: 'Set up from the terminal',
			description: 'Run the adapter setup flow in a terminal.',
			type: 'terminal',
			args: ['--setup'],
		});

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
	}
});

test('rejects methods before initialize and reports framing errors', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		const early = await agent.request('session/new', { cwd: '/work' });
		assert.equal(early.error.code, -32600);

		agent.writeLine('this is not json');
		const parseError = await agent.waitFor((message) => message.error?.code === -32700 && message.id === null);
		assert.equal(parseError.error.message, 'Parse error');

		agent.writeLine(JSON.stringify([{ jsonrpc: '2.0', id: 1, method: 'initialize' }]));
		const batchError = await agent.waitFor(
			(message) => message.error?.code === -32600 && /batch/.test(message.error.message),
		);
		assert.equal(batchError.id, null);

		agent.send({ id: 77, method: 'initialize' });
		const missingVersion = await agent.waitFor((message) => message.id === 77);
		assert.equal(missingVersion.error.code, -32600);

		const init = await agent.initialize({});
		assert.equal(init.protocolVersion, 1);

		const unknownMethod = await agent.request('does/not-exist', {});
		assert.equal(unknownMethod.error.code, -32601);
		assert.match(unknownMethod.error.message, /Method not found/);

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
	}
});

test('session lifecycle: new, list, load replay, resume, set_config_option, delete', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});

		const missingCwd = await agent.request('session/new', {});
		assert.equal(missingCwd.error.code, -32602);

		const relativeMcp = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [{ name: 'local', command: './bin/server', args: [], env: [] }],
		});
		assert.equal(relativeMcp.error.code, -32602);
		assert.match(relativeMcp.error.message, /absolute path or a bare executable name/);

		const emptyMcp = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [{ name: 'local', command: '   ', args: [], env: [] }],
		});
		assert.equal(emptyMcp.error.code, -32602);
		assert.match(emptyMcp.error.message, /non-empty executable name or path/);

		const withHttpMcp = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [{ type: 'http', name: 'remote', url: 'https://example.test/mcp' }],
		});
		assert.equal(withHttpMcp.error.code, -32602);
		assert.match(withHttpMcp.error.message, /only stdio is supported/);

		const created = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [],
			_meta: { nvoos: { assistant_id: 7 } },
		});
		assert.equal(created.error, undefined);
		const sessionId = created.result.sessionId;
		assert.equal(sessionId, 'sess_1');
		assert.equal(created.result.configOptions[0].id, 'assistant');
		assert.equal(created.result.configOptions[0].currentValue, '7');

		const newCall = host.state.calls.find((call) => call.method === 'session/new');
		assert.deepEqual(newCall.params.mcpServers, []);
		assert.equal(newCall.params._meta.nvoos.assistant_id, 7);

		const listed = await agent.request('session/list', {});
		assert.deepEqual(listed.result, {
			sessions: [
				{
					sessionId: 'sess_a',
					cwd: '/work',
					updatedAt: '2023-11-14T22:13:20.000Z',
					title: 'First session',
				},
				{
					sessionId: 'sess_b',
					cwd: '/',
					updatedAt: '2024-01-01T00:00:00.000Z',
				},
			],
			nextCursor: 'cur_2',
		});

		const filtered = await agent.request('session/list', { cwd: '/no-sessions-here' });
		assert.deepEqual(filtered.result, { sessions: [] });

		const badCursor = await agent.request('session/list', { cursor: 'never-issued' });
		assert.equal(badCursor.error.code, -32602);

		const loadPromise = agent.request('session/load', { sessionId });
		const userReplay = await agent.waitFor(
			(message) =>
				message.method === 'session/update' &&
				message.params.sessionId === sessionId &&
				message.params.update.sessionUpdate === 'user_message_chunk',
		);
		assert.equal(userReplay.params.update.content.text, 'hello');
		const agentReplay = await agent.waitFor(
			(message) =>
				message.method === 'session/update' &&
				message.params.sessionId === sessionId &&
				message.params.update.sessionUpdate === 'agent_message_chunk',
		);
		assert.equal(agentReplay.params.update.content.text, 'hi there');
		const loaded = await loadPromise;
		assert.deepEqual(loaded.result, {});

		const unknownLoad = await agent.request('session/load', { sessionId: 'unknown' });
		assert.equal(unknownLoad.error.code, -32002);
		assert.equal(unknownLoad.error.data.sessionId, 'unknown');

		const resumed = await agent.request('session/resume', { sessionId });
		assert.equal(resumed.error, undefined);
		assert.equal(resumed.result.sessionId, sessionId);

		const configResult = await agent.request('session/set_config_option', {
			sessionId,
			configId: 'assistant',
			value: '1',
		});
		assert.ok(Array.isArray(configResult.result.configOptions));

		const closed = await agent.request('session/close', { sessionId });
		assert.deepEqual(closed.result, {});

		const removed = await agent.request('session/delete', { sessionId });
		assert.deepEqual(removed.result, {});

		const resumeDeleted = await agent.request('session/resume', { sessionId });
		assert.equal(resumeDeleted.error.code, -32002);

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
	}
});

test('session/prompt streams updates and relays permission requests', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});
		const session = await agent.request('session/new', { cwd: '/work', mcpServers: [] });
		const sessionId = session.result.sessionId;

		const textPrompt = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'hello' }],
		});
		const textUpdate = await agent.waitFor(
			(message) =>
				message.method === 'session/update' &&
				message.params.sessionId === sessionId &&
				message.params.update.sessionUpdate === 'agent_message_chunk',
		);
		assert.equal(textUpdate.params.update.content.text, 'Echo: hello');
		const textResult = await textPrompt;
		assert.deepEqual(textResult.result, { stopReason: 'end_turn' });

		// Approve the tool call.
		const permPrompt = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'permission' }],
		});
		const permissionRequest = await agent.waitFor((message) => message.method === 'session/request_permission');
		assert.equal(typeof permissionRequest.id, 'string');
		assert.ok(permissionRequest.id.startsWith('srv-'));
		assert.equal(permissionRequest.params.sessionId, sessionId);
		assert.equal(permissionRequest.params.toolCall.toolCallId, 'call_1');
		assert.deepEqual(
			permissionRequest.params.options.map((option) => option.optionId),
			['allow_once', 'allow_always', 'reject_once', 'reject_always'],
		);
		agent.send({
			jsonrpc: '2.0',
			id: permissionRequest.id,
			result: { outcome: { outcome: 'selected', optionId: 'allow_once' } },
		});
		const permResult = await permPrompt;
		assert.deepEqual(permResult.result, { stopReason: 'end_turn' });
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'selected', optionId: 'allow_once' });
		const permUpdate = await agent.waitFor(
			(message) =>
				message.method === 'session/update' &&
				message.params.update?.content?.text === 'Permission outcome: allow_once',
		);
		assert.ok(permUpdate);

		// Unknown option id fails closed.
		const unknownPrompt = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'permission' }],
		});
		const secondPermission = await agent.waitFor((message) => message.method === 'session/request_permission');
		agent.send({
			jsonrpc: '2.0',
			id: secondPermission.id,
			result: { outcome: { outcome: 'selected', optionId: 'not_an_option' } },
		});
		await unknownPrompt;
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		// A client error response is treated as denial.
		const errorPrompt = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'permission' }],
		});
		const thirdPermission = await agent.waitFor((message) => message.method === 'session/request_permission');
		agent.send({
			jsonrpc: '2.0',
			id: thirdPermission.id,
			error: { code: -32603, message: 'user dismissed' },
		});
		await errorPrompt;
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		// Explicit cancel outcome is posted as cancelled.
		const cancelledPrompt = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'permission' }],
		});
		const fourthPermission = await agent.waitFor(
			(message) =>
				message.method === 'session/request_permission' &&
				message.id !== secondPermission.id &&
				message.id !== thirdPermission.id,
		);
		agent.send({
			jsonrpc: '2.0',
			id: fourthPermission.id,
			result: { outcome: { outcome: 'cancelled' } },
		});
		await cancelledPrompt;
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		// SSE error event becomes a JSON-RPC error response.
		const errorResult = await agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'error' }],
		});
		assert.equal(errorResult.error.code, -32002);
		assert.equal(errorResult.error.message, 'Resource not found');
		assert.equal(errorResult.error.data.sessionId, sessionId);

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
	}
});

test('cancellation works via session/cancel notification and $/cancel_request', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});
		const session = await agent.request('session/new', { cwd: '/work', mcpServers: [] });
		const sessionId = session.result.sessionId;

		const hangPromise = agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'hang' }],
		});
		await agent.waitFor(
			(message) =>
				message.method === 'session/update' && message.params.update?.content?.text === 'working...',
		);
		agent.notify('session/cancel', { sessionId });
		const hangResult = await hangPromise;
		assert.deepEqual(hangResult.result, { stopReason: 'cancelled' });
		assert.ok(host.state.cancels.includes(sessionId));

		// $/cancel_request on a pending request answers -32800 and the cancel request itself succeeds.
		const promptId = 900;
		agent.send({
			jsonrpc: '2.0',
			id: promptId,
			method: 'session/prompt',
			params: { sessionId, prompt: [{ type: 'text', text: 'hang' }] },
		});
		await agent.waitFor(
			(message) =>
				message.method === 'session/update' && message.params.update?.content?.text === 'working...',
		);
		const cancelId = 901;
		agent.send({
			jsonrpc: '2.0',
			id: cancelId,
			method: '$/cancel_request',
			params: { id: promptId },
		});
		const cancelledResponse = await agent.waitFor((message) => message.id === promptId);
		assert.equal(cancelledResponse.error.code, -32800);
		const cancelResponse = await agent.waitFor((message) => message.id === cancelId);
		assert.deepEqual(cancelResponse.result, {});

		// session/close on an in-flight prompt cancels the turn and closes the session.
		const closedSession = await agent.request('session/new', { cwd: '/work', mcpServers: [] });
		const closedSessionId = closedSession.result.sessionId;
		const closePrompt = agent.request('session/prompt', {
			sessionId: closedSessionId,
			prompt: [{ type: 'text', text: 'hang' }],
		});
		await agent.waitFor(
			(message) =>
				message.method === 'session/update' && message.params.update?.content?.text === 'working...',
		);
		const closeResult = await agent.request('session/close', { sessionId: closedSessionId });
		assert.deepEqual(closeResult.result, {});
		const closePromptResult = await closePrompt;
		assert.deepEqual(closePromptResult.result, { stopReason: 'cancelled' });
		const promptAfterClose = await agent.request('session/prompt', {
			sessionId: closedSessionId,
			prompt: [{ type: 'text', text: 'hello' }],
		});
		assert.equal(promptAfterClose.error.code, -32002);
		assert.equal(promptAfterClose.error.data.sessionId, closedSessionId);

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
	}
});

test('client stdio MCP servers are connected and never leak env values', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	const markerPath = path.join(temp.directory, 'mcp-marker.json');
	const canary = 'tck-canary-5f3a9c1b';
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});
		const created = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [
				{
					name: 'acp-test-stub',
					command: process.execPath,
					args: [MCP_STUB_PATH, markerPath],
					env: [{ name: 'ACP_TCK_CANARY', value: canary }],
				},
			],
		});
		assert.equal(created.error, undefined, JSON.stringify(created.error));
		const sessionId = created.result.sessionId;

		assert.equal(fs.existsSync(markerPath), true);
		const marker = JSON.parse(fs.readFileSync(markerPath, 'utf8'));
		assert.deepEqual(marker.argv, [MCP_STUB_PATH, markerPath]);

		const transcript = agent.rawLines.join('\n');
		assert.equal(transcript.includes(canary), false);
		assert.equal(agent.stderr.includes(canary), false);
		assert.equal(JSON.stringify(created.result).includes(canary), false);

		const promptResult = await agent.request('session/prompt', {
			sessionId,
			prompt: [{ type: 'text', text: 'hello' }],
		});
		assert.deepEqual(promptResult.result, { stopReason: 'end_turn' });

		const deleted = await agent.request('session/delete', { sessionId });
		assert.deepEqual(deleted.result, {});
		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
		temp.cleanup();
	}
});

test('bare MCP server commands resolve via PATH and unreachable servers are skipped', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	const markerPath = path.join(temp.directory, 'mcp-bare-marker.json');
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});
		const created = await agent.request('session/new', {
			cwd: '/work',
			mcpServers: [
				{
					name: 'bare-node-stub',
					command: 'node',
					args: [MCP_STUB_PATH, markerPath],
					env: [],
				},
				{
					name: 'missing-server',
					command: 'nvoos-acp-missing-command-xyz',
					args: [],
					env: [],
				},
			],
		});
		assert.equal(created.error, undefined, JSON.stringify(created.error));
		assert.equal(fs.existsSync(markerPath), true);
		assert.match(agent.stderr, /missing-server/);

		const promptResult = await agent.request('session/prompt', {
			sessionId: created.result.sessionId,
			prompt: [{ type: 'text', text: 'hello' }],
		});
		assert.deepEqual(promptResult.result, { stopReason: 'end_turn' });
		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
		temp.cleanup();
	}
});

test('logout removes the stored token; authenticate validates method ids', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	saveProfile(
		'default',
		{ site_url: host.url, backend: 'wp', token: host.state.token, assistant_id: 4 },
		temp.configPath,
	);
	const agent = spawnAgent({ env: { NVOOS_ACP_CONFIG: temp.configPath } });
	try {
		await agent.initialize({});

		const badAuth = await agent.request('authenticate', { methodId: 'nvoos-setup' });
		assert.equal(badAuth.error.code, -32602);

		const goodAuth = await agent.request('authenticate', { methodId: 'nvoos-connect' });
		assert.deepEqual(goodAuth.result, {});

		const logout = await agent.request('logout', {});
		assert.deepEqual(logout.result, {});

		const config = loadConfig(temp.configPath);
		assert.equal(config.profiles.default.token, undefined);
		assert.equal(config.profiles.default.site_url, host.url);

		assertPurity(agent);
	} finally {
		await agent.close();
		await host.close();
		temp.cleanup();
	}
});

test('stdout is pure NDJSON and never leaks the credential', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const agent = spawnAgent({ env: baseEnv(host) });
	try {
		await agent.initialize({});
		const session = await agent.request('session/new', { cwd: '/work', mcpServers: [] });
		const promptResult = await agent.request('session/prompt', {
			sessionId: session.result.sessionId,
			prompt: [{ type: 'text', text: 'secret check' }],
		});
		assert.equal(promptResult.error, undefined);

		const exit = await agent.close();
		assert.equal(exit.code, 0);

		assertPurity(agent);
		const transcript = agent.rawLines.join('\n');
		assert.equal(transcript.includes(host.state.token), false);
		assert.equal(agent.stderr.includes(host.state.token), false);
	} finally {
		await host.close();
	}
});
