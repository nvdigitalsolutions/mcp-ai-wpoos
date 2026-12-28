# Architecture — Crate, Pipeline, IPC, State, Storage

## The pipeline

```
microphone ──▶ audio/ (capture, pre-roll ring, VAD, WAV)
                  │
hotkey PTT ──▶ dictation.rs ──▶ stt/ engine (mock | parakeet | fastconformer | whisper | moonshine | embedded)
                                    │
                                    ▼
                              cleanup/rules (Stage-1 deterministic, ordered)
                              whitespace → vocabulary → numbers → fillers → capitalize → punctuate → per_app
                                    │
                                    ▼
                              cleanup/providers (Stage-2 optional LLM polish, ladder)
                              disabled | openai_compat | lm_studio | ollama | unsloth | nvoos
                                    │
                                    ▼
                              paste/ (clipboard snapshot → write → real Ctrl+V → restore)
                                    │
                                    ▼
                              storage/ SQLite history + optional nvoos/ transcript archive
```

Other input/output paths: `meetings/` (mic + system audio → transcript),
`media/` + `util/decode.rs` (file/video decode via Symphonia → chunked STT),
`snippet/` (screen-region OCR), `document/` (PDF/TIFF/image OCR),
`memory/` (FTS5 + sqlite-vec retrieval), `capture/` (Capture Studio
recording), `camera/` + `vision/` + `gestures/`, `agent/` (CDP browser
agent), `builder/` + `builder_ipc.rs` (read-only local session profile),
`mcp/` (headless stdio server, `nvoos-dictate --mcp`).

## Module map (`src-tauri/src/`)

| Area | Modules | Notes |
|---|---|---|
| Entry | `main.rs`, `lib.rs` | `main` dispatches `--mcp` or Tauri `run()`; `lib.rs` owns the module tree, windows (`ensure_overlay`, `ensure_snippet_window`, `ensure_nvoos_console_window`), plugin setup, and `generate_handler!` list |
| State | `state.rs`, `config.rs`, `error.rs`, `permissions.rs` | `AppState` is the single writer; `Settings` serde DTOs + `config.json`; `AppError`/`AppResult` seam; permission probes |
| Capture | `audio/`, `hotkey/`, `dictation.rs`, `paste/` | `audio/capture.rs` resident/on-demand mic, `audio/ring_buffer.rs`, `audio/vad.rs`, `audio/wav.rs`; PTT hook + fallback; paste + clipboard fidelity |
| STT | `stt/` | `engine.rs` factory, `model_registry.rs` pinned catalogue, per-engine modules, `embedded.rs` remote fallback |
| Cleanup | `cleanup/mod.rs`, `cleanup/rules/`, `cleanup/providers/` | Deterministic rules then optional Stage-2 providers; ladder failover in `providers/ladder.rs` |
| Persistence | `storage/` | `db.rs` SQLite + migrations, `migrations.rs`, `win_cred.rs` Windows credential store |
| Top-level features | `camera/`, `vision/`, `gestures/`, `snippet/`, `document/`, `memory/`, `capture/`, `agent/`, `builder/`, `meetings/`, `media/`, `nvoos/`, `mcp/`, `util/` | Feature-gated bodies; see [`features.md`](features.md) |
| IPC | `ipc.rs`, `builder_ipc.rs` | Tauri commands + `StatusInfo`; `main_window_only()` guard for privileged commands |

## State & concurrency

- `AppState` (in `state.rs`) owns settings, the STT engine, capture handle,
  DB, recorder, and feature controllers. Background workers own `!Send`
  resources; only `Send` handles (ring buffers, channels, atomics, `Arc`s)
  enter `AppState`.
- Settings changes run through `update_settings`, which validates engine/model
  pairing **before** persisting, then calls `reapply_engine`,
  `reapply_audio`, `reapply_vision`, `reapply_gestures`. If the swap fails
  after a valid save, the error says settings were saved but the swap failed.
- Engine construction: `stt::create_engine(&EngineConfig, &EngineResources)`.
  `EngineResources` carries `models_dir` plus NV oOS secrets (site URL,
  credential, WP app password) so `embedded` can build auth without touching
  the keychain itself.
- `cpal::Stream` (WASAPI) and `nokhwa::Camera` must be held by their worker
  threads for the lifetime of capture; dropping them stops capture.

## IPC contract

- `src-tauri/src/ipc.rs` is the source of truth; `src/lib/ipc.ts` mirrors
  every command name and payload type (`api.*`, `on*` event listeners).
- Every command validates inputs in Rust. Secrets never come back to the
  webview — only booleans such as `nvoos_credential_stored`.
- `main_window_only(window)` rejects commands invoked from the overlay /
  snippet / console windows (defense in depth on top of capabilities).
- Feature-gated commands are registered **unconditionally** in
  `lib.rs::run`; their bodies return `available() == false` / stubs when the
  feature is absent.
- Events emitted by Rust and listened to in `ipc.ts`: `dictate://state`,
  `snippet://state`, `builder://progress`, `model://progress`,
  `gesture://action`, `gesture://pending-confirm`, `gesture://error`,
  `media://progress`, `document://progress`.
- Adding a command: implement in Rust → add TS wrapper in `ipc.ts` → add
  capability only if the webview needs a new plugin permission (usually no)
  → add a contract test where practical.

## Config & storage

- `Settings` lives in `{app_config_dir}/config.json` (`%APPDATA%/nvoos-dictate`
  on Windows). **No secrets** — site URL, model ids, timeouts, hotkeys,
  provider base URLs only. Credentials/API keys live in the OS keychain via
  `state::SecretStore` (`win_cred.rs` on Windows; `keyring` elsewhere, with
  `{user}.{service}` targets) and every write verifies the read-back.
- SQLite (`storage/db.rs`, rusqlite bundled) uses `rusqlite_migration`:
  migrations are keyed **by position** — never make one conditional on a
  feature. `sqlite-vec` is a non-optional pinned dep (`=0.1.9`) and
  `register_vec0()` runs before any connection opens.
- Tables cover dictation history (raw + cleaned text, latency, provider),
  meetings, snippets (with `source`), chunks/FTS5/vec0 for memory, and the
  `memory_ops` audit log. See `storage/migrations.rs` before adding schema.
- Model files live in `{data_dir}/nvoos-dictate/models/`; builder reports in
  `{data_dir}/nvoos-dictate/builder/<UTC stamp>/`.

## Entry points & windows

- `main.rs`: `--mcp` (feature `mcp`) starts the stdio server headless;
  otherwise calls `nvoos_dictate_lib::run()`.
- Windows: `main` (settings/history), `overlay` (dictation capsule,
  focusless/transparent/always-on-top), `snippet` (full-screen selection),
  `nvoos-console` (first-party top-level window for the NV oOS Complete
  Velocity console). Capability files are per-window and least-privilege —
  see [`platform.md`](platform.md).
- Frontend routing: `src/App.tsx` switches on `windowKind()`
  (`main` / `overlay` / `snippet`); see [`frontend.md`](frontend.md).
