#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Live conformance smoke for the OpenAI-compatible facade.
 *
 * Applies the invariants in docs/contracts/openai-chat-completions.md and
 * lib/core/tests/fixtures/openai/chat-contract-cases.json to a running
 * deployment before Flow/LiteLLM is pointed at it.
 *
 * Requires Node 20+ (global fetch) and no packages.
 *
 *   OPENAI_FACADE_BASE_URL=https://example.test/wp-json/mcp-ai/v1/openai/v1 \
 *   OPENAI_FACADE_TOKEN=cred_xxx.secret \
 *   node bin/openai-contract-smoke.mjs
 *
 * Optional:
 *   OPENAI_FACADE_MODEL            Raw selector to exercise (default: first
 *                                  nvoos/<provider>/<model> in /models)
 *   OPENAI_FACADE_TENANT           Estate id for Laravel's X-Tenant-Id header
 *                                  (required when the token belongs to more
 *                                  than one estate)
 *   OPENAI_FACADE_TIMEOUT_MS       Per-request timeout (default 30000)
 *
 * Exit code 0 means every check passed. Skips are reported but do not fail.
 */

const baseUrl = (process.env.OPENAI_FACADE_BASE_URL || '').replace(/\/+$/, '');
const token = process.env.OPENAI_FACADE_TOKEN || '';
const tenant = (process.env.OPENAI_FACADE_TENANT || '').trim();
const timeoutMs = Number(process.env.OPENAI_FACADE_TIMEOUT_MS || 30000);
const unknownModel = 'nvoos/openai/contract-smoke-missing';

if (!baseUrl) {
	console.error('OPENAI_FACADE_BASE_URL is required (for example .../wp-json/mcp-ai/v1/openai/v1).');
	process.exit(2);
}

if (!token) {
	console.error('OPENAI_FACADE_TOKEN is required.');
	process.exit(2);
}

const results = [];
const responses = [];

function record(name, status, detail) {
	results.push({ name, status, detail });
	const suffix = detail ? `: ${detail}` : '';
	console.log(`${status.toUpperCase()} ${name}${suffix}`);
}

function fail(name, detail) {
	record(name, 'FAIL', detail);
}

function pass(name, detail) {
	record(name, 'PASS', detail);
}

function skip(name, detail) {
	record(name, 'SKIP', detail);
}

function assert(condition, message) {
	if (!condition) {
		throw new Error(message);
	}
}

async function call(path, { auth = true, body = null, method = 'GET' } = {}) {
	const headers = { Accept: 'application/json' };

	if (auth) {
		headers.Authorization = `Bearer ${token}`;
	}

	if (tenant) {
		headers['X-Tenant-Id'] = tenant;
	}

	if (body !== null) {
		headers['Content-Type'] = 'application/json';
	}

	const response = await fetch(`${baseUrl}${path}`, {
		method,
		headers,
		body: body === null ? undefined : JSON.stringify(body),
		signal: AbortSignal.timeout(timeoutMs),
	});

	const text = await response.text();
	responses.push(text);

	let json = null;

	try {
		json = JSON.parse(text);
	} catch {
		// Left null; callers assert on the status or text.
	}

	return { status: response.status, headers: response.headers, text, json };
}

async function check(name, fn) {
	const before = results.length;

	try {
		const detail = await fn();

		if (results.length === before) {
			pass(name, 'string' === typeof detail ? detail : '');
		}
	} catch (error) {
		fail(name, error instanceof Error ? error.message : String(error));
	}
}

function isObject(value) {
	return null !== value && 'object' === typeof value && !Array.isArray(value);
}

function hasString(value) {
	return 'string' === typeof value && '' !== value;
}

function assertUsage(usage, label) {
	assert(isObject(usage), `${label}: usage must be an object`);
	assert(Number.isFinite(usage.prompt_tokens), `${label}: prompt_tokens must be a number`);
	assert(Number.isFinite(usage.completion_tokens), `${label}: completion_tokens must be a number`);
	assert(Number.isFinite(usage.total_tokens), `${label}: total_tokens must be a number`);
	assert(
		usage.total_tokens === usage.prompt_tokens + usage.completion_tokens,
		`${label}: total_tokens must equal prompt_tokens + completion_tokens`,
	);
}

function assertErrorEnvelope(json, label) {
	assert(isObject(json), `${label}: body is not JSON`);
	assert(isObject(json.error), `${label}: missing error object`);

	for (const key of ['message', 'type', 'param', 'code']) {
		assert(Object.prototype.hasOwnProperty.call(json.error, key), `${label}: error.${key} must be present`);
	}

	assert(hasString(json.error.message), `${label}: error.message must be a string`);
	assert(hasString(json.error.type), `${label}: error.type must be a string`);
}

function parseSse(text) {
	const frames = text
		.split(/\r?\n\r?\n/)
		.map((frame) => frame.trim())
		.filter(Boolean);

	const data = [];

	for (const frame of frames) {
		for (const line of frame.split(/\r?\n/)) {
			if (line.startsWith('data: ')) {
				data.push(line.slice(6));
			}
		}
	}

	return data;
}

function assertAllowedFinish(reason, label) {
	assert(
		['stop', 'length', 'tool_calls', 'content_filter'].includes(reason),
		`${label}: finish_reason "${reason}" is outside the OpenAI enum`,
	);
}

let model = process.env.OPENAI_FACADE_MODEL || '';

await check('models list is usable', async () => {
	const { status, json } = await call('/models');

	assert(200 === status, `HTTP ${status}`);
	assert(isObject(json), 'body is not JSON');
	assert('list' === json.object, 'object must be "list"');
	assert(Array.isArray(json.data) && json.data.length > 0, 'data must be a non-empty array');

	for (const entry of json.data) {
		assert(isObject(entry), 'every model entry must be an object');
		assert(hasString(entry.id), 'every model entry needs an id');
		assert('model' === entry.object, 'every entry must have object "model"');
	}

	if (!model) {
		const raw = json.data.find((entry) => /^nvoos\/[a-z0-9][a-z0-9_-]*\/[A-Za-z0-9]/.test(entry.id));
		model = raw ? raw.id : json.data[0].id;
	}

	pass('models list is usable', `${json.data.length} model(s), using ${model}`);
});

if (!model) {
	console.error('No model selector was available. Set OPENAI_FACADE_MODEL.');
	process.exit(2);
}

await check('unauthenticated request is rejected', async () => {
	const { status, json } = await call('/chat/completions', {
		auth: false,
		method: 'POST',
		body: { model, messages: [{ role: 'user', content: 'ping' }] },
	});

	assert(401 === status, `expected 401, got HTTP ${status}`);
	assertErrorEnvelope(json, 'unauth');
});

await check('text completion envelope and logprobs', async () => {
	const { status, json } = await call('/chat/completions', {
		method: 'POST',
		body: {
			model,
			messages: [{ role: 'user', content: 'Reply with the single word: ok' }],
			max_tokens: 16,
		},
	});

	assert(200 === status, `HTTP ${status}: ${JSON.stringify(json)}`);
	assert(isObject(json), 'body is not JSON');
	assert('chat.completion' === json.object, 'object must be "chat.completion"');
	assert(hasString(json.id), 'id must be a string');
	assert(hasString(json.model), 'model must be a string');
	assert(Number.isFinite(json.created), 'created must be a number');
	assert(Array.isArray(json.choices) && json.choices.length > 0, 'choices must be non-empty');

	const choice = json.choices[0];
	assert(0 === choice.index, 'choice.index must be 0');
	assert(isObject(choice.message), 'choice.message must be an object');
	assert('assistant' === choice.message.role, 'message.role must be "assistant"');
	assert(Object.prototype.hasOwnProperty.call(choice, 'logprobs'), 'choice.logprobs must be present');
	assertAllowedFinish(choice.finish_reason, 'text');
	assertUsage(json.usage, 'text');
});

await check('tool call normalisation', async () => {
	const { status, json } = await call('/chat/completions', {
		method: 'POST',
		body: {
			model,
			messages: [{ role: 'user', content: 'What is the weather in Kingston? Use the get_weather tool.' }],
			tools: [
				{
					type: 'function',
					function: {
						name: 'get_weather',
						description: 'Return the weather for a city.',
						parameters: {
							type: 'object',
							properties: { city: { type: 'string' } },
							required: ['city'],
						},
					},
				},
			],
			tool_choice: 'required',
			max_tokens: 256,
		},
	});

	assert(200 === status, `HTTP ${status}: ${JSON.stringify(json)}`);
	assert(Array.isArray(json.choices) && json.choices.length > 0, 'choices must be non-empty');

	const choice = json.choices[0];
	const calls = choice.message.tool_calls;

	assert(Array.isArray(calls) && calls.length > 0, 'the forced tool call returned no tool_calls');
	assert('tool_calls' === choice.finish_reason, `finish_reason must be "tool_calls", got "${choice.finish_reason}"`);

	for (const toolCall of calls) {
		assert('function' === toolCall.type, 'tool call type must be "function"');
		assert(hasString(toolCall.id), 'tool call id must be a string');
		assert(isObject(toolCall.function), 'tool call function must be an object');
		assert(hasString(toolCall.function.name), 'tool call function.name must be a string');
		assert('string' === typeof toolCall.function.arguments, 'tool call arguments must be a JSON string');

		const parsed = JSON.parse(toolCall.function.arguments);

		assert(isObject(parsed), 'tool call arguments must decode to an object');
	}

	assertUsage(json.usage, 'tool');
});

await check('stream frame order and usage chunk', async () => {
	const { status, text } = await call('/chat/completions', {
		method: 'POST',
		body: {
			model,
			messages: [{ role: 'user', content: 'Reply with a short sentence.' }],
			max_tokens: 32,
			stream: true,
			stream_options: { include_usage: true },
		},
	});

	assert(200 === status, `HTTP ${status}`);
	assert(text.includes('chat.completion.chunk'), 'no chat.completion.chunk frames');

	const data = parseSse(text);

	assert(data.length > 2, `too few SSE frames (${data.length})`);
	assert('[DONE]' === data[data.length - 1], 'the last SSE frame must be [DONE]');

	const chunks = [];
	const kinds = [];

	for (const raw of data.slice(0, -1)) {
		const chunk = JSON.parse(raw);

		assert('chat.completion.chunk' === chunk.object, 'chunk object must be "chat.completion.chunk"');
		assert(hasString(chunk.id), 'chunk id must be a string');
		assert(hasString(chunk.model), 'chunk model must be a string');
		assert(Number.isFinite(chunk.created), 'chunk created must be a number');

		chunks.push(chunk);

		if (Array.isArray(chunk.choices) && 0 === chunk.choices.length) {
			kinds.push('usage');
			continue;
		}

		assert(Array.isArray(chunk.choices) && chunk.choices.length > 0, 'every non-usage chunk needs a choice');

		const delta = chunk.choices[0].delta || {};

		if (undefined !== delta.role) {
			assert('assistant' === delta.role, 'the first delta role must be "assistant"');
			kinds.push('role');
		} else if (Object.prototype.hasOwnProperty.call(delta, 'tool_calls')) {
			kinds.push('tool_calls');
		} else if (undefined !== delta.content && '' !== delta.content) {
			kinds.push('content');
		} else {
			kinds.push('finish');
			assertAllowedFinish(chunk.choices[0].finish_reason, 'stream');
		}
	}

	assert('role' === kinds[0], `the first chunk must be the role frame, got "${kinds[0]}"`);
	assert(kinds.includes('finish'), 'the stream never carried a finish_reason');
	assert('usage' === kinds[kinds.length - 1], 'the usage chunk must come last');

	const usageChunk = chunks[chunks.length - 1];

	assert(Array.isArray(usageChunk.choices) && 0 === usageChunk.choices.length, 'usage chunk choices must be []');
	assertUsage(usageChunk.usage, 'stream');

	const first = chunks[0];

	for (const chunk of chunks) {
		assert(chunk.id === first.id, 'every chunk must echo the same id');
		assert(chunk.model === first.model, 'every chunk must echo the same model');
		assert(chunk.created === first.created, 'every chunk must echo the same created');
	}

	pass('stream frame order and usage chunk', kinds.join(' -> '));
});

await check('unknown model returns a structured error', async () => {
	const { status, json } = await call('/chat/completions', {
		method: 'POST',
		body: { model: unknownModel, messages: [{ role: 'user', content: 'ping' }] },
	});

	// A catalogue that knows the id but does not serve it under this provider
	// answers 404. An id the catalogue has never seen is deliberately forwarded
	// (deployment names and fine-tunes are real), so the provider's own 400 is
	// valid. Both must arrive in the OpenAI envelope.
	assert([400, 404].includes(status), `expected 400 or 404, got HTTP ${status}`);
	assertErrorEnvelope(json, 'unknown-model');
});

await check('token never appears in a response body', async () => {
	for (const body of responses) {
		assert(!body.includes(token), 'a response echoed the bearer token');
	}
});

const failed = results.filter((entry) => 'FAIL' === entry.status);
const passed = results.filter((entry) => 'PASS' === entry.status);
const skipped = results.filter((entry) => 'SKIP' === entry.status);

console.log('');
console.log(`${passed.length} passed, ${failed.length} failed, ${skipped.length} skipped`);

if (failed.length > 0) {
	process.exitCode = 1;
}
