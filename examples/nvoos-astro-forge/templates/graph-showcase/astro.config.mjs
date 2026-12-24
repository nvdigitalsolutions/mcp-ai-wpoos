// SPDX-License-Identifier: MIT
/**
 * @fileoverview Astro config for the NV oOS Graph Showcase — single-route static output (Velocity static tier).
 */
import { defineConfig } from 'astro/config';

// Single-route, static output (Velocity static tier: dist/ at repo root).
export default defineConfig({
	output: 'static',
	build: { outDir: 'dist' },
});
