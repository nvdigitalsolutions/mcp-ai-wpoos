// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Opt-in integration test against a real Kitesurf engine (Proposal 178).
 *
 * Unit tests never need a browser. This file runs only when
 * `KITESURF_TEST_ENDPOINT` points at a running engine:
 *
 *   KITESURF_TEST_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
 *     node --test test/integration/kitesurf.test.js
 *
 * It starts its own fixture server on 0.0.0.0 so the engine container can
 * reach it through `host.docker.internal`. The engine may keep private-network
 * access disabled: the fixture host is a hostname (classified public) and the
 * fixture document's subresources are same-origin.
 */

import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';
import { printPdf } from '../../src/utils/render-pdf.js';
import { settlePage } from '../../src/utils/render-settle.js';
import { applyEgressFilter, allowHostsFor } from '../../src/utils/render-egress.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const FIXTURES_DIR = path.resolve(__dirname, '../../scripts/fixtures/kitesurf');
const ENDPOINT = process.env.KITESURF_TEST_ENDPOINT;
const PORT = Number(process.env.KITESURF_TEST_FIXTURE_PORT || 4176);
const FIXTURE_BASE = process.env.KITESURF_TEST_FIXTURE_BASE
	|| `http://host.docker.internal:${PORT}`;
const ENABLED = Boolean(ENDPOINT);
const SKIP = ENABLED ? false : 'KITESURF_TEST_ENDPOINT is unset';

const ONE_PIXEL_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nS8AAAAASUVORK5CYII=',
	'base64'
);

const CONTENT_TYPES = {
	'.html': 'text/html; charset=utf-8',
	'.js': 'application/javascript; charset=utf-8',
	'.css': 'text/css; charset=utf-8',
	'.png': 'image/png',
};

let browser;
let server;

before(async () => {
	if (!ENABLED) {
		return;
	}

	server = await startFixtureServer();
	browser = await puppeteer.connect({
		browserWSEndpoint: ENDPOINT,
		timeout: Number(process.env.KITESURF_CONNECT_TIMEOUT_MS || 15000),
	});
});

after(async () => {
	if (browser) {
		await browser.close().catch(() => {});
	}
	if (server) {
		await new Promise((resolve) => server.close(resolve));
	}
});

test('navigates and captures a screenshot', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.goto(`${FIXTURE_BASE}/basic.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});
		assert.match(await page.title(), /Kitesurf probe/);

		const shot = await page.screenshot({ fullPage: true, type: 'png' });
		assert.ok(shot.length > 1000, `screenshot was ${shot.length} bytes`);
	} finally {
		await page.close().catch(() => {});
	}
});

test('reads content and accepts setContent', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.goto(`${FIXTURE_BASE}/basic.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});
		const html = await page.content();
		assert.match(html, /Kitesurf probe/);

		await page.setContent('<!doctype html><h1 id="x">set content</h1>');
		assert.equal(await page.$eval('#x', (element) => element.textContent), 'set content');
	} finally {
		await page.close().catch(() => {});
	}
});

test('honours a viewport', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.setViewport({ width: 390, height: 844 });
		await page.goto(`${FIXTURE_BASE}/styled.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});
		assert.deepEqual(page.viewport(), { width: 390, height: 844 });
	} finally {
		await page.close().catch(() => {});
	}
});

test('waits for post-load DOM changes before capture', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.goto(`${FIXTURE_BASE}/js.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});
		const settle = await settlePage(page, 'kitesurf', { timeoutMs: 5000 });
		assert.equal(settle.degraded, false);
		assert.equal(await page.$eval('#result', (element) => element.textContent), 'settled');
	} finally {
		await page.close().catch(() => {});
	}
});

test('prints a PDF through the engine contract', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.goto(`${FIXTURE_BASE}/basic.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});
		const pdf = await printPdf(page, 'kitesurf', { format: 'A4' });
		assert.equal(pdf.slice(0, 4).toString(), '%PDF');
		assert.ok(pdf.length > 1000, `PDF was ${pdf.length} bytes`);
	} finally {
		await page.close().catch(() => {});
	}
});

test('blocks an out-of-allowlist subresource', { skip: SKIP }, async () => {
	const page = await browser.newPage();
	try {
		await page.goto(`${FIXTURE_BASE}/basic.html`, {
			waitUntil: 'domcontentloaded',
			timeout: 15000,
		});

		const allowedHosts = allowHostsFor(`${FIXTURE_BASE}/basic.html`, '');
		await applyEgressFilter(page, { allowHosts: allowedHosts });

		const responses = [];
		page.on('response', (response) => responses.push([response.status(), response.url()]));

		await page.setContent(`<!doctype html>
			<img id="allowed" src="${FIXTURE_BASE}/allow.png" alt="">
			<img id="denied" src="http://127.0.0.1:8787/health" alt="">`);

		const deadline = Date.now() + 10000;
		let state;

		while (Date.now() < deadline) {
			state = await page.evaluate(() => {
				const read = (id) => {
					const image = document.getElementById(id);
					return [image.complete, image.naturalWidth];
				};
				return { allowed: read('allowed'), denied: read('denied') };
			});
			if (state.allowed[0] && state.denied[0]) {
				break;
			}
			await new Promise((resolve) => setTimeout(resolve, 100));
		}

		assert.ok(state.allowed[1] >= 1, `control image did not load: ${JSON.stringify(state)}`);
		assert.equal(state.denied[1], 0, `denied image loaded: ${JSON.stringify(state)}`);
		assert.ok(responses.some(([, url]) => url === `${FIXTURE_BASE}/allow.png`));
		assert.ok(!responses.some(([, url]) => url === 'http://127.0.0.1:8787/health'));
	} finally {
		await page.close().catch(() => {});
	}
});

/**
 * Start the fixture server on every interface.
 *
 * @return {Promise<Object>} Server.
 */
function startFixtureServer() {
	const server = http.createServer(async (request, response) => {
		const pathname = decodeURIComponent((request.url || '/').split('?')[0]);

		if (pathname === '/allow.png' || pathname === '/deny.png') {
			response.writeHead(200, {
				'content-type': 'image/png',
				'cache-control': 'no-store',
			});
			return response.end(ONE_PIXEL_PNG);
		}

		const relative = pathname.replace(/^\/+/, '') || 'basic.html';
		const file = path.resolve(FIXTURES_DIR, relative);

		if (file !== FIXTURES_DIR && !file.startsWith(`${FIXTURES_DIR}${path.sep}`)) {
			response.writeHead(403);
			return response.end('forbidden');
		}

		try {
			const data = await fs.readFile(file);
			response.writeHead(200, {
				'content-type': CONTENT_TYPES[path.extname(file)] || 'application/octet-stream',
				'cache-control': 'no-store',
			});
			return response.end(data);
		} catch {
			response.writeHead(404);
			return response.end('not found');
		}
	});

	return new Promise((resolve) => {
		server.listen(PORT, '0.0.0.0', () => resolve(server));
	});
}
