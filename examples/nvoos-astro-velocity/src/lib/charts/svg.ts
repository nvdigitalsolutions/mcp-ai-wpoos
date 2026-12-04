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
// Supported: bar (horizontal), column (vertical), line, area, pie, donut,
// sparkline — the subset that covers ranking, trend, composition and
// single-value report needs. Exotic chart families stay in the chat renderer.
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

/** Render a normalized spec to a self-contained inline SVG string. */
export function renderChartSvg(spec: ChartSpec): string {
	if (spec.type === 'pie' || spec.type === 'donut') {
		return renderPie(spec);
	}
	if (spec.type === 'sparkline') {
		return renderSparkline(spec);
	}
	return renderAxes(spec);
}
