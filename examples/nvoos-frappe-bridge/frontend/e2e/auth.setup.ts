// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview One-time bench sign-in for the `bench` Playwright project.
 *
 * Logs in through `/api/method/login` and stores the session cookie as
 * `storageState`, so the specs never replay a login form. Runs only for the
 * `bench` project (it is a dependency of that project, not of `harness`).
 *
 * Credentials come from `PLAYWRIGHT_BENCH_USER` / `PLAYWRIGHT_BENCH_PASS`; the
 * defaults are the V0 harness identity documented in the app README. This file
 * must never be pointed at a production site.
 */

import fs from 'node:fs/promises';

import { expect, test as setup } from '@playwright/test';

const STATE_FILE = '.auth/administrator.json';

setup('authenticate on the bench', async ({ request }) => {
	const usr = process.env.PLAYWRIGHT_BENCH_USER || 'Administrator';
	const pwd = process.env.PLAYWRIGHT_BENCH_PASS || 'admin';

	const response = await request.post('/api/method/login', { form: { usr, pwd } });
	expect(response.ok(), `bench login for ${usr} returned ${response.status()}`).toBeTruthy();

	// Warm the session's CSRF token. Frappe mints one lazily and persists it;
	// two pages booting at once on a cold session would otherwise race and one
	// would keep a token the server has already replaced.
	const boot = await request.get('/api/method/nvoos_bridge.api.boot');
	expect(boot.ok(), `bench boot returned ${boot.status()}`).toBeTruthy();

	await fs.mkdir('.auth', { recursive: true });
	await request.storageState({ path: STATE_FILE });
});
