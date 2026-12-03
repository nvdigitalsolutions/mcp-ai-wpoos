// SPDX-License-Identifier: MIT
/**
 * @fileoverview One CDP client for the storefront's render paths.
 *
 * The bundled production artifact ships no browser. It now ships a *client*
 * (`playwright-core`, no browser install) and connects over CDP to a pinned
 * renderer: the Kitesurf Docker image for trusted/own-site captures, or the
 * Access-protected Kitesurf Worker for public targets. Unset
 * NVOOS_RENDER_CDP_ENDPOINT keeps the local `chromium.launch()` behaviour
 * (which requires a browser installed in dev/CI).
 *
 * `playwright` is tried first so the unbundled dev loop keeps its existing
 * dependency; `playwright-core` is the production client.
 */

import { createRequire } from 'node:module';
import type { Browser } from 'playwright-core';

/** The configured CDP endpoint, or undefined when remote rendering is off. */
export function renderEndpoint(): string | undefined {
	const value = process.env.NVOOS_RENDER_CDP_ENDPOINT?.trim();
	return value || undefined;
}

/** Cloudflare Access service-token headers, when both values are configured. */
export function accessHeaders(): Record<string, string> | undefined {
	const id = process.env.NVOOS_RENDER_CDP_CLIENT_ID;
	const secret = process.env.NVOOS_RENDER_CDP_CLIENT_SECRET;
	return id && secret
		? { 'CF-Access-Client-Id': id, 'CF-Access-Client-Secret': secret }
		: undefined;
}

/**
 * Run a function with a browser: a CDP connection when the endpoint is set,
 * otherwise a local Chromium launch.
 *
 * @param run Callback receiving the browser.
 * @return Callback result.
 */
export async function withBrowser<T>(run: (browser: Browser) => Promise<T>): Promise<T> {
	const require = createRequire(import.meta.url);
	const chromium = loadChromium(require);
	const endpoint = renderEndpoint();
	const headers = accessHeaders();

	const browser = endpoint
		? await chromium.connectOverCDP(endpoint, {
			...(headers ? { headers } : {}),
			timeout: connectTimeoutMs(),
		})
		: await chromium.launch();

	try {
		return await run(browser);
	} finally {
		// Playwright's close() disconnects a CDP-attached browser; the remote
		// engine keeps running.
		await browser.close();
	}
}

/** Connect budget in milliseconds. */
function connectTimeoutMs(): number {
	const value = Number(process.env.NVOOS_RENDER_CDP_TIMEOUT_MS || 15000);
	return Number.isFinite(value) && value > 0 ? value : 15000;
}

/** Load the Playwright client from the first package that resolves. */
function loadChromium(require: NodeRequire) {
	for (const id of ['playwright', 'playwright-core']) {
		try {
			const mod = require(id) as typeof import('playwright-core');
			if (mod && mod.chromium) {
				return mod.chromium;
			}
		} catch {
			// Try the next client.
		}
	}
	throw new Error('no Playwright client available (install playwright-core)');
}
