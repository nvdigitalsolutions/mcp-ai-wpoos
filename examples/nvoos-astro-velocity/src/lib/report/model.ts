// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Report model — convert Portable Text into the flat contract
// the PDF renderer consumes.
//
// The PDF renderer must never see Portable Text directly: this module converts
// the same validated blocks the web page renders into a small, flat report
// shape (headings, paragraphs, lists, tables, notes). Charts and calendars
// become tables, which is what a report reader can actually use on paper.
//
// Pure: the only clock read is `buildReportModel`'s `now`, which callers can
// override so tests are deterministic.
// ---------------------------------------------------------------------------

import type { ContentDoc } from '../commerce/types';
import type { PortableTextBlock } from '../content/portable-text';
import { normalizeCalendarSpec } from '../calendar/spec';
import { normalizeChartSpec } from '../charts/spec';
import { normalizeSizeGuideSpec } from '../size-guide/spec';

export type ReportBlock =
	| { kind: 'heading'; level: 2 | 3; text: string }
	| { kind: 'paragraph'; text: string }
	| { kind: 'list'; ordered: boolean; items: string[] }
	| { kind: 'table'; caption?: string; head: string[]; rows: string[][] }
	| { kind: 'note'; text: string };

export interface ReportModel {
	title: string;
	/** ISO timestamp rendered in the header/footer. */
	generatedAt: string;
	/** BCP 47 tag stamped into the PDF metadata (helps screen readers). */
	language?: string;
	blocks: ReportBlock[];
}

const textOf = (value: unknown): string =>
	typeof value === 'string' ? value.trim().replace(/\s+/g, ' ') : '';

/** Inline text of a standard Portable Text block (marks are dropped). */
function inlineText(children: unknown): string {
	if (!Array.isArray(children)) {
		return '';
	}
	return children
		.map((child) =>
			child && typeof child === 'object' ? textOf((child as { text?: unknown }).text) : ''
		)
		.filter(Boolean)
		.join(' ');
}

function formatNumber(value: number | undefined): string {
	if (typeof value !== 'number' || !Number.isFinite(value)) {
		return '';
	}
	return Number.isInteger(value) ? String(value) : String(Math.round(value * 100) / 100);
}

function chartTable(node: unknown): ReportBlock | null {
	const spec = normalizeChartSpec(node);
	if (!spec || spec.series.length === 0) {
		return null;
	}
	const single = spec.series.length === 1;
	const head = single
		? ['', spec.series[0].name]
		: ['', ...spec.series.map((series) => series.name)];
	const rows = spec.labels.map((label, index) => [
		label,
		...spec.series.map((series) => formatNumber(series.values[index])),
	]);
	return {
		kind: 'table',
		caption: spec.title ?? spec.caption,
		head,
		rows,
	};
}

function calendarTable(node: unknown): ReportBlock | null {
	const spec = normalizeCalendarSpec(node);
	if (!spec || spec.events.length === 0) {
		return null;
	}
	return {
		kind: 'table',
		caption: spec.title,
		head: ['Date', 'Time', 'Event', 'Location', 'Status'],
		rows: spec.events.map((event) => [
			event.date,
			[ event.start, event.end ].filter(Boolean).join('–'),
			event.title,
			event.location ?? '',
			event.status ?? '',
		]),
	};
}

/**
 * Convert validated Portable Text into the flat report blocks. Unknown members
 * are skipped rather than guessed at — the schema already rejected anything a
 * page could not render.
 */
export function portableTextToReportBlocks(blocks: readonly PortableTextBlock[]): ReportBlock[] {
	const out: ReportBlock[] = [];

	for (const block of blocks) {
		switch (block._type) {
		case 'block': {
			const text = inlineText(block.children);
			if (!text) {
				break;
			}
			if (block.style === 'h2' || block.style === 'h3') {
				out.push({ kind: 'heading', level: block.style === 'h2' ? 2 : 3, text });
			} else {
				out.push({ kind: 'paragraph', text });
			}
			break;
		}
		case 'hero': {
			if (block.title) {
				out.push({ kind: 'heading', level: 2, text: block.title });
			}
			if (block.lede) {
				out.push({ kind: 'paragraph', text: block.lede });
			}
			break;
		}
		case 'image': {
			out.push({ kind: 'note', text: block.alt ? `[Image: ${block.alt}]` : '[Image]' });
			break;
		}
		case 'gallery': {
			const captions = block.items
				.map((item) => item.caption ?? item.alt)
				.filter(Boolean);
			out.push({ kind: 'note', text: `[Gallery: ${block.items.length} images]` });
			if (captions.length > 0) {
				out.push({ kind: 'list', ordered: false, items: captions });
			}
			break;
		}
		case 'diagram': {
			out.push({
				kind: 'note',
				text: `[Diagram${block.title ? `: ${block.title}` : ''} — see the web version]`,
			});
			break;
		}
		case 'model3d': {
			out.push({ kind: 'note', text: `[3D model: ${block.alt}]` });
			break;
		}
		case 'testimonial': {
			const attribution = block.author ? ` — ${block.author}` : '';
			out.push({ kind: 'paragraph', text: `“${block.quote}”${attribution}` });
			break;
		}
		case 'faq': {
			out.push({ kind: 'paragraph', text: `Q: ${block.question}` });
			out.push({ kind: 'paragraph', text: `A: ${block.answer}` });
			break;
		}
		case 'stat': {
			out.push({ kind: 'paragraph', text: `${block.value} — ${block.label}` });
			break;
		}
		case 'comparison': {
			out.push({
				kind: 'table',
				caption: block.caption,
				head: [ '', ...block.columns ],
				rows: block.rows.map((row) => [ row.label, ...row.values ]),
			});
			break;
		}
		case 'steps': {
			out.push({
				kind: 'list',
				ordered: true,
				items: block.items.map((item) =>
					item.body ? `${item.title} — ${item.body}` : item.title
				),
			});
			break;
		}
		case 'team': {
			out.push({
				kind: 'list',
				ordered: false,
				items: block.people.map((person) =>
					person.role ? `${person.name} — ${person.role}` : person.name
				),
			});
			break;
		}
		case 'tabs': {
			for (const tab of block.tabs) {
				out.push({ kind: 'heading', level: 3, text: tab.title });
				out.push(...portableTextToReportBlocks(tab.blocks));
			}
			break;
		}
		case 'chart': {
			out.push(chartTable(block) ?? { kind: 'note', text: '[Chart omitted: no data]' });
			break;
		}
		case 'calendar': {
			out.push(calendarTable(block) ?? { kind: 'note', text: '[Calendar omitted: no events]' });
			break;
		}
		case 'sizeGuide': {
			const spec = normalizeSizeGuideSpec(block);
			out.push(
				spec
					? {
						kind: 'table',
						caption: spec.title,
						head: [ '', ...spec.columns ],
						rows: spec.rows.map((row) => [ row.label, ...row.values ]),
					  }
					: { kind: 'note', text: '[Size guide omitted: no measurements]' }
			);
			break;
		}
		case 'productGrid': {
			out.push({ kind: 'note', text: `[Live product grid: ${block.ids.length} products]` });
			break;
		}
		case 'promotion': {
			out.push({ kind: 'note', text: '[Live promotion]' });
			break;
		}
		default:
			break;
		}
	}

	return out;
}

/** Split plain text (the legacy HTML path) into paragraph blocks. */
export function plainTextToReportBlocks(text: string): ReportBlock[] {
	return text
		.split(/\n{2,}/)
		.map((part) => part.trim())
		.filter(Boolean)
		.map((part) => ({ kind: 'paragraph', text: part.replace(/\s+/g, ' ') }));
}

/** Assemble the report document from a CMS page and its blocks. */
export function buildReportModel(
	page: Pick<ContentDoc, 'title'>,
	blocks: readonly PortableTextBlock[],
	now: Date = new Date()
): ReportModel {
	return {
		title: textOf(page.title) || 'Report',
		generatedAt: now.toISOString(),
		blocks: portableTextToReportBlocks(blocks),
	};
}

/** Assemble a report from legacy HTML-rendered text. */
export function buildPlainTextReportModel(
	page: Pick<ContentDoc, 'title'>,
	text: string,
	now: Date = new Date()
): ReportModel {
	return {
		title: textOf(page.title) || 'Report',
		generatedAt: now.toISOString(),
		blocks: plainTextToReportBlocks(text),
	};
}
