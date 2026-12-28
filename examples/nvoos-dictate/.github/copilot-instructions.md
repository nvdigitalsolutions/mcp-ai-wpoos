# Copilot Instructions — NV oOS Cognition (`nvoos-dictate`)

This repository is operated by multiple AI agents. Before doing work, be
aware of:

- **`AGENTS.md`** — single source of truth: agent roster, coordination
  rules, layering rule, environment facts.
- **`.github/agents/*.agent.md`** — GitHub Custom Agents (auto-discovered by
  Copilot Coding Agent). One subsystem per agent; these files are
  intentionally slim and link to shared sources instead of restating rules.
- **`.context/*.md`** — load-on-demand context files. Read the "always" file
  (`conventions.md`) first, then the ones for the subsystem you touch.
- **`.agents/skills/*/SKILL.md`** — project skills (mirrored to
  `.claude/skills/`; keep both in sync).
- **`.zed/`** — Zed agent profiles mirroring the GitHub agent roster; keep
  the two in sync with `AGENTS.md`.
- **`.codex/README.md`** — Codex onboarding pointers.

## Project facts you must not re-discover

- Tauri 2 desktop app: Rust crate in `src-tauri/` (manifest lives there,
  not at the app root), React/TS webview in `src/`, Swift sidecar in
  `mac-helper/`.
- **Proprietary** (`LicenseRef-Proprietary`; `LICENSE.txt` + `NOTICE.md`).
  Never add GPL/AGPL code or dependencies; update `NOTICE.md` for new
  third-party assets. Model weights download at runtime, never committed.
- Default cargo features are empty; `npm run tauri` injects
  `scripts/feature-union.txt`. A build that omits a feature silently boots
  with that surface "not compiled", not an error.
- Run `npm run build` before any cargo step (`generate_context!` embeds
  `dist/`). Gates: `cargo fmt --check`,
  `cargo clippy --all-targets -- -D warnings`, `cargo test` (plus the
  touched feature and `--features mcp`).
- Never commit generated output (`target/`, `dist/`, `gen/schemas/`),
  model weights, `pdfium.dll`, or secrets (OS keychain only).

Check `git log` first — another agent may have already addressed part of
the task. The standalone `nvoos-cognition` repo is a one-way mirror of this
folder; develop here (the monorepo copy is the source of truth).
