// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Connect onboarding page + public endpoint validation tests.
 *
 * `SELF` runs the Worker from `src/index.ts` inside the Miniflare test pool, so
 * these exercise routing, HTML generation, escaping, and the pre-Stripe
 * validation path. No network calls are made: every case returns before
 * `findOrCreateCustomer()`.
 */

import { SELF } from 'cloudflare:test';
import { describe, expect, it } from 'vitest';

const SITE = 'https://cms.example.com';
const RETURN_URL =
	'https://cms.example.com/wp-admin/options-general.php?page=wp-mcp-ai-nv-cloud&nvcloud=connect';

function pageUrl(params: Record<string, string>): string {
	return `https://nvoos.cloud/connect/?${new URLSearchParams(params).toString()}`;
}

describe('GET /connect/', () => {
	it('renders the onboarding form for a valid link', async () => {
		const res = await SELF.fetch(
			pageUrl({ site_url: SITE, return_url: RETURN_URL, nvnonce: 'nonce-123' })
		);
		expect(res.status).toBe(200);
		expect(res.headers.get('content-type')).toContain('text/html');
		expect(res.headers.get('content-security-policy')).toContain("default-src 'none'");
		expect(res.headers.get('cache-control')).toBe('no-store');

		const html = await res.text();
		expect(html).toContain('Connect to NV oOS Cloud');
		expect(html).toContain('cms.example.com');
		expect(html).toContain('data-site-url="https://cms.example.com"');
		expect(html).toContain('data-return-url=');
		expect(html).toContain('session_id={CHECKOUT_SESSION_ID}');
		expect(html).toContain('nvnonce=nonce-123');
	});

	it('escapes hostile parameters instead of injecting markup', async () => {
		const hostile = 'https://cms.example.com/"\x3e\x3cimg src=x onerror=alert(1)\x3e';
		const res = await SELF.fetch(pageUrl({ site_url: hostile, return_url: hostile }));
		const html = await res.text();
		expect(res.status).toBe(200);
		expect(html).not.toContain('<img src=x');
	});

	it('refuses a return_url on a different origin', async () => {
		const res = await SELF.fetch(
			pageUrl({ site_url: SITE, return_url: 'https://evil.example/return' })
		);
		expect(res.status).toBe(200);
		const html = await res.text();
		expect(html).toContain('must be on the same origin');
		expect(html).not.toContain('id="connect-form"');
	});

	it('shows a helpful error when parameters are missing', async () => {
		const res = await SELF.fetch('https://nvoos.cloud/connect/');
		const html = await res.text();
		expect(html).toContain('missing a valid site_url');
	});
});

describe('POST /connect/start validation', () => {
	function start(body: Record<string, unknown>): Promise<Response> {
		return SELF.fetch('https://nvoos.cloud/connect/start', {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			body: JSON.stringify(body),
		});
	}

	it('rejects a cross-origin return_url before touching Stripe', async () => {
		const res = await start({
			email: 'operator@example.com',
			site_url: SITE,
			amount_usd: 25,
			return_url: 'https://evil.example/return',
			cancel_url: 'https://evil.example/cancel',
		});
		expect(res.status).toBe(400);
		const body = (await res.json()) as { error: { code: string } };
		expect(body.error.code).toBe('origin_mismatch');
	});

	it('rejects an amount below the minimum', async () => {
		const res = await start({
			email: 'operator@example.com',
			site_url: SITE,
			amount_usd: 5,
			return_url: RETURN_URL,
			cancel_url: RETURN_URL,
		});
		expect(res.status).toBe(400);
		const body = (await res.json()) as { error: { code: string } };
		expect(body.error.code).toBe('amount_below_minimum');
	});
});

describe('POST /connect/finish validation', () => {
	it('requires a session id and site_url', async () => {
		const res = await SELF.fetch('https://nvoos.cloud/connect/finish', {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			body: JSON.stringify({ stripe_session_id: '' }),
		});
		expect(res.status).toBe(400);
		const body = (await res.json()) as { error: { code: string } };
		expect(body.error.code).toBe('missing_fields');
	});
});
