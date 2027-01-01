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
import { createExplorer, type Explorer } from './graph';
import { createTableView, renderDrawer, renderFresh, renderLegend, renderPulse, renderSinceLastVisit, renderStats, typeLabel } from './panels';
import { BASIS_OPTIONS, themeTokens, typeColor } from './theme';
import type { Basis, GraphNode, VisualConfig } from './types';
import { debounce, download, el, prefersReducedMotion } from './util';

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
	{ id: 'skills', label: 'Skills & agents', types: ['skill', 'agent', 'repo'], basis: 'type' },
	{ id: 'repos', label: 'Repos', types: ['repo', 'product'], basis: 'type' },
	{ id: 'packages', label: 'Packages', types: ['package', 'provider', 'toolkit'], basis: 'type' },
	{ id: 'docs', label: 'Docs', types: ['doc-area', 'repo'], basis: 'type' },
	{ id: 'addons', label: 'Addons & examples', types: ['addon', 'example', 'product', 'repo'], basis: 'type' },
	{ id: 'everything', label: 'Everything', types: [...ALL_TYPES], basis: 'community' },
];

interface State {
	view: string;
	types: Set<NodeTypeLike>;
	basis: Basis;
	query: string;
	selected: string | null;
	time: number;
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
	const requestedView = VIEWS.find((view) => view.id === params.get('view')) || VIEWS[0];
	const requestedBasis = BASIS_OPTIONS.find((option) => option.id === params.get('by'))?.id;
	const requestedTypes = (params.get('types') || '')
		.split(',')
		.map((value) => value.trim())
		.filter((value): value is NodeTypeLike => (ALL_TYPES as string[]).includes(value));
	const requestedTime = params.has('t') ? Number(params.get('t')) : NaN;

	const state: State = {
		view: params.has('types') ? 'custom' : requestedView.id,
		types: new Set(requestedTypes.length ? requestedTypes : requestedView.types),
		basis: requestedBasis || requestedView.basis,
		query: params.get('q') || '',
		selected: params.get('n') || null,
		time: Number.isFinite(requestedTime) && requestedTime >= 0 && requestedTime <= 1 ? requestedTime : 1,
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

	function toggleType(type: NodeTypeLike): void {
		if (state.types.has(type)) state.types.delete(type);
		else state.types.add(type);
		state.view = 'custom';
		clearPath();
		refresh();
	}

	function applyView(view: ViewPreset): void {
		state.view = view.id;
		state.types = new Set(view.types);
		state.basis = view.basis;
		explorer.applyBasis(state.basis);
		clearPath();
		refresh();
		fitVisible();
	}

	function syncChips(): void {
		for (const [id, button] of viewButtons) button.setAttribute('aria-pressed', state.view === id ? 'true' : 'false');
		for (const [id, button] of basisButtons) button.setAttribute('aria-pressed', state.basis === id ? 'true' : 'false');
		for (const [type, button] of typeButtons) button.setAttribute('aria-pressed', state.types.has(type) ? 'true' : 'false');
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

	function fitVisible(): void {
		if (currentVisible.size) explorer.fit(currentVisible);
	}

	// ── Path finder ──────────────────────────────────────────────────────
	const pathA = must<HTMLInputElement>('path-a');
	const pathB = must<HTMLInputElement>('path-b');
	const pathResult = must<HTMLDivElement>('path-result');

	function clearPath(): void {
		explorer.clearPath();
		pathResult.textContent = '';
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
		const path = shortestPath(explorer.adjacency, from.id, to.id, currentVisible);
		if (!path) {
			explorer.clearPath();
			pathResult.textContent = `No path between “${from.label}” and “${to.label}” in this view — try Everything.`;
			return;
		}
		const edgeIds = edgeIdsAlong(graph, path);
		explorer.showPath(path, edgeIds);
		pathResult.textContent = `${path.length - 1} hop${path.length - 1 === 1 ? '' : 's'}: ${path
			.map((id) => lookup.get(id)?.label || id)
			.join(' → ')}`;
		explorer.focus(from.id);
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
		if (elements.length) cy.add(elements);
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
			if (node) renderDrawer(must('drawer'), node, drawerContext());
		}
	}

	// ── Detail drawer ────────────────────────────────────────────────────
	function drawerContext() {
		return {
			meta,
			visual,
			adjacency: explorer.adjacency,
			nodesById: lookup,
			expanded: new Set(expandedTools.keys()),
			onSelect: (id: string) => selectNode(id, true),
			onClose: () => selectNode(null),
			onToggleTools: (id: string) => toggleTools(id),
		};
	}

	function selectNode(id: string | null, focus = false): void {
		state.selected = id;
		explorer.select(id);
		const drawer = must('drawer');
		if (!id) {
			drawer.hidden = true;
			drawer.replaceChildren();
			writeHash();
			return;
		}
		const node = lookup.get(id);
		if (node) {
			renderDrawer(drawer, node, drawerContext());
			if (focus) explorer.focus(id);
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
			return;
		}
		const matches = matchNodes(graph.nodes, query);
		const visibleMatches = new Set([...matches].filter((id) => currentVisible.has(id)));
		explorer.applyMatches(visibleMatches);
		searchMeta.textContent = `${visibleMatches.size} match${visibleMatches.size === 1 ? '' : 'es'}${visibleMatches.size ? ' — Enter opens the first' : ''}`;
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
		table.update(visibleNodes, (id) => selectNode(id, true));
	}, 250);

	function refresh(): void {
		const { visible, hot } = computeVisible();
		currentVisible = visible;
		explorer.applyVisibility(visible);
		explorer.applyHot(hot);
		applySearch();
		syncChips();
		renderLegend(legendBox, presentTypes, visual, state.types, (type) => toggleType(type));
		refreshTable();
		timeOut.textContent = timeLabel();
		writeHash();
	}

	function writeHash(): void {
		const next = new URLSearchParams();
		if (state.view !== 'overview') next.set('view', state.view);
		if (state.view === 'custom') next.set('types', [...state.types].join(','));
		if (state.basis !== 'type') next.set('by', state.basis);
		if (state.query) next.set('q', state.query);
		if (state.selected) next.set('n', state.selected);
		if (state.time < 0.999) next.set('t', state.time.toFixed(3));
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
			explorer.focus(id, 1.2);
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
	});

	// ── Rail toggle (small screens) ──────────────────────────────────────
	const railToggle = must<HTMLButtonElement>('rail-toggle');
	railToggle.addEventListener('click', () => {
		const open = document.body.classList.toggle('rail-open');
		railToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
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
			explorer.cy.resize();
			if (!state.selected && !state.query) fitVisible();
		}, 150);
	});

	// ── Initial paint ────────────────────────────────────────────────────
	refresh();
	fitVisible();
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
