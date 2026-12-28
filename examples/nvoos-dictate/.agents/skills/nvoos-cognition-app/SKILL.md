---
name: nvoos-cognition-app
description: "NV oOS Cognition desktop app (Tauri 2 + Rust, nvoos-dictate): build/run, engine and Stage-2 provider setup, opt-in feature surfaces (camera/vision, gestures, snippet/document OCR, memory, capture, agent, builder), verification harnesses, PTT runbook, and gate commands. Use when building, debugging, or extending the standalone app."
---

# NV oOS Cognition App — Standalone Operating Guide

> **Project copy (standalone edition).** This is the in-repo skill for
> `nvdigitalsolutions/nvoos-cognition` (mirrored from the monorepo
> `examples/nvoos-dictate`). The canonical expanded guide (1,600+ lines,
> including session notes) lives in the `mcp-ai-wpoos` monorepo at
> `.agents/skills/mcp-ai-wpoos-dictation-app/SKILL.md` and is **not** mirrored
> here. Keep this edition in sync when app behavior changes.
> Mirrored to `.claude/skills/nvoos-cognition-app/SKILL.md`.

## When to use this skill

- Building or running the app, or diagnosing a boot/build failure.
- Adding/swapping an STT engine, model catalogue entry, or VAD behaviour.
- Changing the deterministic cleanup pipeline or its golden fixtures.
- Wiring the Embedded remote-STT fallback or NV oOS REST/MCP integration.
- Changing Stage-2 polish providers / the provider ladder.
- Working on camera/vision, gestures, screen OCR (`snippet`), document OCR
  (`document`), memory, Capture Studio, the browser agent, or builder profile.
- Producing a "complete" build (the full feature union, not just STT flags).
- Verifying the UI renders, the macOS port, or a release/packaging change.

## Layout

```
.                          # app root (this repo when standalone)
├── src/                  # React 18 + TS webview (views/, lib/ipc.ts, lib/builderModel.ts)
├── src-tauri/            # Rust crate (Cargo.toml lives HERE, not at app root)
│   ├── src/              # pipeline modules (see .context/architecture.md)
│   ├── tests/            # integration suites — must stay under src-tauri/tests/
│   ├── examples/         # manual de-risk probes (download_model, transcribe_file, …)
│   ├── capabilities/     # per-window least-privilege manifests
│   ├── resources/        # pdfium.dll staging dir (dll gitignored)
│   └── binaries/         # nvoos-audio-helper sidecar stubs/binaries
├── mac-helper/           # Swift ScreenCaptureKit sidecar (system audio, OCR, screenshot)
├── scripts/              # feature-union.txt, tauri.mjs (injects union), fetch-pdfium.ps1, build-helper.mjs, verify_complete_build.ps1
├── docs/decisions/       # ADRs 0001–0009
├── docs/                 # port plans, PTT matrices, gesture vocabulary, builder profile, browser-agent plan
├── e2e/ · tests/         # Playwright UI specs · Node builder view-model tests
├── vendor/whisper-rs-sys/# patched, trimmed whisper.cpp (MSVC static CRT, force-debug)
└── .context/             # load-on-demand context library (start at .context/conventions.md)
```

## Build & run (Windows primary, macOS supported)

Prerequisites: Rust **1.90** MSRV, Node 20+, MSVC + WebView2 on Windows;
Xcode Command Line Tools + Swift for the macOS sidecar. Tauri CLI comes from
npm (`npm run tauri`).

```bash
npm install
npm run build                 # REQUIRED before any cargo step: generate_context! embeds dist/
npm run tauri dev             # dev app (Vite :1420)
npm run tauri build           # NSIS + MSI / .app + .dmg
npm run tauri -- build --debug --no-bundle   # usable debug GUI exe → src-tauri/target/debug/nvoos-dictate.exe
npm run build:helper          # macOS sidecar (swift build + lipo)
```

- `npm run tauri build|dev` injects `--features <scripts/feature-union.txt>`
  via `scripts/tauri.mjs` unless you pass `--features` / `-f`. Cargo's
  `default = []` stays toolchain-free for CI/tests (mock+embedded only).
- **Plain `cargo build`/`cargo run` (debug) bakes in `devUrl`
  (`http://localhost:1420`) and overwrites the exe** — only
  `npm run tauri -- build --debug --no-bundle` (or `npm run tauri dev`
  with Vite running) produces a usable GUI exe.
- `generate_context!` expands in `lib.rs` — `cargo test --lib` also fails
  without `dist/` in a fresh checkout/worktree (`npm run build` first).
- **`plugins.updater` is mandatory** in `tauri.conf.json` (endpoints +
  `pubkey`, `""` = unsigned dev build). Removing it panics the app at boot.
- A running app locks the exe — kill it (`taskkill //IM nvoos-dictate.exe //F`)
  before cargo build/test.

MSYS/Git Bash notes: prepend `~/.cargo/bin` to `PATH` before cargo /
`npm run tauri`. Put PowerShell snippets with `$` in a `.ps1` file
(`powershell -NoProfile -ExecutionPolicy Bypass -File x.ps1`); inline
`-Command` gets mangled. Use `cmdkey //list | findstr nvoos` to check the
Windows credential store.

## Gates (all must pass before pushing)

```bash
cd src-tauri
cargo fmt --check
cargo clippy --all-targets -- -D warnings        # NOT --lib alone
cargo test                                      # default + doctests
cargo test --features mcp                       # MCP tool tests
# feature you touched:
cargo clippy --all-targets --features <f> -- -D warnings
cargo test --features <f>
# per-feature sweep (what CI feature-matrix runs; needs cargo-hack):
cargo hack test --each-feature --lib --keep-going --exclude-features whisper,parakeet,fastconformer
# shared-dependency pairs (--each-feature cannot see these):
for f in gestures,vision camera,vision document,snippet-pdf snippet,snippet-onnx; do
  cargo clippy --all-targets --features "$f" -- -D warnings
done
```

Frontend (app root): `npm run build`, `npm run test:model`,
`npm run check:builder-types`, `npm run test:ui` (Playwright, dev server on
`127.0.0.1:1420`).

CI lives in the **monorepo** root (`.github/workflows/build-nvoos-dictate.yml`:
`rust` matrix, `feature-matrix`, advisory `engine-matrix`, `windows-bundle`,
`boot-smoke`). The standalone repo has no workflows — run the gates
locally.

## Feature surfaces

Default build = mock + embedded engine only. Know the full union
(`scripts/feature-union.txt`):
`fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture,builder`.

| Feature | Enables | Notes |
|---|---|---|
| `mock` | deterministic engine | tests/CI; no toolchain |
| `parakeet` / `fastconformer` | sherpa-onnx TDT / CTC | prebuilt libs, no C++ toolchain |
| `whisper` | whisper-rs / whisper.cpp | needs CMake + libclang; `force-debug` |
| `moonshine` | ort ONNX spike | documented `Unsupported` — not in union |
| `silero-vad` | Silero VAD | 512-sample chunks @ 16 kHz; also fixes whisper+ort link |
| `mcp` | stdio MCP server (`--mcp`) | headless history/dictionary/meetings |
| `camera` → `vision` | nokhwa preview → YOLO + SORT + VLM polish | vision implies camera |
| `gestures` | 21-landmark hand input + deictic | implies camera; guarded poses |
| `snippet` → `snippet-onnx` | screen OCR (WinRT / Apple Vision / RapidOCR) | frozen frame in memory only |
| `snippet-pdf` | searchable-PDF export | **implies `document`** (not snippet alone) |
| `document` | PDF / TIFF / image OCR | implies snapshot; PDFium runtime |
| `memory` | hybrid FTS5 + vec0 retrieval + Granite embedder | schema always compiled |
| `capture` | Capture Studio recording | implies snippet; encoder-free |
| `agent` | CDP browser agent (chromiumoxide) | attaches to system Chrome |
| `builder` | local agent-session profile + panel | read-only; no quotes in GUI |

Rules when adding/changing a feature:

1. Keep the module **always compiled** and gate only the body; `AppState`
   fields and the `generate_handler!` list must be identical across builds.
   Never put an IPC command inside `#[cfg(feature = "…")]`.
2. Implications must carry every dep — no `dep:ort-sys` without `dep:ort`;
   `snippet-pdf` implies `document`; `vision`/`gestures` imply `camera`.
3. Use crate-qualified paths for cfg-gated siblings
   (`crate::stt::parakeet::X`).
4. Feature-gated example binaries declare `required-features` in
   `Cargo.toml`.
5. Sweep single features + pairs before pushing — the union hides broken
   implications because it enables everything at once.
6. Update `scripts/feature-union.txt` (unless intentionally excluded),
   README feature list, `NOTICE.md` for new assets.

**A build that omits a feature silently boots with that surface "not
compiled"** (`available() == false`), not an error. Hand-off/release builds
must use the full union and be verified (string probe / headless probe).

## Engines (ADR 0003: local-first, embedded fallback)

Factory: `stt::create_engine(&EngineConfig, &EngineResources)`;
`EngineResources` carries `models_dir` + nvoos secrets. Ordering:
mock → parakeet → fastconformer → whisper → moonshine → embedded.

- **parakeet** (sherpa-onnx 1.13.8): `OfflineRecognizer` with
  `transducer` encoder/decoder/joiner + tokens + `model_type =
  "nemo_transducer"`; `OfflineRecognizer::create` returns `Option`;
  `create_stream`/`accept_waveform`/`decode` are infallible;
  `get_result().text`. Archive unpacks into `models_dir` (parent), not
  `models_dir/{id}`. TDT limit ≈ 4–5 min → chunk meetings.
- **fastconformer**: same `OfflineRecognizer`, `nemo_ctc` slot
  (`model.int8.onnx` only), `model_type = "nemo_ctc"`. Registry
  `is_installed()` branches on engine for the CTC layout; archive helpers
  are gated `any(parakeet, fastconformer)`.
- **whisper** (whisper-rs 0.16): `full_n_segments` → `c_int`,
  `get_segment(i)` → `Option<WhisperSegment>`, `seg.to_str()`. Needs CMake +
  libclang (`LIBCLANG_PATH`); `WHISPER_DONT_GENERATE_BINDINGS=1` is
  Linux-only. The `whisper = ["dep:whisper-rs", "whisper-rs-sys/force-debug"]`
  wiring prevents the MSVC Release /Od slowdown — do not remove it. The
  vendored whisper.cpp tree is trimmed; do not restore the removed
  `configure_file(bindings/javascript/...)` line.
- **moonshine**: documented spike (`Unsupported`), not in the union.
- **silero-vad-rs 0.1.2**: `SileroVAD::new(path)` +
  `process_chunk(&view, 16000)` on exactly 512-sample chunks; the adapter
  buffers partial input and mirrors EnergyVad hangover.
- **embedded** (always compiled): `POST
  {site}/wp-json/mcp-ai/v1/embedded/transcribe` with base64 16-bit PCM WAV
  (`≤ 10 MB`, 30/min, 60 s). Auth: WP application password → Basic, stored
  in keychain via `set_wp_app_password`. Only ever sends audio to the
  configured site.
- **Model registry** (`stt/model_registry.rs`): pinned `ModelSpec` (engine,
  id, url, sha256, archive, `file_name`), streaming SHA-256, atomic
  install/staging swap, `make_writable`, fail-closed provenance,
  `validate_pairing(engine, model)` before settings persist, `force`
  re-download restarts. Downloads in `%APPDATA%/nvoos-dictate/models/`.
  `download_model` IPC drops the resident engine before replacing files and
  re-creates it after.

Reference-PC numbers (debug, 4.27 s TTS sample): parakeet 1187 ms (RTF
0.28), whisper tiny.en 1095 ms (WER 7.7%).

## Stage-2 polish providers (local LLM cleanup)

Stage-2 runs after Stage-1 deterministic cleanup, bounded by
`cleanup.wait_for_llm_ms` (ADR 0001: never block the paste — Stage-1 text is
always the fallback). Dispatch in `cleanup/providers/mod.rs::create()`:
`disabled | openai_compat | lm_studio | ollama | unsloth | nvoos`. Text +
target-app category only (never audio).

- **Provider chain** (`cleanup.provider_chain: Vec<ProviderEntry>`): ordered
  failover; `ProviderEntry.model` overrides that slot's model; total
  `wait_for_llm_ms` budget shared across attempts (not per-attempt).
  `LadderProvider` records `PolishMeta.attempts`/`failover`. Eligible
  failures only: 429/5xx/connect/timeout; 401/403/400/keychain/local-server-
  down are terminal (no silent hop to a remote provider).
- **Shared transport**: `openai_shape.rs` (`system_prompt_for`,
  `build_chat_body`, `parse_chat_response`), `local_openai.rs`
  (`LocalOpenAiProvider` with `LocalKind`), `lm_studio.rs`/`ollama.rs`
  thin wrappers, `unsloth.rs` (`requires_auth`, `unsloth_safety`,
  `KEY_UNSLOTH_TOKEN`; default `http://localhost:8888/v1`; sends
  `enable_tools: false` + `enable_thinking: false`; model ids keep `/` and
  `:`), `nvoos.rs` (site assistant, `polish_model`/`polish_provider` as
  `options.*`).
- **Warm-up**: `cleanup::warm_up_provider()` at startup pings local chain
  slots (1-token, 90 s budget, best-effort); remote providers are no-op.
- **Constants**: local servers auth optional (token in keychain, never
  config); `load_timeout_ms` per local provider; 60 s reqwest client;
  `temperature` 0.2 openai_compat / 0.1 local. Defaults LM Studio
  `http://localhost:1234/v1`, Ollama `http://localhost:11434/v1`.
- **Model ids are discovered** (`GET /v1/models`), not typed. Settings
  surfaces a discovered-model dropdown; omitting `model` is correct when
  config is blank (single-loaded-model servers serve it anyway).

## Verification harnesses

```bash
cd src-tauri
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
- **String-linkage probe:** `scripts/verify_complete_build.ps1` scans the
  PE for **literals** (`parakeet`, `fastconformer`, `whisper`,
  `sherpa-onnx`, `hand-landmark`, `gesture://`, `ask_camera`, `chunk_vectors`,
  `granite-97m-r2-int8`, `nvoos.capture.session/1`, …). Rust type names are
  not in the binary. Release DCEs `nvoos-agent` — match
  `could not spawn agent worker` instead.
- **UI render check (WebView2 CDP):** launch with
  `WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS="--remote-debugging-port=9222 --remote-allow-origins=*"`,
  `curl -s http://127.0.0.1:9222/json` for targets (`main` `/`,
  `?window=overlay`, `?window=snippet`), then a small `.mjs` can
  `Runtime.evaluate` a click and `Page.captureScreenshot`. Kill and relaunch
  **without** the env var afterwards. `PrintWindow(hwnd, hdc, 2)` renders
  occluded WebView2; synthetic `SendInput`/`SetForegroundWindow` is
  unreliable here. Zed cannot read under `target/` — copy screenshots into
  gitignored `dist/`.
- **Boot smoke:** `cmd //c start "" <exe>` → after ~10 s
  `tasklist //FI "IMAGENAME eq nvoos-dictate.exe"` shows alive.

## Known pitfalls (this codebase)

- **`cpal::Stream` is `!Send + !Sync`** on WASAPI: it lives on a detached
  worker thread and must be **held by the worker** for capture to deliver.
  Only `Send` handles may enter `AppState`. Dropping the stream stops
  capture ("no speech detected" on healthy mics).
- **`whisper` + any `ort` feature without `silero-vad` fails to link**
  (LNK2038 `/MT` vs `/MD`). Including `silero-vad` flips the link to
  success. The complete union carries it — do not remove it.
- **`ort`/`ort-sys` are pinned `=2.0.0-rc.9`**; `ndarray16` alias for 0.16.
  `ort-sys` download cache is per-user `dfbin/` (1800 s timeout, no retry).
  rustc 1.100's build-dir layout breaks ort-sys on Windows unless
  `target/debug/{examples,deps}` and `target/debug/build/{examples,deps}`
  exist.
- **Hotkey swallow discipline:** armed PTT consumes BOTH key-down and
  key-up; exit with a pending swallow injects a synthetic key-up after
  unhook. Tests share `TEST_LOCK`; never loosen the swallow-pair assertion.
- **VAD only trims silence edges**; `vad_empty_fallback` transcribes the
  whole window when peak > 0.004. Every attempt records
  `LastDictationStats` for Diagnostics.
- **Settings saves that fail validation must not persist** —
  `validate_pairing` runs before `settings.save()`.
- **Cleanup order:** whitespace → vocabulary → numbers → fillers →
  capitalize → punctuate → per_app. Golden fixture is the backstop; do not
  regenerate expectations to pass.
- **Feature implication traps:** `snippet-pdf` must imply `document`; no
  `dep:ort-sys` without `dep:ort`; new archive engines need the
  `any(parakeet, fastconformer)` helper gates and `is_installed()` branch.
- **PDFium:** pinned bblanchon `chromium/7881` `pdfium-win-x64.tgz`
  (`bin/pdfium.dll`), fetched by `scripts/fetch-pdfium.ps1`, gitignored,
  bundled as the whole `resources/` directory (never a file-level resource).
  Bindings are process-global: treat `PdfiumLibraryBindingsAlreadyInitialized`
  as success and reuse `Pdfium::default()`. Tests bind via
  `pdf::bind_from_manifest_resources()`.
- **Memory:** `sqlite-vec = "=0.1.9"` non-optional (migrations are
  positional); register vec0 via `sqlite3_auto_extension` before any
  connection; `+aux` columns are illegal in KNN WHERE clauses. Purge/reindex
  require typed `PURGE`/`REINDEX` in the controller + `memory_ops` audit.
- **Gestures:** one decode feeds `preview` + `frame_vision` rings (never add
  a third); classifier geometry-first; fail-closed on unbundled model;
  guarded poses hold ~1.5 s; closed `ActionId` allowlist; no delete/send/
  purchase action.
- **Snippet OCR:** WinRT via DataWriter/InMemoryRandomAccessStream/DataReader
  (not `IMemoryBufferByteAccess`/`Buffer::cast`); GDI copy DIB bits before
  `DeleteObject`; ONNX is **BGR**, class 0 = CTC blank, no ×8 width
  quantization. The hotkey uses `tauri-plugin-global-shortcut`, never the
  PTT `win_hook`.
- **Capture Studio:** always register the four commands; `start_capture`
  returns only after a first frame + audio sample; on-change (`timeline`) is
  default; no FFmpeg in the app — assembly is external (monorepo
  `bin/assemble-capture-session.mjs`, not mirrored).
- **Console window:** top-level (not iframe — WebView2 blocks third-party
  cookies); `capabilities/console.json` has core IPC only and no `remote`
  block; navigation guarded to the configured origin, foreign origins open
  externally; `check_spa` runs in Rust (webview CSP cannot fetch); 8 s
  timeout, no redirects, HTTPS + localhost, 2xx–4xx = reachable.
- **Builder:** GUI has no `include_quotes` field; sources opened read-only;
  `builder_sources` uses `SourceAdapter::count()` off-thread; cancellation
  returns before `write_artifacts`.
- **Windows credentials:** `storage/win_cred.rs` (CRED_PERSIST_LOCAL_MACHINE)
  — not the `keyring` crate on Windows (its ENTERPRISE persistence is
  unreadable by unelevated apps). Read-back verified after every write.
- **Cleanup provider footgun:** adding a `PolishMeta` field breaks
  `nvoos/types.rs::extract_polish_meta` — use `..PolishMeta::default()`.

## PTT / hotkey stopped working — runbook

Do not blame the latest diff first — the hook path (`hotkey/`,
`dictation.rs`) is isolated. `git diff <base>...HEAD -- src-tauri/src/hotkey/`
empty means untouched.

1. **Instances:** `tasklist //FI "IMAGENAME eq nvoos-dictate.exe"` — multiple
   means a stale instance holds the hook; kill all, relaunch one.
2. **Config:** `config.json` `hotkey.ptt_key = RAlt` (Windows default),
   `ptt_mode = hold`; macOS uses `toggle` + `ptt_combo`.
3. **Hook health (Diagnostics):** listener `running`, heartbeat age small,
   callbacks increment when tapping RAlt. Flat callbacks = hook not
   receiving events.
4. **Engine, not hook:** callbacks fire but no paste → engine/model not
   installed (Diagnostics says `not installed`) or the feature isn't in the
   build.
5. **Stuck-Alt:** close cleanly (synthetic key-up) or tap RAlt again.

## Privacy / security / license — non-negotiables

- PTT / explicit record only; no wake word/always-on listening; no telemetry
  ever; dictation audio in memory only; meetings deleted unless retention;
  frozen screen frame memory-only; documents never leave the machine.
- Secrets live **only in the OS keychain**; `Settings`/`config.json` hold
  none; IPC returns presence booleans only.
- Local-first: camera/vision/gestures on-device; no facial recognition or
  identity; VLM/ask-camera to local LM Studio/Ollama only, display-only.
- Allowlisted origins, HTTPS + localhost dev; downloads pinned SHA-256 +
  atomic + fail-closed; never bundle weights.
- Least-privilege capabilities; `main_window_only` guard; console no remote
  IPC.
- **Proprietary** (`LicenseRef-Proprietary`): no GPL/AGPL code/deps; update
  `NOTICE.md` for new third-party assets; GPL monorepo scripts (e.g.
  `bin/assemble-capture-session.mjs`) are intentionally not mirrored.

## Releases & standalone mirror

- Version lives in five files together: `package.json`,
  `package-lock.json` (root + `packages[""]`), `src-tauri/tauri.conf.json`,
  `src-tauri/Cargo.toml`, `src-tauri/Cargo.lock` (`nvoos-dictate` entry).
- Tag `nvoos-dictate-vX.Y.Z`; monorepo `publish-nvoos-dictate.yml` builds the
  complete union and drafts the release; `mirror-nvoos-cognition-release.yml`
  copies assets to the standalone repo. `latest.json`/`tauri.conf.json` keep
  pointing at the monorepo feed.
- This repo is a one-way flat snapshot of `examples/nvoos-dictate`. The
  monorepo root additionally holds `docs/project/proposals/*`, the GPL
  capture assembler, `docs/videos/CAPTURE_WORKFLOW.md`, and CI workflows —
  none are mirrored. Do not link them from standalone docs.

## Related context & docs

- `.context/conventions.md` — always load first.
- `.context/architecture.md`, `build-and-gates.md`, `features.md`,
  `frontend.md`, `platform.md`, `security-and-privacy.md`, `testing.md`,
  `release-and-standalone.md`.
- `README.md` — user-facing overview, privacy, platform notes, releases.
- `src-tauri/README.md`, `src-tauri/tests/README.md`,
  `src-tauri/examples/README.md` — crate/runtime/test/probe detail.
- `docs/decisions/0001–0009-*.md` — ADRs.
