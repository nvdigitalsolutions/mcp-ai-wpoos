#!/usr/bin/env node
// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Staleness gate for the committed console bundle.
 *
 * Velocity serves the committed `dist/`. A source change merged without a
 * rebuild therefore ships the previous bundle (the documented two-bundle
 * rule). This check fails when any source file is newer than `dist/index.html`,
 * which is exactly the state a source-only PR leaves behind.
 *
 * It also watches spa-v2, because the console compiles those sources in via
 * the `@nvoos/pro-spa-v2` alias.
 *
 * Run: npm run check:dist   (CI + pre-commit; not part of build)
 */

import { readdirSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const distEntry = join(root, 'dist', 'index.html');

const SOURCE_DIRS = [
  join(root, 'src'),
  join(root, '..', '..', 'addons', 'pro', 'assets', 'spa-v2', 'src'),
];

/** Newest mtime under a directory, skipping heavy/derived paths. */
function newest(dir) {
  let best = { mtimeMs: 0, file: '' };
  let entries;
  try {
    entries = readdirSync(dir, { withFileTypes: true });
  } catch {
    return best;
  }
  for (const entry of entries) {
    if (entry.name === 'node_modules' || entry.name === 'dist' || entry.name.startsWith('.')) {
      continue;
    }
    const path = join(dir, entry.name);
    if (entry.isDirectory()) {
      const child = newest(path);
      if (child.mtimeMs > best.mtimeMs) {
        best = child;
      }
      continue;
    }
    try {
      const { mtimeMs } = statSync(path);
      if (mtimeMs > best.mtimeMs) {
        best = { mtimeMs, file: path };
      }
    } catch {
      // Ignore unreadable entries.
    }
  }
  return best;
}

let distMtime;
try {
  distMtime = statSync(distEntry).mtimeMs;
} catch {
  console.error('\n❌ check:dist — dist/index.html is missing. Run npm run build.\n');
  process.exit(1);
}

const problems = [];
for (const dir of SOURCE_DIRS) {
  const latest = newest(dir);
  if (latest.mtimeMs > distMtime) {
    problems.push(`${latest.file} is newer than dist/`);
  }
}

if (problems.length) {
  console.error(
    '\n❌ check:dist — the committed bundle is stale:\n' +
      problems.map((line) => `   - ${line}`).join('\n') +
      '\n\n   Run `npm run build` and commit dist/ in the same PR.\n',
  );
  process.exit(1);
}

console.log('✅ dist/ is newer than every source tree.');
