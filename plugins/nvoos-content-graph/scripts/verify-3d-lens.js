// SPDX-License-Identifier: GPL-3.0-or-later
/* jshint esversion: 6 */
/**
 * @fileoverview Standalone verification of the 3D lens controller and its shipped assets (no
 * browser, no WebGL). Run: node scripts/verify-3d-lens.js
 *
 * Loads assets/js/content-graph-3d.js with minimal document/window stubs, then
 * checks:
 *   1. WebGL 2 guard: isSupported() is false when getContext('webgl2') returns null
 *      and true when it returns a context (and releases the probe context).
 *   2. Lazy loader: load() injects one script tag and never injects when the
 *      bundle global already exists; a load error retries cleanly.
 *   3. Pure helpers: nodeScaleFor() bounds, labelBudget(), bandForRatio()
 *      thresholds, mixHex() dim blend, normalizePositions() scaling + fallback
 *      circle, computeLayers() deterministic z bands by community/type,
 *      pickNearest() screen-direction selection.
 *   4. Snapshot mapping contract markers in content-graph-admin.js (cap 800,
 *      cg-hidden filter, colour/size/selected/dim fields, layout/zBasis).
 *   5. Settings page markers (server-rendered 3D toggle + node list panel).
 *   6. Shipped vendor bundle: exists, is an IIFE defining NvoosGraph3D, no
 *      remote runtime URLs beyond licence/source strings, licence files present
 *      for every bundled package.
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const zlib = require( 'zlib' );

const ROOT = path.resolve( __dirname, '..' );
let fail = 0;
let pass = 0;

function check( label, cond ) {
	if ( cond ) {
		pass++;
		console.log( 'ok   ' + label );
	} else {
		fail++;
		console.log( 'FAIL ' + label );
	}
}

// ── Minimal browser stubs ──────────────────────────────────────────────────

let probeBehaviour = 'none'; // 'none' | 'webgl2' | 'lose'
let lostContexts = 0;
let appendedScripts = [];
const scriptState = { scripts: [] };

function makeCanvas() {
	return {
		getContext( kind ) {
			if ( kind === 'webgl2' && probeBehaviour !== 'none' ) {
				return {
					getExtension( name ) {
						if ( name === 'WEBGL_lose_context' && probeBehaviour === 'lose' ) {
							return {
								loseContext() {
									lostContexts++;
								}
							};
						}
						return null;
					}
				};
			}
			return null;
		}
	};
}

const fakeDocument = {
	createElement( tag ) {
		if ( tag === 'canvas' ) {
			return makeCanvas();
		}
		return {
			tagName: String( tag ).toUpperCase(),
			attrs: {},
			style: {},
			setAttribute( k, v ) {
				this.attrs[ k ] = v;
			},
			remove() {
				if ( this.parentNode ) {
					this.parentNode.removeChild( this );
				}
			},
			parentNode: null
		};
	},
	head: {
		appendChild( node ) {
			node.parentNode = this;
			appendedScripts.push( node );
			scriptState.scripts.push( node );
			return node;
		},
		removeChild( node ) {
			node.parentNode = null;
		}
	},
	documentElement: {
		appendChild( node ) {
			return fakeDocument.head.appendChild( node );
		}
	}
};

const fakeWindow = {
	performance: { now: () => Date.now() },
	requestAnimationFrame: () => 0,
	cancelAnimationFrame: () => {},
	setTimeout: ( fn ) => 0,
	clearTimeout: () => {}
};

global.window = fakeWindow;
global.document = fakeDocument;

require( '../assets/js/content-graph-3d.js' );

const api = fakeWindow.nvoosContentGraph3D;
const pure = api && api._pure;

check( 'controller exposes window.nvoosContentGraph3D', !! api && typeof api.mount === 'function' && typeof api.load === 'function' );

// ── 1. WebGL 2 guard ───────────────────────────────────────────────────────

// Reset cached probe via a fresh module load is not needed: isSupported caches
// its first result, so probe the supported path FIRST in a nested require.
delete require.cache[ require.resolve( '../assets/js/content-graph-3d.js' ) ];
probeBehaviour = 'lose';
require( '../assets/js/content-graph-3d.js' );
const apiSupported = fakeWindow.nvoosContentGraph3D;
check( 'WebGL 2 probe returns true when getContext("webgl2") yields a context', apiSupported.isSupported() === true );
check( 'WebGL 2 probe releases its probe context', lostContexts === 1 );

delete require.cache[ require.resolve( '../assets/js/content-graph-3d.js' ) ];
probeBehaviour = 'none';
require( '../assets/js/content-graph-3d.js' );
const apiUnsupported = fakeWindow.nvoosContentGraph3D;
check( 'WebGL 2 probe returns false when no webgl2 context exists', apiUnsupported.isSupported() === false );

// ── 2. Lazy loader ─────────────────────────────────────────────────────────

let loaded = 0;
let errored = 0;
appendedScripts = [];
apiUnsupported.load( 'assets/vendor/3d-force-graph/3d-force-graph.min.js?ver=1', () => loaded++, () => errored++ );
check( 'load() injects exactly one script tag', appendedScripts.length === 1 );
check( 'load() marks the script async with the local URL', appendedScripts[ 0 ] && appendedScripts[ 0 ].async === true && String( appendedScripts[ 0 ].src ).indexOf( 'assets/vendor/3d-force-graph/' ) === 0 );
appendedScripts[ 0 ].onload();
check( 'load() reports an error when the bundle global is missing after onload', errored === 1 && loaded === 0 );
check( 'load() removes the failed script so a retry can re-fetch', appendedScripts[ 0 ].parentNode === null );

// A successful load sets the global synchronously.
appendedScripts = [];
loaded = 0;
apiUnsupported.load( 'x.js', () => loaded++, () => errored++ );
fakeWindow.NvoosGraph3D = { ForceGraph3D: function () {}, THREE: {} };
appendedScripts[ 0 ].onload();
check( 'load() calls onLoad once the bundle global exists', loaded === 1 );
appendedScripts = [];
apiUnsupported.load( 'x.js', () => loaded++, () => errored++ );
check( 'load() does not re-inject the script when the bundle is cached', appendedScripts.length === 0 && loaded === 2 );

// ── 3. Pure helpers ────────────────────────────────────────────────────────

check( 'nodeScaleFor(1) = 1', pure.nodeScaleFor( 1 ) === 1 );
check( 'nodeScaleFor zoomed out grows spheres, bounded at 1.35', pure.nodeScaleFor( 0.25 ) === 1.35 && pure.nodeScaleFor( 0.8 ) > 1 && pure.nodeScaleFor( 0.8 ) < 1.35 );
check( 'nodeScaleFor zoomed in shrinks spheres, bounded at 0.3', pure.nodeScaleFor( 100 ) === 0.3 && pure.nodeScaleFor( 4 ) === 0.5 );
check( 'nodeScaleFor rejects invalid input', pure.nodeScaleFor( 0 ) === 1 && pure.nodeScaleFor( NaN ) === 1 );

check( 'labelBudget has a floor of 16', pure.labelBudget( 10, 10 ) === 16 );
check( 'labelBudget is ~36 per megapixel', pure.labelBudget( 1000, 1000 ) === 36 && pure.labelBudget( 2000, 1000 ) === 72 );

const C = pure.constants;
check( 'bandForRatio: far (>=1.7) shows anchors only', pure.bandForRatio( 2 ) === C.BAND_KEY );
check( 'bandForRatio: mid (>=1.05) shows hub labels', pure.bandForRatio( 1.2 ) === C.BAND_BUSY );
check( 'bandForRatio: near (>=0.55) shows degree-3 labels', pure.bandForRatio( 0.7 ) === C.BAND_MEDIUM );
check( 'bandForRatio: close-up (<0.55) shows all labels', pure.bandForRatio( 0.3 ) === C.BAND_ALL );

check( 'mixHex dims toward the backdrop', pure.mixHex( '#ffffff', '#000000', 0.5 ) === '#808080' && pure.mixHex( '#ff0000', '#000000', 0 ) === '#ff0000' );
check( 'mixHex leaves unparseable input unchanged', pure.mixHex( 'not-a-colour', '#000000', 0.5 ) === 'not-a-colour' );

const norm = pure.normalizePositions( [
	{ id: 'a', x: 0, y: 0 },
	{ id: 'b', x: 100, y: 0 },
	{ id: 'c', x: 0, y: 100 }
] );
check( 'normalizePositions centres the cloud', Math.abs( norm.a.x + norm.a.y + norm.b.x + norm.b.y + norm.c.x + norm.c.y ) < 0.001 );
check( 'normalizePositions scales the max radius to 220', Math.abs( Math.max( Math.hypot( norm.b.x, norm.b.y ), Math.hypot( norm.c.x, norm.c.y ) ) - 220 ) < 0.01 );
const collapsed = pure.normalizePositions( [ { id: 'a', x: 5, y: 5 }, { id: 'b', x: 5, y: 5 } ] );
check( 'normalizePositions spreads coincident nodes on a circle', Math.abs( Math.hypot( collapsed.a.x, collapsed.a.y ) - Math.hypot( collapsed.b.x, collapsed.b.y ) ) < 0.001 && Math.hypot( collapsed.a.x, collapsed.a.y ) > 0 );

const layerNodes = [
	{ id: 'a', x: 0, y: 0, community: 'c1', type: 'post' },
	{ id: 'b', x: 10, y: 0, community: 'c1', type: 'post' },
	{ id: 'c', x: 0, y: 10, community: 'c2', type: 'page' },
	{ id: 'd', x: 10, y: 10, community: 'c2', type: 'term' }
];
const byCommunity = pure.computeLayers( layerNodes, 'community' );
const byType = pure.computeLayers( layerNodes, 'type' );
check( 'computeLayers bands by community deterministically', byCommunity.a.z === byCommunity.b.z && byCommunity.c.z === byCommunity.d.z && byCommunity.a.z !== byCommunity.c.z && byCommunity.a.z === -C.LAYER_SPACING / 2 );
check( 'computeLayers bands by type (three bands centred on 0)', byType.a.z === byType.b.z && byType.c.z !== byType.a.z && byType.d.z !== byType.c.z && Math.abs( byType.a.z + byType.c.z + byType.d.z ) < 0.001 );
check( 'computeLayers is stable across calls', JSON.stringify( pure.computeLayers( layerNodes, 'type' ) ) === JSON.stringify( byType ) );
const layerNorm = pure.normalizePositions( layerNodes );
check( 'computeLayers x/y come from the normalised 2D layout', Math.abs( byCommunity.a.x - layerNorm.a.x ) < 0.001 && Math.abs( byCommunity.d.y - layerNorm.d.y ) < 0.001 );

const points = [
	{ id: 'me', x: 100, y: 100 },
	{ id: 'left', x: 20, y: 105 },
	{ id: 'up', x: 102, y: 20 },
	{ id: 'diag', x: 30, y: 30 }
];
check( 'pickNearest ArrowLeft chooses the left node', pure.pickNearest( points, 'me', 'ArrowLeft' ) === 'left' );
check( 'pickNearest ArrowUp chooses the upper node', pure.pickNearest( points, 'me', 'ArrowUp' ) === 'up' );
check( 'pickNearest falls back to the first point', pure.pickNearest( points, 'me', 'ArrowRight' ) === 'me' );
check( 'pickNearest handles an empty list', pure.pickNearest( [], 'x', 'ArrowLeft' ) === null );

// ── 4. Snapshot mapping contract markers (content-graph-admin.js) ─────────

const adminJs = fs.readFileSync( path.join( ROOT, 'assets/js/content-graph-admin.js' ), 'utf8' );
const snapshotStart = adminJs.indexOf( 'function build3DSnapshot()' );
const snapshotEnd = adminJs.indexOf( 'function sync3D(', snapshotStart );
const snapshotSrc = snapshotStart !== -1 && snapshotEnd !== -1 ? adminJs.slice( snapshotStart, snapshotEnd ) : '';

check( 'admin exposes build3DSnapshot() + sync3D()', snapshotSrc.length > 0 );
check( 'sync3D() is a leading + trailing throttle (matches the profile explorer)', adminJs.includes( 'var sync3DLast = 0;' ) && adminJs.includes( 'since >= 120' ) );
check( 'snapshot enforces the 3D node cap min(max_nodes, 800)', snapshotSrc.includes( 'Math.min( config.max_nodes || 300, 800 )' ) );
check( 'snapshot skips cg-hidden elements', snapshotSrc.includes( "'cg-hidden'" ) );
check( 'snapshot carries colour-by basis, node colour, size and selection state', [ 'd.color', 'd.size', 'selected:', 'highlight:', 'dim:', 'label3d:', 'layout:', 'zBasis:' ].every( ( s ) => snapshotSrc.includes( s ) ) );
check( 'snapshot reports truncation (shown vs total)', snapshotSrc.includes( 'truncated:' ) && snapshotSrc.includes( 'total:' ) );
check( 'admin routes Fit / zoom / keys through the 3D handle', [ 'scene3d.fit(', 'scene3d.zoomBy(', 'scene3d.recentreOn(', 'scene3d.nearest(', 'scene3d.setPreset(', 'scene3d.pause()', 'scene3d.resume()', 'scene3d.dispose()' ].every( ( s ) => adminJs.includes( s ) ) );
check( 'admin probes WebGL 2 before requesting the bundle', adminJs.includes( 'api.isSupported()' ) && adminJs.indexOf( 'api.isSupported()' ) < adminJs.indexOf( 'api.load(' ) );
check( 'admin uses a second-click / C-key centre action shared by 2D and 3D', adminJs.includes( "case 'c':" ) && adminJs.includes( 'function centreOnNode(' ) && adminJs.includes( 'function animateCentre(' ) );
check( 'node list wires selection, sorting and keyboard rows', [ 'renderNodeList', 'syncSortHeaders', "case 'ArrowDown'", 'aria-current', 'node_list_count' ].every( ( s ) => adminJs.includes( s ) ) );

// ── 5. Settings page markers ───────────────────────────────────────────────

const settingsPhp = fs.readFileSync( path.join( ROOT, 'src/Admin/SettingsPage.php' ), 'utf8' );
check( 'settings page renders the 3D toggle behind enable_3d', settingsPhp.includes( 'id="nvoos-content-graph-3d-btn"' ) && settingsPhp.includes( '$enable_3d' ) );
check( 'settings page renders the node list panel + List button', settingsPhp.includes( 'id="nvoos-content-graph-nodelist-panel"' ) && settingsPhp.includes( 'id="nvoos-content-graph-nodelist-btn"' ) && settingsPhp.includes( 'aria-expanded="false"' ) );
check( 'settings page renders the aria-live status region', settingsPhp.includes( 'id="nvoos-content-graph-status"' ) && settingsPhp.includes( 'aria-live="polite"' ) );
check( 'dim3d config carries the url + i18n only when enabled', settingsPhp.includes( "'dim3d'      => $dim3d" ) && settingsPhp.includes( "'url'" ) && settingsPhp.includes( "'no_webgl'" ) );
check( 'settings page enqueues the 3D controller before the admin script', settingsPhp.includes( "'nvoos-content-graph-3d'" ) && settingsPhp.includes( "'nvoos-content-graph-theme', 'nvoos-content-graph-3d'" ) );
check( '3D bundle URL is versioned with Schema::assetVersion', settingsPhp.includes( "assetVersion( 'assets/vendor/3d-force-graph/3d-force-graph.min.js' )" ) );

const tokensPhp = fs.readFileSync( path.join( ROOT, 'src/Visual/Tokens.php' ), 'utf8' );
check( 'visual_defaults() defaults visual_3d_enabled to 1', /'visual_3d_enabled'\s*=>\s*1/.test( tokensPhp ) );
check( 'visual_config() exposes enable_3d through the enable_3d filter', tokensPhp.includes( "'enable_3d'" ) && tokensPhp.includes( 'FILTER_ENABLE_3D' ) );
check( 'view presets carry layout3d', tokensPhp.includes( "'layout3d'       => '3d-layers'" ) && tokensPhp.includes( "'layout3d'       => '3d-force'" ) );

// ── 6. Vendor bundle + licences + host audit ──────────────────────────────

const vendorDir = path.join( ROOT, 'assets/vendor/3d-force-graph' );
const bundlePath = path.join( vendorDir, '3d-force-graph.min.js' );
check( 'vendor bundle exists', fs.existsSync( bundlePath ) );
const bundle = fs.existsSync( bundlePath ) ? fs.readFileSync( bundlePath, 'utf8' ) : '';
check( 'vendor bundle is an IIFE exposing NvoosGraph3D', /^\/\*![\s\S]*?\*\/\s*var NvoosGraph3D\s*=\s*\(function/.test( bundle ) || /var NvoosGraph3D\s*=\s*\(function/.test( bundle ) );
check( 'vendor bundle stays within the ~245 kB gzip budget (< 320 kB)', zlib.gzipSync( Buffer.from( bundle ), { level: 9 } ).length < 320 * 1024 );
check( 'vendor bundle has the build banner', bundle.includes( 'built from 3d-force-graph' ) && bundle.includes( 'LICENSE-<package>.txt' ) );

const urlMatches = bundle.match( /https?:\/\/[^\s"'`)\\]+/g ) || [];
const allowedHosts = [
	'www.w3.org',
	'mdn.io',
	'github.com'
];
const unexpected = urlMatches.filter( ( u ) => ! allowedHosts.some( ( host ) => u.indexOf( '://' + host ) !== -1 ) );
check( 'bundle has no remote runtime hosts beyond spec/docs/source strings', unexpected.length === 0 );
check( 'bundle has no XML namespace / docs URL used as a fetch target', ! /fetch\(\s*['"]https?:/.test( bundle ) && ! /XMLHttpRequest[\s\S]{0,80}https?:\/\//.test( bundle ) );

const expectedLicences = [ '3d-force-graph', 'three', 'three-forcegraph', 'three-render-objects', 'kapsule', 'accessor-fn', 'd3-force-3d', 'd3-array', 'd3-color', 'd3-dispatch', 'd3-format', 'd3-interpolate', 'd3-quadtree', 'd3-scale', 'd3-scale-chromatic', 'd3-selection', 'd3-time', 'd3-time-format', 'd3-timer', 'internmap', 'd3-binarytree', 'd3-octree', 'data-bind-mapper', 'index-array-by', 'float-tooltip', 'ngraph.events', 'ngraph.graph', 'ngraph.random', 'ngraph.forcelayout', 'ngraph.merge', 'babel-runtime', 'tweenjs-tween.js', 'dompurify', 'polished', 'preact', 'lodash-es', 'tinycolor2' ];
const missingLicences = expectedLicences.filter( ( pkg ) => ! fs.existsSync( path.join( vendorDir, 'LICENSE-' + pkg + '.txt' ) ) );
check( 'licence files exist for every bundled package', missingLicences.length === 0 );

const readme = fs.readFileSync( path.join( ROOT, 'readme.txt' ), 'utf8' );
check( 'readme Stable tag is 1.3.1', /Stable tag: 1\.3\.1/.test( readme ) );
const thirdParty = ( readme.match( /== Third-Party Libraries ==([\s\S]*?)\n== / ) || [ '', '' ] )[ 1 ];
check( 'readme lists 3d-force-graph + three with licences', thirdParty.includes( '3d-force-graph' ) && thirdParty.includes( 'three.js' ) && /\(MIT\)/.test( thirdParty ) );
check( 'readme Third-Party Libraries stays within the 2,500-char cap', thirdParty.trim().length <= 2500 );
check( 'readme Description stays within 2,500 chars', ( () => {
	const m = readme.match( /== Description ==\n\n([\s\S]*?)\n== Installation ==/ );
	return !! m && m[ 1 ].trim().length <= 2500;
} )() );
check( 'readme Upgrade Notice is <= 300 chars', ( () => {
	const m = readme.match( /== Upgrade Notice ==\n\n= 1\.3\.1 =\n([\s\S]*?)\n\n== Changelog ==/ );
	return !! m && m[ 1 ].trim().length <= 300;
} )() );

const mainPhp = fs.readFileSync( path.join( ROOT, 'nvoos-content-graph.php' ), 'utf8' );
check( 'plugin header + constant are version 1.3.1', /Version:\s+1\.3\.1/.test( mainPhp ) && mainPhp.includes( "NVOOS_CONTENT_GRAPH_VERSION', '1.3.1'" ) );

console.log( `\n${ pass } passed, ${ fail } failed` );
process.exit( fail ? 1 : 0 );
