import { defineConfig } from 'astro/config';

// Single-route, static output (Velocity static tier: dist/ at repo root).
export default defineConfig({
	output: 'static',
	build: { outDir: 'dist' },
});
