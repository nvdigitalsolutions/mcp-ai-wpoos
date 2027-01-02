// SPDX-License-Identifier: GPL-3.0-or-later
/* jshint esversion: 6 */
/**
 * @fileoverview NV oOS Content Graph — 3D lens controller (Proposal 238).
 *
 * Hand-written, unminified controller for the opt-in 3D view of the admin
 * explorer. The lazy bundle (assets/vendor/3d-force-graph/3d-force-graph.min.js,
 * built by scripts/build-3d-vendor.mjs) is fetched only when the visitor presses
 * the 3D toggle — the default 2D page loads nothing from here beyond this file.
 *
 * Design contract:
 *  - Cytoscape (2D) stays the source of truth. The admin explorer passes a plain
 *    snapshot built from the visible `cy` elements; this controller never reads
 *    graph data or app state.
 *  - WebGL 2 is required (three.js r163+ removed WebGL 1). `isSupported()` probes
 *    `canvas.getContext('webgl2')` before the bundle is requested; the caller
 *    shows a notice and stays in 2D on failure.
 *  - Node dragging is disabled in 3D (positions are layout-owned — WCAG 2.5.7).
 *  - Every camera move, layout settle and label pass honours `snapshot.animate`
 *    (false under prefers-reduced-motion or the site's animation setting).
 *  - `dispose()` tears the renderer down, removes the stage and drops the WebGL
 *    context so GPU memory returns; re-entering 3D rebuilds from the cached bundle.
 *
 * Exposes `window.nvoosContentGraph3D`:
 *   isSupported() -> boolean
 *   load(url, onLoad, onError)              — injects the bundle script once
 *   mount(container, snapshot, options) -> handle
 *       handle: update(snapshot), fit(animate), zoomBy(factor), getZoomRatio(),
 *               recentreOn(id, animate), setPreset(name, animate), nearest(id, key),
 *               resize(refit), pause(), resume(), dispose()
 *   _pure                                   — pure helpers used by scripts/verify-3d-lens.js
 *
 * @package NvoosContentGraph
 * @since   1.3.0
 */
( function ( window, document ) {
	'use strict';

	var BUNDLE_GLOBAL = 'NvoosGraph3D';
	var SCRIPT_ATTR = 'data-nvoos-cg-3d-bundle';

	// ── Layout + camera constants ───────────────────────────────────────────
	var FORCE_TICKS = 160;
	var FORCE_MS = 5000;
	var WARMUP_TICKS = 12;
	var FIT_PADDING = 70;
	var FIT_ANIMATION_MS = 600;
	var ZOOM_MIN_DISTANCE = 0.12; // multiples of the measured scene radius
	var ZOOM_MAX_DISTANCE = 10;
	var FOCAL_ANIMATION_MS = 320;
	var PRESET_ANIMATION_MS = 360;
	var LAYER_EXTENT = 220; // half-extent the 2D layout positions map into
	var LAYER_SPACING = 110; // z distance between Depth-layer bands
	var FORCE_SEED_JITTER = 40; // small deterministic z seed so nodes are not coplanar

	// Sprite labels are screen-space (sizeAttenuation off): scale is a fraction of
	// the viewport height, so text keeps a readable constant size at any zoom.
	var LABEL_SCREEN_HEIGHT = 0.022;
	var MAX_LABEL_CHARS = 38;
	var LABEL_HEIGHT = 40;
	var LABEL_FONT = '600 28px system-ui, -apple-system, "Segoe UI", sans-serif';
	var LABEL_TOP_LIFT = 1.08;
	var LABEL_OFFSET_SCREEN = 0.05;
	var LABEL_CENTER_Y = -LABEL_OFFSET_SCREEN;
	var LABEL_PASS_INTERVAL_MS = 90;
	var LABEL_PILL_PADDING = 4;
	var LABEL_BUDGET_MIN = 16;
	var LABEL_BUDGET_PER_MP = 36;

	// Sphere radius follows zoom depth (ratio^-0.5, bounded) so close-ups stay
	// readable instead of filling the screen with balls and far views keep nodes visible.
	var NODE_SCALE_MIN = 0.3;
	var NODE_SCALE_MAX = 1.35;
	var NODE_SCALE_EPSILON = 0.02;

	// Fog is tied to the measured cloud radius: clear at the near side of a
	// fitted view and fading the far side into the backdrop so depth reads.
	var FOG_NEAR_RADIUS = 2.0;
	var FOG_FAR_RADIUS = 4.8;

	// Zoom-depth label bands: camera distance measured against the scene radius.
	var BAND_FAR_DISTANCE = 1.7;
	var BAND_MID_DISTANCE = 1.05;
	var BAND_NEAR_DISTANCE = 0.55;
	var BAND_KEY = 0;
	var BAND_BUSY = 1;
	var BAND_MEDIUM = 2;
	var BAND_ALL = 3;

	// Dimmed nodes/links are blended toward the background instead of made
	// transparent — solid materials avoid sorting artefacts and stay legible.
	var DIM_BLEND = 0.86;

	// Oblique "isometric-like" default (Joos et al. 2025: participants preferred
	// oblique views over axis-aligned ones), plus Top and Side presets.
	var CAMERA_PRESETS = {
		iso: { x: 1, y: 0.82, z: 1 },
		top: { x: 0.02, y: 1, z: 0.02 },
		side: { x: 1, y: 0, z: 0.02 }
	};

	// Link springs per relation: hierarchy clusters pull tight, semantic links
	// stay longer and softer so the force view reads as structure, not a hairball.
	var LINK_DISTANCE = {
		depends_on: 34,
		related_to: 170,
		belongs_to: 46,
		contains: 70,
		uses: 42,
		published_as: 44,
		owns: 88,
		documents: 46,
		implements: 46
	};
	var LINK_STRENGTH = {
		related_to: 0.05,
		belongs_to: 0.45,
		contains: 0.4,
		owns: 0.4,
		depends_on: 0.4
	};
	var DEFAULT_LINK_DISTANCE = 60;
	var DEFAULT_LINK_STRENGTH = 0.32;
	var GRAVITY = 0.08;

	var PILL_DARK = 'rgba(5, 19, 21, 0.82)';
	var PILL_LIGHT = 'rgba(255, 255, 255, 0.9)';

	// ── Bundle loader ───────────────────────────────────────────────────────

	var probeResult = null;
	var loadState = 'idle'; // idle | loading | ready | error
	var loadWaiters = [];

	/**
	 * Whether this browser/device can render the 3D lens (WebGL 2 probe).
	 *
	 * three.js r163+ removed WebGL 1, so probing WebGL 2 BEFORE requesting the
	 * bundle is the contract: unsupported browsers never download a byte.
	 *
	 * @return {boolean} True when a WebGL 2 context can be created.
	 */
	function isSupported() {
		if ( probeResult !== null ) {
			return probeResult;
		}
		try {
			var canvas = document.createElement( 'canvas' );
			var gl = canvas.getContext( 'webgl2' );
			if ( ! gl ) {
				probeResult = false;
				return probeResult;
			}
			var lose = gl.getExtension( 'WEBGL_lose_context' );
			if ( lose ) {
				lose.loseContext();
			}
			probeResult = true;
		} catch ( err ) {
			probeResult = false;
		}
		return probeResult;
	}

	function bundleGlobal() {
		var lib = window[ BUNDLE_GLOBAL ];
		return lib && lib.ForceGraph3D ? lib : null;
	}

	function flushLoadWaiters( ok ) {
		var waiters = loadWaiters;
		loadWaiters = [];
		for ( var i = 0; i < waiters.length; i++ ) {
			try {
				if ( ok ) {
					waiters[ i ].onLoad( bundleGlobal() );
				} else {
					waiters[ i ].onError();
				}
			} catch ( err ) {
				// A caller error must not stop the remaining waiters.
			}
		}
	}

	/**
	 * Inject the versioned bundle script once, then invoke onLoad/onError.
	 *
	 * @param {string}   url     Versioned local bundle URL.
	 * @param {Function} onLoad  Called once `window.NvoosGraph3D` exists.
	 * @param {Function} onError Called when the script fails to load.
	 */
	function load( url, onLoad, onError ) {
		if ( bundleGlobal() ) {
			onLoad( bundleGlobal() );
			return;
		}
		loadWaiters.push( { onLoad: onLoad, onError: onError } );
		if ( loadState === 'loading' ) {
			return;
		}
		loadState = 'loading';
		var script = document.createElement( 'script' );
		script.src = url;
		script.async = true;
		script.setAttribute( SCRIPT_ATTR, '1' );
		script.onload = function () {
			if ( bundleGlobal() ) {
				loadState = 'ready';
				flushLoadWaiters( true );
			} else {
				loadState = 'error';
				if ( script.parentNode ) {
					script.parentNode.removeChild( script );
				}
				flushLoadWaiters( false );
			}
		};
		script.onerror = function () {
			loadState = 'error';
			if ( script.parentNode ) {
				script.parentNode.removeChild( script );
			}
			flushLoadWaiters( false );
		};
		( document.head || document.documentElement ).appendChild( script );
	}

	// ── Pure helpers (also exported for scripts/verify-3d-lens.js) ──────────

	function clamp( value, min, max ) {
		return Math.min( max, Math.max( min, value ) );
	}

	function hash01( str ) {
		var h = 2166136261;
		var s = String( str );
		for ( var i = 0; i < s.length; i++ ) {
			h ^= s.charCodeAt( i );
			h = Math.imul( h, 16777619 );
		}
		return ( ( h >>> 0 ) % 100000 ) / 100000;
	}

	function parseHex( color ) {
		var s = String( color || '' ).trim();
		if ( s.charAt( 0 ) === '#' ) {
			s = s.slice( 1 );
		}
		if ( s.length === 3 ) {
			s = s.charAt( 0 ) + s.charAt( 0 ) + s.charAt( 1 ) + s.charAt( 1 ) + s.charAt( 2 ) + s.charAt( 2 );
		}
		if ( s.length !== 6 || ! /^[0-9a-f]+$/i.test( s ) ) {
			return null;
		}
		return [
			parseInt( s.slice( 0, 2 ), 16 ),
			parseInt( s.slice( 2, 4 ), 16 ),
			parseInt( s.slice( 4, 6 ), 16 )
		];
	}

	function toHex2( n ) {
		var v = Math.round( clamp( n, 0, 255 ) );
		return ( v < 16 ? '0' : '' ) + v.toString( 16 );
	}

	/**
	 * Blend `hex` toward `toward` by `weight` (0 = hex, 1 = toward).
	 *
	 * Used to dim nodes/links in 3D: a colour blended toward the backdrop reads
	 * like the 2D faded opacity without transparent materials or sorting costs.
	 * Unparseable input is returned unchanged.
	 *
	 * @param {string} hex    Source colour.
	 * @param {string} toward Backdrop colour.
	 * @param {number} weight Blend factor 0..1.
	 * @return {string} Hex colour.
	 */
	function mixHex( hex, toward, weight ) {
		var a = parseHex( hex );
		var b = parseHex( toward ) || [ 15, 15, 26 ];
		if ( ! a ) {
			return hex;
		}
		var w = clamp( Number( weight ) || 0, 0, 1 );
		return '#' +
			toHex2( a[ 0 ] + ( b[ 0 ] - a[ 0 ] ) * w ) +
			toHex2( a[ 1 ] + ( b[ 1 ] - a[ 1 ] ) * w ) +
			toHex2( a[ 2 ] + ( b[ 2 ] - a[ 2 ] ) * w );
	}

	/** Sphere radius multiplier for a zoom ratio (1 = the fitted view). */
	function nodeScaleFor( ratio ) {
		if ( ! isFinite( ratio ) || ratio <= 0 ) {
			return 1;
		}
		return clamp( 1 / Math.sqrt( ratio ), NODE_SCALE_MIN, NODE_SCALE_MAX );
	}

	/** Label budget for a viewport (36 per Mpixel, at least 16). */
	function labelBudget( width, height ) {
		var w = Math.max( 1, Number( width ) || 1 );
		var h = Math.max( 1, Number( height ) || 1 );
		return Math.max( LABEL_BUDGET_MIN, Math.round( ( ( w * h ) / 1000000 ) * LABEL_BUDGET_PER_MP ) );
	}

	/** Which label band a camera-distance / scene-radius ratio allows. */
	function bandForRatio( ratio ) {
		if ( ! isFinite( ratio ) || ratio <= 0 ) {
			return BAND_ALL;
		}
		if ( ratio >= BAND_FAR_DISTANCE ) {
			return BAND_KEY;
		}
		if ( ratio >= BAND_MID_DISTANCE ) {
			return BAND_BUSY;
		}
		if ( ratio >= BAND_NEAR_DISTANCE ) {
			return BAND_MEDIUM;
		}
		return BAND_ALL;
	}

	/**
	 * Centre the 2D layout positions on the origin and scale them into a fixed
	 * half-extent (LAYER_EXTENT) so 3D layouts work at one comfortable scale.
	 * When every node sits on the same point (or there is one node) a small
	 * deterministic circle spreads them instead of collapsing to the origin.
	 *
	 * @param {Array<Object>} nodes Snapshot nodes with x/y.
	 * @return {Object} id => { x, y }.
	 */
	function normalizePositions( nodes ) {
		var out = {};
		var list = nodes || [];
		var count = list.length;
		if ( ! count ) {
			return out;
		}
		var gx = 0;
		var gy = 0;
		var i;
		for ( i = 0; i < count; i++ ) {
			gx += Number( list[ i ].x ) || 0;
			gy += Number( list[ i ].y ) || 0;
		}
		gx /= count;
		gy /= count;
		var radius = 0;
		for ( i = 0; i < count; i++ ) {
			var dx = ( Number( list[ i ].x ) || 0 ) - gx;
			var dy = ( Number( list[ i ].y ) || 0 ) - gy;
			var d = Math.sqrt( dx * dx + dy * dy );
			if ( d > radius ) {
				radius = d;
			}
		}
		if ( radius < 0.001 ) {
			var ring = Math.min( LAYER_EXTENT * 0.6, 40 + count * 6 );
			for ( i = 0; i < count; i++ ) {
				var angle = ( i / count ) * Math.PI * 2;
				out[ String( list[ i ].id ) ] = {
					x: Math.cos( angle ) * ring,
					y: Math.sin( angle ) * ring
				};
			}
			return out;
		}
		var scale = LAYER_EXTENT / radius;
		for ( i = 0; i < count; i++ ) {
			out[ String( list[ i ].id ) ] = {
				x: ( ( Number( list[ i ].x ) || 0 ) - gx ) * scale,
				y: ( ( Number( list[ i ].y ) || 0 ) - gy ) * scale
			};
		}
		return out;
	}

	function layerKey( node, zBasis ) {
		if ( zBasis === 'community' ) {
			return node.community ? String( node.community ) : '—';
		}
		return node.type ? String( node.type ) : '—';
	}

	/**
	 * Deterministic Depth-layers layout: x/y from the 2D positions, z bands by
	 * community or type (groups sorted by key, bands centred on z = 0).
	 *
	 * @param {Array<Object>} nodes  Snapshot nodes.
	 * @param {string}        zBasis 'community' | 'type'.
	 * @return {Object} id => { x, y, z }.
	 */
	function computeLayers( nodes, zBasis ) {
		var out = {};
		var list = nodes || [];
		if ( ! list.length ) {
			return out;
		}
		var flat = normalizePositions( list );
		var groups = {};
		var i;
		for ( i = 0; i < list.length; i++ ) {
			var key = layerKey( list[ i ], zBasis );
			groups[ key ] = groups[ key ] || { key: key, count: 0 };
			groups[ key ].count += 1;
		}
		var keys = [];
		for ( var k in groups ) {
			if ( Object.prototype.hasOwnProperty.call( groups, k ) ) {
				keys.push( k );
			}
		}
		keys.sort( function ( a, b ) {
			return a < b ? -1 : ( a > b ? 1 : 0 );
		} );
		var zByKey = {};
		for ( i = 0; i < keys.length; i++ ) {
			zByKey[ keys[ i ] ] = ( i - ( keys.length - 1 ) / 2 ) * LAYER_SPACING;
		}
		for ( i = 0; i < list.length; i++ ) {
			var id = String( list[ i ].id );
			var p = flat[ id ] || { x: 0, y: 0 };
			out[ id ] = {
				x: p.x,
				y: p.y,
				z: zByKey[ layerKey( list[ i ], zBasis ) ] || 0
			};
		}
		return out;
	}

	/**
	 * Screen-direction nearest-node pick (the 3D twin of the 2D arrow-key
	 * navigation): among points aligned with the direction from `fromId`, pick
	 * the closest; fall back to the first point when nothing is aligned.
	 *
	 * @param {Array<Object>} points    [{ id, x, y }] screen coordinates.
	 * @param {string|null}   fromId    Current node id (or null to pick the first).
	 * @param {string}        direction ArrowUp | ArrowDown | ArrowLeft | ArrowRight.
	 * @return {string|null} Chosen id.
	 */
	function pickNearest( points, fromId, direction ) {
		if ( ! points || ! points.length ) {
			return null;
		}
		var origin = null;
		var i;
		for ( i = 0; i < points.length; i++ ) {
			if ( points[ i ].id === fromId ) {
				origin = points[ i ];
				break;
			}
		}
		var ox = origin ? origin.x : 0;
		var oy = origin ? origin.y : 0;
		var best = null;
		var bestDist = Infinity;
		for ( i = 0; i < points.length; i++ ) {
			var p = points[ i ];
			if ( fromId && p.id === fromId ) {
				continue;
			}
			var dx = p.x - ox;
			var dy = p.y - oy;
			var dist = dx * dx + dy * dy;
			var aligned = false;
			if ( direction === 'ArrowLeft' ) {
				aligned = dx < 0 && Math.abs( dx ) >= Math.abs( dy );
			} else if ( direction === 'ArrowRight' ) {
				aligned = dx > 0 && Math.abs( dx ) >= Math.abs( dy );
			} else if ( direction === 'ArrowUp' ) {
				aligned = dy < 0 && Math.abs( dy ) > Math.abs( dx );
			} else if ( direction === 'ArrowDown' ) {
				aligned = dy > 0 && Math.abs( dy ) > Math.abs( dx );
			}
			if ( aligned && dist < bestDist ) {
				bestDist = dist;
				best = p.id;
			}
		}
		if ( best === null ) {
			best = points[ 0 ].id;
		}
		return best;
	}

	function volume( size ) {
		var radius = Math.max( 2, Number( size ) || 2 ) / 2;
		return radius * radius * radius;
	}

	function shortLabel( text ) {
		var s = String( text || '' );
		return s.length > MAX_LABEL_CHARS ? s.slice( 0, MAX_LABEL_CHARS - 1 ) + '…' : s;
	}

	function drawPill( context, width, height, radius ) {
		context.beginPath();
		if ( typeof context.roundRect === 'function' ) {
			context.roundRect( 0, 0, width, height, radius );
		} else {
			context.rect( 0, 0, width, height );
		}
		context.fill();
	}

	// ── Scene factory ────────────────────────────────────────────────────────

	/**
	 * Mount a 3D scene inside `container`.
	 *
	 * @param {HTMLElement} container Host element (the explorer stage).
	 * @param {Object}      snapshot  Initial snapshot (see admin build3DSnapshot()).
	 * @param {Object}      options   Callbacks: onSelect(id|null), onHover(node|null, pointer),
	 *                                onZoom(ratio), onContextLost(), onContextRestored().
	 * @return {Object} Scene handle.
	 */
	function mount( container, snapshot, options ) {
		var lib = bundleGlobal();
		var THREE = lib && lib.THREE;
		var ForceGraph3D = lib && lib.ForceGraph3D;
		var opts = options || {};
		if ( ! THREE || ! ForceGraph3D ) {
			throw new Error( 'NvoosGraph3D bundle is not loaded' );
		}

		var stage = document.createElement( 'div' );
		stage.className = 'nvoos-cg-3d-stage';
		stage.setAttribute( 'data-nvoos-cg-3d', 'stage' );
		container.appendChild( stage );

		// Cytoscape binds its mouse interaction handlers on the explorer
		// container, so mouse/touch events bubbling out of the WebGL stage would
		// also emit 2D hover and tap events against the hidden Cytoscape graph.
		// Stop those at the stage boundary; the renderer's own listeners live
		// inside the stage and run before this bubble-phase handler. Pointer
		// move/up events are left alone because the orbit controls listen for
		// them on the document.
		var isolateStartTypes = [ 'mousedown', 'mouseup', 'mousemove', 'touchstart', 'pointerdown' ];
		var stopStageBubble = function ( event ) {
			event.stopPropagation();
		};
		for ( var iso = 0; iso < isolateStartTypes.length; iso++ ) {
			stage.addEventListener( isolateStartTypes[ iso ], stopStageBubble, false );
		}

		var graph = new ForceGraph3D( stage, { controlType: 'orbit' } );

		// Depth cues beyond perspective: rebalance the stock ambient + key light
		// (avoiding washed-out colours), add a cool sky/ground hemisphere light
		// plus a back-side rim light for volume, and scene fog faded from the
		// measured cloud radius.
		var scene = graph.scene();
		scene.add( new THREE.HemisphereLight( 0xcfe2ff, 0x0b1d1b, 0.55 ) );
		var rimLight = new THREE.DirectionalLight( 0x9fc8ff, 0.5 );
		rimLight.position.set( -1, 0.8, -1.4 );
		rimLight.userData.nvoosRim = true;
		scene.add( rimLight );
		var fog = new THREE.Fog( 0x0f0f1a, 1, 100000 );
		scene.fog = fog;
		var lightsBalanced = false;

		function balanceStockLights() {
			if ( lightsBalanced ) {
				return;
			}
			var found = 0;
			scene.traverse( function ( obj ) {
				if ( obj.isAmbientLight ) {
					obj.intensity = Math.PI * 0.5;
					found += 1;
				} else if ( obj.isDirectionalLight && ! obj.userData.nvoosRim ) {
					obj.intensity = Math.PI * 0.5;
					found += 1;
				}
			} );
			if ( found >= 2 ) {
				lightsBalanced = true;
			}
		}

		// ── State ────────────────────────────────────────────────────────────
		var nodeObjects = {}; // id => node object fed to the force graph
		var linkObjects = {}; // id => link object fed to the force graph
		var labelState = {}; // id => { text, color, band, anchor, rank, aspect }
		var labelSprites = {}; // id => { key, sprite, aspect }
		var neighbours = {}; // id => { neighbourId: true }
		var currentNodes = []; // node objects currently in the graph
		var currentBand = BAND_KEY;
		var sceneRadius = 0;
		var sceneCentre = new THREE.Vector3();
		var labelPassFrame = 0;
		var labelPassTimer = 0;
		var followPassTimer = 0;
		var hoverApplyTimer = 0;
		var lastLabelPass = 0;
		var lastStructure = '';
		var lastLabels = '';
		var lastAppearance = '';
		var paused = false;
		var disposed = false;
		var interacted = false;
		var animate = true;
		var currentLayout = '';
		var engineSettled = true;
		var fitFrame = 0;
		var fitTimer = 0;
		var zoomReference = 0;
		var zoomReferenceRadius = 0;
		var selectedId = null;
		var hoverId = null;
		var currentPreset = 'iso';
		var needsIso = true;
		var appliedScale = 1;
		var minLabelZoom = 0.35;
		var hoverFocus = true;
		var background = '#0f0f1a';
		var dark = true;
		var pillBg = PILL_DARK;
		var selectionColor = '#ffffff';
		var edgeOpacity = 0.42;
		var ringSprite = null;
		var ringKey = '';
		var pointer = { x: 0, y: 0 };
		var contextLost = false;

		var measureCanvas = document.createElement( 'canvas' );
		var measureContext = measureCanvas.getContext( '2d' );

		function labelAspect( text ) {
			var width = 96;
			if ( measureContext ) {
				measureContext.font = LABEL_FONT;
				width = Math.max( 48, Math.ceil( measureContext.measureText( shortLabel( text ) ).width ) + 20 );
			}
			return width / LABEL_HEIGHT;
		}

		function endpointId( endpoint ) {
			if ( endpoint && typeof endpoint === 'object' ) {
				return String( endpoint.id );
			}
			return String( endpoint );
		}

		// ── Colour accessors (dim = blend toward the backdrop) ──────────────

		function isHoverMember( id ) {
			if ( ! hoverId ) {
				return true;
			}
			if ( id === hoverId ) {
				return true;
			}
			return !! ( neighbours[ hoverId ] && neighbours[ hoverId ][ id ] );
		}

		function isNodeDimmed( node ) {
			if ( node.dim ) {
				return true;
			}
			if ( hoverId && hoverFocus && ! isHoverMember( node.id ) ) {
				return true;
			}
			return false;
		}

		function displayNodeColor( node ) {
			var base = node.color || '#8b8fa3';
			return isNodeDimmed( node ) ? mixHex( base, background, DIM_BLEND ) : base;
		}

		function displayLinkColor( link ) {
			var base = link.color || '#5b6478';
			var dim = !! link.dim;
			if ( hoverId && hoverFocus ) {
				var s = endpointId( link.source );
				var t = endpointId( link.target );
				if ( s !== hoverId && t !== hoverId ) {
					dim = true;
				}
			}
			return dim ? mixHex( base, background, DIM_BLEND ) : base;
		}

		function nodeColorAccessor() {
			return function ( node ) {
				return displayNodeColor( node );
			};
		}

		function linkColorAccessor() {
			return function ( link ) {
				return displayLinkColor( link );
			};
		}

		function arrowLengthAccessor() {
			return function ( link ) {
				return link.arrow ? 4 : 0;
			};
		}

		function arrowColorAccessor() {
			return function ( link ) {
				return displayLinkColor( link );
			};
		}

		function nodeValAccessor() {
			var scale = appliedScale;
			return function ( node ) {
				return volume( ( Number( node.size ) || 12 ) * scale );
			};
		}

		// ── Sprites: labels + selection ring ─────────────────────────────────

		function makeLabelSprite( text, color, pill ) {
			var canvas = document.createElement( 'canvas' );
			var font = LABEL_FONT;
			var height = LABEL_HEIGHT;
			var width = 96;
			var measure = canvas.getContext( '2d' );
			var shown = shortLabel( text );
			if ( measure ) {
				measure.font = font;
				width = Math.max( 48, Math.ceil( measure.measureText( shown ).width ) + 20 );
			}
			canvas.width = width;
			canvas.height = height;
			var draw = canvas.getContext( '2d' );
			if ( draw ) {
				draw.font = font;
				draw.textBaseline = 'middle';
				draw.fillStyle = pill;
				drawPill( draw, width, height, 10 );
				draw.fillStyle = color;
				draw.fillText( shown, 10, height / 2 + 1 );
			}
			var texture = new THREE.CanvasTexture( canvas );
			texture.colorSpace = THREE.SRGBColorSpace;
			texture.minFilter = THREE.LinearFilter;
			var material = new THREE.SpriteMaterial( {
				map: texture,
				transparent: true,
				depthTest: false,
				depthWrite: false,
				sizeAttenuation: false,
				fog: false
			} );
			var sprite = new THREE.Sprite( material );
			sprite.scale.set( ( width / height ) * LABEL_SCREEN_HEIGHT, LABEL_SCREEN_HEIGHT, 1 );
			sprite.center.set( 0.5, LABEL_CENTER_Y );
			sprite.renderOrder = 20;
			sprite.visible = false;
			sprite.userData.aspect = width / height;
			return sprite;
		}

		function disposeSprite( id ) {
			var entry = labelSprites[ id ];
			if ( ! entry ) {
				return;
			}
			if ( entry.sprite.parent ) {
				entry.sprite.parent.remove( entry.sprite );
			}
			if ( entry.sprite.material.map ) {
				entry.sprite.material.map.dispose();
			}
			entry.sprite.material.dispose();
			delete labelSprites[ id ];
		}

		function ensureSprite( node, label, hovered ) {
			var color = hovered ? selectionColor : label.color;
			var key = label.text + '|' + color + '|' + pillBg;
			var cached = labelSprites[ node.id ];
			if ( cached && cached.key === key ) {
				return cached.sprite;
			}
			if ( cached ) {
				disposeSprite( node.id );
			}
			var sprite = makeLabelSprite( label.text, color, pillBg );
			scene.add( sprite );
			labelSprites[ node.id ] = {
				key: key,
				sprite: sprite,
				aspect: label.aspect
			};
			return sprite;
		}

		function makeRingSprite( color ) {
			var canvas = document.createElement( 'canvas' );
			canvas.width = 128;
			canvas.height = 128;
			var draw = canvas.getContext( '2d' );
			if ( draw ) {
				draw.strokeStyle = color;
				draw.lineWidth = 7;
				draw.beginPath();
				draw.arc( 64, 64, 56, 0, Math.PI * 2 );
				draw.stroke();
			}
			var texture = new THREE.CanvasTexture( canvas );
			texture.colorSpace = THREE.SRGBColorSpace;
			texture.minFilter = THREE.LinearFilter;
			var material = new THREE.SpriteMaterial( {
				map: texture,
				transparent: true,
				depthTest: false,
				depthWrite: false,
				sizeAttenuation: false,
				fog: false
			} );
			var sprite = new THREE.Sprite( material );
			sprite.center.set( 0.5, 0.5 );
			sprite.renderOrder = 19;
			sprite.visible = false;
			return sprite;
		}

		function disposeRing() {
			if ( ! ringSprite ) {
				return;
			}
			if ( ringSprite.parent ) {
				ringSprite.parent.remove( ringSprite );
			}
			if ( ringSprite.material.map ) {
				ringSprite.material.map.dispose();
			}
			ringSprite.material.dispose();
			ringSprite = null;
			ringKey = '';
		}

		var ringVec = new THREE.Vector3();

		function updateRing( scale ) {
			var node = selectedId ? nodeObjects[ selectedId ] : null;
			if ( ! node || disposed ) {
				if ( ringSprite ) {
					ringSprite.visible = false;
				}
				return;
			}
			if ( ! ringSprite || ringKey !== selectionColor ) {
				disposeRing();
				ringSprite = makeRingSprite( selectionColor );
				ringKey = selectionColor;
				scene.add( ringSprite );
			}
			var camera = graph.camera();
			camera.updateMatrixWorld();
			camera.getWorldPosition( ringVec );
			var dx = ( node.x || 0 ) - ringVec.x;
			var dy = ( node.y || 0 ) - ringVec.y;
			var dz = ( node.z || 0 ) - ringVec.z;
			var dist = Math.sqrt( dx * dx + dy * dy + dz * dz );
			var radius = Math.max( 2, Number( node.size ) || 12 ) * scale / 2;
			var screenScale = dist > 0.001 ? ( 2 * radius * 1.5 ) / dist : 0.05;
			ringSprite.position.set( node.x || 0, node.y || 0, node.z || 0 );
			ringSprite.scale.set( screenScale, screenScale, 1 );
			ringSprite.visible = true;
		}

		// ── Force layout springs ─────────────────────────────────────────────

		function makeGravity( strength ) {
			var nodes = [];
			var force = function ( alpha ) {
				var k = strength * alpha;
				for ( var i = 0; i < nodes.length; i++ ) {
					var node = nodes[ i ];
					if ( node.fx != null || node.fy != null || node.fz != null ) {
						continue;
					}
					node.vx = ( node.vx || 0 ) - ( node.x || 0 ) * k;
					node.vy = ( node.vy || 0 ) - ( node.y || 0 ) * k;
					node.vz = ( node.vz || 0 ) - ( node.z || 0 ) * k;
				}
			};
			force.initialize = function ( list ) {
				nodes = list;
			};
			return force;
		}

		function applyForces() {
			var link = graph.d3Force( 'link' );
			if ( link && link.distance ) {
				link.distance( function ( value ) {
					var key = String( value.relation || '' );
					return Object.prototype.hasOwnProperty.call( LINK_DISTANCE, key ) ? LINK_DISTANCE[ key ] : DEFAULT_LINK_DISTANCE;
				} );
			}
			if ( link && link.strength ) {
				link.strength( function ( value ) {
					var key = String( value.relation || '' );
					return Object.prototype.hasOwnProperty.call( LINK_STRENGTH, key ) ? LINK_STRENGTH[ key ] : DEFAULT_LINK_STRENGTH;
				} );
			}
			var charge = graph.d3Force( 'charge' );
			if ( charge && charge.strength ) {
				charge.strength( function ( node ) {
					return node.links ? -( 18 + Math.min( 160, node.links * 9 ) ) : -6;
				} );
			}
			graph.d3Force( 'gravity', makeGravity( GRAVITY ) );
		}

		function applyEngineMode( layout ) {
			if ( layout === 'layers' ) {
				// Positions are assigned: nothing may move.
				graph.cooldownTicks( 0 ).cooldownTime( 0 ).warmupTicks( 0 );
				return;
			}
			if ( ! animate ) {
				// Reduced motion: settle synchronously before the first frame.
				graph.cooldownTicks( 0 ).cooldownTime( 0 ).warmupTicks( FORCE_TICKS );
				return;
			}
			graph.cooldownTicks( FORCE_TICKS ).cooldownTime( FORCE_MS ).warmupTicks( WARMUP_TICKS );
		}

		// ── Force graph configuration ────────────────────────────────────────

		graph
			.width( Math.max( 1, container.clientWidth ) )
			.height( Math.max( 1, container.clientHeight ) )
			.nodeId( 'id' )
			.nodeRelSize( 1 )
			.nodeVal( nodeValAccessor() )
			.nodeColor( nodeColorAccessor() )
			.nodeOpacity( 0.94 )
			.nodeResolution( 10 )
			// Node dragging is disabled (positions are layout-owned — WCAG 2.5.7).
			.enableNodeDrag( false )
			.linkColor( linkColorAccessor() )
			.linkOpacity( edgeOpacity )
			.linkWidth( 0 )
			.linkDirectionalArrowLength( arrowLengthAccessor() )
			.linkDirectionalArrowRelPos( 1 )
			.linkDirectionalArrowResolution( 6 )
			.linkDirectionalArrowColor( arrowColorAccessor() )
			.optimizeNodeRendering( true )
			.optimizeLinkRendering( true )
			.pointerRaycasterThrottleMs( 50 )
			.cooldownTicks( 0 )
			.cooldownTime( 0 )
			.warmupTicks( 0 )
			.d3AlphaDecay( 0.035 )
			.d3VelocityDecay( 0.35 )
			.showNavInfo( false )
			.onNodeClick( function ( node ) {
				if ( disposed ) {
					return;
				}
				if ( opts.onSelect ) {
					opts.onSelect( String( node.id ) );
				}
			} )
			.onBackgroundClick( function () {
				if ( disposed ) {
					return;
				}
				if ( opts.onSelect ) {
					opts.onSelect( null );
				}
			} )
			.onNodeHover( function ( node ) {
				if ( disposed || contextLost ) {
					return;
				}
				setHover( node ? String( node.id ) : null );
				reportHover();
				scheduleLabelPass();
			} )
			.onEngineTick( function () {
				scheduleLabelPass();
			} )
			.onEngineStop( function () {
				engineSettled = true;
				measureScene();
				var band = computeBand();
				if ( band !== currentBand ) {
					currentBand = band;
					scheduleLabelPass();
				}
				reportZoom();
				if ( currentLayout === 'force' && ! interacted && ! disposed ) {
					scheduleFit( animate );
				}
			} );

		var controls = graph.controls();
		if ( controls && controls.addEventListener ) {
			controls.addEventListener( 'start', function () {
				interacted = true;
				cancelFit();
			} );
			controls.addEventListener( 'change', function () {
				var band = computeBand();
				if ( band !== currentBand ) {
					currentBand = band;
					scheduleLabelPass();
				}
				reportZoom();
				scheduleLabelPass();
			} );
		}

		var canvas = graph.renderer().domElement;
		canvas.style.display = 'block';

		canvas.addEventListener(
			'webglcontextlost',
			function ( event ) {
				event.preventDefault();
				contextLost = true;
				pause();
				if ( opts.onContextLost ) {
					opts.onContextLost();
				}
			},
			false
		);
		canvas.addEventListener(
			'webglcontextrestored',
			function () {
				contextLost = false;
				try {
					graph.refresh();
				} catch ( err ) {
					// A half-restored renderer must not throw into the page.
				}
				if ( opts.onContextRestored ) {
					opts.onContextRestored();
				}
			},
			false
		);

		function trackPointer( event ) {
			var rect = canvas.getBoundingClientRect();
			pointer.x = event.clientX - rect.left;
			pointer.y = event.clientY - rect.top;
			if ( tooltipVisible && hoverId ) {
				reportHover();
			}
		}
		var tooltipVisible = false;
		stage.addEventListener( 'pointermove', trackPointer, false );
		stage.addEventListener(
			'pointerleave',
			function () {
				tooltipVisible = false;
				if ( hoverId ) {
					setHover( null );
					reportHover();
					scheduleLabelPass();
				}
			},
			false
		);

		function reportHover() {
			tooltipVisible = !! hoverId;
			if ( ! opts.onHover ) {
				return;
			}
			if ( hoverId && nodeObjects[ hoverId ] ) {
				var node = nodeObjects[ hoverId ];
				opts.onHover( node, { x: pointer.x, y: pointer.y } );
			} else {
				opts.onHover( null, null );
			}
		}

		function reportZoom() {
			if ( opts.onZoom ) {
				opts.onZoom( zoomRatio() );
			}
		}

		function setHover( id ) {
			if ( hoverId === id ) {
				return;
			}
			hoverId = id;
			if ( hoverApplyTimer ) {
				window.clearTimeout( hoverApplyTimer );
			}
			hoverApplyTimer = window.setTimeout( function () {
				hoverApplyTimer = 0;
				if ( disposed ) {
					return;
				}
				applyAppearance();
			}, 40 );
		}

		// ── Scene measurement, zoom depth, bands ─────────────────────────────

		function measureScene() {
			var nodes = currentNodes;
			if ( ! nodes.length ) {
				sceneRadius = 0;
				return;
			}
			var cx = 0;
			var cy = 0;
			var cz = 0;
			var i;
			for ( i = 0; i < nodes.length; i++ ) {
				cx += nodes[ i ].x || 0;
				cy += nodes[ i ].y || 0;
				cz += nodes[ i ].z || 0;
			}
			cx /= nodes.length;
			cy /= nodes.length;
			cz /= nodes.length;
			var radius = 0;
			for ( i = 0; i < nodes.length; i++ ) {
				var dx = ( nodes[ i ].x || 0 ) - cx;
				var dy = ( nodes[ i ].y || 0 ) - cy;
				var dz = ( nodes[ i ].z || 0 ) - cz;
				var d = Math.sqrt( dx * dx + dy * dy + dz * dz );
				if ( d > radius ) {
					radius = d;
				}
			}
			sceneCentre.set( cx, cy, cz );
			sceneRadius = radius;
			// Fog follows the cloud, not the camera: a fitted view keeps its near
			// side crisp while the far side fades into the backdrop.
			fog.near = Math.max( 1, radius * FOG_NEAR_RADIUS );
			fog.far = Math.max( fog.near + 1, radius * FOG_FAR_RADIUS );
			// Keep OrbitControls' dolly limits on the same scale as zoomBy().
			if ( radius > 0 && controls ) {
				if ( typeof controls.minDistance === 'number' ) {
					controls.minDistance = Math.max( 1, radius * ZOOM_MIN_DISTANCE );
				}
				if ( typeof controls.maxDistance === 'number' ) {
					controls.maxDistance = Math.max( 1, radius * ZOOM_MAX_DISTANCE );
				}
			}
		}

		function controlsTarget() {
			if ( controls && controls.target instanceof THREE.Vector3 ) {
				return controls.target;
			}
			return sceneCentre;
		}

		function computeBand() {
			if ( ! sceneRadius ) {
				return BAND_KEY;
			}
			var camera = graph.camera();
			var distance = camera.position.distanceTo( controlsTarget() );
			if ( ! isFinite( distance ) || distance <= 0 ) {
				return BAND_KEY;
			}
			return bandForRatio( distance / sceneRadius );
		}

		// ── Screen-space label LOD + depth-adaptive node scale ───────────────

		var lodPoint = new THREE.Vector3();
		var lodView = new THREE.Vector3();

		function updateLabelVisibility( scale ) {
			var id;
			for ( id in labelSprites ) {
				if ( Object.prototype.hasOwnProperty.call( labelSprites, id ) ) {
					labelSprites[ id ].sprite.visible = false;
				}
			}
			updateRing( scale );
			if ( ! labelState ) {
				return;
			}
			var camera = graph.camera();
			camera.updateMatrixWorld();
			camera.matrixWorldInverse.copy( camera.matrixWorld ).invert();
			var width = Math.max( 1, container.clientWidth );
			var height = Math.max( 1, container.clientHeight );
			// Sprite scale is view-space with a ×-z factor (sizeAttenuation off), so one
			// LABEL_SCREEN_HEIGHT unit projects to proj[1][1] · height / 2 px.
			var pillHeight = LABEL_SCREEN_HEIGHT * camera.projectionMatrix.elements[ 5 ] * ( height / 2 );
			var budget = labelBudget( width, height );
			var ratio = zoomRatio();
			var zoomOk = minLabelZoom <= 0 || ratio >= minLabelZoom;
			var candidates = [];
			for ( id in labelState ) {
				if ( ! Object.prototype.hasOwnProperty.call( labelState, id ) ) {
					continue;
				}
				var label = labelState[ id ];
				var node = nodeObjects[ id ];
				if ( ! node ) {
					continue;
				}
				var hovered = id === hoverId;
				var anchor = label.anchor || hovered;
				if ( ! anchor ) {
					if ( label.band > currentBand || ! zoomOk ) {
						continue;
					}
				}
				// The pill anchors above the sphere's top (lifted in mesh-local units).
				var lift = ( Math.max( 2, Number( node.size ) || 12 ) * scale / 2 ) * LABEL_TOP_LIFT;
				lodPoint.set( node.x || 0, ( node.y || 0 ) + lift, node.z || 0 );
				lodView.copy( lodPoint ).applyMatrix4( camera.matrixWorldInverse );
				if ( lodView.z > -1 ) {
					continue; // at or behind the camera
				}
				lodPoint.copy( lodView ).applyMatrix4( camera.projectionMatrix );
				if ( lodPoint.z < -1 || lodPoint.z > 1 ) {
					continue; // outside near/far
				}
				var sx = ( ( lodPoint.x + 1 ) / 2 ) * width;
				var sy = ( ( 1 - lodPoint.y ) / 2 ) * height;
				var pillWidth = label.aspect * pillHeight;
				var x0 = sx - pillWidth / 2 - LABEL_PILL_PADDING;
				var x1 = sx + pillWidth / 2 + LABEL_PILL_PADDING;
				var y0 = sy - ( LABEL_OFFSET_SCREEN + 1 ) * pillHeight - LABEL_PILL_PADDING;
				var y1 = sy - LABEL_OFFSET_SCREEN * pillHeight + LABEL_PILL_PADDING;
				if ( x1 < 0 || x0 > width || y1 < 0 || y0 > height ) {
					continue; // out of view
				}
				candidates.push( {
					id: id,
					x0: x0,
					y0: y0,
					x1: x1,
					y1: y1,
					rank: hovered ? Math.max( label.rank, 500000 ) : label.rank,
					anchor: anchor,
					hovered: hovered
				} );
			}
			candidates.sort( function ( a, b ) {
				if ( b.rank !== a.rank ) {
					return b.rank - a.rank;
				}
				return a.id < b.id ? -1 : ( a.id > b.id ? 1 : 0 );
			} );
			var placed = [];
			var extra = 0;
			for ( var i = 0; i < candidates.length; i++ ) {
				var candidate = candidates[ i ];
				if ( ! candidate.anchor && extra >= budget ) {
					continue;
				}
				var collides = false;
				for ( var j = 0; j < placed.length; j++ ) {
					var rect = placed[ j ];
					if (
						candidate.x0 < rect.x1 &&
						candidate.x1 > rect.x0 &&
						candidate.y0 < rect.y1 &&
						candidate.y1 > rect.y0
					) {
						collides = true;
						break;
					}
				}
				if ( collides ) {
					continue;
				}
				var cnode = nodeObjects[ candidate.id ];
				var clabel = labelState[ candidate.id ];
				if ( ! cnode || ! clabel ) {
					continue;
				}
				var sprite = ensureSprite( cnode, clabel, candidate.hovered );
				var entry = labelSprites[ candidate.id ];
				if ( ! sprite || ! entry ) {
					continue;
				}
				var clift = ( Math.max( 2, Number( cnode.size ) || 12 ) * scale / 2 ) * LABEL_TOP_LIFT;
				sprite.position.set( cnode.x || 0, ( cnode.y || 0 ) + clift, cnode.z || 0 );
				sprite.scale.set( entry.aspect * LABEL_SCREEN_HEIGHT, LABEL_SCREEN_HEIGHT, 1 );
				sprite.visible = true;
				placed.push( candidate );
				if ( ! candidate.anchor ) {
					extra += 1;
				}
			}
		}

		function updateSceneLod() {
			if ( disposed ) {
				return;
			}
			balanceStockLights();
			var scale = nodeScaleFor( zoomRatio() );
			if ( Math.abs( scale - appliedScale ) > NODE_SCALE_EPSILON ) {
				appliedScale = scale;
				// Zoom-adaptive sphere radii: nodeVal drives the instanced radius.
				graph.nodeVal( nodeValAccessor() );
			}
			updateLabelVisibility( scale );
		}

		function scheduleLabelPass() {
			if ( disposed || labelPassFrame ) {
				return;
			}
			labelPassFrame = window.requestAnimationFrame( function () {
				labelPassFrame = 0;
				var now = window.performance && window.performance.now ? window.performance.now() : Date.now();
				var since = now - lastLabelPass;
				if ( since < LABEL_PASS_INTERVAL_MS ) {
					if ( labelPassTimer ) {
						window.clearTimeout( labelPassTimer );
					}
					labelPassTimer = window.setTimeout( function () {
						labelPassTimer = 0;
						scheduleLabelPass();
					}, LABEL_PASS_INTERVAL_MS - since );
					return;
				}
				lastLabelPass = now;
				updateSceneLod();
			} );
		}

		function refreshSceneLod() {
			scheduleLabelPass();
			if ( followPassTimer ) {
				window.clearTimeout( followPassTimer );
			}
			followPassTimer = window.setTimeout( function () {
				followPassTimer = 0;
				scheduleLabelPass();
			}, LABEL_PASS_INTERVAL_MS + 40 );
		}

		// ── Camera: fit, zoom, presets, recentre ─────────────────────────────

		function cancelFit() {
			if ( fitFrame ) {
				window.cancelAnimationFrame( fitFrame );
				fitFrame = 0;
			}
			if ( fitTimer ) {
				window.clearTimeout( fitTimer );
				fitTimer = 0;
			}
		}

		function aimPresetAt( name, duration ) {
			var target = controlsTarget();
			var camera = graph.camera();
			var distance = camera.position.distanceTo( target );
			if ( ! isFinite( distance ) || distance <= 0 ) {
				distance = Math.max( 200, sceneRadius * 3 );
			}
			var dir = CAMERA_PRESETS[ name ] || CAMERA_PRESETS.iso;
			var len = Math.sqrt( dir.x * dir.x + dir.y * dir.y + dir.z * dir.z ) || 1;
			graph.cameraPosition(
				{
					x: target.x + ( dir.x / len ) * distance,
					y: target.y + ( dir.y / len ) * distance,
					z: target.z + ( dir.z / len ) * distance
				},
				{ x: target.x, y: target.y, z: target.z },
				duration
			);
		}

		function scheduleFit( animateFit ) {
			cancelFit();
			var frames = 2;
			var step = function () {
				fitFrame = 0;
				if ( disposed ) {
					return;
				}
				if ( frames-- > 0 ) {
					fitFrame = window.requestAnimationFrame( step );
					return;
				}
				// First fit: orient to the oblique default before fitting so
				// zoomToFit() frames the cloud along the iso direction.
				if ( needsIso && currentPreset === 'iso' ) {
					needsIso = false;
					aimPresetAt( 'iso', 0 );
				}
				var duration = animateFit ? FIT_ANIMATION_MS : 0;
				graph.zoomToFit( duration, FIT_PADDING );
				fitTimer = window.setTimeout( function () {
					fitTimer = 0;
					if ( disposed ) {
						return;
					}
					rememberFit();
					reportZoom();
					scheduleLabelPass();
				}, duration + 60 );
			};
			fitFrame = window.requestAnimationFrame( step );
		}

		function rememberFit() {
			var camera = graph.camera();
			var target = controlsTarget();
			var distance = camera.position.distanceTo( target );
			if ( ! isFinite( distance ) || distance <= 0 ) {
				return;
			}
			zoomReference = distance;
			zoomReferenceRadius = Math.max( 1, sceneRadius );
		}

		/** Orbit zoom relative to the fitted view (1 ≈ fitted, >1 = closer in). */
		function zoomRatio() {
			if ( zoomReference <= 0 ) {
				return 1;
			}
			var camera = graph.camera();
			var distance = camera.position.distanceTo( controlsTarget() );
			if ( ! isFinite( distance ) || distance <= 0 ) {
				return 1;
			}
			// Scale the fitted distance with the scene: filtering changes the cloud.
			var reference = zoomReferenceRadius > 0 && sceneRadius > 0
				? zoomReference * ( sceneRadius / zoomReferenceRadius )
				: zoomReference;
			return reference > 0 ? reference / distance : 1;
		}

		function zoomBy( factor ) {
			if ( ! isFinite( factor ) || factor <= 0 || disposed ) {
				return;
			}
			var camera = graph.camera();
			var target = controlsTarget();
			var offset = camera.position.clone().sub( target );
			var distance = offset.length();
			if ( ! isFinite( distance ) || distance <= 0 ) {
				return;
			}
			if ( zoomReference <= 0 ) {
				rememberFit();
			}
			var next = distance / factor;
			if ( sceneRadius > 0 ) {
				next = clamp( next, sceneRadius * ZOOM_MIN_DISTANCE, sceneRadius * ZOOM_MAX_DISTANCE );
			}
			next = Math.max( 1, next );
			offset.multiplyScalar( next / distance );
			interacted = true;
			cancelFit();
			graph.cameraPosition(
				{ x: target.x + offset.x, y: target.y + offset.y, z: target.z + offset.z },
				{ x: target.x, y: target.y, z: target.z },
				0
			);
			reportZoom();
			scheduleLabelPass();
		}

		function aimAt( x, y, z, duration ) {
			var camera = graph.camera();
			graph.cameraPosition(
				{ x: camera.position.x, y: camera.position.y, z: camera.position.z },
				{ x: x, y: y, z: z },
				duration
			);
		}

		function recentreOn( id, animateRecentre ) {
			var node = nodeObjects[ id ];
			if ( ! node || disposed ) {
				return;
			}
			interacted = true;
			cancelFit();
			// The orbit target turns to the node; the camera keeps its position
			// and distance (Proposal 237 model).
			aimAt( node.x || 0, node.y || 0, node.z || 0, animateRecentre === false ? 0 : FOCAL_ANIMATION_MS );
			reportZoom();
			scheduleLabelPass();
		}

		function setPreset( name, animatePreset ) {
			if ( ! CAMERA_PRESETS[ name ] || disposed ) {
				return;
			}
			currentPreset = name;
			needsIso = false;
			interacted = true;
			cancelFit();
			aimPresetAt( name, animatePreset === false ? 0 : PRESET_ANIMATION_MS );
			reportZoom();
			scheduleLabelPass();
		}

		function fit( animateFit ) {
			if ( disposed ) {
				return;
			}
			interacted = false;
			if ( currentLayout === 'force' && ! engineSettled ) {
				return; // onEngineStop frames the settled cloud.
			}
			scheduleFit( animateFit !== false && animate );
		}

		function nearest( id, direction ) {
			if ( disposed || ! currentNodes.length ) {
				return null;
			}
			var camera = graph.camera();
			camera.updateMatrixWorld();
			var points = [];
			for ( var i = 0; i < currentNodes.length; i++ ) {
				var node = currentNodes[ i ];
				var screen;
				try {
					screen = graph.graph2ScreenCoords( node.x || 0, node.y || 0, node.z || 0 );
				} catch ( err ) {
					screen = null;
				}
				if ( screen ) {
					points.push( { id: String( node.id ), x: screen.x, y: screen.y } );
				}
			}
			return pickNearest( points, id || null, direction );
		}

		// ── Appearance ───────────────────────────────────────────────────────

		function applyAppearance() {
			if ( disposed ) {
				return;
			}
			graph.backgroundColor( background );
			graph.linkOpacity( edgeOpacity );
			graph.nodeColor( nodeColorAccessor() );
			graph.linkColor( linkColorAccessor() );
			graph.linkDirectionalArrowLength( arrowLengthAccessor() );
			graph.linkDirectionalArrowColor( arrowColorAccessor() );
			refreshSceneLod();
		}

		// ── Snapshot update ──────────────────────────────────────────────────

		function update( next ) {
			if ( disposed || ! next ) {
				return;
			}
			background = String( next.background || '#0f0f1a' );
			dark = next.dark !== false;
			pillBg = dark ? PILL_DARK : PILL_LIGHT;
			animate = next.animate !== false;
			hoverFocus = next.hoverFocus !== false;
			minLabelZoom = typeof next.minLabelZoom === 'number' && isFinite( next.minLabelZoom ) ? next.minLabelZoom : 0.35;
			selectionColor = String( next.selection || '#ffffff' );
			edgeOpacity = typeof next.edgeOpacity === 'number' ? next.edgeOpacity : ( dark ? 0.42 : 0.55 );
			selectedId = next.selected ? String( next.selected ) : null;
			var layout = next.layout === 'layers' ? 'layers' : 'force';
			var zBasis = next.zBasis === 'community' ? 'community' : 'type';
			var inputNodes = next.nodes || [];
			var inputLinks = next.links || [];
			var i;

			// Neighbour map for hover spotlight + link endpoints.
			neighbours = {};
			var presentInput = {};
			for ( i = 0; i < inputNodes.length; i++ ) {
				presentInput[ String( inputNodes[ i ].id ) ] = true;
			}
			for ( i = 0; i < inputLinks.length; i++ ) {
				var src = String( inputLinks[ i ].source );
				var tgt = String( inputLinks[ i ].target );
				if ( ! presentInput[ src ] || ! presentInput[ tgt ] ) {
					continue;
				}
				neighbours[ src ] = neighbours[ src ] || {};
				neighbours[ src ][ tgt ] = true;
				neighbours[ tgt ] = neighbours[ tgt ] || {};
				neighbours[ tgt ][ src ] = true;
			}
			if ( hoverId && ! presentInput[ hoverId ] ) {
				setHover( null );
				reportHover();
			}

			var layoutChanged = layout !== currentLayout;
			if ( layoutChanged ) {
				interacted = false;
			}
			var normal = normalizePositions( inputNodes );
			var layerPositions = layout === 'layers' ? computeLayers( inputNodes, zBasis ) : null;
			var reseedForce = layout === 'force' && currentLayout !== 'force';

			var visibleIds = {};
			var nextNodes = [];
			for ( i = 0; i < inputNodes.length; i++ ) {
				var input = inputNodes[ i ];
				var id = String( input.id );
				var obj = nodeObjects[ id ];
				if ( ! obj ) {
					var seed = layerPositions ? layerPositions[ id ] : null;
					var flat = normal[ id ] || { x: 0, y: 0 };
					obj = {
						id: id,
						label: String( input.label || id ),
						type: String( input.type || '' ),
						degree: Number( input.degree ) || 0,
						links: 0,
						community: String( input.community || '' ),
						color: String( input.color || '#8b8fa3' ),
						size: Math.max( 4, Number( input.size ) || 12 ),
						selected: !! input.selected,
						highlight: !! input.highlight,
						dim: !! input.dim,
						label3d: !! input.label3d,
						x: seed ? seed.x : flat.x,
						y: seed ? seed.y : flat.y,
						z: seed ? seed.z : ( hash01( id ) - 0.5 ) * FORCE_SEED_JITTER,
						vx: 0,
						vy: 0,
						vz: 0
					};
					nodeObjects[ id ] = obj;
				} else {
					obj.label = String( input.label || id );
					obj.type = String( input.type || '' );
					obj.degree = Number( input.degree ) || 0;
					obj.community = String( input.community || '' );
					obj.color = String( input.color || '#8b8fa3' );
					obj.size = Math.max( 4, Number( input.size ) || 12 );
					obj.selected = !! input.selected;
					obj.highlight = !! input.highlight;
					obj.dim = !! input.dim;
					obj.label3d = !! input.label3d;
					if ( layerPositions && layerPositions[ id ] ) {
						// Depth layers owns x/y/z: rewrite every update so a 2D
						// layout change or z-basis change lands deterministically.
						var lp = layerPositions[ id ];
						obj.x = lp.x;
						obj.y = lp.y;
						obj.z = lp.z;
						obj.vx = 0;
						obj.vy = 0;
						obj.vz = 0;
						delete obj.fx;
						delete obj.fy;
						delete obj.fz;
					} else if ( reseedForce && normal[ id ] ) {
						// Entering the force layout: seed from the current 2D layout
						// so toggling 2D <-> 3D / Layers <-> Force stays continuous.
						obj.x = normal[ id ].x;
						obj.y = normal[ id ].y;
						obj.z = ( hash01( id ) - 0.5 ) * FORCE_SEED_JITTER;
						obj.vx = 0;
						obj.vy = 0;
						obj.vz = 0;
						delete obj.fx;
						delete obj.fy;
						delete obj.fz;
					}
				}
				visibleIds[ id ] = true;
				nextNodes.push( obj );
			}
			currentNodes = nextNodes;

			for ( var spriteId in labelSprites ) {
				if ( Object.prototype.hasOwnProperty.call( labelSprites, spriteId ) && ! visibleIds[ spriteId ] ) {
					disposeSprite( spriteId );
				}
			}
			for ( var oldId in nodeObjects ) {
				if ( Object.prototype.hasOwnProperty.call( nodeObjects, oldId ) && ! visibleIds[ oldId ] ) {
					delete nodeObjects[ oldId ];
				}
			}
			if ( selectedId && ! visibleIds[ selectedId ] ) {
				selectedId = null;
			}

			var nextLinks = [];
			var linkIds = {};
			for ( i = 0; i < nextNodes.length; i++ ) {
				nextNodes[ i ].links = 0;
			}
			for ( i = 0; i < inputLinks.length; i++ ) {
				var inputLink = inputLinks[ i ];
				var sourceId = String( inputLink.source );
				var targetId = String( inputLink.target );
				if ( ! visibleIds[ sourceId ] || ! visibleIds[ targetId ] ) {
					continue;
				}
				var lid = String( inputLink.id );
				var lobj = linkObjects[ lid ];
				if ( ! lobj ) {
					lobj = {
						id: lid,
						source: sourceId,
						target: targetId,
						_src: sourceId,
						_tgt: targetId,
						relation: String( inputLink.relation || '' ),
						color: String( inputLink.color || '#5b6478' ),
						arrow: !! inputLink.arrow,
						dim: !! inputLink.dim
					};
					linkObjects[ lid ] = lobj;
				} else {
					lobj.relation = String( inputLink.relation || '' );
					lobj.color = String( inputLink.color || '#5b6478' );
					lobj.arrow = !! inputLink.arrow;
					lobj.dim = !! inputLink.dim;
					lobj._src = sourceId;
					lobj._tgt = targetId;
				}
				linkIds[ lid ] = true;
				nextLinks.push( lobj );
				if ( nodeObjects[ sourceId ] ) {
					nodeObjects[ sourceId ].links += 1;
				}
				if ( nodeObjects[ targetId ] ) {
					nodeObjects[ targetId ].links += 1;
				}
			}
			for ( var oldLinkId in linkObjects ) {
				if ( Object.prototype.hasOwnProperty.call( linkObjects, oldLinkId ) && ! linkIds[ oldLinkId ] ) {
					delete linkObjects[ oldLinkId ];
				}
			}

			// Label states: anchors are selected / highlighted / hubs (degree >= 10);
			// the rest are revealed by the zoom-depth bands and screen-space pass.
			var labels = {};
			for ( i = 0; i < nextNodes.length; i++ ) {
				var ln = nextNodes[ i ];
				var anchor = ln.selected || ln.highlight || ln.label3d || ln.degree >= 10;
				var band = anchor ? BAND_KEY : ( ln.degree >= 10 ? BAND_BUSY : ( ln.degree >= 3 ? BAND_MEDIUM : BAND_ALL ) );
				var labelColor = ln.dim ? String( next.muted || '#8b8fa3' ) : ( ln.selected || ln.highlight ? selectionColor : String( next.labelColor || '#e0e0ff' ) );
				labels[ ln.id ] = {
					text: String( ln.label || ln.id ),
					band: band,
					color: labelColor,
					anchor: anchor,
					rank: ( ln.selected ? 1000000 : 0 ) + ( ln.highlight ? 10000 : 0 ) + ln.degree,
					aspect: labelAspect( ln.label || ln.id )
				};
			}
			labelState = labels;
			for ( var oldLabelId in labelSprites ) {
				if ( Object.prototype.hasOwnProperty.call( labelSprites, oldLabelId ) && ! labelState[ oldLabelId ] ) {
					disposeSprite( oldLabelId );
				}
			}

			var labelParts = [];
			for ( var labId in labels ) {
				if ( Object.prototype.hasOwnProperty.call( labels, labId ) ) {
					var entry = labels[ labId ];
					labelParts.push( labId + '|' + entry.text + '|' + entry.color + '|' + entry.band + '|' + ( entry.anchor ? 1 : 0 ) );
				}
			}
			var labelSignature = labelParts.join( '\n' ) + '|' + pillBg + '|' + selectionColor;

			measureScene();

			// Spread is fixed in the plugin (no slider); the force layout uses the
			// relation springs above. Layers include the 2D position digest so a
			// 2D layout change re-places the depth bands.
			var layerSignature = '';
			if ( layout === 'layers' ) {
				var parts = [];
				for ( i = 0; i < inputNodes.length; i++ ) {
					parts.push( inputNodes[ i ].id + ':' + Math.round( Number( inputNodes[ i ].x ) || 0 ) + ',' + Math.round( Number( inputNodes[ i ].y ) || 0 ) );
				}
				layerSignature = parts.join( ';' );
			}
			var structureKey = [
				layout,
				zBasis,
				nextNodes.map( function ( n ) {
					return n.id;
				} ).join( ',' ),
				nextLinks.map( function ( l ) {
					return l.id;
				} ).join( ',' ),
				layerSignature
			].join( '|' );
			var appearanceParts = [];
			for ( i = 0; i < nextNodes.length; i++ ) {
				var an = nextNodes[ i ];
				appearanceParts.push( an.id + ':' + an.color + ':' + an.size + ':' + ( an.dim ? 1 : 0 ) + ':' + ( an.selected ? 1 : 0 ) );
			}
			var linkAppearanceParts = [];
			for ( i = 0; i < nextLinks.length; i++ ) {
				var al = nextLinks[ i ];
				linkAppearanceParts.push( al.id + ':' + al.color + ':' + ( al.dim ? 1 : 0 ) + ':' + ( al.arrow ? 1 : 0 ) );
			}
			var appearanceKey = appearanceParts.join( ',' ) + '|' + linkAppearanceParts.join( ',' ) + '|' + background + '|' + edgeOpacity + '|' + selectionColor + '|' + pillBg;

			var structureChanged = structureKey !== lastStructure;
			var labelsChanged = labelSignature !== lastLabels;
			var appearanceChanged = appearanceKey !== lastAppearance;

			fog.color.set( background );
			if ( structureChanged ) {
				applyEngineMode( layout );
				if ( layout === 'force' ) {
					applyForces();
					engineSettled = false;
				} else {
					engineSettled = true;
				}
				// d3-force-3d replaces string endpoints with node objects on the first
				// tick; a re-digested structure re-resolves them against the fresh node
				// array so filtered/re-added snapshots never keep stale references.
				for ( i = 0; i < nextLinks.length; i++ ) {
					nextLinks[ i ].source = nextLinks[ i ]._src;
					nextLinks[ i ].target = nextLinks[ i ]._tgt;
				}
				graph.graphData( { nodes: nextNodes, links: nextLinks } );
				measureScene();
				var freshBand = computeBand();
				if ( freshBand !== currentBand ) {
					currentBand = freshBand;
					scheduleLabelPass();
				}
				reportZoom();
				applyAppearance();
				if ( layout === 'layers' ) {
					graph.refresh();
					if ( ! interacted ) {
						scheduleFit( animate );
					}
				}
			} else if ( appearanceChanged ) {
				applyAppearance();
			}

			currentLayout = layout;
			lastStructure = structureKey;
			lastLabels = labelSignature;
			lastAppearance = appearanceKey;

			if ( structureChanged || labelsChanged ) {
				refreshSceneLod();
			}
		}

		function resize( refit ) {
			if ( disposed ) {
				return;
			}
			graph.width( Math.max( 1, container.clientWidth ) ).height( Math.max( 1, container.clientHeight ) );
			measureScene();
			refreshSceneLod();
			if ( refit ) {
				interacted = false;
				scheduleFit( animate );
			}
		}

		function pause() {
			if ( paused || disposed ) {
				return;
			}
			paused = true;
			try {
				graph.pauseAnimation();
			} catch ( err ) {
				// Pausing a partially constructed renderer must not throw.
			}
		}

		function resume() {
			if ( ! paused || disposed ) {
				return;
			}
			paused = false;
			try {
				graph.resumeAnimation();
			} catch ( err ) {
				// Resuming must not throw into the page.
			}
			scheduleLabelPass();
		}

		function dispose() {
			if ( disposed ) {
				return;
			}
			disposed = true;
			cancelFit();
			if ( labelPassFrame ) {
				window.cancelAnimationFrame( labelPassFrame );
			}
			labelPassFrame = 0;
			if ( labelPassTimer ) {
				window.clearTimeout( labelPassTimer );
			}
			labelPassTimer = 0;
			if ( followPassTimer ) {
				window.clearTimeout( followPassTimer );
			}
			followPassTimer = 0;
			if ( hoverApplyTimer ) {
				window.clearTimeout( hoverApplyTimer );
			}
			hoverApplyTimer = 0;
			for ( var id in labelSprites ) {
				if ( Object.prototype.hasOwnProperty.call( labelSprites, id ) ) {
					disposeSprite( id );
				}
			}
			disposeRing();
			try {
				graph._destructor();
			} catch ( err ) {
				// Tearing down a partially constructed scene must never throw.
			}
			// Drop the GL context so GPU memory is released; re-entering 3D builds
			// a fresh scene from the still-cached bundle script.
			try {
				var gl = canvas.getContext( 'webgl2' ) || canvas.getContext( 'webgl' );
				var lose = gl && gl.getExtension( 'WEBGL_lose_context' );
				if ( lose ) {
					lose.loseContext();
				}
			} catch ( err ) {
				// Losing an already-lost context is harmless.
			}
			if ( stage.parentNode ) {
				stage.parentNode.removeChild( stage );
			}
		}

		var handle = {
			update: update,
			fit: fit,
			zoomBy: zoomBy,
			getZoomRatio: zoomRatio,
			recentreOn: recentreOn,
			setPreset: setPreset,
			nearest: nearest,
			resize: resize,
			pause: pause,
			resume: resume,
			dispose: dispose
		};

		if ( snapshot ) {
			update( snapshot );
		}
		scheduleLabelPass();

		return handle;
	}

	window.nvoosContentGraph3D = {
		isSupported: isSupported,
		load: load,
		mount: mount,
		_pure: {
			nodeScaleFor: nodeScaleFor,
			labelBudget: labelBudget,
			bandForRatio: bandForRatio,
			mixHex: mixHex,
			normalizePositions: normalizePositions,
			computeLayers: computeLayers,
			pickNearest: pickNearest,
			constants: {
				BAND_KEY: BAND_KEY,
				BAND_BUSY: BAND_BUSY,
				BAND_MEDIUM: BAND_MEDIUM,
				BAND_ALL: BAND_ALL,
				LABEL_BUDGET_MIN: LABEL_BUDGET_MIN,
				LABEL_BUDGET_PER_MP: LABEL_BUDGET_PER_MP,
				LAYER_SPACING: LAYER_SPACING
			}
		}
	};
}( window, document ) );
