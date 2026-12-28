# `.codex/` — OpenAI Codex Onboarding

> First, read [`AGENTS.md`](../AGENTS.md) — the agent roster, layering rule,
> and workspace conventions apply to Codex agents too. Then load
> [`.context/conventions.md`](../.context/conventions.md) and the
> subsystem context for the area you touch.

## Register the app's MCP server (optional)

The app ships a headless stdio MCP server (`--mcp`, cargo feature `mcp`)
exposing `dictate`, `get_dictation_history`, `get_dictionary`, and
`transcribe_meeting`. Build it first:

```bash
npm run build                     # dist/ required for any cargo step
cd src-tauri
cargo build --features mcp        # → target/debug/nvoos-dictate(.exe)
```

Register it with the Codex CLI (use the binary path for your platform):

```bash
codex mcp add nvoos-dictate -- <repo>/src-tauri/target/debug/nvoos-dictate --mcp
```

Verify with `codex mcp list` — `nvoos-dictate` should show as enabled.
`dictate` requires the desktop app to be running (the headless server
cannot capture the PTT hotkey); history/dictionary/meeting tools work
headless. See [`docs/remote-sites-recipe.md`](../docs/remote-sites-recipe.md).
Do not run a second instance of the same registry against the same target
while Zed holds it registered — one MCP server instance per target.

## Headless work

Codex needs only `bash` plus the project's own commands. Useful entry
points (details in [`.context/build-and-gates.md`](../.context/build-and-gates.md)):

```bash
npm install && npm run build
cd src-tauri
cargo fmt --check
cargo clippy --all-targets -- -D warnings
cargo test
cargo test --features mcp
```

On Windows MSYS/Git Bash, prepend `~/.cargo/bin` to `PATH` before cargo.
Put PowerShell snippets containing `$` in a `.ps1` file
(`powershell -NoProfile -ExecutionPolicy Bypass -File x.ps1`).

Sibling configs: [`.zed/`](../.zed) (Zed profiles),
[`.github/agents/`](../.github/agents) (GitHub Custom Agents),
[`.context/`](../.context) (load-on-demand context),
[`.agents/skills/`](../.agents/skills) (project skills).

## Sandbox bootstrap

The project needs Rust 1.90+ (with `rustfmt` + `clippy`), Node 20+, and —
only for `npm run tauri` / the macOS sidecar — the platform build tools
(MSVC on Windows; Xcode CLT on macOS). No custom `startup.sh` is required;
if you add one, make it idempotent and short-circuit when the binaries are
already on `PATH`.
