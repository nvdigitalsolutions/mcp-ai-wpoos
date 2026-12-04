// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Playwright configuration for the bridge smoke test.
 *
 * Boots the static harness on a fixed port and runs the single Chromium spec.
 */

import { defineConfig } from '@playwright/test';

export default defineConfig({
	testDir: './e2e',
	timeout: 30_000,
	use: {
		baseURL: 'http://127.0.0.1:4320',
		headless: true,
	},
	webServer: {
		command: 'node ../scripts/serve-harness.mjs',
		url: 'http://127.0.0.1:4320/health',
		reuseExistingServer: true,
		timeout: 30_000,
	},
});
