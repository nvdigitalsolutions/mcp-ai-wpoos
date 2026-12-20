# Proposal 215 — Resilience & Key Custody for the Gateway and the Rust Companion App (KeyKing-informed)

**Status:** Draft for review
**Author:** Engineering
**Date:** 2026-12-20
**Implementation plan:** [`215-mcp-gateway-resilience-vault-implementation-plan.md`](215-mcp-gateway-resilience-vault-implementation-plan.md) — standards baseline, per-phase file lists, test matrix, rollout/rollback
**Touches:** `addons/mcp-gateway/**` (Node), `addons/nvoos-mcp-gateway` mirror (via sync workflow), Cloudways Velocity env at `mcp.nvoos.pro`, **and** `examples/nvoos-dictate/src-tauri/**` (Rust/Tauri companion app — §4A)
**Related:** Proposal 055 (gateway), Proposal 094 (policy & quotas), Proposal 099 (OAuth 2.1 / ChatGPT connector), Proposal 206 (private plane / Tailscale·Aperture), Proposal 127 (memory layer), tracking issue #6902

---

## 1. Summary

The NV oOS MCP Gateway today is a **stateless, single-upstream-per-site** proxy: every tool name is bound to exactly one site (`site-a_create_post` → site `site-a`), and a site that fails returns a JSON-RPC `-32603` to the caller while other sites keep flowing. That design is correct for aggregation, but it means the gateway cannot **fail over**.

[KeyKing](https://github.com/Malaybhai11/keyking) (MIT, ~100★) is a *local* AI gateway for Claude Code / Codex / OpenAI-compatible apps whose two headline ideas are:

1. **Encrypted key vault** — provider keys encrypted at rest (AES-256-GCM + PBKDF2), decrypted only in memory on dispatch.
2. **Priority Ladder fallback** — ordered `(provider, model)` routes that fail over automatically on `429` / upstream errors.

Proposal 215 asks three questions:

- **Does KeyKing make sense for the NV oOS gateway?** — Yes for the *concepts*, **no for the code**. KeyKing is a Rust/Tauri desktop app for *LLM inference routing*; the NV oOS gateway is a Node/Express *MCP aggregation* service. We cannot and should not port KeyKing's implementation. What transfers is **resilience semantics** (ordered routes, health-aware failover, breaker) and **key-custody discipline** (encrypted-at-rest secrets, zeroized plaintext, rotation overlap — a discipline we have already partly adopted in `GATEWAY_PUBLIC_KEYS_PREVIOUS`).
- **What is the concrete gateway enhancement?** — Add a **Route Ladder** to the gateway: per-tool ordered candidate sites with canary/primary ordering, a circuit breaker, and a key-vault hardening pass that removes the remaining plaintext-in-env secrets from the operator surface. This directly addresses the recurring incident that dominates the gateway-ops runbook: **upstream 401s** and **site outages** (see §4).
- **Does the Rust app need the same thing?** — Yes, and it is arguably the *more natural* home for KeyKing's actual idea. `examples/nvoos-dictate` already talks to several LLM providers for Stage-2 polish but picks **one** (`settings.cleanup.provider`) with no fallback. §4A adds a `ProviderLadder` there, reusing the concepts (not the code) and respecting local-first / OS-keychain / never-block-a-paste invariants.

> **Boundary (Charter):** The *gateway* remains an **MCP gateway**, not an LLM gateway. It routes *tools/calls to sites*; it does **not** hold LLM provider keys or proxy `/v1/chat/completions`. KeyKing's LLM-provider routing is **explicitly out of scope for the gateway** (§2.3).
>
> **Second surface — the Rust companion app.** The repo also ships `examples/nvoos-dictate` (NV oOS Cognition, Tauri 2 + Rust, v0.5.0). It is the *one* place where a KeyKing-shaped LLM-provider fallback genuinely belongs, because it already talks to multiple LLM providers for Stage-2 polish (`openai_compat` | `lm_studio` | `ollama` | `nvoos`). §4A scopes the Rust enhancement: **provider failover + honest secrets**, reusing the same concepts, not the gateway's code.

---

## 2. Assessment of KeyKing — what transfers, what does not

### 2.1 What KeyKing is

| Attribute | KeyKing | NV oOS MCP Gateway | NV oOS Cognition (`nvoos-dictate`) |
|---|---|---|---|
| Language / runtime | Rust + Tauri 2 (desktop), TS SDK | Node ≥22, Express 4, cors/helmet/rate-limit | Rust 1.90 + Tauri 2 (desktop) |
| Position | Local HTTP proxy `127.0.0.1:8787` | Public HTTPS fleet endpoint `mcp.nvoos.pro` | Local desktop companion (push-to-talk, OCR, meetings) |
| What it routes | LLM **inference** (chat/responses/messages) | MCP **tool calls** to WordPress/Laravel sites | Stage-2 **polish** calls to LLM providers |
| Protocol | OpenAI Chat Completions, Responses, Anthropic Messages | MCP streamable-HTTP + JSON-RPC 2.0 | OpenAI-compatible (BYOK / LM Studio / Ollama / NV oOS) |
| Auth | Local token + encrypted vault | Static public keys, OAuth 2.1 (Auth0), Cloudflare Access | OS keychain (`SecretStore`) + per-provider keys |
| Failover | Priority Ladder (ordered provider/model, 429-triggered) | **None** — one bound site per tool | **None** — one provider (`cleanup.provider`) |
| Secret handling | AES-256-GCM vault, PBKDF2 (310k), zeroize | Keys in Velocity env vars; upstream tokens in env vars | OS keychain (Credential Manager / Keychain / Secret Service) |
| Scale / tenancy | Single-user local | Multi-tenant fleet, per-key site binding, policy + quotas | Single-user desktop, local-first (ADR 0003) |

### 2.2 What transfers — four concepts

1. **Ordered route ladder with failover.** KeyKing's Priority Ladder is an ordered list of candidates; on eligible errors (429 / upstream failure) it advances to the next. Our gateway has the exact inverse primitive already — a **site binding** — but hard-wired to one site. Adding an ordered *fallback list* behind the same binding is a small, well-scoped change.
2. **Health-aware routing + circuit breaker.** KeyKing switches *before* the first chunk reaches the client. Our `recordSiteHealth()` already tracks per-site `ok`/`error` (in `routes/mcp.js`), but it only feeds `/health`. Feeding it into routing decisions (skip a site that is tripped) closes the loop.
3. **Key custody at rest.** KeyKing stores provider keys encrypted; our operator surface still puts `NVOOS_SITE_<SLUG>_TOKEN` and `GATEWAY_PUBLIC_KEYS` in **plaintext env vars** (Velocity dashboard). The Rust app already uses the **OS keychain** (`SecretStore`), which is the desktop-correct equivalent. We should not encrypt env vars (they are already the secret store of record), but we *can* (a) stop echoing values, (b) tighten rotation, and (c) add a sealed-at-rest option for the operator plane.
4. **Explicit "why did it fail" surface.** KeyKing's demo literally shows a 429 failover. Our recurring failure is a **401** (`wp_mcp_ai_mcp_auth_required`), documented as a 5-step manual runbook. We should make that failure *self-describing* and *self-healing where safe*.

### 2.3 What does NOT transfer (explicit non-goals)

- ❌ **LLM provider proxying in the gateway** (`/v1/chat/completions`, `/v1/messages`). Out of charter *for the gateway*; the gateway is an MCP tool router. (The Rust app already owns the LLM-provider surface — §4A.)
- ❌ **A Rust/Tauri port of the gateway**. The gateway runs on Velocity as Node; the Rust app is a separate, already-existing desktop product (`nvoos-dictate`). No shared runtime.
- ❌ **Local `127.0.0.1` loopback for the gateway**. The gateway is a public fleet endpoint; the private plane is Tailscale/Aperture (Proposal 206), not loopback.
- ❌ **Provider model catalog**. KeyKing's `packages/shared-types` provider catalog is irrelevant to MCP tool routing; the Rust app already has its own four providers.
- ❌ **Session context handoffs / coding-agent CLI wrappers**. KeyKing's `keyking-claude` etc. wrappers are a client-side convenience; our clients are Claude/ChatGPT connectors and IDE MCPs.
- ❌ **A bespoke AES vault in the Rust app**. The OS keychain is strictly better for a single-user desktop; KeyKing's vault exists for a portable-export story the app does not have (§4A.5).

### 2.4 Verdict

> **KeyKing makes sense as a *design reference*, not as a dependency.** Adopt the *route-ladder* and *key-custody* patterns in **two** places: the gateway (Route Ladder, ~1 Node module + config + tests) and the Rust app (ProviderLadder, ~1 Rust module + config + tests). Neither takes a KeyKing dependency; neither port takes a KeyKing byte.

---

## 3. Problem statements (evidence from the current codebases)

### 3.1 No failover on site outage

`routes/mcp.js` → `dispatch()` → `proxyToSite()` calls **one** `slug` resolved from the tool name. `proxyToSite()` returns `-32603` on any upstream failure (`!outcome.ok`). There is no second site to try. Evidence:

- `addons/mcp-gateway/src/routes/mcp.js:401-410` — `boundSlugs` resolved, single `slug` chosen.
- `addons/mcp-gateway/src/routes/mcp.js:344-351` — single failure returns `-32603`, no retry.
- `addons/mcp-gateway/README.md` — "v1 aggregation limitation: `resources/*` and `prompts/*` use the first bound site."

Consequence: a site that is down (Cloudways 5xx, timeout, 401) takes its tools down for every key bound to it, even when a healthy mirror/candidate exists.

### 3.2 The recurring 401 is manual and opaque

The gateway-ops runbook dedicates an entire section to the "upstream 401 playbook": `tools/list` degrades to `_meta.gateway.errors.<slug>: "upstream error (401)"`, and an operator must curl the site, re-mint the operator token in WP admin, update `NVOOS_SITE_<SLUG>_TOKEN` in Velocity, and verify. Every step is manual.

### 3.3 Operator surface holds plaintext secrets

- `GATEWAY_PUBLIC_KEYS`, `NVOOS_SITE_<SLUG>_TOKEN`, `GATEWAY_ADMIN_TOKEN`, `AUDIT_SINK_SECRET` live as plaintext env on Velocity. (Acceptable as the secret store of record — but the *admin* read paths must never echo them, and the `GATEWAY_ADMIN_TOKEN` in particular is a static bearer with no rotation.)
- `GET /health/full` already returns host-only URLs and bindings; `velocity_env_vars_list` "returns values, so treat the output as secret" (runbook §Deploy verification). There is no **redaction layer** in the gateway itself.

### 3.4 No route-level observability for routing decisions

`recordSiteHealth()` records `ok`/`error` but is not consumed by dispatch. There is no breaker state, no "why did this tool call pick site X" trace, and no per-tool route surface in `/admin/catalog`.

### 3.5 The Rust companion app has the same gap (one provider, no failover)

`examples/nvoos-dictate` selects exactly one Stage-2 provider (`settings.cleanup.provider`) via `cleanup/providers/mod.rs::create()`. Rejections/429/5xx from the chosen provider fall through to **Stage-1 text** with no attempt at a second provider. Evidence: `cleanup/providers/mod.rs:78-104` (single `Box<dyn CleanupProvider>`), `cleanup/providers/openai_compat.rs:48-58` (single POST, non-2xx → `AppError`), `config.rs:225-244` (`CleanupConfig` has no ladder).

---

## 4. Proposed design — "Route Ladder + Key Custody" (gateway)

### 4.1 Route Ladder (core)

Introduce an **ordered candidate list** per tool pattern. The first healthy candidate is used; on an *eligible* failure the gateway advances to the next candidate **within the same JSON-RPC request** (before responding to the client).

Config (env, mirrors `TOOL_QUOTAS` grammar for operator familiarity):

```env
# pattern => ordered candidates, first healthy wins
# separator: '>' between candidates, ',' between rules, ';' between blocks
GATEWAY_ROUTE_LADDER=deep_research:site-a>site-b>site-c,get_environment_status:site-a>site-b
```

Semantics:

- **Pattern matching** reuses the `TOOL_QUOTAS` most-specific-pattern rule (glob on bare tool name; `woo_*` etc.).
- **Eligible failover** (KeyKing's "eligible 429" analogue): `429`, `502`, `503`, `504`, transport timeout, **and** upstream `401` *when* the candidate list explicitly declares an alternative (a 401 is a credential fault on *that* site; another site may be healthy). Non-eligible: `400`, `403` (policy deny — never fail over; we must not bypass our own policy), `-32001`/`-32002` (policy effects).
- **Candidate eligibility** is still constrained by the key's binding: a candidate is only tried if it is in the key's `GATEWAY_PUBLIC_KEYS` scope *and* passes policy for that key. A ladder can never widen a key's reach; it can only pick among candidates the key already reaches. (This satisfies the gateway's "can only tighten, never weaken" invariant.)
- **Attempt budget**: at most `GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS` (default 3), total wall-clock bounded by `UPSTREAM_TOOL_TIMEOUT_MS`.
- **Result metadata**: the response gains `_meta.gateway.route = { requested, used, attempts: [{slug, status}], failover: true|false }`, and the trace (`traceparent`) is preserved across attempts.

### 4.2 Circuit breaker (health-aware)

Consume the existing `recordSiteHealth()` signal:

- Per-site breaker state: `closed` → `open` after `N` consecutive eligible failures (default 5) within a window; `open` → `half-open` after a cooldown (default 30s); `half-open` admits one probe then re-trips or closes.
- `open` sites are **skipped** by the ladder (not attempted) and flagged in `tools/list` `_meta.gateway.errors` as `circuit_open` (distinct from a live 401).
- State is **in-memory, per-process** (stateless gateway; resets on restart). Documented explicitly — no shared Redis dependency in Phases 1–2; Phase 3 can move state to the audit sink / a small KV if multi-instance is needed.
- `/health` (public) reflects breaker state in the existing per-site registry summary without leaking host internals.

### 4.3 Self-describing auth failures + safe self-heal hooks

- Tag upstream 401 bodies matching `wp_mcp_ai_mcp_auth_required` as a structured `_meta.gateway.errors.<slug> = "operator_token_stale"` (vs generic `upstream error (401)`). This is the runbook's step 1, automated in the response.
- Emit an **audit event** (`auth_expired`) to the existing HMAC audit sink so an operator dashboard / alert fires without polling.
- **Do not auto-mint tokens.** Token minting is a privileged WP-admin action on the target site; the gateway must never write credentials. (Optional Phase 4: an operator-triggered "re-mint hint" in `/admin` that surfaces the WP admin deep link — still human-in-the-loop.)

### 4.4 Key custody hardening (from KeyKing's vault discipline)

We are **not** building a Tauri vault. The env vars are the secret store of record. But we apply the *discipline*:

- **Redaction layer**: `GET /health/full`, `/admin/policy`, `/admin/catalog`, and all logs run every secret through a single `redact()` helper (labels / `k_<digest>` fingerprints only — already the rule for gateway-ops keys — extend it to upstream tokens, admin token, audit secret).
- **Rotation overlap for the admin token**: `GATEWAY_ADMIN_TOKEN_PREVIOUS` (same pattern as `GATEWAY_PUBLIC_KEYS_PREVIOUS`), accepted once with a warning.
- **Secret-at-rest option for the operator plane (opt-in Phase 3)**: if `GATEWAY_VAULT_KEY` is set, the gateway encrypts a small **local** operator-state file (breaker state + last-known rotation timestamps) with AES-256-GCM; the env vars themselves stay as-is (encrypting env vars is theatre — they are already the store). This is the only genuinely KeyKing-shaped piece, and it is deliberately small.
- **Zeroization**: never hold a decrypted secret longer than the `callUpstream` call scope; avoid pasting tokens into error strings (`callUpstream` already returns `{ok,status,error}` without the token — keep it so and add a test).

### 4.5 Out-of-charter guard (explicit)

No `/v1/*` LLM routes. The proposal file itself records this to prevent scope creep: any future "LLM gateway" proposal is a separate numbered proposal and would live in a different module.

---

## 4A. The Rust app — `examples/nvoos-dictate` (NV oOS Cognition)

### 4A.1 What it is today

| Attribute | Value |
|---|---|
| Crate | `nvoos-dictate` (Rust 1.90, Tauri 2, Tauri plugins: global-shortcut, single-instance, updater, opener, dialog) |
| Role | Local-first push-to-talk dictation, screen OCR, meeting transcription, browser agent, capture studio |
| STT engines | `parakeet`, `fastconformer` (sherpa-onnx), `whisper` (whisper-rs), `moonshine`, `silero-vad` (ort), embedded remote fallback |
| Stage-2 polish providers | `openai_compat` (BYOK), `lm_studio`, `ollama`, `nvoos` (hosted) — selected **one at a time** by `settings.cleanup.provider` |
| Secrets | `SecretStore` trait → `OsKeyringStore` (keyring crate; Windows Credential Manager / macOS Keychain / Linux Secret Service) + `InMemorySecretStore` for tests |
| MCP | `rmcp` 3.5 stdio server (`mcp` feature) exposing `dictate`, `get_dictation_history`, `get_dictionary`, `transcribe_meeting` |
| Failure behaviour | `cleanup::providers::create()` → **one** `Box<dyn CleanupProvider>`; a failed polish returns `AppError`, the controller falls back to **Stage-1 text** (never blocks a paste) |

### 4A.2 The gap (same shape as the gateway's)

`cleanup/providers/mod.rs::create()` picks **exactly one** provider by `settings.cleanup.provider`. There is no fallback *between* providers, no retry, no circuit breaker, no provider health. Evidence:

- `cleanup/providers/mod.rs:78-104` — `match settings.cleanup.provider { "openai_compat" => …, "lm_studio" => …, "ollama" => …, "nvoos" => … }` — single `Box<dyn CleanupProvider>`.
- `cleanup/providers/openai_compat.rs:48-58` — `polish()` does a single POST and maps any non-2xx to `AppError::Other("provider returned HTTP {}")`. No 429 handling, no retry, no alternate provider.
- `config.rs:225-244` — `CleanupConfig` has `provider: String`, `polish_enabled`, `wait_for_llm_ms`, `replace_on_completion` — no ladder, no per-provider health.
- `openai_compat.rs:20-27` — the API key is read from `secrets` and baked into `default_headers` at construction; the header is marked `sensitive(true)` (good) — but a provider swapped at runtime would need a rebuilt client.

Consequence: when the configured provider is rate-limited (`429`), offline, or returns 5xx, the user silently gets **Stage-1 raw text** — the polish they enabled never arrives, with no hint that a healthy provider exists.

### 4A.3 Proposal for the Rust app — a `ProviderLadder`

Mirror the gateway's Route Ladder (§4.1), sized for a desktop app:

- **Ordered provider chain**, configured in `CleanupConfig` as `provider_chain: Vec<ProviderEntry>` (e.g. `[lm_studio, ollama, nvoos, openai_compat]`), superseding the single `provider: String` (kept as a legacy alias).
- **Eligible failover**: `429`, `5xx`, connect/timeout errors; **never** on a 401/403 (credential/policy fault — surface it instead of silently hopping) and **never** on a `local provider unreachable` (LM Studio/Ollama down means the model is not loaded — surface a "start LM Studio" hint, do not hop silently).
- **Local-first ordering** (the app's ADR 0003): local providers stay at the front of the chain; a remote provider only joins the chain when the user has explicitly enabled it (BYOK consent). Failover never *creates* a remote path the user did not configure.
- **Latency budget**: the existing `wait_for_llm_ms` (default 1500ms) is the **total** ladder budget — once spent, return Stage-1 text immediately (decision record 0001). A second candidate is only tried if the remaining budget allows.
- **Circuit breaker**: per-provider breaker (same shape as §4.2), persisted in the app's SQLite state so it survives restart; `open` providers are skipped and shown as "cooling down" in Settings.
- **Observability**: `PolishMeta.provider` already carries which provider answered — extend with `attempts` and `failover: bool` so the transcript archive records the switch (the field exists for "observability for model tuning").

### 4A.4 Secrets — the part KeyKing genuinely influences

The app already does the right thing (`SecretStore` → OS keychain, header marked `sensitive(true)`); it does **not** need a KeyKing-style AES vault. The gaps to close are small:

- **No plaintext in config**: verify every provider reads its key through `SecretStore` (not `settings.*.api_key`) and add a lint/test that fails if a key field appears in the serialized `Settings` JSON.
- **Header rebuild on provider swap**: `openai_compat.rs:31-40` builds the `reqwest::Client` with the auth header at construction; the ladder's candidate factory must build a per-provider client lazily, and drop it (zeroize) when the candidate is abandoned. The key must never be cloned into `PolishMeta` or an error string — add a test.
- **Keychain failure path**: `keyring` read failure currently returns `AppError::Keyring`; the ladder should treat a *keychain* error as non-eligible (do not fail over across a broken keychain — every provider would fail the same way) and surface it once.

### 4A.5 What the Rust app must NOT adopt

- ❌ No Rust port of the gateway's Node code, and no shared MCP transport changes. The `rmcp` stdio server surface (`dictate`, `get_dictation_history`, `get_dictionary`, `transcribe_meeting`) is unrelated to provider routing.
- ❌ No LLM provider *catalog* beyond the four already present.
- ❌ No desktop vault re-implementation — the OS keychain is strictly better than a bespoke vault on a single-user desktop; KeyKing's AES vault exists because it is a *portable* export story, which this app does not have.
- ❌ No change to the "never block a paste" invariant: the ladder still falls back to Stage-1 text when the budget is exhausted; it only adds *which* provider answers.

### 4A.6 Rust phasing

| Phase | Scope | Est. | Exit criteria |
|---|---|---|---|
| **R0 — Design freeze** | `ProviderEntry` schema, legacy `provider` alias, budget semantics vs `wait_for_llm_ms` | 0.5d | This proposal + one issue |
| **R1 — ProviderLadder** | `cleanup/providers/ladder.rs` (or a `LadderProvider` implementing `CleanupProvider`), config migration, `PolishMeta` attempts | 2d | Unit tests with a mock provider chain: 429 → next; 401 → no hop; budget exhaustion → Stage-1; legacy `provider` still builds |
| **R2 — Breaker in SQLite** | per-provider breaker persisted in the existing DB, Settings "cooling down" state | 1d | Survives restart; skips open provider; `check` green on Windows/MSVC (reference gate) |
| **R3 — Secrets audit** | no key in serialized settings; per-candidate client; keychain-error non-eligibility test | 0.5d | `cargo test` + gate matrix unchanged; no `settings.json` diff contains a key |

Rust total ~4d across 3 independently shippable phases. `cargo test` and the existing gate matrix (parakeet/whisper/mcp feature builds) must stay green; `default` features must still compile without any new dependency (no new crates needed — `reqwest`, `serde`, `rusqlite` already present).

---

## 5. Env / config contract (additive, fail-closed)

### 5.1 Gateway (Node) — new env vars

| Variable | Required | Default | Purpose |
|---|---|---|---|
| `GATEWAY_ROUTE_LADDER` | no | — | `pattern:slug>slug,pattern:slug>slug` ordered candidates |
| `GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS` | no | `3` | Max candidates tried per call |
| `GATEWAY_BREAKER_THRESHOLD` | no | `5` | Consecutive eligible failures to open |
| `GATEWAY_BREAKER_COOLDOWN_MS` | no | `30000` | Open → half-open cooldown |
| `GATEWAY_ADMIN_TOKEN_PREVIOUS` | no | — | Rotation overlap (warn once) |
| `GATEWAY_VAULT_KEY` | no | — | Opt-in local state-at-rest encryption |

All new vars are **additive**; unset = current behavior (no ladder, no breaker). Boot validation: a ladder referencing an unconfigured slug is a **warning**, never fatal (same direction as `PUBLIC_SITE_SLUGS` typos — hiding/losing a candidate is safe; killing the fleet is not).

### 5.2 Rust app (`nvoos-dictate`) — new config fields

| Field | Required | Default | Purpose |
|---|---|---|---|
| `cleanup.provider_chain` | no | derived from `cleanup.provider` | Ordered `Vec<ProviderEntry>` (`{id, model?}`) — e.g. `lm_studio`, `ollama`, `nvoos`, `openai_compat` |
| `cleanup.provider` | no | `disabled` | **Legacy alias**: when `provider_chain` is absent, builds a one-entry chain |
| `cleanup.provider_breaker` | no | enabled | Per-provider breaker thresholds (mirrors §4.2 defaults) |
| `cleanup.wait_for_llm_ms` | no | `1500` | Unchanged — **total** ladder budget, not per-provider |

Migration: an existing settings file with `provider: "openai_compat"` continues to work (one-entry chain). No new crate; `serde` + `rusqlite` already present.

---

## 6. Phasing

| Phase | Scope | Est. | Exit criteria |
|---|---|---|---|
| **0 — Design freeze** | Confirm eligible-error matrix, `_meta.gateway.route` shape, breaker defaults | 0.5d | This proposal + one issue per phase |
| **1 — Route Ladder** | `src/routing/ladder.js` + dispatch wiring + `_meta.gateway.route` + tests | 2d | Unit tests: failover on 429/5xx/timeout; **no** failover on 403 policy; binding constraint enforced; existing mcp.test.js green |
| **2 — Circuit breaker** | `src/routing/breaker.js`, health integration, `circuit_open` error tag, `/health` summary | 1.5d | Trips at threshold, half-open probe, skips open site, resets on restart; health test |
| **3 — Key custody** | `redact()` helper, admin-token rotation overlap, structured `operator_token_stale`, audit `auth_expired` | 1.5d | No secret in any response/log (snapshot test); runbook step 1 automated |
| **4 — Opt-in vault state + operator hint** | AES-GCM local state file, `/admin` re-mint hint (human-in-the-loop) | 1d | Only active when `GATEWAY_VAULT_KEY` set; default unchanged |

Total ~6.5 engineering days across 5 phases, each independently shippable via the existing sync workflow (`sync-mcp-gateway.yml`) and console redeploy.

> **Rust surface (NV oOS Cognition):** see §4A.6 — R0–R3, ~4 engineering days, independently shippable in the `nvoos-dictate` crate. **Combined total: ~10.5 engineering days** across two disjoint codebases.

---

## 7. Testing & validation

- **Unit** (`node --test src/**/*.test.js`): ladder ordering, pattern specificity (mirror `mcp-quota.test.js`), eligible vs ineligible errors, binding constraint, breaker state machine.
- **Integration** (`mcp.test.js` style, `test-server.js` upstreams): a two-site fixture where site A 503s and site B serves the call; assert `_meta.gateway.route.failover === true` and the JSON-RPC `result` is unchanged.
- **Regression**: existing `mcp.test.js`, `mcp-dryrun.test.js`, `mcp-quota.test.js`, `mcp-policy.test.js` must stay green — ladder defaults to off.
- **Security**: token never appears in `/health/full`, `/admin/*`, logs, or `_meta`; `redact()` snapshot test.
- **Live (Velocity)**: deploy verification ladder from the gateway-ops skill — `/health` `version` == `package.json`, `uptime` reset check, one `tools/call` per ladder candidate.
- **Rust (`cargo test` + the gate matrix)**: `ProviderLadder` with mock providers — 429 → next, 401 → no hop, budget exhaustion → Stage-1, legacy `provider` alias still builds; breaker persists in SQLite; no key in serialized `Settings`; default features still compile with no new crate.

---

## 8. Risks & mitigations

| Risk | Mitigation |
|---|---|
| Ladder widens a key's reach | Candidates constrained to the key's `GATEWAY_PUBLIC_KEYS` binding **and** policy; never try an unbound site |
| Failover bypasses a policy deny | `403` / `-32001` / `-32002` are **non-eligible**; a deny is final for the call |
| Failover masks a real outage | `_meta.gateway.route.failover=true` + audit event + breaker state visible in `/health`; silent-masking is explicitly rejected |
| Breaker state lost on restart / multi-instance | In-memory by design in P1–2; documented; P4 opt-in vault or KV if multi-instance becomes real |
| Scope creep toward "LLM gateway" | §4.5 charter guard; out-of-scope list in §2.3 |
| Env-var secret handling is already the weak point | Redaction + rotation overlap in P3; note that env encryption is not claimed as a fix |
| Rust ladder breaks the "never block a paste" invariant | Total budget = existing `wait_for_llm_ms`; exhausted budget returns Stage-1 text immediately; failover picks *which* provider answers, never *whether* the paste happens |
| Rust ladder adds a remote path the user did not consent to | Local-first ordering; a remote provider joins the chain only when the user has explicitly enabled it (BYOK); failover never fabricates a candidate |

---

## 9. Definition of done

**Gateway (Node)**

- [ ] `GATEWAY_ROUTE_LADDER` documented in `addons/mcp-gateway/README.md` config table + example
- [ ] Route Ladder + breaker + redaction shipped behind env flags, defaults off
- [ ] `mcp*.test.js` + new routing tests green; `npm run check:tool-names` clean
- [ ] Version bumped (`package.json` + `VERSION` in `src/index.js`), `/health` verified on Velocity
- [ ] Gateway-ops skill updated: 401 playbook step 1 now reads `_meta.gateway.errors` → `operator_token_stale`; ladder/breaker env documented
- [ ] Mirror `nvoos-mcp-gateway` synced via workflow; console redeploy confirmed

**Rust app (`examples/nvoos-dictate`)**

- [ ] `provider_chain` schema + legacy `provider` alias documented in the dictation-app skill and `config.rs`
- [ ] `ProviderLadder` shipped behind the existing config, default = single provider (behaviour unchanged)
- [ ] `cargo test` green; the reference gate matrix (parakeet / whisper / mcp builds) unchanged
- [ ] `PolishMeta.attempts` / `failover` recorded in the transcript archive
- [ ] No key in serialized `Settings`; keychain-error treated as non-eligible

---

## 10. Open questions

1. Should the gateway ladder be **per-tool** only, or also **per-site fallback for `resources/*` / `prompts/*`** (currently first-set)? (Proposal: per-tool in P1; resources/prompts deferred.)
2. Is **401 failover** acceptable by default, or opt-in per rule? (Proposal: opt-in — a 401 usually means the *key* is stale fleet-wide, not just one site; failover should be explicit.)
3. Breaker state sharing across instances — needed now? (Proposal: no; design for it, don't build it.)
4. Should `GET /admin/catalog` expose the resolved ladder per tool for operators? (Proposal: yes, read-only, P2.)
5. **Rust:** should the provider chain be user-editable in Settings (drag-to-reorder) in R1, or config-file only first? (Proposal: config-first, UI in R2 alongside breaker state.)
6. **Rust:** should a remote provider ever sit *before* a local one, or is local-first strictly enforced? (Proposal: strictly local-first unless the user explicitly reorders — the app's ADR 0003 is local-first.)

---

## Appendix A — KeyKing reference map

| KeyKing feature | Gateway equivalent | Rust app equivalent | Disposition |
|---|---|---|---|
| Encrypted local vault (AES-256-GCM/PBKDF2) | Velocity env vars (secret store) | OS keychain (`SecretStore`) | **Adopt discipline only** — redaction + rotation overlap in gateway; keychain already right in Rust; no bespoke vault |
| Priority Ladder failover | single site binding | single `cleanup.provider` | **Adopt in both** → Route Ladder §4.1 (gateway), ProviderLadder §4A.3 (Rust) |
| 429-triggered routing | no failover | no failover | **Adopt** eligible-error matrix (§4.1 / §4A.3) |
| Coding-agent CLI wrappers | MCP connectors / IDE MCPs | MCP stdio (`rmcp`) | **Skip** (client-side; unrelated to routing) |
| Provider catalog | N/A | four providers already | **Skip** |
| `/v1/chat/completions`, `/v1/responses`, `/v1/messages` | MCP JSON-RPC | OpenAI-compatible polish calls | **Skip for gateway** (out of charter); **already owned by Rust app** — not a KeyKing feature to port |
| Session handoffs | N/A | transcript archive | **Skip** |

## Appendix B — Related proposals

- **055** — NV oOS MCP Gateway (origin)
- **094** — MCP Gateway Policy & Governance (quota/policy grammar reused for `TOOL_QUOTAS`→`GATEWAY_ROUTE_LADDER` pattern semantics)
- **099** — OAuth 2.1 / ChatGPT connector (auth source that shares the eligibility rules)
- **127** — Cognition memory layer (the Rust app's SQLite state that would host the provider breaker)
- **206** — Private plane / Tailscale·Aperture (separate identity source; not touched)
