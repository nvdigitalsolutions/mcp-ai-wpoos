#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Velocity entry: boot the helpdesk.
 *
 * Velocity injects PORT and runs Node apps behind NGINX + PM2. Keep PM2 at a
 * single instance: the JSON store is single-process by design.
 */

import { createServer } from 'node:http';
import { loadConfig } from '../src/server/config.mjs';
import { createStore } from '../src/server/store.mjs';
import { seedDemo } from '../src/server/seed.mjs';
import { createApp } from '../src/server/app.mjs';
import { startWebhookWorker } from '../src/server/webhooks.mjs';

const config = loadConfig();

const store = await createStore({ config, seed: seedDemo });
const app = createApp({ config, store });
const server = createServer(app);
const webhooks = startWebhookWorker({ config, store });

const shutdown = async (signal) => {
  console.log(JSON.stringify({ level: 'info', event: 'server.shutdown', signal }));
  webhooks.stop();
  server.close(async () => {
    try {
      await store.close();
    } finally {
      process.exit(0);
    }
  });
  setTimeout(() => process.exit(1), 10_000).unref();
};

process.on('SIGTERM', () => void shutdown('SIGTERM'));
process.on('SIGINT', () => void shutdown('SIGINT'));
process.on('unhandledRejection', (error) => {
  console.error(
    JSON.stringify({
      level: 'error',
      event: 'process.unhandled_rejection',
      message: error instanceof Error ? error.message : String(error),
    }),
  );
});

server.on('error', (error) => {
  console.error(
    JSON.stringify({
      level: 'error',
      event: 'server.error',
      message: error instanceof Error ? error.message : String(error),
    }),
  );
  process.exit(1);
});

server.listen(config.port, config.host, () => {
  const address = server.address();
  const port = typeof address === 'object' && address ? address.port : config.port;
  console.log(
    JSON.stringify({
      level: 'info',
      event: 'server.started',
      url: `http://localhost:${port}`,
      mode: config.mode,
      demo: config.demo,
      dataDir: config.dataDir,
      clientDir: config.clientDir,
      aiEnabled: config.ai.enabled,
      webhooks: Boolean(config.webhook.url && config.webhook.secret),
    }),
  );
  if (config.demo) {
    const accounts = Object.values(config.demoAccounts);
    console.log(
      JSON.stringify({
        level: 'info',
        event: 'demo.accounts',
        accounts: accounts.map((account) => account.email),
        note: 'Demo passwords are documented in README.md. Disable with NVOOS_HELPDESK_DEMO=0.',
      }),
    );
  }
});
