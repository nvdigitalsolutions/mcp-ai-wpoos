// SPDX-License-Identifier: MIT
/**
 * @fileoverview Unit tests for CLI flags, config persistence and exit codes.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

import { loadConfig } from '../dist/config.js';
import { startMockHost } from './mock-host.mjs';
import { makeTempConfig, runCli } from './helpers.mjs';

test('--version and --help exit 0 on stdout', async () => {
	const version = await runCli(['--version']);
	assert.equal(version.code, 0);
	assert.equal(version.stdout.trim(), 'nvoos-acp 0.1.2');
	assert.equal(version.stderr, '');

	const help = await runCli(['--help']);
	assert.equal(help.code, 0);
	assert.match(help.stdout, /Usage:/);
	assert.match(help.stdout, /--setup/);
	assert.match(help.stdout, /NVOOS_TOKEN/);
});

test('unknown options and conflicting modes fail with usage exit code', async () => {
	const unknown = await runCli(['--bogus']);
	assert.equal(unknown.code, 2);
	assert.match(unknown.stderr, /Unknown option: --bogus/);

	const missingValue = await runCli(['--site']);
	assert.equal(missingValue.code, 2);
	assert.match(missingValue.stderr, /requires a value/);

	const conflict = await runCli(['--setup', '--check']);
	assert.equal(conflict.code, 2);
	assert.match(conflict.stderr, /cannot be combined/);

	const valueForBoolean = await runCli(['--setup=yes']);
	assert.equal(valueForBoolean.code, 2);
	assert.match(valueForBoolean.stderr, /does not take a value/);
});

test('--check prints diagnostics to stderr and exits 0', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const result = await runCli(['--check'], {
			env: {
				NVOOS_SITE_URL: host.url,
				NVOOS_TOKEN: host.state.token,
				NVOOS_BACKEND: 'wp',
				NVOOS_ASSISTANT: '7',
			},
		});
		assert.equal(result.code, 0);
		assert.equal(result.stdout, '');
		assert.match(result.stderr, new RegExp(`site: ${host.url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`));
		assert.match(result.stderr, /backend: wp/);
		assert.match(result.stderr, /bridgeVersion: 1/);
		assert.match(result.stderr, /assistant: 7 \(Seven Assistant\)/);
		assert.equal(result.stderr.includes(host.state.token), false);
	} finally {
		await host.close();
	}
});

test('--check exits non-zero on failure', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const result = await runCli(['--check'], {
			env: {
				NVOOS_SITE_URL: host.url,
				NVOOS_TOKEN: 'cred_wrong.token',
				NVOOS_BACKEND: 'wp',
			},
		});
		assert.equal(result.code, 1);
		assert.match(result.stderr, /Authentication failed|401/);
	} finally {
		await host.close();
	}
});

test('--setup reads piped answers in one chunk, writes 0600 config, and keeps stdout clean', async () => {
	const host = await startMockHost({ backend: 'laravel' });
	const temp = makeTempConfig();
	try {
		const result = await runCli(['--setup', '--config', temp.configPath], {
			input: `${host.url}\n${host.state.token}\n7\n`,
			env: {},
		});
		assert.equal(result.code, 0, result.stderr);
		assert.equal(result.stdout, '');
		assert.match(result.stderr, /connected to/);
		assert.equal(result.stderr.includes(host.state.token), false);

		const config = loadConfig(temp.configPath);
		assert.equal(config.profiles.default.site_url, host.url);
		assert.equal(config.profiles.default.backend, 'laravel');
		assert.equal(config.profiles.default.assistant_id, 7);
		assert.equal(config.profiles.default.token, host.state.token);
		if (process.platform !== 'win32') {
			assert.equal(fs.statSync(temp.configPath).mode & 0o777, 0o600);
		}
	} finally {
		await host.close();
		temp.cleanup();
	}
});

test('--setup fails cleanly with no input and no credentials', async () => {
	const temp = makeTempConfig();
	try {
		const result = await runCli(['--setup', '--config', temp.configPath], { input: '', env: {} });
		assert.equal(result.code, 1);
		assert.match(result.stderr, /required|No NV oOS|Site URL/);
		assert.equal(fs.existsSync(temp.configPath), false);
	} finally {
		temp.cleanup();
	}
});

test('--token warns about shell history exposure', async () => {
	const host = await startMockHost({ backend: 'wp' });
	try {
		const result = await runCli(['--check', '--site', host.url, '--token', host.state.token], {
			env: { NVOOS_BACKEND: 'wp' },
		});
		assert.equal(result.code, 0);
		assert.match(result.stderr, /command line exposes it in shell history/);
	} finally {
		await host.close();
	}
});

test('default mode with closed stdin exits cleanly', async () => {
	const result = await runCli([], {
		env: { NVOOS_ACP_CONFIG: '/nonexistent/nvoos-acp/config.json' },
	});
	assert.equal(result.code, 0);
	assert.equal(result.stdout, '');
});
