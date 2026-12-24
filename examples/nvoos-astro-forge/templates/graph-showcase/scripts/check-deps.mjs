#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Graph Showcase preflight — run by `npm run check` (before astro check).
 *
 * Verifies the two Proposal 065 packages are:
 *   1. declared on a registry range (not a local `file:` path left over from
 *      a dev build),
 *   2. installed in node_modules (so astro check / build can resolve them),
 *   3. exporting what src/scripts/showcase.js imports.
 *
 * Fails with an actionable message instead of a cryptic Vite resolution error.
 */
import { readFileSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const pkg = JSON.parse(readFileSync(resolve(root, 'package.json'), 'utf8'));
const deps = { ...(pkg.dependencies || {}), ...(pkg.devDependencies || {}) };

const REQUIRED = {
	'@nvdigitalsolutions/nvoos-graph-theme': ['buildStylesheet', 'nodeColor', 'layoutPresets', 'reducedMotion'],
	'@nvdigitalsolutions/nvoos-content-graph-client': ['configure', 'getVisualConfig', 'listNodes', 'listEdges'],
};

let failed = false;
for (const [name, exports] of Object.entries(REQUIRED)) {
	const range = deps[name];
	if (!range) {
		console.error(`✗ ${name} is not declared in package.json dependencies.`);
		failed = true;
		continue;
	}
	if (range.startsWith('file:')) {
		// Local dev builds may pin a `file:` path to the monorepo packages. That
		// is fine for iteration, but a shipped showcase must use a registry range —
		// so fail in CI (or when STRICT_DEPS=1) and warn locally.
		const strict = process.env.CI === 'true' || process.env.STRICT_DEPS === '1';
		const msg = `${name} is pinned to a local "${range}" path — use a registry range (e.g. ^1.1.0) before shipping.`;
		if (strict) {
			console.error('✗ ' + msg);
			failed = true;
		} else {
			console.warn('⚠ ' + msg);
		}
	}
	const pkgDir = resolve(root, 'node_modules', name);
	if (!existsSync(pkgDir)) {
		console.error(`✗ ${name} is not installed — run \`npm install\`.`);
		failed = true;
		continue;
	}
	const mod = await import(name);
	const missing = exports.filter((e) => typeof mod[e] !== 'function');
	if (missing.length) {
		console.error(`✗ ${name} is missing expected exports: ${missing.join(', ')}`);
		failed = true;
	}
}

if (failed) {
	console.error('\nGraph Showcase preflight failed.');
	process.exit(1);
}
console.log('✅ Graph Showcase dependencies OK (both 065 packages resolve).');
