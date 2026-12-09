#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Build the client: copy src/client → dist and stamp build metadata.
 * Zero dependencies; Velocity can run this as its build command, or ship the
 * committed/prebuilt tree and skip the build entirely.
 */

import { cp, mkdir, readFile, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const source = join(root, 'src', 'client');
const target = join(root, 'dist');

await rm(target, { recursive: true, force: true });
await mkdir(target, { recursive: true });
await cp(source, target, { recursive: true });

const pkg = JSON.parse(await readFile(join(root, 'package.json'), 'utf8'));
const build = {
  name: pkg.name,
  version: pkg.version,
  builtAt: new Date().toISOString(),
  node: process.version,
};
await writeFile(join(target, 'build-info.json'), `${JSON.stringify(build, null, 2)}\n`);

for (const required of ['index.html', 'app.js', 'styles.css']) {
  await stat(join(target, required));
}

const entry = await readFile(join(target, 'index.html'), 'utf8');
if (!entry.includes('app.js')) {
  throw new Error('dist/index.html does not reference app.js — build is incomplete.');
}

console.log(`Built ${pkg.name}@${pkg.version} → ${target}`);
