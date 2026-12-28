# Feature Flags & Opt-In Surfaces

The default cargo build (`default = []`) ships the mock engine plus the
always-compiled `embedded` remote engine. Everything else is a cargo
feature. **A build that omits a feature silently boots with that surface
"not compiled", not an error** — it reports `available() == false` and the
UI hides it.

## Feature matrix (`src-tauri/Cargo.toml`)

| Feature | Enables | Notes |
|---|---|---|
| `mock` | deterministic engine/reserved markers | tests + CI; no toolchain |
| `parakeet` | sherpa-onnx NeMo TDT engine | prebuilt libs, no C++ toolchain |
| `fastconformer` | sherpa-onnx NeMo CTC engine | same dep set as parakeet |
| `whisper` | whisper-rs / whisper.cpp | needs CMake + libclang; `force-debug` profile |
| `moonshine` | ort ONNX moonshine | documented spike (`Unsupported`) |
| `silero-vad` | Silero VAD | 512-sample chunks @ 16 kHz; also resolves the whisper+ort link |
| `mcp` | rmcp stdio MCP server (`--mcp`) | `mcp/` |
| `camera` | nokhwa preview | `camera/` |
| `vision` | YOLO detection + tracking + VLM polish | implies `camera`; ort |
| `gestures` | 21-landmark hand input + deictic | implies `camera`; ort |
| `agent` | CDP browser agent (chromiumoxide) | `agent/` |
| `snippet` | screen-region OCR | native WinRT / Apple Vision, plus masks |
| `snippet-onnx` | RapidOCR ONNX pack | implies `snippet`; ort |
| `document` | PDF + multi-page TIFF + images | implies `snippet`; pdfium-render + tiff |
| `snippet-pdf` | searchable-PDF export | implies `document` (not `snippet` alone) |
| `memory` | local embedder + hybrid retrieval | ort + tokenizers; schema always compiled |
| `capture` | Capture Studio recording | implies `snippet` |
| `builder` | local agent-session profile | in `feature-union.txt` (the "not in feature-union" note in `Cargo.toml` is stale — the file is authoritative); panel + example |

**Union:** `scripts/feature-union.txt` is the single list shared by
`scripts/tauri.mjs`, CI `windows-bundle`, and `publish-nvoos-dictate.yml`.
Edit it once, never fork the list into a workflow.

## Rules for adding or changing a feature

1. **Keep the module always compiled, gate the body.** Existing convention
   (`capture`, `document`, `snippet`, `builder_ipc`): declare `pub mod X;`
   unconditionally and guard implementation functions with
   `#[cfg(feature = "…")]` plus stubs. `AppState` fields and the
   `generate_handler!` list must be identical across builds. Never put IPC
   commands inside `#[cfg]`.
2. **Implications must carry every dep.** `snippet-pdf = ["document", …]`,
   `vision = ["camera", …]`, `capture = ["snippet"]`. `dep:ort-sys`
   without `dep:ort` is a trap: any `#[cfg]` block mentioning `ort::` must
   be on a feature that enables `dep:ort`.
3. **Crate-qualify cfg-gated siblings** (`crate::stt::parakeet::X`).
4. **Feature-gate example binaries** with `[[example]] required-features`.
5. **Sweep before pushing:** per-feature clippy + `cargo hack test
   --each-feature --lib` and the shared-dep pairs (see
   [`build-and-gates.md`](build-and-gates.md)). The union hides broken
   implications because it enables everything at once.
6. **Update** `scripts/feature-union.txt` (unless deliberately excluded),
   `README.md` feature list, `src-tauri/README.md` matrix, and this file.
7. **Update `NOTICE.md`** if the feature adds a crate, binary, or model.

## Model registry conventions (`stt/model_registry.rs`)

- Pinned `ModelSpec` catalogue: engine, id, url, optional sha256, archive
  flag, `file_name` override. Streaming SHA-256 (never load weights into
  memory), atomic install, staging-swap for archives, `make_writable` pass
  on Windows read-only files, fail-closed provenance.
- `validate_pairing(engine, model)` rejects catalogue-known cross-engine
  pairings before settings persist; unknown ids/engines pass.
- `is_installed()` branches on engine layout (`fastconformer`'s CTC uses
  `model.int8.onnx` + `tokens.txt`, not encoder/decoder/joiner).
- `download(spec, dir, force, progress)` — `force` restarts instead of
  resuming; `download_model` IPC drops the resident engine before replacing
  files and re-creates it after.
- Downloads live in `{data_dir}/nvoos-dictate/models/`; the GUI surface is
  Settings → Engine & Models. Never commit weights.
- Archive helpers (`extract_tar_bz2`, `install_archive`,
  `make_writable_recursive`) are gated `any(parakeet, fastconformer)` — add
  any new archive engine there.

## Existing surfaces — quick index

| Surface | Modules / docs | ADR / plan |
|---|---|---|
| Engines | `stt/` (`parakeet`, `fastconformer`, `whisper`, `moonshine`, `embedded`, `mock`) | `docs/decisions/0003-remote-embedded-stt.md` |
| Stage-2 polish | `cleanup/providers/` (chain + ladder, per-slot model, warm-up) | `docs/decisions/0001-stage2-paste-strategy.md`, `0009-unsloth-stage2-provider.md`, `docs/lm-studio-integration-plan.md` |
| Camera / vision | `camera/`, `vision/` (YOLO, SORT tracker, VLM label polish) | no ADR; see `.agents/skills/nvoos-cognition-app` |
| Gestures | `gestures/` (classifier, stabilizer, router, deictic) | `docs/decisions/0008-hand-gesture-engine.md`, `docs/gesture-vocabulary.md` |
| Screen OCR | `snippet/` (WinRT, Apple Vision sidecar, RapidOCR ONNX, layout) | — |
| Document OCR | `document/` (pdf, hybrid router, tiff, ocr, export, polish) | `docs/decisions/0005-document-engine.md` |
| Memory | `memory/` (chunker, embed, index, controller, models) | destructive-op gate in [`security-and-privacy.md`](security-and-privacy.md) |
| Capture Studio | `capture/` (`session.json` `nvoos.capture.session/1`, timeline) | `docs/capture-residency-measurements.md` |
| Browser agent | `agent/` (loop, browser, controller, driver, observe, safety, tools) | `docs/browser-agent-plan.md` |
| Builder profile | `builder/`, `builder_ipc.rs`, `builder_artifacts.rs` | `docs/builder-profile.md`, `docs/schemas/nvoos.builder.stats.v1.schema.json` |
| MCP server | `mcp/` (server, tools, `bridge_legacy_sse.rs`) | `docs/decisions/0002-mcp-transport.md`, `docs/remote-sites-recipe.md` |
| NV oOS REST | `nvoos/` (client, archive, types) | `docs/remote-sites-recipe.md` |
