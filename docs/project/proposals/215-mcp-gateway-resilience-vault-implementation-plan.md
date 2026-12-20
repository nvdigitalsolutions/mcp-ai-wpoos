# Proposal 215 — Implementation Plan (Resilience & Key Custody, Gateway + Rust App)

**Status:** Implemented (2026-12-20) — gateway 0.6.0, Rust ladder shipped
**Pairs with:** [`215-mcp-gateway-resilience-vault-proposal.md`](215-mcp-gateway-resilience-vault-proposal.md)
**Date:** 2026-12-20

> **Implementation status.** Phases G1-0…G1-4 and R0–R3 are implemented and green:
> gateway 247/247 `node --test src/**/*.test.js`, Rust 293/293 `cargo test --lib`,
> `cargo clippy --lib` clean, CI syntax gate clean. See §8 for the shipped checklist.
> Two plan deltas were taken during implementation (both in favour of the
> idempotency rule):
>   1. `callUpstream.started` now means "a successful JSON-RPC result was
>      returned" (not merely "a body arrived") — a 5xx error envelope is not
>      proof of execution, so a 502/503 JSON error still fails over while a
>      returned `result` never replays.
>   2. `GATEWAY_RETRY_SAFE_TOOLS` is now wired into `isEligible`: an
>      allowlisted tool may fail over on any non-policy failure even when a
>      result was surfaced (an idempotent read replay is safe); policy effects
>      (`-32001`/`-32002`) remain terminal. Default (no allowlist) is unchanged.
>   3. (2026-12-20 follow-up) `ProviderEntry.model` is now **applied** in
>      `cleanup/providers/mod.rs::build_one()` — a per-slot override of the
>      provider's configured model (`lm_studio`/`ollama`/`openai_compat`
>      `model`; `nvoos` `polish_model`), blank = keep configured. A trait
>      `CleanupProvider::model()` accessor was added for diagnostics and the
>      override tests, and `polish_summary()` now renders a configured
>      `provider_chain` as `a → b → c`. Rust 297/297 tests.

**Scope:** two disjoint codebases, one design language.

| Surface | Path | Manifest | Test runner |
|---|---|---|---|
| **G1 — NV oOS MCP Gateway** (Node) | `addons/mcp-gateway/` | `package.json` v0.5.1 | `node --test src/**/*.test.js` |
| **G2 — NV oOS Cognition** (Rust/Tauri) | `examples/nvoos-dictate/src-tauri/` | `Cargo.toml` v0.5.0 | `cargo test` + feature gate matrix |

No phase in G1 depends on G2, or vice versa. Both are additive and default-off.

> **Standards and practices this plan is grounded in.** Every design decision below cites a normative source or an established implementation. The citations are in §1 so the rest of the plan can refer to rules by name.

---

## 1. Standards baseline (what the plan is built on)

### 1.1 Error classification (the eligible-error matrix)

| Source | Rule adopted |
|---|---|
| **RFC 9110 §15.5.2** (401) | 401 means the request *lacks valid authentication credentials*. It is a **caller/credential** fault, not a transient upstream fault. → **Non-eligible by default.** Adopt only as an explicit per-rule opt-in (§3.4). |
| **RFC 9110 §15.5.4** (403) | 403 means the server *understood and refuses*. Never retry: retrying a refused request is a security anti-pattern. → **Non-eligible, terminal.** Also covers our policy effects `-32001`/`-32002`. |
| **RFC 9110 §15.5.9** (408) / §15.6.4 (503) / §15.6.5 (504) | Transient upstream unavailability. → **Eligible.** |
| **RFC 9110 §10.2.3** (`Retry-After`) | When an upstream sends `Retry-After`, honour it: no retry before the delay. → **Eligible**, but gate the candidate list on the delay. |
| **RFC 9110 §9.2.2** (idempotency) | "A client SHOULD NOT automatically retry a request with a non-idempotent method." MCP `tools/call` is **not idempotent in general** — the router cannot assume it. → Failover is allowed **only** when the tool is safe to re-dispatch: either (a) the tool declares `readOnlyHint: true` / is on the configured safe list, or (b) the upstream failed **before** any response body was received (connection refused, 408, 502/503/504, timeout with zero bytes). A failure *after* the upstream started executing is **not** safe to replay. This is the single most important rule in the plan and it is easy to get wrong. |
| **RFC 9110 §15.6.3** (502) | Gateway received an invalid response from upstream → **eligible** only if no response bytes were surfaced (same rule as above). |

**Non-eligible, always terminal:** `400`, `401` (unless opted in), `403`, `404`, `405`, `409`, `413`, `415`, `422`, `-32600`, `-32601`, `-32602`, `-32000`..`-32099`, and any failure after a response body began. *(The gateway is stateless — no SSE — so "body began" is a single JSON-RPC envelope; in G1 the test is `responsesStarted === false`.)*

### 1.2 Retry / backoff

| Source | Rule adopted |
|---|---|
| **AWS Architecture Blog — "Exponential Backoff and Jitter"** (Marc Brooker) | Exponential backoff **with jitter** (full jitter recommended) when a candidate itself is rate-limited and *retried on the same candidate*. Within a single client request we **fail over to a different candidate first**; a same-candidate retry is a bounded no-op fallback. |
| **Google SRE Book ch. 22** (handling overload) | Do not retry elsewhere at higher volume than the original. → The ladder has a hard **attempt budget** and never fans out; one in-flight request at a time. |
| **RFC 9110 §10.2.3** | `Retry-After` exceeds the request's remaining budget → stop the ladder, return the last error (with `retry_after_seconds`), do not sleep past the client's deadline. |
| **Netflix Hystrix / resilience4j** (industry de-facto) | Standard circuit-breaker state machine: `CLOSED → OPEN` after `failureThreshold` within a sliding window; `OPEN → HALF_OPEN` after `cooldown`; `HALF_OPEN` admits a single probe; close on probe success, re-open on failure. Per-key isolation (here: per-site, per-provider) so one poisoned endpoint cannot starve the fleet. |

### 1.3 Timeouts

- **Per-attempt timeout** = remaining budget (not a fresh full timeout per attempt). The wall-clock deadline is `min(UPSTREAM_TOOL_TIMEOUT_MS, remaining request budget)`.
- **Deadline propagation** — the gateway is the middle of a chain. The total budget must be computed once at request entry and decremented per attempt. This mirrors `context.Context` deadline semantics (Go) / `AbortSignal.timeout` semantics (Node's `fetch`).
- **No unbounded fetch.** The existing `AbortSignal.timeout(timeoutMs)` in `src/utils/upstream.js:36` is the right primitive; the ladder must pass the *remaining* budget, not the configured ceiling.

### 1.4 Observability

| Source | Rule adopted |
|---|---|
| **W3C Trace Context** (Trace Context v1) | `traceparent` is already generated and propagated (`src/trace/context.js`). Ladder attempts must **carry the same trace id** across candidates and emit `retry_count` / `attempt` as span attributes so a trace shows the failover. |
| **OpenTelemetry semantic conventions — HTTP client spans** | Record `http.response.status_code`, `http.request.method`, `server.address` per attempt; never record credentials. |
| **RFC 6919 / W3C Trace Context §3.2.1** | One `traceparent` per *logical* request. Do **not** mint a fresh trace per attempt — the whole point is to correlate the retry. |
| **OpenTelemetry error span convention** | A failed attempt that is retried is **not** an error span; mark it with `otel.status_code=UNSET` + attribute `gateway.retry.reason`. Only the final exhaust is an error span. |

### 1.5 Rate-limit signalling

- The gateway already emits **RFC 9558 (`RateLimit-*`)** headers (per the gateway README / 0.2.0 fingerprints). Preserve them on every response, including failover responses; a failover does **not** consume a quota (the quota is applied per logical `tools/call`, once).
- `Retry-After` from an upstream is translated into the gateway's `RateLimit-Reset` / error `data.retry_after_seconds`, not forwarded verbatim (agent clients treat it inconsistently).

### 1.6 Security of secrets

- **OWASP ASVS v4.0 §2.1 / §2.4** (credential handling, secret storage): secrets must not be echoed in responses or logs. → `redact()` is a default-reject allowlist, not a blocklist.
- **OWASP Secrets Management Cheat Sheet**: rotation must support overlap (`*_PREVIOUS`) and revoke on schedule.
- **NIST SP 800-63B §5.1.1.2** (verifier): never log the credential; log a stable non-reversible identifier. The gateway already logs `GATEWAY_KEY_LABELS` / `k_<digest>` — extend the same rule to `GATEWAY_ADMIN_TOKEN` and `NVOOS_SITE_*_TOKEN`.
- **RFC 6750 §2.1 (Bearer)**: tokens in headers only; never in URL query strings. Verify the ladder never puts an upstream token in a URL.

### 1.7 Failover in the wild — how comparable systems do it

| System | Pattern | What we take |
|---|---|---|
| **LiteLLM Router** | ordered provider list, `fallbacks`, `context_window_fallbacks`, `num_retries` per deployment, cooldown on failure | Per-candidate cooldown, ordered list, explicit error-type matching. |
| **Portkey / OpenRouter gateways** | provider preference + `Retry-After`-aware refusals; "fallback on 429/5xx only" | Restrict failover to transient classes. |
| **Envoy / NGINX `upstream`** | `max_fails` + `fail_timeout`; `next_upstream` on `error timeout` | The classic `max_fails/fail_timeout` is the circuit breaker in disguise; do not fail over on `4xx`. |
| **Cloudflare / AWS ALB health checks** | passive health + active probes | We add a **passive** breaker only; active probing is Phase 4+ and must not create cost. |
| **KeyKing Priority Ladder** (the reference repo) | ordered `(provider, model)`, failover before first chunk | The *idea* of an ordered ladder. Not the 429-only trigger and not the portable vault. |

### 1.8 MCP-specific constraints (this repo's own contract)

- **MCP tool-name grammar** forbids `.`; the gateway uses `_` (`README.md` §Tool namespacing). A ladder must resolve the *bare* tool name for pattern matching and **reaquire** the slug to build the prefixed name for the chosen candidate.
- **Stateless transport** (gateway README §Behavior): no sessions, no SSE. So "attempt A was cancelled after the client got bytes" is **not** a retryable state — G1 has no partial-response case. G2's provider is a single blocking HTTP POST too.
- **`tools/list` degrades gracefully**: a tripped site is reported in `_meta.gateway.errors` with `circuit_open`, never dropped silently.
- **Policy "only tightens"** (Proposal 094): a ladder may pick among candidates the key is already allowed to reach; it must never *add* a candidate the key is not bound to.

### 1.9 Asynchronous vs synchronous boundary (important for the Rust side)

- `CleanupProvider` is an `async_trait` (G2 `cleanup/providers/mod.rs:46`). A `LadderProvider` must implement `polish`/`summarize`/`complete` with the **same** signatures and return `AppResult`, so the dictation controller's existing `Stage-1` fallback is preserved (`cleanup/providers/mod.rs:5` — "the dictation controller always falls back to Stage-1 text, so a provider can never block a paste").
- **Budget semantics:** `wait_for_llm_ms` (default `1500`) is the **total** budget for the whole ladder, per `config.rs:233-237` and decision record 0001. The ladder must not multiply it by the chain length.
- **No new dependency:** `reqwest`, `serde`, `rusqlite`, `sha2`, `hex`, `base64` are already in `Cargo.toml`; the breaker store uses the existing `rusqlite` DB.

---

## 2. Architecture

### 2.1 Gateway (G1) — module map

```
addons/mcp-gateway/src/
├─ routing/                      ← NEW
│  ├─ ladder.js                  resolveCandidates(ctx, toolName) → ordered [{slug, prefixed}]
│  ├─ eligible.js                isEligible(status, {started, error, rule}) → boolean
│  ├─ breaker.js                 createBreakerStore(), record(site, ok, status), state(site)
│  └─ budget.js                  createDeadline(ms) → { remaining(), expired() }
├─ utils/
│  ├─ upstream.js                (extend) callUpstream returns { ok, status, data, error, ms, started }
│  └─ redact.js                  ← NEW: redact(value) — default-reject allowlist
├─ routes/mcp.js                 (extend) dispatch → ladder loop; _meta.gateway.route
├─ routes/health.js              (extend) breaker summary in per-site registry
├─ admin/router.js               (extend) GET /admin/route — resolved ladder per tool
└─ utils/config.js               (extend) parse GATEWAY_ROUTE_LADDER / breaker env
```

**Design rules**

- `ladder.js` is **pure**: takes the resolved candidates + a `probe(slug)` function and yields decisions. No fetch, no timers — unit-testable without a network.
- `eligible.js` is a single switch table with named constants; adding a status code is a one-line change with a test.
- `breaker.js` is an in-memory `Map<site, {state, failures, openedAt, lastProbe}>`; injectable clock (`now()`) for deterministic tests.
- `routes/mcp.js` keeps its current `proxyToSite`; the ladder calls it as the probe. **No behavior change** when `GATEWAY_ROUTE_LADDER` is unset.
- Every attempt records a `site_attempt` event to the existing audit sink (`src/audit/sink.js`) with `{ site, status, ms, eligible }`.

### 2.2 Rust (G2) — module map

```
examples/nvoos-dictate/src-tauri/src/cleanup/providers/
├─ mod.rs                (extend) create() → if provider_chain set, LadderProvider else current single
├─ ladder.rs             ← NEW: struct LadderProvider { chain: Vec<Arc<dyn CleanupProvider>>, breaker }
├─ breaker.rs            ← NEW: per-provider breaker persisted in SQLite
└─ keys.rs               (audit) ensure SecretStore-only access, no key in serialized Settings
```

**Design rules**

- `LadderProvider` implements `CleanupProvider` (`mod.rs:46`), delegating `id()` → `"ladder"`, and for each method tries candidates in order until one succeeds or the budget expires.
- Candidate construction is **lazy**: `openai_compat.rs:31-40` builds the `reqwest::Client` with the auth header at construction, so the ladder must build a candidate's provider only when it is about to be tried, and drop it when abandoned (no key retention in `PolishMeta` / errors).
- Breaker state: `rusqlite` table `provider_breaker(provider TEXT PRIMARY KEY, state TEXT, failures INTEGER, opened_at INTEGER)`; the existing DB is already open in the app (Proposal 127 / `state.rs`).
- `PolishMeta` gains `attempts: u32` and `failover: bool` (`mod.rs:34-42` is `Default + Serialize`, additive).

### 2.3 Cross-cutting invariants (both surfaces)

1. **No new candidate outside the existing authorization.** G1: candidate ∈ key's `GATEWAY_PUBLIC_KEYS` binding ∧ policy-allow. G2: candidate ∈ user's configured chain (local-first, remote only with consent).
2. **Never replay a non-idempotent call that may have executed.** G1: `eligible.js` + `started` flag. G2: a provider error after a 2xx body is not retried on another provider.
3. **Total deadline, not per-attempt.**
4. **Observability is mandatory, not optional.** Every failover is visible in `_meta.gateway.route` (G1) / `PolishMeta` (G2) and in the audit sink (G1).
5. **Defaults off.** Unset env/config = today's behavior, byte-for-byte.

---

## 3. Gateway (G1) — work breakdown

### 3.1 G1-0 — Design freeze & rename the error model (0.5d)

**Deliverables**
- `docs/project/proposals/215-…-implementation-plan.md` (this file) merged.
- One GitHub issue per phase; label `gateway` + `proposal-215`.
- Sign off the eligible-error matrix (§1.1) and the `_meta.gateway.route` shape (§3.3).

**Acceptance**
- [ ] Issue set created; no code land yet.
- [ ] `_meta.gateway.route` JSON shape frozen (see §3.3) and documented in the gateway README `Endpoints` section (draft only).

### 3.2 G1-1 — Route Ladder (2d)

**Files**
| File | Change |
|---|---|
| `src/routing/ladder.js` | new — `resolveCandidates`, `buildLadder` (pure) |
| `src/routing/eligible.js` | new — `isEligible(status, ctx)` |
| `src/routing/budget.js` | new — deadline helper |
| `src/utils/upstream.js` | return `started: boolean` (true once `res.text()` resolved with a body) |
| `src/utils/config.js` | parse `GATEWAY_ROUTE_LADDER`, `GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS` |
| `src/routes/mcp.js` | `dispatch`→`tools/call`: replace `proxyToSite(slug)` with the ladder loop; attach `_meta.gateway.route` |
| `src/routes/mcp.test.js` | new cases (below) |

**Config parsing** — mirror `TOOL_QUOTAS` (`src/quota/config.js`) so the grammar is already familiar:
`pattern:slug>slug,pattern:slug>slug`; whitespace-trimmed; `*` allowed as the final catch-all pattern. Unknown slug → **warning** (not fatal; same direction as `PUBLIC_SITE_SLUGS`), logged at boot.

**Resolution algorithm**
1. `candidates = ladderFor(toolName)`; if none → `[ current slug ]` (unchanged behavior).
2. Filter: keep only `slug ∈ ctx.sites` (the key's binding) **and** `policyDecision(ctx, slug, toolName).effect !== 'deny'`. If the policy denies *all* candidates → return the deny (terminal), never fail over.
3. Order by breaker state: `closed` first, `half_open` next, `open` last (and `open` entries are **not attempted** when a `closed` alternative exists; if all are `open`, attempt the first anyway to allow an implicit half-open probe).
4. For each candidate in order: `eligible = attempt(slug)`; on ineligible → stop and return that candidate's error unchanged (the client must see a policy/caller error, not a masked one).
5. On exhaust: return the **last** candidate's error, with `_meta.gateway.route` showing every attempt.

**Tests (must all exist)**
- `ladder.test.js`: pattern specificity (`delete_*` before `*`), bare-name matching, unknown-slug warning.
- `eligible.test.js`: table-driven — 429 🔁, 502/503/504 🔁 (no body), 408 🔁, 401 ⛔, 403 ⛔, 400 ⛔, `-32001` ⛔, timeout-with-zero-bytes 🔁, **timeout-after-body ⛔**.
- `mcp.test.js` (extend): two-site fixture — A 503 → B 200, assert `result` unchanged and `_meta.gateway.route.failover === true`; A 503 → B 403, assert **no** failover and the 403 is surfaced; A 503 → B not-bound-to-key, assert B is never called (binding constraint).
- `mcp.test.js` (regression): existing suite green with ladder unset.

**Acceptance**
- [ ] `node --test src/**/*.test.js` green.
- [ ] `npm run check:tool-names` green.
- [ ] Ladder unset ⇒ response byte-identical to `main` (snapshot the `tools/call` response in the old test).

### 3.3 G1-2 — Circuit breaker (1.5d)

**Files** `src/routing/breaker.js` (new), `src/routes/health.js` (extend), `src/routes/mcp.js` (consume), `src/middleware/log.js` (structured reason).

**State machine** (resilience4j-style, §1.2)
```
CLOSED --(failures ≥ GATEWAY_BREAKER_THRESHOLD in window)--> OPEN
OPEN   --(now ≥ openedAt + cooldown)--> HALF_OPEN
HALF_OPEN --(probe ok)--> CLOSED
HALF_OPEN --(probe fails)--> OPEN (openedAt = now)
```
Only **eligible** failures count toward the threshold (a 403 must not open a breaker).

**Health integration**
- `recordSiteHealth(slug, ok, error)` already exists; breaker state is derived, not replaced.
- `GET /health` public: add `breaker: "closed"|"open"|"half_open"` inside the existing per-site summary — **no host/URL** (keeps `PUBLIC_SITE_SLUGS` privacy).
- `GET /health/full`: `breaker: { state, failures, openedAt, cooldownMs }`.
- `tools/list`: `_meta.gateway.errors.<slug> = "circuit_open"` (distinct from a live 401).

**Tests**
- Deterministic clock: 5 eligible failures → `open`; `open` skipped by ladder; cooldown → `half_open`; probe ok → `closed`; probe fail → `open`; ineligible failures never increment.
- `/health` shape test; `/health/full` shape test (no token/URL leak).

**Acceptance**
- [ ] Breaker resets on process restart (documented as in-memory by design).
- [ ] `/health` still passes the existing `health.test.js` contract.

### 3.4 G1-3 — Key custody & self-describing 401 (1.5d)

**Files** `src/utils/redact.js` (new), `src/routes/mcp.js`, `src/routes/health.js`, `src/admin/router.js`, `src/middleware/auth.js`, `src/audit/sink.js`.

**Deliverables**
1. **`redact(value)`** — default-reject: walks an object and replaces any value whose key matches `/token|secret|key/i` with the key's label/fingerprint, or `"[redacted]"` when unlabelled. Applied to `/health/full`, `/admin/*`, and every `console.*`/audit payload.
2. **Admin-token rotation overlap** — `GATEWAY_ADMIN_TOKEN_PREVIOUS`; accepted once with a one-time warning (mirrors `GATEWAY_PUBLIC_KEYS_PREVIOUS`).
3. **Structured 401** — when upstream returns 401 *and* the body matches `wp_mcp_ai_mcp_auth_required`, record `_meta.gateway.errors.<slug> = "operator_token_stale"` (else a generic `upstream error (401)`). Emit an audit `auth_expired` event (existing HMAC sink) so an operator alert can fire without polling.
4. **401 failover is opt-in** — a ladder candidate list may carry a per-rule `allow401` marker (`GATEWAY_ROUTE_LADDER` syntax extension documented in the README); default off.
5. **No key in responses** — add a snapshot test that greps the serialized `/health/full`, `/admin/policy`, `/admin/catalog`, `/admin/route` for every configured secret and fails on a hit.

**Acceptance**
- [ ] `redact.test.js` — nested object, array, `Authorization` header, token in an error string.
- [ ] `/health/full` and `/admin/*` snapshot contain zero secret values.
- [ ] A 401 from a test upstream produces `operator_token_stale` and one audit event.

### 3.5 G1-4 — Operator surface & opt-in vault state (1d)

**Files** `src/admin/router.js`, `src/routing/breaker.js` (serialize), `src/utils/config.js`.

- `GET /admin/route` — resolved ladder per tool for operators (read-only, redacted).
- **Opt-in** `GATEWAY_VAULT_KEY`: AES-256-GCM encrypt a small local state file (`breaker.json` + rotation timestamps) with a 12-byte random nonce (same construction KeyKing uses, re-implemented with Node's `crypto` — no new dependency). **Unset = current stateless behavior.** The env vars stay the secret store of record; the vault only protects the gateway's *own* local state, if a host even needs it.
- `POST /admin/re-mint-hint` — returns a WP-admin deep-link for the operator to re-mint a stale token. **Human-in-the-loop only**; the gateway never mints a credential.

**Acceptance**
- [ ] `GATEWAY_VAULT_KEY` unset ⇒ no file written, no behavior change.
- [ ] With the key set: state round-trips, tamper fails closed (auth tag mismatch).
- [ ] `/admin/route` redacted snapshot.

### 3.6 G1 — deploy & docs (folded into each phase)

- Bump `package.json` + `VERSION` in `src/index.js` (they must track — enforced by the health test).
- Update `addons/mcp-gateway/README.md` config table (add the new env rows, with the default-off note).
- Update the gateway-ops skill: 401 playbook step 1 now reads `_meta.gateway.errors` → `operator_token_stale`; document ladder/breaker env.
- Sync mirror (`sync-mcp-gateway.yml`), verify `/health` `version` on Velocity, `uptime` reset check, one `tools/call` per candidate.

---

## 4. Rust (G2) — work breakdown

### 4.1 R0 — Design freeze (0.5d)

- `ProviderEntry` schema: `{ id: String, model: Option<String> }`; `CleanupConfig.provider_chain: Vec<ProviderEntry>`.
- Legacy alias rule: `provider` present + `provider_chain` absent ⇒ one-entry chain; both present ⇒ chain wins, log a deprecation warning.
- Budget rule: `wait_for_llm_ms` is the **total** budget (see `config.rs:233-237`, decision record 0001).

**Acceptance** — issue created; schema frozen.

### 4.2 R1 — `ProviderLadder` (2d)

**Files**
| File | Change |
|---|---|
| `cleanup/providers/ladder.rs` | new — `LadderProvider` implementing `CleanupProvider` |
| `cleanup/providers/mod.rs` | `create()` builds the ladder when `provider_chain` is set |
| `cleanup/providers/keys.rs` | audit: SecretStore-only; add test |
| `config.rs` | `pub struct ProviderEntry`, `provider_chain: Vec<ProviderEntry>` on `CleanupConfig` |
| `cleanup/providers/*` | unit tests with mock providers |

**Algorithm** (async, budget-bounded)
```rust
for (i, entry) in chain.iter().enumerate() {
    if budget.expired() { break; }
    let provider = build(entry)?;                     // lazy; key from SecretStore
    match provider.polish(text, category).await {     // per-attempt timeout = remaining
        Ok(r)  => return Ok(r),
        Err(e) if eligible(&e) => continue,           // 429/5xx/timeout, no-body
        Err(e) => return Err(e),                      // 401/403/keychain → surface
    }
}
Err(last_error)                                       // controller → Stage-1 text
```

**Eligibility (Rust)** — mirrors §1.1:
- `429`, `5xx`, connect/timeout, `reqwest::Error::is_timeout`, `is_connect` → **eligible**.
- `401`, `403`, `400`, keychain error → **not eligible** (surface once; do not hop).
- Local provider unreachable (LM Studio / Ollama) → **not eligible**; surface a "start the local server" hint, never hop silently to a remote provider.

**Tests**
- mock chain: `[Err(429), Ok("polished")]` ⇒ `polish` returns the polished text, `meta.attempts == 2`, `meta.failover == true`.
- `[Err(401)]` ⇒ no hop, `Err` returned, chain not advanced.
- budget: `wait_for_llm_ms = 0` ⇒ first attempt only (or immediate Stage-1) — encode the existing 0001 semantics.
- legacy `provider: "openai_compat"` ⇒ one-entry chain, existing tests unchanged.

**Acceptance**
- [ ] `cargo test` green; `default` features compile with **no new crate**.
- [ ] `PolishMeta` additive fields serialized.

### 4.3 R2 — Breaker persisted in SQLite (1d)

- New table via the existing `rusqlite_migration` list (`state.rs` / `migrations`) — **append-only**, keyed by `provider`.
- Same state machine as §3.3, per provider.
- Settings surface: a provider in `open` shows "cooling down until HH:MM" (read-only for now).
- Tests: insert failures → state open → survives a fresh `Connection` → cooldown → half-open.

**Acceptance**
- [ ] `cargo test`; migration is append-only (no reordering — `rusqlite_migration` keys by position, per `Cargo.toml` note).
- [ ] Reference gate matrix (parakeet / whisper / mcp feature builds) unchanged.

### 4.4 R3 — Secrets audit (0.5d)

- Test that serializes `Settings` to JSON and asserts **no** configured key value appears (uses `SecretStore` test doubles).
- Per-candidate client built lazily; dropped on abandon.
- Keychain read error is non-eligible (test).
- **No change** to "never block a paste" — assert the controller still returns Stage-1 text when the ladder exhausts.

**Acceptance**
- [ ] `cargo test`; gate matrix; `settings.json` diff test.

---

## 5. Test matrix (consolidated)

| Level | G1 (Node) | G2 (Rust) |
|---|---|---|
| Unit | `ladder.test.js`, `eligible.test.js`, `breaker.test.js`, `redact.test.js`, `budget.test.js` | `ladder.rs` tests, `breaker.rs` tests, `keys.rs` test |
| Integration | `mcp.test.js` two-site fixtures; `mcp-dryrun.test.js`; `mcp-quota.test.js` | mock `CleanupProvider` chain; existing `cleanup` tests |
| Regression | entire `src/**/*.test.js`; `npm run check:tool-names` | `cargo test`; feature gate matrix |
| Security | secret snapshot on `/health/full`, `/admin/*`; token never in `_meta` | serialized `Settings` has no key; keychain error non-eligible |
| Live | Velocity deploy ladder: `/health` version == `package.json`; `uptime`; one `tools/call` per candidate | local build + `cargo test` on the reference PC |

**Definition of "green" for the plan:** every row above passes, and `GATEWAY_ROUTE_LADDER` / `provider_chain` unset behaves identically to `main` (snapshot test proves it).

---

## 6. Rollout & rollback

### Gateway
1. Land G1-0 → G1-4 behind env flags with **all defaults off**; ship to `main` via the sync workflow; confirm `/health` unchanged (version bump only is expected).
2. Enable `GATEWAY_ROUTE_LADDER` for **one** tool (`deep_research`) in the Velocity env; observe `_meta.gateway.route.failover` and the audit stream for 48h.
3. Enable the breaker (threshold default 5 / cooldown 30s); verify `/health` breaker field.
4. Enable redaction + rotation overlap; verify snapshots; rotate the admin token once as a drill.
5. **Rollback:** unset the env var and redeploy from the console (the ladder is inert when unset). No schema, no data migration.

### Rust
1. Ship R1–R3 with `provider_chain` unset (single-provider behavior identical).
2. Enable a two-provider chain locally (`lm_studio` → `openai_compat`) on the reference PC; verify `PolishMeta.attempts`.
3. Release with the chain off by default; the migration adds an empty table only.
4. **Rollback:** remove the provider entry from settings (chain collapses to the single legacy provider).

---

## 7. Risks (implementation-specific)

| Risk | Severity | Mitigation |
|---|---|---|
| Replaying a non-idempotent `tools/call` after upstream executed | **High** | `eligible.js` requires `started === false`; a response after body-began is terminal. Test case exists. |
| Ladder masking a policy deny | High | `403` / `-32001` / `-32002` are terminal (§1.1); explicit test. |
| Ladder widening a key's reach | High | Filter by `ctx.sites` (binding) before any attempt; explicit test. |
| Per-attempt timeout reset (2× budget) | Medium | Single deadline object; `budget.remaining()` per attempt. |
| Breaker excluding a healthy site after a transient | Medium | Half-open probe; only *eligible* failures count. |
| Log leak through a new error path | Medium | `redact()` is default-reject; snapshot test lists every secret. |
| G2: a hanging local provider blocks the ladder | Medium | Per-attempt = remaining budget; `wait_for_llm_ms` is total. |
| G2: `rusqlite_migration` reorder breaks existing DB | Medium | Append-only migration; position-keyed warning is in `Cargo.toml`. |
| G2: new crate sneaks into `default` features | Low | `default = []`; no new crate in the plan; gate matrix catches it. |

---

## 8. Definition of done (checklist)

**Gateway (G1)**
- [ ] `src/routing/{ladder,eligible,breaker,budget}.js` + `src/utils/redact.js` exist with tests
- [ ] `tools/call` failover on eligible errors only; `_meta.gateway.route` populated
- [ ] `/health` + `/health/full` expose breaker state; `/admin/route` exists (read-only)
- [ ] `GATEWAY_ADMIN_TOKEN_PREVIOUS` rotation works; `operator_token_stale` + `auth_expired` audit event
- [ ] No secret in any response/log (snapshot test)
- [ ] `GATEWAY_ROUTE_LADDER` + breaker + redaction documented in `addons/mcp-gateway/README.md`
- [ ] `package.json` / `VERSION` bumped; `/health` verified on Velocity; mirror synced

**Rust (G2)**
- [ ] `cleanup/providers/ladder.rs` + `breaker.rs` with mock-chain tests
- [ ] `CleanupConfig.provider_chain` + legacy `provider` alias; `PolishMeta.attempts` / `failover`
- [ ] breaker table (append-only migration) persists across restarts
- [ ] no key in serialized `Settings`; keychain error non-eligible
- [ ] `cargo test` + gate matrix green; no new crate in `default`
- [ ] dictation-app skill updated (`config.rs` fields, ladder semantics)

---

## 9. Time budget

| Track | Phase | Days |
|---|---|---|
| G1 | G1-0 design freeze | 0.5 |
| G1 | G1-1 Route Ladder | 2.0 |
| G1 | G1-2 Circuit breaker | 1.5 |
| G1 | G1-3 Key custody / 401 | 1.5 |
| G1 | G1-4 Operator surface / vault | 1.0 |
| **G1 subtotal** | | **6.5** |
| G2 | R0 design freeze | 0.5 |
| G2 | R1 ProviderLadder | 2.0 |
| G2 | R2 Breaker in SQLite | 1.0 |
| G2 | R3 Secrets audit | 0.5 |
| **G2 subtotal** | | **4.0** |
| | **Total** | **10.5** |

---

## 10. Open decisions (need an owner before the phase starts)

1. **401 failover default** — opt-in per rule (proposed) vs always eligible. *Owner: gateway maintainer.*
2. **`GATEWAY_ROUTE_LADDER` grammar** — `pattern:slug>slug` (proposed) vs JSON (consistent with `GATEWAY_POLICY`). *Owner: gateway maintainer.*
3. **Idempotency safe-list** — do we trust `readOnlyHint` alone, or require an explicit `GATEWAY_RETRY_SAFE_TOOLS` allowlist? (Proposed: explicit allowlist, because upstream annotations can be wrong — the gateway already overrides `deep_research` annotations in `routes/mcp.js:75-81`.) *Owner: gateway maintainer.*
4. **Rust chain UI** — config-first in R1, Settings editor in R2 (proposed). *Owner: dictation-app maintainer.*
5. **Rust local-first strictness** — is a remote provider ever allowed before a local one without an explicit reorder? (Proposed: no.) *Owner: dictation-app maintainer.*

---

## Appendix A — Standards & references

- RFC 9110 — HTTP Semantics, esp. §15.5.2 (401), §15.5.4 (403), §15.5.9 (408), §15.6.3–§15.6.5 (502–504), §10.2.3 (`Retry-After`), §9.2.2 (idempotency), §9.2.1 (safe methods)
- RFC 9111 — HTTP Caching (not used; no cache in this design)
- RFC 6750 — OAuth 2.0 Bearer Token Usage (§2.1 header-only)
- W3C Trace Context — `traceparent`, one per logical request
- OpenTelemetry Semantic Conventions — HTTP client spans, error conventions
- RFC 9558 — `RateLimit-*` headers (already emitted by the gateway)
- AWS Architecture Blog — "Exponential Backoff and Jitter" (Brooker)
- Google SRE Book ch. 22 — handling overload / retry budgets
- resilience4j / Netflix Hystrix — circuit breaker state machine
- OWASP ASVS v4 §2.1/§2.4; OWASP Secrets Management Cheat Sheet
- NIST SP 800-63B §5.1.1.2 — verifier logging of authenticators
- LiteLLM Router, Envoy/NGINX upstream `max_fails`/`fail_timeout` — failover prior art
- KeyKing (`github.com/Malaybhai11/keyking`) — the reference proposal source (concepts only)

## Appendix B — Repo file references

| Item | Location |
|---|---|
| Gateway dispatch | `addons/mcp-gateway/src/routes/mcp.js` `dispatch()` `tools/call` branch |
| Upstream client | `addons/mcp-gateway/src/utils/upstream.js` `callUpstream()` |
| Quota grammar (mirror for the ladder) | `addons/mcp-gateway/src/quota/config.js`, `src/quota/check.js` |
| Policy evaluator (deny is terminal) | `addons/mcp-gateway/src/policy/evaluator.js` |
| Config parser | `addons/mcp-gateway/src/utils/config.js` |
| Health | `addons/mcp-gateway/src/routes/health.js` |
| Admin surface | `addons/mcp-gateway/src/admin/router.js` |
| Audit sink | `addons/mcp-gateway/src/audit/sink.js` |
| Rust provider trait | `examples/nvoos-dictate/src-tauri/src/cleanup/providers/mod.rs` |
| Rust OpenAI-compat provider | `examples/nvoos-dictate/src-tauri/src/cleanup/providers/openai_compat.rs` |
| Rust `CleanupConfig` | `examples/nvoos-dictate/src-tauri/src/config.rs:225-244` |
| Rust secret store | `examples/nvoos-dictate/src-tauri/src/state.rs:36-70` |
| Rust DB / migrations | `examples/nvoos-dictate/src-tauri/src/state.rs` |
