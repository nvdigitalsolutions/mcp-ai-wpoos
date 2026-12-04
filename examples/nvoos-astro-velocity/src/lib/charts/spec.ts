// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Chart spec normalization — the nvoos-chart v2 data contract,
// reduced to shapes an Astro page can render without a DOM.
//
//   { type, labels, values }                       one unnamed series
//   { type, labels, series: [{ name, values }] }   named series
//   { type, data: { items: [{ label, value }] } }  named rows (pie/donut)
//
// Everything downstream (the SVG renderer, the data table) consumes the
// normalized shape, so the renderer never has to guess at a payload. Unknown
// or empty payloads return null and the component renders a VISIBLE fallback —
// never an empty box (the 107 D3 discipline).
//
// Caps mirror the chart-fence validator: 40 labels, 120 points/series,
// 12 series, 60-char labels, 120-char title.
// ---------------------------------------------------------------------------

export type ChartType =
	| 'bar'
	| 'column'
	| 'line'
	| 'area'
	| 'pie'
	| 'donut'
	| 'sparkline'
	| 'histogram'
	| 'lollipop'
	| 'diverging'
	| 'dumbbell'
	| 'slope'
	| 'waterfall'
	| 'bullet'
	| 'heatmap'
	| 'waffle'
	| 'dial';

export interface ChartSeries {
	name: string;
	values: number[];
}

export interface ChartSpec {
	type: ChartType;
	title?: string;
	caption?: string;
	unit?: string;
	labels: string[];
	series: ChartSeries[];
	mode: 'grouped' | 'stacked' | '100';
	/** bar/column axis: true renders horizontal bars (bar's default). */
	horizontal: boolean;
	/** Render the collapsed data table (SC 1.1.1). Default true. */
	table: boolean;
	/** Bullet-chart target line. */
	target?: number;
	/** Dial/radial maximum (default 100). */
	max?: number;
}

const TYPES = new Set<ChartType>([
	'bar',
	'column',
	'line',
	'area',
	'pie',
	'donut',
	'sparkline',
	'histogram',
	'lollipop',
	'diverging',
	'dumbbell',
	'slope',
	'waterfall',
	'bullet',
	'heatmap',
	'waffle',
	'dial',
]);

const MAX_LABELS = 40;
const MAX_POINTS = 120;
const MAX_SERIES = 12;
const MAX_TITLE = 120;
const MAX_LABEL = 60;

const asNumber = (value: unknown): number | null => {
	if (typeof value === 'number' && Number.isFinite(value)) {
		return value;
	}
	if (typeof value === 'string' && value.trim() !== '') {
		const parsed = Number(value);
		return Number.isFinite(parsed) ? parsed : null;
	}
	return null;
};

const asText = (value: unknown, max: number): string | undefined =>
	typeof value === 'string' && value.trim() !== '' ? value.slice(0, max) : undefined;

const asObject = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

const numericList = (value: unknown): number[] =>
	Array.isArray(value)
		? value
			.slice(0, MAX_POINTS)
			.map(asNumber)
			.filter((point): point is number => point !== null)
		: [];

/** Pad missing labels (`#1`, `#2` …) and truncate to the series length. */
const labelsFor = (labels: unknown, count: number): string[] => {
	const given = Array.isArray(labels)
		? labels.slice(0, MAX_LABELS).map((label) => asText(label, MAX_LABEL) ?? '')
		: [];
	return Array.from({ length: count }, (_, index) => given[index] ?? `#${index + 1}`);
};

/** Cut every series to the shortest length so `values[index]` always exists. */
const alignSeries = (series: ChartSeries[]): ChartSeries[] => {
	const length = Math.min(...series.map((entry) => entry.values.length));
	if (!Number.isFinite(length) || length < 1) {
		return [];
	}
	return series.map((entry) => ({ name: entry.name, values: entry.values.slice(0, length) }));
};

/** The `data.items` form: one `value` per row, or a `values` array per row. */
function seriesFromItems(items: unknown): { labels: string[]; series: ChartSeries[] } | null {
	if (!Array.isArray(items) || items.length === 0) {
		return null;
	}
	const rows = items
		.slice(0, MAX_LABELS)
		.map(asObject)
		.filter((row): row is Record<string, unknown> => row !== null);
	if (rows.length === 0) {
		return null;
	}
	const labels = rows.map((row, index) => asText(row.label, MAX_LABEL) ?? `#${index + 1}`);
	if (rows.every((row) => Array.isArray(row.values))) {
		const width = Math.min(
			MAX_SERIES,
			Math.max(...rows.map((row) => (Array.isArray(row.values) ? row.values.length : 0)))
		);
		const series = Array.from({ length: width }, (_, index) => ({
			name: `Series ${index + 1}`,
			values: rows.map((row) => {
				const values = Array.isArray(row.values) ? row.values : [];
				return asNumber(values[index]) ?? 0;
			}),
		}));
		return { labels, series };
	}
	const values = rows.map((row) => asNumber(row.value));
	if (values.some((value) => value === null)) {
		// A row without a numeric value is not a chart: drop the whole shape.
		return null;
	}
	return { labels, series: [{ name: 'Value', values: values as number[] }] };
}

/** Compact bound label for a histogram bin edge. */
const edge = (value: number): string => String(Number(value.toFixed(2)));

/**
 * Bin a distribution into column counts (the `histogram` type).
 *
 * Bin count follows the square-root rule, capped at 12 so the static SVG axis
 * stays readable. A constant series collapses to one bin carrying the count.
 */
function histogramBins(values: number[]): { labels: string[]; series: ChartSeries[] } | null {
	const finite = values.filter((value) => Number.isFinite(value));
	if (finite.length < 2) {
		return null;
	}
	const min = Math.min(...finite);
	const max = Math.max(...finite);
	if (min === max) {
		return { labels: [edge(min)], series: [{ name: 'Count', values: [finite.length] }] };
	}
	const bins = Math.min(12, Math.max(2, Math.ceil(Math.sqrt(finite.length))));
	const step = (max - min) / bins;
	const counts = new Array<number>(bins).fill(0);
	for (const value of finite) {
		counts[Math.min(bins - 1, Math.floor((value - min) / step))] += 1;
	}
	const labels = counts.map((_, index) => {
		const from = min + index * step;
		const to = index === bins - 1 ? max : min + (index + 1) * step;
		return `${edge(from)}\u2013${edge(to)}`;
	});
	return { labels, series: [{ name: 'Count', values: counts }] };
}

/**
 * Normalize any accepted payload into a renderable spec, or null.
 * Pure and deterministic (no Date/Math.random) so SSR and tests agree.
 */
export function normalizeChartSpec(input: unknown): ChartSpec | null {
	const source = asObject(input);
	if (!source) {
		return null;
	}
	const rawType = typeof source.type === 'string' ? source.type : 'bar';
	const type = (TYPES.has(rawType as ChartType) ? rawType : 'bar') as ChartType;

	let labels: string[] = [];
	let series: ChartSeries[] = [];

	const itemShape = seriesFromItems(asObject(source.data)?.items);
	if (itemShape) {
		labels = itemShape.labels;
		series = itemShape.series;
	} else if (Array.isArray(source.series) && source.series.length > 0) {
		series = source.series
			.slice(0, MAX_SERIES)
			.map(asObject)
			.filter((entry): entry is Record<string, unknown> => entry !== null)
			.map((entry, index) => ({
				name: asText(entry.name, MAX_LABEL) ?? `Series ${index + 1}`,
				values: numericList(entry.values),
			}));
		labels = labelsFor(source.labels, series[0]?.values.length ?? 0);
	} else {
		const values = numericList(source.values);
		if (values.length > 0) {
			series = [{ name: asText(source.valueLabel, MAX_LABEL) ?? 'Value', values }];
			labels = labelsFor(source.labels, values.length);
		}
	}

	series = alignSeries(series.filter((entry) => entry.values.length > 0));
	if (series.length === 0 || labels.length === 0) {
		return null;
	}
	labels = labels.slice(0, series[0].values.length);

	// Ranking order: sort rows by the first series, keeping every series aligned.
	const sort = source.sort === 'asc' || source.sort === 'desc' ? source.sort : null;
	if (sort) {
		const order = labels
			.map((_, index) => index)
			.sort((a, b) => {
				const delta = series[0].values[a] - series[0].values[b];
				return sort === 'desc' ? -delta : delta;
			});
		labels = order.map((index) => labels[index]);
		series = series.map((entry) => ({
			name: entry.name,
			values: order.map((index) => entry.values[index]),
		}));
	}

	const mode =
		source.mode === 'stacked' || source.mode === '100'
			? source.mode
			: ('grouped' as const);
	const direction =
		source.direction === 'horizontal' || source.direction === 'vertical'
			? source.direction
			: null;
	const horizontal =
		type === 'bar' || type === 'diverging'
			? direction !== 'vertical'
			: type === 'column'
				? direction === 'horizontal'
				: false;

	// Distribution: the histogram type bins the first series instead of plotting
	// it as a series (the client renderer does the same).
	if (type === 'histogram') {
		const binned = histogramBins(series[0].values);
		if (!binned) {
			return null;
		}
		labels = binned.labels;
		series = binned.series;
	}

	// Two-series shapes cannot be inferred from one series.
	if (type === 'dumbbell' || type === 'slope') {
		if (series.length < 2) {
			return null;
		}
		series = series.slice(0, 2);
	}
	// A heatmap needs at least two columns (labelled rows × series columns).
	if (type === 'heatmap' && series.length < 2) {
		return null;
	}
	// A dial is one value against an explicit maximum.
	if (type === 'dial') {
		series = [{ name: series[0].name, values: [series[0].values[0]] }];
		labels = [labels[0]];
	}

	const target = asNumber(source.target);
	const max = asNumber(source.max);

	if (type === 'pie' || type === 'donut') {
		const values = series[0].values.map((value) => Math.max(0, value));
		const rows = labels
			.map((label, index) => ({ label, value: values[index] }))
			.filter((row) => row.value > 0)
			.sort((a, b) => b.value - a.value);
		if (rows.length === 0) {
			return null;
		}
		// 2-6 slices read best; keep the top 7 and aggregate the tail.
		const kept = rows.length > 8 ? rows.slice(0, 7) : rows;
		if (rows.length > 8) {
			kept.push({ label: 'Other', value: rows.slice(7).reduce((sum, row) => sum + row.value, 0) });
		}
		return {
			type,
			title: asText(source.title, MAX_TITLE),
			caption: asText(source.caption, 200),
			unit: asText(source.unit, 60),
			labels: kept.map((row) => row.label),
			series: [
				{
					name: asText(source.valueLabel, MAX_LABEL) ?? 'Value',
					values: kept.map((row) => row.value),
				},
			],
			mode: 'grouped',
			horizontal: false,
			table: source.table !== false,
			target: target ?? undefined,
			max: max ?? undefined,
		};
	}

	return {
		type,
		title: asText(source.title, MAX_TITLE),
		caption: asText(source.caption, 200),
		unit: asText(source.unit, 60),
		labels,
		series,
		mode,
		horizontal,
		table: source.table !== false,
		target: target ?? undefined,
		max: max ?? undefined,
	};
}
