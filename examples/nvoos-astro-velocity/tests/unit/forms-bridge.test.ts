// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// forms-bridge.test.ts — the WordPress-owned delivery contract.
//
// The route's fallback logic depends on these mappings, so each one is pinned:
// a response the bridge considers a success must not be read as a failure (and
// vice versa), or an enquiry is either lost or duplicated.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	formsBridgeBody,
	readFormsBridgeConfig,
	submitToFormsBridge,
	type FormsBridgePayload,
} from '../../src/lib/forms-bridge';

const payload: FormsBridgePayload = {
	form: 'contact',
	fields: { name: 'Ada', email: 'ada@example.com', message: 'Hello.' },
	honeypot: '',
	timestamp: 1_700_000_000_000,
	page: 'https://store.example/contact/',
	idempotencyKey: 'abc123',
	clientIp: '203.0.113.7',
	userAgent: 'Mozilla/5.0 (test)',
};

describe('readFormsBridgeConfig', () => {
	it('is undefined without a bridge URL (direct mode)', () => {
		expect(readFormsBridgeConfig({})).toBeUndefined();
		expect(readFormsBridgeConfig({ NVOOS_FORMS_BRIDGE_URL: '   ' })).toBeUndefined();
	});

	it('appends /forms/submit to the REST base', () => {
		expect(
			readFormsBridgeConfig({
				NVOOS_FORMS_BRIDGE_URL: 'https://cms.example.com/wp-json/nvoos-commerce/v1/',
			})
		).toEqual({
			endpoint: 'https://cms.example.com/wp-json/nvoos-commerce/v1/forms/submit',
			origin: undefined,
		});
	});

	it('accepts a full endpoint without doubling the path', () => {
		expect(
			readFormsBridgeConfig({
				NVOOS_FORMS_BRIDGE_URL: 'https://cms.example.com/wp-json/nvoos-commerce/v1/forms/submit',
				NVOOS_FORMS_BRIDGE_ORIGIN: 'https://store.example',
			})
		).toEqual({
			endpoint: 'https://cms.example.com/wp-json/nvoos-commerce/v1/forms/submit',
			origin: 'https://store.example',
		});
	});
});

describe('formsBridgeBody', () => {
	it('maps the payload onto the bridge contract', () => {
		expect(formsBridgeBody(payload)).toEqual({
			form: 'contact',
			fields: payload.fields,
			honeypot: '',
			timestamp: 1_700_000_000_000,
			page: 'https://store.example/contact/',
			idempotency_key: 'abc123',
		});
	});
});

describe('submitToFormsBridge', () => {
	it('maps an ok envelope', async () => {
		const fetchImpl = (async () =>
			new Response(JSON.stringify({ ok: true, message: 'Thanks', id: 12 }), {
				status: 200,
				headers: { 'content-type': 'application/json' },
			})) as typeof fetch;

		const result = await submitToFormsBridge(
			{ endpoint: 'https://cms.example/wp-json/nvoos-commerce/v1/forms/submit' },
			payload,
			fetchImpl
		);

		expect(result).toEqual({
			ok: true,
			status: 200,
			message: 'Thanks',
			id: 12,
			errors: undefined,
		});
	});

	it('maps a WP_Error envelope as a failure', async () => {
		const fetchImpl = (async () =>
			new Response(
				JSON.stringify({
					code: 'nvoos_bridge_forms_bad_origin',
					message: 'The request origin is not allowed.',
					data: { status: 403 },
				}),
				{ status: 403, headers: { 'content-type': 'application/json' } }
			)) as typeof fetch;

		const result = await submitToFormsBridge(
			{ endpoint: 'https://cms.example/wp-json/nvoos-commerce/v1/forms/submit' },
			payload,
			fetchImpl
		);

		expect(result.ok).toBe(false);
		expect(result.status).toBe(403);
		expect(result.message).toBe('The request origin is not allowed.');
	});

	it('maps a network failure without throwing', async () => {
		const fetchImpl = (async () => {
			throw new Error('connection refused');
		}) as typeof fetch;

		const result = await submitToFormsBridge(
			{ endpoint: 'https://cms.example/wp-json/nvoos-commerce/v1/forms/submit' },
			payload,
			fetchImpl
		);

		expect(result).toEqual({ ok: false, status: 0, message: 'connection refused' });
	});

	it('sends provenance and client-IP headers, never a credential', async () => {
		let captured: RequestInit | undefined;
		const fetchImpl = (async ( _input: RequestInfo | URL, init?: RequestInit ) => {
			captured = init;
			return new Response(JSON.stringify({ ok: true }), {
				status: 200,
				headers: { 'content-type': 'application/json' },
			});
		}) as typeof fetch;

		await submitToFormsBridge(
			{
				endpoint: 'https://cms.example/wp-json/nvoos-commerce/v1/forms/submit',
				origin: 'https://store.example',
			},
			payload,
			fetchImpl
		);

		const headers = captured?.headers as Record< string, string >;
		expect(headers[ 'content-type' ]).toBe('application/json');
		expect(headers[ 'x-nvoos-form-origin' ]).toBe('https://store.example');
		expect(headers[ 'x-nvoos-client-ip' ]).toBe('203.0.113.7');
		expect(headers[ 'x-nvoos-user-agent' ]).toBe('Mozilla/5.0 (test)');
		expect(Object.keys(headers)).not.toContain('authorization');
	});
});
