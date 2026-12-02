// SPDX-License-Identifier: LicenseRef-Proprietary
// @fileoverview
// Ensure every bundle.resources source exists before `tauri build` compiles.
//
// `tauri-build` validates bundle.resources at COMPILE time
// (tauri_utils::Error::ResourcePathNotFound) — earlier than ort-sys's own
// download and earlier than `beforeBundleCommand`. Both DLLs below are
// gitignored runtime binaries, so a clean checkout has neither. Fetch the
// pinned, checksummed copies first; `beforeBundleCommand`
// (scripts/build-helper.mjs) then overwrites onnxruntime.dll with the one
// cargo actually linked against, so the bundle always matches the binary.
//
// macOS is a no-op: pdfium is Windows-bundled only, and ort resolves a
// static libonnxruntime.a per slice, so neither belongs in resources/.

import { spawnSync } from 'node:child_process';
import { existsSync, statSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

if (process.platform !== 'win32') {
  console.log('stage-bundle-resources — not Windows, nothing to stage');
  process.exit(0);
}

const resources = join(root, 'src-tauri', 'resources');
const wanted = [
  { file: 'pdfium.dll', script: 'fetch-pdfium.ps1', minBytes: 1_000_000 },
  { file: 'onnxruntime.dll', script: 'fetch-onnxruntime.ps1', minBytes: 1_000_000 },
];

for (const { file, script, minBytes } of wanted) {
  const path = join(resources, file);
  const present = existsSync(path) && statSync(path).size >= minBytes;
  if (present) {
    console.log(`stage-bundle-resources — ${file} present`);
    continue;
  }

  console.log(`stage-bundle-resources — fetching ${file} via ${script}`);
  const result = spawnSync(
    'powershell',
    ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', join(root, 'scripts', script)],
    { stdio: 'inherit' }
  );
  if (result.status !== 0) {
    console.error(
      `stage-bundle-resources — ${script} failed (exit ${result.status ?? 'signal'}); ` +
        'the bundle needs this DLL because tauri.windows.conf.json lists it'
    );
    process.exit(result.status ?? 1);
  }
  if (!existsSync(path) || statSync(path).size < minBytes) {
    console.error(`stage-bundle-resources — ${file} still missing after ${script}`);
    process.exit(1);
  }
}
