// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Builds the lazy-loaded 3D lens bundle:
 *   assets/vendor/3d-force-graph/3d-force-graph.min.js
 *
 * The bundle is a single IIFE exposing `window.NvoosGraph3D = { ForceGraph3D, THREE }`,
 * combining 3d-force-graph (MIT), three (MIT) and their dependencies. It is only
 * fetched when the visitor presses the 3D toggle in the admin explorer — the
 * default 2D page never loads it.
 *
 * Two upstream imports are aliased to tiny throwing stubs (the same trick as the
 * profile explorer's Vite config), which trims ~740 kB of unused code:
 *   - `three/webgpu` — statically imported by 3d-force-graph but never used on the
 *     default WebGL path; three's WebGPU build is ~640 kB.
 *   - `ngraph.graph` / `ngraph.forcelayout` — the alternate physics engine; only
 *     d3-force-3d is ever selected (`forceEngine: 'd3'`), and the controller never
 *     switches engines.
 *
 * Reproduce:
 *   npm install            # devDependencies only — never shipped (see .distignore)
 *   npm run build:3d       # this script
 *
 * `assets/vendor/3d-force-graph/` ships as-is; `scripts/` and `package.json` are
 * excluded from the WordPress.org ZIP (see .distignore and the release workflow).
 * Copyright notices for every bundled library are copied beside the bundle as
 * LICENSE-<package>.txt.
 *
 * @package NvoosContentGraph
 */

import { copyFileSync, existsSync, mkdirSync, readdirSync, readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { build } from 'vite';

const ROOT = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const OUT_DIR = path.join( ROOT, 'assets', 'vendor', '3d-force-graph' );
const OUT_FILE = '3d-force-graph.min.js';
const ENTRY_FILE = path.join( ROOT, 'scripts', '3d-vendor-entry.mjs' );
const STUB_WEBGPU = '\0nvoos-three-webgpu-stub';
const STUB_NGRAPH = '\0nvoos-ngraph-stub';

const STUB_LIBRARIES = [
	'3d-force-graph',
	'three',
	'three-forcegraph',
	'three-render-objects',
	'kapsule',
	'accessor-fn',
	'd3-force-3d',
];

/**
 * Every production dependency of 3d-force-graph that can contribute code to
 * the bundle (the full dependency closure — licences accompany all of them).
 */
function dependencyClosure( rootName ) {
	const seen = [];
	const visit = ( name ) => {
		if ( seen.includes( name ) ) {
			return;
		}
		const pkgPath = path.join( ROOT, 'node_modules', name, 'package.json' );
		if ( ! existsSync( pkgPath ) ) {
			return;
		}
		seen.push( name );
		const pkg = JSON.parse( readFileSync( pkgPath, 'utf8' ) );
		for ( const dep of Object.keys( pkg.dependencies || {} ) ) {
			visit( dep );
		}
	};
	visit( rootName );
	return seen.sort();
}

const BANNER = `/*! ${OUT_FILE} — built from 3d-force-graph (MIT) + three (MIT) and their dependencies.
 * Bundled for the NV oOS Content Graph 3D lens; loaded locally from assets/vendor/ only when 3D is opened.
 * Copyright notices for every bundled library ship beside this file as LICENSE-<package>.txt.
 * Source and build tooling: plugins/nvoos-content-graph/scripts/build-3d-vendor.mjs (GPL-3.0-or-later plugin; bundled libraries remain under their own licences). */`;

/** The two build-time stubs (see the file docblock). */
const stubModules = {
	name: 'nvoos-3d-vendor-stubs',
	enforce: 'pre',
	resolveId( id ) {
		if ( id === 'three/webgpu' ) {
			return STUB_WEBGPU;
		}
		if ( id === 'ngraph.graph' || id === 'ngraph.forcelayout' ) {
			return STUB_NGRAPH;
		}
		return null;
	},
	load( id ) {
		if ( id === STUB_WEBGPU ) {
			return 'export class WebGPURenderer { constructor() { throw new Error( "three/webgpu is not bundled in the content graph 3D lens — WebGL only" ); } }';
		}
		if ( id === STUB_NGRAPH ) {
			return 'export default function unavailable() { throw new Error( "ngraph physics is not bundled in the content graph 3D lens — d3-force only" ); }';
		}
		return null;
	},
};

async function run() {
	mkdirSync( OUT_DIR, { recursive: true } );

	await build( {
		configFile: false,
		root: ROOT,
		logLevel: 'warn',
		plugins: [ stubModules ],
		build: {
			target: 'es2020',
			minify: 'esbuild',
			sourcemap: false,
			cssCodeSplit: false,
			outDir: OUT_DIR,
			emptyOutDir: false,
			lib: {
				entry: ENTRY_FILE,
				name: 'NvoosGraph3D',
				formats: [ 'iife' ],
				fileName: () => OUT_FILE,
			},
			rollupOptions: {
				output: {
					inlineDynamicImports: true,
					banner: BANNER,
				},
			},
		},
	} );

	const bundlePath = path.join( OUT_DIR, OUT_FILE );
	const raw = readFileSync( bundlePath );
	const gzipped = gzipSync( raw, { level: 9 } );
	console.log( `built ${ path.relative( ROOT, bundlePath ) }: ${ raw.length.toLocaleString() } B raw / ${ gzipped.length.toLocaleString() } B gzip` );

	// Copy the upstream licence text for every bundled library beside the bundle.
	const bundled = dependencyClosure( '3d-force-graph' );
	const missing = [];
	for ( const pkg of bundled ) {
		const pkgDir = path.join( ROOT, 'node_modules', pkg );
		const files = readdirSync( pkgDir );
		const licenceFile = files.find( ( file ) => /^(licen[cs]e|copying)/i.test( file ) );
		if ( ! licenceFile ) {
			missing.push( pkg );
			continue;
		}
		const safeName = pkg.replace( /[^a-z0-9._-]+/gi, '-' ).replace( /^-+|-+$/g, '' );
		copyFileSync( path.join( pkgDir, licenceFile ), path.join( OUT_DIR, `LICENSE-${ safeName }.txt` ) );
	}
	if ( missing.length ) {
		throw new Error( `No licence file found for bundled libraries: ${ missing.join( ', ' ) }` );
	}
	console.log( `licences written: ${ bundled.length } packages (LICENSE-<package>.txt beside ${ OUT_FILE })` );
}

run().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
