// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Render contract normalization (Proposal 178, Phase 1).
 *
 * The Pro tools (`web_browser`, `capture_webpage_screenshot`) post an
 * action-style payload to `/api/browser`; the media worker's canonical routes
 * accept a flatter `{ url|html, outputPath, options }` shape. This module is
 * the single translation point, so the routes never learn the PHP payload
 * dialect and the PHP tools never need to change.
 *
 * Pure functions only: no network, no Express, no browser. Unit-tested with
 * fixtures lifted from the two PHP call sites.
 */

const CANONICAL_ACTIONS = new Set(['screenshot', 'pdf']);
const LEGACY_ONLY_ACTIONS = new Set(['navigate', 'extract', 'click', 'type', 'submit']);

/**
 * Normalize a legacy action-style request into the canonical body.
 *
 * @param {Object} body Raw request body.
 * @return {{ok: true, action: string, body: Object}|{ok: false, status: number, error: string}}
 */
export function normalizeLegacyRequest(body = {}) {
	const source = body && typeof body === 'object' ? body : {};
	const action = String(source.action || 'screenshot').toLowerCase();

	if (!CANONICAL_ACTIONS.has(action)) {
		if (LEGACY_ONLY_ACTIONS.has(action)) {
			return { ok: false, status: 501, error: `action not implemented: ${action}` };
		}
		return { ok: false, status: 400, error: `unsupported action: ${action}` };
	}

	const url = typeof source.url === 'string' && source.url ? source.url : undefined;
	const html = typeof source.html === 'string' && source.html ? source.html : undefined;

	if (!url && !html) {
		return { ok: false, status: 400, error: 'Missing url or html' };
	}

	const options = action === 'pdf'
		? normalizePdfOptions(source)
		: normalizeScreenshotOptions(source);

	if (options.ok === false) {
		return { ok: false, status: 400, error: options.error };
	}

	return {
		ok: true,
		action,
		body: {
			url,
			html,
			outputPath: source.output_path || source.outputPath || undefined,
			options: options.value,
		},
	};
}

/**
 * Merge renderer metadata into a handler result without removing any key.
 *
 * @param {Object} result Handler result.
 * @param {Object} meta   Renderer metadata.
 * @return {Object} Result plus metadata.
 */
export function withRendererMeta(result, meta = {}) {
	return {
		...result,
		renderer: meta.renderer || 'chromium',
		renderer_version: meta.rendererVersion || process.env.RENDERER_VERSION || 'unknown',
		settle: meta.settle || null,
		timings: meta.timings || null,
		...(meta.harden ? { harden: meta.harden } : {}),
		...(meta.fallbackFrom ? { fallback_from: meta.fallbackFrom } : {}),
	};
}

/**
 * Build the canonical screenshot options.
 *
 * @param {Object} source Legacy body.
 * @return {{ok: true, value: Object}|{ok: false, error: string}}
 */
function normalizeScreenshotOptions(source) {
	const legacy = source.screenshot_options && typeof source.screenshot_options === 'object'
		? source.screenshot_options
		: {};
	const viewport = source.viewport && typeof source.viewport === 'object'
		? source.viewport
		: {};
	const format = String(legacy.type || legacy.format || 'png').toLowerCase();

	if (format !== 'png' && format !== 'jpeg') {
		return { ok: false, error: `unsupported format: ${format}` };
	}

	return {
		ok: true,
		value: {
			width: positiveNumber(viewport.width, legacy.width, 1280),
			height: positiveNumber(viewport.height, legacy.height, 800),
			fullPage: boolOr(legacy.full_page, legacy.fullPage, true),
			format,
			...(optionalQuality(legacy.quality) ? { quality: optionalQuality(legacy.quality) } : {}),
			timeout: positiveNumber(source.timeout, 30000),
		},
	};
}

/**
 * Build the canonical PDF options.
 *
 * @param {Object} source Legacy body.
 * @return {{ok: true, value: Object}}
 */
function normalizePdfOptions(source) {
	const legacy = source.pdf_options && typeof source.pdf_options === 'object'
		? source.pdf_options
		: {};

	return {
		ok: true,
		value: {
			format: String(legacy.format || 'A4'),
			printBackground: boolOr(legacy.print_background, legacy.printBackground, true),
			landscape: boolOr(legacy.landscape, false),
			margin: legacy.margin || { top: '20mm', bottom: '20mm', left: '15mm', right: '15mm' },
			timeout: positiveNumber(source.timeout, 30000),
		},
	};
}

/**
 * First positive finite number in the list, or the fallback.
 *
 * @param {...*} values Candidate values.
 * @return {number} Positive number.
 */
function positiveNumber(...values) {
	const fallback = values.pop();
	for (const value of values) {
		const number = Number(value);
		if (Number.isFinite(number) && number > 0) {
			return number;
		}
	}
	return fallback;
}

/**
 * First boolean-like value in the list, or the fallback.
 *
 * @param {...*} values Candidate values.
 * @return {boolean} Boolean.
 */
function boolOr(...values) {
	const fallback = values.pop();
	for (const value of values) {
		if (typeof value === 'boolean') {
			return value;
		}
		if (value === 'true' || value === 1 || value === '1') {
			return true;
		}
		if (value === 'false' || value === 0 || value === '0') {
			return false;
		}
	}
	return fallback;
}

/**
 * Normalize an optional JPEG quality.
 *
 * @param {*} value Candidate value.
 * @return {number|undefined} Quality between 1 and 100.
 */
function optionalQuality(value) {
	const number = Number(value);
	return Number.isFinite(number) && number >= 1 && number <= 100 ? number : undefined;
}
