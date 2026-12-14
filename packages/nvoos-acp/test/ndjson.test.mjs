// SPDX-License-Identifier: MIT
/**
 * @fileoverview Unit tests for NDJSON framing, chunk reassembly and line decoding.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { NdjsonDecoder, decodeLine, encodeMessage } from '../dist/protocol/ndjson.js';

test('decodes one message line', () => {
	const decoder = new NdjsonDecoder();
	const events = decoder.push('{"jsonrpc":"2.0","id":1,"method":"initialize"}\n');
	assert.equal(events.length, 1);
	assert.equal(events[0].type, 'message');
	assert.equal(events[0].message.method, 'initialize');
});

test('handles multiple lines, CRLF and blank lines in one chunk', () => {
	const decoder = new NdjsonDecoder();
	const events = decoder.push('{"id":1}\r\n\r\n{"id":2}\n\n');
	assert.deepEqual(
		events.map((event) => event.type),
		['message', 'empty', 'message', 'empty'],
	);
	assert.equal(events[0].message.id, 1);
	assert.equal(events[2].message.id, 2);
});

test('reassembles messages split across chunks', () => {
	const decoder = new NdjsonDecoder();
	assert.deepEqual(decoder.push('{"id":'), []);
	const events = decoder.push('1,"method":"x"}\n');
	assert.equal(events.length, 1);
	assert.deepEqual(events[0].message, { id: 1, method: 'x' });
});

test('reports malformed JSON as parse_error without throwing', () => {
	const decoder = new NdjsonDecoder();
	const events = decoder.push('{not json}\n{"id":3}\n');
	assert.equal(events[0].type, 'parse_error');
	assert.equal(events[0].line, '{not json}');
	assert.equal(events[1].type, 'message');
});

test('flush emits an unterminated final line and clears the buffer', () => {
	const decoder = new NdjsonDecoder();
	assert.deepEqual(decoder.push('{"id":9}'), []);
	const flushed = decoder.flush();
	assert.equal(flushed.length, 1);
	assert.equal(flushed[0].type, 'message');
	assert.equal(flushed[0].message.id, 9);
	assert.deepEqual(decoder.flush(), []);
});

test('decodeLine returns empty for whitespace', () => {
	assert.deepEqual(decodeLine('   '), { type: 'empty' });
});

test('encodeMessage is single-line NDJSON with trailing newline', () => {
	const encoded = encodeMessage({ jsonrpc: '2.0', id: 1, result: { text: 'a\nb' } });
	assert.equal(encoded.endsWith('\n'), true);
	assert.equal(encoded.trimEnd().includes('\n'), false);
	assert.deepEqual(JSON.parse(encoded), { jsonrpc: '2.0', id: 1, result: { text: 'a\nb' } });
});
