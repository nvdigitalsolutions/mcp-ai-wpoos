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
	/** Id of the node open in the detail drawer, if any. */
	selected: string | null;
	background: string;
	labelColor: string;
	muted: string;
	selection: string;
	animate: boolean;
}

export type NudgeDirection = 'left' | 'right' | 'up' | 'down';

export interface Scene3DHandle {
	update(snapshot: Scene3DSnapshot): void;
	focus(id: string, animate?: boolean): void;
	fit(animate?: boolean): void;
	recenter(animate?: boolean): void;
	/** Turn the orbit target to a node — the focal action — without moving the camera. */
	recentreOn(id: string, animate?: boolean): void;
	/** Move a node in the camera's view plane (the single-pointer alternative to dragging). */
	nudge(id: string, direction: NudgeDirection, big?: boolean): void;
	zoomBy(factor: number): void;
	getZoomRatio(): number;
	pause(): void;
	resume(): void;
	resize(): void;
	dispose(): void;
}

export interface Scene3DOptions {
	onSelect(id: string | null): void;
	onContextLost(): void;
	/** Camera zoom as a ratio of the fitted view (1 ≈ just fitted); fires on every camera move. */
	onZoom?(ratio: number): void;
	/** The ball armed for dragging (second click on the selected node), or null. */
	onGrab?(id: string | null): void;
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
	aspect: number;
}

interface LabelState {
	text: string;
	color: string;
	band: number;
	anchor: boolean;
	rank: number;
	aspect: number;
}

interface GrabSession {
	pointerId: number;
	id: string;
	mesh: THREE.Object3D;
	node: NodeObj;
	offset: THREE.Vector3;
	plane: THREE.Plane;
	startX: number;
	startY: number;
	moved: boolean;
}

/** Force ticks before the 3D layout freezes — enough to settle, short enough to feel instant. */
const FORCE_TICKS = 160;
const FORCE_MS = 5000;
const WARMUP_TICKS = 12;
const SPREAD_MIN = 0.5;
const SPREAD_MAX = 2.5;
const CAMERA_FOCUS_DISTANCE = 150;
const FIT_PADDING = 70;
const FIT_ANIMATION_MS = 600;
// The orbit camera stops short of zooming inside the cloud or out of sight:
// expressed as multiples of the scene radius (the fitted view is ≈ 2.8×).
const ZOOM_MIN_DISTANCE = 0.12;
const ZOOM_MAX_DISTANCE = 10;
// Grab mode: clicking the selected ball again arms it for dragging; a press may
// travel this many pixels and still count as the click that lets it go again.
const DRAG_SLOP_PX = 4;
// How long the view takes to turn to a grabbed ball (or to where it was dropped).
const FOCAL_ANIMATION_MS = 320;
// A nudge button moves a ball by this fraction of the scene radius per click, so
// one click covers about the same distance on screen at the fitted view whatever
// the cloud's size; Shift moves three times as far.
const NUDGE_STEP_RATIO = 0.08;
const NUDGE_BIG_FACTOR = 3;
// Sprite labels use screen-space scale (sizeAttenuation off): the scale is a
// fraction of the viewport height, so text stays a readable constant size at
// any zoom (0.022 ≈ 18 px pill on an 810 px stage).
const LABEL_SCREEN_HEIGHT = 0.022;
const MAX_LABEL_CHARS = 38;
// Pill canvas metrics — shared by makeLabelSprite() and the pre-measure pass
// that sizes labels before their sprite exists.
const LABEL_HEIGHT = 40;
const LABEL_FONT = '600 28px system-ui, -apple-system, "Segoe UI", sans-serif';
// The pill sits just above its sphere: the sprite is lifted by the sphere radius
// (in mesh-local units, so it follows the scaled ball) and the sprite centre is
// pulled so the pill's bottom edge clears that anchor by LABEL_OFFSET_SCREEN.
const LABEL_TOP_LIFT = 1.08;
const LABEL_OFFSET_SCREEN = 0.05;
const LABEL_CENTER_Y = -LABEL_OFFSET_SCREEN;
// 3D label LOD runs as a throttled screen-space pass: a pill shows only while
// its node is in view and it does not collide with a higher-priority pill
// already placed; non-anchor labels are also capped per viewport area so a
// dense close-up never turns into label soup.
const LABEL_PASS_INTERVAL_MS = 90;
const LABEL_PILL_PADDING = 4;
const LABEL_BUDGET_MIN = 16;
const LABEL_BUDGET_PER_MP = 36;
// Sphere radius follows zoom depth (ratio^-0.5, bounded) so close-ups stay
// readable instead of filling the screen with balls and far views keep nodes visible.
const NODE_SCALE_MIN = 0.3;
const NODE_SCALE_MAX = 1.35;
// Scene fog is tied to the measured cloud radius: clear at the near side of a
// fitted view (≈ 1.8× radius) and fading the far side into the backdrop, so
// depth reads even where spheres overlap.
const FOG_NEAR_RADIUS = 2.0;
const FOG_FAR_RADIUS = 4.8;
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
	const font = LABEL_FONT;
	const height = LABEL_HEIGHT;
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
		// Labels are LOD-gated by the screen-space pass: scene fog must not fade them.
		fog: false,
	});
	const sprite = new THREE.Sprite(material);
	sprite.scale.set((width / height) * LABEL_SCREEN_HEIGHT, LABEL_SCREEN_HEIGHT, 1);
	// Anchor the pill above the node (screen-space, independent of zoom).
	sprite.center.set(0.5, LABEL_CENTER_Y);
	sprite.renderOrder = 20;
	sprite.userData.aspect = width / height;
	return sprite;
}

export function createScene3D(container: HTMLElement, options: Scene3DOptions): Scene3DHandle {
	// The bundled d.ts only types the default NodeObject/LinkObject pair; the
	// instance is cast once to our node/link shapes (they satisfy its constraints).
	const graph = new ForceGraph3D(container, { controlType: 'orbit' }) as unknown as ForceGraph3DInstance<NodeObj, LinkObj>;
	// Depth cues beyond perspective: the stock ambient + key light render every
	// sphere flat, so rebalance them (avoiding washed-out colours) and add a cool
	// sky/ground hemisphere light plus a back-side rim light for volume, and
	// scene fog (ranged from the measured radius in measureScene) that fades the
	// far side of the cloud into the backdrop.
	const scene = graph.scene() as THREE.Scene;
	scene.add(new THREE.HemisphereLight(0xcfe2ff, 0x0b1d1b, 0.55));
	const rimLight = new THREE.DirectionalLight(0x9fc8ff, 0.5);
	rimLight.position.set(-1, 0.8, -1.4);
	rimLight.userData.nvoosRim = true;
	scene.add(rimLight);
	const fog = new THREE.Fog(0x0f2829, 1, 100000);
	scene.fog = fog;
	let lightsBalanced = false;

	/** Halve the stock ambient + key light once they exist (added on the first render). */
	function balanceStockLights(): void {
		if (lightsBalanced) return;
		let found = 0;
		scene.traverse((obj) => {
			const light = obj as THREE.Light & { isAmbientLight?: boolean; isDirectionalLight?: boolean };
			if (light.isAmbientLight) {
				light.intensity = Math.PI * 0.5;
				found += 1;
			} else if (light.isDirectionalLight && !light.userData.nvoosRim) {
				light.intensity = Math.PI * 0.5;
				found += 1;
			}
		});
		if (found >= 2) lightsBalanced = true;
	}
	const nodeObjects = new Map<string, NodeObj>();
	const linkObjects = new Map<string, LinkObj>();
	const labelSprites = new Map<string, SpriteEntry>();
	let labelState = new Map<string, LabelState>();
	let currentBand = BAND_KEY;
	let sceneRadius = 0;
	const sceneCentre = new THREE.Vector3();
	let labelPassFrame = 0;
	let labelPassTimer = 0;
	let followPassTimer = 0;
	let lastLabelPass = 0;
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
	let fitTimer = 0;
	let zoomReference = 0;
	let zoomReferenceRadius = 0;
	let selectedId: string | null = null;
	let grabbedId: string | null = null;
	let grab: GrabSession | null = null;
	let forceGraphObject: { resetCountdown?: () => void } | null = null;
	// Nodes moved with the nudge buttons: pinned like a grabbed ball and exempt
	// from the Map layout's position rewrite until Fit / recenter releases them.
	const movedIds = new Set<string>();
	let lastMapPositions = new Map<string, { x: number; y: number; z: number }>();

	const colorAccessor = (node: NodeObj): string => node.color;
	const valAccessor = (node: NodeObj): number => volume(node.size);
	const linkColorAccessor = (link: LinkObj): string => link.color;
	const arrowLengthAccessor = (link: LinkObj): number => (link.arrow ? 4 : 0);
	const arrowColorAccessor = (link: LinkObj): string => link.color;

	const measureCanvas = document.createElement('canvas');
	const measureContext = measureCanvas.getContext('2d');

	/** Pill width / height for a label text — the metrics makeLabelSprite() draws with. */
	function labelAspect(text: string): number {
		let width = 96;
		if (measureContext) {
			measureContext.font = LABEL_FONT;
			width = Math.max(48, Math.ceil(measureContext.measureText(shortLabel(text)).width) + 20);
		}
		return width / LABEL_HEIGHT;
	}

	function disposeSprite(id: string): void {
		const entry = labelSprites.get(id);
		if (!entry) return;
		entry.sprite.parent?.remove(entry.sprite);
		entry.sprite.material.map?.dispose();
		entry.sprite.material.dispose();
		labelSprites.delete(id);
	}

	/**
	 * The label sprite for a node, created on first use and attached to the
	 * node's mesh (so it follows the node). A digest/refresh that recreates the
	 * mesh disposes its children with it, so a sprite whose mesh was replaced is
	 * rebuilt against the fresh mesh.
	 */
	function ensureSprite(node: NodeObj, label: LabelState): THREE.Sprite | null {
		const mesh = (node as unknown as { __threeObj?: THREE.Object3D }).__threeObj;
		if (!mesh) return null;
		const key = `${label.text}|${label.color}`;
		const cached = labelSprites.get(node.id);
		if (cached && cached.key === key && cached.sprite.parent === mesh) return cached.sprite;
		if (cached) disposeSprite(node.id);
		const sprite = makeLabelSprite(label.text, label.color);
		mesh.add(sprite);
		labelSprites.set(node.id, { key, sprite, aspect: label.aspect });
		return sprite;
	}

	/** Lift the pill onto its sphere's top and undo the mesh's depth scale. */
	function styleSprite(id: string, node: NodeObj, scale: number): void {
		const entry = labelSprites.get(id);
		if (!entry) return;
		const radius = Math.max(2, node.size) / 2;
		entry.sprite.position.set(0, radius * LABEL_TOP_LIFT, 0);
		entry.sprite.scale.set((entry.aspect * LABEL_SCREEN_HEIGHT) / scale, LABEL_SCREEN_HEIGHT / scale, 1);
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
		// Node dragging is handled below (grab mode: second click on the selected
		// ball), not by 3d-force-graph's DragControls: those bind every node mesh
		// and are re-created on every refresh — the source of ghost grabs that
		// never let go. Dragging anywhere but the armed ball orbits the camera.
		.enableNodeDrag(false)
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
		.onNodeClick((node: NodeObj) => {
			const id = String(node.id);
			// First click selects a ball (opens its drawer); a second click on the
			// already-selected ball arms grab mode so it can be dragged out of the way.
			setGrabbed(id === selectedId ? id : null);
			options.onSelect(id);
		})
		.onBackgroundClick(() => {
			setGrabbed(null);
			options.onSelect(null);
		})
		.onEngineTick(() => scheduleLabelPass())
		.onEngineStop(() => {
			// The force layout settles after the initial fit: frame the settled
			// cloud once, unless the visitor has already moved or focused the camera.
			engineSettled = true;
			measureScene();
			const band = computeBand();
			if (band !== currentBand) {
				currentBand = band;
				scheduleLabelPass();
			}
			options.onZoom?.(zoomRatio());
			if (currentLayout !== 'force' || interacted || disposed) return;
			scheduleFit(animate);
		});

	const controls = graph.controls() as
		| {
				addEventListener?: (type: string, handler: () => void) => void;
				target?: THREE.Vector3;
				minDistance?: number;
				maxDistance?: number;
				enabled?: boolean;
		  }
		| undefined;
	controls?.addEventListener?.('start', () => {
		interacted = true;
		// A drag or wheel during a fit tween takes over the camera: the tween's
		// end distance is no longer the fitted view.
		cancelFit();
	});
	controls?.addEventListener?.('change', () => {
		// Zoom-depth LOD: a dolly across a band threshold swaps the label set;
		// the zoom badge listens to the same camera distance.
		const band = computeBand();
		if (band !== currentBand) {
			currentBand = band;
			scheduleLabelPass();
		}
		options.onZoom?.(zoomRatio());
		scheduleLabelPass();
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

	// ── Grab mode: second click on the selected ball, then drag to move it ──
	// Only the armed ball is grabbable; a press anywhere else reaches OrbitControls
	// and orbits/starts a click exactly as before. Every gesture keeps its own
	// pointer state and ends on pointerup, pointercancel or a disarmed selection,
	// so a ball is never left attached to the pointer.
	const dragRay = new THREE.Raycaster();
	const dragPointer = new THREE.Vector2();
	const dragPoint = new THREE.Vector3();
	const dragWorld = new THREE.Vector3();
	const dragNormal = new THREE.Vector3();

	function nodeMesh(id: string): THREE.Object3D | null {
		const node = nodeObjects.get(id);
		const mesh = (node as unknown as { __threeObj?: THREE.Object3D } | undefined)?.__threeObj;
		return mesh && mesh.parent ? mesh : null;
	}

	/** Seed the pointer NDC for a raycast against the canvas box. */
	function setDragPointer(event: PointerEvent): void {
		const rect = canvas.getBoundingClientRect();
		if (!rect.width || !rect.height) {
			dragPointer.set(0, 0);
			return;
		}
		dragPointer.set(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1);
	}

	/** Arm a ball for dragging (or release the armed one). */
	function setGrabbed(id: string | null): void {
		if (grabbedId === id) return;
		if (grabbedId) {
			const previous = nodeObjects.get(grabbedId);
			if (previous) {
				delete previous.fx;
				delete previous.fy;
				delete previous.fz;
			}
		}
		grabbedId = id && nodeMesh(id) ? id : null;
		if (grabbedId) {
			const node = nodeObjects.get(grabbedId);
			if (node) {
				node.fx = node.x;
				node.fy = node.y;
				node.fz = node.z;
				// Arming takes over from any running fit, but leaves the camera where it
				// is: the ball must stay under the pointer that is about to drag it. The
				// view turns to the ball on drop (see onGrabEnd).
				interacted = true;
				cancelFit();
			}
		}
		canvas.classList.toggle('cg-grab-ready', Boolean(grabbedId));
		options.onGrab?.(grabbedId);
	}

	/**
	 * Ask the force-graph object for one position sync so links and arrows follow a
	 * dragged ball. resetCountdown() runs the engine for at most the remaining
	 * cooldown: on a settled force layout alpha is near zero (imperceptible
	 * motion) and on the builder Map layout the engine stops before ticking the
	 * simulation — in both cases only the position sync does the work.
	 */
	function syncScenePositions(): void {
		if (!forceGraphObject) {
			let found: { resetCountdown?: () => void } | null = null;
			scene.traverse((child) => {
				if (!found && typeof (child as { resetCountdown?: unknown }).resetCountdown === 'function') {
					found = child as unknown as { resetCountdown?: () => void };
				}
			});
			forceGraphObject = found;
		}
		try {
			forceGraphObject?.resetCountdown?.();
		} catch {
			// Position sync is cosmetic; a failed tick must never break the drag.
		}
	}

	function onContainerPointerDown(event: PointerEvent): void {
		if (event.pointerType === 'mouse' && event.button !== 0) return;
		if (!grabbedId) return;
		const mesh = nodeMesh(grabbedId);
		const node = nodeObjects.get(grabbedId);
		if (!mesh || !node) return;
		setDragPointer(event);
		const camera = graph.camera() as THREE.PerspectiveCamera;
		dragRay.setFromCamera(dragPointer, camera);
		const hits = dragRay.intersectObject(mesh, false);
		if (!hits.length) return;
		// Grabbing the armed ball: the camera stays still and neither OrbitControls
		// nor the node-click handler sees this press.
		event.stopPropagation();
		event.preventDefault();
		camera.getWorldDirection(dragNormal);
		mesh.getWorldPosition(dragWorld);
		grab = {
			pointerId: event.pointerId,
			id: grabbedId,
			mesh,
			node,
			offset: hits[0].point.clone().sub(dragWorld),
			plane: new THREE.Plane().setFromNormalAndCoplanarPoint(dragNormal.clone(), dragWorld.clone()),
			startX: event.clientX,
			startY: event.clientY,
			moved: false,
		};
		cancelFit();
		interacted = true;
		if (controls) controls.enabled = false;
		canvas.classList.add('cg-grab-active');
		try {
			canvas.setPointerCapture(event.pointerId);
		} catch {
			// Without pointer capture the window listeners below still end the gesture.
		}
		window.addEventListener('pointermove', onGrabMove, true);
		window.addEventListener('pointerup', onGrabEnd, true);
		window.addEventListener('pointercancel', onGrabEnd, true);
	}

	function onGrabMove(event: PointerEvent): void {
		if (!grab || event.pointerId !== grab.pointerId) return;
		event.stopPropagation();
		if (!grab.moved) {
			if (Math.hypot(event.clientX - grab.startX, event.clientY - grab.startY) < DRAG_SLOP_PX) return;
			grab.moved = true;
		}
		setDragPointer(event);
		const camera = graph.camera() as THREE.PerspectiveCamera;
		dragRay.setFromCamera(dragPointer, camera);
		if (!dragRay.ray.intersectPlane(grab.plane, dragPoint)) return;
		// Keep the grab offset: the point of the ball under the cursor stays there.
		dragPoint.sub(grab.offset);
		if (grab.mesh.parent) grab.mesh.parent.worldToLocal(dragPoint);
		const node = grab.node;
		node.x = node.fx = dragPoint.x;
		node.y = node.fy = dragPoint.y;
		node.z = node.fz = dragPoint.z;
		grab.mesh.position.set(node.x, node.y, node.z);
		syncScenePositions();
		scheduleLabelPass();
	}

	function onGrabEnd(event: PointerEvent): void {
		if (!grab || event.pointerId !== grab.pointerId) return;
		event.stopPropagation();
		const finished = grab;
		grab = null;
		window.removeEventListener('pointermove', onGrabMove, true);
		window.removeEventListener('pointerup', onGrabEnd, true);
		window.removeEventListener('pointercancel', onGrabEnd, true);
		try {
			canvas.releasePointerCapture(finished.pointerId);
		} catch {
			// Capture already released by the browser.
		}
		if (controls) controls.enabled = true;
		canvas.classList.remove('cg-grab-active');
		if (finished.moved) {
			// Dropped at a new spot: turn the view to it, so the ball's new position
			// is the new focal point the orbit and zoom pivot on. The camera itself
			// stays put — only the orbit target moves — so the drop does not zoom.
			const node = finished.node;
			aimAt(node.x, node.y, node.z, animate ? FOCAL_ANIMATION_MS : 0);
			options.onZoom?.(zoomRatio());
		} else if (event.type === 'pointerup') {
			// A press that never moved is a click: it lets the ball go again.
			setGrabbed(null);
		}
		scheduleLabelPass();
	}

	// Capture phase on the stage wrapper: fires before the canvas listeners, so an
	// intercepted press never reaches OrbitControls or the library click detector.
	container.addEventListener('pointerdown', onContainerPointerDown, true);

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
		// Fog follows the cloud, not the camera: a fitted view keeps its near side
		// crisp while the far side fades into the backdrop; a close-up sits
		// entirely inside the clear range.
		fog.near = radius * FOG_NEAR_RADIUS;
		fog.far = radius * FOG_FAR_RADIUS;
		// Keep the orbit's own dolly limits on the same scale as zoomBy(): the
		// wheel must not fly through the cloud or out of sight either.
		if (radius > 0 && controls) {
			if (typeof controls.minDistance === 'number') controls.minDistance = radius * ZOOM_MIN_DISTANCE;
			if (typeof controls.maxDistance === 'number') controls.maxDistance = radius * ZOOM_MAX_DISTANCE;
		}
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

	// Label-band changes no longer rebuild the scene: the screen-space LOD pass
	// below shows/hides the sprites that already exist for the current band.

	// ── Screen-space label LOD + depth-adaptive node scale ───────────────

	const lodPoint = new THREE.Vector3();
	const lodView = new THREE.Vector3();

	/** Sphere radius multiplier for a zoom ratio (1 = the fitted view). */
	function nodeScaleFor(ratio: number): number {
		if (!Number.isFinite(ratio) || ratio <= 0) return 1;
		return Math.min(NODE_SCALE_MAX, Math.max(NODE_SCALE_MIN, 1 / Math.sqrt(ratio)));
	}

	/** Scale every node mesh with the camera depth; labels keep their screen size. */
	function applyNodeScale(scale: number): void {
		for (const node of nodeObjects.values()) {
			const mesh = (node as unknown as { __threeObj?: THREE.Object3D }).__threeObj;
			if (mesh) mesh.scale.setScalar(scale);
		}
		for (const [id] of labelSprites) {
			const node = nodeObjects.get(id);
			if (node) styleSprite(id, node, scale);
		}
	}

	/**
	 * Show only labels whose node is in view and whose zoom band allows them,
	 * placed greedily by priority (path/selection/anchors first, then degree) so
	 * pills never overlap; non-anchor labels are also capped per viewport area.
	 */
	function updateLabelVisibility(scale: number): void {
		for (const entry of labelSprites.values()) entry.sprite.visible = false;
		if (!labelState.size) return;
		const camera = graph.camera() as THREE.PerspectiveCamera;
		camera.updateMatrixWorld();
		camera.matrixWorldInverse.copy(camera.matrixWorld).invert();
		const width = Math.max(1, container.clientWidth);
		const height = Math.max(1, container.clientHeight);
		// Sprite scale is view-space with a ×-z factor (sizeAttenuation off), so one
		// LABEL_SCREEN_HEIGHT unit projects to proj[1][1] · height / 2 px.
		const pillHeight = LABEL_SCREEN_HEIGHT * camera.projectionMatrix.elements[5] * (height / 2);
		const budget = Math.max(LABEL_BUDGET_MIN, Math.round(((width * height) / 1_000_000) * LABEL_BUDGET_PER_MP));
		const candidates: {
			id: string;
			x0: number;
			y0: number;
			x1: number;
			y1: number;
			rank: number;
			anchor: boolean;
		}[] = [];
		for (const [id, label] of labelState) {
			if (label.band > currentBand) continue;
			const node = nodeObjects.get(id);
			if (!node || !(node as unknown as { __threeObj?: unknown }).__threeObj) continue;
			// The pill anchors above the sphere's top (lifted in mesh-local units).
			const lift = (Math.max(2, node.size) / 2) * LABEL_TOP_LIFT * scale;
			lodPoint.set(node.x || 0, (node.y || 0) + lift, node.z || 0);
			lodView.copy(lodPoint).applyMatrix4(camera.matrixWorldInverse);
			if (lodView.z > -1) continue; // at or behind the camera
			lodPoint.copy(lodView).applyMatrix4(camera.projectionMatrix);
			if (lodPoint.z < -1 || lodPoint.z > 1) continue; // outside near/far
			const sx = ((lodPoint.x + 1) / 2) * width;
			const sy = ((1 - lodPoint.y) / 2) * height;
			const pillWidth = label.aspect * pillHeight;
			const x0 = sx - pillWidth / 2 - LABEL_PILL_PADDING;
			const x1 = sx + pillWidth / 2 + LABEL_PILL_PADDING;
			const y0 = sy - (LABEL_OFFSET_SCREEN + 1) * pillHeight - LABEL_PILL_PADDING;
			const y1 = sy - LABEL_OFFSET_SCREEN * pillHeight + LABEL_PILL_PADDING;
			if (x1 < 0 || x0 > width || y1 < 0 || y0 > height) continue; // out of view
			candidates.push({ id, x0, y0, x1, y1, rank: label.rank, anchor: label.anchor });
		}
		candidates.sort((a, b) => b.rank - a.rank || (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
		const placed: typeof candidates = [];
		let extra = 0;
		for (const candidate of candidates) {
			if (!candidate.anchor && extra >= budget) continue;
			let collides = false;
			for (const rect of placed) {
				if (candidate.x0 < rect.x1 && candidate.x1 > rect.x0 && candidate.y0 < rect.y1 && candidate.y1 > rect.y0) {
					collides = true;
					break;
				}
			}
			if (collides) continue;
			const node = nodeObjects.get(candidate.id);
			const label = labelState.get(candidate.id);
			if (!node || !label) continue;
			const sprite = ensureSprite(node, label);
			if (!sprite) continue;
			placed.push(candidate);
			styleSprite(candidate.id, node, scale);
			sprite.visible = true;
			if (!candidate.anchor) extra += 1;
		}
	}

	function updateSceneLod(): void {
		if (disposed) return;
		balanceStockLights();
		const scale = nodeScaleFor(zoomRatio());
		applyNodeScale(scale);
		updateLabelVisibility(scale);
	}

	/** Run a LOD pass on the next frame, at most once per interval. */
	function scheduleLabelPass(): void {
		if (disposed || labelPassFrame) return;
		labelPassFrame = requestAnimationFrame(() => {
			labelPassFrame = 0;
			const since = performance.now() - lastLabelPass;
			if (since < LABEL_PASS_INTERVAL_MS) {
				if (labelPassTimer) window.clearTimeout(labelPassTimer);
				labelPassTimer = window.setTimeout(() => {
					labelPassTimer = 0;
					scheduleLabelPass();
				}, LABEL_PASS_INTERVAL_MS - since);
				return;
			}
			lastLabelPass = performance.now();
			updateSceneLod();
		});
	}

	/**
	 * A refresh recreates node meshes and sprites on the next digest: pass now
	 * and once more after the digest so fresh objects get their scale back and
	 * new sprites their visibility.
	 */
	function refreshSceneLod(): void {
		scheduleLabelPass();
		if (followPassTimer) window.clearTimeout(followPassTimer);
		followPassTimer = window.setTimeout(() => {
			followPassTimer = 0;
			scheduleLabelPass();
		}, LABEL_PASS_INTERVAL_MS + 40);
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
		if (fitFrame) {
			cancelAnimationFrame(fitFrame);
			fitFrame = 0;
		}
		if (fitTimer) {
			window.clearTimeout(fitTimer);
			fitTimer = 0;
		}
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
			const duration = animateFit ? FIT_ANIMATION_MS : 0;
			graph.zoomToFit(duration, FIT_PADDING);
			// The fitted distance is the 100 % mark of the zoom badge; read it once
			// the tween has landed (zero-duration fits land on the next frame).
			fitTimer = window.setTimeout(() => {
				fitTimer = 0;
				if (disposed) return;
				rememberFit();
				options.onZoom?.(zoomRatio());
				scheduleLabelPass();
			}, duration + 60);
		};
		fitFrame = requestAnimationFrame(step);
	}

	/**
	 * Record the camera distance of a frame that was actually fitted; its radius
	 * lets the reference follow the cloud as filtering changes it.
	 */
	function rememberFit(): void {
		const camera = graph.camera() as THREE.PerspectiveCamera;
		const target = controls?.target instanceof THREE.Vector3 ? controls.target : sceneCentre;
		const distance = camera.position.distanceTo(target);
		if (!Number.isFinite(distance) || distance <= 0) return;
		zoomReference = distance;
		zoomReferenceRadius = Math.max(1, sceneRadius);
	}

	/** Orbit zoom relative to the fitted view (1 ≈ fitted, >1 = closer in). */
	function zoomRatio(): number {
		// Until a fit has been measured (the first one lands once the force layout
		// settles) the badge reports the baseline rather than a guessed distance.
		if (zoomReference <= 0) return 1;
		const camera = graph.camera() as THREE.PerspectiveCamera;
		const target = controls?.target instanceof THREE.Vector3 ? controls.target : sceneCentre;
		const distance = camera.position.distanceTo(target);
		if (!Number.isFinite(distance) || distance <= 0) return 1;
		// Scale the fitted distance with the scene: the reference is only exact for
		// the cloud it was measured on, and filtering changes that cloud.
		const reference =
			zoomReferenceRadius > 0 && sceneRadius > 0
				? zoomReference * (sceneRadius / zoomReferenceRadius)
				: zoomReference;
		return reference > 0 ? reference / distance : 1;
	}

	/** Dolly the orbit camera in (factor > 1) or out (factor < 1) around its target. */
	function zoomBy(factor: number): void {
		if (!Number.isFinite(factor) || factor <= 0) return;
		const camera = graph.camera() as THREE.PerspectiveCamera;
		const target = controls?.target instanceof THREE.Vector3 ? controls.target : sceneCentre;
		const offset = camera.position.clone().sub(target);
		const distance = offset.length();
		if (!Number.isFinite(distance) || distance <= 0) return;
		// A zoom before the first fit makes this camera the 100 % mark.
		if (zoomReference <= 0) rememberFit();
		let next = distance / factor;
		if (sceneRadius > 0) {
			next = Math.min(sceneRadius * ZOOM_MAX_DISTANCE, Math.max(sceneRadius * ZOOM_MIN_DISTANCE, next));
		}
		next = Math.max(1, next);
		offset.multiplyScalar(next / distance);
		interacted = true;
		cancelFit();
		// cameraPosition(…, 0) applies the view at once and cancels any fit tween.
		graph.cameraPosition(
			{ x: target.x + offset.x, y: target.y + offset.y, z: target.z + offset.z },
			{ x: target.x, y: target.y, z: target.z },
			0
		);
		options.onZoom?.(zoomRatio());
		scheduleLabelPass();
	}

	/**
	 * Recentre the orbit on a point: the camera keeps its position and turns to
	 * face the point, making it the pivot for orbiting and zooming. A zero
	 * duration applies the change at once (reduced motion).
	 */
	function aimAt(x: number, y: number, z: number, duration: number): void {
		const camera = graph.camera() as THREE.PerspectiveCamera;
		graph.cameraPosition(
			{ x: camera.position.x, y: camera.position.y, z: camera.position.z },
			{ x, y, z },
			duration
		);
	}

	/**
	 * Let go of every ball the nudge buttons pinned. In Map layout the pins go back
	 * to the builder positions (lastMapPositions); a force layout keeps the node
	 * where it is, exactly as when a dragged ball is released.
	 */
	function releaseMoved(): void {
		for (const id of [...movedIds]) {
			const node = nodeObjects.get(id);
			if (!node) continue;
			delete node.fx;
			delete node.fy;
			delete node.fz;
			const mapped = lastMapPositions.get(id);
			if (mapped) {
				node.x = mapped.x;
				node.y = mapped.y;
				node.z = mapped.z;
				node.vx = 0;
				node.vy = 0;
				node.vz = 0;
				nodeMesh(id)?.position.set(node.x, node.y, node.z);
			}
		}
		movedIds.clear();
	}

	/** Move a node one step in the camera's view plane (the button/keyboard nudge). */
	function nudge(id: string, direction: NudgeDirection, big = false): void {
		const node = nodeObjects.get(id);
		if (!node) return;
		const camera = graph.camera() as THREE.PerspectiveCamera;
		camera.updateMatrixWorld();
		const horizontal = direction === 'left' || direction === 'right';
		// Camera basis vectors: the ball moves where the button points on screen, in
		// the plane through the ball that faces the camera.
		const axis = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, horizontal ? 0 : 1).normalize();
		const step = Math.max(8, sceneRadius * NUDGE_STEP_RATIO) * (big ? NUDGE_BIG_FACTOR : 1);
		const sign = direction === 'left' || direction === 'down' ? -1 : 1;
		axis.multiplyScalar(step * sign);
		interacted = true;
		cancelFit();
		node.x = node.fx = (node.x || 0) + axis.x;
		node.y = node.fy = (node.y || 0) + axis.y;
		node.z = node.fz = (node.z || 0) + axis.z;
		movedIds.add(id);
		nodeMesh(id)?.position.set(node.x, node.y, node.z);
		syncScenePositions();
		scheduleLabelPass();
	}

	/**
	 * Turn the orbit target to a node — the focal action — without moving the
	 * camera: a zero duration applies the change at once (reduced motion).
	 */
	function recentreOn(id: string, animateRecentre = true): void {
		const node = nodeObjects.get(id);
		if (!node) return;
		interacted = true;
		cancelFit();
		aimAt(node.x || 0, node.y || 0, node.z || 0, animateRecentre ? FOCAL_ANIMATION_MS : 0);
		options.onZoom?.(zoomRatio());
		scheduleLabelPass();
	}

	/** Drop the orbit target back to the scene centre and frame the whole cloud. */
	function recenter(animateRecenter = true): void {
		interacted = false;
		setGrabbed(null);
		releaseMoved();
		measureScene();
		if (controls?.target instanceof THREE.Vector3) controls.target.copy(sceneCentre);
		scheduleFit(animateRecenter);
		scheduleLabelPass();
	}

	function update(next: Scene3DSnapshot): void {
		if (disposed) return;
		// Any selection change (search, table, Esc, another ball) lets the armed
		// ball go; only the selected ball can stay in grab mode.
		selectedId = next.selected;
		if (grabbedId && grabbedId !== selectedId) setGrabbed(null);
		// A layout switch starts from the new layout: nudged pins let go.
		if (next.layout !== currentLayout && movedIds.size) {
			for (const id of movedIds) {
				const moved = nodeObjects.get(id);
				if (!moved) continue;
				delete moved.fx;
				delete moved.fy;
				delete moved.fz;
			}
			movedIds.clear();
		}
		const mapPositions = next.layout === 'map' ? computeMapPositions(next.nodes, next.spread) : null;
		lastMapPositions = new Map();
		if (mapPositions) {
			for (const node of next.nodes) {
				const mapped = mapPositions.get(node.id);
				if (mapped) lastMapPositions.set(node.id, { x: mapped.x, y: mapped.y, z: node.z });
			}
		}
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
			// A grabbed or nudged ball keeps the spot the visitor put it in, even
			// when the builder layout would otherwise rewrite its x/y/z on this update.
			if (mapped && node.id !== grabbedId && !movedIds.has(node.id)) {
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
		if (grabbedId && !visibleIds.has(grabbedId)) setGrabbed(null);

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

		const labels = new Map<string, LabelState>();
		if (next.labelMode !== 'off') {
			for (const node of next.nodes) {
				let band: number | null = null;
				if (node.label3d) band = BAND_KEY;
				// “All” opts out of the zoom-depth bands: every label is eligible at
				// any depth and the screen-space pass decides what fits without overlap.
				else if (next.labelMode === 'all') band = BAND_KEY;
				else if (next.labelMode === 'auto') {
					band = node.degree >= 10 ? BAND_BUSY : node.degree >= 3 ? BAND_MEDIUM : BAND_ALL;
				}
				if (band === null) continue;
				labels.set(node.id, {
					text: node.label,
					band,
					color: node.path ? next.selection : node.dim ? next.muted : next.labelColor,
					anchor: node.label3d,
					rank: (node.label3d ? 1e4 : 0) + node.degree,
					aspect: labelAspect(node.label),
				});
			}
		}
		labelState = labels;
		for (const id of [...labelSprites.keys()]) {
			if (!labelState.has(id)) disposeSprite(id);
		}
		const labelSignature = [...labels.entries()]
			.map(([id, entry]) => `${id}|${entry.text}|${entry.color}|${entry.band}`)
			.join('\n');

		measureScene();
		const band = computeBand();
		const bandChanged = band !== currentBand;
		currentBand = band;
		options.onZoom?.(zoomRatio());

		// Spread applies to both layouts: it scales the builder clusters in Map and the
		// link/charge forces in the force layout (applyForces below), so a spread change
		// must re-run the structure branch — in force mode graphData() re-heats the engine.
		const structureKey = [
			next.layout,
			clampSpread(next.spread).toFixed(2),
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
		fog.color.set(next.background);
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
			// measureScene() above ran against the previous graphData (empty on the
			// first paint): the new cloud is what the depth bands and zoom limits
			// must measure.
			measureScene();
			const freshBand = computeBand();
			if (freshBand !== currentBand) {
				currentBand = freshBand;
				scheduleLabelPass();
			}
			options.onZoom?.(zoomRatio());
			// In map mode the engine never ticks, so existing objects would keep
			// their old coordinates — a refresh re-digests them onto the new ones.
			if (next.layout === 'map') {
				graph.refresh();
				if (!interacted) scheduleFit(animate);
			}
		} else if (appearanceChanged) {
			graph.nodeColor(colorAccessor).nodeVal(valAccessor).linkColor(linkColorAccessor);
		}

		lastStructure = structureKey;
		lastLabels = labelSignature;
		lastAppearance = appearanceKey;
		if (structureChanged || labelsChanged || bandChanged) refreshSceneLod();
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
		scheduleLabelPass();
	}

	function fit(animateFit = true): void {
		interacted = false;
		setGrabbed(null);
		releaseMoved();
		// A force layout that is still running will frame itself from onEngineStop.
		if (currentLayout === 'force' && !engineSettled) return;
		scheduleFit(animateFit);
	}

	function resize(): void {
		graph.width(Math.max(1, container.clientWidth)).height(Math.max(1, container.clientHeight));
		refreshSceneLod();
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
		container.removeEventListener('pointerdown', onContainerPointerDown, true);
		if (grab) {
			window.removeEventListener('pointermove', onGrabMove, true);
			window.removeEventListener('pointerup', onGrabEnd, true);
			window.removeEventListener('pointercancel', onGrabEnd, true);
			grab = null;
		}
		grabbedId = null;
		movedIds.clear();
		cancelFit();
		if (labelPassFrame) cancelAnimationFrame(labelPassFrame);
		labelPassFrame = 0;
		if (labelPassTimer) window.clearTimeout(labelPassTimer);
		labelPassTimer = 0;
		if (followPassTimer) window.clearTimeout(followPassTimer);
		followPassTimer = 0;
		for (const id of [...labelSprites.keys()]) disposeSprite(id);
		try {
			graph._destructor();
		} catch {
			// Tearing down a partially constructed scene must never throw into the page.
		}
		container.replaceChildren();
	}

	const handle: Scene3DHandle = {
		update,
		focus,
		fit,
		recenter,
		recentreOn,
		nudge,
		zoomBy,
		getZoomRatio: zoomRatio,
		pause,
		resume,
		resize,
		dispose,
	};
	// Debug hook (read-only local tooling): mirrors window.nvoosGraph.cy on the 2D side.
	(handle as unknown as Record<string, unknown>).graph = graph;
	return handle;
}
