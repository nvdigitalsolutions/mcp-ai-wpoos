// SPDX-License-Identifier: GPL-3.0-or-later
'use strict';

const esbuild = require( 'esbuild' );
const path    = require( 'path' );
const fs      = require( 'fs' );

const args    = process.argv.slice( 2 );
const isProd  = args.includes( '--prod' );
const isWatch = args.includes( '--watch' );

const outDir = path.resolve( __dirname, 'assets', 'dist' );
fs.mkdirSync( outDir, { recursive: true } );

/**
 * esbuild plugin — maps `@wordpress/i18n` imports to `window.wp.i18n`.
 *
 * WordPress loads wp.i18n via the wp-i18n script dependency, so the bundle
 * must not bundle the library — it reads window.wp.i18n at runtime.
 */
const wpI18nPlugin = {
	name: "wp-i18n-external",
	setup( build ) {
		build.onResolve( { filter: /^@wordpress\/i18n$/ }, ( args ) => ( {
			path: args.path,
			namespace: "wp-i18n-ns",
		} ) );
		build.onLoad( { filter: /.*/, namespace: "wp-i18n-ns" }, () => ( {
			contents: `module.exports = window.wp.i18n;`,
			loader: "js",
		} ) );
	},
};

/**
 * Map React packages to the instances WordPress already loads.
 *
 * WordPress 7.x ships React 18.3.1 and exposes `window.React`, `window.ReactDOM`
 * and `window.ReactJSXRuntime`; `wp.element.createRoot` is the supported root
 * API. Externalising avoids shipping a second React copy (Plugin Check:
 * inlined_react_dom) and keeps the app on the same React instance as wp-admin.
 */
const wpReactExternals = {
	'react': 'window.React',
	'react/jsx-runtime': 'window.ReactJSXRuntime',
	'react/jsx-dev-runtime': 'window.ReactJSXRuntime',
	'react-dom': 'window.ReactDOM',
	'react-dom/client': 'window.wp.element',
};

const wpReactPlugin = {
	name: 'wp-react-externals',
	setup( build ) {
		build.onResolve( { filter: /^react$|^react\/jsx-(dev-)?runtime$|^react-dom(\/client)?$/ }, ( args ) => ( {
			path: args.path,
			namespace: 'wp-react-ns',
		} ) );
		build.onLoad( { filter: /.*/, namespace: 'wp-react-ns' }, ( args ) => ( {
			contents: `module.exports = ${ wpReactExternals[ args.path ] };`,
			loader: 'js',
		} ) );
	},
};

/** @type {import('esbuild').BuildOptions} */
const buildOptions = {
	entryPoints: [ path.resolve( __dirname, 'src', 'index.tsx' ) ],
	bundle:      true,
	outfile:     path.join( outDir, 'media-studio.js' ),
	format:      'iife',
	// No `globalName`: the entry assigns `window.NVoosMediaStudio` explicitly
	// so host apps (the Pro SPA media island) can call mountMediaStudio().
	// No : the entry assigns  explicitly// so host apps (the Pro SPA media island) can call mountMediaStudio().
	platform:    'browser',
	target:      [ 'es2017', 'chrome80', 'firefox78', 'safari15' ],
	jsx:         'automatic',
	loader:      { '.css': 'css', '.ts': 'ts', '.tsx': 'tsx' },
	define:      { 'process.env.NODE_ENV': isProd ? '"production"' : '"development"' },
	minify:      isProd,
	sourcemap:   ! isProd,
	treeShaking: true,
	banner:     {
		js:  '/*! NV oOS Media Studio | GPL-3.0-or-later | source: https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/alpha-working/addons/media-studio | build: npm run build */',
		css: '/*! NV oOS Media Studio | GPL-3.0-or-later | source: https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/alpha-working/addons/media-studio */',
	},
	plugins:     [
		wpReactPlugin,
		wpI18nPlugin,
		{
		name: 'css-extract',
		setup( build ) {
			build.onEnd( () => {
				const def = path.join( outDir, 'media-studio.css' );
				const alt = path.join( outDir, 'index.css' );
				if ( ! fs.existsSync( def ) && fs.existsSync( alt ) ) {
					fs.renameSync( alt, def );
				}
			} );
		},
	} ],
	logLevel: 'info',
};

if ( isWatch ) {
	esbuild.context( buildOptions ).then( ( ctx ) => ctx.watch() );
} else {
	esbuild.build( buildOptions ).catch( () => process.exit( 1 ) );
}
