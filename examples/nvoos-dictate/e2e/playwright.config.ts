// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Playwright config for the mocked-IPC webview end-to-end specs.
 *
 * Pins the Vite dev server on IPv4 because `localhost` binds to ::1 on this
 * platform and Chromium does not always reach it.
 */
import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  testMatch: '**/*.spec.ts',
  timeout: 30_000,
  use: {
    // The webview UI is driven through the Vite dev server; Tauri IPC calls
    // are mocked via the spec below (no Rust backend needed for UI logic).
    // Pin IPv4: Vite's `localhost` binds to ::1 on this platform, which
    // Chromium does not always reach.
    baseURL: 'http://127.0.0.1:1420',
  },
  // Start the dev server automatically. `reuseExistingServer` keeps a
  // manually-started server usable during development.
  webServer: {
    command: 'npx vite --host 127.0.0.1 --port 1420 --strictPort',
    cwd: '..',
    url: 'http://127.0.0.1:1420',
    reuseExistingServer: true,
    timeout: 120_000,
  },
  reporter: [['list']],
});