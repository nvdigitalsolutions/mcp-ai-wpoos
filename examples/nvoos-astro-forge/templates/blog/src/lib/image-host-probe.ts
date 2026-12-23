// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Build-time content-type + dimension probe for remote images.
//
// Why this exists: Astro's `inferSize` (and the sharp transform) fetch a
// remote image and expect image bytes. A source behind a holding page /
// login wall / bot wall answers `200 text/html` for `/wp-content/uploads/…`
// (staging.nugl.com, 2026-12-22), and `inferRemoteSize` throws
// `NoImageMetadata` — which aborts the WHOLE build rather than losing one
// image. The media proxy already applies a content-type rule at serve time;
// this is the same rule applied at build time: a response that is not an
// image is "no image", not a crash.
//
// `inferSize` is also unbounded: it streams the remote body with no timeout
// and no retry, so one slow or flaky image (a 536-post build rendering pages
// in parallel) throws `FailedToFetchRemoteImageDimensions` and kills the
// build (nugl.com, 2026-12-22). So this probe reads the image's HEAD bytes
// once, under a timeout, and reports its dimensions; SmartImage passes those
// to `<Image width height>` instead of asking Astro to infer them.
//
// Fail-soft, least destructive:
//   - A definitive non-image content-type (text/html, application/json, …)
//     → not an image; SmartImage renders its plain-<img> fallback and
//       logs one warning naming the URL.
//   - A network error / a timeout / a 5xx → "unknown", i.e. never stripped:
//     SmartImage keeps the image as a plain-<img> (never `inferSize`), so a
//     transient probe failure costs optimization, not the build.
//   - `NVOOS_FORGE_IMAGE_PROBE=off` disables the probe (deterministic tests,
//     or a host whose CDN refuses HEAD/probe requests).
//
// One probe per URL per build process (memoized): a featured image reused
// across pages is probed once. `Range: bytes=0-65535` keeps the transfer
// small — the content-type header and the dimension header both live at the
// start of the file.
// ---------------------------------------------------------------------------

/** The subset of `import.meta.env` this module reads. */
export type ProbeEnv = Record<string, string | undefined>;

export interface ImageProbeResult {
	/** True when the URL is a live image the build can reference. */
	ok: boolean;
	/** The response `content-type`, lower-cased, or `''`. */
	contentType: string;
	/** Why it was rejected, when `ok` is false. */
	reason: string;
	/** Intrinsic width (px), when the image header carried it. */
	width?: number;
	height?: number;
}

const PROBE_DISABLED_ENV = 'NVOOS_FORGE_IMAGE_PROBE';

/** A probe that never settles would hold the build — bound it. */
const PROBE_TIMEOUT_MS = 15_000;

/** Enough prefix for the dimension header of every supported format. */
const PROBE_RANGE_BYTES = 65_536;

/**
 * A JPEG whose metadata segments (EXIF / XMP / IPTC) run past the first
 * 64 KiB puts its SOF marker — the one that carries the dimensions — beyond
 * the range. A WordPress upload routinely carries tens of KB of EXIF (one
 * NUGL photo: APP1 29 KB + APP1 13 KB + APP13 28 KB before the SOF), so the
 * first range can stop before the marker. If the structural walk shows the
 * SOF lies past the buffer, re-read once with this larger prefix.
 */
const PROBE_EXTENDED_RANGE_BYTES = 1_048_576;

/** Per-process memo: the probe runs once per URL per build. */
const cache = new Map<string, Promise<ImageProbeResult>>();

/**
 * Whether a `content-type` value is an image the browser can render.
 *
 * `image/*` covers png/jpeg/gif/webp/avif/svg+xml/x-icon/bmp/tiff. A missing
 * header is NOT an image: a `text/html` holding page always carries one, and a
 * bare 200 with no type is indistinguishable from a misconfigured proxy.
 *
 * @param contentType The response `content-type` header value.
 * @returns True when the type is `image/*`.
 */
export function isImageContentType(contentType: string | undefined): boolean {
	return /^image\//i.test(String(contentType ?? '').trim());
}

/** Read `import.meta.env` without assuming it exists (tests run in plain Node). */
function readEnv(env?: ProbeEnv): ProbeEnv {
	if (env) {
		return env;
	}
	try {
		return (import.meta as unknown as { env?: ProbeEnv }).env ?? {};
	} catch {
		return {};
	}
}

/** True when the probe is disabled for this build. */
function probeDisabled(env?: ProbeEnv): boolean {
	return (readEnv(env)[PROBE_DISABLED_ENV] ?? '').trim().toLowerCase() === 'off';
}

/**
 * Intrinsic pixel dimensions parsed from the head of an image buffer.
 *
 * A small pure parser rather than sharp: the probe runs per URL in the build,
 * the buffer is a truncated prefix (not a complete image), and a dependency
 * here would drag the image service into the content layer. Covers JPEG
 * (SOF0-3, 5-7, 9-11, 13-15), PNG (IHDR), GIF, and WebP (VP8X / VP8 / VP8L).
 *
 * @param bytes The leading bytes of the file.
 * @returns `{ width, height }` when parsed, else `undefined`.
 */
export function parseImageDimensions(bytes: Uint8Array): { width: number; height: number } | undefined {
	const len = bytes.length;
	const u16be = (i: number): number => (bytes[i] << 8) | bytes[i + 1];
	const u16le = (i: number): number => bytes[i] | (bytes[i + 1] << 8);
	const u24le = (i: number): number => bytes[i] | (bytes[i + 1] << 8) | (bytes[i + 2] << 16);
	const u32be = (i: number): number =>
		((bytes[i] << 24) >>> 0) + ((bytes[i + 1] << 16) | (bytes[i + 2] << 8) | bytes[i + 3]);

	// PNG: 8-byte signature, then IHDR (width/height are big-endian u32 at 16/20).
	if (len >= 24 && bytes[0] === 0x89 && bytes[1] === 0x50 && bytes[2] === 0x4e && bytes[3] === 0x47) {
		const width = u32be(16);
		const height = u32be(20);
		return width > 0 && height > 0 ? { width, height } : undefined;
	}

	// GIF: "GIF87a"/"GIF89a", then logical screen width/height (little-endian u16).
	if (len >= 10 && bytes[0] === 0x47 && bytes[1] === 0x49 && bytes[2] === 0x46) {
		const width = u16le(6);
		const height = u16le(8);
		return width > 0 && height > 0 ? { width, height } : undefined;
	}

	// WebP: "RIFF"…"WEBP".
	if (
		len >= 30 &&
		bytes[0] === 0x52 && bytes[1] === 0x49 && bytes[2] === 0x46 && bytes[3] === 0x46 &&
		bytes[8] === 0x57 && bytes[9] === 0x45 && bytes[10] === 0x42 && bytes[11] === 0x50
	) {
		const chunk = String.fromCharCode(bytes[12], bytes[13], bytes[14], bytes[15]);
		if (chunk === 'VP8X' && len >= 30) {
			const width = 1 + u24le(24);
			const height = 1 + u24le(27);
			return { width, height };
		}
		if (chunk === 'VP8 ' && len >= 30) {
			// Lossy: frame tag (3 bytes) + start code 9d 01 2a, then 14-bit w/h.
			const width = u16le(26) & 0x3fff;
			const height = u16le(28) & 0x3fff;
			return width > 0 && height > 0 ? { width, height } : undefined;
		}
		if (chunk === 'VP8L' && len >= 25) {
			// Lossless: signature byte 0x2f, then 14-bit w-1 / h-1 packed.
			const bits = u32be(21);
			const width = (bits & 0x3fff) + 1;
			const height = ((bits >> 14) & 0x3fff) + 1;
			return { width, height };
		}
		return undefined;
	}

	// JPEG: SOI (FF D8), then segments. Walk markers to the first SOF.
	if (len >= 4 && bytes[0] === 0xff && bytes[1] === 0xd8) {
		let i = 2;
		while (i + 3 < len) {
			if (bytes[i] !== 0xff) {
				i++;
				continue;
			}
			// Skip fill bytes (0xFF 0xFF).
			while (i < len && bytes[i] === 0xff) {
				i++;
			}
			if (i >= len) {
				break;
			}
			const marker = bytes[i];
			i++;
			// Standalone markers (no length field).
			if (marker === 0xd8 || marker === 0xd9 || (marker >= 0xd0 && marker <= 0xd7) || marker === 0x01) {
				continue;
			}
			if (i + 1 >= len) {
				break;
			}
			const segmentLength = u16be(i);
			if (segmentLength < 2) {
				break;
			}
			const isSof =
				(marker >= 0xc0 && marker <= 0xc3) ||
				(marker >= 0xc5 && marker <= 0xc7) ||
				(marker >= 0xc9 && marker <= 0xcb) ||
				(marker >= 0xcd && marker <= 0xcf);
			if (isSof) {
				if (i + 7 >= len) {
					break;
				}
				// Segment: length(2) precision(1) height(2) width(2) …
				const height = u16be(i + 3);
				const width = u16be(i + 5);
				return width > 0 && height > 0 ? { width, height } : undefined;
			}
			i += segmentLength;
		}
		return undefined;
	}

	return undefined;
}

/**
 * Whether a JPEG's SOF marker lies BEYOND the given prefix.
 *
 * `parseImageDimensions` returns `undefined` both when the bytes are not a
 * recognised image AND when the buffer simply ended before the SOF. This
 * distinguishes the second case so the probe can re-read a larger range rather
 * than silently losing the image's dimensions (and its optimization).
 *
 * @param bytes The leading bytes of the file.
 * @returns True when a JPEG segment declares a length that runs past the buffer.
 */
export function jpegSofBeyondBytes(bytes: Uint8Array): boolean {
	const len = bytes.length;
	if (len < 4 || bytes[0] !== 0xff || bytes[1] !== 0xd8) {
		return false;
	}
	const u16be = (i: number): number => (bytes[i] << 8) | bytes[i + 1];
	let i = 2;
	while (i + 3 < len) {
		if (bytes[i] !== 0xff) {
			i++;
			continue;
		}
		while (i < len && bytes[i] === 0xff) {
			i++;
		}
		if (i >= len) {
			return true;
		}
		const marker = bytes[i];
		i++;
		if (marker === 0xd8 || marker === 0xd9 || (marker >= 0xd0 && marker <= 0xd7) || marker === 0x01) {
			continue;
		}
		if (i + 1 >= len) {
			return true;
		}
		const segmentLength = u16be(i);
		if (segmentLength < 2) {
			return false;
		}
		const isSof =
			(marker >= 0xc0 && marker <= 0xc3) ||
			(marker >= 0xc5 && marker <= 0xc7) ||
			(marker >= 0xc9 && marker <= 0xcb) ||
			(marker >= 0xcd && marker <= 0xcf);
		if (isSof) {
			// The SOF is here; `parseImageDimensions` would have found it.
			return false;
		}
		if (i + segmentLength > len) {
			// This metadata segment runs past the prefix — the SOF is further in.
			return true;
		}
		i += segmentLength;
	}
	return true;
}

/**
 * Probe a remote URL: content-type and (when the head bytes arrive) dimensions.
 *
 * Tries `HEAD` first (cheap, no body), then a ranged `GET` when the host
 * refuses `HEAD` (a common CDN/CDN-WAF behaviour), answers without a type, or
 * when the dimensions are needed and HEAD carried no header (only the GET body
 * can carry them).
 *
 * @param url Absolute http(s) URL.
 * @param env Environment record (defaults to `import.meta.env`).
 * @returns The probe result; `ok` is true when the answer is not a definitive non-image.
 */
async function probeOnce(url: string, env?: ProbeEnv): Promise<ImageProbeResult> {
	if (probeDisabled(env)) {
		return { ok: true, contentType: '', reason: 'probe disabled' };
	}
	// "Unknown" — a network error or a 5xx. Never strips the image: SmartImage
	// renders the plain-<img> fallback (no `inferSize`), so the build survives.
	const unknown: ImageProbeResult = { ok: true, contentType: '', reason: '' };
	try {
		const head = await fetch(url, {
			method: 'HEAD',
			redirect: 'follow',
			signal: AbortSignal.timeout(PROBE_TIMEOUT_MS),
		});
		const headType = head.headers.get('content-type') ?? '';
		if (head.ok) {
			if (isImageContentType(headType)) {
				// Dimensions live in the body, so a ranged GET follows. A failure
				// here is "image, dimensions unknown" — never a non-image verdict.
				const ranged = await rangedResult(url);
				if (ranged.nonImage) {
					return { ok: false, contentType: ranged.nonImage.toLowerCase(), reason: `not an image (content-type ${ranged.nonImage})` };
				}
				return {
					ok: true,
					contentType: headType.toLowerCase(),
					reason: '',
					width: ranged.width,
					height: ranged.height,
				};
			}
			if (headType) {
				return { ok: false, contentType: headType.toLowerCase(), reason: `not an image (content-type ${headType})` };
			}
			// No type on HEAD: fall through to a ranged GET.
		}
		const ranged = await rangedResult(url);
		if (!ranged.ok) {
			return unknown;
		}
		if (ranged.nonImage) {
			return { ok: false, contentType: ranged.nonImage.toLowerCase(), reason: `not an image (content-type ${ranged.nonImage})` };
		}
		return {
			ok: true,
			contentType: ranged.contentType.toLowerCase(),
			reason: '',
			width: ranged.width,
			height: ranged.height,
		};
	} catch {
		// A probe failure is never allowed to decide the image is gone.
		return unknown;
	}
}

/**
 * The ranged-GET half of the probe: content-type + dimensions.
 *
 * Reads the first 64 KiB; if the image is a JPEG whose SOF marker lies past
 * that prefix (metadata segments — EXIF / XMP / IPTC — run past the range),
 * re-reads once with a larger range so the dimensions are still found. A
 * dimension-less answer costs the image its optimization (`SmartImage` falls
 * back to a plain `<img>`), never the build.
 *
 * @param url Absolute http(s) URL.
 * @returns The ranged answer (never throws: a network failure -> `ok:false`).
 */
async function rangedResult(url: string): Promise<{
	ok: boolean;
	contentType: string;
	nonImage?: string;
	width?: number;
	height?: number;
}> {
	const read = async (rangeBytes: number) => {
		const res = await fetch(url, {
			method: 'GET',
			redirect: 'follow',
			headers: { Range: `bytes=0-${rangeBytes - 1}` },
			signal: AbortSignal.timeout(PROBE_TIMEOUT_MS),
		});
		return res;
	};
	try {
		const ranged = await read(PROBE_RANGE_BYTES);
		const rangedType = ranged.headers.get('content-type') ?? '';
		if (!ranged.ok) {
			return { ok: false, contentType: rangedType };
		}
		if (!isImageContentType(rangedType)) {
			return { ok: true, contentType: rangedType, nonImage: rangedType };
		}
		let bytes: Uint8Array;
		try {
			bytes = new Uint8Array(await ranged.arrayBuffer());
		} catch {
			return { ok: true, contentType: rangedType };
		}
		let dims = parseImageDimensions(bytes);
		if (!dims && jpegSofBeyondBytes(bytes)) {
			// The SOF marker is past the 64 KiB prefix — re-read once, larger.
			try {
				const bigger = await read(PROBE_EXTENDED_RANGE_BYTES);
				if (bigger.ok) {
					dims = parseImageDimensions(new Uint8Array(await bigger.arrayBuffer()));
				}
			} catch {
				// Keep the dimension-less image; a transient failure costs optimization only.
			}
		}
		return { ok: true, contentType: rangedType, width: dims?.width, height: dims?.height };
	} catch {
		return { ok: false, contentType: '' };
	}
}

/**
 * Probe a remote image URL (memoized per process).
 *
 * @param url Absolute http(s) URL.
 * @param env Environment record (defaults to `import.meta.env`).
 * @returns The probe result.
 */
export function probeRemoteImage(url: string | undefined, env?: ProbeEnv): Promise<ImageProbeResult> {
	if (!url) {
		return Promise.resolve({ ok: true, contentType: '', reason: '' });
	}
	if (probeDisabled(env)) {
		return Promise.resolve({ ok: true, contentType: '', reason: 'probe disabled' });
	}
	const existing = cache.get(url);
	if (existing) {
		return existing;
	}
	const pending = probeOnce(url, env).then((result) => {
		if (!result.ok) {
			// One line per rejected URL; the build log is the operator's report.
			console.warn(`[forge] image probe: ${result.reason} — ${url} — rendering the plain fallback`);
		}
		return result;
	});
	cache.set(url, pending);
	return pending;
}

/** Clear the probe memo (tests; a build process never needs this). */
export function resetImageProbeCache(): void {
	cache.clear();
}
