# Proposal 217 — Unsloth as a Stage-2 Provider in NV oOS Cognition (`nvoos-dictate`)

**Status:** Draft for review
**Date:** 2026-12-21
**Scope:** `examples/nvoos-dictate/src-tauri/**` (Rust/Tauri companion app), `examples/nvoos-dictate/src/**` (Settings/Diagnostics UI), `examples/nvoos-dictate/README.md`, the dictation-app skill.
**Related:** Proposal 213 (Unsloth as a **WordPress plugin** provider — the server side, already shipped v1.2.38), Proposal 215 (Provider Ladder + key custody in the dictation app), ADR 0003 (local engines first), `docs/decisions/0008-hand-gesture-engine.md` (reuse of local `ort`/provider patterns).

---

## 1. Executive summary

Proposal 213 added Unsloth as a **chat provider in the NV oOS WordPress plugin** (`unsloth`, Unsloth Studio / `unsloth run` OpenAI-compatible API on `http://localhost:8888`). The desktop companion app **`examples/nvoos-dictate` (NV oOS Cognition)** has its own, independent Stage-2 polish provider layer (`lm_studio`, `ollama`, `openai_compat`, `nvoos`) with a provider chain/ladder (Proposal 215) — and **no Unsloth support**.

This proposal adds a fifth Stage-2 provider, **`unsloth`**, to the dictation app so a user who runs **Unsloth** (Unsloth Desktop / Studio / `unsloth run`) — including serving **`unsloth/Qwen4-35B-A3B-GGUF`** (a MoE GGUF with a `:UD-Q4_K_XL` quant suffix) — can use it as the local polish/summarization/agent model, reusing the app's existing local OpenAI-compatible transport.

The design mirrors Proposal 213's security posture, adapted to what the **app** is:

1. **A wrapper over the existing local OpenAI-compatible provider** (`local_openai::LocalOpenAiProvider`) — not a new transport. Unsloth speaks the same OpenAI `/v1/chat/completions` dialect as LM Studio/Ollama.
2. **Auth is required.** Unsloth requires `Authorization: Bearer sk-unsloth-…` on **every** request including `GET /v1/models`; the app already has a `SecretStore` (OS keychain) for exactly this (`KEY_LM_STUDIO_TOKEN`/`KEY_OLLAMA_TOKEN`). Add `KEY_UNSLOTH_TOKEN = "unsloth/api-key"`.
3. **Default port `http://localhost:8888/v1`.** Accept both `http://host:port` and `http://host:port/v1`, normalise so we never emit `/v1/v1`.
4. **Server-side tools are never enabled.** Unsloth's `enable_tools: true` runs Python/terminal/web-search **on the host**. The app sends `enable_tools: false` on every Unsloth request (defense in depth; a `cleanup.unsloth.allow_server_tools` setting is NOT added — see §6.3). The app goes further: it always sends **`enable_tools: false`** because its Stage-2 polish path must never give the model shell access.
5. **Model ids with `/` and `:` pass through untouched** — `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`, `Qwen4-35B-A3B-GGUF`, `default`. The app does **no** slug sanitisation of the model field (the existing `lm_studio.model`/`ollama.model` are free-text for the same reason).
6. **Docs + UI** per-provider settings card (endpoint, API key, model + Test connection, load timeout), a `test_unsloth_connection` IPC command, and a `unsloth_token_stored` status flag.
7. **Estimate:** ~3–5 dev-days across 4 phases (it is a thin wrapper — most of the machinery already exists).

---

## 2. Why Unsloth, and how the app uses it

The app's Stage-2 polish round-trip is: **transcribed text (never audio)** → a local or remote LLM → cleaned/punctuated text, with a hard budget (`cleanup.wait_for_llm_ms`, default 1500 ms) and a fallback to Stage-1 text on any provider error. It is a *small, deterministic editing task* — not a chat. That makes it the right place for a **fast, local, small-ish GGUF**:

- **Unsloth** is a local inference provider (Unsloth Desktop / Studio / `unsloth run`) exposing an **OpenAI-compatible API** with model discovery (`GET /v1/models`), streaming, tool calling, and vision (Proposal 213 §3).
- **Qwen4-35B-A3B-GGUF** is a *Mixture-of-Experts* GGUF — ~35 B total, **A3B ≈ 3 B active parameters** per token — so it runs far faster than its size suggests, which fits the polish budget. Served via Unsloth (llama.cpp/llama-server under the hood), it is addressed as e.g. `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL` (`UD` = Unsloth Dynamic quant; `Q4_K_XL` is a ~4-bit dynamic quant; Unsloth also offers `Q3_K_XL`, `IQ4_XS`, etc.).
- The app **needs no model download logic** here — Unsloth owns the GGUF and the loaded model; the app only *calls* the server. This is the same "local-first, no bundled weights" split as LM Studio/Ollama.

**Distinction from Proposal 213:** 213 makes the **WordPress plugin** call Unsloth. 217 makes the **desktop companion app** call Unsloth. They share zero code (PHP vs Rust) and the same external contract (`unsloth` slug, `:8888` default, bearer key, `enable_tools: false`), so a user configuring Unsloth once can use it from both.

---

## 3. Research: what the app needs from an Unsloth-compatible server

These facts drive the design and are reused from Proposal 213 §3 (the authoritative Unsloth research, fetched 2026-12-18).

### 3.1 Endpoint and addressing

- Unsloth exposes the OpenAI API on the port it started on; **Studio docs use `8888`**, `unsloth run` prints the exact URL. Default `http://localhost:8888/v1`.
- Accept both root (`http://host:8888`) and `/v1` (`http://host:8888/v1`); normalise to a single `/v1` base (never `/v1/v1`).
- `GET /v1/models` → `{"object":"list","data":[{"id":"…","loaded":true,…}]}`. `loaded` is optional; **tolerate missing fields**.
- `GET /v1/models/{id}` and `GET /v1/props` exist but are **optional** (do not depend on them in the MVP); `unsloth/Qwen4-35B-A3B-GGUF` resolves repo+quant; `"model":"default"` means the active/default selection.

### 3.2 Auth

- **Every** request requires `Authorization: Bearer sk-unsloth-…`, including `GET /v1/models`. Revoked keys → `401`.
- Keys live in Unsloth → Settings → API (stored hashed, shown once).
- **App implication:** the existing `lm_studio`/`ollama` provider passes an **optional** bearer token; Unsloth must send it **always** when configured, and map `401` to an actionable error ("create a key in Unsloth → Settings → API and paste the `sk-unsloth-…` value").

### 3.3 Chat, streaming, thinking, sampling

- `POST /v1/chat/completions` — OpenAI schema; `stream:true` is SSE (`data: {...}` … `data: [DONE]`). **Over a Cloudflare quick tunnel (Studio `--secure`) SSE does not survive** — docs say use `stream: false`. The app's polish path is **non-streaming** already (it awaits one reply), so this is a non-issue for the app; document it anyway for completeness.
- `enable_thinking` defaults to **true** on Unsloth requests. For a ~1.5 s polish budget, thinking costs latency; a setting should allow `auto` (omit) / `off` (`enable_thinking: false`) / `on`. **Recommendation:** because Unsloth defaults thinking **on**, the app should send `enable_thinking: false` for the polish path by default (opt-in to thinking in a setting) — otherwise the first paste pays tens of seconds. (This differs from 213's chat context.)
- Unsloth auto-selects sampling if unset; the app already sends `temperature` (0.1 for polish). Keep the app's existing temperature; do not send `top_k`/`min_p`/`repetition_penalty` unless a user explicitly sets them.
- Vision (`image_url`/base64) is supported model-dependent; the app's VLM relabel path (`vision.polish_provider`) currently only offers `lm_studio`/`ollama` — Unsloth can be added as a vision provider too (optional, Phase 4).

### 3.4 Tool calling and the server-side-tools hazard

- **Client-side** tools: OpenAI `tools`/`tool_choice`; the app's browser-agent uses `complete()` (single-turn, no tools today).
- **Server-side tools**: `enable_tools: true` (+ `enabled_tools: ["python","terminal","web_search"]`, `session_id`) lets Unsloth execute code on the host. `unsloth run` defaults tools **on** even on `0.0.0.0`. **The app must never send `enable_tools: true`, `enabled_tools`, or `session_id`**, and must send **`enable_tools: false`** on every Unsloth request as defense in depth. Docs recommend `unsloth run --disable-tools` when exposed.

### 3.5 Errors and timeouts

Map: `401/403` → unauthorized (key); `404` → wrong port/path (`/v1`); connection refused/timeout → "is Unsloth running and the model loaded?"; `5xx` / `Lost connection to the model server` → model crashed/reload; `400` → model/tool/context problem, preserve the server detail; `finish_reason: length` = context exhaustion. Local model cold-load can take tens of seconds → reuse the app's `load_timeout_ms` (separate from `wait_for_llm_ms`).

### 3.6 Privacy / network topology (adopt from 213)

`localhost` inference keeps prompts on-host; `-H 0.0.0.0` = LAN (plain HTTP); `--secure` = public HTTPS tunnel (SSE broken). The app's existing invariant (`http://localhost`/`127.0.0.1` or `https://`) already encodes "local plain-http or secure remote"; the provider must reject a plain-http **non-loopback** URL the same way `local_openai` does today. (Note: `host.docker.internal` is not in the app's allow-list — leave that to the WordPress side; the app is a native desktop binary.)

---

## 4. Industry standards & best practices the design encodes

| # | Standard | How it applies to the dictation app × Unsloth |
|---|---|---|
| 1 | **OpenAI `/v1/chat/completions` is the portability contract.** Always use the OpenAI-compatible dialect, never a bespoke protocol. | Reuse `local_openai::LocalOpenAiProvider` (the shared LM Studio/Ollama transport). No new client. |
| 2 | **Discover models, don't hard-code.** | `GET /v1/models` drives the Settings "Test connection" result; `loaded` is optional; model field is free-text. |
| 3 | **Send auth on every request including probes.** | Always send `Authorization: Bearer <key>` on `/v1/models` + `/v1/chat/completions`; store the key in the OS keychain, never in `config.json`. |
| 4 | **SSRF/egress discipline for a local server.** | Keep the existing loopback-or-https invariant; reject plain-http non-loopback; document LAN via `-H 0.0.0.0` as plain HTTP. |
| 5 | **Local inference is cold — use generous, distinct timeouts.** | Reuse `load_timeout_ms` for cold-load; `wait_for_llm_ms` bounds the whole polish; distinct errors for connection refused vs 401 vs 5xx. |
| 6 | **Non-streaming is the norm for polish; SSE is optional.** | The polish path is non-streaming. Document that `--secure` tunnels break SSE (matters only if a future streaming path is added). |
| 7 | **Never let the client enable host code execution.** | Send `enable_tools: false` on every Unsloth request; never send `enabled_tools`/`session_id`. Document `--disable-tools`. |
| 8 | **Respect model/server defaults; pass options only when specified.** | Keep the app's low temperature; send `enable_thinking: false` for polish by default (Unsloth defaults thinking **on**); don't force sampling. |
| 9 | **Privacy claims conditional on topology.** | Localhost = on-host; LAN/tunnel exposes prompts; settings copy says so. |
| 10 | **Version-sensitive beta APIs → loose parsing + contract tests.** | Tolerate `owned_by`/`loaded` absent; freeze fixtures for `/v1/models`, chat, 401; test malformed responses. |
| 11 | **Licence hygiene for external runtimes.** | HTTP-only integration; bundle no Unsloth code (Apache-2.0 vs AGPLv3 split; see 213 §2). |
| 12 | **Repo conventions.** | Follow the existing provider wrapper pattern (`lm_studio.rs`/`ollama.rs` are thin wrappers over `local_openai`), OS-keychain `SecretStore`, IPC `main_window_only`, tests, README/skill docs. |

---

## 5. How the app's provider layer works today (ground truth)

- `CleanupProvider` trait (`cleanup/providers/mod.rs`) — `id`, `model`, `warm_up`, `polish`, `summarize`, `complete`.
- `create()` builds a **ladder** (`LadderProvider`, Proposal 215) when `cleanup.provider_chain` is non-empty, else one `build_one(provider)`.
- `build_one()` matches `disabled|openai_compat|lm_studio|ollama|nvoos` → constructs a provider.
- `local_openai::LocalOpenAiProvider` owns the shared local OpenAI-compatible behaviour: URL normalisation, loopback/https invariant, optional bearer, `test_connection()` (`GET /v1/models`), timing, `warm_up`, `polish`, `summarize`, `complete`.
- `LmStudioProvider`/`OllamaProvider` are **thin wrappers**: `LocalKind` (name/id) + config → `LocalOpenAiProvider`.
- Config structs (`config.rs`): `LmStudioConfig { base_url, model, load_timeout_ms }`, `OllamaConfig {…}`.
- Secrets (`state.rs`): `KEY_LM_STUDIO_TOKEN = "lm-studio/bearer-token"`, `KEY_OLLAMA_TOKEN = "ollama/bearer-token"`; `has_*_token()`.
- IPC (`ipc.rs`): `set_lm_studio_token` / `clear_lm_studio_token` / `test_lm_studio_connection` (+ ollama twins); `StatusInfo`/`get_status` carry `lm_studio_token_stored`.
- UI (`src/views/Settings.tsx`, `src/lib/ipc.ts`): per-provider card (base URL, model, token, load timeout, Test connection).

This is why Unsloth is a **small** change: it is another "local OpenAI-compatible provider" whose only differences are **(a) required auth**, **(b) default port 8888**, **(c) `enable_tools: false` + `enable_thinking` default off**, **(d) a `sk-unsloth-…` key label**, **(e) model ids with `/` and `:`**.

---

## 6. Proposed design

### 6.1 Provider identity & config

- Provider id/slug: **`unsloth`**; label **`Unsloth (local)`** (mirrors 213's "Unsloth (Local)").
- New config struct `UnslothConfig { base_url, model, load_timeout_ms }` — default `base_url = "http://localhost:8888/v1"`, `model = ""` (empty = let the server serve its loaded/default model; `"default"` is also accepted), `load_timeout_ms = 0`.
- `CleanupConfig.provider` doc comment gains `unsloth`. `provider_chain` slots accept `id: "unsloth"` (ladder already generic).
- `SecretStore` key: **`KEY_UNSLOTH_TOKEN = "unsloth/api-key"`**; `has_unsloth_token()`; `SettingsPatch`/status flag `unsloth_token_stored` in the IPC status structs and `get_status`.

### 6.2 Provider module — `cleanup/providers/unsloth.rs`

A thin wrapper (mirrors `lm_studio.rs`):

```rust
// SPDX-License-Identifier: LicenseRef-Proprietary
use crate::cleanup::providers::local_openai::{LocalKind, LocalOpenAiProvider};
...
fn kind() -> LocalKind { LocalKind { name: "Unsloth", id: "unsloth" } }

pub struct UnslothProvider { inner: LocalOpenAiProvider }
```

- `new(config, secrets)` — read `KEY_UNSLOTH_TOKEN`; pass to `LocalOpenAiProvider::new(kind(), &config.base_url, &config.model, config.load_timeout_ms, token)`.
- `test_connection()` → `inner.test_connection()` (now needs the 401 handling; see §6.3).
- Delegate `id/model/warm_up/polish/summarize/complete`.

**Transport change (shared, additive):**

- `LocalOpenAiProvider` currently treats a missing token as "no auth" (fine for LM Studio/Ollama). Unsloth **requires** auth. Options:
  - **(D-1, recommended)** add an `auth_required: bool` field to `LocalKind`/`LocalOpenAiProvider`. When `auth_required` and the token is empty → `AppError::Auth("Unsloth requires an API key — create one in Unsloth → Settings → API and paste the sk-unsloth-… value")`. This keeps LM Studio/Ollama behaviour byte-identical (`auth_required: false`).
  - On `401/403` from any request, map to an actionable `AppError::Auth` for Unsloth (a `LocalKind` hint).
- **Safety body fields:** the request body for **Unsloth** must include `"enable_tools": false`. `openai_shape::build_chat_body*` is shared; add an optional param or a small `apply_unsloth_safety(&mut body)` step in the Unsloth wrapper (recommended: a helper in `unsloth.rs` that mutates the body — but `LocalOpenAiProvider` builds the body internally, so add an optional `extra_body: Option<Value>`/`body_hook` to `LocalOpenAiProvider`, **or** a `LocalKind.unsloth_safety: bool` that injects `enable_tools: false` + `enable_thinking: false`). **Recommended:** a `LocalKind` flag (`requires_auth`, `unsloth_safety`) keeps the diff tiny and the shared path unchanged for LM Studio/Ollama.
- `enable_thinking`: send `false` by default on the polish/summarize/complete path (Unsloth defaults **true**); expose a setting only if a user wants thinking (Phase 4 optional).

### 6.3 Security posture (app-specific)

- **Never send `enable_tools: true`, `enabled_tools`, `session_id`.** Hard-code `enable_tools: false` on every Unsloth request. No setting to turn it on (the app is not a chat/tool surface for the host).
- **Key custody:** OS keychain only (`SecretStore`), never `config.json`, never in logs, never echoed in IPC responses (only `unsloth_token_stored: bool`). Reuse `persist_secret_verified`.
- **Egress invariant:** keep `http://localhost`/`http://127.0.0.1` or `https://` (reject plain-http non-loopback).
- **Error mapping:** `401/403` → key/unauthorized; `404` → include `/v1` in the URL; connection refused/timeout → "is Unsloth running and the model loaded?"; `5xx`/`Lost connection to the model server` → reload the model; `400` → unknown model / reduce context (and surface `finish_reason: length`).
- **Model ids:** free-text, **no slug sanitisation** (ids contain `/` and `:` — e.g. `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`); preserve exact string.

### 6.4 IPC and UI

- `ipc.rs`: `set_unsloth_token`, `clear_unsloth_token`, `test_unsloth_connection` (mirror the LM Studio trio); `get_status`/`StatusInfo` add `unsloth_token_stored: bool`; `lib.rs` register the commands.
- `src/lib/ipc.ts`: `setUnslothToken`, `clearUnslothToken`, `testUnslothConnection`, `unsloth_token_stored` in `Status`.
- `src/views/Settings.tsx`: a **Unsloth (local)** card (base URL default `http://localhost:8888/v1`, model free-text with a "Test connection" that fills the recommended model, API key field, load-timeout), and add `unsloth` to the provider `<select>`s that list clean-up providers (and, if Phase 4, the VLM provider list).
- Diagnostics: show the provider, model, and last test result like LM Studio/Ollama.

### 6.5 Docs

- `examples/nvoos-dictate/README.md` — add Unsloth to the local-provider list ("LM Studio / Ollama / **Unsloth**"), the default endpoint (`:8888`), the required key, and the Qwen4-35B-A3B-GGUF example id.
- `examples/nvoos-dictate/src-tauri/README.md` (if it lists providers).
- `.agents/skills/mcp-ai-wpoos-dictation-app/SKILL.md` — the provider list under the Stage-2 section; note "Unsloth requires bearer auth + `enable_tools: false` + `enable_thinking: false`; default `:8888`".
- A short ADR **`docs/decisions/0009-unsloth-stage2-provider.md`** (Accepted) — the decision + the security default.

---

## 7. Implementation plan (phases)

### Phase 0 — contract + fixtures (0.5 day)
- Freeze mocked fixtures: `/v1/models` (loaded + unloaded + missing optional fields), chat response, `401` body, `404`, `500`, malformed JSON.
- Decide D-1 (`auth_required` / `unsloth_safety` flags on `LocalKind` vs a separate provider) — **recommend flags** (tiny, additive).
- **Exit:** decisions acknowledged; test skeletons exist.

### Phase 1 — provider + transport (1.5–2 days)
- `cleanup/providers/unsloth.rs` (thin wrapper); `config.rs::UnslothConfig`; `state.rs::KEY_UNSLOTH_TOKEN` + `has_unsloth_token()`; `build_one` arm `"unsloth"`; `CleanupConfig.provider` doc.
- `local_openai::LocalKind` gains `requires_auth: bool` + `unsloth_safety: bool` (or equivalent); inject `enable_tools: false`, `enable_thinking: false`; 401 mapping.
- Unit tests: model-strip / URL normalise; `enable_tools:false` present in payload; `auth_required` error when key empty; `/v1/models` parsed with/without `loaded`.
- **Exit:** `cargo test` green; a mocked Unsloth endpoint passes `polish`/`test_connection`.

### Phase 2 — IPC + UI (1–1.5 days)
- `ipc.rs`/`lib.rs`: `set/clear/test_unsloth_connection`, `unsloth_token_stored`; `ipc.ts` bindings; `Settings.tsx` Unsloth card + `unsloth` `<select>` options; diagnostics row.
- **Exit:** Settings can save the endpoint/key/model, Test connection reports success/401/connection-refused; UI tests pass.

### Phase 3 — docs (0.5 day)
- README + skill + ADR 0009; cross-ref Proposal 213.
- **Exit:** docs reviewed.

### Phase 4 — optional (defer)
- Unsloth as a **VLM** provider (vision polish) and in the `provider_chain` default documentation; thinking mode toggle; model-id "Fetch" button reuse (Test connection already lists models).

---

## 8. Decisions requested

| # | Decision | Recommendation |
|---|---|---|
| D-1 | Add `requires_auth`/`unsloth_safety` flags to the shared `LocalOpenAiProvider`, vs a separate Unsloth transport | **Flags** — smallest diff, LM Studio/Ollama unchanged. |
| D-2 | Default `enable_thinking` for the polish path | **`false`** (Unsloth defaults `true`; polish has a ~1.5 s budget). |
| D-3 | Make Unsloth a Stage-2 **polish** provider only, or also a **VLM** provider now? | **Polish now, VLM optional** (Phase 4). |
| D-4 | Auth-required as a hard error vs allow empty (for a bare `llama-server`) | **Hard error for `unsloth`** (the slug means Unsloth, which requires a key); bare `llama-server` remains the LM Studio provider's domain. |
| D-5 | Add Unsloth to the default provider chain? | **No** — the chain is user-configured; list it as an option only. |
| D-6 | Model-id sanitisation | **None** — free-text; ids contain `/` and `:`. |
| D-7 | Proposal index line | Add to `docs/project/proposals/README.md` when that file is next clean. |

---

## 9. Risks & mitigations

| Risk | L×I | Mitigation |
|---|---|---|
| Unsloth's API is a **beta** and evolves | M×M | Loose parsing; feature-detect optional endpoints; fixtures + contract tests; reuse 213's research. |
| `enable_tools` default on `unsloth run` | M×H | Always send `enable_tools: false`; never send `enabled_tools`/`session_id`; docs recommend `--disable-tools`. |
| Model id with `/`/`:` mangled | M×M | Free-text field, exact string; test `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`. |
| Auth misconfiguration (LM Studio has no key; Unsloth does) | M×M | `requires_auth` flag; 401 → actionable error; key in OS keychain only. |
| Cold-load timeout (GGUF load tens of seconds) | M×M | Reuse `load_timeout_ms`; distinct timeout error. |
| Duplicate maintenance vs LM Studio | L×L | Thin wrapper over `local_openai`; no forked transport. |
| Divergence from Proposal 213's contract | L×M | Share the slug, `:8888`, bearer, `enable_tools:false`, and key naming; cross-ref. |

---

## 10. Validation

- `cargo test` (unit: config, provider, payload, auth, parsing), `cargo clippy --all-targets -D warnings`, `cargo fmt --check`.
- Mocked contract tests (no live network) for `/v1/models`, chat, 401, 404, 500.
- One manual smoke against a real `unsloth run --model unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL --disable-tools` on a dev machine: Test connection → model discovered → polish text through Stage-2.
- Feature-union build unaffected (no new feature flags; the provider is always compiled, like `lm_studio`/`ollama`).

---

## 11. Sources

- **Proposal 213** — `docs/project/proposals/213-unsloth-local-provider-proposal.md` and `213-unsloth-local-provider-implementation-plan.md` (Unsloth API research, auth, `:8888`, `enable_tools`, model ids, `Qwen4-35B-A3B-GGUF`, sources list fetched 2026-12-18).
- Unsloth docs (via 213 §15): API overview (`unsloth.ai/docs/basics/api`), curl/HTTP reference, tool-calling guide, LAN, security, licensing (Apache-2.0 / AGPLv3 split), `unsloth run`.
- Comparable local-server standards: LM Studio OpenAI compat (`lmstudio.ai/docs/developer/openai-compat`), Ollama OpenAI compatibility (`docs.ollama.com/api/openai-compatibility`).
- Repo ground truth: `examples/nvoos-dictate/src-tauri/src/cleanup/providers/{mod,lm_studio,ollama,local_openai,openai_shape}.rs`, `config.rs`, `state.rs`, `ipc.rs`, `lib.rs`, `src/views/Settings.tsx`, `src/lib/ipc.ts`; Proposal 215 (Provider Ladder, §4A); ADR 0003.
```
