// SPDX-License-Identifier: MIT
/**
 * @fileoverview Smoke test for the @nvdigitalsolutions/nvoos-graph-theme package.
 * Imports the built dist module and asserts the theme/contrast/icon exports behave.
 */
// Smoke test for @nvdigitalsolutions/nvoos-graph-theme — no DOM, no deps.
import assert from 'node:assert/strict';
import {
	configure,
	tokens,
	ensureContrast,
	contrastRatio,
	buildStylesheet,
	layoutPresets,
	nodeColor,
	reducedMotion,
	motionAllowed,
} from '../dist/nvoos-graph-theme.js';

const visual = {
	theme: 'dark',
	color_by: 'type',
	show_icons: true,
	min_label_zoom: 0.35,
	label_font_size: 10,
	size_min: 12,
	size_max: 60,
	anim_enabled: true,
	type_palette: { post: '#3498db' },
	community_palette: ['#4e79a7'],
	degree_ramp: ['#440154', '#fde725'],
	themes: {
		dark: { canvas: '#0f0f1a', surface: '#1a1a2e', node_label: '#e0e0ff', edge: '#5b6478', border: '#2a2a4a', selection: '#ffffff', accent: '#7c9ff2', muted: '#8b8fa3', edge_label: '#b8bcd4' },
		light: { canvas: '#f7f8fa', surface: '#ffffff', node_label: '#1e293b', edge: '#9aa1b2', border: '#d7dbe4', selection: '#2271b1', accent: '#2271b1', muted: '#6b7280', edge_label: '#4b5563' },
	},
	edge_families: {},
	shape_map: {},
};

// Injectable host: no window/document.
configure({ matchMedia: () => ({ matches: false }), icons: { catalog: {} }, body: { className: '' } });

const t = tokens(visual);
assert.equal(t.canvas, '#0f0f1a');

// Contrast math is stand-alone.
assert.ok(contrastRatio('#ffffff', '#000000') > 20);
assert.ok(ensureContrast('#111111', '#0f0f1a').length === 7);

// Stylesheet is an array and includes the new lens classes.
const sheet = buildStylesheet(visual, { cy: null });
assert.ok(Array.isArray(sheet));
const selectors = sheet.map((s) => s.selector).join(' ');
assert.ok(selectors.includes('.cg-dim'));
assert.ok(selectors.includes('node.cg-focus'));

// Layout presets resolve.
const presets = layoutPresets(visual);
assert.ok(presets['fcose-balanced']);
assert.ok(presets['concentric']);

// Node color resolves.
assert.equal(typeof nodeColor(visual, { type: 'post', degree: 3 }, 10), 'string');

// Motion helpers work with the injected host.
assert.equal(reducedMotion(), false);
assert.equal(motionAllowed(visual), true);

console.log('✅ nvoos-graph-theme smoke test passed');
