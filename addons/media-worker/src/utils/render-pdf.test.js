// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pins option mapping, both PDF response envelopes, the
 * signature check, and engine error surfacing.
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { printPdf, toPrintToPdfParams } from './render-pdf.js';

const PDF_BYTES = Buffer.from('%PDF-1.4\nprobe\n%%EOF');
const PDF_B64 = PDF_BYTES.toString('base64');

function kitesurfPage(result, calls = []) {
	return {
		createCDPSession: async () => ({
			send: async (method, params) => {
				calls.push([method, params]);
				if (method === 'Page.printToPDF') {
					return typeof result === 'function' ? result(params) : result;
				}
				if (method === 'IO.read') {
					return result.shift();
				}
				if (method === 'IO.close') {
					return {};
				}
				return {};
			},
		}),
	};
}

test('maps Puppeteer options to the engine inch contract', () => {
	const params = toPrintToPdfParams({
		format: 'A4',
		printBackground: true,
		landscape: false,
		margin: { top: '20mm', bottom: '20mm', left: '15mm', right: '15mm' },
		transferMode: 'ReturnAsStream',
		tagged: true,
	});
	assert.equal(params.paperWidth, 8.2677);
	assert.equal(params.paperHeight, 11.6929);
	assert.equal(params.printBackground, true);
	assert.equal(params.landscape, false);
	assert.equal(params.marginTop.toFixed(4), '0.7874');
	assert.equal(params.marginLeft.toFixed(4), '0.5906');
	assert.equal(params.transferMode, undefined);
	assert.equal(params.tagged, undefined);
});

test('accepts numeric pixel lengths and explicit units', () => {
	const params = toPrintToPdfParams({ width: 816, height: '11in', margin: { top: 96 } });
	assert.equal(params.paperWidth, 8.5);
	assert.equal(params.paperHeight, 11);
	assert.equal(params.marginTop, 1);
});

test('chromium delegates to page.pdf', async () => {
	let received;
	const page = {
		pdf: async (options) => {
			received = options;
			return PDF_BYTES;
		},
	};
	const bytes = await printPdf(page, 'chromium', { format: 'A4' });
	assert.deepEqual(bytes, PDF_BYTES);
	assert.equal(received.format, 'A4');
});

test('kitesurf decodes base64 data and writes the file', async () => {
	const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'kitesurf-pdf-'));
	const outPath = path.join(dir, 'out.pdf');
	const calls = [];
	const page = kitesurfPage({ data: PDF_B64 }, calls);

	const bytes = await printPdf(page, 'kitesurf', { format: 'A4' }, { outPath });

	assert.deepEqual(bytes, PDF_BYTES);
	assert.deepEqual(fs.readFileSync(outPath), PDF_BYTES);
	assert.equal(calls[0][0], 'Page.printToPDF');
	assert.equal(calls[0][1].paperWidth, 8.2677);
	fs.rmSync(dir, { recursive: true, force: true });
});

test('kitesurf surfaces an engine error payload', async () => {
	const page = kitesurfPage({ data: PDF_B64, error: 'no PageScript for target' });
	await assert.rejects(
		() => printPdf(page, 'kitesurf', {}),
		/Kitesurf printToPDF failed: no PageScript for target/
	);
});

test('kitesurf reads a stream handle when one is returned', async () => {
	const chunks = [
		{ data: PDF_B64, base64Encoded: true, eof: false },
		{ data: '', base64Encoded: false, eof: true },
	];
	const page = {
		createCDPSession: async () => ({
			send: async (method) => {
				if (method === 'Page.printToPDF') {
					return { stream: 'HANDLE' };
				}
				if (method === 'IO.read') {
					return chunks.shift();
				}
				return {};
			},
		}),
	};
	const bytes = await printPdf(page, 'kitesurf', {});
	assert.deepEqual(bytes, PDF_BYTES);
});

test('rejects a non-PDF payload', async () => {
	const page = kitesurfPage({ data: Buffer.from('<html>nope</html>').toString('base64') });
	await assert.rejects(() => printPdf(page, 'kitesurf', {}), /non-PDF payload/);
});
