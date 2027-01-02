// SPDX-License-Identifier: MIT
/**
 * @fileoverview Build-time stub for `three/webgpu` (Vite alias, vite.config.ts).
 *
 * 3d-force-graph's renderer statically imports WebGPURenderer from three/webgpu
 * even though its default `useWebGPU: false` path only ever constructs
 * WebGLRenderer. Aliasing the module to this stub keeps ~640 kB of three's
 * WebGPU build out of the lazy 3D chunk; constructing it still throws, so a
 * future switch to the WebGPU renderer fails loudly instead of silently.
 */

export class WebGPURenderer {
	constructor() {
		throw new Error('three/webgpu is not bundled in the living-graph explorer — WebGL only');
	}
}
