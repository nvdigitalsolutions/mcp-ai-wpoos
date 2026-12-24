// SPDX-License-Identifier: MIT
/**
 * @fileoverview Adapt the browser IIFE content-graph-theme.js into an ES module.
 * Rewrites the window.nvoosContentGraphTheme global into exported functions with
 * injectable host/document so the package runs in Node and browser tests.
 */
// Adapt content-graph-theme.js (a browser IIFE that attaches
// window.nvoosContentGraphTheme) into a dependency-free ES module.
//
// The engine touches three browser globals:
//   window.matchMedia, window.nvoosContentGraphIcons, document.body
// The adapter swaps those for injectable `_host` / `_doc` objects so the
// module runs in Node, a worker, or a test harness with no DOM.

const fs = require('fs');
const path = require('path');

const src = path.join(__dirname, 'content-graph-theme.js');
let code = fs.readFileSync(src, 'utf8');

// 1. Drop the IIFE open (and its 'use strict').
code = code.replace(/\(\s*function\s*\(\s*\)\s*\{\s*'use strict';/, '');

// 2. Capture + drop the `window.nvoosContentGraphTheme = { ... };` export block
//    and the closing IIFE `}() );`.
const exportMatch = code.match(/window\.nvoosContentGraphTheme\s*=\s*\{([\s\S]*?)\};?\s*\}\s*\(\s*\)\s*\)\s*;?\s*$/);
if (!exportMatch) {
	throw new Error('Could not find the window.nvoosContentGraphTheme export block.');
}
const members = exportMatch[1];
code = code.slice(0, exportMatch.index);

// 3. Swap browser globals for injectable host objects.
code = code.replace(/window\.matchMedia/g, '_host.matchMedia');
code = code.replace(/window\.nvoosContentGraphIcons/g, '_host.icons');
code = code.replace(/document\.body/g, '_doc.body');

// 4. Prepend the host shims + configure() + a small environment bootstrap.
const hostBlock = `let _host = {
	matchMedia: (typeof window !== 'undefined' && window.matchMedia) ? window.matchMedia.bind(window) : function () { return { matches: false }; },
	icons: (typeof window !== 'undefined' && window.nvoosContentGraphIcons) || { catalog: {} }
};
let _doc = {
	body: (typeof document !== 'undefined' && document.body) ? document.body : { className: '' }
};

/**
 * Configure the host environment (injectable for Node / workers / tests).
 *
 * @param {{ matchMedia?: Function, icons?: { catalog?: Record<string,string> }, body?: { className?: string } }} options
 */
export function configure(options) {
	options = options || {};
	if (typeof options.matchMedia === 'function') {
		_host.matchMedia = options.matchMedia;
	}
	if (options.icons) {
		_host.icons = options.icons;
	}
	if (options.body) {
		_doc.body = options.body;
	}
	return defaultExport;
}

`;

// 5. Build the export block from the members (`publicName: localIdent` entries).
//    Handle aliases where the public name differs from the local identifier
//    (e.g. `tokens: tokensFor`).
const pairs = members
	.split(',')
	.map((line) => line.trim())
	.filter(Boolean)
	.map((line) => {
		const parts = line.split(':').map((s) => s.trim());
		return { publicName: parts[0], local: parts[1] || parts[0] };
	});

const exportNamed = pairs
	.map(({ publicName, local }) => (publicName === local ? `\t${publicName}` : `\t${local} as ${publicName}`))
	.join(',\n');

const defaultObj = pairs.map(({ publicName, local }) => `\t${publicName}: ${local}`).join(',\n');

const exportBlock = `\n\nconst defaultExport = {\n${defaultObj}\n};\n\nexport {\n${exportNamed}\n};\n\nexport default defaultExport;\n`;

// Move defaultExport definition before configure() references it — hoist it to
// a function-scoped binding resolved at call time (defaultExport is const, so
// configure() only touches it when invoked, after module init).
const out = hostBlock + code.trim() + exportBlock;

const distDir = path.join(__dirname, 'dist');
fs.mkdirSync(distDir, { recursive: true });
fs.writeFileSync(path.join(distDir, 'nvoos-graph-theme.js'), out);

// 6. Type definitions.
const dts = `/**
 * @package @nvdigitalsolutions/nvoos-graph-theme
 * Rendering-decision engine for the NV oOS Content Graph (theme tokens,
 * color/icon resolution, Cytoscape stylesheet, layout presets).
 */

export interface GraphThemeHost {
	matchMedia?: (query: string) => { matches: boolean };
	icons?: { catalog?: Record<string, string> };
	body?: { className?: string };
}

export interface VisualConfig {
	theme?: string;
	color_by?: string;
	show_icons?: boolean;
	icon_mode?: string;
	node_shapes?: boolean;
	show_legend?: boolean;
	min_label_zoom?: number;
	edge_style?: string;
	edge_labels?: string;
	size_min?: number;
	size_max?: number;
	label_font_size?: number;
	anim_enabled?: boolean;
	hover_focus?: boolean;
	edge_flow?: boolean;
	type_colors?: Record<string, string>;
	type_icons?: Record<string, string>;
	type_palette?: Record<string, string>;
	community_palette?: string[];
	degree_ramp?: string[];
	themes?: Record<string, Record<string, string>>;
	[key: string]: unknown;
}

export function configure(options: GraphThemeHost): typeof defaultExport;
export function resolveTheme(visual: VisualConfig): string;
export function tokens(visual: VisualConfig): Record<string, string>;
export function luminance(hex: string): number;
export function contrastRatio(a: string, b: string): number;
export function ensureContrast(hex: string, canvas: string, min?: number): string;
export function colorForType(type: string, visual: VisualConfig): string;
export function communityColor(id: string, visual: VisualConfig): string;
export function degreeColor(degree: number, maxDegree: number, visual: VisualConfig): string;
export function nodeColor(visual: VisualConfig, data: { type?: string; degree?: number; community_id?: string }, maxDegree: number): string;
export function iconForType(type: string, visual: VisualConfig): string;
export function monogramFor(type: string): string;
export function iconDataUri(visual: VisualConfig, type: string, color: string | null, tokens: Record<string, string>): string;
export function edgeFamilyColor(relation: string, tokens: Record<string, string>, visual: VisualConfig): string;
export function buildStylesheet(visual: VisualConfig, ctx?: { cy?: unknown }): unknown[];
export function applyChrome(container: HTMLElement | null, visual: VisualConfig): void;
export function layoutPresets(visual: VisualConfig): Record<string, { label: string; options: Record<string, unknown> }>;
export function reducedMotion(): boolean;
export function motionAllowed(visual: VisualConfig): boolean;
export function nodeSize(degree: number, maxDegree: number, visual: VisualConfig): number;

declare const defaultExport: Record<string, unknown>;
export default defaultExport;
`;
fs.writeFileSync(path.join(distDir, 'nvoos-graph-theme.d.ts'), dts);

console.log('✅ nvoos-graph-theme: dist/nvoos-graph-theme.js + .d.ts written');
