# `.context/` — Load-on-Demand Context Library

Focused reference files that agents load at the start of a session (or when
entering a subsystem) instead of re-deriving conventions from scratch. Keep
each file short and single-topic (~50–100 lines); link from agent files
rather than restating.

## Files

| File | Load when |
| ---- | --------- |
| [`conventions.md`](conventions.md) | **Always** — naming, SPDX/license, code style, version bump, git hygiene |
| [`architecture.md`](architecture.md) | Working on crate structure, pipeline, IPC, state, storage, config |
| [`build-and-gates.md`](build-and-gates.md) | Building, running, or running fmt/clippy/test gates; toolchain traps |
| [`features.md`](features.md) | Adding/changing a cargo feature, opt-in surface, model registry, feature union |
| [`frontend.md`](frontend.md) | Working in `src/`, `e2e/`, `tests/` (React webview, IPC bridge, Playwright) |
| [`platform.md`](platform.md) | Windows/macOS platform layers, PTT/hotkey, capabilities, sidecar, console window |
| [`security-and-privacy.md`](security-and-privacy.md) | Any change touching secrets, network, IPC, clipboard, files, models, licensing |
| [`testing.md`](testing.md) | Writing/running tests, probes, golden fixtures, verification harnesses |
| [`release-and-standalone.md`](release-and-standalone.md) | Version bumps, CHANGELOG, tags/releases, standalone mirror layout and gaps |

## Templates

| File | Purpose |
| ---- | ------- |
| [`templates/agent-file-template.md`](templates/agent-file-template.md) | Slim template for new `.github/agents/*.agent.md` files |

## Layering rule

Shared rules live in `AGENTS.md` and this directory. Agent files under
`.github/agents/` and profiles in `.zed/settings.json` MUST NOT restate them
— link instead. If you find yourself pasting the same rule into a third
file, move it here and link from everywhere else.

## Where the deeper knowledge lives

- `README.md` — user-facing feature overview, build & run, privacy, releases.
- `src-tauri/README.md` — crate runtime, feature matrix, public surface.
- `src-tauri/tests/README.md` · `src-tauri/examples/README.md` — test suites
  and manual probes.
- `docs/decisions/*.md` — ADRs 0001–0009 (paste strategy, MCP transport,
  engines, macOS port, document engine, numbers, clipboard, gestures,
  Unsloth).
- `docs/*.md` — port plans, PTT matrices, gesture vocabulary, builder
  profile, browser-agent plan, capture residency measurements, remote-sites
  recipe.
- `.agents/skills/nvoos-cognition-app/SKILL.md` — the standalone operating
  guide (build/run, engines, feature rules, verification, runbooks).
- In the `mcp-ai-wpoos` monorepo, the canonical expanded guide is
  `.agents/skills/mcp-ai-wpoos-dictation-app/SKILL.md` (not mirrored here).
