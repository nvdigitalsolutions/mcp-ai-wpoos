// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Render backend selection and lifecycle (Proposal 178, Phase 2).
 *
 * `RENDER_BACKEND` selects the engine:
 *   - `chromium` (default): the existing hardened Puppeteer launcher.
 *   - `kitesurf`: connect over CDP to a pinned Kitesurf engine.
 *   - `auto`: Kitesurf unless the breaker is open.
 *
 * The default is deliberately Chromium. Clearing `RENDER_BACKEND` is the
 * kill switch and restores the pre-178 behaviour exactly.
 */

import { getBreaker } from './render-breaker.js';

/**
 * Select the backend.
 *
 * @param {Object} [env] Environment (injectable for tests).
 * @return {string} `chromium` or `kitesurf`.
 */
export function selectBackend(env = process.env) {
	const configured = String((env && env.RENDER_BACKEND) || 'chromium').toLowerCase();

	if (configured === 'auto') {
		return getBreaker(env).isOpen() ? 'chromium' : 'kitesurf';
	}

	return configured === 'kitesurf' ? 'kitesurf' : 'chromium';
}

/**
 * Build Cloudflare Access headers from the environment.
 *
 * @param {Object} [env] Environment (injectable for tests).
 * @return {Object|undefined} Headers, or undefined when not configured.
 */
export function accessHeaders(env = process.env) {
	const id = env && env.KITESURF_CDP_CLIENT_ID;
	const secret = env && env.KITESURF_CDP_CLIENT_SECRET;
	return id && secret
		? { 'CF-Access-Client-Id': id, 'CF-Access-Client-Secret': secret }
		: undefined;
}

/**
 * Run a function with a render browser.
 *
 * The callback receives `(browser, meta)`. Meta always contains
 * `renderer`; Kitesurf adds `rendererVersion` and `environment`.
 *
 * The browser is always closed. A connection failure may fall back to
 * Chromium when `RENDER_FALLBACK=chromium`; a page-level failure never
 * falls back, because that would hide a real rendering error.
 *
 * @param {(browser: Object, meta: Object) => Promise<*>} run Callback.
 * @param {Object} [env] Environment (injectable for tests).
 * @return {Promise<*>} Callback result.
 */
export async function withRenderBrowser(run, env = process.env) {
	const backend = selectBackend(env);

	if (backend !== 'kitesurf') {
		return runWithChromium(run, {});
	}

	const breaker = getBreaker(env);
	let browser;

	try {
		browser = await connectKitesurf(env);
		breaker.success();
	} catch (error) {
		breaker.fail();

		if (String(env.RENDER_FALLBACK || 'none').toLowerCase() === 'chromium') {
			return runWithChromium(run, {
				fallbackFrom: 'kitesurf',
				fallbackReason: error instanceof Error ? error.message : String(error),
			});
		}

		throw error;
	}

	try {
		const meta = await describeKitesurf(browser);
		return await run(browser, meta);
	} finally {
		await browser.close().catch(() => {});
	}
}

/**
 * Launch the hardened Chromium path.
 *
 * @param {Function} run   Callback.
 * @param {Object}   extra Extra metadata.
 * @return {Promise<*>} Callback result.
 */
async function runWithChromium(run, extra) {
	const { launchHardenedBrowser } = await import('./browser.js');
	const browser = await launchHardenedBrowser();

	try {
		return await run(browser, { renderer: 'chromium', ...extra });
	} finally {
		await browser.close().catch(() => {});
	}
}

/**
 * Connect to Kitesurf over CDP.
 *
 * Puppeteer is imported lazily so unit tests do not load it.
 *
 * @param {Object} env Environment.
 * @return {Promise<Object>} Browser.
 */
async function connectKitesurf(env) {
	const endpoint = env && env.KITESURF_CDP_ENDPOINT;
	if (!endpoint) {
		throw new Error('KITESURF_CDP_ENDPOINT is required when RENDER_BACKEND=kitesurf');
	}

	const { default: puppeteer } = await import('puppeteer');
	const headers = accessHeaders(env);
	const timeout = Number(env.KITESURF_CONNECT_TIMEOUT_MS || 15000);

	return puppeteer.connect({
		browserWSEndpoint: endpoint,
		...(headers ? { headers } : {}),
		...(Number.isFinite(timeout) && timeout > 0 ? { timeout } : {}),
	});
}

/**
 * Read the engine version without failing the render.
 *
 * @param {Object} browser Browser.
 * @return {Promise<Object>} Metadata.
 */
async function describeKitesurf(browser) {
	let page;

	try {
		page = await browser.newPage();
		const client = await page.createCDPSession();
		const info = await client.send('Kitesurf.getSessionInfo', {});
		return {
			renderer: 'kitesurf',
			rendererVersion: (info && info.buildVersion) || 'unknown',
			environment: (info && info.environment) || 'unknown',
		};
	} catch {
		return { renderer: 'kitesurf', rendererVersion: 'unknown', environment: 'unknown' };
	} finally {
		if (page) {
			await page.close().catch(() => {});
		}
	}
}
