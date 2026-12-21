# Changelog

Release history for NV oOS Cognition (`examples/nvoos-dictate`). Earlier
builds are documented on the GitHub releases page.

## [0.6.0] — 2026-12-21

### Added

- **Builder Profile panel** (feature `builder`, Proposals 179/180) — a
  read-only, aggregate analysis of local AI coding-agent sessions (Zed,
  Codex CLI, Claude Code) promoted from the CLI to a Builder tab. Renders
  the `nvoos.builder.stats/1` report the engine writes; runs off the UI
  thread with cooperative cancellation that writes nothing.
- **Stage-2 provider chain warm-up** — `CleanupProvider::warm_up()` warms
  the local model at startup (best-effort, 90 s budget) so the first paste
  after launch no longer pays the cold-load cost inside `wait_for_llm_ms`
  and falls back to unpolished Stage-1 text. Remote base URLs are skipped.
- **Per-slot provider model** — a provider-chain slot can override the
  provider's configured model (`lm_studio`/`ollama`/`openai_compat`
  `model`, `nvoos` `polish_model`); a blank slot keeps the configured one.
  `polish_summary()` renders the chain as `a → b → c`.

### Changed

- **`npm run tauri build` / `npm run tauri dev` pass the full feature
  union by default.** `scripts/tauri.mjs` injects `--features` from
  `scripts/feature-union.txt` unless the caller already supplied one, so a
  hand-built app exe carries every engine and opt-in surface. The cargo
  `default = []` stays toolchain-free for CI and tests; pass your own
  `--features`/`-f` to override.

## [0.5.0] — 2026-12-02

### Added

- **Capture Studio** (feature `capture`, Proposal 175, M1+M2) — record your
  own how-to footage: screen frames plus microphone audio into a session
  folder, started from Home → "Record a walkthrough" or headlessly with
  `cargo run --features capture --example capture_session`. Four IPC
  commands: `capture_available`, `capture_status`, `start_capture`,
  `stop_capture`.
- **On-change frame mode is the default** (`timeline`) — a frame is written
  only when the screen changes, 5–10× smaller than a constant rate for
  tutorial material. `--constant` pins every tick when timing fidelity
  matters more than size.
- Session contract `nvoos.capture.session/1`: `session.json`, `audio.wav`,
  `frames/` and an optional `frames.jsonl` timeline.
  `bin/assemble-capture-session.mjs` assembles a session to MP4 on the
  workstation (H.264 + AAC, `+faststart`).
- Settings → Capture Studio: frame mode, rate, width, pointer ring and
  input device.

### Changed

- **The app records; the workstation encodes.** No FFmpeg is added to the
  desktop binary (Proposal 071); the session folder is the seam.
- `start_capture` returns only after the worker proves a first frame and an
  audio sample arrived (10 s bound), so a failed grab cannot leave the UI
  showing "recording".
- The `capture` feature compiles out cleanly: a stub `CaptureSession` keeps
  the command surface type-stable, so the default build and its test count
  are unchanged.
- **Releases build the complete feature union.** `publish-nvoos-dictate.yml`
  passed no `--features`, so the 0.4.0 installers shipped with default
  features — no engines, OCR, memory or capture. The list now lives in
  `scripts/feature-union.txt`, shared with CI and the dictation-app skill,
  and the publish job fails the release if the built binary lacks the
  capture module.
- **ONNX Runtime is bundled as a static library, not a DLL.** `ort`'s
  `download-binaries` packages are static archives on both platforms, so the
  binary has no `onnxruntime.dll` import and nothing needs staging. pdfium
  remains a bundle resource because `pdfium-render` loads it at runtime.

## [0.4.0] — 2026-11-12

### Added

- **Document OCR** (feature `document`, Proposals 109/111) — PDF,
  multi-page TIFF and raster-image input with a hybrid text-layer/OCR
  router, page progress + cancel, `.txt`/`.md`/hOCR/ALTO exports with
  word boxes, and searchable-PDF export (feature `snippet-pdf`). Optional
  local-VLM polish and a DeepSeek-OCR model tier (Ollama native
  `/api/chat`, LM Studio OpenAI-compatible mount).
- **Memory layer** (feature `memory`, Proposals 127/128) — opt-in local
  hybrid retrieval (FTS5 + sqlite-vec) over dictations, meetings, screen
  grabs and document pages, with the bundled Granite encoder, a Home
  "Ask your words" panel that returns cited passages, and an audited
  `memory_ops` table for reindex/purge.
- Settings → Documents and Settings → Memory surfaces, plus diagnostics
  for PDFium, the vector table and the memory model.
- PDFium runtime bundled with the Windows installers (pinned download,
  checksummed, never committed).

### Changed

- README refreshed for document OCR, memory, the mirror release flow and
  the correct feature/test commands.
- License section corrected to the proprietary `LICENSE.txt` (the app was
  never MIT; `NOTICE.md` is authoritative).

### Fixed

- `package-lock.json` version drift (still 0.2.0 after the 0.3.0 bump);
  versions now move together across `package.json`, `package-lock.json`,
  `src-tauri/tauri.conf.json`, `src-tauri/Cargo.toml` and `Cargo.lock`.

## [0.3.0] — 2026-11-02

### Changed

- Rebranded to **NV oOS Cognition** (Proposal 103): product name, window
  titles, macOS bundle paths, CI workflow names and the release title.
  Technical identifiers (`nvoos-dictate` crate/binary, updater tags
  `nvoos-dictate-v*`, `%APPDATA%/nvoos-dictate`, keychain targets) stay
  for updater, credential and data-dir continuity.
- Committed brand icons are authoritative; the release workflow no longer
  regenerates placeholder icons.
- `examples/nvoos-dictate` is mirrored one-way to the public
  `nvdigitalsolutions/nvoos-cognition` repository (source-visible,
  proprietary license).
