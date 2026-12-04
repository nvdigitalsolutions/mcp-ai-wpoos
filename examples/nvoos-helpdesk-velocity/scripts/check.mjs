#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Zero-dependency syntax gate: `node --check` every JS module in the app.
 * Fails with a non-zero exit when any module has a syntax error.
 */

import { readdir, stat } from 'node:fs/promises';
import { join, relative } from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const roots = ['src', 'scripts', 'test', 'server.js'];
const files = [];

async function walk(path) {
  const info = await stat(path);
  if (info.isDirectory()) {
    for (const entry of await readdir(path)) {
      if (entry === 'node_modules' || entry === 'dist' || entry === 'data') continue;
      await walk(join(path, entry));
    }
    return;
  }
  if (/\.(mjs|js)$/.test(path)) files.push(path);
}

for (const entry of roots) {
  try {
    await walk(join(root, entry));
  } catch {
    /* optional path */
  }
}

let failed = 0;
for (const file of files.sort()) {
  const result = spawnSync(process.execPath, ['--check', file], { encoding: 'utf8' });
  if (result.status !== 0) {
    failed += 1;
    console.error(`\n${relative(root, file)}\n${result.stderr || result.stdout}`);
  }
}

if (failed) {
  console.error(`\n${failed} file(s) failed syntax checks.`);
  process.exit(1);
}
console.log(`Syntax OK: ${files.length} JavaScript files.`);
