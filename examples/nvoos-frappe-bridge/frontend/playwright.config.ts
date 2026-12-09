// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Playwright configuration for the bridge UI.
 *
 * Three projects:
 *   harness    the fast, deterministic static harness on :4320 (CI default)
 *   bench-auth signs in to a real Frappe site and stores the session
 *   bench      the same smoke flow plus the bench-only security/axe specs
 *
 * `npm run test:e2e` runs the harness project only, so CI needs no bench.
 * `npm run test:e2e:bench` runs the bench project; point it elsewhere with
 * `PLAYWRIGHT_BENCH_URL` and sign in as another identity with
 * `PLAYWRIGHT_BENCH_USER` / `PLAYWRIGHT_BENCH_PASS`.
 */

import { defineConfig } from '@playwright/test';

const BENCH_URL = process.env.PLAYWRIGHT_BENCH_URL || 'http://localhost:8090';

export default defineConfig({
	testDir: './e2e',
	timeout: 30_000,
	// Both the harness switchboard and the bench session are shared state, so
	// specs must not run in parallel against the same target.
	workers: 1,
	use: {
		headless: true,
	},
	webServer: {
		command: 'node ../scripts/serve-harness.mjs',
		url: 'http://127.0.0.1:4320/health',
		reuseExistingServer: true,
		timeout: 30_000,
	},
	projects: [
		{
			name: 'harness',
			testIgnore: /(auth\.setup|bench\.spec)\.ts/,
			use: {
				baseURL: 'http://127.0.0.1:4320',
			},
		},
		{
			name: 'bench-auth',
			testMatch: /auth\.setup\.ts/,
			use: {
				baseURL: BENCH_URL,
			},
		},
		{
			name: 'bench',
			testMatch: /(smoke|bench)\.spec\.ts/,
			dependencies: ['bench-auth'],
			use: {
				baseURL: BENCH_URL,
				storageState: '.auth/administrator.json',
			},
		},
	],
});
