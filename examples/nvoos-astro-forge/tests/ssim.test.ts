// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's math gate (Proposal 230 §3.1).
 *
 * SSIM is computed over two decoded PNG crops. The fixtures are generated here
 * (a tiny RGB PNG encoder on top of zlib.deflateSync) so the test has no binary
 * blob and no dependency.
 */

import { deflateSync } from 'node:zlib';
import { describe, expect, it } from 'vitest';

import { decodePng, ssim, ssimPng, SSIM_PASS } from '../lib/ssim.ts';

/** CRC32 (PNG chunk checksum) — a 20-line table-driven implementation. */
function crc32(bytes: Uint8Array): number {
	let crc = 0xffffffff;
	for (let i = 0; i < bytes.length; i += 1) {
		crc ^= bytes[i];
		for (let k = 0; k < 8; k += 1) {
			crc = (crc >>> 1) ^ (0xedb88320 & -(crc & 1));
		}
	}
	return (crc ^ 0xffffffff) >>> 0;
}

function chunk(tag: string, data: Uint8Array): Uint8Array {
	const out = new Uint8Array(12 + data.length);
	const view = new DataView(out.buffer);
	view.setUint32(0, data.length);
	for (let i = 0; i < 4; i += 1) out[4 + i] = tag.charCodeAt(i);
	out.set(data, 8);
	const crc = crc32(out.subarray(4, 8 + data.length));
	view.setUint32(8 + data.length, crc);
	return out;
}

/** Encode a solid-colour RGB PNG of `w`×`h` with the given [r,g,b]. */
function png(w: number, h: number, rgb: [number, number, number]): Uint8Array {
	const stride = w * 3;
	const raw = new Uint8Array(h * (stride + 1));
	for (let y = 0; y < h; y += 1) {
		raw[y * (stride + 1)] = 0; // filter: none
		for (let x = 0; x < w; x += 1) {
			const at = y * (stride + 1) + 1 + x * 3;
			raw[at] = rgb[0];
			raw[at + 1] = rgb[1];
			raw[at + 2] = rgb[2];
		}
	}
	const ihdr = new Uint8Array(13);
	const view = new DataView(ihdr.buffer);
	view.setUint32(0, w);
	view.setUint32(4, h);
	ihdr[8] = 8; // bit depth
	ihdr[9] = 2; // colour type: truecolour RGB
	const signature = new Uint8Array([137, 80, 78, 71, 13, 10, 26, 10]);
	const idat = new Uint8Array(deflateSync(Buffer.from(raw)));
	const parts = [signature, chunk('IHDR', ihdr), chunk('IDAT', idat), chunk('IEND', new Uint8Array(0))];
	const total = parts.reduce((sum, part) => sum + part.length, 0);
	const out = new Uint8Array(total);
	let cursor = 0;
	for (const part of parts) {
		out.set(part, cursor);
		cursor += part.length;
	}
	return out;
}

describe('SSIM over PNG crops', () => {
	it('decodes an RGB PNG into 8-bit grayscale', () => {
		const image = decodePng(png(16, 16, [255, 0, 0]));
		expect(image).toBeDefined();
		expect(image?.width).toBe(16);
		expect(image?.height).toBe(16);
		// Rec.601 luma of pure red: 0.299*255 = 76.245 → 76.
		expect(image?.data[0]).toBe(76);
	});

	it('scores identical crops 1.0', () => {
		const a = png(16, 16, [120, 120, 120]);
		const result = ssimPng(a, png(16, 16, [120, 120, 120]));
		expect(result?.score).toBeCloseTo(1, 5);
	});

	it('scores a different coloured crop well below the pass bar', () => {
		const result = ssimPng(png(16, 16, [0, 0, 0]), png(16, 16, [255, 255, 255]));
		expect(result).toBeDefined();
		expect(result!.score).toBeLessThan(SSIM_PASS);
	});

	it('compares the overlapping region of unequal crops', () => {
		const result = ssimPng(png(16, 16, [80, 80, 80]), png(16, 32, [80, 80, 80]));
		expect(result?.width).toBe(16);
		expect(result?.height).toBe(16);
		expect(result?.score).toBeCloseTo(1, 5);
	});

	it('returns undefined for a too-small crop rather than a fake score', () => {
		expect(ssimPng(png(4, 4, [0, 0, 0]), png(4, 4, [0, 0, 0]))).toBeUndefined();
	});

	it('returns undefined for non-PNG bytes', () => {
		expect(decodePng(new Uint8Array([1, 2, 3, 4]))).toBeUndefined();
	});

	it('a uniform gray window is a finite 1.0 (the zero-variance guard)', () => {
		const gray = { width: 8, height: 8, data: new Uint8Array(64).fill(128) };
		expect(ssim(gray, gray)?.score).toBeCloseTo(1, 5);
	});
});
