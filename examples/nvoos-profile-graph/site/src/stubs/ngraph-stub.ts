// SPDX-License-Identifier: MIT
/**
 * @fileoverview Build-time stub for `ngraph.graph` / `ngraph.forcelayout`
 * (Vite alias, vite.config.ts).
 *
 * three-forcegraph ships two physics engines and imports ngraph eagerly, but
 * only the d3 engine is ever selected (`forceEngine` defaults to 'd3' and the
 * explorer never switches). Aliasing both modules to this stub drops the
 * unused ngraph layout from the lazy 3D chunk; calling it still throws.
 */

export default function unavailable(): never {
	throw new Error('ngraph physics is not bundled in the living-graph explorer — d3-force only');
}
