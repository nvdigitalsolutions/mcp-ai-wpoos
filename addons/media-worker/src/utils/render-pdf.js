// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview PDF bridge (Proposal 178, Phase 3).
 *
 * Chromium and Kitesurf agree on `Page.printToPDF` semantics but not on the
 * response envelope: Puppeteer always asks for `ReturnAsStream` and reads a
 * stream handle, while Kitesurf ignores `transferMode` and returns a base64
 * `data` field (see `packages/engine/src/cdp/page.ts` at the pinned release).
 * Calling `page.pdf()` against Kitesurf therefore throws
 * "`stream` is missing from `Page.printToPDF`".
 *
 * This module owns the difference:
 *   - Chromium: delegate to `page.pdf()` so Puppeteer behaviour is unchanged.
 *   - Kitesurf: send `Page.printToPDF` directly, translate Puppeteer-style
 *     options (format/margin/width/height) into the engine's inch-based
 *     parameters, and decode `data` (or a stream handle, should the engine
 *     start returning one).
 *
 * Every result is checked for the `%PDF` signature before it is written.
 */

import fs from 'node:fs';
import { createCdpSession } from './cdp-session.js';

/** Paper sizes in inches, matching Puppeteer's `paperFormats`. */
const PAPER_INCHES = {
	letter: { width: 8.5, height: 11 },
	legal: { width: 8.5, height: 14 },
	tabloid: { width: 11, height: 17 },
	ledger: { width: 17, height: 11 },
	a0: { width: 33.1102, height: 46.811 },
	a1: { width: 23.3858, height: 33.1102 },
	a2: { width: 16.5354, height: 23.3858 },
	a3: { width: 11.6929, height: 16.5354 },
	a4: { width: 8.2677, height: 11.6929 },
	a5: { width: 5.8268, height: 8.2677 },
	a6: { width: 4.1339, height: 5.8268 },
};

/** Screen pixels per inch, as Puppeteer uses for numeric PDF lengths. */
const PX_PER_INCH = 96;

/** Hard ceiling for a single PDF read, to bound memory on a bad engine. */
const MAX_PDF_BYTES = 64 * 1024 * 1024;

/**
 * Print a page to PDF.
 *
 * @param {Object} page     Puppeteer page.
 * @param {string} backend  Selected backend (`chromium` or `kitesurf`).
 * @param {Object} [options] Puppeteer-style PDF options.
 * @param {Object} [write]   Write target.
 * @param {string} [write.outPath] File path to write.
 * @return {Promise<Buffer>} PDF bytes.
 */
export async function printPdf(page, backend, options = {}, { outPath } = {}) {
	const bytes = backend === 'kitesurf'
		? await printWithKitesurf(page, options)
		: await printWithChromium(page, options);

	assertPdf(bytes);

	if (outPath) {
		fs.mkdirSync(pathDirname(outPath), { recursive: true });
		fs.writeFileSync(outPath, bytes);
	}

	return bytes;
}

/**
 * Chromium path: keep Puppeteer's implementation exactly as before.
 *
 * @param {Object} page      Page.
 * @param {Object} options   PDF options.
 * @return {Promise<Buffer>} Bytes.
 */
async function printWithChromium(page, options) {
	const result = await page.pdf(options);
	return Buffer.isBuffer(result) ? result : Buffer.from(result);
}

/**
 * Kitesurf path: raw protocol call plus response decoding.
 *
 * @param {Object} page    Page.
 * @param {Object} options PDF options.
 * @return {Promise<Buffer>} Bytes.
 */
async function printWithKitesurf(page, options) {
	const client = await createCdpSession(page);
	const result = await client.send('Page.printToPDF', toPrintToPdfParams(options));

	return decodePdfResult(client, result);
}

/**
 * Translate Puppeteer-style options into `Page.printToPDF` parameters.
 *
 * Kitesurf reads `paperWidth`/`paperHeight` and `margin*` in inches, plus
 * `printBackground`, `landscape`, `preferCSSPageSize` and `omitBackground`.
 * Only those parameters are sent: Puppeteer-only options (`scale`,
 * `pageRanges`, header/footer templates) have no effect at the pinned release
 * and are dropped rather than implied.
 *
 * @param {Object} [options] Puppeteer-style options.
 * @return {Object} CDP parameters.
 */
export function toPrintToPdfParams(options = {}) {
	const params = {};

	for (const key of [
		'printBackground',
		'landscape',
		'preferCSSPageSize',
		'omitBackground',
	]) {
		if (options[key] !== undefined) {
			params[key] = options[key];
		}
	}

	const format = normalizeFormat(options.format);
	if (format) {
		params.paperWidth = format.width;
		params.paperHeight = format.height;
	} else {
		const width = toInches(options.width);
		const height = toInches(options.height);
		if (width !== undefined) {
			params.paperWidth = width;
		}
		if (height !== undefined) {
			params.paperHeight = height;
		}
	}

	const margin = options.margin || {};
	for (const [source, target] of [
		['top', 'marginTop'],
		['right', 'marginRight'],
		['bottom', 'marginBottom'],
		['left', 'marginLeft'],
	]) {
		const value = toInches(margin[source]);
		if (value !== undefined) {
			params[target] = value;
		}
	}

	return params;
}

/**
 * Decode the engine response.
 *
 * @param {Object} client CDP session.
 * @param {Object} result `Page.printToPDF` result.
 * @return {Promise<Buffer>} PDF bytes.
 */
async function decodePdfResult(client, result) {
	if (result && result.error) {
		throw new Error(`Kitesurf printToPDF failed: ${result.error}`);
	}

	if (result && typeof result.data === 'string' && result.data.length > 0) {
		return Buffer.from(result.data, 'base64');
	}

	if (result && result.stream) {
		return readPdfStream(client, result.stream);
	}

	throw new Error('Kitesurf printToPDF returned no data');
}

/**
 * Read a stream handle if an engine returns one.
 *
 * @param {Object} client CDP session.
 * @param {string} handle Stream handle.
 * @return {Promise<Buffer>} Bytes.
 */
async function readPdfStream(client, handle) {
	const chunks = [];
	let size = 0;

	for (;;) {
		const { data, base64Encoded, eof } = await client.send('IO.read', { handle });
		const chunk = Buffer.from(data || '', base64Encoded ? 'base64' : 'utf8');
		size += chunk.length;

		if (size > MAX_PDF_BYTES) {
			await client.send('IO.close', { handle }).catch(() => {});
			throw new Error('Kitesurf printToPDF exceeded the 64 MiB read ceiling');
		}

		if (chunk.length > 0) {
			chunks.push(chunk);
		}

		if (eof) {
			await client.send('IO.close', { handle }).catch(() => {});
			return Buffer.concat(chunks);
		}
	}
}

/**
 * Resolve a paper format name.
 *
 * @param {string} [name] Format name.
 * @return {{width: number, height: number}|null} Size or null.
 */
function normalizeFormat(name) {
	if (!name) {
		return null;
	}
	return PAPER_INCHES[String(name).toLowerCase()] || null;
}

/**
 * Convert a Puppeteer length to inches.
 *
 * Numbers are pixels (Puppeteer's convention); strings may carry `mm`, `cm`,
 * `in` or `px`, and a bare number is treated as pixels.
 *
 * @param {number|string} [value] Length.
 * @return {number|undefined} Inches.
 */
function toInches(value) {
	if (value === undefined || value === null || value === '') {
		return undefined;
	}

	if (typeof value === 'number') {
		return Number.isFinite(value) ? value / PX_PER_INCH : undefined;
	}

	const text = String(value).trim();
	const match = text.match(/^(-?\d+(?:\.\d+)?)\s*(px|in|cm|mm)?$/i);
	if (!match) {
		return undefined;
	}

	const amount = Number(match[1]);
	const unit = (match[2] || 'px').toLowerCase();

	if (!Number.isFinite(amount)) {
		return undefined;
	}

	switch (unit) {
		case 'in':
			return amount;
		case 'cm':
			return amount / 2.54;
		case 'mm':
			return amount / 25.4;
		default:
			return amount / PX_PER_INCH;
	}
}

/**
 * Enforce the PDF signature.
 *
 * @param {Buffer} bytes Bytes.
 */
function assertPdf(bytes) {
	if (!Buffer.isBuffer(bytes) || bytes.length < 5 || bytes.slice(0, 4).toString() !== '%PDF') {
		throw new Error('renderer returned a non-PDF payload');
	}
}

/**
 * Directory of a path without importing `node:path` for one call.
 *
 * @param {string} value Path.
 * @return {string} Directory.
 */
function pathDirname(value) {
	const normalized = String(value).replace(/\\/g, '/');
	const index = normalized.lastIndexOf('/');
	return index > 0 ? normalized.slice(0, index) : '.';
}
