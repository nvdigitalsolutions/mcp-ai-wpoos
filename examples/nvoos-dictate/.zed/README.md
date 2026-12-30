# `.zed/` — Zed Configuration for NV oOS Cognition

Project-level [Zed](https://zed.dev) settings for contributors working on
`examples/nvoos-dictate` (NV oOS Cognition). It exposes the GitHub Custom
Agent roster from [`.github/agents/`](../.github/agents/) as native Zed
**agent profiles**, so each role becomes a one-click selection in the
Agent Panel.

> **Last reviewed:** 2026-12-28 · **Mirrors:** `.github/agents/` (8 agents)

## Files

| File | Purpose |
|------|---------|
| `settings.json` | Project settings — rust-analyzer LSP, editor defaults (Rust spaces, TS tabs), scan exclusions, MCP context-server template, and agent profiles. |
| `README.md` | This file. |

## How agents map between GitHub and Zed

| `.github/agents/*.agent.md` field | Zed equivalent (in `settings.json`) |
|-----------------------------------|-------------------------------------|
| `name:` (frontmatter) | profile key + `name` |
| `description:` (frontmatter) | shown via the profile `name` |
| `tools: read, view` | `read_file: true` |
| `tools: grep` | `grep: true` |
| `tools: glob` | `find_path: true` + `list_directory: true` |
| `tools: edit` | `edit_file: true` + `create_directory: true` + `move_path: true` |
| `tools: bash` | `terminal: true` |
| `Required reading` block | Auto-loaded — Zed reads `AGENTS.md` (and `CLAUDE.md`) from the repo root as agent rules |
| `Scope` / `Refusals` / `Success criteria` | Stay in the source `*.agent.md`; the agent reads them when invoked |

Shared rules are **never** restated in `settings.json` — that would violate
the layering rule in [`AGENTS.md` §2](../AGENTS.md). Zed loads the canonical
sources automatically.

## The 8 profiles

Read-only reviewers get **no** `edit_file`, `terminal`, `move_path`,
`delete_path`, or `copy_path`.

| Profile | Source | Mode | Owns |
|---|---|---|---|
| `rust-core-author` | [`rust-core-author.agent.md`](../.github/agents/rust-core-author.agent.md) | Writer | Core dictation pipeline, STT, cleanup rules, paste/hotkey, storage, state/config, IPC |
| `feature-modules-author` | [`feature-modules-author.agent.md`](../.github/agents/feature-modules-author.agent.md) | Writer | Camera/vision, gestures, snippet/document OCR, memory, capture, agent, builder |
| `nvoos-integration-author` | [`nvoos-integration-author.agent.md`](../.github/agents/nvoos-integration-author.agent.md) | Writer | NV oOS REST client/archive, MCP server, Stage-2 providers |
| `platform-packaging-author` | [`platform-packaging-author.agent.md`](../.github/agents/platform-packaging-author.agent.md) | Writer | mac-helper sidecar, capabilities, Tauri/plist config, scripts, resources |
| `webview-author` | [`webview-author.agent.md`](../.github/agents/webview-author.agent.md) | Writer | React views, `ipc.ts`, styles, builder view model, Playwright |
| `rust-reviewer` | [`rust-reviewer.agent.md`](../.github/agents/rust-reviewer.agent.md) | Read-only | Rust review, feature implications, gate expectations |
| `security-privacy-reviewer` | [`security-privacy-reviewer.agent.md`](../.github/agents/security-privacy-reviewer.agent.md) | Read-only | Privacy invariants, secrets, capabilities, licensing |
| `docs-release-maintainer` | [`docs-release-maintainer.agent.md`](../.github/agents/docs-release-maintainer.agent.md) | Writer (no terminal) | Docs, ADRs, `.context/`, agent workspace, version bumps |

## Using a profile

1. Open this folder (the app root) in Zed.
2. Open the **Agent Panel** and pick a profile in the header picker.
3. Start your prompt. Zed inherits `AGENTS.md` as rules; the agent reads
   `.context/` files via `read_file` as its `Required reading` directs.
4. Sensitive actions (running gates via `terminal`) prompt for approval
   unless you flip `always_allow_tool_actions` in your **user** settings —
   do not flip it project-wide.

## MCP context servers

`settings.json` carries a commented template for the app's own stdio MCP
server (`nvoos-dictate --mcp`, build with `--features mcp`). Uncomment it
and set `enable_all_context_servers: true` on the profiles that need it.
Only one MCP instance per target — do not also run the same server in a
terminal while Zed holds it.

Windows note: Zed is a GUI app and does not inherit your terminal `PATH`.
Wrap commands with `cmd /c` (as in the template) or use a full binary path.
Secrets belong in Zed's secret store or the OS keychain — never in
`settings.json`.

## Sync rule

Adding or changing an agent updates `.github/agents/<name>.agent.md`, the
matching profile here, and the roster table in `AGENTS.md` in the same
change.
