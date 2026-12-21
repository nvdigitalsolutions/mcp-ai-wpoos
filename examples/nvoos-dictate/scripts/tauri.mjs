// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Wrapper around the Tauri CLI that enables the full feature
 * union by default for `build` and `dev`.
 *
 * The union lives in `scripts/feature-union.txt` (shared with the CI
 * windows-bundle / publish jobs), and is only injected when the caller passes
 * no `--features`/`-f` of their own.
 */
// Why: `src-tauri/Cargo.toml` keeps `default = []` so the default cargo
// build stays toolchain-free for CI and tests (MockEngine, no CMake/libclang,
// no model downloads). But a hand-built app exe should carry the real
// engines and opt-in surfaces — otherwise it boots to
// "engine 'fastconformer' is not compiled into this build (available: mock,
// embedded)". This wrapper makes `npm run tauri build` / `npm run tauri dev`
// produce the full exe without changing the cargo default.
//
// Override: pass your own `--features`/`-f` to the Tauri CLI and this wrapper
// leaves it alone (it only injects when none was given), e.g.
//   npm run tauri -- build --features parakeet
//
// The union lives in `scripts/feature-union.txt` (shared with the CI
// windows-bundle / publish jobs), so there is a single source of truth.
//
// Usage: `node scripts/tauri.mjs <tauri-args...>` (npm `tauri` script).

import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

// Features are only injected for the build/dev commands, which compile the
// Rust crate. `icon`, `info`, `signer`, `version`, … take no features.
const args = process.argv.slice(2);
const command = args.find((a) => !a.startsWith('-'));

const featureBearingCommands = new Set(['build', 'dev']);
const hasFeatures = args.some((a) => a === '--features' || a === '-f' || a.startsWith('--features='));

function readUnion() {
  const file = join(root, 'scripts', 'feature-union.txt');
  if (!existsSync(file)) return '';
  return readFileSync(file, 'utf8').trim().replace(/\s+/g, '');
}

let finalArgs = args;
if (featureBearingCommands.has(command) && !hasFeatures) {
  const union = readUnion();
  if (union) {
    finalArgs = [...args, '--features', union];
  }
}

// Resolve the local tauri CLI binary (the package's own devDependency) so
// this works under `npm run` (node_modules/.bin on PATH) and when invoked
// directly.
const localBin =
  process.platform === 'win32'
    ? join(root, 'node_modules', '.bin', 'tauri.cmd')
    : join(root, 'node_modules', '.bin', 'tauri');
const bin = existsSync(localBin) ? localBin : process.platform === 'win32' ? 'tauri.cmd' : 'tauri';
const result = spawnSync(bin, finalArgs, { cwd: root, stdio: 'inherit', shell: process.platform === 'win32' });

if (result.error) {
  console.error('tauri wrapper — failed to launch the Tauri CLI:', result.error.message);
  process.exit(1);
}
process.exit(result.status ?? 1);
