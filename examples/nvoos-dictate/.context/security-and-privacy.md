# Security, Privacy & Licensing Invariants

These are product guarantees, not suggestions. Any change that weakens one
must be rejected or raised to a maintainer first. Load alongside
[`conventions.md`](conventions.md) when touching secrets, network, IPC,
files, models, or exports.

## Privacy invariants

- **Explicit capture only** — push-to-talk or explicit record; no wake words,
  no always-on listening. The resident microphone stream is documented
  (`README.md` "Microphone and privacy", `audio.capture_mode` resident vs
  on_demand); on-demand discards pre-pause audio so an old buffer cannot
  leak into a new utterance.
- **Audio stays local by default** — dictation audio lives in the in-memory
  pre-roll ring; meeting audio is deleted after transcription unless the
  user opts into retention. Only the `embedded` engine (opt-in, clearly
  labelled) sends audio, and only to the configured NV oOS site
  (`POST /wp-json/mcp-ai/v1/embedded/transcribe`, ≤ 10 MB, 30/min).
- **Screen & documents stay local** — the frozen screen frame is memory-only
  (never written to disk); documents never leave the machine; no telemetry
  ever. Telemetry: **none, permanently**.
- **Camera & vision** — pixels never leave the machine; **no facial
  recognition or identity** (bright-line non-goal in code and copy). VLM
  label polish and "ask your camera" send a crop only to the configured
  **local** LM Studio / Ollama model; the answer is display-only, never
  pasted. Feature off by default.
- **Gestures** — classified on-device, nothing sent anywhere. Dictation-
  affecting poses are **guarded** (hold `confirm_hold_ms`, default
  1.5 s, or only announce and run nothing). Closed `ActionId` allowlist; no
  delete/send/purchase action; every gesture has a keyboard equivalent.
- **Builder profile** — reads Zed/Codex/Claude Code stores read-only,
  aggregate facts only, no scores, no upload; GUI has **no
  `include_quotes` field/path** (structurally cannot emit transcript text);
  remote narrative providers require `--allow-remote` + consent naming the
  host; keys are env-only with redacted `Debug`.

## Secrets

- Credentials (NV oOS assistant credential, WP application password, OpenAI
  key, LM Studio/Ollama/Unsloth tokens) live **only in the OS keychain**
  (`state::SecretStore`, `storage/win_cred.rs` on Windows) and are never in
  `config.json`, logs, diagnostics JSON, or IPC responses.
- `Settings` holds no secrets; webview sees presence booleans only. Every
  secret write verifies read-back before reporting success.
- Diagnostics/report export must never include credential values or audio.

## Network & downloads

- Allowlisted origins only; HTTPS required (plain `http://localhost` /
  `127.0.0.1` allowed for local model servers/dev). `validate_spa_url` is a
  pure fn with unit tests — extend them when URL rules change; the probe
  disables redirects (`redirect: Policy::none`) and treats 2xx–4xx as
  reachable.
- Model downloads: pinned SHA-256 where upstream publishes hashes
  (streaming compute, never buffer the model), atomic install/staging swap,
  fail-closed on provenance mismatch; measured-hash logging when unpinned.
  `force` re-download restarts from zero. Never bundle weights.
- Unsloth provider sends `enable_tools: false` and `enable_thinking: false`
  on every request (host-side tools/thinking must not run); auth required.
- Stage-2 provider failure/timeout/4xx never blocks paste — Stage-1 text is
  always the fallback (ADR 0001). The failover ladder only hops on eligible
  failures (`429`/5xx/connect/timeout); `401`/`403`/`400`/keychain/local-
  server-down are terminal (no silent hop to a remote provider).

## IPC, capabilities & windows

- Tauri capabilities are window-scoped and least-privilege: `overlay`,
  `snippet`, and `nvoos-console` get `core:default` only; `main` adds
  `opener` + `dialog`. The console has **no `remote` capability block**
  (its page can never call app IPC).
- Privileged commands call `main_window_only(window)`. Do not remove that
  guard; capabilities alone cannot gate custom commands.
- Console window navigation is origin-guarded; foreign origins/popups open
  externally. Never let a remote-content window navigate freely.
- IPC validates all inputs in Rust; secrets never travel back to the
  webview.

## Destructive operations

- `memory` purge/reindex require a typed confirmation (`PURGE` / `REINDEX`,
  exact and case-sensitive) enforced in the controller as the single gate
  point; every completed op appends to the append-only `memory_ops` audit
  table (survives purge, shown on Diagnostics).
- Builder panel "Purge" removes only the run's own output directory.
- Nothing deletes user history/meetings/snippets without an explicit,
  confirmed action.

## Licensing boundary

- This directory is **proprietary** (`LicenseRef-Proprietary`; `LICENSE.txt`
  + `NOTICE.md`). Do not copy GPL/AGPL code from the monorepo root (e.g.
  the GPL `bin/assemble-capture-session.mjs` is not mirrored here).
- Third-party dependencies must be permissive (MIT/Apache/BSD). PDFium is
  BSD-3 and the only sanctioned PDF engine — MuPDF/Poppler/Ghostscript are
  AGPL/GPL. Model weights keep their own licenses (Parakeet CC-BY-4.0,
  Whisper MIT, Moonshine MIT, Silero MIT, YOLO AGPL-3.0, RapidOCR/PP-OCR
  Apache-2.0, Granite Apache-2.0); they are downloaded at runtime, never
  redistributed, and listed in `NOTICE.md`.
- Any new crate/binary/model/export provider requires a `NOTICE.md` update
  and an SPDX header on new source files.

## Review checklist

- [ ] No secret value is logged, returned over IPC, or written to config.
- [ ] New network call is allowlisted, validated, timeout-bounded, and
      handled without blocking paste.
- [ ] New capability/permission is minimal and justified; window scoping kept.
- [ ] No new audio/screen/document egress without explicit opt-in + copy.
- [ ] No facial recognition/identity, telemetry, or bundled weights.
- [ ] Destructive path has typed confirmation + audit where applicable.
- [ ] `NOTICE.md` updated for new third-party assets; no GPL/AGPL added.
