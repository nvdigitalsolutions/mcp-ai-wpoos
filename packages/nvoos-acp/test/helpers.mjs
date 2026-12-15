// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shared test helpers: spawning the real `nvoos-acp` stdio binary and
 * collecting/awaiting strict NDJSON messages.
 */

import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
export const BIN_PATH = path.resolve(HERE, '..', 'bin', 'nvoos-acp.js');

export function makeTempConfig() {
	const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'nvoos-acp-test-'));
	return {
		directory,
		configPath: path.join(directory, 'config.json'),
		cleanup() {
			try {
				fs.rmSync(directory, { recursive: true, force: true });
			} catch {
				// Best effort cleanup.
			}
		},
	};
}

export function cleanEnv(overrides = {}) {
	const env = { ...process.env };
	for (const key of Object.keys(env)) {
		if (key.startsWith('NVOOS_')) {
			delete env[key];
		}
	}
	return { ...env, ...overrides };
}

/**
 * Spawn `bin/nvoos-acp.js` and expose JSON-RPC helpers over stdin/stdout.
 */
export function spawnAgent(options = {}) {
	const args = options.args ?? [];
	const env = cleanEnv(options.env ?? {});
	const child = spawn(process.execPath, [BIN_PATH, ...args], {
		env,
		stdio: ['pipe', 'pipe', 'pipe'],
	});

	const rawLines = [];
	const parseErrors = [];
	const messages = [];
	const waiters = [];
	const stderrChunks = [];
	let exitInfo = null;
	let nextId = 1;
	let stdoutBuffer = '';
	let stderrBuffer = '';

	const failWaiters = (reason) => {
		for (const waiter of waiters.splice(0)) {
			clearTimeout(waiter.timer);
			waiter.reject(new Error(reason));
		}
	};

	const deliver = (message) => {
		for (let index = 0; index < waiters.length; index++) {
			const waiter = waiters[index];
			if (waiter.predicate(message)) {
				waiters.splice(index, 1);
				clearTimeout(waiter.timer);
				waiter.resolve(message);
				return;
			}
		}
		messages.push(message);
	};

	child.stdout.setEncoding('utf8');
	child.stdout.on('data', (chunk) => {
		stdoutBuffer += chunk;
		let index = stdoutBuffer.indexOf('\n');
		while (index !== -1) {
			const line = stdoutBuffer.slice(0, index).replace(/\r$/, '');
			stdoutBuffer = stdoutBuffer.slice(index + 1);
			if (line.trim() !== '') {
				rawLines.push(line);
				try {
					deliver(JSON.parse(line));
				} catch {
					parseErrors.push(line);
				}
			}
			index = stdoutBuffer.indexOf('\n');
		}
	});

	child.stderr.setEncoding('utf8');
	child.stderr.on('data', (chunk) => {
		stderrChunks.push(chunk);
		stderrBuffer += chunk;
	});

	child.on('exit', (code, signal) => {
		exitInfo = { code, signal };
		if (stdoutBuffer.trim() !== '') {
			const line = stdoutBuffer.trim();
			stdoutBuffer = '';
			rawLines.push(line);
			try {
				deliver(JSON.parse(line));
			} catch {
				parseErrors.push(line);
			}
		}
		failWaiters(`Agent exited (code=${code}, signal=${signal})`);
	});

	const writeLine = (text) => {
		child.stdin.write(`${text}\n`);
	};

	const send = (message) => {
		writeLine(JSON.stringify(message));
	};

	const waitFor = (predicate, timeoutMs = 8000) => {
		const existingIndex = messages.findIndex(predicate);
		if (existingIndex !== -1) {
			return Promise.resolve(messages.splice(existingIndex, 1)[0]);
		}
		return new Promise((resolve, reject) => {
			const waiter = {
				predicate,
				resolve,
				reject,
				timer: setTimeout(() => {
					const index = waiters.indexOf(waiter);
					if (index !== -1) {
						waiters.splice(index, 1);
					}
					reject(
						new Error(
							`Timed out waiting for message. Unconsumed: ${JSON.stringify(messages)} stderr=${stderrBuffer}`,
						),
					);
				}, timeoutMs),
			};
			waiters.push(waiter);
		});
	};

	const request = async (method, params = {}, timeoutMs = 8000) => {
		const id = nextId++;
		send({ jsonrpc: '2.0', id, method, params });
		return waitFor((message) => message.id === id, timeoutMs);
	};

	const notify = (method, params = {}) => {
		send({ jsonrpc: '2.0', method, params });
	};

	const initialize = async (clientCapabilities = {}) => {
		const response = await request('initialize', {
			protocolVersion: 1,
			clientCapabilities,
			clientInfo: { name: 'test-client', version: '0.0.1' },
		});
		if (response.error) {
			throw new Error(`initialize failed: ${JSON.stringify(response.error)}`);
		}
		return response.result;
	};

	const waitForExit = (timeoutMs = 8000) =>
		new Promise((resolve, reject) => {
			if (exitInfo) {
				resolve(exitInfo);
				return;
			}
			const timer = setTimeout(() => reject(new Error('Timed out waiting for agent exit')), timeoutMs);
			child.once('exit', (code, signal) => {
				clearTimeout(timer);
				resolve({ code, signal });
			});
		});

	const close = async () => {
		if (!child.stdin.destroyed) {
			child.stdin.end();
		}
		try {
			return await waitForExit();
		} catch {
			child.kill();
			return waitForExit(2000).catch(() => exitInfo ?? { code: null, signal: 'SIGKILL' });
		}
	};

	return {
		child,
		rawLines,
		parseErrors,
		messages,
		waiters,
		get stderr() {
			return stderrChunks.join('');
		},
		get exitInfo() {
			return exitInfo;
		},
		send,
		writeLine,
		waitFor,
		request,
		notify,
		initialize,
		waitForExit,
		close,
	};
}

/**
 * Run the CLI to completion (for --setup / --check / --help style invocations).
 */
export function runCli(args, options = {}) {
	const child = spawn(process.execPath, [BIN_PATH, ...args], {
		env: cleanEnv(options.env ?? {}),
		stdio: ['pipe', 'pipe', 'pipe'],
	});
	let stdout = '';
	let stderr = '';
	child.stdout.setEncoding('utf8');
	child.stdout.on('data', (chunk) => {
		stdout += chunk;
	});
	child.stderr.setEncoding('utf8');
	child.stderr.on('data', (chunk) => {
		stderr += chunk;
	});
	if (options.input !== undefined) {
		child.stdin.write(options.input);
	}
	child.stdin.end();

	return new Promise((resolve, reject) => {
		const timer = setTimeout(() => {
			child.kill();
			reject(new Error(`CLI timed out. stdout=${stdout} stderr=${stderr}`));
		}, options.timeoutMs ?? 15000);
		child.on('error', (error) => {
			clearTimeout(timer);
			reject(error);
		});
		child.on('exit', (code, signal) => {
			clearTimeout(timer);
			resolve({ code, signal, stdout, stderr });
		});
	});
}
