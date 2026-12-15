// SPDX-License-Identifier: MIT
/**
 * @fileoverview Unit tests for adapter config storage, profiles and auth flows.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { Readable, PassThrough } from 'node:stream';

import {
	ConfigError,
	configPath,
	deleteProfileToken,
	loadConfig,
	resolveProfileName,
	resolveSettings,
	saveProfile,
} from '../dist/config.js';
import { redact } from '../dist/log.js';
import { ErrorCodes } from '../dist/protocol/errors.js';
import { normalizeSiteUrl } from '../dist/bridge/detect.js';
import { authenticateConnect, checkConnection, setupInteractive, validateConnection } from '../dist/agent/auth.js';
import { startMockHost } from './mock-host.mjs';
import { makeTempConfig } from './helpers.mjs';

function jsonRpcErrorCode(error) {
	return error && typeof error === 'object' && typeof error.code === 'number' ? error.code : undefined;
}

test('normalizeSiteUrl enforces https except loopback and strips bridge suffixes', () => {
	assert.equal(normalizeSiteUrl('https://example.com/'), 'https://example.com');
	assert.equal(normalizeSiteUrl('https://example.com/wp-json/mcp-ai/v1'), 'https://example.com');
	assert.equal(normalizeSiteUrl('https://example.com/api/v1'), 'https://example.com');
	assert.equal(normalizeSiteUrl('https://example.com/sub/path/?x=1#hash'), 'https://example.com/sub/path');
	assert.equal(normalizeSiteUrl('http://localhost:8000'), 'http://localhost:8000');
	assert.equal(normalizeSiteUrl('http://127.0.0.1:8000'), 'http://127.0.0.1:8000');
	assert.equal(normalizeSiteUrl('http://example.com', true), 'http://example.com');
	assert.throws(() => normalizeSiteUrl('http://example.com'), /HTTPS is required/);
	assert.throws(() => normalizeSiteUrl('https://user:pass@example.com'), /Credentials must not be embedded/);
	assert.throws(() => normalizeSiteUrl('ftp://example.com'));
	assert.throws(() => normalizeSiteUrl('not a url'));
});

test('config path honors NVOOS_ACP_CONFIG', () => {
	assert.equal(configPath({ NVOOS_ACP_CONFIG: '/tmp/custom.json' }), '/tmp/custom.json');
	assert.ok(configPath({}).includes('nvoos-acp'));
});

test('profile round-trip writes 0600 and refuses group/world-readable files', () => {
	const temp = makeTempConfig();
	try {
		saveProfile(
			'default',
			{ site_url: 'https://example.com', backend: 'wp', assistant_id: 7, token: 'cred_abc.secret' },
			temp.configPath,
		);
		const loaded = loadConfig(temp.configPath);
		assert.equal(loaded.profiles.default.site_url, 'https://example.com');
		assert.equal(loaded.profiles.default.backend, 'wp');
		assert.equal(loaded.profiles.default.assistant_id, 7);
		assert.equal(loaded.profiles.default.token, 'cred_abc.secret');

		if (process.platform !== 'win32') {
			const mode = fs.statSync(temp.configPath).mode & 0o777;
			assert.equal(mode, 0o600);
			fs.chmodSync(temp.configPath, 0o644);
			assert.throws(() => loadConfig(temp.configPath), ConfigError);
			fs.chmodSync(temp.configPath, 0o600);
		}

		assert.equal(deleteProfileToken('default', temp.configPath), true);
		const after = loadConfig(temp.configPath);
		assert.equal(after.profiles.default.token, undefined);
		assert.equal(deleteProfileToken('default', temp.configPath), false);
	} finally {
		temp.cleanup();
	}
});

test('resolveSettings precedence: CLI over env over profile', () => {
	const temp = makeTempConfig();
	try {
		saveProfile(
			'default',
			{ site_url: 'https://profile.example', token: 'cred_profile.tok', backend: 'wp', assistant_id: 3 },
			temp.configPath,
		);
		const configPathValue = temp.configPath;

		const fromProfile = resolveSettings({ configPath: configPathValue }, {});
		assert.equal(fromProfile.siteUrl, 'https://profile.example');
		assert.equal(fromProfile.token, 'cred_profile.tok');
		assert.equal(fromProfile.backend, 'wp');
		assert.equal(fromProfile.assistantId, 3);

		const fromEnv = resolveSettings(
			{ configPath: configPathValue },
			{ NVOOS_SITE_URL: 'https://env.example', NVOOS_TOKEN: 'cred_env.tok', NVOOS_ASSISTANT: '11' },
		);
		assert.equal(fromEnv.siteUrl, 'https://env.example');
		assert.equal(fromEnv.token, 'cred_env.tok');
		assert.equal(fromEnv.assistantId, 11);

		const fromCli = resolveSettings(
			{
				configPath: configPathValue,
				site: 'https://cli.example',
				token: 'cred_cli.tok',
				backend: 'laravel',
				assistant: '12',
			},
			{ NVOOS_SITE_URL: 'https://env.example', NVOOS_TOKEN: 'cred_env.tok' },
		);
		assert.equal(fromCli.siteUrl, 'https://cli.example');
		assert.equal(fromCli.token, 'cred_cli.tok');
		assert.equal(fromCli.backend, 'laravel');
		assert.equal(fromCli.assistantId, 12);

		assert.equal(resolveProfileName({ profile: 'other', configPath: configPathValue }, {}), 'other');
		assert.equal(resolveProfileName({ configPath: configPathValue }, { NVOOS_PROFILE: 'envprof' }), 'envprof');
		assert.equal(resolveProfileName({ configPath: configPathValue }, {}), 'default');
	} finally {
		temp.cleanup();
	}
});

test('resolveSettings fails closed with actionable errors', () => {
	const temp = makeTempConfig();
	try {
		assert.throws(
			() => resolveSettings({ configPath: temp.configPath }, {}),
			(error) => jsonRpcErrorCode(error) === ErrorCodes.AUTH_REQUIRED && /No NV oOS site/.test(error.message),
		);
		assert.throws(
			() => resolveSettings({ configPath: temp.configPath, site: 'https://example.com' }, {}),
			(error) => jsonRpcErrorCode(error) === ErrorCodes.AUTH_REQUIRED && /No NV oOS credential/.test(error.message),
		);
		assert.throws(
			() =>
				resolveSettings(
					{ configPath: temp.configPath, site: 'https://example.com', token: 'cred_x.y', backend: 'magic' },
					{},
				),
			(error) => jsonRpcErrorCode(error) === ErrorCodes.INVALID_PARAMS && /Invalid backend/.test(error.message),
		);
	} finally {
		temp.cleanup();
	}
});

test('redact masks credential-shaped and known secret values', () => {
	assert.equal(redact('token cred_abc123.secret_XYZ here'), 'token cred_[redacted] here');
	assert.equal(redact('Authorization: Bearer abcdefghijklmnop'), 'Authorization: Bearer [redacted]');
	assert.equal(redact('key sk-1234567890abcdef'), 'key sk-[redacted]');
	assert.equal(redact('my secret is hunter2', ['hunter2']), 'my secret is [redacted]');
});

test('setupInteractive validates against a host and writes the profile from piped input', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	const output = new PassThrough();
	let outputText = '';
	output.on('data', (chunk) => {
		outputText += chunk.toString('utf8');
	});
	try {
		// One chunk with all three answers exercises the shared piped line reader.
		const input = Readable.from([`${host.url}\n${host.state.token}\n7\n`]);
		const result = await setupInteractive({
			configPath: temp.configPath,
			env: {},
			streams: { input, output },
		});

		assert.equal(result.backend, 'wp');
		assert.equal(result.siteUrl, host.url);
		assert.equal(result.profileName, 'default');

		const saved = loadConfig(temp.configPath);
		assert.equal(saved.profiles.default.site_url, host.url);
		assert.equal(saved.profiles.default.token, host.state.token);
		assert.equal(saved.profiles.default.backend, 'wp');
		assert.equal(saved.profiles.default.assistant_id, 7);
		assert.match(outputText, /connected to/);
		assert.equal(outputText.includes(host.state.token), false);

		if (process.platform !== 'win32') {
			assert.equal(fs.statSync(temp.configPath).mode & 0o777, 0o600);
		}
	} finally {
		await host.close();
		temp.cleanup();
	}
});

test('setupInteractive rejects a bad credential without writing a profile', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	const output = new PassThrough();
	try {
		const input = Readable.from([`${host.url}\nwrong-token\n\n`]);
		await assert.rejects(
			() =>
				setupInteractive({
					configPath: temp.configPath,
					env: {},
					streams: { input, output },
				}),
			/Authentication failed|401/,
		);
		assert.equal(fs.existsSync(temp.configPath), false);
	} finally {
		await host.close();
		temp.cleanup();
	}
});

test('validateConnection requires bridge version 1', async () => {
	const good = await startMockHost({ backend: 'wp' });
	const old = await startMockHost({ backend: 'wp', bridgeVersion: 2 });
	try {
		const result = await validateConnection({ siteUrl: good.url, token: good.state.token });
		assert.equal(result.backend, 'wp');
		assert.equal(result.bridgeVersion, 1);

		await assert.rejects(
			() => validateConnection({ siteUrl: old.url, token: old.state.token }),
			/Unsupported ACP bridge version 2/,
		);
	} finally {
		await good.close();
		await old.close();
	}
});

test('checkConnection resolves the assistant name and cleans up its temporary session', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	try {
		saveProfile(
			'default',
			{ site_url: host.url, backend: 'wp', assistant_id: 7, token: host.state.token },
			temp.configPath,
		);
		const result = await checkConnection({ configPath: temp.configPath, env: {} });
		assert.equal(result.siteUrl, host.url);
		assert.equal(result.backend, 'wp');
		assert.equal(result.bridgeVersion, 1);
		assert.equal(result.assistantId, 7);
		assert.equal(result.assistantName, 'Seven Assistant');

		const methods = host.state.calls.map((call) => call.method);
		assert.ok(methods.includes('session/new'));
		assert.ok(methods.includes('session/delete'));
		assert.equal(host.state.sessions.size, 0);
	} finally {
		await host.close();
		temp.cleanup();
	}
});

test('authenticateConnect returns early for an already valid profile', async () => {
	const host = await startMockHost({ backend: 'wp' });
	const temp = makeTempConfig();
	let opened = 0;
	try {
		saveProfile('default', { site_url: host.url, token: host.state.token, backend: 'wp' }, temp.configPath);
		const result = await authenticateConnect({
			configPath: temp.configPath,
			profileName: 'default',
			env: {},
			openBrowser: () => {
				opened++;
			},
		});
		assert.equal(result.backend, 'wp');
		assert.equal(opened, 0);
	} finally {
		await host.close();
		temp.cleanup();
	}
});

test('authenticateConnect runs the loopback form when no profile exists', async () => {
	const host = await startMockHost({ backend: 'laravel' });
	const temp = makeTempConfig();
	let openedUrl = '';
	let resolveUrl;
	const urlReady = new Promise((resolve) => {
		resolveUrl = resolve;
	});
	try {
		const connectPromise = authenticateConnect({
			configPath: temp.configPath,
			profileName: 'default',
			env: {},
			timeoutMs: 15000,
			openBrowser: (url) => {
				openedUrl = url;
				resolveUrl(url);
			},
		});

		const loopbackUrl = await urlReady;
		assert.match(loopbackUrl, /^http:\/\/127\.0\.0\.1:\d+\/$/);

		const page = await fetch(loopbackUrl);
		assert.equal(page.status, 200);
		const pageHtml = await page.text();
		assert.match(pageHtml, /Connect NV oOS/);

		const body = new URLSearchParams({
			site_url: host.url,
			token: host.state.token,
			assistant_id: '9',
		});
		const response = await fetch(`${loopbackUrl}connect`, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body,
		});
		assert.equal(response.status, 200);
		const responseHtml = await response.text();
		assert.match(responseHtml, /Connected/);
		assert.equal(responseHtml.includes(host.state.token), false);

		const result = await connectPromise;
		assert.equal(result.backend, 'laravel');
		assert.equal(result.siteUrl, host.url);
		assert.ok(openedUrl.startsWith('http://127.0.0.1:'));

		const saved = loadConfig(temp.configPath);
		assert.equal(saved.profiles.default.backend, 'laravel');
		assert.equal(saved.profiles.default.assistant_id, 9);
		assert.equal(saved.profiles.default.token, host.state.token);
	} finally {
		await host.close();
		temp.cleanup();
	}
});
