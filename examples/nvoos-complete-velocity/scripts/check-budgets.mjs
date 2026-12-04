#!/usr/bin/env node
// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Bundle budget gate for the console build.
 *
 * Runs after `vite build` and fails the build when a budget is exceeded, so
 * "entry ≤ 150 KB gzip" is enforced instead of documented. Budgets can be
 * overridden per environment for a deliberate, recorded increase.
 *
 *   NVOOS_BUDGET_ENTRY_KB   (default 150)
 *   NVOOS_BUDGET_CHUNK_KB   (default 3500 — the Media Studio island)
 *   NVOOS_BUDGET_TOTAL_KB   (default 9000)
 */

import { readFileSync, readdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const dist = join(root, 'dist');
const assets = join(dist, 'assets');

const budgets = {
  entry: Number(process.env.NVOOS_BUDGET_ENTRY_KB ?? 150),
  chunk: Number(process.env.NVOOS_BUDGET_CHUNK_KB ?? 3500),
  total: Number(process.env.NVOOS_BUDGET_TOTAL_KB ?? 9000),
};

function fail(message) {
  console.error(`\n❌ bundle budget: ${message}\n`);
  process.exit(1);
}

function gzipKb(file) {
  return gzipSync(readFileSync(file), { level: 9 }).length / 1024;
}

let html;
try {
  html = readFileSync(join(dist, 'index.html'), 'utf8');
} catch {
  fail('dist/index.html not found — run vite build first');
}

const entryMatch = html.match(/<script[^>]+src="([^"]+\.js)"/);
if (!entryMatch) {
  fail('no module script found in dist/index.html');
}
const entryRel = entryMatch[1].replace(/^\/+/, '');

let files;
try {
  files = readdirSync(assets)
    .filter((name) => name.endsWith('.js'))
    .map((name) => join(assets, name));
} catch {
  fail('dist/assets not found');
}

const sizes = files
  .map((file) => ({
    file,
    name: file.slice(assets.length + 1),
    kb: gzipKb(file),
  }))
  .sort((a, b) => b.kb - a.kb);

const total = sizes.reduce((sum, item) => sum + item.kb, 0);
const entry = sizes.find((item) => `assets/${item.name}` === entryRel);

if (!entry) {
  fail(`entry script ${entryRel} not found in dist/assets`);
}

const rows = sizes.slice(0, 5);
console.log(`\nBundle budget (gzip)\n${'-'.repeat(46)}`);
for (const row of rows) {
  const marker = row.name === entry.name ? ' ← entry' : '';
  console.log(`${row.kb.toFixed(1).padStart(8)} KB  ${row.name}${marker}`);
}
console.log(`${'-'.repeat(46)}`);
console.log(`${total.toFixed(1).padStart(8)} KB  ${sizes.length} chunks total\n`);

const problems = [];
if (entry.kb > budgets.entry) {
  problems.push(`entry ${entry.kb.toFixed(1)} KB > ${budgets.entry} KB`);
}
const heaviest = sizes[0];
if (heaviest.kb > budgets.chunk) {
  problems.push(`chunk ${heaviest.name} ${heaviest.kb.toFixed(1)} KB > ${budgets.chunk} KB`);
}
if (total > budgets.total) {
  problems.push(`total ${total.toFixed(1)} KB > ${budgets.total} KB`);
}

if (problems.length) {
  fail(`${problems.join('; ')}.\n  Raise a budget only with a recorded reason in the PR.`);
}

console.log('✅ bundle budget satisfied.\n');
