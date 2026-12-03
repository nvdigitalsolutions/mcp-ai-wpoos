// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Browser route — screenshots and PDF generation (Proposal 178).
 *
 * Canonical endpoints:
 *   POST /api/browser/screenshot — capture a webpage (bytes inline + path)
 *   POST /api/browser/pdf        — render a webpage to PDF
 *   POST /api/browser            — legacy action dispatcher used by the Pro
 *                                  tools (`web_browser`,
 *                                  `capture_webpage_screenshot`)
 *   GET  /api/browser/health     — backend + breaker state (no secrets)
 *
 * Backends:
 *   - chromium (default): hardened Puppeteer launcher, sandbox kept on,
 *     request interception, downloads denied.
 *   - kitesurf: CDP connection to a pinned Kitesurf engine, engine-level
 *     egress allowlist, engine-native settle, no browser binary on this host.
 *
 * Security posture is unchanged for the default path. The Kitesurf path adds
 * the engine filter as a second layer behind `validatePublicUrl()` and fails
 * closed when the filter cannot be applied.
 */

import { Router } from 'express';
import fs from 'fs';
import path from 'path';
import { hardenPage } from '../utils/browser.js';
import { validatePublicUrl } from '../utils/safe-url.js';
import { siteDirFor, pathGuard } from '../utils/site-paths.js';
import { inlineFile } from '../utils/inline-bytes.js';
import { normalizeLegacyRequest, withRendererMeta } from '../utils/render-contract.js';
import { selectBackend, withRenderBrowser } from '../utils/render-backend.js';
import { settlePage } from '../utils/render-settle.js';
import { printPdf } from '../utils/render-pdf.js';
import { allowHostsFor, applyEgressFilter } from '../utils/render-egress.js';
import { getBreaker } from '../utils/render-breaker.js';

export const browserRouter = Router();

/**
 * Temporary output path inside the site's browser directory.
 *
 * @param {Object} req Request.
 * @param {string} ext Extension.
 * @return {string} Path.
 */
function tempFile(req, ext) {
	return path.join(
		siteDirFor(req.site, 'browser'),
		`browser-${Date.now()}-${Math.random().toString(36).slice(2)}.${ext}`
	);
}

/**
 * POST /screenshot — capture webpage screenshot.
 */
async function screenshotHandler(req, res) {
	const { url, html, outputPath, options = {} } = req.body || {};

	if (!url && !html) {
		return res.status(400).json({ success: false, error: 'Missing url or html' });
	}

	const timeout = positiveNumber(options.timeout, 30000);

	try {
		if (url) {
			validatePublicUrl(url);
		}

		const { result, meta } = await withRenderBrowser(async (browser, rendererMeta) => {
			const renderMeta = { ...rendererMeta };
			const timings = {};
			const started = Date.now();
			const page = await browser.newPage();

			try {
				await preparePage(page, renderMeta, url);

				if (options.width || options.height) {
					await page.setViewport({
						width: positiveNumber(options.width, 1280),
						height: positiveNumber(options.height, 800),
					});
				}

				const waitUntil = waitUntilFor(renderMeta);
				const navigateStarted = Date.now();
				if (url) {
					await page.goto(url, { waitUntil, timeout });
				} else {
					await page.setContent(html, { waitUntil });
				}
				timings.navigate_ms = Date.now() - navigateStarted;

				renderMeta.settle = await settlePage(page, renderMeta.renderer, {
					timeoutMs: timeout,
				});

				const type = options.format === 'jpeg' ? 'jpeg' : 'png';
				const screenshotOptions = {
					type,
					fullPage: options.fullPage !== false,
					...(qualityOrUndefined(options.quality)
						? { quality: qualityOrUndefined(options.quality) }
						: {}),
					...(options.clip ? { clip: options.clip } : {}),
				};

				const outPath = pathGuard(req.site, outputPath) || tempFile(req, type);
				const captureStarted = Date.now();
				await page.screenshot({ path: outPath, ...screenshotOptions });
				timings.capture_ms = Date.now() - captureStarted;
				timings.total_ms = Date.now() - started;
				renderMeta.timings = timings;

				const inline = inlineFile(
					outPath,
					type === 'jpeg' ? 'image/jpeg' : `image/${type}`
				);

				return {
					result: {
						success: true,
						output_path: outPath,
						size: inline.size,
						format: type,
						b64: inline.b64,
						mime: inline.mime,
					},
					meta: renderMeta,
				};
			} finally {
				await page.close().catch(() => {});
			}
		});

		res.json(withRendererMeta(result, meta));
	} catch (error) {
		res.status(statusCode(error)).json({
			success: false,
			error: error instanceof Error ? error.message : String(error),
		});
	}
}

/**
 * POST /pdf — render webpage to PDF.
 */
async function pdfHandler(req, res) {
	const { url, html, outputPath, options = {} } = req.body || {};

	if (!url && !html) {
		return res.status(400).json({ success: false, error: 'Missing url or html' });
	}

	const timeout = positiveNumber(options.timeout, 30000);

	try {
		if (url) {
			validatePublicUrl(url);
		}

		const { result, meta } = await withRenderBrowser(async (browser, rendererMeta) => {
			const renderMeta = { ...rendererMeta };
			const page = await browser.newPage();

			try {
				await preparePage(page, renderMeta, url);

				const waitUntil = waitUntilFor(renderMeta);
				if (url) {
					await page.goto(url, { waitUntil, timeout });
				} else {
					await page.setContent(html, { waitUntil });
				}

				renderMeta.settle = await settlePage(page, renderMeta.renderer, {
					timeoutMs: timeout,
				});

				const pdfOptions = {
					format: options.format || 'A4',
					printBackground: options.printBackground !== false,
					landscape: options.landscape === true,
					margin: options.margin || {
						top: '20mm',
						bottom: '20mm',
						left: '15mm',
						right: '15mm',
					},
				};

				// Preserve arbitrary PDF options (preferCSSPageSize, scale, width,
				// height, …) without leaking the request timeout into the renderer.
				for (const [key, value] of Object.entries(options)) {
					if (key !== 'timeout' && value !== undefined) {
						pdfOptions[key] = value;
					}
				}

				const outPath = pathGuard(req.site, outputPath) || tempFile(req, 'pdf');
				await printPdf(page, renderMeta.renderer, pdfOptions, { outPath });

				const stats = fs.statSync(outPath);
				return {
					result: { success: true, output_path: outPath, size: stats.size },
					meta: renderMeta,
				};
			} finally {
				await page.close().catch(() => {});
			}
		});

		res.json(withRendererMeta(result, meta));
	} catch (error) {
		res.status(statusCode(error)).json({
			success: false,
			error: error instanceof Error ? error.message : String(error),
		});
	}
}

/**
 * Prepare a page for the selected backend.
 *
 * Chromium keeps the existing sandbox + request interception. Kitesurf gets
 * the engine egress allowlist first; request interception is opt-in behind
 * `KITESURF_HARDEN_PAGE=1` until the probe (C14) proves it is safe.
 *
 * @param {Object} page Page.
 * @param {Object} meta Renderer metadata (mutated).
 * @param {string|undefined} url Target URL.
 * @return {Promise<void>} Promise.
 */
async function preparePage(page, meta, url) {
	if (meta.renderer === 'kitesurf') {
		await applyEgressFilter(page, { allowHosts: allowHostsFor(url) });
		meta.harden = 'engine-filter-only';

		if (process.env.KITESURF_HARDEN_PAGE === '1') {
			try {
				await hardenPage(page);
				meta.harden = 'engine-filter+interception';
			} catch {
				meta.harden = 'engine-filter-only';
			}
		}

		return;
	}

	await hardenPage(page);
	meta.harden = 'sandbox+interception';
}

/**
 * Wait strategy per backend. Chromium keeps `networkidle0`; Kitesurf uses the
 * engine-native settle adapter instead.
 *
 * @param {Object} meta Renderer metadata.
 * @return {string} Puppeteer waitUntil value.
 */
function waitUntilFor(meta) {
	return meta.renderer === 'kitesurf' ? 'domcontentloaded' : 'networkidle0';
}

/**
 * First positive finite number, or the fallback.
 *
 * @param {*} value Candidate.
 * @param {number} fallback Fallback.
 * @return {number} Number.
 */
function positiveNumber(value, fallback) {
	const number = Number(value);
	return Number.isFinite(number) && number > 0 ? number : fallback;
}

/**
 * JPEG quality between 1 and 100.
 *
 * @param {*} value Candidate.
 * @return {number|undefined} Quality.
 */
function qualityOrUndefined(value) {
	const number = Number(value);
	if (!Number.isFinite(number) || number < 1 || number > 100) {
		return undefined;
	}
	return Math.round(number);
}

/**
 * HTTP status for an error.
 *
 * @param {*} error Error.
 * @return {number} Status.
 */
function statusCode(error) {
	const status = error && error.status;
	return Number.isInteger(status) && status >= 400 && status < 600 ? status : 500;
}

// Canonical routes.
browserRouter.post('/screenshot', screenshotHandler);
browserRouter.post('/pdf', pdfHandler);

// Legacy action dispatcher for the Pro tools. Additive: the canonical routes
// above are untouched and remain the preferred contract.
browserRouter.post('/', (req, res) => {
	const normalized = normalizeLegacyRequest(req.body || {});
	if (!normalized.ok) {
		return res.status(normalized.status).json({ success: false, error: normalized.error });
	}
	req.body = normalized.body;
	return normalized.action === 'pdf' ? pdfHandler(req, res) : screenshotHandler(req, res);
});

// Operational visibility without exposing the endpoint, tokens, or targets.
browserRouter.get('/health', (req, res) => {
	res.json({
		success: true,
		backend: selectBackend(),
		endpoint_configured: Boolean(process.env.KITESURF_CDP_ENDPOINT),
		breaker: getBreaker().status(),
		actions: ['screenshot', 'pdf'],
		harden_page: process.env.KITESURF_HARDEN_PAGE === '1',
	});
});
