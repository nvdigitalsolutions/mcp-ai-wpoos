// SPDX-License-Identifier: MIT
/**
 * @fileoverview Bridge between the graph data and @nvdigitalsolutions/nvoos-graph-theme.
 *
 * Invariant: colour/contrast/icon decisions come from the theme package (the
 * same engine as the WordPress Content Graph); this file only selects a basis
 * and maps node fields to Cytoscape data. Never hard-codes hex colours for
 * types — only status semantics, contrast-corrected per canvas.
 */

import {
	buildStylesheet,
	colorForType,
	communityColor,
	configure,
	degreeColor,
	ensureContrast,
	iconDataUri,
	nodeSize,
	tokens,
} from '@nvdigitalsolutions/nvoos-graph-theme';

import { ICON_CATALOG } from './icons';
import type { Basis, GraphNode, VisualConfig } from './types';

configure({ icons: { catalog: ICON_CATALOG as unknown as Record<string, string> } });

export const BASIS_OPTIONS: { id: Basis; label: string }[] = [
	{ id: 'type', label: 'Type' },
	{ id: 'wing', label: 'Wing' },
	{ id: 'community', label: 'Community' },
	{ id: 'degree', label: 'Degree' },
	{ id: 'recency', label: 'Recency' },
	{ id: 'status', label: 'Status' },
];

export const STATUS_COLORS: Record<string, string> = {
	shipped: '#009E73',
	partial: '#F0E442',
	'in-progress': '#E69F00',
	proposed: '#56B4E9',
	unknown: '#8aa9a5',
};

export const STATUS_LABELS: Record<string, string> = {
	shipped: 'Shipped',
	partial: 'Partial',
	'in-progress': 'In progress',
	proposed: 'Proposed',
	unknown: 'Unknown',
};

export type LabelMode = 'auto' | 'all' | 'key' | 'off';

export const LABEL_MODES: { id: LabelMode; label: string }[] = [
	{ id: 'auto', label: 'Auto' },
	{ id: 'all', label: 'All' },
	{ id: 'key', label: 'Key' },
	{ id: 'off', label: 'Off' },
];

type Tokens = Record<string, string>;

export function themeTokens(visual: VisualConfig): Tokens {
	return tokens(visual) as Tokens;
}

export function typeColor(visual: VisualConfig, type: string): string {
	return colorForType(type, visual) as string;
}

/** Colour for one node under the active basis. */
export function colorForBasis(
	node: GraphNode,
	basis: Basis,
	visual: VisualConfig,
	maxDegree: number,
	maxHeat: number
): string {
	const t = themeTokens(visual);
	switch (basis) {
		case 'wing':
			return communityColor(node.wing || 'studio', visual) as string;
		case 'community':
			return communityColor(node.community || 'c1', visual) as string;
		case 'degree':
			return degreeColor(node.degree || 0, maxDegree || 1, visual) as string;
		case 'recency':
			if ((node.heat || 0) > 0) {
				return degreeColor(node.heat || 0, Math.max(1, maxHeat), visual) as string;
			}
			return ensureContrast('#3a5250', t.canvas, 1.5) as string;
		case 'status':
			if (node.type === 'proposal') {
				const key = node.status || 'unknown';
				return ensureContrast(STATUS_COLORS[key] || STATUS_COLORS.unknown, t.canvas) as string;
			}
			return t.muted;
		case 'type':
		default:
			return typeColor(visual, node.type);
	}
}

const iconCache = new Map<string, string>();

export function iconFor(visual: VisualConfig, type: string): string {
	if (!visual.show_icons) return '';
	const key = `${type}|${visual.icon_mode || 'filled'}`;
	if (iconCache.has(key)) return iconCache.get(key) as string;
	const uri = iconDataUri(visual, type, null, themeTokens(visual)) as string;
	iconCache.set(key, uri);
	return uri;
}

export function shapeFor(visual: VisualConfig, type: string): string {
	const map = visual.shape_map || {};
	return visual.node_shapes && map[type] ? map[type] : 'ellipse';
}

export function sizeFor(visual: VisualConfig, degree: number, maxDegree: number): number {
	return nodeSize(degree, maxDegree, visual) as number;
}

/** Extra stylesheet rules layered on top of the theme's builder. */
export function extraStyles(visual: VisualConfig): unknown[] {
	const t = themeTokens(visual);
	return [
		{ selector: 'node.cg-hidden', style: { display: 'none' } },
		{ selector: 'edge.cg-hidden', style: { display: 'none' } },
		{ selector: 'edge.cg-rel-hidden', style: { display: 'none' } },
		{
			selector: 'node.hot',
			style: {
				'border-width': 2.5,
				'border-color': t.accent,
				'underlay-color': t.accent,
				'underlay-opacity': 0.16,
				'underlay-padding': 8,
			},
		},
		{
			selector: 'node.match',
			style: { 'border-width': 2, 'border-color': t.selection },
		},
		{
			selector: 'node.path',
			style: {
				'border-width': 3,
				'border-color': t.selection,
				'underlay-color': t.selection,
				'underlay-opacity': 0.16,
				'underlay-padding': 10,
			},
		},
		{ selector: 'edge.path', style: { 'line-color': t.selection, opacity: 1, width: 3 } },
	];
}

/** Label density: auto thins labels by zoom; the other modes are fixed. */
function labelFn(
	cy: { zoom?: () => number } | null,
	getMode: () => LabelMode
): (ele: { data: (key: string) => unknown }) => string {
	return (ele) => {
		const label = String(ele.data('label') || '');
		if (!label) return '';
		const mode = getMode();
		if (mode === 'off') return '';
		if (mode === 'all') return label;
		const type = String(ele.data('type') || '');
		const degree = Number(ele.data('degree')) || 0;
		// Studios, products and the big hubs (repo, docs area) anchor whole lobes,
		// so they are named even at fit zoom.
		const key = type === 'studio' || type === 'product' || degree >= 80;
		if (mode === 'key') return key ? label : '';
		if (key) return label;
		const zoom = typeof cy?.zoom === 'function' ? cy.zoom() : 1;
		if (zoom < 1.4) return '';
		if (zoom < 2.4) return degree >= 10 ? label : '';
		if (zoom < 3.4) return degree >= 3 ? label : '';
		return label;
	};
}

export function composeStylesheet(visual: VisualConfig, cy: unknown, getLabelMode: () => LabelMode = () => 'auto'): unknown[] {
	const sheet = [...(buildStylesheet(visual, { cy }) as unknown[]), ...extraStyles(visual)] as Array<Record<string, unknown>>;
	const nodeRule = sheet.find((rule) => rule.selector === 'node');
	if (nodeRule && nodeRule.style && typeof nodeRule.style === 'object') {
		(nodeRule.style as Record<string, unknown>).label = labelFn(cy as { zoom?: () => number }, getLabelMode);
	}
	return sheet;
}
