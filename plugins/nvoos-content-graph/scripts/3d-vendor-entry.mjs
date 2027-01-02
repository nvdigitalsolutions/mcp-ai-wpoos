// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Entry for scripts/build-3d-vendor.mjs — the two names the 3D lens controller
 * (assets/js/content-graph-3d.js) needs on the page.
 *
 * Built into assets/vendor/3d-force-graph/3d-force-graph.min.js as the global
 * `window.NvoosGraph3D = { ForceGraph3D, THREE }`.
 *
 * `THREE` is an explicit subset of three.js: exporting the whole namespace
 * object would defeat Rollup's tree-shaking and bundle every three.js class
 * (~190 kB larger). Add a member here when content-graph-3d.js needs one.
 */

import ForceGraph3D from '3d-force-graph';
import * as three from 'three';

const THREE = {
	CanvasTexture: three.CanvasTexture,
	DirectionalLight: three.DirectionalLight,
	Fog: three.Fog,
	HemisphereLight: three.HemisphereLight,
	LinearFilter: three.LinearFilter,
	Sprite: three.Sprite,
	SpriteMaterial: three.SpriteMaterial,
	SRGBColorSpace: three.SRGBColorSpace,
	Vector3: three.Vector3,
};

export { ForceGraph3D, THREE };
