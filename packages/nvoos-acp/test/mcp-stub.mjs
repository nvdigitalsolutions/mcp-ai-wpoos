// SPDX-License-Identifier: MIT
/**
 * @fileoverview Minimal newline-delimited stdio MCP server for adapter tests.
 *
 * Writes a marker file on the first `initialize` call (holding argv, never
 * env) so tests can prove the adapter actually launched and initialised it.
 */

import fs from 'node:fs';
import readline from 'node:readline';

const marker = process.argv[2];

const reply = (id, result) => {
	process.stdout.write(`${JSON.stringify({ jsonrpc: '2.0', id, result })}\n`);
};

const rl = readline.createInterface({ input: process.stdin });

rl.on('line', (line) => {
	let msg;
	try {
		msg = JSON.parse(line);
	} catch {
		return;
	}
	if (!msg || typeof msg !== 'object' || !('id' in msg) || !('method' in msg)) {
		return;
	}
	if (msg.method === 'initialize') {
		if (marker && !fs.existsSync(marker)) {
			fs.writeFileSync(marker, JSON.stringify({ argv: process.argv.slice(1) }));
		}
		const params = msg.params && typeof msg.params === 'object' ? msg.params : {};
		reply(msg.id, {
			protocolVersion: params.protocolVersion || '2025-06-18',
			capabilities: { tools: {} },
			serverInfo: { name: 'nvoos-acp-test-stub', version: '0.0.0' },
		});
		return;
	}
	if (msg.method === 'ping') {
		reply(msg.id, {});
		return;
	}
	if (msg.method === 'tools/list') {
		reply(msg.id, { tools: [] });
		return;
	}
	process.stdout.write(
		`${JSON.stringify({ jsonrpc: '2.0', id: msg.id, error: { code: -32601, message: 'Method not found' } })}\n`,
	);
});
