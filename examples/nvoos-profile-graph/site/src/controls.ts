// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pure helpers + the canvas minimap used by the explorer controls.
 *
 * Invariant: search and path-finding operate on the already-loaded graph —
 * no network, no DOM dependencies except the minimap; exports build text in
 * memory and never mutate the graph.
 */

import type cytoscape from 'cytoscape';
import type { Graph, GraphNode, Meta } from './types';
import type { Relation } from './graph';

/** Case-insensitive match over label, summary and id — returns node ids. */
export function matchNodes(nodes: GraphNode[], query: string): Set<string> {
	const q = query.trim().toLowerCase();
	const out = new Set<string>();
	if (!q) return out;
	for (const node of nodes) {
		const haystack = `${node.label}\n${node.summary || ''}\n${node.id}`.toLowerCase();
		if (haystack.includes(q)) out.add(node.id);
	}
	return out;
}

/** BFS shortest path over undirected edges, restricted to `allowed` when given. */
export function shortestPath(
	adjacency: Map<string, Relation[]>,
	from: string,
	to: string,
	allowed?: Set<string>,
	acceptEdge?: (relation: string) => boolean
): string[] | null {
	if (from === to) return [from];
	const previous = new Map<string, string>();
	const seen = new Set<string>([from]);
	const queue: string[] = [from];
	while (queue.length) {
		const current = queue.shift() as string;
		for (const relation of adjacency.get(current) || []) {
			const next = relation.other;
			if (seen.has(next)) continue;
			if (allowed && !allowed.has(next)) continue;
			if (acceptEdge && !acceptEdge(relation.edge.type)) continue;
			seen.add(next);
			previous.set(next, current);
			if (next === to) {
				const path = [to];
				let cursor = to;
				while (previous.has(cursor)) {
					cursor = previous.get(cursor) as string;
					path.unshift(cursor);
				}
				return path;
			}
			queue.push(next);
		}
	}
	return null;
}

/** Edge element ids for a node path (element id format: `source|target|type`). */
export function edgeIdsAlong(graph: Graph, nodeIds: string[], acceptEdge?: (relation: string) => boolean): string[] {
	const ids: string[] = [];
	for (let i = 0; i < nodeIds.length - 1; i++) {
		const a = nodeIds[i];
		const b = nodeIds[i + 1];
		const edge = graph.edges.find(
			(candidate) =>
				((candidate.source === a && candidate.target === b) ||
					(candidate.source === b && candidate.target === a)) &&
				(!acceptEdge || acceptEdge(candidate.type))
		);
		if (edge) ids.push(`${edge.source}|${edge.target}|${edge.type}`);
	}
	return ids;
}

export interface DateRange {
	min: number;
	max: number;
}

export function dateRange(graph: Graph, meta: Meta): DateRange {
	let min = Infinity;
	let max = -Infinity;
	const consider = (value: string | undefined | null): void => {
		if (!value) return;
		const time = Date.parse(value);
		if (Number.isFinite(time)) {
			if (time < min) min = time;
			if (time > max) max = time;
		}
	};
	for (const node of graph.nodes) {
		// Repositories predate the work by years (created 2021, pushed since); the
		// slider tracks when the work items — documents, code, packages — appeared.
		if (node.type === 'repo') continue;
		consider(node.created_at);
		consider(node.updated_at);
	}
	for (const release of meta.live.releases || []) consider(release.published_at);
	for (const item of meta.live.activity || []) consider(item.date);
	consider(meta.generated_at);
	if (!Number.isFinite(min)) min = max - 90 * 86400000;
	if (!Number.isFinite(max)) max = Date.now();
	// Keep the time machine about the living era: at most ~18 months back, so
	// the full birth history of the repo fits on the slider.
	const floor = max - 550 * 86400000;
	if (min < floor) min = floor;
	return { min, max };
}

function csvCell(value: unknown): string {
	const text = String(value ?? '').replace(/"/g, '""').replace(/[\r\n]+/g, ' ');
	return /[",]/.test(text) ? `"${text}"` : text;
}

export function buildCsv(graph: Graph): string {
	const header = ['id', 'type', 'label', 'status', 'degree', 'community', 'created_at', 'updated_at', 'heat', 'summary'];
	const rows = graph.nodes.map((node) =>
		[
			node.id,
			node.type,
			node.label,
			node.status || '',
			node.degree || 0,
			node.community || '',
			node.created_at || '',
			node.updated_at || '',
			node.heat || 0,
			node.summary || '',
		]
			.map(csvCell)
			.join(',')
	);
	return `${header.join(',')}\n${rows.join('\n')}\n`;
}

function xmlEscape(value: unknown): string {
	return String(value ?? '')
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;');
}

export function buildGraphml(graph: Graph): string {
	const idFor = (id: string): string => `n_${id.replace(/[^A-Za-z0-9_.-]/g, '_')}`;
	const keyed = (id: string, label: string, type = 'string'): string =>
		`  <key id="${id}" for="node" attr.name="${label}" attr.type="${type}"/>`;
	const lines: string[] = [];
	lines.push('<?xml version="1.0" encoding="UTF-8"?>');
	lines.push('<graphml xmlns="http://graphml.graphdrawing.org/xmlns">');
	lines.push(keyed('label', 'label'));
	lines.push(keyed('type', 'type'));
	lines.push(keyed('status', 'status'));
	lines.push(keyed('degree', 'degree', 'int'));
	lines.push('  <key id="relation" for="edge" attr.name="relation" attr.type="string"/>');
	lines.push('  <graph id="nvoos" edgedefault="directed">');
	for (const node of graph.nodes) {
		lines.push(`    <node id="${idFor(node.id)}">`);
		lines.push(`      <data key="label">${xmlEscape(node.label)}</data>`);
		lines.push(`      <data key="type">${xmlEscape(node.type)}</data>`);
		if (node.status) lines.push(`      <data key="status">${xmlEscape(node.status)}</data>`);
		lines.push(`      <data key="degree">${node.degree || 0}</data>`);
		lines.push('    </node>');
	}
	for (const [index, edge] of graph.edges.entries()) {
		lines.push(
			`    <edge id="e${index}" source="${idFor(edge.source)}" target="${idFor(edge.target)}"><data key="relation">${xmlEscape(edge.type)}</data></edge>`
		);
	}
	lines.push('  </graph>');
	lines.push('</graphml>');
	return `${lines.join('\n')}\n`;
}

export interface Minimap {
	update(): void;
	destroy(): void;
}

export function createMinimap(
	canvas: HTMLCanvasElement,
	cy: cytoscape.Core,
	onJump: (modelX: number, modelY: number) => void
): Minimap {
	const context = canvas.getContext('2d');
	const width = canvas.width;
	const height = canvas.height;
	let frame = 0;

	function bounds(): { minX: number; minY: number; maxX: number; maxY: number } {
		let minX = Infinity;
		let minY = Infinity;
		let maxX = -Infinity;
		let maxY = -Infinity;
		for (const node of cy.nodes()) {
			const p = node.position();
			if (p.x < minX) minX = p.x;
			if (p.x > maxX) maxX = p.x;
			if (p.y < minY) minY = p.y;
			if (p.y > maxY) maxY = p.y;
		}
		if (!Number.isFinite(minX)) return { minX: -1, minY: -1, maxX: 1, maxY: 1 };
		return { minX, minY, maxX, maxY };
	}

	function update(): void {
		if (!context) return;
		const b = bounds();
		const bw = Math.max(1, b.maxX - b.minX);
		const bh = Math.max(1, b.maxY - b.minY);
		const pad = 8;
		const scale = Math.min((width - pad * 2) / bw, (height - pad * 2) / bh);
		const offsetX = (width - bw * scale) / 2;
		const offsetY = (height - bh * scale) / 2;
		const toCanvas = (x: number, y: number): [number, number] => [
			offsetX + (x - b.minX) * scale,
			offsetY + (y - b.minY) * scale,
		];

		context.clearRect(0, 0, width, height);
		context.fillStyle = 'rgba(124,159,242,0.75)';
		for (const node of cy.nodes()) {
			if (node.hasClass('cg-hidden')) continue;
			const p = node.position();
			const [x, y] = toCanvas(p.x, p.y);
			const radius = node.hasClass('hot') ? 2 : 1.2;
			context.beginPath();
			context.arc(x, y, radius, 0, Math.PI * 2);
			context.fill();
		}

		const extent = cy.extent();
		const [x1, y1] = toCanvas(extent.x1, extent.y1);
		const [x2, y2] = toCanvas(extent.x2, extent.y2);
		context.strokeStyle = 'rgba(255,255,255,0.8)';
		context.lineWidth = 1;
		context.strokeRect(x1, y1, x2 - x1, y2 - y1);
	}

	function schedule(): void {
		if (frame) return;
		frame = window.requestAnimationFrame(() => {
			frame = 0;
			update();
		});
	}

	canvas.addEventListener('click', (event) => {
		const rect = canvas.getBoundingClientRect();
		const cx = ((event.clientX - rect.left) / rect.width) * width;
		const cyCoord = ((event.clientY - rect.top) / rect.height) * height;
		const b = bounds();
		const bw = Math.max(1, b.maxX - b.minX);
		const bh = Math.max(1, b.maxY - b.minY);
		const pad = 8;
		const scale = Math.min((width - pad * 2) / bw, (height - pad * 2) / bh);
		const offsetX = (width - bw * scale) / 2;
		const offsetY = (height - bh * scale) / 2;
		const modelX = b.minX + (cx - offsetX) / scale;
		const modelY = b.minY + (cyCoord - offsetY) / scale;
		onJump(modelX, modelY);
	});

	cy.on('idle pan zoom resize', schedule);
	cy.on('add remove', schedule);

	return {
		update: schedule,
		destroy() {
			cy.off('idle pan zoom resize add remove', schedule);
		},
	};
}
