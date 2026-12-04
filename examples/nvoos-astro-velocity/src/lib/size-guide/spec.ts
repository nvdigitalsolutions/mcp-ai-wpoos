// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Size-guide spec — the measurement-table contract for apparel
// and POD product pages.
//
// Industry practice (Baymard, Google merchant listings) is a plain measure-
// ment table with explicit units on every axis, not a picture of a table: a
// shopper must be able to read "Chest (cm)" against "M". The renderer is a
// real <table> inside a native <details> disclosure, so the guide is
// zero-JS, works in print, and never hides the rest of the page from a
// crawler.
//
// This module owns the deterministic half: bound every string, force the
// table rectangular (a ragged table breaks column association for screen
// readers), and drop unsafe chart images. Pure — no clock, no globals.
// ---------------------------------------------------------------------------

export interface SizeGuideImage {
	/** Same-origin path or an https URL. */
	src: string;
	/** Required; empty means decorative. */
	alt: string;
	width?: number;
	height?: number;
}

export interface SizeGuideRow {
	/** The measurement, e.g. `Chest (cm)`. */
	label: string;
	/** One value per column, in column order. */
	values: string[];
}

export interface SizeGuideSpec {
	title: string;
	/** Size labels, e.g. `S`, `M`, `L` or `0-3M`. */
	columns: string[];
	rows: SizeGuideRow[];
	/** Fit advice / how to measure; rendered under the table. */
	note?: string;
	/** Optional chart image (the table stays the primary, accessible form). */
	image?: SizeGuideImage;
}

const SITE_ASSET = /^(?:\/(?!\/)|https:\/\/)/;

const MAX_TITLE = 120;
const MAX_COLUMNS = 12;
const MAX_ROWS = 30;
const MAX_LABEL = 120;
const MAX_VALUE = 80;
const MAX_NOTE = 400;
const MAX_ALT = 300;
const MAX_DIMENSION = 20000;

const asObject = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

const asText = (value: unknown, max: number): string | undefined =>
	typeof value === 'string' && value.trim() !== '' ? value.trim().slice(0, max) : undefined;

function asDimension(value: unknown): number | undefined {
	return typeof value === 'number' &&
		Number.isInteger(value) &&
		value > 0 &&
		value <= MAX_DIMENSION
		? value
		: undefined;
}

function asImage(value: unknown): SizeGuideImage | undefined {
	const source = asObject(value);
	if (!source || typeof source.alt !== 'string') {
		return undefined;
	}
	const src = asText(source.src, 500);
	if (!src || !SITE_ASSET.test(src)) {
		return undefined;
	}
	return {
		src,
		alt: source.alt.trim().slice(0, MAX_ALT),
		width: asDimension(source.width),
		height: asDimension(source.height),
	};
}

/**
 * Normalize any accepted payload into a renderable size guide, or null when
 * no row survives validation.
 *
 * `values` is forced to `columns.length`: labels are truncated, missing cells
 * become empty strings. A short row is a table where the last cells silently
 * belong to the wrong size, so padding is the safe failure.
 */
export function normalizeSizeGuideSpec(input: unknown): SizeGuideSpec | null {
	const source = asObject(input);
	if (!source || !Array.isArray(source.columns) || !Array.isArray(source.rows)) {
		return null;
	}

	const columns = source.columns
		.slice(0, MAX_COLUMNS)
		.map((column) => asText(column, MAX_VALUE))
		.filter((column): column is string => Boolean(column));

	if (columns.length < 2) {
		return null;
	}

	const rows: SizeGuideRow[] = [];
	for (const raw of source.rows.slice(0, MAX_ROWS)) {
		const entry = asObject(raw);
		if (!entry) {
			continue;
		}
		const label = asText(entry.label, MAX_LABEL);
		if (!label) {
			continue;
		}
		const rawValues = Array.isArray(entry.values) ? entry.values : [];
		const values: string[] = [];
		for (let index = 0; index < columns.length; index += 1) {
			values.push(asText(rawValues[index], MAX_VALUE) ?? '');
		}
		rows.push({ label, values });
	}

	if (rows.length === 0) {
		return null;
	}

	return {
		title: asText(source.title, MAX_TITLE) ?? 'Size guide',
		columns,
		rows,
		note: asText(source.note, MAX_NOTE),
		image: asImage(source.image),
	};
}
