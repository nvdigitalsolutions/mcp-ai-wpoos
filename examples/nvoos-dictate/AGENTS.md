# AGENTS.md — NV oOS Cognition (`nvoos-dictate`)

This repo is operated by multiple AI agents. This file is the single source
of truth for the agent roster, the layering rule, and coordination. Zed,
Copilot, Codex, and Claude Code auto-load it from the repo root.

This folder is also the source of the one-way mirror to
[`nvdigitalsolutions/nvoos-cognition`](https://github.com/nvdigitalsolutions/nvoos-cognition),
so keep it self-contained: do not depend on files outside this folder
(see [`.context/release-and-standalone.md`](.context/release-and-standalone.md)).

## Environment (verified 2026-12-28)

- Desktop app: Tauri 2 shell, Rust crate `nvoos-dictate` in `src-tauri/`
  (the Cargo manifest lives there, not at the app root), React 18 + TypeScript
  webview in `src/` built by Vite into `dist/`.
- Toolchains: Rust 1.90 MSRV (edition 2021), Node 20+, MSVC + WebView2 on
  Windows; Xcode Command Line Tools + Swift for the macOS sidecar
  (`mac-helper/`).
- Cargo default feature set is **empty** (`default = []`): the mock engine
  plus the always-compiled `embedded` remote engine. `npm run tauri build|dev`
  injects the full feature union from `scripts/feature-union.txt` via
  `scripts/tauri.mjs`; plain `cargo build`/`cargo run` uses `devUrl`
  (`http://localhost:1420`) and overwrites the debug exe — make a usable GUI
  exe with `npm run tauri -- build --debug --no-bundle`.
- `generate_context!` embeds `dist/` at compile time: run `npm run build`
  before **any** cargo step in a fresh checkout or worktree.
- The app is **proprietary** (`LicenseRef-Proprietary`; `LICENSE.txt` +
  `NOTICE.md`). Never add GPL/AGPL code; third-party crates must stay
  permissive. Model weights download at runtime and are never committed.
- Working in the monorepo (`mcp-ai-wpoos`): the canonical expanded guide is
  `.agents/skills/mcp-ai-wpoos-dictation-app/SKILL.md` at the monorepo root.
  In the standalone mirror, use this folder's `.agents/skills/` +
  `.context/` library.
- MSYS/Git Bash on Windows: prepend `/c/Users/<you>/.cargo/bin` (or your
  `~/.cargo/bin`) to `PATH` before cargo / `npm run tauri`. Put PowerShell
  snippets with `$` in a `.ps1` file and run `powershell -NoProfile -File`;
  inline `-Command` gets mangled by MSYS.

## Layout

| Path | Purpose |
| ---- | ------- |
| `src/` | React/TS webview: `views/`, `lib/ipc.ts` (typed mirror of Rust IPC), `App.tsx`, `styles.css` |
| `src-tauri/` | Rust crate: pipeline modules (`audio`, `stt`, `cleanup`, `paste`, `hotkey`, `storage`, …), `tests/`, `examples/` probes, `capabilities/`, `icons/` |
| `mac-helper/` | Swift ScreenCaptureKit sidecar (system audio, Apple Vision OCR, screenshot) |
| `scripts/` | Build helpers, icon generation, PDFium fetch, feature union, build verification |
| `vendor/whisper-rs-sys/` | Vendored, trimmed whisper.cpp (MSVC static CRT, `force-debug` profile) |
| `docs/` | ADRs (`docs/decisions/`), platform plans, PTT matrices, builder profile, schema |
| `e2e/`, `tests/` | Playwright UI specs + Node builder view-model tests |
| `.github/agents/` | GitHub Custom Agents (auto-discovered by Copilot). |
| `.context/` | Load-on-demand context files (see §3). |
| `.agents/skills/` | Project skills (mirrored to `.claude/skills/`). |
| `.zed/` | Zed profiles + MCP config mirroring the agent roster. |
| `.codex/` | Codex onboarding pointers. |

## 1. Agent roster

One subsystem per agent; everything else is refused and redirected.

| Agent (`.github/agents/`) | Zed profile | Owns | Mode |
| ------------------------- | ----------- | ---- | ---- |
| `rust-core-author` | `rust-core-author` | Core dictation pipeline: `src-tauri/src/{audio,stt,paste,hotkey,storage,util,media,meetings}`, `cleanup/` except `providers/`, `{state,config,error,dictation,ipc,permissions}.rs`, `tests/{cleanup_golden,history}.rs`, `examples/{download_model,transcribe_file,mic_probe,keychain_probe,capture_probe}.rs`, crate manifest | Writer |
| `feature-modules-author` | `feature-modules-author` | Opt-in feature surfaces: `src-tauri/src/{camera,vision,gestures,snippet,document,memory,capture,agent,builder}`, `builder_artifacts.rs`, `builder_ipc.rs`, their tests/examples, `Cargo.toml` `[features]`, `scripts/feature-union.txt` | Writer |
| `nvoos-integration-author` | `nvoos-integration-author` | NV oOS plugin contract: `src-tauri/src/{nvoos,mcp}`, `cleanup/providers/`, `tests/{mcp_tools,nvoos_validation}.rs`, `examples/nvoos_polish_probe.rs`, `docs/remote-sites-recipe.md` | Writer |
| `platform-packaging-author` | `platform-packaging-author` | Platform + packaging: `mac-helper/`, `src-tauri/capabilities/`, `src-tauri/tauri*.conf.json`, `Info.plist`, `entitlements.plist`, `build.rs`, `icons/`, `resources/`, `binaries/`, `scripts/` (except `feature-union.txt`), `rust-toolchain.toml`, `.gitignore` | Writer |
| `webview-author` | `webview-author` | Webview UI: `src/`, `e2e/`, `tests/`, `index.html`, `vite.config.ts`, `tsconfig.json` | Writer |
| `rust-reviewer` | `rust-reviewer` | Read-only review of the Rust crate against the gates and feature rules | Read-only |
| `security-privacy-reviewer` | `security-privacy-reviewer` | Read-only audit of privacy invariants, secrets, capabilities/CSP, network, licensing | Read-only |
| `docs-release-maintainer` | `docs-release-maintainer` | `README.md`, `CHANGELOG.md`, `NOTICE.md`, `docs/`, `.context/`, `.agents/skills/`, `.claude/skills/`, `.github/agents/`, `.github/copilot-instructions.md`, `.zed/`, `.codex/`, version bumps | Writer |

**Sync rule:** adding or changing an agent means updating three places in
the same change: `.github/agents/<name>.agent.md`, the matching profile in
`.zed/settings.json`, and this inventory table.

## 2. Layering rule

Shared rules live in `AGENTS.md` and `.context/`. Agent files
(`.github/agents/*.agent.md`) and Zed profiles contain **only** role-specific
scope and behavior — they link to shared sources, never restate them. If you
find yourself pasting a rule into a third file, move it to `.context/` and
link instead.

## 3. Context library (`.context/`)

Load at session start; keep per-task context lean (GSD 30% rule).

| File | Load when |
| ---- | --------- |
| [`.context/conventions.md`](.context/conventions.md) | **Always** — naming, SPDX/license, code style, version bump, git hygiene |
| [`.context/architecture.md`](.context/architecture.md) | Working on crate structure, pipeline, IPC, state, storage, config |
| [`.context/build-and-gates.md`](.context/build-and-gates.md) | Building, running, or running fmt/clippy/test gates; toolchain traps |
| [`.context/features.md`](.context/features.md) | Adding/changing a cargo feature, opt-in surface, model registry, feature union |
| [`.context/frontend.md`](.context/frontend.md) | Working in `src/`, `e2e/`, `tests/` (React webview, IPC bridge, Playwright) |
| [`.context/platform.md`](.context/platform.md) | Windows/macOS platform layers, PTT/hotkey, capabilities, sidecar, console window |
| [`.context/security-and-privacy.md`](.context/security-and-privacy.md) | Any change touching secrets, network, IPC, clipboard, files, models, licensing |
| [`.context/testing.md`](.context/testing.md) | Writing/running tests, probes, golden fixtures, verification harnesses |
| [`.context/release-and-standalone.md`](.context/release-and-standalone.md) | Version bumps, CHANGELOG, tags/releases, standalone mirror layout and gaps |

New agents start from
[`.context/templates/agent-file-template.md`](.context/templates/agent-file-template.md).

## 4. Tooling rules

- **Gates** (run from `src-tauri/`): `cargo fmt --check`,
  `cargo clippy --all-targets -- -D warnings`, `cargo test`. Run
  `cargo clippy --all-targets --features <feature> -- -D warnings` and
  `cargo test --features <feature>` for every feature you touch; run the
  per-feature sweep before adding/changing a feature (see
  `.context/features.md`).
- **Frontend gates** (app root): `npm run build` (tsc + Vite), then
  `npm run test:model`, `npm run check:builder-types`, `npm run test:ui`
  (Playwright needs a loopback-capable Chromium; dev server on `:1420`).
- **`dist/` first:** `cargo test` fails without `dist/` because
  `generate_context!` expands inside `lib.rs`. Run `npm run build` first.
- **Never edit generated files:** `src-tauri/gen/schemas/**`, `dist/`,
  `target/`, `node_modules/`. Hand-edit only `capabilities/` and
  `tauri*.conf.json`; edit the crate's own `Cargo.lock` version entry only
  as part of a version bump.
- **Never commit:** model weights (`models/`), `pdfium.dll`, `target/`,
  build output, or secrets. Secrets live only in the OS keychain
  (`state::SecretStore`); `config.json` holds none.
- **Feature surface is compile-time:** a build that omits a feature silently
  boots with that surface "not compiled", not an error. Hand-off/release
  builds use the full union (`scripts/feature-union.txt`); verify with
  `scripts/verify_complete_build.ps1` or the headless `--mcp` engine probe.
- **Do not remove:** `plugins.updater` from `tauri.conf.json` (app panics at
  boot), `silero-vad` from the complete union (whisper+ort link fails
  without it), the Windows hook swallow-pair assertion, or `force-debug` from
  the `whisper` feature.
- **Do not add:** `#![deny(missing_docs)]` (739 public items lack docs),
  GPL/AGPL dependencies, telemetry, a bundled model/engine weight, or a
  second clipboard/FFmpeg path.
- **License:** every new source file opens with
  `SPDX-License-Identifier: LicenseRef-Proprietary`; update `NOTICE.md` for
  any new third-party component, model, or binary. See
  `.context/security-and-privacy.md`.
- Check `git log` first — another agent may have already addressed the task.

## 5. Hygiene conventions

- Naming: technical identifiers stay `nvoos-dictate` (crate, binary, updater
  tags, data dirs) while the product brand is **NV oOS Cognition**.
- Version bump touches five files together: `package.json`,
  `package-lock.json` (root + `packages[""]`), `src-tauri/tauri.conf.json`,
  `src-tauri/Cargo.toml`, and the `nvoos-dictate` entry in
  `src-tauri/Cargo.lock`.
- Update `CHANGELOG.md` for user-visible changes; add an ADR under
  `docs/decisions/` for architectural decisions.
- The standalone repo is a one-way mirror of this folder: never treat its
  `main` as a merge source when working in the monorepo.
