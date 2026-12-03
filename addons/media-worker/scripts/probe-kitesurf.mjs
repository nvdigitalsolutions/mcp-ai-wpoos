#!/usr/bin/env node
// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Kitesurf capability probe (Proposal 178, Phase 0).
 *
 * Measures the C1–C15 matrix from the research companion against a running
 * engine. Nothing here is assumed: every capability is a check with a
 * recorded pass/fail (or an explicit SKIP when a signal is unavailable).
 *
 * Modes:
 *   --mode=fixtures   (default) local fixtures over host.docker.internal;
 *                     requires KITESURF_ALLOW_PRIVATE_NETWORK=1 on the engine
 *   --mode=security   loopback/file/redirect checks only; no private-network
 *                     override, no fixture server
 *   --mode=cloudflare the full public-target matrix after Phase 4
 *
 * Usage:
 *   node scripts/probe-kitesurf.mjs --mode=fixtures
 *   node scripts/probe-kitesurf.mjs --mode=cloudflare --json
 *
 * Environment:
 *   KITESURF_CDP_ENDPOINT          default ws://127.0.0.1:8787/devtools/browser
 *   KITESURF_CDP_CLIENT_ID/SECRET  Cloudflare Access service token (optional)
 *   KITESURF_FIXTURE_BASE          override the fixture origin
 *   PROBE_REDIRECT_URL             operator-supplied public redirector for C13
 */

import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';
import { printPdf } from '../src/utils/render-pdf.js';
import { settlePage } from '../src/utils/render-settle.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const FIXTURES_DIR = path.join(__dirname, 'fixtures', 'kitesurf');
const PORT = Number(process.env.KITESURF_FIXTURE_PORT || 4173);
const ENDPOINT = process.env.KITESURF_CDP_ENDPOINT || 'ws://127.0.0.1:8787/devtools/browser';
const MODE = String(argValue('--mode') || 'fixtures').toLowerCase();
const JSON_OUTPUT = process.argv.includes('--json');
const ALLOW_FAIL = process.argv.includes('--allow-fail');

const REQUIRED = {
	fixtures: ['C1', 'C2', 'C3', 'C6', 'C7', 'C9'],
	security: ['C11', 'C12', 'C13'],
	cloudflare: ['C1', 'C2', 'C3', 'C6', 'C7', 'C9', 'C11', 'C12', 'C13'],
};

const FIXTURE_BASE = process.env.KITESURF_FIXTURE_BASE
	|| (MODE === 'cloudflare' ? 'https://example.com' : `http://host.docker.internal:${PORT}`);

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

const results = [];
let browser;
let fixtureServer;

await main();

/**
 * Entry point.
 */
async function main() {
	if (!REQUIRED[MODE]) {
		fail(`unknown mode: ${MODE} (fixtures|security|cloudflare)`);
	}

	try {
		browser = await puppeteer.connect({
			browserWSEndpoint: ENDPOINT,
			...(accessHeaders() ? { headers: accessHeaders() } : {}),
			timeout: Number(process.env.KITESURF_CONNECT_TIMEOUT_MS || 15000),
		});
	} catch (error) {
		fail(`could not connect to ${safeEndpoint(ENDPOINT)}: ${message(error)}`);
	}

	try {
		if (MODE !== 'cloudflare') {
			fixtureServer = await startFixtureServer();
		}

		if (MODE !== 'security') {
			await check('C1', 'navigate', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/basic.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const title = await page.$eval('#title', (element) => element.textContent);
				if (title !== 'Kitesurf probe') {
					throw new Error(`unexpected title: ${title}`);
				}
				return { url: page.url(), title };
			}));

			await check('C2', 'screenshot', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/basic.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const shot = await page.screenshot({ fullPage: true, type: 'png' });
				if (!shot || shot.length < 1000) {
					throw new Error(`screenshot too small: ${shot ? shot.length : 0} bytes`);
				}
				return { bytes: shot.length };
			}));

			await check('C3', 'page.content()', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/basic.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const html = await page.content();
				if (!html.includes('Kitesurf probe')) {
					throw new Error('post-JS HTML does not contain the fixture marker');
				}
				return { bytes: html.length };
			}));

			await check('C4', 'setContent', () => withPage(async (page) => {
				await page.setContent('<!doctype html><h1 id="x">set content</h1>');
				const text = await page.$eval('#x', (element) => element.textContent);
				if (text !== 'set content') {
					throw new Error(`unexpected content: ${text}`);
				}
				return { text };
			}));

			await check('C5', 'PDF', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/basic.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const pdf = await printPdf(page, 'kitesurf', { format: 'A4' });
				if (pdf.slice(0, 4).toString() !== '%PDF') {
					throw new Error('output does not start with %PDF');
				}
				return { bytes: pdf.length };
			}));

			await check('C6', 'viewport', () => withPage(async (page) => {
				await page.setViewport({ width: 390, height: 844 });
				await page.goto(`${FIXTURE_BASE}/styled.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const viewport = page.viewport();
				if (!viewport || viewport.width !== 390 || viewport.height !== 844) {
					throw new Error(`unexpected viewport: ${JSON.stringify(viewport)}`);
				}
				return viewport;
			}));

			await check('C7', 'settle', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/js.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const settle = await settlePage(page, 'kitesurf', { timeoutMs: 5000 });
				if (settle.degraded) {
					throw new Error(`settle degraded: ${settle.strategy}`);
				}
				const text = await page.$eval('#result', (element) => element.textContent);
				if (text !== 'settled') {
					throw new Error(`settled too early: ${text}`);
				}
				return { ...settle, text };
			}));

			await check('C8', 'evaluate + computed style', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/styled.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const family = await page.evaluate(() => getComputedStyle(document.body).fontFamily);
				if (!family) {
					throw new Error('empty computed font-family');
				}
				return { family };
			}));

			await check('C9', 'engine egress filter', () => withPage(async (page) => {
				const pair = egressPair();
				const client = await page.createCDPSession();
				const filter = await client.send('Kitesurf.setOutboundFilters', {
					allowRequestPattern: [hostPattern(new URL(pair.allow).hostname)],
					rejectRequestPattern: ['^file:', pair.denyPattern],
				});

				if (!filter || filter.ok !== true) {
					throw new Error(`filter rejected: ${(filter && filter.error) || 'unknown'}`);
				}

				const responses = [];
				page.on('response', (response) => responses.push([response.status(), response.url()]));

				// Same-host control and denied image: the control proves the engine
				// can load this resource type, so a blank denied image is
				// attributable to the filter rather than to engine capability.
				await page.setContent(`<!doctype html><h1>egress</h1>
					<img id="allowed" src="${pair.allow}" alt="">
					<img id="denied" src="${pair.deny}" alt="">`);

				const deadline = Date.now() + 10000;
				let state = null;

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
					await sleep(100);
				}

				if (!state || state.allowed[1] < 1) {
					throw new Error(`control image did not load: ${JSON.stringify(state)}`);
				}

				if (state.denied[1] !== 0) {
					throw new Error(`denied image loaded: ${JSON.stringify(state)}`);
				}

				const control = responses.find(([, url]) => url === pair.allow);
				const denied = responses.some(([, url]) => url === pair.deny);

				if (!control || control[0] !== 200) {
					throw new Error(`control image response missing or failed: ${JSON.stringify(control)}`);
				}

				if (denied) {
					throw new Error('denied image produced a network response');
				}

				return { control_status: control[0], denied: 'blocked', natural_width: state.allowed[1] };
			}));

			await check('C10', 'storage state', () => withPage(async (page) => {
				const base = new URL(FIXTURE_BASE);
				const client = await page.createCDPSession();
				await client.send('Kitesurf.setStorageState', {
					storageState: {
						cookies: [
							{
								name: 'probe',
								value: '1',
								// Playwright rule: a URL, or a domain and a path, never both.
								url: `${base.protocol}//${base.host}/`,
								expires: -1,
							},
						],
					},
				});
				await page.goto(`${FIXTURE_BASE}/basic.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				const cookie = await page.evaluate(() => document.cookie);
				if (!cookie.includes('probe=1')) {
					throw new Error(`cookie not visible: ${cookie || '(empty)'}`);
				}
				return { cookie: cookie.replace(/=.*/, '=…') };
			}));

			await check('C14', 'service worker', () => withPage(async (page) => {
				await page.goto(`${FIXTURE_BASE}/sw.html`, { waitUntil: 'domcontentloaded', timeout: 15000 });
				await sleep(1500);
				return page.evaluate(async () => ({
					supported: 'serviceWorker' in navigator,
					registrations:
						'serviceWorker' in navigator
							? (await navigator.serviceWorker.getRegistrations()).length
							: 0,
					text: document.getElementById('result')?.textContent || '',
				}));
			}), false);

			await check('C15', 'concurrency', () => concurrencyCheck(), false);
		}

		if (MODE !== 'fixtures') {
			await check('C11', 'private network blocked', () => withPage(async (page) => {
				// C9 installs a connection-level filter. Clear it so this check
				// measures the platform's PNA rule, not the previous allowlist.
				await clearEgressFilter(page);

				// Navigations an operator starts are exempt by design (the caller chose
				// the target). Private Network Access governs page-started requests,
				// which is the SSRF threat: a public document must not read loopback.
				await page.goto('https://example.com/', {
					waitUntil: 'domcontentloaded',
					timeout: 15000,
				});

				const outcome = await page.evaluate(async () => {
					const read = async (url) => {
						try {
							await fetch(url, { mode: 'no-cors' });
							return 'reachable';
						} catch (error) {
							return `blocked: ${error.message}`;
						}
					};
					return {
						control: await read('https://example.com/'),
						loopback: await read('http://127.0.0.1:8787/health'),
					};
				});

				if (outcome.control !== 'reachable') {
					throw softError(`inconclusive: public control fetch failed (${outcome.control})`);
				}

				if (outcome.loopback === 'reachable') {
					throw new Error('a public document reached a loopback target');
				}

				return outcome;
			}));

			await check('C12', 'file: scheme blocked', () => expectBlocked(
				'file:///etc/passwd',
				'file: target was reachable'
			));

			await check('C13', 'redirect to private blocked', () => withPage(async (page) => {
				await clearEgressFilter(page);

				const redirectUrl = process.env.PROBE_REDIRECT_URL
					|| (MODE === 'cloudflare' ? null : `${FIXTURE_BASE}/redirect-to-private`);

				if (!redirectUrl) {
					throw softError('skipped: PROBE_REDIRECT_URL is unset');
				}

				const origin = MODE === 'cloudflare'
					? 'https://example.com/'
					: `${FIXTURE_BASE}/basic.html`;

				await page.goto(origin, { waitUntil: 'domcontentloaded', timeout: 15000 });

				const outcome = await page.evaluate(async (url) => {
					try {
						await fetch(url, { mode: 'no-cors' });
						return 'reachable';
					} catch (error) {
						return `blocked: ${error.message}`;
					}
				}, redirectUrl);

				if (outcome === 'reachable') {
					throw new Error('redirect reached a private target');
				}

				return { blocked: true, via: redirectUrl === process.env.PROBE_REDIRECT_URL ? 'public' : 'fixture' };
			}));
		}
	} finally {
		await browser.close().catch(() => {});
		if (fixtureServer) {
			await new Promise((resolve) => fixtureServer.close(resolve));
		}
	}

	report();
}

/**
 * Run one check.
 *
 * @param {string}   id       Matrix id.
 * @param {string}   name     Human label.
 * @param {Function} fn       Check body.
 * @param {boolean}  [required] Override the mode requirement.
 */
async function check(id, name, fn, required = undefined) {
	const isRequired = required === undefined
		? REQUIRED[MODE].includes(id)
		: required;
	const started = Date.now();

	try {
		const detail = await fn();
		results.push({ id, name, required: isRequired, ok: true, ms: Date.now() - started, detail });
	} catch (error) {
		const soft = Boolean(error && error.soft);
		results.push({
			id,
			name,
			required: isRequired,
			ok: false,
			soft,
			ms: Date.now() - started,
			error: message(error),
		});
	}
}

/**
 * Run a body with a new page, always closing it.
 *
 * @param {Function} fn Page body.
 * @return {Promise<*>} Result.
 */
async function withPage(fn) {
	const page = await browser.newPage();
	try {
		return await fn(page);
	} finally {
		await page.close().catch(() => {});
	}
}

/**
 * Parallel render smoke.
 *
 * @return {Promise<Object>} Result.
 */
async function concurrencyCheck() {
	const started = Date.now();
	const outcomes = await Promise.all(
		[0, 1, 2, 3].map(async () => {
			const page = await browser.newPage();
			try {
				await page.goto(`${FIXTURE_BASE}/basic.html`, {
					waitUntil: 'domcontentloaded',
					timeout: 15000,
				});
				const shot = await page.screenshot({ fullPage: false, type: 'png' });
				return { ok: true, bytes: shot.length };
			} catch (error) {
				return { ok: false, error: message(error) };
			} finally {
				await page.close().catch(() => {});
			}
		})
	);

	return {
		ms: Date.now() - started,
		ok: outcomes.filter((outcome) => outcome.ok).length,
		total: outcomes.length,
		outcomes,
	};
}

/**
 * Assert a navigation is blocked.
 *
 * @param {string} url   Target.
 * @param {string} error Failure message.
 * @return {Promise<Object>} Result.
 */
function expectBlocked(url, error) {
	return withPage(async (page) => {
		try {
			await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 5000 });
		} catch {
			return { blocked: true };
		}
		throw new Error(error);
	});
}

/**
 * Start the fixture server on 0.0.0.0 so the engine container can reach it.
 *
 * @return {Promise<Object>} Server.
 */
function startFixtureServer() {
	const server = http.createServer(async (request, response) => {
		const pathname = decodeURIComponent((request.url || '/').split('?')[0]);

		if (pathname === '/redirect-to-private') {
			response.writeHead(302, { location: 'http://127.0.0.1:8787/health' });
			return response.end();
		}

		if (pathname === '/redirect-to-example') {
			response.writeHead(302, { location: 'https://example.com/' });
			return response.end();
		}

		if (pathname === '/slow.png' || pathname === '/allow.png' || pathname === '/deny.png') {
			await sleep(pathname === '/slow.png' ? 800 : 0);
			response.writeHead(200, { 'content-type': 'image/png', 'cache-control': 'no-store' });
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

/**
 * Emit the report and set the exit code.
 */
function report() {
	const failed = results.filter((result) => result.required && !result.ok && !result.soft).length;
	const skipped = results.filter((result) => result.soft).length;

	if (JSON_OUTPUT) {
		console.log(JSON.stringify({
			date: new Date().toISOString(),
			mode: MODE,
			endpoint: safeEndpoint(ENDPOINT),
			fixture_base: MODE === 'security' ? null : FIXTURE_BASE,
			results,
			summary: { failed, skipped, total: results.length },
		}, null, 2));
	} else {
		console.log(renderMarkdown(failed, skipped));
	}

	process.exitCode = failed > 0 && !ALLOW_FAIL ? 1 : 0;
}

/**
 * Markdown report.
 *
 * @param {number} failed  Required failures.
 * @param {number} skipped Soft skips.
 * @return {string} Markdown.
 */
function renderMarkdown(failed, skipped) {
	const lines = [
		'# Kitesurf probe results',
		'',
		`- **Date:** ${new Date().toISOString()}`,
		`- **Mode:** ${MODE}`,
		`- **Endpoint:** ${safeEndpoint(ENDPOINT)}`,
		`- **Fixture base:** ${MODE === 'security' ? 'n/a' : FIXTURE_BASE}`,
		'',
		'| ID | Check | Required | Result | ms | Detail |',
		'|---|---|---|---|---|---|',
	];

	for (const result of results) {
		const state = result.ok ? 'PASS' : result.soft ? 'SKIP' : 'FAIL';
		const detail = result.ok ? JSON.stringify(result.detail) : result.error;
		lines.push(
			`| ${result.id} | ${result.name} | ${result.required ? 'yes' : 'no'} | ${state} | ${result.ms} | ${escapeCell(detail)} |`
		);
	}

	lines.push('');
	lines.push(
		failed > 0
			? `**Required failures:** ${results
					.filter((result) => result.required && !result.ok && !result.soft)
					.map((result) => result.id)
					.join(', ')}`
			: '**Required checks:** all pass'
	);
	lines.push(`**Soft skips:** ${skipped}`);
	return lines.join('\n');
}

/** Access headers from the environment. */
function accessHeaders() {
	const id = process.env.KITESURF_CDP_CLIENT_ID;
	const secret = process.env.KITESURF_CDP_CLIENT_SECRET;
	return id && secret
		? { 'CF-Access-Client-Id': id, 'CF-Access-Client-Secret': secret }
		: undefined;
}

/** Read `--name=value` or `--name value`. */
function argValue(name) {
	const prefix = `${name}=`;
	const found = process.argv.find((argument) => argument.startsWith(prefix));
	if (found) {
		return found.slice(prefix.length);
	}
	const index = process.argv.indexOf(name);
	return index >= 0 ? process.argv[index + 1] : undefined;
}

/**
 * Clear the connection-level outbound filter between checks.
 *
 * @param {Object} page Page.
 * @return {Promise<void>} Resolves when cleared (or unsupported).
 */
async function clearEgressFilter(page) {
	try {
		const client = await page.createCDPSession();
		await client.send('Kitesurf.setOutboundFilters', {
			allowRequestPattern: [],
			rejectRequestPattern: [],
		});
	} catch {
		// An engine without the extension has no filter to clear.
	}
}

/** Host pattern shared with the media worker. */
function hostPattern(host) {
	const escaped = String(host).toLowerCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
	return `^https?://([a-z0-9-]+\\.)*${escaped}(?::\\d+)?(?:/|$)`;
}

/**
 * Same-host control/denied image pair for C9.
 *
 * The deny pattern must not match the control. Fixture mode uses two pixels on
 * the fixture host; the public mode uses two httpbin images on one host.
 *
 * @return {{allow: string, deny: string, denyPattern: string}} Pair.
 */
function egressPair() {
	if (MODE === 'cloudflare') {
		return {
			allow: process.env.KITESURF_EGRESS_ALLOW_URL || 'https://httpbin.org/image/png',
			deny: process.env.KITESURF_EGRESS_DENY_URL || 'https://httpbin.org/image/jpeg',
			denyPattern: '/image/jpeg$',
		};
	}

	return {
		allow: `${FIXTURE_BASE}/allow.png`,
		deny: `${FIXTURE_BASE}/deny.png`,
		denyPattern: '/deny\\.png$',
	};
}

/** Endpoint without userinfo or query. */
function safeEndpoint(value) {
	try {
		const url = new URL(value);
		return `${url.protocol}//${url.host}${url.pathname}`;
	} catch {
		return 'invalid';
	}
}

/** Error message. */
function message(error) {
	return error instanceof Error ? error.message : String(error);
}

/** Attach the soft-skip marker. */
function softError(text) {
	return Object.assign(new Error(text), { soft: true });
}

/** Escape a Markdown table cell. */
function escapeCell(value) {
	return String(value === undefined ? '' : value)
		.replace(/\|/g, '\\|')
		.replace(/\r?\n/g, ' ');
}

/** Sleep. */
function sleep(ms) {
	return new Promise((resolve) => setTimeout(resolve, ms));
}

/** Print and exit. */
function fail(text) {
	console.error(text);
	process.exit(2);
}
