# Testing & Verification

## Test layout

| Location | What | Gate |
|---|---|---|
| `src-tauri/src/**` inline `#[cfg(test)]` | unit tests (formatting, cleanup rules, hotkey state, tracker, memory, etc.) | `cargo test` |
| `src-tauri/tests/` | integration suites (must stay under `src-tauri/tests/` — crate path convention) | `cargo test` |
| `src-tauri/examples/` | manual de-risk probes (not run by `cargo test`) | run explicitly |
| `tests/builderModel.test.ts` | builder view-model unit tests (Node type stripping) | `npm run test:model` |
| `e2e/*.spec.ts` | Playwright UI specs against Vite with mocked IPC | `npm run test:ui` |

`src-tauri/tests/` suites:

| Suite | Gate | Pins |
|---|---|---|
| `cleanup_golden.rs` | always | deterministic cleanup pipeline vs golden text (17 cases + `meeting1`) |
| `history.rs` | always | SQLite history round-trip + retention |
| `nvoos_validation.rs` | always | payload validation before network calls |
| `memory.rs` | always (runtime skip if embedder absent) | memory retrieval seam with deterministic `MockEmbedder` |
| `mcp_tools.rs` | `#![cfg(feature = "mcp")]` | headless MCP tool dispatch |
| `document_text.rs` | `#![cfg(feature = "document")]` | PDF text-layer extraction (needs PDFium) |
| `document_images.rs` | `#![cfg(feature = "document")]` | image/PDF rendering + hostile-input fixtures |
| `builder_pipeline.rs` | `#![cfg(feature = "builder")]` | builder profile end-to-end on temp fixtures |

Fixtures in `src-tauri/tests/fixtures/` are committed and read-only
(`meeting1.*`, `text-2page.pdf`, `image-text.*`, `broken.png`,
`malformed.pdf`, `encrypted.pdf`). Add a fixture only with the test that
pins it. **Never regenerate an expected file to make a failing test pass**
— review the diff and treat it as a behavior change.

## Conventions

- Feature-gated suites start with a crate-level `#![cfg(feature = "…")]` so
  the default build compiles them to an empty target instead of failing.
- Tests needing a machine capability (mic, camera, model file) skip with a
  clear message instead of failing.
- Hardware-only tests are `#[ignore]` (e.g. `live_capture_delivers_samples`).
- Hotkey tests serialize on the shared `TEST_LOCK` (process-global hook
  state); `ptt_pressed_alone` uses `alone_from_state` with the test key
  table. Do not loosen the swallow-pair contract.
- Cleanup order is fixed: whitespace → vocabulary → numbers → fillers →
  capitalize → punctuate → per_app. Any rule change keeps
  `cleanup_golden.rs` green or is an intentional, reviewed change.
- Contract tests never hit the network (cassette/fixture style) — e.g.
  embedded STT, nvoos payload validation, providers.
- `dist/` is required for any cargo test (Tauri `generate_context!`).
- Frontend: `npm run build` first (typecheck), then `test:model` /
  `check:builder-types` / `test:ui`. Playwright mocks Tauri IPC; it needs a
  loopback-capable Chromium on `127.0.0.1:1420`.

## Verification harnesses

```bash
# from src-tauri/
cargo run --example mic_probe [-- "<device substring>"]
cargo run --example keychain_probe
cargo run --example download_model -- whisper tiny.en
cargo run --features parakeet --example download_model -- parakeet sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8
cargo run --features parakeet --example transcribe_file -- speech.wav --engine parakeet --model sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8
cargo run --features snippet --example snippet_ocr_probe -- --engine winrt
cargo run --features document --example document_probe -- fixture.pdf
cargo run --features capture --example capture_session -- --out <dir> --seconds 180
cargo run --features builder --example builder_profile -- --probe
```

- **Headless engine probe:** build with `mcp` and run
  `target/debug/nvoos-dictate.exe --mcp < /dev/null`. "engine unavailable"
  is a failure; rmcp's `connection closed: initialize request` (exit 1) on
  stdin EOF is expected teardown.
- **Feature-linkage probe:** grep the exe for **string literals**, not Rust
  type names (`scripts/verify_complete_build.ps1`). Release DCEs
  `nvoos-agent`; match `could not spawn agent worker` instead.
- **Boot smoke:** `cmd //c start "" <exe>` → after ~10 s
  `tasklist //FI "IMAGENAME eq nvoos-dictate.exe"` shows alive; kill with
  `taskkill //IM nvoos-dictate.exe //F` (a running app locks the exe).

### Prove the UI renders (WebView2 CDP)

A string probe proves linkage, not rendering. Launch with
`WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS="--remote-debugging-port=9222 --remote-allow-origins=*"`,
`curl -s http://127.0.0.1:9222/json` for targets (`main` `/`,
`?window=overlay`, `?window=snippet`), then a small `.mjs` using Node's
global `WebSocket` can `Runtime.evaluate` clicks and `Page.captureScreenshot`.
Kill and relaunch **without** the env var afterwards (an open 9222 is a
local control surface). Synthetic input (`SetForegroundWindow`,
`SendInput`, `SetCursorPos`) is unreliable here; `PrintWindow(hwnd, hdc, 2)`
renders occluded WebView2 if needed. Zed cannot read files under `target/`
(excluded) — copy screenshots into gitignored `dist/`.

## CI

Monorepo `.github/workflows/build-nvoos-dictate.yml` runs: `rust` matrix
(fmt, clippy `-D warnings`, `cargo test`, `cargo test --features mcp`;
macOS sidecar build + `--check`, headless `--mcp` probe; macOS/Ubuntu/Windows),
`feature-matrix` (cargo-hack each feature + pairs + document tests),
advisory `engine-matrix`, `windows-bundle` (complete-union debug exe + boot
smoke + string probe), `boot-smoke` (universal macOS app both slices).
`publish-nvoos-dictate.yml` validates the union before releasing. The
standalone mirror has no workflows — see
[`release-and-standalone.md`](release-and-standalone.md).

## Before pushing

- [ ] `cargo fmt --check`
- [ ] `cargo clippy --all-targets -- -D warnings` (and with the feature you touched)
- [ ] `cargo test` (+ `--features <f>` for touched features; `--features mcp` / `document` when relevant)
- [ ] `npm run build` and any affected `npm run test:model` / `test:ui`
- [ ] Feature touched? run the per-feature sweep in [`features.md`](features.md)
- [ ] Docs / CHANGELOG updated; fixtures reviewed, not regenerated
