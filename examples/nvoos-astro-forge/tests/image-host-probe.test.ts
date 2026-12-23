// SPDX-License-Identifier: MIT
/**
 * @fileoverview The build-time remote-image content-type probe.
 *
 * A source behind a holding page / login wall answers `200 text/html` for a
 * `/wp-content/uploads/…` URL (staging.nugl.com, 2026-12-22); Astro's
 * `inferSize` then throws `NoImageMetadata` and aborts the whole build. The
 * probe applies the media proxy's content-type rule at build time: a
 * definitive non-image response is "no image" (SmartImage renders the plain
 * fallback), while a transient probe failure is "unknown" (never strip a
 * real image from the site).
 *
 * These cases run against a loopback HTTP server — no external network.
 */

import { createServer, type Server } from 'node:http';

import { afterAll, beforeAll, describe, expect, it } from 'vitest';

import {
	isImageContentType,
	jpegSofBeyondBytes,
	parseImageDimensions,
	probeRemoteImage,
	resetImageProbeCache,
} from '../templates/blog/src/lib/image-host-probe.ts';

let server: Server;
let origin: string;
let calls: string[] = [];

/**
 * A JPEG whose SOF marker sits past a big APP1 (EXIF) segment — the shape a
 * WordPress upload with lots of EXIF takes. The SOF is at > 64 KiB so the
 * probe's first 64 KiB range cannot see it; it must re-read a larger range.
 */
function jpegWithBigExif( width: number, height: number, exifBytes = 65_533 ): Buffer {
	const payload = Buffer.alloc( exifBytes );
	const app1Len = exifBytes + 2; // length field includes itself (<= 65535)
	const head = Buffer.from( [ 0xff, 0xd8, 0xff, 0xe1 ] );
	const len = Buffer.alloc( 2 );
	len.writeUInt16BE( app1Len, 0 );
	// SOF0: length 17, precision 8, height, width, 3 components.
	const sof = Buffer.from( [
		0xff, 0xc0, 0x00, 0x11, 0x08,
		( height >> 8 ) & 0xff, height & 0xff,
		( width >> 8 ) & 0xff, width & 0xff,
		0x03, 0x01, 0x22, 0x00, 0x02, 0x11, 0x01, 0x03, 0x11, 0x01,
	] );
	return Buffer.concat( [ head, len, payload, sof ] );
}

beforeAll(async () => {
	server = createServer((req, res) => {
		calls.push(req.method + ' ' + req.url);
		if (req.url === '/image.png') {
			res.writeHead(200, { 'content-type': 'image/png' });
			res.end(Buffer.from([137, 80, 78, 71]));
			return;
		}
		if (req.url === '/dimensions.png') {
			// 800x600 PNG header (signature + IHDR: width/height big-endian u32).
			const ihdr = Buffer.alloc(24);
			ihdr.set([137, 80, 78, 71, 13, 10, 26, 10], 0);
			ihdr.writeUInt32BE(13, 8);
			ihdr.write('IHDR', 12, 'ascii');
			ihdr.writeUInt32BE(800, 16);
			ihdr.writeUInt32BE(600, 20);
			res.writeHead(200, { 'content-type': 'image/png' });
			res.end(ihdr);
			return;
		}
		if (req.url === '/holding') {
			res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
			res.end('<!doctype html><title>Coming soon</title>');
			return;
		}
		if (req.url === '/json') {
			res.writeHead(200, { 'content-type': 'application/json' });
			res.end('{"error":"login required"}');
			return;
		}
		if (req.url === '/no-type') {
			res.writeHead(200, {});
			res.end('something');
			return;
		}
		if (req.url === '/big-exif.jpg') {
			const jpeg = jpegWithBigExif( 1001, 768 );
			// Honour Range so the probe's re-read gets the full file.
			const range = req.headers.range;
			if (range) {
				const m = /bytes=0-(\d+)/.exec(range);
				const end = m ? Math.min(Number(m[1]) + 1, jpeg.length) : jpeg.length;
				res.writeHead(206, { 'content-type': 'image/jpeg', 'content-range': `bytes 0-${end - 1}/${jpeg.length}` });
				res.end(jpeg.subarray(0, end));
				return;
			}
			res.writeHead(200, { 'content-type': 'image/jpeg' });
			res.end(jpeg);
			return;
		}
		if (req.url === '/boom') {
			res.writeHead(503, { 'content-type': 'text/html' });
			res.end('down');
			return;
		}
		res.writeHead(404, { 'content-type': 'text/plain' });
		res.end('not found');
	});
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
	const address = server.address();
	if (address && typeof address === 'object') {
		origin = `http://127.0.0.1:${address.port}`;
	}
});

afterAll(async () => {
	await new Promise<void>((resolve) => server.close(() => resolve()));
});

describe('image-host-probe — content-type classification', () => {
	it('accepts image/* and rejects everything else', () => {
		expect(isImageContentType('image/png')).toBe(true);
		expect(isImageContentType('image/jpeg; charset=binary')).toBe(true);
		expect(isImageContentType('text/html; charset=utf-8')).toBe(false);
		expect(isImageContentType('application/json')).toBe(false);
		expect(isImageContentType('')).toBe(false);
		expect(isImageContentType(undefined)).toBe(false);
	});
});

describe('image-host-probe — parseImageDimensions', () => {
	it('parses PNG IHDR dimensions', () => {
		const png = Buffer.alloc(24);
		png.set([137, 80, 78, 71, 13, 10, 26, 10], 0);
		png.writeUInt32BE(1920, 16);
		png.writeUInt32BE(1080, 20);
		expect(parseImageDimensions(png)).toEqual({ width: 1920, height: 1080 });
	});

	it('parses GIF logical-screen dimensions', () => {
		const gif = Buffer.alloc(10);
		gif.write('GIF89a', 0, 'ascii');
		gif.writeUInt16LE(320, 6);
		gif.writeUInt16LE(240, 8);
		expect(parseImageDimensions(gif)).toEqual({ width: 320, height: 240 });
	});

	it('parses JPEG SOF dimensions', () => {
		// SOI, APP0 (length 16), SOF0 (length 17, precision 8, height 480, width 640).
		const jpeg = Buffer.from([
			0xff, 0xd8,
			0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46, 0x49, 0x46, 0x00, 0x01, 0x01, 0x00, 0x00, 0x01, 0x00, 0x01, 0x00, 0x00,
			0xff, 0xc0, 0x00, 0x11, 0x08, 0x01, 0xe0, 0x02, 0x80, 0x03, 0x01, 0x22, 0x00, 0x02, 0x11, 0x01, 0x03, 0x11, 0x01,
		]);
		expect(parseImageDimensions(jpeg)).toEqual({ width: 640, height: 480 });
	});

	it('returns undefined for unknown or truncated data', () => {
		expect(parseImageDimensions(new Uint8Array([1, 2, 3, 4]))).toBeUndefined();
		expect(parseImageDimensions(new Uint8Array([]))).toBeUndefined();
	});

	it('says a JPEG SOF lies past a prefix that ends inside a metadata segment', () => {
		const jpeg = jpegWithBigExif( 1001, 768 );
		// The full buffer parses; a 64 KiB prefix stops inside the APP1 segment
		// and `parseImageDimensions` cannot tell "truncated" from "not an image".
		expect(parseImageDimensions(jpeg)).toEqual({ width: 1001, height: 768 });
		expect(parseImageDimensions(jpeg.subarray(0, 65_536))).toBeUndefined();
		expect(jpegSofBeyondBytes(jpeg.subarray(0, 65_536))).toBe(true);
		expect(jpegSofBeyondBytes(jpeg)).toBe(false);
	});
});

describe('image-host-probe — probeRemoteImage', () => {
	beforeAll(() => resetImageProbeCache());

	it('passes a real image through', async () => {
		resetImageProbeCache();
		const result = await probeRemoteImage(`${origin}/image.png`);
		expect(result.ok).toBe(true);
		expect(result.contentType).toBe('image/png');
	});

	it('reports image dimensions from the head bytes (no inferSize needed)', async () => {
		resetImageProbeCache();
		const result = await probeRemoteImage(`${origin}/dimensions.png`);
		expect(result.ok).toBe(true);
		expect(result.width).toBe(800);
		expect(result.height).toBe(600);
	});

	it('rejects a holding page / login wall (the staging.nugl.com failure)', async () => {
		const html = await probeRemoteImage(`${origin}/holding`);
		expect(html.ok).toBe(false);
		expect(html.reason).toContain('not an image');

		const json = await probeRemoteImage(`${origin}/json`);
		expect(json.ok).toBe(false);
	});

	it('is fail-soft on a 5xx or an untyped answer (never strips a real image)', async () => {
		expect((await probeRemoteImage(`${origin}/boom`)).ok).toBe(true);
		expect((await probeRemoteImage(`${origin}/no-type`)).ok).toBe(true);
	});

	it('memoizes one probe per URL per process', async () => {
		calls = [];
		resetImageProbeCache();
		await probeRemoteImage(`${origin}/image.png`);
		const afterFirst = calls.length;
		await probeRemoteImage(`${origin}/image.png`);
		expect(afterFirst).toBeGreaterThan(0);
		expect(calls.length).toBe(afterFirst);
	});

	it('re-reads a larger range when the JPEG SOF lies past the first 64 KiB', async () => {
		resetImageProbeCache();
		const result = await probeRemoteImage(`${origin}/big-exif.jpg`);
		expect(result.ok).toBe(true);
		expect(result.contentType).toBe('image/jpeg');
		expect(result.width).toBe(1001);
		expect(result.height).toBe(768);
	});

	it('can be disabled with NVOOS_FORGE_IMAGE_PROBE=off', async () => {
		resetImageProbeCache();
		const result = await probeRemoteImage(`${origin}/holding`, { NVOOS_FORGE_IMAGE_PROBE: 'off' });
		expect(result.ok).toBe(true);
		expect(result.reason).toBe('probe disabled');
	});
});
