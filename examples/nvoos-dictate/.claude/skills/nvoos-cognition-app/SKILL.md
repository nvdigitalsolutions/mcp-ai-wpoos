---
name: nvoos-cognition-app
description: "NV oOS Cognition desktop app (Tauri 2 + Rust, nvoos-dictate): build/run, engine and Stage-2 provider setup, opt-in feature surfaces (camera/vision, gestures, snippet/document OCR, memory, capture, agent, builder), verification harnesses, PTT runbook, and gate commands. Use when building, debugging, or extending the standalone app."
---

# NV oOS Cognition App (Claude Code pointer)

> **Condensed pointer by design** (see the agent-workspace mirror rules).
> The full standalone skill is
> [`.agents/skills/nvoos-cognition-app/SKILL.md`](../../../.agents/skills/nvoos-cognition-app/SKILL.md).
> Read that file first, then load the context files it points at.

Before doing work in this repo:

1. Read [`AGENTS.md`](../../../AGENTS.md) — agent roster, layering rule,
   environment facts, and tooling rules.
2. Load [`.context/conventions.md`](../../../.context/conventions.md)
   (**always**), then the subsystem file for the area you touch:
   `architecture.md`, `build-and-gates.md`, `features.md`, `frontend.md`,
   `platform.md`, `security-and-privacy.md`, `testing.md`,
   `release-and-standalone.md`.
3. Load the full standalone skill:
   `.agents/skills/nvoos-cognition-app/SKILL.md` — project layout, build
   commands, feature union, engine/provider facts, verification harnesses,
   known pitfalls, PTT runbook, privacy/license non-negotiables.

Quick essentials:

- Tauri 2 app: Rust crate in `src-tauri/`, React/TS webview in `src/`,
  Swift sidecar in `mac-helper/`. Proprietary (`LicenseRef-Proprietary`) —
  no GPL/AGPL code; never commit model weights or `pdfium.dll`.
- `npm run build` before any cargo step (`generate_context!` embeds `dist/`).
- Gates: `cargo fmt --check`, `cargo clippy --all-targets -- -D warnings`,
  `cargo test` (+ touched feature + `--features mcp`); frontend
  `npm run build`, `npm run test:model`, `npm run ui`.
- Default cargo features are empty; `npm run tauri` injects
  `scripts/feature-union.txt`; an omitted feature silently boots "not
  compiled".
- Keep in sync: `.github/agents/*.agent.md` ↔ `.zed/settings.json` ↔
  `AGENTS.md` roster.
