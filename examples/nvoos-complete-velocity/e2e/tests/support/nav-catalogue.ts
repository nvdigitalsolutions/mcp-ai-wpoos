// SPDX-License-Identifier: LicenseRef-Proprietary
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/**
 * Reader for the console route catalogue.
 *
 * The e2e specs run in Node, and Playwright applies the app's `tsconfig`
 * `paths` when it transpiles: importing `src/console/nav-features.tsx`
 * resolves `react-router-dom` through a mapping meant for type resolution and
 * the module fails to load (`does not provide an export named 'Navigate'`).
 * Reading the catalogue source is the same trade-off the Vitest parity test
 * makes with `?raw`, and it keeps the e2e suite free of React at runtime.
 *
 * Only names and gates are read — never JSX. The type-level truth stays with
 * `src/__tests__/route-parity.test.tsx`, which owns nav ↔ `<Route>` parity.
 */

/** One catalogue entry, reduced to what the sweep asserts. */
export interface CatalogueEntry {
  path: string;
  /** Present ⇒ visible only to a session holding this WordPress capability. */
  capability?: string;
  /** Present ⇒ hidden when the server reports the feature `false`. */
  feature?: string;
  /** Present ⇒ hidden when the runtime does not serve the endpoint. */
  endpoint?: string;
}

const SOURCE = fileURLToPath(new URL('../../../src/console/nav-features.tsx', import.meta.url));

const ITEM_PATH = /path:\s*'([^']+)'/;
const CAPABILITY = /capability:\s*'([^']+)'/;
const FEATURE = /feature:\s*'([^']+)'/;
const ENDPOINT = /endpoint:\s*'([^']+)'/;

/**
 * Extract every route object literal in `CONSOLE_NAV_GROUPS`.
 *
 * Item literals are flat (string/boolean values only), while group objects
 * nest theirs, so a literal that still contains an inner `{` after its own
 * closing brace is a group and is skipped. Line comments are stripped first so
 * a commented-out entry never enters the sweep.
 */
function parseCatalogue(block: string): CatalogueEntry[] {
  const entries: CatalogueEntry[] = [];
  const open: number[] = [];

  for (let index = 0; index < block.length; index += 1) {
    const character = block[index];
    if (character === '{') {
      open.push(index);
      continue;
    }
    if (character !== '}') {
      continue;
    }

    const start = open.pop();
    if (start === undefined) {
      continue;
    }

    const literal = block.slice(start, index + 1);
    // Strip the outer pair first: every literal contains its own `{`.
    if (literal.slice(1, -1).includes('{')) {
      continue; // A group, not an item.
    }

    const path = ITEM_PATH.exec(literal)?.[1];
    if (!path) {
      continue;
    }

    entries.push({
      path,
      capability: CAPABILITY.exec(literal)?.[1],
      feature: FEATURE.exec(literal)?.[1],
      endpoint: ENDPOINT.exec(literal)?.[1],
    });
  }

  return entries;
}

/** Read the catalogue from source. Throws when the shape it parses changes. */
export function readNavCatalogue(): CatalogueEntry[] {
  const source = readFileSync(SOURCE, 'utf8').replace(/^\s*\/\/.*$/gm, '');

  const from = source.indexOf('export const CONSOLE_NAV_GROUPS');
  const to = source.indexOf('export const CONSOLE_NAV_ITEMS');
  if (from === -1 || to === -1 || to <= from) {
    throw new Error(
      `nav-features.tsx no longer declares CONSOLE_NAV_GROUPS before CONSOLE_NAV_ITEMS (${SOURCE}); update the e2e catalogue reader.`,
    );
  }

  const entries = parseCatalogue(source.slice(from, to));
  if (entries.length === 0) {
    throw new Error(`No catalogue entries parsed from ${SOURCE}; update the e2e catalogue reader.`);
  }

  const seen = new Set<string>();
  for (const entry of entries) {
    if (seen.has(entry.path)) {
      throw new Error(`Duplicate catalogue path "${entry.path}" in ${SOURCE}.`);
    }
    seen.add(entry.path);
  }

  return entries;
}
