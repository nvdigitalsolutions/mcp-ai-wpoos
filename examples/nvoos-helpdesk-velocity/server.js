#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Cloudways Velocity default entry point.
 *
 * Velocity executes `server.js` at the app root when no entry file is
 * configured. All logic lives in scripts/serve.mjs; this shim makes the app
 * deploy correctly with zero Velocity configuration.
 */
import('./scripts/serve.mjs').catch((error) => {
  console.error(
    JSON.stringify({
      level: 'error',
      event: 'server.boot_failed',
      message: error instanceof Error ? error.message : String(error),
      stack: error instanceof Error ? error.stack : undefined,
    }),
  );
  process.exit(1);
});
