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

import { colorForBasis, composeStylesheet, iconFor, shapeFor, sizeFor, themeTokens } from './theme';
import { edgeFamilyColor, motionAllowed } from '@nvdigitalsolutions/nvoos-graph-theme';
import type { Basis, Graph, GraphEdge, GraphNode, VisualConfig } from './types';
import { prefersReducedMotion } from './util';

cytoscape.use(fcose);

export interface Relation {
	edge: GraphEdge;
	other: string;
	direction: 'out' | 'in';
}

export interface Explorer {
	cy: cytoscape.Core;
	nodesById: Map<string, GraphNode>;
	adjacency: Map<string, Relation[]>;
	maxDegree: number;
	maxHeat: number;
	applyBasis(basis: Basis): void;
	applyVisibility(visible: Set<string>): void;
	applyHot(hot: Set<string>): void;
	applyMatches(matches: Set<string> | null): void;
	clearPath(): void;
	showPath(nodeIds: string[], edgeIds: string[]): void;
	select(id: string | null): void;
	focus(id: string, zoom?: number): void;
	fit(visible?: Set<string>): void;
	runLayout(): void;
}

const ARROW_TYPES = new Set(['contains', 'owns', 'belongs_to', 'depends_on']);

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

	const elements: cytoscape.ElementDefinition[] = [];
	for (const node of graph.nodes) {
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
				size: sizeFor(visual, node.degree || 1, maxDegree),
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

	cy.style(composeStylesheet(visual, cy) as unknown as cytoscape.StylesheetCSS[]);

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
		fit(visible?: Set<string>) {
			let eles: cytoscape.CollectionReturnValue = cy.elements();
			if (visible) {
				eles = cy.nodes().filter((ele) => visible.has(ele.id()));
			}
			if (eles.nonempty()) cy.fit(eles, 48);
		},
		runLayout() {
			cy.layout({
				name: 'fcose',
				animate: !prefersReducedMotion(),
				animationDuration: 600,
				randomize: true,
				quality: 'draft',
				nodeDimensionsIncludeLabels: false,
			} as cytoscape.LayoutOptions).run();
		},
	};

	cy.on('tap', (event) => {
		if (event.target === cy) onEmptyTap();
	});

	return explorer;
}
