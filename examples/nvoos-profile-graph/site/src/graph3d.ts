// SPDX-License-Identifier: MIT
/**
 * @fileoverview Opt-in 3D view of the living graph (Three.js via 3d-force-graph).
 *
 * Invariant: main.ts loads this module with a dynamic import only when the
 * visitor turns 3D on, so the default 2D payload stays untouched. The module
 * renders one plain snapshot of the visible elements — it never reads graph
 * data or app state — mirrors the 2D colours/sizes/relations, freezes itself
 * under reduced motion, and reports a lost WebGL context instead of throwing.
 * The 2D explorer (search, table view, detail drawer) remains the accessible
 * baseline: a WebGL canvas cannot be reached by keyboard or screen readers.
 */

import ForceGraph3D from '3d-force-graph';
import type { ForceGraph3DInstance } from '3d-force-graph';
import * as THREE from 'three';

export interface Scene3DNode {
	id: string;
	label: string;
	type: string;
	degree: number;
	/** Links actually drawn in this view (hidden relation families excluded). */
	links: number;
	community: string;
	color: string;
	size: number;
	x: number;
	y: number;
	z: number;
	label3d: boolean;
	dim: boolean;
	path: boolean;
}

export interface Scene3DLink {
	id: string;
	source: string;
	target: string;
	relation: string;
	color: string;
	arrow: boolean;
	path: boolean;
	dim: boolean;
}

export interface Scene3DSnapshot {
	nodes: Scene3DNode[];
	links: Scene3DLink[];
	layout: 'map' | 'force';
	spread: number;
	labelMode: 'auto' | 'all' | 'key' | 'off';
	background: string;
	labelColor: string;
	muted: string;
	selection: string;
	animate: boolean;
}

export interface Scene3DHandle {
	update(snapshot: Scene3DSnapshot): void;
	focus(id: string, animate?: boolean): void;
	fit(animate?: boolean): void;
	pause(): void;
	resume(): void;
	resize(): void;
	dispose(): void;
}

export interface Scene3DOptions {
	onSelect(id: string | null): void;
	onContextLost(): void;
}

interface NodeObj {
	id: string;
	label: string;
	type: string;
	degree: number;
	links: number;
	community: string;
	color: string;
	size: number;
	label3d: boolean;
	dim: boolean;
	path: boolean;
	x: number;
	y: number;
	z: number;
	vx?: number;
	vy?: number;
	vz?: number;
	fx?: number;
	fy?: number;
	fz?: number;
}

interface LinkObj {
	id: string;
	source: string | NodeObj;
	target: string | NodeObj;
	relation: string;
	color: string;
	arrow: boolean;
	path: boolean;
	dim: boolean;
}

interface SpriteEntry {
	key: string;
	sprite: THREE.Sprite;
}

/** Force ticks before the 3D layout freezes — enough to settle, short enough to feel instant. */
const FORCE_TICKS = 160;
const FORCE_MS = 5000;
const WARMUP_TICKS = 12;
const SPREAD_MIN = 0.5;
const SPREAD_MAX = 2.5;
const CAMERA_FOCUS_DISTANCE = 150;
// Sprite labels use screen-space scale (sizeAttenuation off): the scale is a
// fraction of the viewport height, so text stays a readable constant size at
// any zoom (0.022 ≈ 18 px pill on an 810 px stage).
const LABEL_SCREEN_HEIGHT = 0.022;
const MAX_LABEL_CHARS = 38;
// Zoom-depth label bands (the 3D twin of the 2D auto mode's zoom thinning and
// the Content Graph's zoom-band cluster LoD): camera distance is measured
// against the scene radius — far shows only anchors, zooming in reveals
// ever more degree bands.
const LABEL_BANDS = {
	farDistance: 1.7,
	midDistance: 1.05,
	nearDistance: 0.55,
} as const;
const BAND_KEY = 0;
const BAND_BUSY = 1;
const BAND_MEDIUM = 2;
const BAND_ALL = 3;

// Same link springs as the builder's 2D layout (tool/lib/layout.mjs): clusters
// pull tight, similarity links stay long and soft, so the 3D force view reads
// like the Clusters 2D layout rather than a hairball.
const LINK_DISTANCE: Record<string, number> = {
	depends_on: 34,
	related_to: 170,
	belongs_to: 46,
	contains: 70,
	uses: 42,
	published_as: 44,
	owns: 88,
	documents: 46,
	implements: 46,
};
const LINK_STRENGTH: Record<string, number> = {
	related_to: 0.05,
	belongs_to: 0.45,
	contains: 0.4,
	owns: 0.4,
	depends_on: 0.4,
};
const DEFAULT_LINK_STRENGTH = 0.32;
// Pulls every node toward the origin — the 3D twin of the builder's forceX/forceY
// gravity. Without it, isolated nodes (degree 0) drift away under charge alone
// and the auto-fit frames the strays instead of the graph.
const GRAVITY = 0.08;

interface GravityForce {
	(alpha: number): void;
	initialize(nodes: NodeObj[]): void;
}

function makeGravity(strength: number): GravityForce {
	let nodes: NodeObj[] = [];
	const force = ((alpha: number) => {
		const k = strength * alpha;
		for (const node of nodes) {
			if (node.fx != null || node.fy != null || node.fz != null) continue;
			node.vx = (node.vx || 0) - (node.x || 0) * k;
			node.vy = (node.vy || 0) - (node.y || 0) * k;
			node.vz = (node.vz || 0) - (node.z || 0) * k;
		}
	}) as GravityForce;
	force.initialize = (next: NodeObj[]): void => {
		nodes = next;
	};
	return force;
}

type D3ForceArg = Parameters<ForceGraph3DInstance<NodeObj, LinkObj>['d3Force']>[1];

function clampSpread(spread: number): number {
	return Math.min(SPREAD_MAX, Math.max(SPREAD_MIN, Number.isFinite(spread) ? spread : 1));
}

function volume(size: number): number {
	const radius = Math.max(2, size) / 2;
	return radius * radius * radius;
}

function escapeHtml(text: string): string {
	return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function shortLabel(text: string): string {
	return text.length > MAX_LABEL_CHARS ? `${text.slice(0, MAX_LABEL_CHARS - 1)}…` : text;
}

function tooltipFor(node: NodeObj): string {
	const count = node.degree ? ` · ${node.degree} link${node.degree === 1 ? '' : 's'}` : '';
	return `${escapeHtml(node.label)}<br>${escapeHtml(node.type)}${count}`;
}

/**
 * 3D version of the 2D Map layout: builder x/y, wings as depth floors, and
 * `spread` pushing community clusters apart around the global centroid (x/y
 * only — z is the wing floor and must stay intact).
 */
function computeMapPositions(nodes: Scene3DNode[], spread: number): Map<string, { x: number; y: number }> {
	const limit = clampSpread(spread);
	const points = nodes.filter((node) => Number.isFinite(node.x) && Number.isFinite(node.y));
	const out = new Map<string, { x: number; y: number }>();
	if (!points.length) return out;
	let gx = 0;
	let gy = 0;
	for (const node of points) {
		gx += node.x;
		gy += node.y;
	}
	gx /= points.length;
	gy /= points.length;
	const clusters = new Map<string, { x: number; y: number; count: number }>();
	for (const node of points) {
		const key = node.community || 'c1';
		const cluster = clusters.get(key) || { x: 0, y: 0, count: 0 };
		cluster.x += node.x;
		cluster.y += node.y;
		cluster.count += 1;
		clusters.set(key, cluster);
	}
	for (const cluster of clusters.values()) {
		cluster.x /= cluster.count;
		cluster.y /= cluster.count;
	}
	for (const node of points) {
		const cluster = clusters.get(node.community || 'c1') || { x: gx, y: gy };
		out.set(node.id, {
			x: gx + (cluster.x - gx) * limit + (node.x - cluster.x),
			y: gy + (cluster.y - gy) * limit + (node.y - cluster.y),
		});
	}
	return out;
}

function drawPill(context: CanvasRenderingContext2D, width: number, height: number, radius: number): void {
	context.beginPath();
	if (typeof context.roundRect === 'function') context.roundRect(0, 0, width, height, radius);
	else context.rect(0, 0, width, height);
	context.fill();
}

/** A canvas-text label sprite — crisp text without a second font library. */
function makeLabelSprite(text: string, color: string): THREE.Sprite {
	const canvas = document.createElement('canvas');
	const font = '600 28px system-ui, -apple-system, "Segoe UI", sans-serif';
	const height = 40;
	let width = 96;
	const measure = canvas.getContext('2d');
	const shown = shortLabel(text);
	if (measure) {
		measure.font = font;
		width = Math.max(48, Math.ceil(measure.measureText(shown).width) + 20);
	}
	canvas.width = width;
	canvas.height = height;
	const draw = canvas.getContext('2d');
	if (draw) {
		draw.font = font;
		draw.textBaseline = 'middle';
		draw.fillStyle = 'rgba(5, 19, 21, 0.82)';
		drawPill(draw, width, height, 10);
		draw.fillStyle = color;
		draw.fillText(shown, 10, height / 2 + 1);
	}
	const texture = new THREE.CanvasTexture(canvas);
	texture.colorSpace = THREE.SRGBColorSpace;
	texture.minFilter = THREE.LinearFilter;
	const material = new THREE.SpriteMaterial({
		map: texture,
		transparent: true,
		depthTest: false,
		depthWrite: false,
		sizeAttenuation: false,
	});
	const sprite = new THREE.Sprite(material);
	sprite.scale.set((width / height) * LABEL_SCREEN_HEIGHT, LABEL_SCREEN_HEIGHT, 1);
	// Anchor the pill above the node centre (screen-space, independent of zoom).
	sprite.center.set(0.5, -1.05);
	sprite.renderOrder = 20;
	return sprite;
}

export function createScene3D(container: HTMLElement, options: Scene3DOptions): Scene3DHandle {
	// The bundled d.ts only types the default NodeObject/LinkObject pair; the
	// instance is cast once to our node/link shapes (they satisfy its constraints).
	const graph = new ForceGraph3D(container, { controlType: 'orbit' }) as unknown as ForceGraph3DInstance<NodeObj, LinkObj>;
	const nodeObjects = new Map<string, NodeObj>();
	const linkObjects = new Map<string, LinkObj>();
	const labelSprites = new Map<string, SpriteEntry>();
	let labelState = new Map<string, { text: string; color: string; band: number }>();
	let currentBand = BAND_KEY;
	let sceneRadius = 0;
	const sceneCentre = new THREE.Vector3();
	let labelRefreshTimer = 0;
	let lastStructure = '';
	let lastLabels = '';
	let lastAppearance = '';
	let paused = false;
	let disposed = false;
	let interacted = false;
	let animate = true;
	let currentLayout: 'map' | 'force' = 'force';
	let engineSettled = true;
	let fitFrame = 0;

	const colorAccessor = (node: NodeObj): string => node.color;
	const valAccessor = (node: NodeObj): number => volume(node.size);
	const linkColorAccessor = (link: LinkObj): string => link.color;
	const arrowLengthAccessor = (link: LinkObj): number => (link.arrow ? 4 : 0);
	const arrowColorAccessor = (link: LinkObj): string => link.color;

	function disposeSprite(id: string): void {
		const entry = labelSprites.get(id);
		if (!entry) return;
		entry.sprite.material.map?.dispose();
		entry.sprite.material.dispose();
		labelSprites.delete(id);
	}

	function spriteFor(node: NodeObj): THREE.Sprite | null {
		const entry = labelState.get(node.id);
		if (!entry || entry.band > currentBand) return null;
		const key = `${entry.text}|${entry.color}`;
		const cached = labelSprites.get(node.id);
		if (cached && cached.key === key) return cached.sprite;
		if (cached) disposeSprite(node.id);
		const sprite = makeLabelSprite(entry.text, entry.color);
		labelSprites.set(node.id, { key, sprite });
		return sprite;
	}

	graph
		.width(Math.max(1, container.clientWidth))
		.height(Math.max(1, container.clientHeight))
		.nodeId('id')
		.nodeRelSize(1)
		.nodeVal(valAccessor)
		.nodeColor(colorAccessor)
		.nodeOpacity(0.92)
		.nodeResolution(10)
		.nodeThreeObjectExtend(true)
		.nodeThreeObject(((node: NodeObj) => spriteFor(node)) as unknown as (node: NodeObj) => THREE.Object3D)
		.nodeLabel((node: NodeObj) => tooltipFor(node))
		.linkColor(linkColorAccessor)
		.linkOpacity(0.45)
		.linkWidth(0)
		.linkDirectionalArrowLength(arrowLengthAccessor)
		.linkDirectionalArrowRelPos(1)
		.linkDirectionalArrowResolution(6)
		.linkDirectionalArrowColor(arrowColorAccessor)
		.cooldownTicks(0)
		.cooldownTime(0)
		.warmupTicks(0)
		.d3AlphaDecay(0.035)
		.d3VelocityDecay(0.35)
		.showNavInfo(true)
		.onNodeClick((node: NodeObj) => options.onSelect(String(node.id)))
		.onBackgroundClick(() => options.onSelect(null))
		.onEngineStop(() => {
			// The force layout settles after the initial fit: frame the settled
			// cloud once, unless the visitor has already moved or focused the camera.
			engineSettled = true;
			measureScene();
			const band = computeBand();
			if (band !== currentBand) {
				currentBand = band;
				scheduleBandRefresh();
			}
			if (currentLayout !== 'force' || interacted || disposed) return;
			scheduleFit(animate);
		});

	const controls = graph.controls() as
		| { addEventListener?: (type: string, handler: () => void) => void; target?: THREE.Vector3 }
		| undefined;
	controls?.addEventListener?.('start', () => {
		interacted = true;
	});
	controls?.addEventListener?.('change', () => {
		// Zoom-depth LOD: a dolly across a band threshold swaps the label set.
		const band = computeBand();
		if (band === currentBand) return;
		currentBand = band;
		scheduleBandRefresh();
	});

	const canvas = graph.renderer().domElement;
	canvas.addEventListener(
		'webglcontextlost',
		(event: Event) => {
			event.preventDefault();
			options.onContextLost();
		},
		false
	);

	function applyEngineMode(layout: 'map' | 'force'): void {
		if (layout === 'map') {
			// No ticks: the builder's x/y/z are the layout, so nothing may move.
			graph.cooldownTicks(0).cooldownTime(0).warmupTicks(0);
			return;
		}
		if (!animate) {
			// Reduced motion: settle the layout synchronously before the first
			// frame instead of animating it — the end state is identical.
			graph.cooldownTicks(0).cooldownTime(0).warmupTicks(FORCE_TICKS);
			return;
		}
		graph.cooldownTicks(FORCE_TICKS).cooldownTime(FORCE_MS).warmupTicks(WARMUP_TICKS);
	}

	/** Centre + radius of the scene currently in the graph, for the depth bands. */
	function measureScene(): void {
		const nodes = graph.graphData().nodes as NodeObj[];
		if (!nodes.length) {
			sceneRadius = 0;
			return;
		}
		let cx = 0;
		let cy = 0;
		let cz = 0;
		for (const node of nodes) {
			cx += node.x || 0;
			cy += node.y || 0;
			cz += node.z || 0;
		}
		cx /= nodes.length;
		cy /= nodes.length;
		cz /= nodes.length;
		let radius = 0;
		for (const node of nodes) {
			const distance = Math.hypot((node.x || 0) - cx, (node.y || 0) - cy, (node.z || 0) - cz);
			if (distance > radius) radius = distance;
		}
		sceneCentre.set(cx, cy, cz);
		sceneRadius = radius;
	}

	/** Which label band a camera distance allows (0 = anchors only, 3 = all). */
	function computeBand(): number {
		if (!sceneRadius) return BAND_KEY;
		const camera = graph.camera() as THREE.PerspectiveCamera;
		const target = controls?.target instanceof THREE.Vector3 ? controls.target : sceneCentre;
		const distance = camera.position.distanceTo(target);
		if (!Number.isFinite(distance)) return BAND_KEY;
		const ratio = distance / sceneRadius;
		if (ratio >= LABEL_BANDS.farDistance) return BAND_KEY;
		if (ratio >= LABEL_BANDS.midDistance) return BAND_BUSY;
		if (ratio >= LABEL_BANDS.nearDistance) return BAND_MEDIUM;
		return BAND_ALL;
	}

	function scheduleBandRefresh(): void {
		if (labelRefreshTimer) window.clearTimeout(labelRefreshTimer);
		labelRefreshTimer = window.setTimeout(() => {
			labelRefreshTimer = 0;
			if (disposed) return;
			graph.refresh();
		}, 140);
	}

	function applyForces(spread: number): void {
		const limit = clampSpread(spread);
		const link = graph.d3Force('link');
		if (link?.distance) link.distance((value: LinkObj) => (LINK_DISTANCE[value.relation] || 46) * limit);
		if (link?.strength) link.strength((value: LinkObj) => LINK_STRENGTH[value.relation] ?? DEFAULT_LINK_STRENGTH);
		const charge = graph.d3Force('charge');
		// Isolated-in-view nodes (all their edges hidden) still repel a little, so
		// gravity settles them in a halo around the cloud instead of on one point.
		if (charge?.strength)
			charge.strength((node: NodeObj) => (node.links ? -(18 + Math.min(160, node.links * 9)) : -6) * limit);
		graph.d3Force('gravity', makeGravity(GRAVITY) as unknown as D3ForceArg);
	}

	/**
	 * Zoom-to-fit reads the WebGL objects' world matrices, which only reflect
	 * fresh positions after the next animation frame(s) — fitting immediately
	 * after a data/object refresh would frame a stale (or empty) bounding box.
	 */
	function cancelFit(): void {
		if (!fitFrame) return;
		cancelAnimationFrame(fitFrame);
		fitFrame = 0;
	}

	function scheduleFit(animateFit: boolean): void {
		cancelFit();
		let frames = 2;
		const step = (): void => {
			fitFrame = 0;
			if (disposed) return;
			if (frames-- > 0) {
				fitFrame = requestAnimationFrame(step);
				return;
			}
			graph.zoomToFit(animateFit ? 600 : 0, 70);
		};
		fitFrame = requestAnimationFrame(step);
	}

	function update(next: Scene3DSnapshot): void {
		if (disposed) return;
		const mapPositions = next.layout === 'map' ? computeMapPositions(next.nodes, next.spread) : null;
		const visibleIds = new Set<string>();
		const nextNodes: NodeObj[] = [];

		for (const node of next.nodes) {
			let obj = nodeObjects.get(node.id);
			if (!obj) {
				obj = {
					id: node.id,
					label: node.label,
					type: node.type,
					degree: node.degree,
					links: node.links,
					community: node.community,
					color: node.color,
					size: node.size,
					label3d: node.label3d,
					dim: node.dim,
					path: node.path,
					x: node.x,
					y: node.y,
					z: node.z,
					vx: 0,
					vy: 0,
					vz: 0,
				};
				nodeObjects.set(node.id, obj);
			} else {
				obj.label = node.label;
				obj.type = node.type;
				obj.degree = node.degree;
				obj.links = node.links;
				obj.community = node.community;
				obj.color = node.color;
				obj.size = node.size;
				obj.label3d = node.label3d;
				obj.dim = node.dim;
				obj.path = node.path;
			}
			const mapped = mapPositions?.get(node.id);
			if (mapped) {
				obj.x = mapped.x;
				obj.y = mapped.y;
				obj.z = node.z;
				obj.vx = 0;
				obj.vy = 0;
				obj.vz = 0;
				delete obj.fx;
				delete obj.fy;
				delete obj.fz;
			}
			visibleIds.add(node.id);
			nextNodes.push(obj);
		}

		for (const id of [...labelSprites.keys()]) {
			if (!visibleIds.has(id)) disposeSprite(id);
		}

		const nextLinks: LinkObj[] = [];
		const linkIds = new Set<string>();
		for (const link of next.links) {
			if (!visibleIds.has(link.source) || !visibleIds.has(link.target)) continue;
			let obj = linkObjects.get(link.id);
			if (!obj) {
				obj = {
					id: link.id,
					source: link.source,
					target: link.target,
					relation: link.relation,
					color: link.color,
					arrow: link.arrow,
					path: link.path,
					dim: link.dim,
				};
				linkObjects.set(link.id, obj);
			} else {
				obj.relation = link.relation;
				obj.color = link.color;
				obj.arrow = link.arrow;
				obj.path = link.path;
				obj.dim = link.dim;
			}
			linkIds.add(link.id);
			nextLinks.push(obj);
		}
		for (const id of [...linkObjects.keys()]) {
			if (!linkIds.has(id)) linkObjects.delete(id);
		}

		const labels = new Map<string, { text: string; color: string; band: number }>();
		if (next.labelMode !== 'off') {
			for (const node of next.nodes) {
				let band: number | null = null;
				if (node.label3d) band = BAND_KEY;
				else if (next.labelMode === 'all') band = BAND_ALL;
				else if (next.labelMode === 'auto') {
					band = node.degree >= 10 ? BAND_BUSY : node.degree >= 3 ? BAND_MEDIUM : BAND_ALL;
				}
				if (band === null) continue;
				labels.set(node.id, {
					text: node.label,
					band,
					color: node.path ? next.selection : node.dim ? next.muted : next.labelColor,
				});
			}
		}
		labelState = labels;
		const labelSignature = [...labels.entries()]
			.map(([id, entry]) => `${id}|${entry.text}|${entry.color}|${entry.band}`)
			.join('\n');

		measureScene();
		const band = computeBand();
		const bandChanged = band !== currentBand;
		currentBand = band;

		const structureKey = [
			next.layout,
			next.layout === 'map' ? clampSpread(next.spread).toFixed(2) : '',
			nextNodes.map((node) => node.id).join(','),
			nextLinks.map((link) => link.id).join(','),
		].join('|');
		const appearanceKey = [
			nextNodes.map((node) => `${node.id}:${node.color}:${node.size}`).join(','),
			nextLinks.map((link) => `${link.id}:${link.color}`).join(','),
		].join('|');

		const structureChanged = structureKey !== lastStructure;
		const labelsChanged = labelSignature !== lastLabels;
		const appearanceChanged = appearanceKey !== lastAppearance;

		graph.backgroundColor(next.background);
		animate = next.animate;
		currentLayout = next.layout;

		if (structureChanged) {
			applyEngineMode(next.layout);
			if (next.layout === 'force') {
				applyForces(next.spread);
				engineSettled = false;
			} else {
				engineSettled = true;
			}
			graph.graphData({ nodes: nextNodes, links: nextLinks as unknown as LinkObj[] });
			// In map mode the engine never ticks, so existing objects would keep
			// their old coordinates — a refresh re-digests them onto the new ones.
			if (next.layout === 'map') {
				graph.refresh();
				if (!interacted) scheduleFit(animate);
			}
		} else if (labelsChanged || bandChanged) {
			graph.refresh();
		} else if (appearanceChanged) {
			graph.nodeColor(colorAccessor).nodeVal(valAccessor).linkColor(linkColorAccessor);
		}

		lastStructure = structureKey;
		lastLabels = labelSignature;
		lastAppearance = appearanceKey;
	}

	function focus(id: string, animateFocus = true): void {
		const nodes = graph.graphData().nodes as unknown as NodeObj[];
		const node = nodes.find((entry) => String(entry.id) === id);
		if (!node) return;
		interacted = true;
		cancelFit();
		const x = node.x || 0;
		const y = node.y || 0;
		const z = node.z || 0;
		const hypot = Math.hypot(x, y, z);
		const position =
			hypot > 1
				? {
						x: x * (1 + CAMERA_FOCUS_DISTANCE / hypot),
						y: y * (1 + CAMERA_FOCUS_DISTANCE / hypot),
						z: z * (1 + CAMERA_FOCUS_DISTANCE / hypot),
					}
				: { x: 0, y: 0, z: CAMERA_FOCUS_DISTANCE };
		graph.cameraPosition(position, { x, y, z }, animateFocus ? 700 : 0);
	}

	function fit(animateFit = true): void {
		interacted = false;
		// A force layout that is still running will frame itself from onEngineStop.
		if (currentLayout === 'force' && !engineSettled) return;
		scheduleFit(animateFit);
	}

	function resize(): void {
		graph.width(Math.max(1, container.clientWidth)).height(Math.max(1, container.clientHeight));
	}

	function pause(): void {
		if (paused || disposed) return;
		paused = true;
		graph.pauseAnimation();
	}

	function resume(): void {
		if (!paused || disposed) return;
		paused = false;
		graph.resumeAnimation();
	}

	function dispose(): void {
		if (disposed) return;
		disposed = true;
		cancelFit();
		if (labelRefreshTimer) window.clearTimeout(labelRefreshTimer);
		labelRefreshTimer = 0;
		for (const id of [...labelSprites.keys()]) disposeSprite(id);
		try {
			graph._destructor();
		} catch {
			// Tearing down a partially constructed scene must never throw into the page.
		}
		container.replaceChildren();
	}

	const handle: Scene3DHandle = { update, focus, fit, pause, resume, resize, dispose };
	// Debug hook (read-only local tooling): mirrors window.nvoosGraph.cy on the 2D side.
	(handle as unknown as Record<string, unknown>).graph = graph;
	return handle;
}
