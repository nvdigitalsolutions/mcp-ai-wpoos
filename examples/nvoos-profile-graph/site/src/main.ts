// SPDX-License-Identifier: MIT
/**
 * @fileoverview Entry point of the NV oOS living-graph explorer (Proposal 236).
 *
 * Invariant: loads static JSON only (no API calls), wires the controls to one
 * state object, and keeps every visible change reproducible from the URL hash
 * (deep links). Rendering details live in graph.ts / panels.ts / controls.ts.
 */

import './styles.css';

import { edgeFamilyColor } from '@nvdigitalsolutions/nvoos-graph-theme';
import type cytoscape from 'cytoscape';

import { buildCsv, buildGraphml, createMinimap, dateRange, edgeIdsAlong, matchNodes, shortestPath } from './controls';
import { loadAll } from './data';
import { createExplorer, type Explorer, type LayoutMode } from './graph';
import type { NudgeDirection, Scene3DHandle, Scene3DLink, Scene3DNode, Scene3DSnapshot } from './graph3d';
import { createTableView, renderDrawer, renderFresh, renderLegend, renderPulse, renderSinceLastVisit, renderStats, typeLabel } from './panels';
import { BASIS_OPTIONS, LABEL_MODES, themeTokens, typeColor, type LabelMode } from './theme';
import type { Basis, GraphNode, VisualConfig } from './types';
import { debounce, download, el, prefersReducedMotion, throttle, webglAvailable } from './util';

interface ViewPreset {
	id: string;
	label: string;
	types: NodeTypeLike[];
	basis: Basis;
}

type NodeTypeLike = GraphNode['type'];

const ALL_TYPES: NodeTypeLike[] = [
	'studio',
	'product',
	'toolkit',
	'addon',
	'example',
	'package',
	'agent',
	'provider',
	'listing',
	'skill',
	'proposal',
	'repo',
	'doc-area',
];

const VIEWS: ViewPreset[] = [
	{
		id: 'overview',
		label: 'Overview',
		types: ['studio', 'product', 'toolkit', 'addon', 'example', 'package', 'provider', 'listing'],
		basis: 'type',
	},
	{ id: 'roadmap', label: 'Roadmap', types: ['proposal'], basis: 'status' },
	{ id: 'skills', label: 'Skills & agents', types: ['skill', 'agent', 'product', 'repo'], basis: 'type' },
	{ id: 'repos', label: 'Repos', types: ['repo', 'product'], basis: 'type' },
	{ id: 'packages', label: 'Packages', types: ['package', 'provider', 'toolkit'], basis: 'type' },
	{ id: 'docs', label: 'Docs', types: ['doc-area', 'repo'], basis: 'type' },
	{ id: 'addons', label: 'Addons & examples', types: ['addon', 'example', 'product', 'repo'], basis: 'type' },
	{ id: 'everything', label: 'Everything', types: [...ALL_TYPES], basis: 'type' },
];

const LAYOUT_OPTIONS: { id: LayoutMode; label: string; hint: string }[] = [
	{ id: 'map', label: 'Map', hint: 'Curated positions from the builder — Spread sets the gap between community clusters.' },
	{ id: 'clusters', label: 'Clusters', hint: 'Force layout — linked nodes pull together, unrelated groups separate.' },
	{ id: 'rings', label: 'Rings', hint: 'Concentric — one ring per node type, studio at the centre.' },
	{ id: 'grid', label: 'Grid', hint: 'Sorted grid — rows by node type, biggest nodes first.' },
];

const DEFAULT_VIEW = 'everything';
const DEFAULT_LAYOUT: LayoutMode = 'clusters';
const DEFAULT_BASIS: Basis = (VIEWS.find((view) => view.id === DEFAULT_VIEW) || VIEWS[0]).basis;
// The default canvas shows the structural backbone (contains / owns /
// belongs_to / depends_on). The Similarity (`related_to`) and Reference
// (`documents`, `published_as`, `uses`, `implements`) families are one click
// away in the Relationships rail and stay out of the default picture.
const DEFAULT_HIDDEN_FAMILIES = ['similarity', 'reference'];

const FAMILY_LABELS: Record<string, string> = {
	hierarchical: 'Structure',
	similarity: 'Similarity',
	reference: 'Reference',
	authorship: 'Authorship',
	other: 'Other',
};

const SPREAD_MIN = 0.5;
const SPREAD_MAX = 2.5;
const SCALE_MIN = 0.6;
const SCALE_MAX = 1.6;

function clamp(value: number, min: number, max: number): number {
	return Math.min(max, Math.max(min, value));
}

function relationLabel(type: string): string {
	const words = type.replace(/_/g, ' ');
	return words.charAt(0).toUpperCase() + words.slice(1);
}

interface State {
	view: string;
	types: Set<NodeTypeLike>;
	basis: Basis;
	query: string;
	selected: string | null;
	time: number;
	hiddenRelations: Set<string>;
	layout: LayoutMode;
	spread: number;
	nodeScale: number;
	labels: LabelMode;
	wing: string;
	room: string;
	dim3d: boolean;
}

function must<T extends HTMLElement>(id: string): T {
	const node = document.getElementById(id);
	if (!node) throw new Error(`Missing #${id}`);
	return node as T;
}

function showLoadError(error: unknown): void {
	const box = must('load-error');
	box.hidden = false;
	box.replaceChildren(
		el('div', {}, el('h1', { text: 'The graph could not load' }), el('p', { text: String((error as Error)?.message || error) }))
	);
}

async function boot(): Promise<void> {
	const data = await loadAll();
	const { graph, meta, visual, tools, history: historyData } = data;
	const nodesById = new Map(graph.nodes.map((node) => [node.id, node]));

	// ── Relationship index (families come from the visual config) ────────
	const families = (visual.edge_families || {}) as Record<string, string[]>;
	const familyOf = new Map<string, string>();
	for (const [family, members] of Object.entries(families)) {
		for (const relation of members) familyOf.set(relation, family);
	}
	const relationCounts = new Map<string, number>();
	for (const edge of graph.edges) relationCounts.set(edge.type, (relationCounts.get(edge.type) || 0) + 1);
	const defaultHidden = new Set(
		DEFAULT_HIDDEN_FAMILIES.flatMap((family) => families[family] || []).filter((relation) => relationCounts.has(relation))
	);
	const orderedRelations: string[] = [];
	for (const members of Object.values(families)) {
		for (const relation of members) {
			if (relationCounts.has(relation) && !orderedRelations.includes(relation)) orderedRelations.push(relation);
		}
	}
	for (const relation of relationCounts.keys()) {
		if (!orderedRelations.includes(relation)) orderedRelations.push(relation);
	}

	// ── Static chrome ─────────────────────────────────────────────────────
	renderStats(must('stats'), meta);
	renderFresh(must('fresh'), meta);
	renderPulse(must('pulse-body'), meta, historyData);
	if (renderSinceLastVisit(must('pulse-since'), meta)) {
		// A returning visitor sees what changed without having to open the panel.
		must<HTMLDetailsElement>('pulse').open = true;
	}

	// ── State (from the URL hash) ────────────────────────────────────────
	const params = new URLSearchParams(location.hash.replace(/^#/, ''));
	const requestedView =
		VIEWS.find((view) => view.id === params.get('view')) || VIEWS.find((view) => view.id === DEFAULT_VIEW) || VIEWS[0];
	const requestedBasis = BASIS_OPTIONS.find((option) => option.id === params.get('by'))?.id;
	const requestedTypes = (params.get('types') || '')
		.split(',')
		.map((value) => value.trim())
		.filter((value): value is NodeTypeLike => (ALL_TYPES as string[]).includes(value));
	const requestedTime = params.has('t') ? Number(params.get('t')) : NaN;
	const requestedHidden = params.has('rel')
		? (params.get('rel') || '')
				.split(',')
				.map((value) => value.trim())
				.filter((value) => relationCounts.has(value))
		: [...defaultHidden];
	const requestedSpread = Number(params.get('sp'));
	const requestedScale = Number(params.get('ns'));
	const requestedLayout = LAYOUT_OPTIONS.find((option) => option.id === params.get('lay'))?.id || DEFAULT_LAYOUT;
	const requestedLabels = LABEL_MODES.find((option) => option.id === params.get('lbl'))?.id || 'auto';
	const wingSlugs = new Set(graph.nodes.map((node) => node.wing || 'studio'));
	const roomSlugs = new Set(graph.nodes.map((node) => node.room || 'other'));
	const requestedWing = params.get('w') || 'all';
	const requestedRoom = params.get('r') || 'all';

	const state: State = {
		view: params.has('types') ? 'custom' : requestedView.id,
		types: new Set(requestedTypes.length ? requestedTypes : requestedView.types),
		basis: requestedBasis || requestedView.basis,
		query: params.get('q') || '',
		selected: params.get('n') || null,
		time: Number.isFinite(requestedTime) && requestedTime >= 0 && requestedTime <= 1 ? requestedTime : 1,
		hiddenRelations: new Set(requestedHidden),
		layout: requestedLayout,
		spread: Number.isFinite(requestedSpread) && requestedSpread > 0 ? clamp(requestedSpread, SPREAD_MIN, SPREAD_MAX) : 1,
		nodeScale: Number.isFinite(requestedScale) && requestedScale > 0 ? clamp(requestedScale, SCALE_MIN, SCALE_MAX) : 1,
		labels: requestedLabels,
		wing: wingSlugs.has(requestedWing) ? requestedWing : 'all',
		room: roomSlugs.has(requestedRoom) ? requestedRoom : 'all',
		dim3d: params.get('dim') === '3d',
	};

	// ── Explorer ─────────────────────────────────────────────────────────
	const cyContainer = must<HTMLDivElement>('cy');
	const explorer: Explorer = createExplorer(cyContainer, graph, visual, state.basis, () => selectNode(null));
	const cy = explorer.cy;
	// Debug hook (read-only use): exposes the graph + state for local tooling.
	(window as unknown as Record<string, unknown>).nvoosGraph = { cy, state };

	const lookup = new Map<string, GraphNode>(nodesById);
	const toolNodes = new Map<string, GraphNode>();
	const expandedTools = new Map<string, Set<string>>();

	// ── Chips: views, basis, types ───────────────────────────────────────
	const viewsBox = must('views');
	const basisBox = must('basis');
	const typesBox = must('types');
	const legendBox = must('legend');

	const viewButtons = new Map<string, HTMLButtonElement>();
	for (const view of VIEWS) {
		const button = el('button', { class: 'chip', type: 'button', text: view.label });
		button.addEventListener('click', () => applyView(view));
		viewButtons.set(view.id, button);
		viewsBox.append(button);
	}

	const basisButtons = new Map<Basis, HTMLButtonElement>();
	for (const option of BASIS_OPTIONS) {
		const button = el('button', { class: 'chip', type: 'button', text: option.label });
		button.addEventListener('click', () => {
			state.basis = option.id;
			explorer.applyBasis(state.basis);
			syncScene3D(true);
			syncChips();
			writeHash();
		});
		basisButtons.set(option.id, button);
		basisBox.append(button);
	}

	const presentTypes = ALL_TYPES.filter((type) => graph.nodes.some((node) => node.type === type));
	const typeCounts = new Map<NodeTypeLike, number>();
	for (const type of presentTypes) {
		typeCounts.set(type, graph.nodes.filter((node) => node.type === type).length);
	}
	const typeButtons = new Map<NodeTypeLike, HTMLButtonElement>();
	for (const type of presentTypes) {
		const button = el('button', { class: 'chip', type: 'button' });
		button.append(
			el('span', { class: 'chip-dot', style: `background:${typeColor(visual, type)}` }),
			el('span', { text: `${typeLabel(type)} ${typeCounts.get(type) || 0}` })
		);
		button.addEventListener('click', () => toggleType(type));
		typeButtons.set(type, button);
		typesBox.append(button);
	}

	// ── Memory palace: wing (scope) + room (kind) filters ────────────────
	const wingSelect = must<HTMLSelectElement>('wing-filter');
	const roomSelect = must<HTMLSelectElement>('room-filter');
	const palaceMeta = must('palace-meta');
	let palaceKey = '';

	function palaceCounts(): { wings: Map<string, number>; rooms: Map<string, number> } {
		const wings = new Map<string, number>();
		const rooms = new Map<string, number>();
		for (const node of graph.nodes) {
			if (!state.types.has(node.type)) continue;
			const wing = node.wing || 'studio';
			wings.set(wing, (wings.get(wing) || 0) + 1);
			if (state.wing !== 'all' && wing !== state.wing) continue;
			const room = node.room || 'other';
			rooms.set(room, (rooms.get(room) || 0) + 1);
		}
		return { wings, rooms };
	}

	function fillPalaceSelect(select: HTMLSelectElement, label: string, counts: Map<string, number>): void {
		const entries = [...counts.entries()].sort((a, b) => b[1] - a[1] || (a[0] < b[0] ? -1 : 1));
		const total = entries.reduce((sum, [, count]) => sum + count, 0);
		select.replaceChildren(
			el('option', { value: 'all', text: `All ${label} (${total})` }),
			...entries.map(([name, count]) => el('option', { value: name, text: `${name} (${count})` }))
		);
	}

	function populatePalace(): void {
		const key = `${state.wing}|${[...state.types].sort().join(',')}`;
		if (key === palaceKey) return;
		palaceKey = key;
		const { wings, rooms } = palaceCounts();
		fillPalaceSelect(wingSelect, 'wings', wings);
		fillPalaceSelect(roomSelect, 'rooms', rooms);
		wingSelect.value = state.wing;
		roomSelect.value = state.room;
	}

	function applyPalaceFilter(): void {
		clearPath();
		refresh();
		if (state.layout === 'map') fitVisible();
		else runLayoutDebounced();
	}

	wingSelect.addEventListener('change', () => {
		state.wing = wingSelect.value || 'all';
		if (state.room !== 'all' && !palaceCounts().rooms.has(state.room)) state.room = 'all';
		palaceKey = '';
		applyPalaceFilter();
	});
	roomSelect.addEventListener('change', () => {
		state.room = roomSelect.value || 'all';
		applyPalaceFilter();
	});

	// ── Relationships: edge-family and per-relation visibility ───────────
	const relFamiliesBox = must('relation-families');
	const relTypesBox = must('relations');
	const relMeta = must('relation-meta');
	const tokens = themeTokens(visual);

	const familyGroups: { id: string; members: string[] }[] = [];
	for (const [family, members] of Object.entries(families)) {
		const present = members.filter((relation) => relationCounts.has(relation));
		if (present.length) familyGroups.push({ id: family, members: present });
	}
	const ungrouped = orderedRelations.filter((relation) => !familyOf.has(relation));
	if (ungrouped.length) familyGroups.push({ id: 'other', members: ungrouped });

	const familyChips: { members: string[]; button: HTMLButtonElement }[] = [];
	for (const group of familyGroups) {
		const count = group.members.reduce((sum, relation) => sum + (relationCounts.get(relation) || 0), 0);
		const color = edgeFamilyColor(group.members[0], tokens, visual) as string;
		const button = el('button', { class: 'chip', type: 'button', title: `Toggle ${FAMILY_LABELS[group.id] || group.id} relationships` });
		button.append(
			el('span', { class: 'chip-dot', style: `background:${color}` }),
			el('span', { text: `${FAMILY_LABELS[group.id] || group.id} ${count}` })
		);
		button.addEventListener('click', () => toggleFamily(group.members));
		familyChips.push({ members: group.members, button });
		relFamiliesBox.append(button);
	}

	const relationButtons = new Map<string, HTMLButtonElement>();
	for (const relation of orderedRelations) {
		const color = edgeFamilyColor(relation, tokens, visual) as string;
		const button = el('button', { class: 'chip', type: 'button' });
		button.append(
			el('span', { class: 'chip-dot', style: `background:${color}` }),
			el('span', { text: relationLabel(relation) }),
			el('span', { class: 'chip-count', text: String(relationCounts.get(relation) || 0) })
		);
		button.addEventListener('click', () => toggleRelation(relation));
		relationButtons.set(relation, button);
		relTypesBox.append(button);
	}

	function toggleRelation(relation: string): void {
		if (state.hiddenRelations.has(relation)) state.hiddenRelations.delete(relation);
		else state.hiddenRelations.add(relation);
		clearPath();
		refresh();
	}

	function toggleFamily(members: string[]): void {
		const allHidden = members.every((relation) => state.hiddenRelations.has(relation));
		for (const relation of members) {
			if (allHidden) state.hiddenRelations.delete(relation);
			else state.hiddenRelations.add(relation);
		}
		clearPath();
		refresh();
	}

	function updateRelationMeta(): void {
		const edges = cy.edges();
		const drawn = edges.filter((ele) => !ele.hasClass('cg-hidden') && !ele.hasClass('cg-rel-hidden')).length;
		const hidden = state.hiddenRelations.size;
		relMeta.textContent = `Showing ${drawn} of ${edges.length} relationships${hidden ? ` · ${hidden} type${hidden === 1 ? '' : 's'} hidden` : ''}`;
	}

	// ── Layout: grouping, spread, node size, labels ──────────────────────
	const layoutsBox = must('layouts');
	const labelsBox = must('labels');
	const spreadSlider = must<HTMLInputElement>('spread');
	const spreadOut = must<HTMLOutputElement>('spread-out');
	const scaleSlider = must<HTMLInputElement>('node-scale');
	const scaleOut = must<HTMLOutputElement>('node-scale-out');
	const layoutHint = must('layout-hint');
	spreadSlider.value = String(Math.round(state.spread * 100));
	scaleSlider.value = String(Math.round(state.nodeScale * 100));

	const layoutButtons = new Map<LayoutMode, HTMLButtonElement>();
	for (const option of LAYOUT_OPTIONS) {
		const button = el('button', { class: 'chip', type: 'button', text: option.label });
		button.addEventListener('click', () => {
			state.layout = option.id;
			applyLayout();
			syncLayoutReadout();
			syncChips();
			writeHash();
		});
		layoutButtons.set(option.id, button);
		layoutsBox.append(button);
	}

	const labelButtons = new Map<LabelMode, HTMLButtonElement>();
	for (const option of LABEL_MODES) {
		const button = el('button', { class: 'chip', type: 'button', text: option.label });
		button.addEventListener('click', () => {
			state.labels = option.id;
			explorer.applyLabelMode(state.labels);
			scheduleScene3D();
			syncChips();
			writeHash();
		});
		labelButtons.set(option.id, button);
		labelsBox.append(button);
	}

	function syncLayoutReadout(): void {
		spreadOut.textContent = `${state.spread.toFixed(1)}×`;
		spreadSlider.setAttribute('aria-valuetext', `${state.spread.toFixed(1)} times`);
		scaleOut.textContent = `${state.nodeScale.toFixed(1)}×`;
		scaleSlider.setAttribute('aria-valuetext', `${state.nodeScale.toFixed(1)} times`);
		const option = LAYOUT_OPTIONS.find((item) => item.id === state.layout);
		layoutHint.textContent = state.dim3d
			? `3D view — ${state.layout === 'map' ? 'Map keeps the builder positions, one depth floor per wing' : 'Clusters runs the 3D force layout'}. Drag to orbit, scroll to zoom, right-drag to pan.`
			: option
				? option.hint
				: '';
	}

	const runLayoutDebounced = debounce(() => {
		explorer.runLayout({ mode: state.layout, spread: state.spread }, currentVisible);
	}, 160);

	function applyLayout(): void {
		if (state.layout === 'map') {
			explorer.runLayout({ mode: 'map', spread: state.spread });
			fitVisible();
		} else {
			runLayoutDebounced();
		}
		scheduleScene3D();
	}

	spreadSlider.addEventListener('input', () => {
		state.spread = clamp(Number(spreadSlider.value) / 100, SPREAD_MIN, SPREAD_MAX);
		syncLayoutReadout();
		writeHash();
		applyLayout();
	});
	scaleSlider.addEventListener('input', () => {
		state.nodeScale = clamp(Number(scaleSlider.value) / 100, SCALE_MIN, SCALE_MAX);
		explorer.applySizeScale(state.nodeScale);
		scheduleScene3D();
		syncLayoutReadout();
		writeHash();
	});
	must('layout-reset').addEventListener('click', () => {
		state.layout = DEFAULT_LAYOUT;
		state.spread = 1;
		state.nodeScale = 1;
		spreadSlider.value = '100';
		scaleSlider.value = '100';
		explorer.applySizeScale(1);
		if (DEFAULT_LAYOUT === 'map') {
			explorer.runLayout({ mode: 'map', spread: 1 });
			fitVisible();
		} else {
			applyLayout();
		}
		syncLayoutReadout();
		syncChips();
		writeHash();
	});

	function toggleType(type: NodeTypeLike): void {
		if (state.types.has(type)) state.types.delete(type);
		else state.types.add(type);
		state.view = 'custom';
		clearPath();
		refresh();
		if (state.layout !== 'map') runLayoutDebounced();
	}

	function applyView(view: ViewPreset): void {
		state.view = view.id;
		state.types = new Set(view.types);
		state.basis = view.basis;
		explorer.applyBasis(state.basis);
		clearPath();
		refresh();
		if (state.layout === 'map') fitVisible();
		else runLayoutDebounced();
	}

	function syncChips(): void {
		for (const [id, button] of viewButtons) button.setAttribute('aria-pressed', state.view === id ? 'true' : 'false');
		for (const [id, button] of basisButtons) button.setAttribute('aria-pressed', state.basis === id ? 'true' : 'false');
		for (const [type, button] of typeButtons) button.setAttribute('aria-pressed', state.types.has(type) ? 'true' : 'false');
		for (const chip of familyChips) {
			const anyVisible = chip.members.some((relation) => !state.hiddenRelations.has(relation));
			chip.button.setAttribute('aria-pressed', anyVisible ? 'true' : 'false');
		}
		for (const [relation, button] of relationButtons) {
			button.setAttribute('aria-pressed', state.hiddenRelations.has(relation) ? 'false' : 'true');
		}
		for (const [id, button] of layoutButtons) button.setAttribute('aria-pressed', state.layout === id ? 'true' : 'false');
		for (const [id, button] of labelButtons) button.setAttribute('aria-pressed', state.labels === id ? 'true' : 'false');
		dimButton.setAttribute('aria-pressed', state.dim3d ? 'true' : 'false');
		populatePalace();
		wingSelect.value = state.wing;
		roomSelect.value = state.room;
		palaceMeta.textContent = `Showing ${currentVisible.size} of ${graph.nodes.length} nodes${state.wing !== 'all' ? ` · wing ${state.wing}` : ''}${state.room !== 'all' ? ` · room ${state.room}` : ''}`;
	}

	// ── Time machine ─────────────────────────────────────────────────────
	const range = dateRange(graph, meta);
	const timelineBox = must<HTMLDivElement>('timeline');
	const timeSlider = must<HTMLInputElement>('time');
	const timeOut = must<HTMLOutputElement>('time-out');
	const timePlay = must<HTMLButtonElement>('time-play');

	function cutoffMs(): number {
		return range.min + (range.max - range.min) * state.time;
	}

	function timeLabel(): string {
		if (state.time >= 0.999) return 'live';
		return new Date(cutoffMs()).toISOString().slice(0, 10);
	}

	// ── Visibility ───────────────────────────────────────────────────────
	function computeVisible(): { visible: Set<string>; hot: Set<string> } {
		const visible = new Set<string>();
		const hot = new Set<string>();
		const live = state.time >= 0.999;
		const cutoff = cutoffMs();
		const hotWindowStart = cutoff - 14 * 86400000;

		for (const node of graph.nodes) {
			if (!state.types.has(node.type)) continue;
			if (state.wing !== 'all' && (node.wing || 'studio') !== state.wing) continue;
			if (state.room !== 'all' && (node.room || 'other') !== state.room) continue;
			if (!live && node.created_at) {
				const created = Date.parse(node.created_at);
				if (Number.isFinite(created) && created > cutoff) continue;
			}
			visible.add(node.id);
			if (live) {
				if ((node.heat || 0) > 0) hot.add(node.id);
			} else if (node.updated_at) {
				const updated = Date.parse(node.updated_at);
				if (Number.isFinite(updated) && updated >= hotWindowStart && updated <= cutoff) hot.add(node.id);
			}
		}

		for (const [toolkitId, ids] of expandedTools) {
			if (!visible.has(toolkitId)) continue;
			for (const id of ids) visible.add(id);
		}
		return { visible, hot };
	}

	let currentVisible = new Set<string>();

	function fitVisible(animate = false): void {
		if (state.dim3d) {
			syncScene3D(true);
			if (animate) scene3d?.recenter(!prefersReducedMotion());
			else scene3d?.fit(!prefersReducedMotion());
			return;
		}
		if (currentVisible.size) explorer.fit(currentVisible, animate);
	}

	// ── Path finder ──────────────────────────────────────────────────────
	const pathA = must<HTMLInputElement>('path-a');
	const pathB = must<HTMLInputElement>('path-b');
	const pathResult = must<HTMLDivElement>('path-result');

	function clearPath(): void {
		explorer.clearPath();
		pathResult.textContent = '';
		scheduleScene3D();
	}

	function resolveNode(text: string): GraphNode | null {
		const query = text.trim().toLowerCase();
		if (!query) return null;
		const direct = lookup.get(text.trim());
		if (direct) return direct;
		const exact = graph.nodes.find((node) => node.label.toLowerCase() === query);
		if (exact) return exact;
		const starts = graph.nodes.find((node) => node.label.toLowerCase().startsWith(query));
		if (starts) return starts;
		return graph.nodes.find((node) => node.label.toLowerCase().includes(query)) || null;
	}

	function findPath(): void {
		const from = resolveNode(pathA.value);
		const to = resolveNode(pathB.value);
		if (!from || !to) {
			pathResult.textContent = 'Pick two nodes — suggestions appear as you type.';
			return;
		}
		const acceptEdge = state.hiddenRelations.size
			? (relation: string) => !state.hiddenRelations.has(relation)
			: undefined;
		const path = shortestPath(explorer.adjacency, from.id, to.id, currentVisible, acceptEdge);
		if (!path) {
			explorer.clearPath();
			const hiddenNote = state.hiddenRelations.size ? ' Hidden relationships may be blocking it.' : '';
			pathResult.textContent = `No path between “${from.label}” and “${to.label}” in this view — try Everything.${hiddenNote}`;
			return;
		}
		const edgeIds = edgeIdsAlong(graph, path, acceptEdge);
		explorer.showPath(path, edgeIds);
		pathResult.textContent = `${path.length - 1} hop${path.length - 1 === 1 ? '' : 's'}: ${path
			.map((id) => lookup.get(id)?.label || id)
			.join(' → ')}`;
		scheduleScene3D();
		if (state.dim3d) scene3d?.focus(from.id, !prefersReducedMotion());
		else explorer.focus(from.id);
	}

	pathA.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') {
			pathB.focus();
		}
	});
	pathB.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') findPath();
	});
	must('path-go').addEventListener('click', findPath);

	// ── Tool expansion ───────────────────────────────────────────────────
	function expandToolkit(toolkitId: string): void {
		if (expandedTools.has(toolkitId)) return;
		const group = tools.groups[toolkitId];
		if (!group || !group.tools.length) return;
		const parent = lookup.get(toolkitId);
		const baseX = parent ? parent.x : 0;
		const baseY = parent ? parent.y : 0;
		const count = group.tools.length;
		const radius = Math.max(70, Math.min(240, 30 + Math.sqrt(count) * 22));
		const ids = new Set<string>();
		const elements: cytoscape.ElementDefinition[] = [];
		const tokens = themeTokens(visual);
		const color = typeColor(visual, 'tool');
		const edgeColor = edgeFamilyColor('belongs_to', tokens, visual) as string;

		group.tools.forEach((tool, index) => {
			const id = `tool:${tool.slug}`;
			if (cy.$id(id).nonempty()) return;
			const angle = (index / count) * Math.PI * 2;
			const ring = radius + (index % 4) * 16;
			const node: GraphNode = {
				id,
				type: 'tool',
				label: tool.name,
				summary: `Tool in ${group.label}`,
				degree: 1,
				community: parent?.community || 'c1',
				metrics: { slug: tool.slug },
				x: baseX + Math.cos(angle) * ring,
				y: baseY + Math.sin(angle) * ring,
				z: parent && Number.isFinite(parent.z) ? parent.z : 0,
			};
			toolNodes.set(id, node);
			lookup.set(id, node);
			ids.add(id);
			elements.push({
				group: 'nodes',
				data: {
					id,
					label: node.label,
					type: 'tool',
					degree: 1,
					community: node.community,
					status: '',
					heat: 0,
					color,
					icon: '',
					shape: 'ellipse',
					baseSize: 15,
					size: 15,
				},
				position: { x: node.x, y: node.y },
			});
			elements.push({
				group: 'edges',
				data: {
					id: `${toolkitId}|${id}|belongs_to`,
					source: toolkitId,
					target: id,
					relation: 'belongs_to',
					edgeWidth: 0.7,
					edgeColor,
					curve: 'bezier',
					arrow: 'triangle',
					edgeLabel: '',
				},
			});
		});
		if (elements.length) {
			cy.add(elements);
			explorer.rememberBase();
		}
		expandedTools.set(toolkitId, ids);
	}

	function collapseToolkit(toolkitId: string): void {
		const ids = expandedTools.get(toolkitId);
		if (!ids) return;
		cy.batch(() => {
			for (const id of ids) {
				const node = cy.$id(id);
				if (node.nonempty()) node.remove();
				toolNodes.delete(id);
				lookup.delete(id);
			}
		});
		expandedTools.delete(toolkitId);
	}

	function toggleTools(toolkitId: string): void {
		if (expandedTools.has(toolkitId)) collapseToolkit(toolkitId);
		else expandToolkit(toolkitId);
		refresh();
		if (state.selected) {
			const node = lookup.get(state.selected);
			if (node) {
				const drawer = must('drawer');
				const hadFocus = drawer.contains(document.activeElement);
				renderDrawer(drawer, node, drawerContext());
				// The toggle button was replaced: put keyboard focus back on the new one.
				if (hadFocus) drawer.querySelector<HTMLButtonElement>('[data-drawer-action="toggle-tools"]')?.focus();
			}
		}
	}

	// ── Detail drawer ────────────────────────────────────────────────────
	/** Make a node the focal point: 3D turns the orbit to it, 2D centres the viewport. */
	function centreNode(id: string): void {
		const label = lookup.get(id)?.label || id;
		if (state.dim3d) {
			if (!scene3d) return;
			scene3d.recentreOn(id, !prefersReducedMotion());
		} else {
			explorer.focus(id);
		}
		announce(`Centred on ${label}`);
	}

	/** 3D only: move the selected ball in the view plane without dragging. */
	function nudgeNode(id: string, direction: NudgeDirection, big: boolean): void {
		if (!state.dim3d || !scene3d) return;
		scene3d.nudge(id, direction, big);
		announce(`Moved ${lookup.get(id)?.label || id} ${direction}`);
	}

	let drawerFocusReturn: HTMLElement | null = null;

	/**
	 * Move focus to the drawer's primary action (the recentre button, else the
	 * close button) and remember where to return it when the drawer closes, so a
	 * keyboard visitor reaches the focal actions in one Enter and gets focus back
	 * on Escape.
	 */
	function focusDrawerAction(): void {
		const drawer = must('drawer');
		const target =
			drawer.querySelector<HTMLButtonElement>('.drawer-actions button') ||
			drawer.querySelector<HTMLButtonElement>('button');
		if (!target) return;
		const active = document.activeElement;
		if (active instanceof HTMLElement && active !== document.body && !drawer.contains(active)) {
			drawerFocusReturn = active;
		}
		target.focus();
	}

	function drawerContext() {
		return {
			meta,
			visual,
			adjacency: explorer.adjacency,
			nodesById: lookup,
			expanded: new Set(expandedTools.keys()),
			onSelect: (id: string) => selectNode(id, true, true),
			onClose: () => selectNode(null),
			onToggleTools: (id: string) => toggleTools(id),
			onRecentre: centreNode,
			onNudge: state.dim3d ? nudgeNode : undefined,
		};
	}

	function selectNode(id: string | null, focus = false, moveFocusIntoDrawer = false): void {
		state.selected = id;
		explorer.select(id);
		syncScene3D(true);
		const drawer = must('drawer');
		const active = document.activeElement;
		const focusWasInDrawer = active instanceof HTMLElement && drawer.contains(active);
		if (!id) {
			drawer.hidden = true;
			drawer.replaceChildren();
			const back = drawerFocusReturn;
			drawerFocusReturn = null;
			if (focusWasInDrawer && back && back.isConnected) back.focus();
			writeHash();
			return;
		}
		const node = lookup.get(id);
		if (node) {
			renderDrawer(drawer, node, drawerContext());
			if (moveFocusIntoDrawer) focusDrawerAction();
			if (focus) {
				if (state.dim3d) scene3d?.focus(id, !prefersReducedMotion());
				else explorer.focus(id);
			}
		}
		if (focus) {
			announce(`${node ? node.label : id} selected`);
		}
		writeHash();
	}

	cy.on('tap', 'node', (event) => {
		const id = event.target.id();
		selectNode(id, false);
	});

	// ── Search ───────────────────────────────────────────────────────────
	const searchInput = must<HTMLInputElement>('search');
	const searchMeta = must('search-meta');
	searchInput.value = state.query;

	function applySearch(): void {
		const query = state.query.trim();
		if (!query) {
			explorer.applyMatches(null);
			searchMeta.textContent = '';
			scheduleScene3D();
			return;
		}
		const matches = matchNodes(graph.nodes, query);
		const visibleMatches = new Set([...matches].filter((id) => currentVisible.has(id)));
		explorer.applyMatches(visibleMatches);
		searchMeta.textContent = `${visibleMatches.size} match${visibleMatches.size === 1 ? '' : 'es'}${visibleMatches.size ? ' — Enter opens the first' : ''}`;
		scheduleScene3D();
	}

	const applySearchDebounced = debounce(applySearch, 140);
	searchInput.addEventListener('input', () => {
		state.query = searchInput.value;
		applySearchDebounced();
		writeHash();
	});
	searchInput.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') {
			const matches = [...matchNodes(graph.nodes, state.query)].filter((id) => currentVisible.has(id));
			if (matches.length) selectNode(matches[0], true);
		}
	});

	// ── Live pulse / stats refresh ───────────────────────────────────────
	const table = createTableView(must('table-wrap'), must('table-count'));
	const refreshTable = debounce(() => {
		const visibleNodes = graph.nodes.filter((node) => currentVisible.has(node.id));
		table.update(visibleNodes, (id, viaKeyboard) => selectNode(id, true, viaKeyboard));
	}, 250);

	function refresh(): void {
		const { visible, hot } = computeVisible();
		currentVisible = visible;
		explorer.applyVisibility(visible);
		explorer.applyRelationVisibility(state.hiddenRelations);
		explorer.applyHot(hot);
		applySearch();
		syncChips();
		renderLegend(legendBox, presentTypes, visual, state.types, (type) => toggleType(type));
		refreshTable();
		updateRelationMeta();
		timeOut.textContent = timeLabel();
		writeHash();
		scheduleScene3D();
	}

	function sameHiddenAsDefault(): boolean {
		if (state.hiddenRelations.size !== defaultHidden.size) return false;
		for (const relation of defaultHidden) {
			if (!state.hiddenRelations.has(relation)) return false;
		}
		return true;
	}

	function writeHash(): void {
		const next = new URLSearchParams();
		if (state.view !== DEFAULT_VIEW) next.set('view', state.view);
		if (state.view === 'custom') next.set('types', [...state.types].join(','));
		if (state.basis !== DEFAULT_BASIS) next.set('by', state.basis);
		if (state.wing !== 'all') next.set('w', state.wing);
		if (state.room !== 'all') next.set('r', state.room);
		if (state.query) next.set('q', state.query);
		if (state.selected) next.set('n', state.selected);
		if (state.time < 0.999) next.set('t', state.time.toFixed(3));
		if (!sameHiddenAsDefault()) next.set('rel', [...state.hiddenRelations].sort().join(','));
		if (state.layout !== DEFAULT_LAYOUT) next.set('lay', state.layout);
		if (Math.abs(state.spread - 1) > 0.0001) next.set('sp', state.spread.toFixed(2));
		if (Math.abs(state.nodeScale - 1) > 0.0001) next.set('ns', state.nodeScale.toFixed(2));
		if (state.labels !== 'auto') next.set('lbl', state.labels);
		if (state.dim3d) next.set('dim', '3d');
		const hash = next.toString();
		const url = hash ? `#${hash}` : `${location.pathname}${location.search}`;
		window.history.replaceState(null, '', url);
	}

	// ── Time machine controls ────────────────────────────────────────────
	let playing = false;
	let playFrame = 0;
	let playStart = 0;
	let playFrom = 0;

	function tickPlay(timestamp: number): void {
		if (!playing) return;
		if (!playStart) playStart = timestamp;
		const elapsed = timestamp - playStart;
		const duration = 22000;
		state.time = Math.min(1, playFrom + (1 - playFrom) * (elapsed / duration));
		timeSlider.value = String(Math.round(state.time * 1000));
		refresh();
		if (state.time >= 1) {
			stopPlay();
			return;
		}
		playFrame = requestAnimationFrame(tickPlay);
	}

	function stopPlay(): void {
		playing = false;
		cancelAnimationFrame(playFrame);
		timePlay.setAttribute('aria-pressed', 'false');
		timePlay.textContent = 'Play';
	}

	function startPlay(): void {
		if (prefersReducedMotion()) {
			toast('Time machine playback is off under reduced motion');
			return;
		}
		playing = true;
		playStart = 0;
		playFrom = state.time >= 0.999 ? 0 : state.time;
		timePlay.setAttribute('aria-pressed', 'true');
		timePlay.textContent = 'Pause';
		playFrame = requestAnimationFrame(tickPlay);
	}

	timePlay.addEventListener('click', () => {
		if (playing) stopPlay();
		else startPlay();
	});
	timeSlider.addEventListener('input', () => {
		stopPlay();
		state.time = Number(timeSlider.value) / 1000;
		refresh();
	});
	must('time-reset').addEventListener('click', () => {
		stopPlay();
		state.time = 1;
		timeSlider.value = '1000';
		refresh();
	});
	if (range.max - range.min > 86400000) {
		timelineBox.hidden = false;
		timeSlider.value = String(Math.round(state.time * 1000));
		timeOut.textContent = timeLabel();
	}

	// ── Tour, random, lens ───────────────────────────────────────────────
	const tourButton = must<HTMLButtonElement>('tour');
	let tourTimer = 0;
	let tourIndex = 0;
	let tourOrder: string[] = [];

	function stopTour(): void {
		if (tourTimer) window.clearInterval(tourTimer);
		tourTimer = 0;
		cy.$('.cg-tour').removeClass('cg-tour');
		tourButton.setAttribute('aria-pressed', 'false');
		scheduleScene3D();
	}

	function startTour(): void {
		if (prefersReducedMotion()) {
			toast('Tour is off under reduced motion');
			return;
		}
		const ordered = [...currentVisible]
			.map((id) => lookup.get(id))
			.filter((node): node is GraphNode => Boolean(node))
			.sort((a, b) => (b.degree || 0) - (a.degree || 0))
			.slice(0, 12)
			.map((node) => node.id);
		if (!ordered.length) return;
		tourOrder = ordered;
		tourIndex = 0;
		tourButton.setAttribute('aria-pressed', 'true');
		const step = (): void => {
			const id = tourOrder[tourIndex % tourOrder.length];
			tourIndex += 1;
			const ele = cy.$id(id);
			if (ele.empty()) return;
			cy.$('.cg-tour').removeClass('cg-tour');
			ele.addClass('cg-tour');
			if (state.dim3d) {
				scene3d?.focus(id, !prefersReducedMotion());
				syncScene3D(true);
			} else {
				explorer.focus(id, 1.2);
			}
			toast(`Tour: ${lookup.get(id)?.label || id}`);
		};
		step();
		tourTimer = window.setInterval(step, 2600);
	}

	tourButton.addEventListener('click', () => {
		if (tourTimer) stopTour();
		else startTour();
	});

	must('random').addEventListener('click', () => {
		const candidates = [...currentVisible].filter((id) => {
			const node = lookup.get(id);
			return node && node.type !== 'studio';
		});
		if (!candidates.length) return;
		const id = candidates[Math.floor(Math.random() * candidates.length)];
		selectNode(id, true);
	});

	const lensButton = must<HTMLButtonElement>('lens');
	function toggleLens(on?: boolean): void {
		const next = on === undefined ? !document.body.classList.contains('lens') : on;
		document.body.classList.toggle('lens', next);
		lensButton.setAttribute('aria-pressed', next ? 'true' : 'false');
	}

	lensButton.addEventListener('click', () => toggleLens());

	// ── 3D view (opt-in, lazy-loaded WebGL scene) ───────────────────────
	const sceneContainer = must<HTMLDivElement>('scene3d');
	const dimButton = must<HTMLButtonElement>('dim-3d');
	let scene3d: Scene3DHandle | null = null;
	let scene3dBusy = false;

	/**
	 * Snapshot of what the 2D explorer currently shows: visible nodes/links, the
	 * active colour/size values and the search/path highlights, read back from
	 * the Cytoscape element data and classes so both views can never disagree.
	 */
	function buildSceneSnapshot(): Scene3DSnapshot {
		const nodes: Scene3DNode[] = [];
		const links: Scene3DLink[] = [];
		const present = new Set<string>();
		const labelMode = state.labels;
		cy.nodes().forEach((ele) => {
			if (ele.hasClass('cg-hidden')) return;
			const id = ele.id();
			const data = ele.data();
			const node = lookup.get(id);
			const degree = Number(data.degree) || 0;
			const type = String(data.type || '');
			const key = type === 'studio' || type === 'product' || degree >= 80;
			const path = ele.hasClass('path') || ele.hasClass('cg-tour');
			const selected = state.selected === id;
			// Anchors are labelled at every zoom depth; the rest are revealed by the
			// 3D zoom-depth bands (see graph3d.ts) under the Auto/All label modes.
			const label3d = key || path || selected || (labelMode === 'auto' && ele.hasClass('match'));
			present.add(id);
			nodes.push({
				id,
				label: String(data.label || id),
				type,
				degree,
				links: 0,
				community: String(data.community || 'c1'),
				color: String(data.color || tokens.muted),
				size: Math.max(4, Number(data.size) || 14),
				x: node && Number.isFinite(node.x) ? node.x : 0,
				y: node && Number.isFinite(node.y) ? node.y : 0,
				z: node && Number.isFinite(node.z) ? (node.z as number) : 0,
				label3d,
				dim: ele.hasClass('faded'),
				path,
			});
		});
		cy.edges().forEach((ele) => {
			if (ele.hasClass('cg-rel-hidden') || ele.hasClass('cg-hidden')) return;
			const source = String(ele.data('source'));
			const target = String(ele.data('target'));
			if (!present.has(source) || !present.has(target)) return;
			const path = ele.hasClass('path');
			const dim = ele.hasClass('faded');
			links.push({
				id: ele.id(),
				source,
				target,
				relation: String(ele.data('relation') || ''),
				color: path ? String(tokens.selection) : dim ? String(tokens.muted) : String(ele.data('edgeColor') || tokens.edge),
				arrow: ele.data('arrow') === 'triangle',
				path,
				dim,
			});
		});
		// 3D physics works on the links actually drawn in this view: hidden
		// relation families must not pull nodes around.
		const linksById = new Map<string, Scene3DNode>();
		for (const node of nodes) linksById.set(node.id, node);
		for (const link of links) {
			linksById.get(link.source)!.links += 1;
			linksById.get(link.target)!.links += 1;
		}
		return {
			nodes,
			links,
			layout: state.layout === 'map' ? 'map' : 'force',
			spread: state.spread,
			labelMode,
			selected: state.selected,
			background: String(tokens.canvas),
			labelColor: String(tokens.node_label || '#e2f2ef'),
			muted: String(tokens.muted),
			selection: String(tokens.selection),
			animate: !prefersReducedMotion(),
		};
	}

	// Throttled, not debounced: the time machine drives refresh() every frame while
	// playing (and on every slider input while dragging), so a trailing debounce
	// would be reset forever and the 3D scene would stay frozen until it stopped.
	const scheduleScene3D = throttle(() => {
		if (scene3d && state.dim3d) scene3d.update(buildSceneSnapshot());
	}, 120);

	function syncScene3D(immediate = false): void {
		if (!scene3d || !state.dim3d) return;
		if (immediate) scene3d.update(buildSceneSnapshot());
		else scheduleScene3D();
	}

	async function setDim3D(on: boolean): Promise<void> {
		if (on) {
			if (!scene3d) {
				if (scene3dBusy) return;
				if (!webglAvailable()) {
					toast('3D needs WebGL — this browser or device has it disabled');
					return;
				}
				scene3dBusy = true;
				try {
					const module = await import('./graph3d');
					scene3d = module.createScene3D(sceneContainer, {
						onSelect: (id) => selectNode(id, false),
						onGrab: (id) => {
							if (!id) return;
							const label = lookup.get(id)?.label || id;
							toast(`Drag to move “${label}” · click it again to release`);
						},
						onContextLost: () => {
							toast('3D graphics context lost — back to 2D');
							void setDim3D(false);
						},
						onZoom: (ratio) => {
							if (state.dim3d) setZoomBadge(ratio);
						},
					});
					(window as unknown as Record<string, unknown>).nvoosGraph3D = scene3d;
				} catch (error) {
					console.error('3D view failed to load', error);
					toast('3D view failed to load — staying in 2D');
					return;
				} finally {
					scene3dBusy = false;
				}
			}
			state.dim3d = true;
			document.body.classList.add('mode-3d');
			scene3d.resize();
			scene3d.resume();
			syncScene3D(true);
			scene3d.fit(!prefersReducedMotion());
		} else {
			state.dim3d = false;
			document.body.classList.remove('mode-3d');
			scene3d?.pause();
			// The 2D stage was hidden: Cytoscape needs a resize and a layout again.
			explorer.cy.resize();
			if (state.layout === 'map') {
				if (Math.abs(state.spread - 1) > 0.0001) explorer.runLayout({ mode: 'map', spread: state.spread });
				fitVisible();
			} else {
				runLayoutDebounced();
			}
			if (state.selected) explorer.focus(state.selected);
		}
		// The drawer's 3D focal actions only exist while the 3D view is active:
		// re-render it so they appear (or go) with the view.
		if (state.selected) {
			const node = lookup.get(state.selected);
			if (node) renderDrawer(must('drawer'), node, drawerContext());
		}
		syncLayoutReadout();
		syncChips();
		refreshZoomBadge();
		writeHash();
	}

	dimButton.addEventListener('click', () => {
		void setDim3D(!state.dim3d);
	});

	// ── Exports ──────────────────────────────────────────────────────────
	must('ex-json').addEventListener('click', () => {
		download('nvoos-graph.json', 'application/json', JSON.stringify({ graph, meta }, null, 2));
	});
	must('ex-csv').addEventListener('click', () => {
		download('nvoos-graph.csv', 'text/csv', buildCsv(graph));
	});
	must('ex-graphml').addEventListener('click', () => {
		download('nvoos-graph.graphml', 'application/xml', buildGraphml(graph));
	});

	// ── Datalist for the path finder ─────────────────────────────────────
	const datalist = must('node-list');
	for (const node of [...graph.nodes].sort((a, b) => (b.degree || 0) - (a.degree || 0))) {
		datalist.append(el('option', { value: node.label }));
	}

	// ── Minimap ──────────────────────────────────────────────────────────
	createMinimap(must<HTMLCanvasElement>('minimap'), cy, (modelX, modelY) => {
		const zoom = cy.zoom();
		cy.pan({ x: cy.width() / 2 - modelX * zoom, y: cy.height() / 2 - modelY * zoom });
	});

	// ── Zoom & recenter controls (2D Cytoscape viewport, 3D orbit camera) ──
	const zoomBadge = must<HTMLSpanElement>('zoom-badge');
	const ZOOM_FACTOR_IN = 1.25;
	const ZOOM_FACTOR_OUT = 0.8;

	function setZoomBadge(ratio: number): void {
		const value = Number.isFinite(ratio) && ratio > 0 ? ratio : 1;
		const text = `${Math.max(1, Math.round(value * 100))}%`;
		if (zoomBadge.textContent !== text) zoomBadge.textContent = text;
	}

	function refreshZoomBadge(): void {
		if (state.dim3d) setZoomBadge(scene3d ? scene3d.getZoomRatio() : 1);
		else setZoomBadge(cy.zoom());
	}

	function zoomView(factor: number): void {
		if (state.dim3d) {
			if (!scene3d) return;
			scene3d.zoomBy(factor);
			refreshZoomBadge();
			return;
		}
		const level = Math.min(cy.maxZoom(), Math.max(cy.minZoom(), cy.zoom() * factor));
		cy.zoom({ level, renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } });
		refreshZoomBadge();
	}

	must('zoom-in').addEventListener('click', () => zoomView(ZOOM_FACTOR_IN));
	must('zoom-out').addEventListener('click', () => zoomView(ZOOM_FACTOR_OUT));
	must('zoom-fit').addEventListener('click', () => fitVisible(true));
	// The 2D viewport reports its own pan/zoom (wheel, drag, fit, focus); the
	// 3D scene reports through its onZoom callback.
	cy.on('zoom pan', () => {
		if (!state.dim3d) setZoomBadge(cy.zoom());
	});

	// ── Keyboard shortcuts ───────────────────────────────────────────────
	document.addEventListener('keydown', (event) => {
		const target = event.target as HTMLElement | null;
		const typing = target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable);
		if (event.key === '/' && !typing) {
			event.preventDefault();
			searchInput.focus();
			return;
		}
		if (event.key === 'Escape') {
			if (tourTimer) stopTour();
			else if (document.body.classList.contains('lens')) toggleLens(false);
			else if (state.selected) selectNode(null);
			return;
		}
		if (typing) return;
		if (event.key === 'f' || event.key === 'F') toggleLens();
		if (event.key === 't' || event.key === 'T') {
			if (tourTimer) stopTour();
			else startTour();
		}
		// Centre on the selected node: the same action as the drawer's recentre button.
		if (event.key === 'c' || event.key === 'C') {
			if (state.selected) {
				event.preventDefault();
				centreNode(state.selected);
			}
			return;
		}
		if (event.key === '+' || event.key === '=') {
			event.preventDefault();
			zoomView(ZOOM_FACTOR_IN);
			return;
		}
		if (event.key === '-' || event.key === '_') {
			event.preventDefault();
			zoomView(ZOOM_FACTOR_OUT);
			return;
		}
		if (event.key === '0') {
			event.preventDefault();
			fitVisible(true);
		}
	});

	// ── Rail toggle (small screens) ──────────────────────────────────────
	const railToggle = must<HTMLButtonElement>('rail-toggle');
	railToggle.addEventListener('click', () => {
		const open = document.body.classList.toggle('rail-open');
		railToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	});

	// ── Back to the profile ───────────────────────────────────────────────
	// GitHub strips target="_blank" from README links, so "Explore the live
	// graph →" opens the explorer in the same tab. Visitors who arrived from
	// github.com get returned in place (history.back); direct visitors follow
	// the plain link to the profile repository.
	const profileLink = must<HTMLAnchorElement>('profile-link');
	profileLink.addEventListener('click', (event) => {
		const fromGitHub = /^https?:\/\/(www\.)?github\.com\//i.test(document.referrer);
		if (fromGitHub && history.length > 1) {
			event.preventDefault();
			history.back();
		}
	});

	// ── Window resize: keep the framed view honest ────────────────────────
	// The initial fit is computed against the viewport at load time; without
	// this, resizing the window (or a late layout change) leaves the graph
	// overflowing the stage. Only re-fit while the visitor is not exploring
	// (no selection, no search query) so a deliberate zoom is never undone.
	let resizeTimer = 0;
	window.addEventListener('resize', () => {
		window.clearTimeout(resizeTimer);
		resizeTimer = window.setTimeout(() => {
			if (state.dim3d) {
				scene3d?.resize();
				return;
			}
			explorer.cy.resize();
			if (!state.selected && !state.query) fitVisible();
		}, 150);
	});

	// ── Initial paint ────────────────────────────────────────────────────
	refresh();
	refreshZoomBadge();
	syncLayoutReadout();
	explorer.applySizeScale(state.nodeScale);
	if (state.dim3d) {
		// A deep link straight into 3D skips the 2D force layout until it is needed.
		void setDim3D(true);
	} else if (state.layout === 'map') {
		if (Math.abs(state.spread - 1) > 0.0001) explorer.runLayout({ mode: 'map', spread: state.spread });
		fitVisible();
	} else {
		runLayoutDebounced();
	}
	if (state.selected) selectNode(state.selected, false);
}

let toastTimer = 0;
function toast(message: string): void {
	const node = document.getElementById('toast');
	if (!node) return;
	node.textContent = message;
	node.classList.add('show');
	window.clearTimeout(toastTimer);
	toastTimer = window.setTimeout(() => node.classList.remove('show'), 2200);
}

let announceTimer = 0;
function announce(message: string): void {
	const node = document.getElementById('toast');
	if (!node) return;
	node.textContent = message;
	node.classList.add('show');
	window.clearTimeout(announceTimer);
	announceTimer = window.setTimeout(() => node.classList.remove('show'), 1600);
}

boot().catch(showLoadError);
