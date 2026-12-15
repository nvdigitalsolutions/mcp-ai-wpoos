// SPDX-License-Identifier: MIT
/**
 * @fileoverview Long-running mock host for ACP TCK runs.
 *
 * Prints one JSON line `{ "url": "...", "token": "..." }` and stays alive until
 * terminated. Point the adapter at it with `NVOOS_SITE_URL`, `NVOOS_TOKEN` and
 * `NVOOS_BACKEND=wp` (or pass `NVOOS_TCK_BACKEND=laravel`).
 *
 * Example:
 *   node test/tck-host.mjs > /tmp/tck-host.json &
 *   acp-tck --cancel-prompt hang -- node bin/nvoos-acp.js
 */

import { startMockHost } from './mock-host.mjs';

const backend = process.env.NVOOS_TCK_BACKEND === 'laravel' ? 'laravel' : 'wp';
const host = await startMockHost({ backend });

process.stdout.write(`${JSON.stringify({ url: host.url, token: host.state.token })}\n`);

const shutdown = () => {
	host
		.close()
		.catch(() => undefined)
		.finally(() => process.exit(0));
};

process.on('SIGTERM', shutdown);
process.on('SIGINT', shutdown);
setInterval(() => undefined, 1 << 30);
