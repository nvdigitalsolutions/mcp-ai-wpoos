# Proposal 217 — Implementation Plan: Unsloth Stage-2 Provider in NV oOS Cognition

**Companion to:** [`217-dictate-unsloth-provider-proposal.md`](217-dictate-unsloth-provider-proposal.md)
**Date:** 2026-12-21
**Target:** `examples/nvoos-dictate` (Rust/Tauri app v0.6.0)

---

## 1. Pre-flight facts (verified in the repo)

- Provider trait: `examples/nvoos-dictate/src-tauri/src/cleanup/providers/mod.rs` — `CleanupProvider { id, model, warm_up, polish, summarize, complete }`.
- Factory: `build_one()` matches `disabled|openai_compat|lm_studio|ollama|nvoos`; `create()` wraps a non-empty `provider_chain` in `LadderProvider`.
- Shared local transport: `cleanup/providers/local_openai.rs` — `LocalKind { name, id }`, `LocalOpenAiProvider::new(kind, base_url, model, load_timeout_ms, token)` with loopback/https invariant + optional bearer; `test_connection()` (`GET {base}/models`), `warm_up`, `polish`, `summarize`, `complete`.
- Wrappers: `lm_studio.rs`/`ollama.rs` (`LocalKind` + config → `LocalOpenAiProvider`).
- Config: `config.rs` `LmStudioConfig`/`OllamaConfig { base_url, model, load_timeout_ms }`, `CleanupConfig.provider` + `provider_chain`.
- Secrets: `state.rs` `KEY_LM_STUDIO_TOKEN`, `KEY_OLLAMA_TOKEN`, `has_lm_studio_token()`/`has_ollama_token()`; `SecretStore` (OS keychain).
- IPC: `ipc.rs` `set_lm_studio_token`/`clear_lm_studio_token`/`test_lm_studio_connection`, `StatusInfo.lm_studio_token_stored`, `get_status`; registered in `lib.rs`.
- UI: `src/lib/ipc.ts` + `src/views/Settings.tsx` provider card and `<select>` lists.

### Tasks

---

## 2. Phase 0 — Contract lock & fixtures (0.5 day)

#### U0-01 — Freeze fixtures (`tests/` or inline serde fixtures)
- `models.json` — `{"object":"list","data":[{"id":"unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL","loaded":true},{"id":"Qwen4-35B-A3B-GGUF"},{"id":"default"}]}` (one entry with no `loaded`/`owned_by`).
- `chat.json` — standard `choices[0].message.content`.
- `401.json`, `404.json`, `500.json`, `malformed.txt`.
- **Acceptance:** fixtures compile; tests reference them.

#### U0-02 — Lock decisions D-1…D-7 (proposal §8)
- D-1: `LocalKind` gains `requires_auth: bool` and `unsloth_safety: bool` (recommended) — **confirm**.
- D-2: `enable_thinking: false` by default for polish.
- **Acceptance:** owner ack recorded in the PR.

---

## 3. Phase 1 — Provider + transport (1.5–2 days)

#### U1-01 — `config.rs`
- Add `UnslothConfig { base_url: String, model: String, load_timeout_ms: u64 }` with `Default { base_url: "http://localhost:8888/v1", model: "", load_timeout_ms: 0 }`.
- Add `pub unsloth: UnslothConfig` to `Settings` (find the `Settings` struct and its `Default`), `#[serde(default)]`.
- Update `CleanupConfig.provider` doc comment to include `unsloth`.
- **Acceptance:** `cargo test` builds; settings JSON round-trips `unsloth`.

#### U1-02 — `state.rs`
- `pub const KEY_UNSLOTH_TOKEN: &str = "unsloth/api-key";`
- `pub fn has_unsloth_token(&self) -> bool` (mirror `has_lm_studio_token`).
- **Acceptance:** compiles; unit test toggles the key.

#### U1-03 — `local_openai.rs` transport flags
- `LocalKind { name, id, requires_auth: bool, unsloth_safety: bool }` (update the two existing constructors in `lm_studio.rs`/`ollama.rs` to `requires_auth: false, unsloth_safety: false`).
- In `LocalOpenAiProvider::new`: if `kind.requires_auth` and token is `None`/empty → `Err(AppError::Auth(format!("{} requires an API key …", kind.name)))`.
- In body building (the `build_chat_body*` call sites in `polish`/`warm_up`/`complete`): when `kind.unsloth_safety`, set `body["enable_tools"] = json!(false)` and `body["enable_thinking"] = json!(false)` (a small helper `apply_unsloth_safety(&mut body)`).
- In `test_connection`/request error handling: on `401/403` for a `requires_auth` kind → `AppError::Auth` actionable message.
- **Acceptance:** LM Studio/Ollama tests unchanged; new tests assert the flags.

#### U1-04 — `cleanup/providers/unsloth.rs` (new)
- Thin wrapper over `LocalOpenAiProvider` (copy `lm_studio.rs` shape) with `kind() = LocalKind { name: "Unsloth", id: "unsloth", requires_auth: true, unsloth_safety: true }`.
- `UnslothProvider::new(&UnslothConfig, &dyn SecretStore)` reads `KEY_UNSLOTH_TOKEN`.
- `test_connection()` → `inner.test_connection()`.
- **Acceptance:** builds; provider behaves like LM Studio with auth+safety.

#### U1-05 — `cleanup/providers/mod.rs`
- `pub mod unsloth;`
- `build_one`: add `"unsloth" => { let mut c = settings.unsloth.clone(); if let Some(m)=model { c.model = m.to_string(); } Ok(Some(Box::new(unsloth::UnslothProvider::new(&c, secrets)?))) }`.
- `pub use unsloth::UnslothConnectionTest;` (if a `LocalConnectionTest` alias is exported like LM Studio).
- **Acceptance:** `provider_chain` slot `{id:"unsloth", model:...}` builds; `CleanupProvider::model()` returns it.

#### U1-06 — Tests
- `unsloth` provider: URL normalise (`:8888`, `:8888/v1`), `enable_tools:false` + `enable_thinking:false` in payload, empty-key → auth error, `/v1/models` tolerant parsing, 401 mapping.
- **Acceptance:** `cargo test` green.

---

## 4. Phase 2 — IPC + UI (1–1.5 days)

#### U2-01 — `ipc.rs` / `lib.rs`
- `set_unsloth_token` / `clear_unsloth_token` / `test_unsloth_connection` (mirror LM Studio; `main_window_only`).
- `StatusInfo` + `get_status`: `unsloth_token_stored: bool`.
- Register commands in `lib.rs` `invoke_handler`.
- **Acceptance:** IPC compiles; unit tests for the token set/clear.

#### U2-02 — `src/lib/ipc.ts`
- Add `UnslothConfig` shape, `setUnslothToken`, `clearUnslothToken`, `testUnslothConnection`, `unsloth_token_stored` in `Status`.

#### U2-03 — `src/views/Settings.tsx`
- Add a **Unsloth (local)** card (base URL `http://localhost:8888/v1`, model free-text, API key, load timeout, Test connection) mirroring the LM Studio card.
- Add `<option value="unsloth">Unsloth (local)</option>` to the clean-up provider `<select>`s (lines listing `lm_studio`).
- **Acceptance:** UI builds (`npm run build`); settings save/round-trip; test renders.

#### U2-04 — Diagnostics
- Show Unsloth provider/model/last test result like LM Studio/Ollama.

---

## 5. Phase 3 — Docs (0.5 day)

- `examples/nvoos-dictate/README.md` — local provider list + Unsloth (`:8888`, required key, `Qwen4-35B-A3B-GGUF` example).
- `docs/decisions/0009-unsloth-stage2-provider.md` — ADR Accepted.
- `.agents/skills/mcp-ai-wpoos-dictation-app/SKILL.md` — provider list + security notes.
- **Acceptance:** docs consistent; cross-ref 213.

---

## 6. Phase 4 — Optional (defer)

- Unsloth in the VLM/vision polish provider list; `enable_thinking` setting toggle; "fetch models" button reuse.

---

## 7. Test matrix

| Area | Test |
|---|---|
| Config | `UnslothConfig` default + JSON round-trip |
| Auth | empty key → `Auth` error; `set/clear_unsloth_token`; `has_unsloth_token` |
| Payload | `enable_tools:false` + `enable_thinking:false` present for Unsloth, absent for LM Studio |
| URL | `:8888` and `:8888/v1` normalise; plain-http non-loopback rejected |
| Models | tolerate missing `loaded`/`owned_by`; slash/colon ids preserved |
| Errors | 401→auth, 404→/v1 hint, 5xx→model crash |
| Chain | ladder slot `unsloth` builds and reports `model()` |

---

## 8. Gates

- `cargo fmt --check`, `cargo clippy --all-targets -- -D warnings`, `cargo test` (default + feature union unaffected — no new cargo feature).
- `npm run build` (webview) for the Settings change.
- Manual smoke on a dev machine with `unsloth run --model unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL --disable-tools`.

---

## 9. Rollout / rollback

- Additive; no config migration (serde default fills `unsloth`). Rollback = revert the PR; settings without `unsloth` behave as before.
