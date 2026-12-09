// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Product report model — the PDP spec sheet as PDF blocks.
//
// A product is not Portable Text: the sheet assembles from the price, the
// sanitized description, the variant matrix and the POD size guide, in that
// order. Kept out of the route so the block order, labels and stock wording
// are unit-testable without a PDF renderer or a CMS.
// ---------------------------------------------------------------------------

import { formatPrice } from '../commerce/money';
import type { Product } from '../commerce/types';
import { variantLabel } from '../commerce/variants';
import type { SizeGuideSpec } from '../size-guide/spec';
import {
	plainTextToReportBlocks,
	type ReportBlock,
	type ReportModel,
} from './model';

export interface ProductReportOptions {
	/** Plain-text description (already sanitized + HTML-stripped by the route). */
	descriptionText?: string;
	/** Normalized POD size guide, when the product carries one. */
	sizeGuide?: SizeGuideSpec | null;
	/** BCP 47 tag stamped into the PDF metadata (default `en`). */
	language?: string;
	/** Deterministic clock for tests. */
	now?: Date;
}

/** `null` stock means untracked (always sellable), 0 means sold out. */
function stockLabel(stock: number | null): string {
	if (stock === null) {
		return 'In stock';
	}
	return stock > 0 ? String(stock) : 'Sold out';
}

/**
 * Assemble the product spec sheet.
 *
 * Every block is plain text or a real table, so the PDF stays a share/print
 * artifact of the same facts the PDP shows — never a screenshot.
 */
export function buildProductReportModel(
	product: Product,
	options: ProductReportOptions = {}
): ReportModel {
	const blocks: ReportBlock[] = [
		{ kind: 'paragraph', text: formatPrice(product.price) },
	];

	const description = (options.descriptionText ?? '').trim();
	if (description) {
		blocks.push(...plainTextToReportBlocks(description));
	}

	const variants = product.variants ?? [];
	if (variants.length > 0) {
		blocks.push({
			kind: 'table',
			caption: 'Variants',
			head: ['Variant', 'SKU', 'Price', 'Stock'],
			rows: variants.map((variant) => [
				variantLabel(variant),
				variant.sku,
				formatPrice(variant.price),
				stockLabel(variant.stock),
			]),
		});
	}

	if (options.sizeGuide) {
		const guide = options.sizeGuide;
		blocks.push({ kind: 'heading', level: 2, text: guide.title });
		blocks.push({
			kind: 'table',
			head: ['Measurement', ...guide.columns],
			rows: guide.rows.map((row) => [row.label, ...row.values]),
		});
		if (guide.note) {
			blocks.push({ kind: 'note', text: guide.note });
		}
	}

	return {
		title: product.name || 'Product',
		generatedAt: (options.now ?? new Date()).toISOString(),
		language: options.language ?? 'en',
		blocks,
	};
}
