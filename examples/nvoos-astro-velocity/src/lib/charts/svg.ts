// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Static SVG chart renderer — theme-aware charts with no DOM,
// client JS or chart dependency.
//
// Emits a self-contained <svg> string from a normalized ChartSpec. Colors are
// ADS-token references with safe fallbacks, so the chart follows the theme and
// still renders when a token is absent. Every label is escaped at the boundary;
// the caller renders the accessible data table, not this module.
//
// Supported: bar/column (grouped, stacked, 100%), line, area, pie, donut,
// sparkline, histogram, lollipop, diverging, dumbbell, slope, waterfall,
// bullet, heatmap, waffle and dial — the static subset that covers ranking,
// trend, composition, distribution and single-value report needs. Exotic
// chart families stay in the chat renderer.
// ---------------------------------------------------------------------------

import type { ChartSpec } from './spec.ts';

const PALETTE = ['#0f6b4f', '#2563eb', '#d97706', '#7c3aed', '#db2777', '#0891b2'];
const LINE_COLOR = 'var(--nv-line, #e5e7eb)';
const STRONG_LINE = 'var(--nv-line-strong, #9ca3af)';
const MUTED_INK = 'var(--nv-muted, #6b7280)';

const escapeXml = (value: string): string =>
	value.replace(
		/[&<>"']/g,
		(character) =>
			({
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#39;',
			})[character] ?? character
	);

const formatNumber = (value: number): string =>
	new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(value);

const colorAt = (index: number): string =>
	`var(--nv-chart-${(index % 6) + 1}, ${PALETTE[index % PALETTE.length]})`;

/** A 1/2/5 × 10ⁿ tick step that covers [min, max] in ~4 intervals. */
function niceScale(min: number, max: number): { min: number; max: number; ticks: number[] } {
	const span = max - min || 1;
	const rawStep = span / 4;
	const magnitude = 10 ** Math.floor(Math.log10(rawStep));
	const normalized = rawStep / magnitude;
	const step =
		(normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10) * magnitude;
	const lower = Math.floor(min / step) * step;
	const upper = Math.ceil(max / step) * step;
	const ticks: number[] = [];
	for (let value = lower; value <= upper + step / 2; value += step) {
		ticks.push(Number(value.toFixed(10)));
	}
	return { min: lower, max: upper, ticks };
}

const truncate = (value: string, max: number): string =>
	value.length > max ? `${value.slice(0, max - 1)}…` : value;

function svgOpen(spec: ChartSpec, width: number, height: number): string {
	const label = spec.title ?? `${spec.type.charAt(0).toUpperCase()}${spec.type.slice(1)} chart`;
	return [
		`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}"`,
		` role="img" aria-label="${escapeXml(label)}" preserveAspectRatio="xMidYMid meet" class="chart__svg">`,
		spec.title ? `<title>${escapeXml(spec.title)}</title>` : '',
	].join('');
}

/** Horizontal or vertical axes chart (bar, column, line, area). */
function renderAxes(spec: ChartSpec): string {
	const W = 720;
	const H = 420;
	const horizontal = spec.horizontal;
	const grouped = spec.mode === 'grouped';
	const percent = spec.mode === '100';
	const margin = horizontal
		? { top: spec.series.length > 1 ? 40 : 24, right: 28, bottom: 40, left: 140 }
		: { top: spec.series.length > 1 ? 40 : 24, right: 20, bottom: 68, left: 68 };
	const plotW = W - margin.left - margin.right;
	const plotH = H - margin.top - margin.bottom;
	const count = spec.labels.length;
	const allValues = spec.series.flatMap((entry) => entry.values);
	const rawMin = Math.min(0, ...allValues);
	const rawMax = Math.max(0, ...allValues);
	const scale = percent
		? { min: 0, max: 100, ticks: [0, 25, 50, 75, 100] }
		: niceScale(rawMin, rawMax);
	const span = scale.max - scale.min || 1;

	const valueToPx = (value: number): number => {
		const ratio = (value - scale.min) / span;
		return horizontal ? margin.left + ratio * plotW : margin.top + plotH - ratio * plotH;
	};
	const zero = valueToPx(0);

	const parts: string[] = [svgOpen(spec, W, H)];

	// Legend for multi-series charts.
	if (spec.series.length > 1) {
		spec.series.forEach((entry, index) => {
			const x = margin.left + index * 150;
			parts.push(
				`<rect x="${x}" y="14" width="12" height="12" rx="2" fill="${colorAt(index)}"/>`,
				`<text x="${x + 18}" y="24" font-size="12" fill="${MUTED_INK}">${escapeXml(truncate(entry.name, 20))}</text>`
			);
		});
	}

	// Gridlines + value ticks.
	for (const tick of scale.ticks) {
		const px = valueToPx(tick);
		if (horizontal) {
			parts.push(
				`<line x1="${px}" y1="${margin.top}" x2="${px}" y2="${margin.top + plotH}" stroke="${LINE_COLOR}" stroke-width="1"/>`,
				`<text x="${px}" y="${margin.top + plotH + 20}" font-size="12" text-anchor="middle" fill="${MUTED_INK}">${escapeXml(`${formatNumber(tick)}${percent ? '%' : (spec.unit ?? '')}`)}</text>`
			);
		} else {
			parts.push(
				`<line x1="${margin.left}" y1="${px}" x2="${margin.left + plotW}" y2="${px}" stroke="${LINE_COLOR}" stroke-width="1"/>`,
				`<text x="${margin.left - 8}" y="${px + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(`${formatNumber(tick)}${percent ? '%' : (spec.unit ?? '')}`)}</text>`
			);
		}
	}

	// Zero baseline (stronger than the grid when the domain is mixed).
	if (scale.min < 0 && scale.max > 0) {
		parts.push(
			horizontal
				? `<line x1="${zero}" y1="${margin.top}" x2="${zero}" y2="${margin.top + plotH}" stroke="${STRONG_LINE}" stroke-width="1.5"/>`
				: `<line x1="${margin.left}" y1="${zero}" x2="${margin.left + plotW}" y2="${zero}" stroke="${STRONG_LINE}" stroke-width="1.5"/>`
		);
	}

	// Category labels (thinned when a dense axis would overlap).
	const rotate = !horizontal && (count > 6 || spec.labels.some((label) => label.length > 8));
	const labelStep = Math.ceil(count / 20);
	spec.labels.forEach((label, index) => {
		if (index % labelStep !== 0 && index !== count - 1) {
			return;
		}
		if (horizontal) {
			const bandH = plotH / count;
			const y = margin.top + bandH * (index + 0.5);
			parts.push(
				`<text x="${margin.left - 10}" y="${y + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 20))}</text>`
			);
		} else {
			const bandW = plotW / count;
			const x = margin.left + bandW * (index + 0.5);
			if (rotate) {
				parts.push(
					`<text transform="translate(${x}, ${margin.top + plotH + 18}) rotate(-35)" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 22))}</text>`
				);
			} else {
				parts.push(
					`<text x="${x}" y="${margin.top + plotH + 22}" font-size="12" text-anchor="middle" fill="${MUTED_INK}">${escapeXml(truncate(label, 16))}</text>`
				);
			}
		}
	});

	const drawBars = (): void => {
		const band = (horizontal ? plotH : plotW) / count;
		const thickness = (band * 0.72) / (grouped ? spec.series.length : 1);
		// Running stacks, one per label, for stacked / 100% modes.
		const positive = new Array(count).fill(0);
		const negative = new Array(count).fill(0);
		const totals = spec.labels.map((_, index) =>
			Math.max(
				1,
				spec.series.reduce((sum, entry) => sum + Math.max(0, entry.values[index]), 0)
			)
		);

		spec.series.forEach((entry, seriesIndex) => {
			entry.values.forEach((rawValue, index) => {
				const value = percent ? (Math.max(0, rawValue) / totals[index]) * 100 : rawValue;
				if (value === 0) {
					return;
				}
				const bandStart = horizontal ? margin.top + band * index : margin.left + band * index;
				const origin = valueToPx(0);
				const tip = valueToPx(value);
				const title = `<title>${escapeXml(`${entry.name}: ${formatNumber(rawValue)}${spec.unit ?? ''}`)}</title>`;
				if (grouped) {
					const slot = bandStart + band * 0.14 + thickness * seriesIndex;
					if (horizontal) {
						parts.push(
							`<rect x="${Math.min(origin, tip)}" y="${slot}" width="${Math.abs(tip - origin)}" height="${Math.max(1, thickness - 2)}" rx="2" fill="${colorAt(seriesIndex)}">${title}</rect>`
						);
					} else {
						parts.push(
							`<rect x="${slot}" y="${Math.min(origin, tip)}" width="${Math.max(1, thickness - 2)}" height="${Math.abs(tip - origin)}" rx="2" fill="${colorAt(seriesIndex)}">${title}</rect>`
						);
					}
				} else {
					// Stacked: positive values grow up/right, negatives down/left.
					const from = value >= 0 ? positive[index] : negative[index];
					const to = from + value;
					if (value >= 0) {
						positive[index] = to;
					} else {
						negative[index] = to;
					}
					const axisStart = valueToPx(from);
					const axisEnd = valueToPx(to);
					if (horizontal) {
						parts.push(
							`<rect x="${Math.min(axisStart, axisEnd)}" y="${bandStart + band * 0.14}" width="${Math.abs(axisEnd - axisStart)}" height="${Math.max(1, band * 0.72)}" fill="${colorAt(seriesIndex)}">${title}</rect>`
						);
					} else {
						parts.push(
							`<rect x="${bandStart + band * 0.14}" y="${Math.min(axisStart, axisEnd)}" width="${Math.max(1, band * 0.72)}" height="${Math.abs(axisEnd - axisStart)}" fill="${colorAt(seriesIndex)}">${title}</rect>`
						);
					}
				}
			});
		});
	};

	const drawLines = (): void => {
		const band = plotW / count;
		const xAt = (index: number): number => margin.left + band * (index + 0.5);
		const zeroY = valueToPx(0);
		spec.series.forEach((entry, seriesIndex) => {
			const points = entry.values.map((value, index) => `${xAt(index)},${valueToPx(value)}`);
			if (spec.type === 'area') {
				parts.push(
					`<path d="M ${xAt(0)} ${zeroY} L ${points.join(' L ')} L ${xAt(entry.values.length - 1)} ${zeroY} Z" fill="${colorAt(seriesIndex)}" fill-opacity="0.18"/>`
				);
			}
			parts.push(
				`<polyline points="${points.join(' ')}" fill="none" stroke="${colorAt(seriesIndex)}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>`
			);
			if (count <= 40) {
				entry.values.forEach((value, index) => {
					parts.push(
						`<circle cx="${xAt(index)}" cy="${valueToPx(value)}" r="3" fill="${colorAt(seriesIndex)}"><title>${escapeXml(`${entry.name} · ${spec.labels[index]}: ${formatNumber(value)}${spec.unit ?? ''}`)}</title></circle>`
					);
				});
			}
		});
	};

	if (spec.type === 'line' || spec.type === 'area') {
		drawLines();
	} else {
		drawBars();
	}

	parts.push('</svg>');
	return parts.join('');
}

function arcPath(
	cx: number,
	cy: number,
	outer: number,
	inner: number,
	start: number,
	end: number
): string {
	const x1 = cx + outer * Math.cos(start);
	const y1 = cy + outer * Math.sin(start);
	const x2 = cx + outer * Math.cos(end);
	const y2 = cy + outer * Math.sin(end);
	const large = end - start > Math.PI ? 1 : 0;
	if (inner === 0) {
		return `M ${cx} ${cy} L ${x1} ${y1} A ${outer} ${outer} 0 ${large} 1 ${x2} ${y2} Z`;
	}
	const ix2 = cx + inner * Math.cos(end);
	const iy2 = cy + inner * Math.sin(end);
	const ix1 = cx + inner * Math.cos(start);
	const iy1 = cy + inner * Math.sin(start);
	return `M ${x1} ${y1} A ${outer} ${outer} 0 ${large} 1 ${x2} ${y2} L ${ix2} ${iy2} A ${inner} ${inner} 0 ${large} 0 ${ix1} ${iy1} Z`;
}

function renderPie(spec: ChartSpec): string {
	const W = 720;
	const H = 360;
	const cx = 190;
	const cy = 180;
	const outer = 140;
	const inner = spec.type === 'donut' ? 82 : 0;
	const values = spec.series[0].values;
	const total = values.reduce((sum, value) => sum + value, 0) || 1;
	const parts: string[] = [svgOpen(spec, W, H)];

	if (values.length === 1) {
		parts.push(
			spec.type === 'donut'
				? `<circle cx="${cx}" cy="${cy}" r="${(outer + inner) / 2}" fill="none" stroke="${colorAt(0)}" stroke-width="${outer - inner}"/>`
				: `<circle cx="${cx}" cy="${cy}" r="${outer}" fill="${colorAt(0)}"/>`
		);
	} else {
		let start = -Math.PI / 2;
		values.forEach((value, index) => {
			const end = start + (value / total) * Math.PI * 2;
			parts.push(
				`<path d="${arcPath(cx, cy, outer, inner, start, end)}" fill="${colorAt(index)}" stroke="var(--nv-surface, #fff)" stroke-width="2"><title>${escapeXml(`${spec.labels[index]}: ${formatNumber(value)}${spec.unit ?? ''}`)}</title></path>`
			);
			start = end;
		});
	}

	if (spec.type === 'donut') {
		parts.push(
			`<text x="${cx}" y="${cy - 2}" text-anchor="middle" font-size="26" font-weight="700" fill="var(--nv-ink, #111827)">${escapeXml(`${formatNumber(total)}${spec.unit ?? ''}`)}</text>`,
			`<text x="${cx}" y="${cy + 20}" text-anchor="middle" font-size="12" fill="${MUTED_INK}">Total</text>`
		);
	}

	const rowHeight = 26;
	const legendX = 380;
	const legendY = cy - (values.length * rowHeight) / 2;
	values.forEach((value, index) => {
		const y = legendY + index * rowHeight;
		const percent = Math.round((value / total) * 100);
		parts.push(
			`<rect x="${legendX}" y="${y - 11}" width="12" height="12" rx="2" fill="${colorAt(index)}"/>`,
			`<text x="${legendX + 20}" y="${y}" font-size="13" fill="var(--nv-ink, #111827)">${escapeXml(truncate(spec.labels[index], 28))}</text>`,
			`<text x="${W - 24}" y="${y}" font-size="13" text-anchor="end" fill="${MUTED_INK}">${escapeXml(`${formatNumber(value)}${spec.unit ?? ''} · ${percent}%`)}</text>`
		);
	});

	parts.push('</svg>');
	return parts.join('');
}

function renderSparkline(spec: ChartSpec): string {
	const W = 720;
	const H = 120;
	const margin = 10;
	const values = spec.series[0].values;
	const min = Math.min(...values);
	const max = Math.max(...values);
	const span = max - min || 1;
	const xAt = (index: number): number =>
		values.length === 1
			? W / 2
			: margin + (index / (values.length - 1)) * (W - margin * 2);
	const yAt = (value: number): number =>
		margin + (1 - (value - min) / span) * (H - margin * 2);
	const points = values.map((value, index) => `${xAt(index)},${yAt(value)}`).join(' ');
	const parts: string[] = [
		svgOpen(spec, W, H),
		`<polyline points="${points}" fill="none" stroke="${colorAt(0)}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>`,
	];
	const last = values.length - 1;
	parts.push(
		`<circle cx="${xAt(last)}" cy="${yAt(values[last])}" r="3.5" fill="${colorAt(0)}"><title>${escapeXml(`${spec.labels[last]}: ${formatNumber(values[last])}${spec.unit ?? ''}`)}</title></circle>`,
		'</svg>'
	);
	return parts.join('');
}

/** Shared row geometry for the horizontal report charts. */
interface RowGeometry {
	W: number;
	H: number;
	left: number;
	top: number;
	plotW: number;
	plotH: number;
	band: number;
}

function rowGeometry(rows: number): RowGeometry {
	const W = 720;
	const top = 24;
	const bottom = 40;
	const left = 140;
	const H = Math.max(240, top + bottom + rows * 34);
	const plotW = W - left - 56;
	const plotH = H - top - bottom;
	return { W, H, left, top, plotW, plotH, band: plotH / Math.max(1, rows) };
}

function linearX(values: number[], left: number, width: number): (value: number) => number {
	const min = Math.min(...values);
	const max = Math.max(...values);
	const span = max - min || 1;
	return (value: number) => left + ((value - min) / span) * width;
}

/** Horizontal ranking with a stem + dot per row. */
function renderLollipop(spec: ChartSpec): string {
	const series = spec.series[0];
	const geo = rowGeometry(spec.labels.length);
	const values = [0, ...series.values];
	const xAt = linearX(values, geo.left + 8, geo.plotW - 16);
	const zero = xAt(0);
	const parts: string[] = [
		svgOpen(spec, geo.W, geo.H),
		`<line x1="${zero}" y1="${geo.top}" x2="${zero}" y2="${geo.top + geo.plotH}" stroke="${STRONG_LINE}" stroke-width="1"/>`,
	];
	spec.labels.forEach((label, index) => {
		const value = series.values[index];
		const y = geo.top + geo.band * (index + 0.5);
		const tip = xAt(value);
		parts.push(
			`<line x1="${zero}" y1="${y}" x2="${tip}" y2="${y}" stroke="${colorAt(0)}" stroke-width="2.5" stroke-linecap="round"/>`,
			`<circle cx="${tip}" cy="${y}" r="5" fill="${colorAt(0)}"><title>${escapeXml(`${label}: ${formatNumber(value)}${spec.unit ?? ''}`)}</title></circle>`,
			`<text x="${geo.left - 10}" y="${y + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 22))}</text>`
		);
	});
	parts.push('</svg>');
	return parts.join('');
}

/** Cumulative build-up/break-down: deltas from the first series. */
function renderWaterfall(spec: ChartSpec): string {
	const W = 720;
	const H = 420;
	const margin = { top: 24, right: 24, bottom: 68, left: 68 };
	const plotW = W - margin.left - margin.right;
	const plotH = H - margin.top - margin.bottom;
	const values = spec.series[0].values;
	const running: number[] = [];
	let total = 0;
	for (const value of values) {
		total += value;
		running.push(total);
	}
	const scale = niceScale(Math.min(0, ...running), Math.max(0, ...running));
	const span = scale.max - scale.min || 1;
	const yAt = (value: number): number => margin.top + plotH - ((value - scale.min) / span) * plotH;
	const band = plotW / values.length;
	const barW = Math.min(48, band * 0.6);
	const parts: string[] = [svgOpen(spec, W, H)];

	for (const tick of scale.ticks) {
		const y = yAt(tick);
		parts.push(
			`<line x1="${margin.left}" y1="${y}" x2="${margin.left + plotW}" y2="${y}" stroke="${LINE_COLOR}" stroke-width="1"/>`,
			`<text x="${margin.left - 8}" y="${y + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(`${formatNumber(tick)}${spec.unit ?? ''}`)}</text>`
		);
	}

	let previous = 0;
	values.forEach((value, index) => {
		const next = previous + value;
		const y1 = yAt(previous);
		const y2 = yAt(next);
		const x = margin.left + band * (index + 0.5) - barW / 2;
		parts.push(
			`<rect x="${x}" y="${Math.min(y1, y2)}" width="${barW}" height="${Math.max(1, Math.abs(y2 - y1))}" rx="2" fill="${value >= 0 ? colorAt(0) : colorAt(4)}"><title>${escapeXml(`${spec.labels[index]}: ${value >= 0 ? '+' : ''}${formatNumber(value)}${spec.unit ?? ''} \u2192 ${formatNumber(next)}${spec.unit ?? ''}`)}</title></rect>`
		);
		if (index < values.length - 1) {
			const xEnd = margin.left + band * (index + 1.5) - barW / 2;
			parts.push(
				`<line x1="${x + barW}" y1="${y2}" x2="${xEnd}" y2="${y2}" stroke="${STRONG_LINE}" stroke-width="1" stroke-dasharray="4 3"/>`
			);
		}
		parts.push(
			`<text transform="translate(${margin.left + band * (index + 0.5)}, ${margin.top + plotH + 20}) rotate(-35)" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(spec.labels[index], 22))}</text>`
		);
		previous = next;
	});

	parts.push('</svg>');
	return parts.join('');
}

/** Before/after pairs: two series joined by a connector per row. */
function renderSlope(spec: ChartSpec): string {
	const W = 720;
	const H = 420;
	const margin = { top: 40, right: 64, bottom: 56, left: 64 };
	const plotW = W - margin.left - margin.right;
	const plotH = H - margin.top - margin.bottom;
	const before = spec.series[0].values;
	const after = spec.series[1].values;
	const scale = niceScale(Math.min(...before, ...after), Math.max(...before, ...after));
	const span = scale.max - scale.min || 1;
	const yAt = (value: number): number => margin.top + plotH - ((value - scale.min) / span) * plotH;
	const xBefore = margin.left + plotW * 0.12;
	const xAfter = margin.left + plotW * 0.88;
	const parts: string[] = [svgOpen(spec, W, H)];

	spec.labels.forEach((label, index) => {
		const color = colorAt(index);
		const y1 = yAt(before[index]);
		const y2 = yAt(after[index]);
		parts.push(
			`<line x1="${xBefore}" y1="${y1}" x2="${xAfter}" y2="${y2}" stroke="${color}" stroke-width="2" stroke-opacity="0.8"><title>${escapeXml(`${label}: ${formatNumber(before[index])} \u2192 ${formatNumber(after[index])}${spec.unit ?? ''}`)}</title></line>`,
			`<circle cx="${xBefore}" cy="${y1}" r="4" fill="${color}"/>`,
			`<circle cx="${xAfter}" cy="${y2}" r="4" fill="${color}"/>`
		);
	});

	parts.push(
		`<text x="${xBefore}" y="${H - 22}" font-size="13" text-anchor="middle" fill="${MUTED_INK}">${escapeXml(truncate(spec.series[0].name, 24))}</text>`,
		`<text x="${xAfter}" y="${H - 22}" font-size="13" text-anchor="middle" fill="${MUTED_INK}">${escapeXml(truncate(spec.series[1].name, 24))}</text>`,
		'</svg>'
	);
	return parts.join('');
}

/** Start/end range per row: two dots joined by a line. */
function renderDumbbell(spec: ChartSpec): string {
	const geo = rowGeometry(spec.labels.length);
	const start = spec.series[0].values;
	const end = spec.series[1].values;
	const xAt = linearX([...start, ...end], geo.left + 8, geo.plotW - 16);
	const parts: string[] = [svgOpen(spec, geo.W, geo.H)];

	parts.push(
		`<rect x="${geo.left}" y="14" width="12" height="12" rx="2" fill="${colorAt(0)}"/>`,
		`<text x="${geo.left + 18}" y="24" font-size="12" fill="${MUTED_INK}">${escapeXml(truncate(spec.series[0].name, 20))}</text>`,
		`<rect x="${geo.left + 150}" y="14" width="12" height="12" rx="2" fill="${colorAt(1)}"/>`,
		`<text x="${geo.left + 168}" y="24" font-size="12" fill="${MUTED_INK}">${escapeXml(truncate(spec.series[1].name, 20))}</text>`
	);

	spec.labels.forEach((label, index) => {
		const y = geo.top + geo.band * (index + 0.5);
		const x1 = xAt(start[index]);
		const x2 = xAt(end[index]);
		parts.push(
			`<line x1="${Math.min(x1, x2)}" y1="${y}" x2="${Math.max(x1, x2)}" y2="${y}" stroke="${STRONG_LINE}" stroke-width="2"><title>${escapeXml(`${label}: ${formatNumber(start[index])} \u2192 ${formatNumber(end[index])}${spec.unit ?? ''}`)}</title></line>`,
			`<circle cx="${x1}" cy="${y}" r="5" fill="${colorAt(0)}"/>`,
			`<circle cx="${x2}" cy="${y}" r="5" fill="${colorAt(1)}"/>`,
			`<text x="${geo.left - 10}" y="${y + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 22))}</text>`
		);
	});

	parts.push('</svg>');
	return parts.join('');
}

/** Value bar against a target line (one row per label). */
function renderBullet(spec: ChartSpec): string {
	const rows = spec.labels.length;
	const W = 720;
	const top = 24;
	const left = 140;
	const band = 44;
	const H = Math.max(160, top + rows * band + 24);
	const plotW = W - left - 64;
	const values = spec.series[0].values.map((value) => Math.max(0, value));
	const max = Math.max(...values, spec.target ?? 0, 1);
	const xAt = (value: number): number => left + (value / max) * plotW;
	const parts: string[] = [svgOpen(spec, W, H)];

	spec.labels.forEach((label, index) => {
		const y = top + band * index + band / 2;
		const value = values[index];
		parts.push(
			`<rect x="${left}" y="${y - 10}" width="${plotW}" height="20" rx="3" fill="${LINE_COLOR}"/>`,
			`<rect x="${left}" y="${y - 8}" width="${Math.max(1, xAt(value) - left)}" height="16" rx="2" fill="${colorAt(0)}"><title>${escapeXml(`${label}: ${formatNumber(value)}${spec.unit ?? ''}`)}</title></rect>`,
			`<text x="${left - 10}" y="${y + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 22))}</text>`,
			`<text x="${Math.min(W - 8, xAt(value) + 8)}" y="${y + 4}" font-size="12" fill="${MUTED_INK}">${escapeXml(`${formatNumber(value)}${spec.unit ?? ''}`)}</text>`
		);
		if (typeof spec.target === 'number') {
			const tx = xAt(Math.max(0, spec.target));
			parts.push(
				`<line x1="${tx}" y1="${y - 14}" x2="${tx}" y2="${y + 14}" stroke="${STRONG_LINE}" stroke-width="2.5"><title>${escapeXml(`Target: ${formatNumber(spec.target)}${spec.unit ?? ''}`)}</title></line>`
			);
		}
	});

	parts.push('</svg>');
	return parts.join('');
}

/** Matrix: labels are rows, series are columns, fill opacity is magnitude. */
function renderHeatmap(spec: ChartSpec): string {
	const left = 140;
	const top = 48;
	const right = 24;
	const bottom = 24;
	const rows = spec.labels.length;
	const cols = spec.series.length;
	const cellH = 30;
	const W = 720;
	const cellW = (W - left - right) / cols;
	const H = top + rows * cellH + bottom;
	const all = spec.series.flatMap((entry) => entry.values);
	const min = Math.min(...all);
	const max = Math.max(...all);
	const span = max - min || 1;
	const parts: string[] = [svgOpen(spec, W, H)];

	spec.series.forEach((entry, column) => {
		parts.push(
			`<text x="${left + cellW * (column + 0.5)}" y="${top - 12}" font-size="12" text-anchor="middle" fill="${MUTED_INK}">${escapeXml(truncate(entry.name, 14))}</text>`
		);
	});

	spec.labels.forEach((label, row) => {
		const y = top + row * cellH;
		parts.push(
			`<text x="${left - 10}" y="${y + cellH / 2 + 4}" font-size="12" text-anchor="end" fill="${MUTED_INK}">${escapeXml(truncate(label, 22))}</text>`
		);
		spec.series.forEach((entry, column) => {
			const value = entry.values[row];
			const ratio = (value - min) / span;
			const x = left + column * cellW;
			const textFill = ratio > 0.55 ? '#ffffff' : 'var(--nv-ink, #111827)';
			parts.push(
				`<rect x="${x + 1}" y="${y + 1}" width="${cellW - 2}" height="${cellH - 2}" rx="3" fill="${colorAt(column)}" fill-opacity="${(0.12 + 0.88 * ratio).toFixed(2)}"><title>${escapeXml(`${label} \u00b7 ${entry.name}: ${formatNumber(value)}${spec.unit ?? ''}`)}</title></rect>`
			);
			if (rows <= 20 && cellW >= 46) {
				parts.push(
					`<text x="${x + cellW / 2}" y="${y + cellH / 2 + 4}" font-size="11" text-anchor="middle" fill="${textFill}">${escapeXml(formatNumber(value))}</text>`
				);
			}
		});
	});

	parts.push('</svg>');
	return parts.join('');
}

/** Part-to-whole as 100 unit cells (1 cell = 1%). */
function renderWaffle(spec: ChartSpec): string {
	const values = spec.series[0].values.map((value) => Math.max(0, value));
	const total = values.reduce((sum, value) => sum + value, 0) || 1;
	const columns = 10;
	const cell = 26;
	const gap = 3;
	const left = 24;
	const top = 24;
	const W = 720;
	const H = top + columns * (cell + gap) + 24;
	const parts: string[] = [svgOpen(spec, W, H)];

	// Cell i represents the slice covering the i-th percent of the whole.
	for (let index = 0; index < 100; index += 1) {
		const point = ((index + 0.5) / 100) * total;
		let slice = 0;
		let running = 0;
		for (let candidate = 0; candidate < values.length; candidate += 1) {
			running += values[candidate];
			if (point <= running || candidate === values.length - 1) {
				slice = candidate;
				break;
			}
		}
		const x = left + (index % columns) * (cell + gap);
		const y = top + Math.floor(index / columns) * (cell + gap);
		parts.push(
			`<rect x="${x}" y="${y}" width="${cell}" height="${cell}" rx="3" fill="${colorAt(slice)}"><title>${escapeXml(`${spec.labels[slice]}: ${formatNumber(values[slice])}${spec.unit ?? ''}`)}</title></rect>`
		);
	}

	const legendX = left + columns * (cell + gap) + 32;
	values.forEach((value, index) => {
		const y = top + 18 + index * 26;
		const percent = Math.round((value / total) * 100);
		parts.push(
			`<rect x="${legendX}" y="${y - 11}" width="12" height="12" rx="2" fill="${colorAt(index)}"/>`,
			`<text x="${legendX + 20}" y="${y}" font-size="13" fill="var(--nv-ink, #111827)">${escapeXml(truncate(spec.labels[index], 26))}</text>`,
			`<text x="${W - 24}" y="${y}" font-size="13" text-anchor="end" fill="${MUTED_INK}">${escapeXml(`${formatNumber(value)}${spec.unit ?? ''} \u00b7 ${percent}%`)}</text>`
		);
	});

	parts.push('</svg>');
	return parts.join('');
}

/** Single-value gauge: one arc against an explicit maximum (default 100). */
function renderDial(spec: ChartSpec): string {
	const W = 720;
	const H = 320;
	const cx = W / 2;
	const cy = 190;
	const outer = 130;
	const inner = 92;
	const max = typeof spec.max === 'number' && spec.max > 0 ? spec.max : 100;
	const raw = spec.series[0].values[0] ?? 0;
	const value = Math.min(Math.max(raw, 0), max);
	const ratio = value / max;
	const parts: string[] = [svgOpen(spec, W, H)];

	parts.push(
		`<circle cx="${cx}" cy="${cy}" r="${(outer + inner) / 2}" fill="none" stroke="${LINE_COLOR}" stroke-width="${outer - inner}"/>`
	);
	if (ratio >= 1) {
		parts.push(
			`<circle cx="${cx}" cy="${cy}" r="${(outer + inner) / 2}" fill="none" stroke="${colorAt(0)}" stroke-width="${outer - inner}"/>`
		);
	} else if (ratio > 0) {
		parts.push(
			`<path d="${arcPath(cx, cy, outer, inner, -Math.PI / 2, -Math.PI / 2 + ratio * Math.PI * 2)}" fill="${colorAt(0)}"><title>${escapeXml(`${formatNumber(value)}${spec.unit ?? ''} of ${formatNumber(max)}`)}</title></path>`
		);
	}

	parts.push(
		`<text x="${cx}" y="${cy - 2}" text-anchor="middle" font-size="30" font-weight="700" fill="var(--nv-ink, #111827)">${escapeXml(`${formatNumber(value)}${spec.unit ?? ''}`)}</text>`,
		`<text x="${cx}" y="${cy + 24}" text-anchor="middle" font-size="12" fill="${MUTED_INK}">${escapeXml(`of ${formatNumber(max)}`)}</text>`,
		'</svg>'
	);
	return parts.join('');
}

/** Render a normalized spec to a self-contained inline SVG string. */
export function renderChartSvg(spec: ChartSpec): string {
	switch (spec.type) {
		case 'pie':
		case 'donut':
			return renderPie(spec);
		case 'sparkline':
			return renderSparkline(spec);
		case 'lollipop':
			return renderLollipop(spec);
		case 'waterfall':
			return renderWaterfall(spec);
		case 'slope':
			return renderSlope(spec);
		case 'dumbbell':
			return renderDumbbell(spec);
		case 'bullet':
			return renderBullet(spec);
		case 'heatmap':
			return renderHeatmap(spec);
		case 'waffle':
			return renderWaffle(spec);
		case 'dial':
			return renderDial(spec);
		default:
			// bar, column, line, area, histogram and diverging share the axes renderer.
			return renderAxes(spec);
	}
}
