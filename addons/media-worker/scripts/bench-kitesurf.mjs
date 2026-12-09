#!/usr/bin/env node
// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Kitesurf benchmark (Proposal 178, Phase 0).
 *
 * Records warm render latency, output size, engine version/memory and the
 * concurrency curve. Run it against the Docker tier with a trusted target
 * only; against the Cloudflare tier, use the public storefront fixture.
 *
 * Usage:
 *   KITESURF_BENCH_URL=https://example.com/ node scripts/bench-kitesurf.mjs
 */

import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';
import { printPdf } from '../src/utils/render-pdf.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const FIXTURES_DIR = path.join(__dirname, 'fixtures', 'kitesurf');
const SERVE_FIXTURES = process.env.KITESURF_BENCH_SERVE_FIXTURES === '1';
const FIXTURE_PORT = Number(process.env.KITESURF_BENCH_PORT || 4174);
const ENDPOINT = process.env.KITESURF_CDP_ENDPOINT || 'ws://127.0.0.1:8787/devtools/browser';
const URL_TO_RENDER = process.env.KITESURF_BENCH_URL
	|| (SERVE_FIXTURES
		? `http://host.docker.internal:${FIXTURE_PORT}/styled.html`
		: 'https://example.com/');
const RUNS = Math.max(1, Number(process.env.KITESURF_BENCH_RUNS || 20));
const MEMORY_RUNS = Math.max(0, Number(process.env.KITESURF_BENCH_MEMORY_RUNS || 100));
const CONCURRENCY = String(process.env.KITESURF_BENCH_CONCURRENCY || '1,2,4,8')
	.split(',')
	.map((value) => Number(value.trim()))
	.filter((value) => Number.isFinite(value) && value > 0);

const headers = process.env.KITESURF_CDP_CLIENT_ID && process.env.KITESURF_CDP_CLIENT_SECRET
	? {
			'CF-Access-Client-Id': process.env.KITESURF_CDP_CLIENT_ID,
			'CF-Access-Client-Secret': process.env.KITESURF_CDP_CLIENT_SECRET,
		}
	: undefined;

const fixtureServer = SERVE_FIXTURES ? await startFixtureServer() : null;
const connectStarted = Date.now();
const browser = await puppeteer.connect({
	browserWSEndpoint: ENDPOINT,
	...(headers ? { headers } : {}),
	timeout: Number(process.env.KITESURF_CONNECT_TIMEOUT_MS || 15000),
});
const connectMs = Date.now() - connectStarted;

try {
	const info = await engineInfo();
	const memoryBefore = await memoryInfo();
	const cold = await renderOnce();
	const warm = [];

	for (let index = 0; index < RUNS; index += 1) {
		warm.push(await renderOnce());
	}

	const pdf = await pdfOnce();

	for (let index = 0; index < MEMORY_RUNS; index += 1) {
		await renderOnce();
	}

	const memoryAfter = await memoryInfo();

	const curve = [];
	for (const concurrency of CONCURRENCY) {
		const started = Date.now();
		const outcomes = await Promise.all(
			Array.from({ length: concurrency }, () => renderOnce().catch((error) => ({
				ok: false,
				error: error instanceof Error ? error.message : String(error),
			})))
		);
		curve.push({
			concurrency,
			wall_ms: Date.now() - started,
			ok: outcomes.filter((outcome) => outcome.ok !== false).length,
			errors: outcomes.filter((outcome) => outcome.ok === false).map((outcome) => outcome.error),
			p95_ms: percentile(outcomes.filter((outcome) => outcome.ok !== false).map((outcome) => outcome.ms), 95),
		});
	}

	console.log(JSON.stringify({
		date: new Date().toISOString(),
		endpoint: safeEndpoint(ENDPOINT),
		url: URL_TO_RENDER,
		engine: info,
		connect_ms: connectMs,
		cold,
		warm: {
			runs: warm.length,
			p50_ms: percentile(warm.map((run) => run.ms), 50),
			p95_ms: percentile(warm.map((run) => run.ms), 95),
			max_ms: Math.max(...warm.map((run) => run.ms)),
			bytes: Math.round(average(warm.map((run) => run.bytes))),
		},
		pdf,
		memory: {
			runs: MEMORY_RUNS,
			before: memoryBefore,
			after: memoryAfter,
			delta_bytes:
				memoryBefore.accountedBytes !== undefined && memoryAfter.accountedBytes !== undefined
					? memoryAfter.accountedBytes - memoryBefore.accountedBytes
					: null,
		},
		concurrency: curve,
	}, null, 2));
} finally {
	await browser.close().catch(() => {});
	if (fixtureServer) {
		await new Promise((resolve) => fixtureServer.close(resolve));
	}
}

/**
 * One full-page render.
 *
 * @return {Promise<{ok: true, ms: number, bytes: number}>} Result.
 */
async function renderOnce() {
	const page = await browser.newPage();
	try {
		await page.setViewport({ width: 1280, height: 800 });
		const started = Date.now();
		await page.goto(URL_TO_RENDER, { waitUntil: 'domcontentloaded', timeout: 30000 });
		const shot = await page.screenshot({ fullPage: true, type: 'png' });
		return { ok: true, ms: Date.now() - started, bytes: shot.length };
	} finally {
		await page.close().catch(() => {});
	}
}

/**
 * Engine version and memory snapshot.
 *
 * @return {Promise<Object>} Info.
 */
async function engineInfo() {
	const page = await browser.newPage();
	try {
		const client = await page.createCDPSession();
		const session = await client.send('Kitesurf.getSessionInfo', {});
		const memory = await client.send('Kitesurf.getMemoryStats', {});
		return {
			buildVersion: session && session.buildVersion,
			environment: session && session.environment,
			colo: session && session.colo,
			engineBytes: memory && memory.engine && memory.engine.accountedBytes,
		};
	} catch (error) {
		return { error: error instanceof Error ? error.message : String(error) };
	} finally {
		await page.close().catch(() => {});
	}
}

/**
 * One PDF render.
 *
 * @return {Promise<Object>} Result.
 */
async function pdfOnce() {
	const page = await browser.newPage();
	try {
		await page.goto(URL_TO_RENDER, { waitUntil: 'domcontentloaded', timeout: 30000 });
		const started = Date.now();
		const bytes = await printPdf(page, 'kitesurf', { format: 'A4' });
		return { ms: Date.now() - started, bytes: bytes.length };
	} catch (error) {
		return { error: error instanceof Error ? error.message : String(error) };
	} finally {
		await page.close().catch(() => {});
	}
}

/**
 * Engine memory snapshot.
 *
 * @return {Promise<Object>} Memory.
 */
async function memoryInfo() {
	const page = await browser.newPage();
	try {
		const client = await page.createCDPSession();
		const memory = await client.send('Kitesurf.getMemoryStats', {});
		return {
			accountedBytes: memory && memory.engine && memory.engine.accountedBytes,
		};
	} catch (error) {
		return { error: error instanceof Error ? error.message : String(error) };
	} finally {
		await page.close().catch(() => {});
	}
}

/**
 * Serve the shared fixtures for a hermetic benchmark.
 *
 * Binds 0.0.0.0 so the engine container can reach `host.docker.internal`.
 *
 * @return {Promise<Object>} Server.
 */
function startFixtureServer() {
	const types = {
		'.html': 'text/html; charset=utf-8',
		'.js': 'application/javascript; charset=utf-8',
		'.css': 'text/css; charset=utf-8',
		'.png': 'image/png',
	};

	const server = http.createServer(async (request, response) => {
		const pathname = decodeURIComponent((request.url || '/').split('?')[0]);
		const relative = pathname.replace(/^\/+/, '') || 'basic.html';
		const file = path.resolve(FIXTURES_DIR, relative);

		if (file !== FIXTURES_DIR && !file.startsWith(`${FIXTURES_DIR}${path.sep}`)) {
			response.writeHead(403);
			return response.end('forbidden');
		}

		try {
			const data = await fs.readFile(file);
			response.writeHead(200, {
				'content-type': types[path.extname(file)] || 'application/octet-stream',
				'cache-control': 'no-store',
			});
			return response.end(data);
		} catch {
			response.writeHead(404);
			return response.end('not found');
		}
	});

	return new Promise((resolve) => {
		server.listen(FIXTURE_PORT, '0.0.0.0', () => resolve(server));
	});
}

/** Percentile (nearest-rank). */
function percentile(values, p) {
	if (!values.length) {
		return null;
	}
	const sorted = [...values].sort((a, b) => a - b);
	const index = Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1);
	return sorted[index];
}

/** Average. */
function average(values) {
	return values.length ? values.reduce((sum, value) => sum + value, 0) / values.length : 0;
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
