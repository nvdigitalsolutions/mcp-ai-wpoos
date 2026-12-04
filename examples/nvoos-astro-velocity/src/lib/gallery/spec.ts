// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Gallery spec normalization — validate the zero-JS image-grid
// contract without a gallery library.
//
// The block is server-rendered and zero-JS: the grid is a list of anchors and
// each full-size view is a `:target` overlay (see GalleryBlock.astro). That
// choice keeps the storefront's no-client-bootstrap rule and makes the grid
// work in print and with JavaScript disabled.
//
// This module owns the deterministic half: validate and bound the payload,
// drop unsafe asset URLs, clamp the column count, and derive stable anchor
// ids. Pure — no clock, no globals — so SSR and tests agree.
// ---------------------------------------------------------------------------

/** Columns allowed by the layout (anything else falls back to 3). */
export type GalleryColumns = 2 | 3 | 4;

export interface GalleryItem {
	/** Same-origin path or an https URL. */
	src: string;
	/** Required; empty means decorative. */
	alt: string;
	caption?: string;
	/** Intrinsic dimensions prevent layout shift when both are present. */
	width?: number;
	height?: number;
	/**
	 * Optional responsive candidates (`URL 480w, URL 960w`). Every candidate is
	 * re-validated here, so an unsafe URL in the list is dropped rather than
	 * trusted; `src` remains the fallback for a browser that ignores `srcset`.
	 */
	srcset?: string;
	/** Optional `sizes` hint; only meaningful alongside `srcset`. */
	sizes?: string;
}

export interface GalleryItemView extends GalleryItem {
	/** Fragment id of the full-size overlay for this item. */
	id: string;
	/** Zero-based position in the gallery. */
	index: number;
	/** Full accessible label for the trigger link. */
	label: string;
}

export interface GallerySpec {
	/** Fragment id of the gallery figure (the close target). */
	anchor: string;
	title?: string;
	caption?: string;
	columns: GalleryColumns;
	items: GalleryItemView[];
}

const SITE_ASSET = /^(?:\/(?!\/)|https:\/\/)/;
const MAX_ITEMS = 24;
const MAX_TITLE = 120;
const MAX_CAPTION = 300;
const MAX_ALT = 300;
const MAX_DIMENSION = 20000;
const MAX_SRCSET = 1200;
const MAX_SIZES = 300;

/** A `srcset` descriptor is a width (`480w`) or pixel density (`1.5x`). */
const SRCSET_DESCRIPTOR = /^\d+(?:\.\d+)?[wx]$/;

const asObject = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

const asText = (value: unknown, max: number): string | undefined =>
	typeof value === 'string' && value.trim() !== '' ? value.trim().slice(0, max) : undefined;

/** FNV-1a (32-bit) — stable across processes and Node versions. */
function hash32(input: string): string {
	let hash = 0x811c9dc5;
	for (let index = 0; index < input.length; index += 1) {
		hash ^= input.charCodeAt(index);
		hash = Math.imul(hash, 0x01000193);
	}
	return (hash >>> 0).toString(36);
}

const slugify = (value: string): string =>
	value
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
		.slice(0, 48);

/**
 * Derive the gallery's anchor base.
 *
 * `_key` (the Portable Text identity) wins so a repeated fixture stays unique;
 * otherwise the content is hashed, which is stable for the same payload.
 */
export function galleryAnchor(input: unknown): string {
	const source = asObject(input);
	const key = asText(source?._key, MAX_TITLE);
	if (key) {
		const slug = slugify(key);
		if (slug) {
			return `gallery-${slug}`;
		}
	}
	const seed = JSON.stringify(source?.items ?? source ?? '');
	return `gallery-${hash32(seed)}`;
}

function asDimension(value: unknown): number | undefined {
	return typeof value === 'number' &&
		Number.isInteger(value) &&
		value > 0 &&
		value <= MAX_DIMENSION
		? value
		: undefined;
}

function asColumns(value: unknown): GalleryColumns {
	return value === 2 || value === 3 || value === 4 ? value : 3;
}

/**
 * Re-validate a `srcset` candidate list.
 *
 * The value is a comma-separated list of `URL [descriptor]` pairs. Each URL
 * must pass the same `SITE_ASSET` rule as `src`, and each descriptor must be a
 * `NNw`/`N.Nx` token. Malformed candidates are dropped individually — one bad
 * URL must not silence the whole responsive set.
 */
function asSrcset(value: unknown): string | undefined {
	if (typeof value !== 'string' || value.trim() === '') {
		return undefined;
	}

	const candidates: string[] = [];
	for (const raw of value.split(',')) {
		const parts = raw.trim().split(/\s+/).filter(Boolean);
		const url = parts[0];
		if (!url || !SITE_ASSET.test(url) || parts.length > 2) {
			continue;
		}
		const descriptor = parts[1];
		if (descriptor && !SRCSET_DESCRIPTOR.test(descriptor)) {
			continue;
		}
		candidates.push(descriptor ? `${url} ${descriptor}` : url);
	}

	return candidates.length > 0 ? candidates.join(', ').slice(0, MAX_SRCSET) : undefined;
}

/**
 * Bound a `sizes` hint. This is a media-condition string, not a URL, so the
 * guard is structural: no markup delimiters and no declaration separators. The
 * renderer escapes the attribute as well; this is the schema half of the
 * two-gate rule.
 */
function asSizes(value: unknown): string | undefined {
	if (typeof value !== 'string') {
		return undefined;
	}
	const trimmed = value.trim();
	if (trimmed === '' || trimmed.length > MAX_SIZES) {
		return undefined;
	}
	// A media condition never contains quotes, braces or a backtick; refusing
	// them keeps the value a condition rather than a second attribute.
	return /[<>{};`"']/.test(trimmed) ? undefined : trimmed;
}

/**
 * Normalize any accepted payload into a renderable gallery, or null when no
 * item survives validation. Items with an unsafe URL or a missing `alt` are
 * dropped rather than rendered broken.
 */
export function normalizeGallerySpec(input: unknown): GallerySpec | null {
	const source = asObject(input);
	if (!source || !Array.isArray(source.items)) {
		return null;
	}

	const anchor = galleryAnchor(source);
	const items: GalleryItemView[] = [];

	for (const raw of source.items.slice(0, MAX_ITEMS)) {
		const entry = asObject(raw);
		if (!entry) {
			continue;
		}
		const src = asText(entry.src, 500);
		if (!src || !SITE_ASSET.test(src) || typeof entry.alt !== 'string') {
			continue;
		}
		items.push({
			src,
			alt: entry.alt.trim().slice(0, MAX_ALT),
			caption: asText(entry.caption, MAX_CAPTION),
			width: asDimension(entry.width),
			height: asDimension(entry.height),
			srcset: asSrcset(entry.srcset),
			sizes: asSizes(entry.sizes),
			id: `${anchor}-${items.length + 1}`,
			index: items.length,
			label: '',
		});
	}

	if (items.length === 0) {
		return null;
	}

	// Labels need the final item count, so they are computed after the loop.
	for (const item of items) {
		const base = `Image ${item.index + 1} of ${items.length}`;
		item.label = item.caption ? `${base}: ${item.caption}` : base;
	}

	return {
		anchor,
		title: asText(source.title, MAX_TITLE),
		caption: asText(source.caption, MAX_CAPTION),
		columns: asColumns(source.columns),
		items,
	};
}
