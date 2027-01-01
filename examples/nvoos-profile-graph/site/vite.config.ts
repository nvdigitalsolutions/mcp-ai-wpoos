// SPDX-License-Identifier: MIT
/**
 * @fileoverview Vite config for the living-graph explorer.
 *
 * Affects: the build base path (a GitHub Pages project site lives under
 * `/<repo>/`, supplied via BASE_PATH by the workflow), the static output and
 * the production-only Content-Security-Policy meta tag. Does not read or write
 * the graph data — the builder owns `public/data/`.
 */

import { defineConfig, type Plugin } from 'vite';

const base = process.env.BASE_PATH || '/nvdigitalsolutions/';

/**
 * `connect-src 'self'` is the invariant that keeps the deployed page free of
 * runtime GitHub API calls and third-party scripts. Injected at build time only:
 * `vite dev` needs a websocket for HMR, which `connect-src 'self'` would block.
 */
function contentSecurityPolicy(): Plugin {
	const csp = [
		"default-src 'self'",
		"img-src 'self' data:",
		"style-src 'self' 'unsafe-inline'", // Cytoscape writes element style attributes
		"script-src 'self'",
		"connect-src 'self'",
		"font-src 'self'",
		"object-src 'none'",
		"base-uri 'self'",
		"form-action 'none'",
	].join('; ');
	return {
		name: 'nvoos-graph-csp',
		apply: 'build',
		transformIndexHtml(html) {
			return html.replace(
				'<meta charset="utf-8" />',
				`<meta charset="utf-8" />\n\t\t<meta http-equiv="Content-Security-Policy" content="${csp}" />`
			);
		},
	};
}

export default defineConfig({
	base: base.endsWith('/') ? base : `${base}/`,
	plugins: [contentSecurityPolicy()],
	build: {
		outDir: 'dist',
		emptyOutDir: true,
		sourcemap: false,
		target: 'es2022',
	},
	server: {
		port: 5173,
	},
});
