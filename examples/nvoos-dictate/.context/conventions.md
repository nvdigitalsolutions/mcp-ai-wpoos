# Conventions — Always Load

Project-wide rules for any change in `examples/nvoos-dictate`. Load the
subsystem file for the area you touch after this one.

## Identity & license

- Product brand: **NV oOS Cognition**. Technical identifiers stay
  `nvoos-dictate` (crate, binary, updater tag `nvoos-dictate-v*`, data dirs).
- **Proprietary.** Every new source file (`.rs`, `.ts`, `.tsx`, `.mjs`,
  `.css`, `.html`) opens with the SPDX line:
  `// SPDX-License-Identifier: LicenseRef-Proprietary` (or the comment
  syntax for that file type). `LICENSE.txt` + `NOTICE.md` control this
  directory; the GPL-3.0 repo root does not apply.
- Never add GPL/AGPL code or dependencies (PDFium BSD-3 is the sanctioned
  document engine; MuPDF/Poppler/Ghostscript are rejected). Update
  `NOTICE.md` for any new third-party crate, model, or binary.
- Model weights are downloaded at runtime (pinned SHA-256 where upstream
  publishes one), never committed or bundled. Except `pdfium.dll`, fetched
  as a pinned bundle resource and gitignored.

## Rust conventions

- Every module file opens with the SPDX line + a `//!` module doc. A module
  directory gets no `README.md` — the `//!` block is the folder doc.
- Item docs are best-effort: `missing_docs` measured 739 public items, so
  do **not** add `#![deny(missing_docs)]`.
- `rustfmt` defaults (spaces, 4-wide). `cargo fmt --check` is a CI gate;
  `cargo clippy --all-targets -- -D warnings` is a CI gate (the full
  `--all-targets` run, not `--lib` alone).
- `src-tauri/src/error.rs` (`AppError` / `AppResult`) is the one error seam;
  map provider errors through it, don't invent parallel error enums.
- Feature-gated modules keep the module compiled and only gate the body:
  `AppState` fields and the `generate_handler!` command list stay identical
  across builds. Never move IPC commands inside `#[cfg(feature = ...)]`.
- Use crate-qualified paths for cfg-gated siblings
  (`crate::stt::parakeet::X`, not `parakeet::X`).
- `cpal::Stream` / `nokhwa::Camera` are not `Send`/`Sync`: own them on
  dedicated worker threads and hand only `Send` handles into `AppState`.
  Hold the live stream for the worker's lifetime (dropping it stops capture).
- `Settings` holds **no secrets** (keychain only) and stays
  backward-compatible: new fields need serde defaults so older `config.json`
  files still load.
- No hand-written `impl Default` if `#[derive(Default)]` applies
  (`clippy::derivable_impls` fails `--all-targets`).

## TypeScript / React conventions

- Webview is thin: all state, capture, transcription, persistence, and
  network I/O live in Rust behind typed IPC (`src-tauri/src/ipc.rs`).
  `src/lib/ipc.ts` mirrors the command names and payload types exactly;
  adding/renaming a Rust command or `Settings`/`StatusInfo` field is a
  two-side change.
- Never cache or apply business rules in React; never fetch remote origins
  from the webview (its CSP is `connect-src ipc: …`).
- Secrets never travel back to the webview — only presence booleans.
- Tabs (2-column width), single quotes, trailing commas.
  `npm run build` (tsc `--noEmit` + Vite) is the frontend gate.
- React-safe DOM updates only: no `innerHTML` for untrusted/model text.

## Docs & decisions

- ADRs live in `docs/decisions/NNNN-*.md` (next free number, Status/Date
  header, Context / Decision / Consequences).
- Keep docs self-contained for the standalone mirror: do **not** link to
  files outside this folder (proposals at `docs/project/proposals/…` live
  only in the monorepo — name the proposal number in prose instead).
- `CHANGELOG.md` follows the existing Keep-a-Changelog style; user-visible
  changes need an entry under the current version.

## Versioning & releases

Bump all five together: `package.json`, `package-lock.json` (root and
`packages[""]`), `src-tauri/tauri.conf.json`, `src-tauri/Cargo.toml`, and
the `nvoos-dictate` entry in `src-tauri/Cargo.lock`. See
[`release-and-standalone.md`](release-and-standalone.md).

## Git hygiene

- Check `git log` first — another agent may have already addressed the task.
- Small, focused commits; subjects follow the existing style
  (`feat(dictate): …`, `fix(dictate): …`, `docs(dictate): …`).
- Generated output is gitignored: `target/`, `dist/`, `node_modules/`,
  `models/`, `pdfium.dll`, Playwright reports. Never commit build artifacts
  or secrets.
- Fixtures are committed and read-only. Never regenerate an expected golden
  file just to make a failing test pass — review the diff.
- Standalone mirror (`nvdigitalsolutions/nvoos-cognition`) is one-way from
  the monorepo `examples/nvoos-dictate` subtree; do not develop against it
  and merge back.

## Agent workspace hygiene

- Shared rules live in `AGENTS.md` + `.context/`; agent files and Zed
  profiles link, never restate.
- Adding/changing an agent updates `.github/agents/<name>.agent.md`, the
  matching `.zed/settings.json` profile, and the roster table in
  `AGENTS.md` in the same change.
- Skill files: frontmatter `name` must match the directory, description
  quoted when it contains `: `, `SKILL.md` under ~100 KB (prefer < 500
  lines). `.claude/skills/` mirrors `.agents/skills/`.
