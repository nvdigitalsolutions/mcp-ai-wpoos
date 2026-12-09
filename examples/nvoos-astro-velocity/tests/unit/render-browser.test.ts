// SPDX-License-Identifier: MIT
/**
 * @fileoverview Env contract for the remote render client.
 *
 * Pure env parsing only: no browser, no network.
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { accessHeaders, renderEndpoint } from '../../src/lib/render/browser';

afterEach(() => {
	vi.unstubAllEnvs();
});

describe('renderEndpoint', () => {
	it('is undefined when unset or blank', () => {
		vi.stubEnv('NVOOS_RENDER_CDP_ENDPOINT', '');
		expect(renderEndpoint()).toBeUndefined();
		vi.stubEnv('NVOOS_RENDER_CDP_ENDPOINT', '   ');
		expect(renderEndpoint()).toBeUndefined();
	});

	it('trims a configured endpoint', () => {
		vi.stubEnv('NVOOS_RENDER_CDP_ENDPOINT', '  wss://renderer.example/devtools/browser  ');
		expect(renderEndpoint()).toBe('wss://renderer.example/devtools/browser');
	});
});

describe('accessHeaders', () => {
	it('requires both the client id and secret', () => {
		vi.stubEnv('NVOOS_RENDER_CDP_CLIENT_ID', 'id.access');
		vi.stubEnv('NVOOS_RENDER_CDP_CLIENT_SECRET', '');
		expect(accessHeaders()).toBeUndefined();
	});

	it('returns both Access headers when configured', () => {
		vi.stubEnv('NVOOS_RENDER_CDP_CLIENT_ID', 'id.access');
		vi.stubEnv('NVOOS_RENDER_CDP_CLIENT_SECRET', 'secret');
		expect(accessHeaders()).toEqual({
			'CF-Access-Client-Id': 'id.access',
			'CF-Access-Client-Secret': 'secret',
		});
	});
});
