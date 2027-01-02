// SPDX-License-Identifier: MIT
/**
 * @fileoverview Renders the static chrome: header stats, legend, detail drawer,
 * live pulse and the sortable table view.
 *
 * Invariant: node-derived strings are inserted with textContent (see util.el);
 * every link points at a public GitHub/WordPress.org/npm URL. The drawer never
 * mutates graph state — it calls back into the controller.
 */

import type { GraphNode, HistoryFile, Meta, NodeType, VisualConfig } from './types';
import type { Relation } from './graph';
import type { NudgeDirection } from './graph3d';
import { STATUS_LABELS, typeColor } from './theme';
import { el, fmt, fmtDate, fmtDateTime } from './util';

const TYPE_LABELS: Record<string, string> = {
	studio: 'Studio',
	product: 'Product',
	repo: 'Repository',
	toolkit: 'Toolkit',
	addon: 'Addon',
	example: 'Example',
	skill: 'Skill',
	agent: 'Agent',
	package: 'Package',
	proposal: 'Proposal',
	'doc-area': 'Docs',
	provider: 'Provider',
	listing: 'WP.org listing',
	tool: 'Tool',
};

export function typeLabel(type: string): string {
	return TYPE_LABELS[type] || type;
}

export function renderStats(target: HTMLElement, meta: Meta): void {
	const c = meta.counts;
	target.textContent = `${fmt(c.tools)} tools · ${fmt(c.skills)} skills · ${fmt(c.proposals)} proposals · ${fmt(c.packages)} packages · ${fmt(c.toolkits)} toolkits · ${fmt(c.addons)} addons · ${fmt(c.examples)} examples · ${fmt(c.docs)} docs`;
}

export function renderFresh(target: HTMLElement, meta: Meta): void {
	target.replaceChildren();
	const sha = meta.source.sha ? meta.source.sha.slice(0, 7) : meta.source.ref;
	target.append(
		el('span', { text: `Rebuilt ${fmtDateTime(meta.generated_at)} · ` }),
		el('a', {
			href: `https://github.com/${meta.source.repo}/commit/${meta.source.sha || ''}`,
			target: '_blank',
			rel: 'noopener noreferrer',
			title: `Source commit ${meta.source.sha || ''}`,
			text: sha,
		})
	);
}

const VISIT_KEY = 'nvoos-graph:last-visit';

interface StoredVisit {
	generated_at: string;
	counts: Partial<Meta['counts']>;
	release: string | null;
}

function readVisit(): StoredVisit | null {
	try {
		const raw = localStorage.getItem(VISIT_KEY);
		if (!raw) return null;
		const parsed = JSON.parse(raw) as Partial<StoredVisit>;
		if (!parsed || typeof parsed.generated_at !== 'string') return null;
		return {
			generated_at: parsed.generated_at,
			counts: parsed.counts && typeof parsed.counts === 'object' ? parsed.counts : {},
			release: typeof parsed.release === 'string' ? parsed.release : null,
		};
	} catch {
		return null;
	}
}

function writeVisit(meta: Meta): void {
	try {
		const record: StoredVisit = {
			generated_at: meta.generated_at,
			counts: {
				proposals: meta.counts.proposals,
				tools: meta.counts.tools,
				skills: meta.counts.skills,
				packages: meta.counts.packages,
				toolkits: meta.counts.toolkits,
				docs: meta.counts.docs,
			},
			release: meta.live.latest_release?.tag ?? null,
		};
		localStorage.setItem(VISIT_KEY, JSON.stringify(record));
	} catch {
		// Storage can be unavailable (private mode, storage blocked): the diff is
		// a nicety, never a requirement.
	}
}

/**
 * "Since you last visited" — compares this build with the last one this browser
 * saw (localStorage, same-origin only), then records the current build. Returns
 * true when there is something new to show. No cookies, no network.
 */
export function renderSinceLastVisit(target: HTMLElement, meta: Meta): boolean {
	target.replaceChildren();
	const previous = readVisit();
	writeVisit(meta);
	if (!previous || previous.generated_at === meta.generated_at) return false;

	const parts: string[] = [];
	const delta = (before: number | undefined, after: number, one: string, many: string): void => {
		if (typeof before !== 'number' || !Number.isFinite(before)) return;
		const change = after - before;
		if (!change) return;
		parts.push(`${change > 0 ? '+' : ''}${fmt(change)} ${Math.abs(change) === 1 ? one : many}`);
	};
	delta(previous.counts.proposals, meta.counts.proposals, 'proposal', 'proposals');
	delta(previous.counts.tools, meta.counts.tools, 'tool', 'tools');
	delta(previous.counts.skills, meta.counts.skills, 'skill', 'skills');
	delta(previous.counts.packages, meta.counts.packages, 'package', 'packages');
	delta(previous.counts.toolkits, meta.counts.toolkits, 'toolkit', 'toolkits');
	const release = meta.live.latest_release?.tag ?? null;
	if (release && previous.release && release !== previous.release) parts.push('1 new release');
	if (!parts.length) return false;

	target.append(el('div', { text: `Since your last visit (${fmtDate(previous.generated_at)}): ${parts.join(' · ')}` }));
	return true;
}

export function renderLegend(
	target: HTMLElement,
	types: NodeType[],
	visual: VisualConfig,
	activeTypes: Set<NodeType>,
	onToggle: (type: NodeType) => void
): void {
	target.replaceChildren();
	for (const type of types) {
		const button = el('button', { class: 'legend-item', type: 'button', 'aria-pressed': activeTypes.has(type) ? 'true' : 'false' });
		button.append(
			el('span', { class: 'legend-swatch', style: `background:${typeColor(visual, type)}` }),
			el('span', { text: typeLabel(type) })
		);
		button.addEventListener('click', () => onToggle(type));
		target.append(button);
	}
}

export function renderPulse(target: HTMLElement, meta: Meta, history: HistoryFile): void {
	target.replaceChildren();
	const live = meta.live;
	const rows: [string, string][] = [];
	if (live.latest_release) rows.push(['Latest release', live.latest_release.tag]);
	if (live.stars !== null) rows.push(['Stars', fmt(live.stars)]);
	if (live.followers !== null) rows.push(['Followers', fmt(live.followers)]);
	if (live.npm_weekly_total) rows.push(['npm / week', fmt(live.npm_weekly_total)]);
	const wp = Object.values(live.wp || {});
	if (wp.length) {
		rows.push(['WP.org installs', wp.map((p) => `${p.slug} ${fmt(p.active_installs)}`).join(' · ')]);
	}
	if (rows.length) {
		const dl = el('dl');
		for (const [key, value] of rows) {
			dl.append(el('dt', { text: key }), el('dd', { text: value }));
		}
		target.append(dl);
	}

	// Sparkline of the daily history (stars + proposals).
	const days = history.days || [];
	if (days.length > 1) {
		const values = days.map((day) => Number(day.proposals ?? 0));
		const min = Math.min(...values);
		const max = Math.max(...values);
		const points = values
			.map((value, index) => {
				const x = (index / (values.length - 1)) * 160;
				const y = 34 - (max === min ? 17 : ((value - min) / (max - min)) * 30);
				return `${x.toFixed(1)},${y.toFixed(1)}`;
			})
			.join(' ');
		const svgNs = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS(svgNs, 'svg');
		svg.setAttribute('viewBox', '0 0 160 40');
		svg.setAttribute('width', '160');
		svg.setAttribute('height', '40');
		svg.setAttribute('role', 'img');
		svg.setAttribute('aria-label', `Proposal count over ${days.length} recorded days`);
		const polyline = document.createElementNS(svgNs, 'polyline');
		polyline.setAttribute('points', points);
		polyline.setAttribute('fill', 'none');
		polyline.setAttribute('stroke', '#7c9ff2');
		polyline.setAttribute('stroke-width', '1.5');
		svg.append(polyline);
		target.append(
			el('div', { class: 'muted small', text: `Proposals over ${days.length} recorded ${days.length === 1 ? 'day' : 'days'}` }),
			svg
		);
	}

	const activity = live.activity || [];
	if (activity.length) {
		const list = el('ul');
		for (const item of activity.slice(0, 10)) {
			const li = el('li');
			li.append(
				el('a', {
					href: item.url,
					target: '_blank',
					rel: 'noopener noreferrer',
					title: `${item.sha.slice(0, 7)} · ${fmtDateTime(item.date)}`,
					text: item.subject,
				})
			);
			list.append(li);
		}
		target.append(el('div', { class: 'muted small', text: 'Recent commits' }), list);
	}

	if (!target.childElementCount) {
		target.append(el('div', { class: 'muted small', text: 'Live metrics were not collected in this build.' }));
	}
}

export interface DrawerContext {
	meta: Meta;
	visual: VisualConfig;
	adjacency: Map<string, Relation[]>;
	nodesById: Map<string, GraphNode>;
	expanded: Set<string>;
	onSelect: (id: string) => void;
	onClose: () => void;
	onToggleTools: (id: string) => void;
	/** Turn the view to this node (the focal action): the 3D orbit target, or the 2D viewport centre. */
	onRecentre?: (id: string) => void;
	/** 3D view only: move this node in the view plane (the single-pointer drag alternative). */
	onNudge?: (id: string, direction: NudgeDirection, big: boolean) => void;
}

function repoUrlFor(meta: Meta, path: string | undefined): string | null {
	if (!path) return null;
	const base = `https://github.com/${meta.source.repo}`;
	const ref = meta.source.sha || meta.source.ref;
	return `${base}/blob/${ref}/${path.split('/').map(encodeURIComponent).join('/')}`;
}

function relationButton(relation: Relation, ctx: DrawerContext): HTMLElement {
	const other = ctx.nodesById.get(relation.other);
	const button = el('button', { class: 'rel-button', type: 'button' });
	const arrow = relation.direction === 'out' ? '→' : '←';
	button.append(
		el('span', { class: 'rel-type', text: relation.edge.type }),
		el('span', { text: arrow }),
		el('span', { text: other ? other.label : relation.other })
	);
	button.addEventListener('click', () => ctx.onSelect(relation.other));
	return button;
}

export function renderDrawer(target: HTMLElement, node: GraphNode, ctx: DrawerContext): void {
	target.replaceChildren();
	target.hidden = false;

	const close = el('button', { class: 'close', type: 'button', 'aria-label': 'Close details', text: '×' });
	close.addEventListener('click', ctx.onClose);

	const badge = el('span', { class: 'badge' });
	badge.append(
		el('span', { class: 'legend-swatch', style: `background:${typeColor(ctx.visual, node.type)};display:inline-block` }),
		el('span', { text: typeLabel(node.type) })
	);
	target.append(el('div', { class: 'drawer-head' }, badge, close));
	target.append(el('h2', { text: node.label }));

	if (node.type === 'proposal' && node.status) {
		target.append(el('span', { class: 'badge', text: STATUS_LABELS[node.status] || node.status }));
	}

	if (node.summary) target.append(el('p', { text: node.summary }));

	// Open-in-repo link.
	const href = node.url || repoUrlFor(ctx.meta, node.path);
	if (href) {
		target.append(
			el(
				'p',
				{},
				el('a', { href, target: '_blank', rel: 'noopener noreferrer', text: node.path ? 'Open source in repo ↗' : 'Open in GitHub ↗' })
			)
		);
	}

	// Focal actions: centre the view on this node; in 3D, move it in the view
	// plane without dragging (WCAG 2.2 SC 2.5.7 single-pointer alternative).
	if (ctx.onRecentre || ctx.onNudge) {
		const actions = el('div', { class: 'drawer-actions' });
		if (ctx.onRecentre) {
			const onRecentre = ctx.onRecentre;
			const recentre = el('button', {
				class: 'button',
				type: 'button',
				text: `Recentre on “${node.label}”`,
				'aria-label': `Recentre the view on ${node.label}`,
			});
			recentre.addEventListener('click', () => onRecentre(node.id));
			actions.append(recentre);
		}
		if (ctx.onNudge) {
			const onNudge = ctx.onNudge;
			const pad = el('div', { class: 'move-pad', role: 'group', 'aria-label': `Move ${node.label} in the view plane` });
			const nudgeButton = (direction: NudgeDirection, glyph: string, label: string): HTMLButtonElement => {
				const button = el('button', {
					class: 'button move-button',
					type: 'button',
					text: glyph,
					'aria-label': label,
					title: `${label} — Shift-click moves three times as far`,
				});
				button.addEventListener('click', (event) => onNudge(node.id, direction, event.shiftKey));
				return button;
			};
			const spacer = (): HTMLElement => el('span', { class: 'move-spacer', 'aria-hidden': 'true' });
			pad.append(
				spacer(),
				nudgeButton('up', '↑', `Move ${node.label} up`),
				spacer(),
				nudgeButton('left', '←', `Move ${node.label} left`),
				nudgeButton('down', '↓', `Move ${node.label} down`),
				nudgeButton('right', '→', `Move ${node.label} right`)
			);
			actions.append(
				pad,
				el('p', {
					class: 'muted small',
					text: 'Moves the ball in the view plane — Shift-click moves three times as far. Dragging the ball does the same.',
				})
			);
		}
		target.append(actions);
	}

	// Toolkit expansion.
	const toolCount = Number(node.metrics?.tools ?? NaN);
	if (node.type === 'toolkit' && Number.isFinite(toolCount) && toolCount > 0) {
		const expanded = ctx.expanded.has(node.id);
		const button = el('button', {
			class: 'button',
			type: 'button',
			'aria-pressed': expanded ? 'true' : 'false',
			'data-drawer-action': 'toggle-tools',
			text: expanded ? `Hide ${toolCount} tools` : `Show ${toolCount} tools`,
		});
		button.addEventListener('click', () => ctx.onToggleTools(node.id));
		target.append(el('p', {}, button));
	}

	const meta = el('dl', { class: 'meta-grid' });
	meta.append(el('dt', { text: 'Degree' }), el('dd', { text: String(node.degree || 0) }));
	if (node.community) meta.append(el('dt', { text: 'Community' }), el('dd', { text: node.community }));
	if (node.wing) meta.append(el('dt', { text: 'Wing' }), el('dd', { text: node.wing }));
	if (node.room) meta.append(el('dt', { text: 'Room' }), el('dd', { text: node.room }));
	if (node.heat) meta.append(el('dt', { text: 'Heat' }), el('dd', { text: `${node.heat} in the last 14 days` }));
	if (node.created_at) meta.append(el('dt', { text: 'Created' }), el('dd', { text: fmtDate(node.created_at) }));
	if (node.updated_at) meta.append(el('dt', { text: 'Updated' }), el('dd', { text: fmtDate(node.updated_at) }));
	for (const [key, value] of Object.entries(node.metrics || {})) {
		if (value === null || value === undefined || typeof value === 'object') continue;
		if (key === 'pushed_at') continue;
		meta.append(el('dt', { text: key.replace(/_/g, ' ') }), el('dd', { text: String(value) }));
	}
	if (node.path) meta.append(el('dt', { text: 'Path' }), el('dd', { text: node.path }));
	target.append(meta);

	const relations = ctx.adjacency.get(node.id) || [];
	if (relations.length) {
		const byType = new Map<string, Relation[]>();
		for (const relation of relations) {
			if (!byType.has(relation.edge.type)) byType.set(relation.edge.type, []);
			byType.get(relation.edge.type)!.push(relation);
		}
		for (const [type, list] of byType) {
			target.append(el('h3', { text: `${type} · ${list.length}` }));
			const wrap = el('div', { class: 'rel-list' });
			for (const relation of list.slice(0, 24)) wrap.append(relationButton(relation, ctx));
			target.append(wrap);
		}
	}
}

export interface TableView {
	update(nodes: GraphNode[], onSelect: (id: string, viaKeyboard: boolean) => void): void;
}

type SortKey = 'label' | 'type' | 'degree' | 'status' | 'changed';

export function createTableView(wrap: HTMLElement, countEl: HTMLElement): TableView {
	let sortKey: SortKey = 'degree';
	let direction = -1;
	let rows: GraphNode[] = [];
	let select: (id: string, viaKeyboard: boolean) => void = () => {};

	const columns: { key: SortKey; label: string }[] = [
		{ key: 'label', label: 'Node' },
		{ key: 'type', label: 'Type' },
		{ key: 'degree', label: 'Degree' },
		{ key: 'status', label: 'Status' },
		{ key: 'changed', label: 'Updated' },
	];

	function value(node: GraphNode, key: SortKey): string | number {
		if (key === 'label') return node.label.toLowerCase();
		if (key === 'degree') return node.degree || 0;
		if (key === 'status') return node.status || '';
		if (key === 'changed') return node.updated_at || '';
		return node.type;
	}

	function render(): void {
		const sorted = [...rows].sort((a, b) => {
			const av = value(a, sortKey);
			const bv = value(b, sortKey);
			if (av === bv) return 0;
			return (av < bv ? -1 : 1) * direction;
		});
		const table = el('table');
		const head = el('tr');
		for (const column of columns) {
			const th = el('th', {
				text: `${column.label}${sortKey === column.key ? (direction === -1 ? ' ↓' : ' ↑') : ''}`,
				tabindex: '0',
			});
			const activate = (): void => {
				if (sortKey === column.key) direction = -direction;
				else {
					sortKey = column.key;
					direction = column.key === 'label' ? 1 : -1;
				}
				render();
			};
			th.addEventListener('click', activate);
			th.addEventListener('keydown', (event) => {
				if (event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					activate();
				}
			});
			head.append(th);
		}
		table.append(el('thead', {}, head));
		const body = el('tbody');
		for (const node of sorted.slice(0, 400)) {
			const tr = el('tr', { class: 'node-row', tabindex: '0', 'data-id': node.id });
			tr.append(
				el('td', { text: node.label }),
				el('td', { text: typeLabel(node.type) }),
				el('td', { text: String(node.degree || 0) }),
				el('td', { text: node.status || '' }),
				el('td', { text: node.updated_at ? fmtDate(node.updated_at) : '' })
			);
			tr.addEventListener('click', () => select(node.id, false));
			tr.addEventListener('keydown', (event) => {
				if (event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					select(node.id, true);
				}
			});
			body.append(tr);
		}
		table.append(body);
		wrap.replaceChildren(table);
		countEl.textContent = rows.length > 400 ? `${rows.length} nodes (first 400 shown)` : `${rows.length} nodes`;
	}

	return {
		update(nodes, onSelect) {
			rows = nodes;
			select = onSelect;
			render();
		},
	};
}
