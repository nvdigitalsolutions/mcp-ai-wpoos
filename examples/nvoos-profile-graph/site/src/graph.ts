// SPDX-License-Identifier: MIT
/**
 * @fileoverview Owns the Cytoscape instance and all element-level state changes.
 *
 * Invariant: positions come precomputed from the builder (preset layout, no
 * cold layout in the browser); visibility is a class toggle, never a rebuild;
 * theme colours are read from the shared visual config. No DOM chrome here.
 */

import cytoscape from 'cytoscape';
import fcose from 'cytoscape-fcose';

import { colorForBasis, composeStylesheet, iconFor, shapeFor, sizeFor, themeTokens, type LabelMode } from './theme';
import { edgeFamilyColor, motionAllowed } from '@nvdigitalsolutions/nvoos-graph-theme';
import type { Basis, Graph, GraphEdge, GraphNode, VisualConfig } from './types';
import { prefersReducedMotion } from './util';

cytoscape.use(fcose);

export interface Relation {
	edge: GraphEdge;
	other: string;
	direction: 'out' | 'in';
}

export type LayoutMode = 'map' | 'clusters' | 'rings' | 'grid';

export interface LayoutConfig {
	mode: LayoutMode;
	spread: number;
}

export interface Explorer {
	cy: cytoscape.Core;
	nodesById: Map<string, GraphNode>;
	adjacency: Map<string, Relation[]>;
	maxDegree: number;
	maxHeat: number;
	applyBasis(basis: Basis): void;
	applyVisibility(visible: Set<string>): void;
	applyRelationVisibility(hidden: Set<string>): void;
	applySizeScale(scale: number): void;
	applyLabelMode(mode: LabelMode): void;
	applyHot(hot: Set<string>): void;
	applyMatches(matches: Set<string> | null): void;
	clearPath(): void;
	showPath(nodeIds: string[], edgeIds: string[]): void;
	select(id: string | null): void;
	focus(id: string, zoom?: number): void;
	fit(visible?: Set<string>, animate?: boolean): void;
	rememberBase(): void;
	runLayout(config?: LayoutConfig, visible?: Set<string>): void;
}

const ARROW_TYPES = new Set(['contains', 'owns', 'belongs_to', 'depends_on']);

/** Ring/grid order for the computed layouts: studio at the centre, proposals on the rim. */
const TYPE_ORDER = [
	'studio',
	'product',
	'repo',
	'toolkit',
	'provider',
	'package',
	'addon',
	'example',
	'listing',
	'agent',
	'skill',
	'doc-area',
	'proposal',
	'tool',
];

function typeRank(type: string): number {
	const index = TYPE_ORDER.indexOf(type);
	return index < 0 ? TYPE_ORDER.length : index;
}

function edgeWidthFor(type: string): number {
	if (type === 'related_to') return 0.8;
	if (type === 'owns') return 0.7;
	return 1.1;
}

export function createExplorer(
	container: HTMLElement,
	graph: Graph,
	visual: VisualConfig,
	basis: Basis,
	onEmptyTap: () => void
): Explorer {
	const nodesById = new Map(graph.nodes.map((node) => [node.id, node]));
	const adjacency = new Map<string, Relation[]>();
	for (const edge of graph.edges) {
		if (!adjacency.has(edge.source)) adjacency.set(edge.source, []);
		if (!adjacency.has(edge.target)) adjacency.set(edge.target, []);
		adjacency.get(edge.source)!.push({ edge, other: edge.target, direction: 'out' });
		adjacency.get(edge.target)!.push({ edge, other: edge.source, direction: 'in' });
	}

	const maxDegree = Math.max(1, ...graph.nodes.map((node) => node.degree || 1));
	const maxHeat = Math.max(1, ...graph.nodes.map((node) => node.heat || 0));
	const tokens = themeTokens(visual);
	const basePositions = new Map<string, { x: number; y: number }>();
	for (const node of graph.nodes) {
		if (Number.isFinite(node.x) && Number.isFinite(node.y)) basePositions.set(node.id, { x: node.x, y: node.y });
	}
	let labelMode: LabelMode = 'auto';

	const elements: cytoscape.ElementDefinition[] = [];
	for (const node of graph.nodes) {
		const baseSize = sizeFor(visual, node.degree || 1, maxDegree);
		elements.push({
			group: 'nodes',
			data: {
				id: node.id,
				label: node.label,
				type: node.type,
				degree: node.degree || 0,
				community: node.community || 'c1',
				status: node.status || '',
				heat: node.heat || 0,
				color: colorForBasis(node, basis, visual, maxDegree, maxHeat),
				icon: iconFor(visual, node.type),
				shape: shapeFor(visual, node.type),
				baseSize,
				size: baseSize,
			},
			position: { x: node.x, y: node.y },
		});
	}
	for (const edge of graph.edges) {
		elements.push({
			group: 'edges',
			data: {
				id: `${edge.source}|${edge.target}|${edge.type}`,
				source: edge.source,
				target: edge.target,
				relation: edge.type,
				edgeWidth: edgeWidthFor(edge.type),
				edgeColor: edgeFamilyColor(edge.type, tokens, visual) as string,
				curve: 'bezier',
				arrow: ARROW_TYPES.has(edge.type) ? 'triangle' : 'none',
				edgeLabel: '',
			},
		});
	}

	const cy = cytoscape({
		container,
		elements,
		style: [],
		layout: { name: 'preset', fit: true, padding: 48 },
		minZoom: 0.06,
		maxZoom: 5,
		boxSelectionEnabled: false,
		autounselectify: false,
		pixelRatio: 1,
		textureOnViewport: true,
		hideEdgesOnViewport: true,
	});

	cy.style(composeStylesheet(visual, cy, () => labelMode) as unknown as cytoscape.StylesheetCSS[]);

	function rememberBase(): void {
		cy.nodes().forEach((ele) => {
			if (basePositions.has(ele.id())) return;
			const point = ele.position();
			basePositions.set(ele.id(), { x: point.x, y: point.y });
		});
	}

	/**
	 * Re-seat every node on its builder position, pushing community clusters
	 * apart around the global centroid by `spread` (rigid per-cluster shift:
	 * the shape inside a cluster never changes, only the gap between clusters).
	 */
	function applyMapSpread(spread: number): void {
		const entries: { ele: cytoscape.NodeSingular; base: { x: number; y: number } }[] = [];
		cy.nodes().forEach((ele) => {
			const stored = basePositions.get(ele.id());
			const point = stored || ele.position();
			entries.push({ ele, base: { x: point.x, y: point.y } });
		});
		if (!entries.length) return;
		let gx = 0;
		let gy = 0;
		for (const entry of entries) {
			gx += entry.base.x;
			gy += entry.base.y;
		}
		gx /= entries.length;
		gy /= entries.length;
		const clusters = new Map<string, { x: number; y: number; count: number }>();
		for (const entry of entries) {
			const key = String(entry.ele.data('community') || 'c1');
			const cluster = clusters.get(key) || { x: 0, y: 0, count: 0 };
			cluster.x += entry.base.x;
			cluster.y += entry.base.y;
			cluster.count += 1;
			clusters.set(key, cluster);
		}
		for (const cluster of clusters.values()) {
			cluster.x /= cluster.count;
			cluster.y /= cluster.count;
		}
		cy.batch(() => {
			for (const entry of entries) {
				const key = String(entry.ele.data('community') || 'c1');
				const cluster = clusters.get(key) || { x: gx, y: gy };
				entry.ele.position({
					x: gx + (cluster.x - gx) * spread + (entry.base.x - cluster.x),
					y: gy + (cluster.y - gy) * spread + (entry.base.y - cluster.y),
				});
			}
		});
	}

	function visibleElements(visible?: Set<string>): cytoscape.CollectionReturnValue | null {
		const nodes = cy.nodes().filter((ele) => !visible || visible.has(ele.id()));
		if (nodes.empty()) return null;
		const ids = new Set(nodes.map((ele) => ele.id()));
		const edges = cy.edges().filter((ele) => ids.has(String(ele.data('source'))) && ids.has(String(ele.data('target'))));
		return nodes.union(edges);
	}

	function layoutOptions(config: LayoutConfig, eles: cytoscape.CollectionReturnValue): Record<string, unknown> {
		const spread = Math.min(2.5, Math.max(0.5, Number.isFinite(config.spread) ? config.spread : 1));
		const animate = !prefersReducedMotion();
		if (config.mode === 'clusters') {
			// fcose's draft quality stops short on a 500-node graph and the default
			// springs (50 / 4500 / 75) collapse it into one dense blob; full
			// quality with a wider spring and weaker gravity spreads the clusters.
			return {
				name: 'fcose',
				eles,
				animate,
				animationDuration: 600,
				randomize: true,
				quality: 'default',
				numIter: 2500,
				nodeDimensionsIncludeLabels: false,
				idealEdgeLength: 120 * spread,
				nodeRepulsion: 16000 * spread,
				nodeSeparation: 140 * spread,
				gravity: 0.1,
				packComponents: true,
				fit: false,
			};
		}
		if (config.mode === 'rings') {
			const levels = TYPE_ORDER.length + 1;
			return {
				name: 'concentric',
				eles,
				animate,
				animationDuration: 600,
				// Higher weight sits closer to the centre: studio at the hub, proposals on the rim.
				concentric: (ele: cytoscape.NodeSingular) => levels - typeRank(String(ele.data('type') || '')),
				levelWidth: () => 1,
				minNodeSpacing: 20 * spread,
				spacingFactor: 1.15 * spread,
				avoidOverlap: true,
				equidistant: false,
				clockwise: true,
				startAngle: -Math.PI / 2,
				nodeDimensionsIncludeLabels: false,
				fit: false,
			};
		}
		return {
			name: 'grid',
			eles,
			animate,
			animationDuration: 600,
			sort: (a: cytoscape.NodeSingular, b: cytoscape.NodeSingular) =>
				typeRank(String(a.data('type') || '')) - typeRank(String(b.data('type') || '')) ||
				(Number(b.data('degree')) || 0) - (Number(a.data('degree')) || 0),
			spacingFactor: 1.1 * spread,
			avoidOverlap: true,
			condense: false,
			nodeDimensionsIncludeLabels: false,
			fit: false,
		};
	}

	const explorer: Explorer = {
		cy,
		nodesById,
		adjacency,
		maxDegree,
		maxHeat,
		applyBasis(next: Basis) {
			cy.batch(() => {
				cy.nodes().forEach((ele) => {
					const node = nodesById.get(ele.id());
					if (!node) return;
					ele.data('color', colorForBasis(node, next, visual, maxDegree, maxHeat));
				});
			});
		},
		applyVisibility(visible: Set<string>) {
			cy.batch(() => {
				cy.nodes().forEach((ele) => {
					ele.toggleClass('cg-hidden', !visible.has(ele.id()));
				});
				cy.edges().forEach((ele) => {
					const source = String(ele.data('source'));
					const target = String(ele.data('target'));
					ele.toggleClass('cg-hidden', !visible.has(source) || !visible.has(target));
				});
			});
		},
		applyRelationVisibility(hidden: Set<string>) {
			cy.batch(() => {
				cy.edges().forEach((ele) => {
					ele.toggleClass('cg-rel-hidden', hidden.has(String(ele.data('relation') || '')));
				});
			});
		},
		applySizeScale(scale: number) {
			const factor = Math.min(1.6, Math.max(0.6, Number.isFinite(scale) ? scale : 1));
			cy.batch(() => {
				cy.nodes().forEach((ele) => {
					const base = Number(ele.data('baseSize')) || 14;
					ele.data('size', Math.max(4, base * factor));
				});
			});
		},
		applyLabelMode(next: LabelMode) {
			labelMode = next;
			cy.style(composeStylesheet(visual, cy, () => labelMode) as unknown as cytoscape.StylesheetCSS[]);
		},
		applyHot(hot: Set<string>) {
			cy.batch(() => {
				cy.nodes().forEach((ele) => {
					ele.toggleClass('hot', hot.has(ele.id()));
				});
			});
		},
		applyMatches(matches: Set<string> | null) {
			cy.batch(() => {
				if (!matches) {
					cy.elements().removeClass('faded match');
					return;
				}
				cy.nodes().forEach((ele) => {
					const hit = matches.has(ele.id());
					ele.toggleClass('match', hit);
					ele.toggleClass('faded', !hit);
				});
				cy.edges().forEach((ele) => {
					const hit = matches.has(String(ele.data('source'))) && matches.has(String(ele.data('target')));
					ele.toggleClass('faded', !hit && matches.size > 0);
				});
			});
		},
		clearPath() {
			cy.elements().removeClass('path');
		},
		showPath(nodeIds: string[], edgeIds: string[]) {
			cy.batch(() => {
				cy.elements().removeClass('path');
				for (const id of nodeIds) cy.$id(id).addClass('path');
				for (const id of edgeIds) cy.$id(id).addClass('path');
			});
		},
		select(id: string | null) {
			cy.$(':selected').unselect();
			if (id) cy.$id(id).select();
		},
		focus(id: string, zoom = 1.15) {
			const ele = cy.$id(id);
			if (ele.empty()) return;
			if (prefersReducedMotion() || !motionAllowed(visual)) {
				cy.center(ele);
				cy.zoom({ level: Math.max(cy.zoom(), zoom), renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } });
			} else {
				cy.animate(
					{ center: { eles: ele }, zoom: Math.max(cy.zoom(), zoom) },
					{ duration: 450, easing: 'ease-out-cubic' }
				);
			}
		},
		fit(visible?: Set<string>, animate = false) {
			let eles: cytoscape.CollectionReturnValue = cy.elements();
			if (visible) {
				eles = cy.nodes().filter((ele) => visible.has(ele.id()));
			}
			if (!eles.nonempty()) return;
			if (animate && !prefersReducedMotion() && motionAllowed(visual)) {
				cy.animate({ fit: { eles, padding: 48 }, duration: 320, easing: 'ease-out-cubic' });
			} else {
				cy.fit(eles, 48);
			}
		},
		rememberBase,
		runLayout(config?: LayoutConfig, visible?: Set<string>) {
			const mode = config?.mode || 'map';
			const spread = config?.spread ?? 1;
			if (mode === 'map') {
				applyMapSpread(Math.min(2.5, Math.max(0.5, Number.isFinite(spread) ? spread : 1)));
				return;
			}
			const eles = visibleElements(visible);
			if (!eles) return;
			const layout = cy.layout(layoutOptions({ mode, spread }, eles) as unknown as cytoscape.LayoutOptions);
			layout.one('layoutstop', () => {
				const frame = visible ? cy.nodes().filter((ele) => visible.has(ele.id())) : cy.nodes();
				if (frame.nonempty()) cy.fit(frame, 48);
				else cy.fit(undefined, 48);
			});
			layout.run();
		},
	};

	cy.on('tap', (event) => {
		if (event.target === cy) onEmptyTap();
	});

	return explorer;
}
