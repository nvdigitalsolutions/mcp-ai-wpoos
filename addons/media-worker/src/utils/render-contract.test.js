// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins both PHP payload shapes, action routing, and additive
 * renderer metadata.
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeLegacyRequest, withRendererMeta } from './render-contract.js';

test('web_browser screenshot payload normalizes', () => {
	const result = normalizeLegacyRequest({
		url: 'https://example.com/',
		action: 'screenshot',
		wait_for: 'load',
		timeout: 30000,
		screenshot_options: { full_page: true, type: 'png' },
	});

	assert.equal(result.ok, true);
	assert.equal(result.action, 'screenshot');
	assert.equal(result.body.url, 'https://example.com/');
	assert.deepEqual(result.body.options, {
		width: 1280,
		height: 800,
		fullPage: true,
		format: 'png',
		timeout: 30000,
	});
});

test('capture_webpage_screenshot payload normalizes', () => {
	const result = normalizeLegacyRequest({
		url: 'https://example.com/',
		action: 'screenshot',
		screenshot_options: { full_page: true, type: 'jpeg', quality: 80 },
		viewport: { width: 390, height: 844 },
		timeout: 15000,
	});

	assert.equal(result.ok, true);
	assert.deepEqual(result.body.options, {
		width: 390,
		height: 844,
		fullPage: true,
		format: 'jpeg',
		quality: 80,
		timeout: 15000,
	});
});

test('pdf payload normalizes', () => {
	const result = normalizeLegacyRequest({
		url: 'https://example.com/',
		action: 'pdf',
		pdf_options: { format: 'Letter', landscape: true },
		timeout: 20000,
	});

	assert.equal(result.ok, true);
	assert.equal(result.action, 'pdf');
	assert.equal(result.body.options.format, 'Letter');
	assert.equal(result.body.options.landscape, true);
	assert.equal(result.body.options.printBackground, true);
	assert.equal(result.body.options.timeout, 20000);
});

test('missing url and html is a 400', () => {
	const result = normalizeLegacyRequest({ action: 'screenshot' });
	assert.deepEqual(result, { ok: false, status: 400, error: 'Missing url or html' });
});

test('unknown action is a 400', () => {
	const result = normalizeLegacyRequest({ url: 'https://example.com', action: 'teleport' });
	assert.equal(result.ok, false);
	assert.equal(result.status, 400);
});

test('legacy-only actions are a 501, not a silent fallback', () => {
	for (const action of ['navigate', 'extract', 'click', 'type', 'submit']) {
		const result = normalizeLegacyRequest({ url: 'https://example.com', action });
		assert.equal(result.ok, false, action);
		assert.equal(result.status, 501, action);
	}
});

test('unsupported image format is rejected', () => {
	const result = normalizeLegacyRequest({
		url: 'https://example.com',
		action: 'screenshot',
		screenshot_options: { type: 'webp' },
	});
	assert.equal(result.ok, false);
	assert.match(result.error, /unsupported format/);
});

test('output_path and outputPath both map to outputPath', () => {
	const a = normalizeLegacyRequest({ url: 'https://example.com', output_path: '/a.png' });
	const b = normalizeLegacyRequest({ url: 'https://example.com', outputPath: '/b.png' });
	assert.equal(a.body.outputPath, '/a.png');
	assert.equal(b.body.outputPath, '/b.png');
});

test('renderer metadata is additive', () => {
	const result = withRendererMeta(
		{ success: true, size: 10 },
		{
			renderer: 'kitesurf',
			rendererVersion: 'build-1',
			settle: { strategy: 'kitesurf-critical-resources', ms: 12 },
			timings: { connect_ms: 1 },
			harden: 'engine-filter-only',
		}
	);

	assert.equal(result.success, true);
	assert.equal(result.size, 10);
	assert.equal(result.renderer, 'kitesurf');
	assert.equal(result.renderer_version, 'build-1');
	assert.deepEqual(result.settle, { strategy: 'kitesurf-critical-resources', ms: 12 });
	assert.equal(result.harden, 'engine-filter-only');
});
