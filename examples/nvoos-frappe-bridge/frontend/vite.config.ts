// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Vite, Vitest and Tailwind configuration for the bridge UI.
 *
 * The build writes into the Frappe app's `public/nvoos_bridge` directory and
 * emits a manifest that `www/nvoos.py` reads at request time.
 */

/// <reference types="vitest" />
import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
	plugins: [react(), tailwindcss()],
	base: '/assets/nvoos_bridge/nvoos_bridge/',
	resolve: {
		dedupe: ['react', 'react-dom'],
	},
	build: {
		outDir: '../nvoos_bridge/public/nvoos_bridge',
		emptyOutDir: true,
		manifest: true,
	},
	test: {
		environment: 'jsdom',
		setupFiles: './src/test/setup.ts',
		globals: true,
		include: ['src/**/*.{test,spec}.{ts,tsx}'],
		exclude: ['e2e/**', 'node_modules/**'],
	},
});
