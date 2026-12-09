// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins host-pattern escaping, subdomain matching, and
 * fail-closed filter application.
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import {
	allowHostsFor,
	applyEgressFilter,
	buildAllowPatterns,
	hostPattern,
} from './render-egress.js';

test('hostPattern matches the host and its subdomains', () => {
	const pattern = hostPattern('example.com');
	assert.equal(pattern, '^https?://([a-z0-9-]+\\.)*example\\.com(?::\\d+)?(?:/|$)');
	assert.equal(new RegExp(pattern).test('https://example.com/'), true);
	assert.equal(new RegExp(pattern).test('https://www.example.com/a'), true);
	assert.equal(new RegExp(pattern).test('https://evilexample.com/'), false);
	assert.equal(new RegExp(pattern).test('https://example.com.evil/'), false);
});

test('allowHostsFor merges the target and configured hosts', () => {
	const hosts = allowHostsFor(
		'https://www.example.com/path?q=1',
		' cdn.example.com, assets.example.net, , '
	);
	assert.deepEqual(hosts.sort(), ['assets.example.net', 'cdn.example.com', 'www.example.com']);
});

test('allowHostsFor ignores non-http targets', () => {
	const hosts = allowHostsFor('file:///etc/passwd', '');
	assert.deepEqual(hosts, []);
});

test('buildAllowPatterns deduplicates', () => {
	const patterns = buildAllowPatterns(['example.com', 'example.com']);
	assert.equal(patterns.length, 1);
});

test('applyEgressFilter sends the allowlist and rejects file:', async () => {
	const calls = [];
	const page = {
		createCDPSession: async () => ({
			send: async (method, params) => {
				calls.push({ method, params });
				return { ok: true };
			},
		}),
	};

	const result = await applyEgressFilter(page, { allowHosts: ['example.com'] });

	assert.deepEqual(result.patterns, [hostPattern('example.com')]);
	assert.equal(calls.length, 1);
	assert.equal(calls[0].method, 'Kitesurf.setOutboundFilters');
	assert.deepEqual(calls[0].params.allowRequestPattern, [hostPattern('example.com')]);
	assert.deepEqual(calls[0].params.rejectRequestPattern, ['^file:']);
});

test('applyEgressFilter fails closed on an empty allowlist', async () => {
	const page = { createCDPSession: async () => ({ send: async () => ({ ok: true }) }) };
	await assert.rejects(
		() => applyEgressFilter(page, { allowHosts: [] }),
		(error) => error.status === 400 && /allowlist is empty/.test(error.message)
	);
});

test('applyEgressFilter fails closed when the engine rejects the filter', async () => {
	const page = {
		createCDPSession: async () => ({
			send: async () => ({ ok: false, error: 'pattern rejected' }),
		}),
	};

	await assert.rejects(
		() => applyEgressFilter(page, { allowHosts: ['example.com'] }),
		(error) => error.status === 502 && /pattern rejected/.test(error.message)
	);
});
