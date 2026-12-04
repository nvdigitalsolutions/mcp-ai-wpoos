// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Printful size tables → `sizeGuide` block mapper.
//
// Printful's catalog size guide (`GET /v2/catalog-products/{id}/sizes`)
// returns up to three tables per product: `product_measure` (garment),
// `measure_yourself` (body) and `international` (US/EU/UK conversion). The
// storefront's `sizeGuide` block is ONE rectangular table, so this module
// picks the table a shopper can compare against a garment they already own
// (product_measure → measure_yourself → international), flattens Printful's
// `{size, value}` / `{size, min_value, max_value}` entries into columns, and
// returns a normalized block payload — or null when no table survives.
//
// Accepts all three reachable wrappers: the v2 `{ data }` body, the legacy
// v1 `{ code, result }` body, and a bare `{ size_tables }` object, so the
// same mapper serves the MCP tool output and a stored product payload.
//
// Reference: https://developers.printful.com/docs/v2-beta/#tag/Catalog/operation/getProductSizeGuide
// ---------------------------------------------------------------------------

import {
	normalizeSizeGuideSpec,
	type SizeGuideSpec,
} from './spec';

/** The block payload the Portable Text schema (`sizeGuideSchema`) accepts. */
export interface SizeGuideBlock extends SizeGuideSpec {
	_type: 'sizeGuide';
}

export type PrintfulSizeTableType =
	| 'product_measure'
	| 'measure_yourself'
	| 'international';

export interface PrintfulSizeGuideOptions {
	/** Block title; defaults to `Size guide`. */
	title?: string;
	/** Force a table type instead of the preference order. */
	type?: PrintfulSizeTableType;
}

/** Preference order: garment measurements first (Baymard: shoppers compare
 *  to a garment they own), body measurements second, conversions last. */
const TABLE_PREFERENCE: PrintfulSizeTableType[] = [
	'product_measure',
	'measure_yourself',
	'international',
];

const asRecord = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

/** Unwrap the v2 `{ data }`, v1 `{ result }` or bare payload body. */
function unwrap(payload: unknown): Record<string, unknown> | null {
	const root = asRecord(payload);
	if (!root) {
		return null;
	}
	return asRecord(root.data) ?? asRecord(root.result) ?? root;
}

/** Strip Printful's supplier HTML down to a single plain-text note. */
export function printfulText(html: unknown): string {
	if (typeof html !== 'string') {
		return '';
	}
	return html
		.replace(/<[^>]*>/g, ' ')
		.replace(/&nbsp;/gi, ' ')
		.replace(/&amp;/gi, '&')
		.replace(/&lt;/gi, '<')
		.replace(/&gt;/gi, '>')
		.replace(/&quot;/gi, '"')
		.replace(/&#39;|&apos;/gi, "'")
		.replace(/\s+/g, ' ')
		.trim();
}

/** `inches` → `in`, `cm` → `cm`, `none` → '' (international tables). */
function unitLabel(unit: unknown): string {
	if (unit === 'cm') {
		return 'cm';
	}
	if (unit === 'inches') {
		return 'in';
	}
	return '';
}

/** One measurement cell: a single value or a min–max range (en dash). */
function measureValue(entry: unknown): string {
	const record = asRecord(entry);
	if (!record) {
		return '';
	}
	const single = record.value;
	if (typeof single === 'string' && single.trim() !== '') {
		return single.trim();
	}
	if (typeof single === 'number') {
		return String(single);
	}
	const min = record.min_value;
	const max = record.max_value;
	const minText =
		typeof min === 'string' || typeof min === 'number' ? String(min).trim() : '';
	const maxText =
		typeof max === 'string' || typeof max === 'number' ? String(max).trim() : '';
	if (minText !== '' && maxText !== '') {
		return `${minText}\u2013${maxText}`;
	}
	return minText || maxText;
}

/** Pick the requested table type, else the first available in preference order. */
function pickTable(
	tables: unknown[],
	preferred?: PrintfulSizeTableType
): Record<string, unknown> | null {
	const byType = new Map<string, Record<string, unknown>>();
	for (const table of tables) {
		const record = asRecord(table);
		if (record && typeof record.type === 'string') {
			byType.set(record.type, record);
		}
	}
	if (preferred) {
		return byType.get(preferred) ?? null;
	}
	for (const type of TABLE_PREFERENCE) {
		const table = byType.get(type);
		if (table) {
			return table;
		}
	}
	return null;
}

/**
 * Accept either shape a product payload can carry: a raw Printful size-guide
 * body (`{ data|result|bare }` with `size_tables`) or an already-authored
 * `sizeGuide` block (`columns` + `rows`). Both normalize through the same
 * bounds; anything else returns null and the PDP renders no guide.
 */
export function resolveSizeGuideBlock(source: unknown): SizeGuideBlock | null {
	const record = asRecord(source);
	if (!record) {
		return null;
	}
	const nested = asRecord(record.data) ?? asRecord(record.result) ?? record;
	if (nested && Array.isArray(nested.size_tables)) {
		return sizeGuideBlockFromPrintful(source);
	}
	const guide = normalizeSizeGuideSpec(source);
	return guide ? { _type: 'sizeGuide', ...guide } : null;
}

/**
 * Map a Printful size-guide payload to a normalized `sizeGuide` block.
 *
 * @param payload Raw API body (v2 `data`, v1 `result`, or bare size guide).
 * @param options Title override and/or forced table type.
 * @return Block payload, or null when no table has a usable row.
 */
export function sizeGuideBlockFromPrintful(
	payload: unknown,
	options: PrintfulSizeGuideOptions = {}
): SizeGuideBlock | null {
	const guide = unwrap(payload);
	if (!guide || !Array.isArray(guide.size_tables)) {
		return null;
	}

	const table = pickTable(guide.size_tables, options.type);
	if (!table) {
		return null;
	}

	const unit = unitLabel(table.unit);
	const measurements = Array.isArray(table.measurements) ? table.measurements : [];

	// Columns: Printful's own available-size order, else first-appearance order.
	const available = Array.isArray(guide.available_sizes)
		? guide.available_sizes.filter((size): size is string => typeof size === 'string')
		: [];
	const columns: string[] = [];
	const addColumn = (size: unknown): void => {
		if (typeof size === 'string' && size.trim() !== '' && !columns.includes(size)) {
			columns.push(size);
		}
	};
	for (const size of available) {
		addColumn(size);
	}

	const rows: Array<{ label: string; values: string[] }> = [];
	const collected: Array<{ label: string; cells: Record<string, string> }> = [];
	for (const measurement of measurements) {
		const record = asRecord(measurement);
		if (!record || typeof record.type_label !== 'string' || record.type_label.trim() === '') {
			continue;
		}
		const values = Array.isArray(record.values) ? record.values : [];
		const cells: Record<string, string> = {};
		for (const entry of values) {
			const item = asRecord(entry);
			if (!item || typeof item.size !== 'string') {
				continue;
			}
			addColumn(item.size);
			cells[item.size] = measureValue(item);
		}
		const label = unit ? `${record.type_label.trim()} (${unit})` : record.type_label.trim();
		collected.push({ label, cells });
	}

	if (collected.length === 0) {
		return null;
	}
	// Every row is projected onto the FINAL column order: a later measurement can
	// introduce a size the first one did not carry.
	for (const { label, cells } of collected) {
		rows.push({ label, values: columns.map((size) => cells[size] ?? '') });
	}

	const note = printfulText(table.description);
	const imageUrl = typeof table.image_url === 'string' ? table.image_url : '';
	const imageAlt = printfulText(table.image_description);

	const normalized = normalizeSizeGuideSpec({
		title: options.title ?? 'Size guide',
		columns,
		rows,
		note: note || undefined,
		image: imageUrl
			? {
					src: imageUrl,
					alt: imageAlt || 'Size chart',
				}
			: undefined,
	});

	if (!normalized) {
		return null;
	}

	return { _type: 'sizeGuide', ...normalized };
}
