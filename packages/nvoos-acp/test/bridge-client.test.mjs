// SPDX-License-Identifier: MIT
/**
 * @fileoverview Unit tests for the ACP bridge client plus URL and backend detection.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { NvOosBridgeClient } from '../dist/bridge/client.js';
import { bridgeBaseUrl, detectBackend, normalizeSiteUrl } from '../dist/bridge/detect.js';
import { ErrorCodes } from '../dist/protocol/errors.js';
import { startMockHost } from './mock-host.mjs';

function codeOf(error) {
	return error && typeof error === 'object' && typeof error.code === 'number' ? error.code : undefined;
}

test('bridgeBaseUrl appends the host base path', () => {
	assert.equal(bridgeBaseUrl('https://example.com', 'wp'), 'https://example.com/wp-json/mcp-ai/v1');
	assert.equal(bridgeBaseUrl('https://example.com', 'laravel'), 'https://example.com/api/v1');
	assert.equal(normalizeSiteUrl('http://localhost:8000/wp-json/mcp-ai/v1'), 'http://localhost:8000');
});

test('detectBackend identifies WordPress and Laravel hosts', async () => {
	const wp = await startMockHost({ backend: 'wp' });
	const laravel = await startMockHost({ backend: 'laravel' });
	const neither = await startMockHost({ backend: 'none' });
	try {
		assert.equal(await detectBackend({ siteUrl: wp.url, token: wp.state.token }), 'wp');
		assert.equal(await detectBackend({ siteUrl: laravel.url, token: laravel.state.token }), 'laravel');
		assert.equal(await detectBackend({ siteUrl: laravel.url, token: laravel.state.token, backend: 'laravel' }), 'laravel');

		await assert.rejects(
			() => detectBackend({ siteUrl: neither.url, token: neither.state.token }),
			(error) => codeOf(error) === ErrorCodes.AUTH_REQUIRED && /No NV oOS ACP bridge/.test(error.message),
		);

		await assert.rejects(
			() => detectBackend({ siteUrl: 'http://127.0.0.1:1', token: 'cred_x.y' }),
			(error) => codeOf(error) === ErrorCodes.AUTH_REQUIRED && /Could not reach/.test(error.message),
		);
	} finally {
		await wp.close();
		await laravel.close();
		await neither.close();
	}
});

test('unary initialize sends the bridge headers and returns bridge metadata', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		const result = await client.initialize({ clientInfo: { name: 'unit-test', version: '0.0.1' } });
		assert.equal(result.protocolVersion, 1);
		assert.equal(result._meta.nvoos.bridgeVersion, 1);

		const call = host.state.calls.find((entry) => entry.method === 'initialize');
		assert.ok(call);
		assert.equal(call.headers.authorization, `Bearer ${host.state.token}`);
		assert.equal(call.headers['x-nvoos-bridge-version'], '1');
		assert.match(call.headers['user-agent'], /^nvoos-acp\//);
	} finally {
		await host.close();
	}
});

test('unary maps HTTP auth, disabled and generic 404 failures', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const disabled = await startMockHost({ backend: 'wp', disabled: true });
	try {
		const wrongToken = new NvOosBridgeClient({ siteUrl: host.url, token: 'cred_bad.token', backend: 'wp' });
		await assert.rejects(
			() => wrongToken.initialize(),
			(error) => codeOf(error) === ErrorCodes.AUTH_REQUIRED && /Authentication failed \(HTTP 401\)/.test(error.message),
		);

		const disabledClient = new NvOosBridgeClient({
			siteUrl: disabled.url,
			token: disabled.state.token,
			backend: 'wp',
		});
		await assert.rejects(
			() => disabledClient.initialize(),
			(error) => codeOf(error) === ErrorCodes.AUTH_REQUIRED && /ACP is disabled/.test(error.message),
		);

		// A WordPress host has no Laravel base path → plain 404.
		const wrongBackend = new NvOosBridgeClient({
			siteUrl: host.url,
			token: host.state.token,
			backend: 'laravel',
		});
		await assert.rejects(
			() => wrongBackend.initialize(),
			(error) => codeOf(error) === ErrorCodes.AUTH_REQUIRED && /bridge endpoint was not found/.test(error.message),
		);
	} finally {
		await host.close();
		await disabled.close();
	}
});

test('unary surfaces host JSON-RPC errors', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		await assert.rejects(
			() => client.unary('session/load', { sessionId: 'unknown' }),
			(error) => codeOf(error) === -32002 && /Resource not found/.test(error.message),
		);
	} finally {
		await host.close();
	}
});

test('promptStream relays updates and resolves with the stop reason', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		const session = await client.unary('session/new', { cwd: '/work', mcpServers: [] });
		const sessionId = session.sessionId;

		const updates = [];
		const result = await client.promptStream(
			{ sessionId, prompt: [{ type: 'text', text: 'hello' }] },
			{ onUpdate: (update) => updates.push(update) },
		);

		assert.equal(result.stopReason, 'end_turn');
		assert.equal(updates.length, 1);
		assert.equal(updates[0].sessionUpdate, 'agent_message_chunk');
		assert.equal(updates[0].content.text, 'Echo: hello');

		const promptRequest = host.state.requests.find((entry) => entry.path.endsWith('/acp/prompt'));
		assert.ok(promptRequest);
		assert.equal(promptRequest.headers.accept, 'text/event-stream');
	} finally {
		await host.close();
	}
});

test('promptStream asks for permission and posts the selected option', async () => {
	const host = await startMockHost({ backend: 'laravel' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'laravel' });
		const session = await client.unary('session/new', { cwd: '/work', mcpServers: [] });

		const updates = [];
		const permissionCalls = [];
		const result = await client.promptStream(
			{ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'permission' }] },
			{
				onUpdate: (update) => updates.push(update),
				onPermission: (event) => {
					permissionCalls.push(event);
					return { outcome: 'selected', optionId: 'allow_once' };
				},
			},
		);

		assert.equal(result.stopReason, 'end_turn');
		assert.equal(permissionCalls.length, 1);
		assert.equal(permissionCalls[0].toolCall.toolCallId, 'call_1');
		assert.deepEqual(
			permissionCalls[0].options.map((option) => option.optionId),
			['allow_once', 'allow_always', 'reject_once', 'reject_always'],
		);

		assert.deepEqual(host.state.permissions, [
			{
				sessionId: session.sessionId,
				requestId: permissionCalls[0].requestId,
				outcome: { outcome: 'selected', optionId: 'allow_once' },
			},
		]);
		assert.equal(updates.some((update) => update.sessionUpdate === 'tool_call'), true);
		assert.ok(updates.some((update) => update.content?.text === 'Permission outcome: allow_once'));
	} finally {
		await host.close();
	}
});

test('promptStream fails closed on unknown options, missing callbacks and errors', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		const session = await client.unary('session/new', { cwd: '/work', mcpServers: [] });

		await client.promptStream(
			{ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'permission' }] },
			{ onPermission: () => ({ outcome: 'selected', optionId: 'allow_everything' }) },
		);
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		await client.promptStream(
			{ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'permission' }] },
			{},
		);
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		await client.promptStream(
			{ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'permission' }] },
			{
				onPermission: () => {
					throw new Error('client exploded');
				},
			},
		);
		assert.deepEqual(host.state.permissions.at(-1).outcome, { outcome: 'cancelled' });

		await assert.rejects(
			() => client.promptStream({ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'error' }] }),
			(error) => codeOf(error) === -32002 && /Resource not found/.test(error.message) && error.data.sessionId === session.sessionId,
		);
	} finally {
		await host.close();
	}
});

test('promptStream rejects an unknown session with the host HTTP error', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		await assert.rejects(
			() => client.promptStream({ sessionId: 'missing', prompt: [{ type: 'text', text: 'hi' }] }),
			(error) => codeOf(error) === -32002 && /Resource not found/.test(error.message),
		);
	} finally {
		await host.close();
	}
});

test('promptStream maps an aborted read to a cancelled error', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		const session = await client.unary('session/new', { cwd: '/work', mcpServers: [] });

		const controller = new AbortController();
		const result = client.promptStream(
			{ sessionId: session.sessionId, prompt: [{ type: 'text', text: 'hang' }] },
			{
				signal: controller.signal,
				onUpdate: () => controller.abort(),
			},
		);

		await assert.rejects(
			() => result,
			(error) => codeOf(error) === ErrorCodes.CANCELLED,
		);
	} finally {
		await host.close();
	}
});

test('permission returns 404 semantics for unknown request ids', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const client = new NvOosBridgeClient({ siteUrl: host.url, token: host.state.token, backend: 'wp' });
		await assert.rejects(
			() =>
				client.permission('sess_x', 'perm_missing', { outcome: 'selected', optionId: 'allow_once' }),
			(error) => codeOf(error) === -32002 && /Unknown or expired permission request/.test(error.message),
		);
	} finally {
		await host.close();
	}
});

test('promptStream parses SSE frames split across transport chunks', async () => {
	const encoder = new TextEncoder();
	const chunks = [
		'event: update\ndata: {"sessionUpdate":"agent_message_chunk","content":{"type":"text","text":"par',
		't 1"}}\n\nevent: up',
		'date\ndata: {"sessionUpdate":"agent_message_chunk","content":{"type":"text","text":"part 2"}}\n\n',
		'event: done\ndata: {"stopReason":"max_tokens"}\n\n',
	];
	const fetchImpl = async () => {
		const stream = new ReadableStream({
			start(controller) {
				for (const chunk of chunks) {
					controller.enqueue(encoder.encode(chunk));
				}
				controller.close();
			},
		});
		return new Response(stream, {
			status: 200,
			headers: { 'Content-Type': 'text/event-stream' },
		});
	};

	const client = new NvOosBridgeClient({
		siteUrl: 'https://example.test',
		token: 'cred_test.secret',
		backend: 'wp',
		fetchImpl,
	});
	const updates = [];
	const result = await client.promptStream(
		{ sessionId: 'sess_1', prompt: [{ type: 'text', text: 'hi' }] },
		{ onUpdate: (update) => updates.push(update) },
	);
	assert.equal(result.stopReason, 'max_tokens');
	assert.deepEqual(
		updates.map((update) => update.content.text),
		['part 1', 'part 2'],
	);
});
