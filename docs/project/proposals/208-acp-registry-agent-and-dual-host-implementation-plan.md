# Proposal 208 — Implementation Plan: ACP Registry Agent & Dual-Host ACP Support

**Status:** ✅ IMPLEMENTED (2026-12-14) — Phases 1–4 shipped and locally green; Phase 5 conformance, npm publish (0.1.3 with provenance), auth-check and the registry PR ([agentclientprotocol/registry#876](https://github.com/agentclientprotocol/registry/pull/876), open awaiting review) completed after the plan was written. Remaining external actions: registry merge, manual editor smoke, live-host e2e — see [Implementation Status](#implementation-status-2026-12-14).
**Date:** 2026-12-14
**Effort:** 19–30 dev-days across Phases 0–5; Phase 0–2 + 4–5 (WordPress-to-registry) is 16–25 dev-days; Phase 3 (Laravel parity) is 3–5 dev-days
**Companion to:** [`208-acp-registry-agent-and-dual-host-proposal.md`](./208-acp-registry-agent-and-dual-host-proposal.md) · [`208-acp-registry-agent-and-dual-host-research.md`](./208-acp-registry-agent-and-dual-host-research.md)
**Skills to load:** `mcp-ai-wpoos-laravel-runtime` (Phase 3) · `mcp-ai-wpoos-git-ops` (PRs) · `mcp-ai-wpoos-gateway-ops` (npm/registry publishing patterns) · `mcp-ai-wpoos-polyglot-boundary` (boundary discipline)

---

## Implementation Status (2026-12-14)

| Phase | Status | Evidence |
|---|---|---|
| 0 — Decisions, contract, spikes | Contract + research complete; registry build validated; TCK baseline run and fixed | `docs/developer/acp-bridge-contract.md`, 208 research ledger §10.1 |
| 1 — Shared ACP core in `lib/core` | ✅ Done | `lib/core/src/Application/Acp/**`, contracts, tests |
| 2 — WordPress host repair + bridge | ✅ Done | `includes/acp/**`, `tests/acp/*` |
| 3 — Laravel host parity | ✅ Done | `lib/laravel-adapter/**`, `docker/laravel/app-skeleton/**`, adapter + feature tests |
| 4 — Local stdio adapter `packages/nvoos-acp` | ✅ Done | `npm test` 47/47, `npm pack --dry-run` clean, registry entry staged under `registry/nv-oos/` |
| 5 — Conformance, publishing, registry submission | 🟡 Registry PR open | **ACP TCK v0.5.0 protocol v1: CONFORMANT** (38 MANDATORY, 14 CAPABILITY, 21 ADVISORY, 4 INFORMATIONAL passed; 0 failures; adapter + `test/tck-host.mjs`); `build_registry.py --agents nv-oos` accepted `nv-oos v0.1.0`; `verify_agents.py --auth-check --agent nv-oos` passed (`Auth OK: nvoos-connect(agent)`); `@nvdigitalsolutions/nvoos-acp` published on npm with provenance (0.1.0 → **0.1.3**, which fixed Zed client-context servers: bare stdio commands, Windows `.cmd` shims, non-stdio transports skipped); registry PR [agentclientprotocol/registry#876](https://github.com/agentclientprotocol/registry/pull/876) opened 2026-12-14 — **open, no reviews or checks yet**; entry stays pinned to `@0.1.0` per schema (the registry's hourly updater bumps it to 0.1.3 after merge); docs/metadata/licence boundary updated. **Remaining:** registry review + merge, manual Zed/JetBrains smoke, live-host e2e |

Notes on deviations:

- **Client MCP servers (Phase 5 note option (a)):** the TCK's mandatory `ACP-SESSION-003` requires `session/new` to accept a stdio MCP server entry (`ACP-SESSION-004`/`006` additionally check the adapter actually connects and never echoes `env`). The adapter now validates stdio `mcpServers`, launches each server, performs the MCP `initialize` + `notifications/initialized` handshake, and forwards `mcpServers: []` to the host (hosts still reject non-empty lists). Non-stdio transports are rejected `-32602`. Tool proxying from client MCP servers into remote assistant turns remains a follow-up.
- **TCK fixes that came from the run:** `session/update` notifications are wrapped as `{ sessionId, update }`; permission options are normalised to include schema-valid `name`/`kind`; the mock test host now enforces session ownership/close/set_config_option/list-cursor semantics so the adapter+host pair matches the spec.
- The adapter test runner is Node's built-in `node --test` (the repo has no `vitest` install in this package); tests build `dist/` first and exercise the real `bin/nvoos-acp.js` stdio binary against a zero-dependency mock host (`test/mock-host.mjs`).
- `packages/nvoos-acp` is **MIT** (owner decision 2026-12-14), like the other `packages/` libraries and `lib/core`. The adapter is newly authored with no GPL-derived source, so it needs no `docs-scopes` exception and `packages/README.md` / `bin/check-license-boundary.sh` keep the single GPL exception for `nvoos-mcp-bridge`.
- Opt-in e2e tests (`npm run test:e2e`) run only when `NVOOS_ACP_E2E_{WP,LARAVEL}_URL` and a token are supplied; they skip cleanly otherwise.

---

## 0. Execution Principles

1. **The bridge contract is frozen in Phase 0.** Both hosts and the adapter code against `docs/developer/acp-bridge-contract.md` + golden fixtures. Changing it afterwards requires bumping `X-NVoOS-Bridge-Version`.
2. **One protocol implementation.** All ACP application logic lives in `lib/core`; WordPress and Laravel files are thin transports/adapters. Do not add a third copy (the Content Graph standalone copy is frozen and patched in place).
3. **Security fixes ship first.** The unauthenticated ACP transport (`check_permissions` returning `true`) is fixed in the first Phase 2 PR, and may be hotfixed independently before the rest of the work.
4. **Capabilities are earned.** A capability marker is added in the same PR that implements and tests the behaviour. Never advertise what the code cannot do.
5. **Fail closed.** Approval/policy/disconnect paths never allow a tool call. Unset approval broker preserves the current `approval_required` error.
6. **The adapter is the conformance boundary.** No host endpoint is described as an ACP transport. The stdio adapter is tested with `acp-tck` and the registry validator before any submission.
7. **Every phase has a rollback.** Feature-flagged by `enable_acp_server`; the registry PR is only opened after gates; the plugin release can ship with the new routes disabled.
8. **Keep PRs small and scoped.** One PR per phase task group; do not mix `lib/core`, plugin, Laravel, and adapter changes in a single PR where avoidable.

---

## Phase 0 — Decisions, Contract and Spikes (1 day)

**Goal:** freeze what everything else builds against and resolve the unknowns that could change the design.

### 0.1 Tasks

| # | Task | Output |
|---|---|---|
| 0.1 | Record owner answers to OQ-1…OQ-10 in the proposal §0.2. Confirm registry id `nv-oos`, package `@nvdigitalsolutions/nvoos-acp`, license `MIT`. | Updated proposal §0 |
| 0.2 | Write `docs/developer/acp-bridge-contract.md`: endpoints, headers, JSON-RPC envelopes, SSE event frames, error codes, bridge version negotiation, auth expectations, examples. | Tracked doc |
| 0.3 | Create golden fixtures (`lib/core/tests/fixtures/acp/`): `initialize` request/response, `session/new`, `session/prompt` stream sequence, `session/request_permission` + outcome, `session/cancel`, `session/load` replay, error envelopes. | Fixture JSON files |
| 0.4 | Run **S-1**: update a local checkout of `agentclientprotocol/registry`, add a stub `nv-oos/agent.json` + icon, run `python3 .github/workflows/verify_agents.py --auth-check --agent nv-oos` and `uv run --with jsonschema .github/workflows/build_registry.py` with `SKIP_URL_VALIDATION=1`. Record exact passing `authMethods` shape. | Spike note in research ledger §10 |
| 0.5 | Run **S-2**: `acp-tck` v1 against a minimal stdio echo/stub agent to see the requirement table and what MANDATORY rows demand (especially stdio MCP servers on `session/new`). | TCK baseline note |
| 0.6 | Run **S-3**: measure the existing `/wp-json/mcp-ai/v1/acp/sse` worker behaviour on `oos-wp`; inspect PHP-FPM timeouts and whether `ChatContinuationInterface` can host long turns. | Notes in plan appendix / decision |
| 0.7 | Run **S-7**: verify how `WP_MCP_AI_REST_Authenticator` resolves `cred_…` credentials and whether an assistant credential can authenticate the ACP bridge routes and select its assistant. | Auth mapping decision (OQ-3) |
| 0.8 | Decide session store approach (OQ-4) from `includes/repositories/class-wp-mcp-ai-transcript-repository.php`, transients, and Laravel cache/DB options. | Store contract sketch |
| 0.9 | Prepare the **P0 security hotfix PR** description: `WP_MCP_AI_ACP_Transport_HTTP::check_permissions()` must call the REST authenticator (or return `WP_Error` 401) instead of `true`. | PR ready (Phase 2.1) |
| 0.10 | Confirm test environments: `oos-wp` on `http://localhost:8000`, `oos-laravel-app` on `http://localhost:8001`, existing test credentials. | Environment checklist |

### 0.2 Exit criteria

- Bridge contract document merged with fixtures.
- Every spike yields a written answer that does not contradict the proposal (if it does, the proposal is amended before Phase 1).
- P0 security hotfix approved/ready to ship independently.

---

## Phase 1 — Shared ACP Core in `lib/core` (4–6 days)

**Goal:** implement ACP v1 protocol + application logic once, framework-agnostic, with tests.

### 1.1 Files and contracts

| File | Purpose |
|---|---|
| `lib/core/src/Domain/Contract/AcpSessionStoreInterface.php` | Persistence port: `create()`, `find()`, `listForPrincipal()`, `update()`, `delete()`, `appendMessage()`, `getHistory()`, `setCancel()`, `isCancelled()`, `clearCancel()` |
| `lib/core/src/Domain/Contract/AcpPrincipalInterface.php` | Resolved caller: `id()`, `tenantId()`, `assistantId()`, `capabilities()`, `authMethod()` (or a `Domain/ValueObject/Acp/Principal.php` value object + resolver contract) |
| `lib/core/src/Domain/Contract/ToolApprovalBrokerInterface.php` | `requestApproval(string $sessionId, string $toolCallId, string $toolSlug, array $arguments, array $context): ApprovalOutcome` (allow/deny/cancel + remember scope) |
| `lib/core/src/Application/Acp/AcpProtocolV1.php` | v1 wire shapes: `initializeResult()`, `authMethods()`, `sessionNewResult()`, `sessionInfo()`, `configOptions()`, `errorEnvelope()` |
| `lib/core/src/Application/Acp/AcpJsonRpcDispatcher.php` | Envelope validation, initialization gate, method routing, notification handling (returns `null`) |
| `lib/core/src/Application/Acp/AcpSessionManager.php` | Lifecycle + ownership + assistant binding over the store port |
| `lib/core/src/Application/Acp/AcpChatBridge.php` | Drives `ChatOrchestrator::handleChatStreaming()` through `AcpEventCapture`, emits `session/update` callbacks, maps stop reasons |
| `lib/core/src/Application/Acp/AcpContentMapper.php` | `ContentBlock[]` → chat messages; `user_message_chunk`/`agent_message_chunk` blocks |
| `lib/core/src/Application/Acp/AcpToolCallMapper.php` | Tool slug → title/name/kind/locations; redaction of `rawInput`/`rawOutput` |
| `lib/core/src/Application/Acp/AcpApprovalBroker.php` | `ToolApprovalBrokerInterface` implementation using a `PermissionChannelInterface` (host transport supplies how to ask the client and wait) |
| `lib/core/src/Application/Acp/AcpEventCapture.php` | `final class AcpEventCapture extends \Nvoos\Core\Infrastructure\Streaming\SseHandler` overriding `sendHeaders()`, `sendEvent()`, `sendDone()` to invoke callbacks |
| `lib/core/src/Application/Acp/AcpStopReason.php` | Enum/constants mapping host outcomes to ACP stop reasons |
| `lib/core/src/Application/Tool/ToolRegistry.php` (modify) | On `KIND_ASK`, if an approval broker is set, call it; allow → continue, deny/cancel → typed error; unset → current `approval_required` fail-closed |

### 1.2 Key signatures (sketch)

```php
namespace Nvoos\Core\Application\Acp;

final class AcpJsonRpcDispatcher
{
    public function __construct(
        private readonly AcpSessionManager $sessions,
        private readonly AcpChatBridge $bridge,
        private readonly AcpProtocolV1 $protocol,
    ) {}

    /** @param array<string,mixed> $message @return array<string,mixed>|null null for notifications */
    public function dispatch(array $message, AcpConnectionContext $context): ?array;
}

interface AcpSessionStoreInterface
{
    /** @return array<string,mixed> */
    public function create(AcpPrincipalInterface $principal, string $assistantId, string $cwd, string $title = ''): array;
    /** @return array<string,mixed>|null */
    public function find(string $sessionId): ?array;
    /** @return array<int,array<string,mixed>> */
    public function listForPrincipal(AcpPrincipalInterface $principal, ?string $cwd, ?string $cursor, int $limit = 50): array;
    public function update(string $sessionId, array $patch): void;
    public function delete(string $sessionId): void;
    /** @param array<string,mixed> $message */
    public function appendMessage(string $sessionId, array $message): void;
    /** @return array<int,array<string,mixed>> */
    public function getHistory(string $sessionId, int $max = 500): array;
    public function setCancel(string $sessionId): void;
    public function isCancelled(string $sessionId): bool;
    public function clearCancel(string $sessionId): void;
}

interface ToolApprovalBrokerInterface
{
    /**
     * @param array<string,mixed> $arguments
     * @param array<string,mixed> $context
     * @return array{decision:string,remember:?string} decision: allow|deny|cancel
     */
    public function requestApproval(string $sessionId, string $toolCallId, string $toolSlug, array $arguments, array $context): array;
}

interface AcpPermissionChannelInterface
{
    /** Sends session/request_permission to the client and blocks until answered/cancelled. */
    public function ask(string $sessionId, array $toolCall, array $options): array;
}
```

### 1.3 Orchestrator event → ACP mapping (unit-tested as a truth table)

| `SseHandler` event | Payload discriminator | ACP output |
|---|---|---|
| `status` | `type: generating` | no notification (internal progress) |
| `status` | `type: rejected` | `stopReason = refusal` |
| `status` | `type: max_iterations` | `stopReason = max_turn_requests` |
| `status` | `type: budget_limit` | `stopReason = max_tokens` |
| `status` | `type: cancelled` or deadline | `stopReason = cancelled` |
| `message` | `choices[0].delta.content` | `session/update` `agent_message_chunk` with stable `messageId` |
| `message` | final payload (`data`/`response`) | if no chunks were emitted, emit one `agent_message_chunk`; else no-op |
| `tool_execution` | `type: start` (`tools[]`) | seed pending tool calls (ids resolved per tool-call events) |
| `tool_execution` | `type: tool_start` (`tool_name`,`tool_id`) | `session/update` `tool_call` (`status: pending`) then `tool_call_update` (`status: in_progress`) |
| `tool_execution` | `type: tool_result` (`tool_name`,`tool_id`,`result`) | `session/update` `tool_call_update` (`status: completed|failed`, text content, redacted `rawOutput`) |
| `error` | `{code,message}` | `stopReason = refusal` (or error envelope when no turn started) |

Notes:
- Tool ids may arrive only at `tool_start`; the mapper buffers the `start` list and pairs by `tool_id`/order.
- Permission requests fire **before** execution via `ToolRegistry` → broker → `AcpPermissionChannelInterface`; the channel's host implementation writes a `permission` SSE frame and waits on a store key; the adapter posts the answer to `/acp/permission`.
- `allowedTools`/chat-profile read-only enforcement stays in the orchestrator/tool registry; the broker only handles `ask` decisions.

### 1.4 Tests

- `lib/core/tests/Unit/Application/Acp/AcpJsonRpcDispatcherTest.php` — envelope validation, method routing, unknown method `-32601`, pre-initialize `-32600`, notification returns null.
- `.../AcpProtocolV1Test.php` — golden fixtures: initialize result with/without `clientCapabilities.auth.terminal`, authMethods shapes, session results, error envelope.
- `.../AcpSessionManagerTest.php` — create/list/load/delete/cancel/resume/close, ownership isolation, assistant binding.
- `.../AcpChatBridgeTest.php` — full event truth table, stop reasons, messageId stability.
- `.../AcpToolCallMapperTest.php` — kinds, statuses, redaction.
- `.../AcpApprovalBrokerTest.php` — allow_once, allow_always remembered, reject_*, cancel, unknown option → deny, disconnect/timeout → fail closed.
- `lib/core/tests/Unit/Application/Tool/ToolRegistryAskTest.php` — `KIND_ASK` with no broker keeps `approval_required`; with broker allow proceeds; broker deny returns typed error.

Run: `cd lib/core && vendor/bin/phpunit tests/Unit/Application/Acp/` (and the existing suite for regressions).

### 1.5 Exit criteria

- All new core tests pass; no framework imports in `lib/core/src/Application/Acp/` or new contracts.
- `ToolRegistry` behaviour with no broker is byte-for-byte identical to today (existing tests pass).
- Golden fixtures cover every method/error envelope the hosts and adapter will use.

---

## Phase 2 — WordPress Host: Repair, Bridge Endpoints, Security (4–6 days)

**Goal:** make the WordPress host conform to the bridge contract with real auth, streaming, tool calls, permissions, and session history.

### 2.1 Security hotfix (do first)

- `includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php`: replace `check_permissions()` returning `true` with authentication through the existing REST authenticator (`WP_MCP_AI_REST_Authenticator` / the base controller's `$this->authenticator`), accepting:
  - `Authorization: Bearer cred_…` (assistant credential, resolved to user + assistant context),
  - `X-WP-Nonce` + logged-in cookie (same-origin),
  - reject others with `WP_Error( 'rest_forbidden', …, [ 'status' => 401 ] )`.
- Store the resolved auth context on the request (`auth_context`) so the dispatcher/session manager can read principal + assistant + allowed capabilities without relying on `get_current_user_id()` alone.
- Apply the same fix to every new ACP route.

### 2.2 Rewire `includes/acp/` as thin adapters over `lib/core`

| File | Change |
|---|---|
| `includes/acp/class-wp-mcp-ai-acp-jsonrpc-dispatcher.php` | Delegate to `Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher`; keep class name for backward compatibility; remove the local `initialize`/method switch |
| `includes/acp/class-wp-mcp-ai-acp-session-manager.php` | Implement `AcpSessionStoreInterface` over the chosen WP store (S-4); fix ownership checks to use principal context; add history/message log, list metadata, delete/close/resume |
| `includes/acp/class-wp-mcp-ai-acp-session-bridge.php` | Delegate to `AcpChatBridge`/`AcpContentMapper`; construct the WP-side `AcpPrincipal` from the auth context; wire `ChatOrchestrator` (from `wp_mcp_ai_oos_chat_orchestrator()` / `includes/bootstrap/oos-bridge.php`) with `AcpEventCapture` and `CancellationToken` backed by session cancel state |
| `includes/acp/class-wp-mcp-ai-acp-server.php` | Bootstrapping: instantiate store/dispatcher/bridge, register approval broker, expose helper for routes |
| `includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php` | New routes: `POST /acp` (unary), `POST /acp/prompt` (SSE stream), `POST /acp/permission` (resolve pending), optional `POST /acp/tool-result` (Phase 5). Deprecate `GET /acp/sse` (keep while clients transition or remove in the same release — decide in 2.4) |
| `includes/acp/transport/README.md` | Fix stale "Distribution: Pro" and auth documentation |

### 2.3 Bridge endpoint behaviour

- `POST /acp` → `AcpJsonRpcDispatcher::dispatch()` after auth + `enable_acp_server` check; JSON-RPC errors are HTTP 200 envelopes; auth failures HTTP 401/403.
- `POST /acp/prompt`:
  - Validate JSON body (`sessionId`, `prompt` array).
  - Load session; if missing/foreign → JSON-RPC error envelope with `-32002` (HTTP 200) or a 404? Use JSON-RPC error envelope with HTTP 200 for consistency; auth/tenant failures stay HTTP 401/403.
  - Stream headers (`text/event-stream`, no buffering) using the same flush strategy as existing SSE; write `event: update` frames as `AcpChatBridge` emits; write `event: permission` frames when the approval broker asks, storing the pending request in a session-scoped transient key; poll that key (short interval) for the answer posted by `/acp/permission`; honour cancellation (`is_cancelled`) and a maximum turn deadline; finish with `event: done` (`{stopReason}`) or `event: error`.
  - Enforce per-user concurrent stream cap (new transient/cache counter mirroring Laravel's `SseConnectionRegistry`) and rate limit.
- `POST /acp/permission`:
  - Auth + ownership of the session; validate `requestId` belongs to a pending request for that session; store outcome keyed by request id and unblock the prompt loop; unknown/expired → JSON-RPC `-32002`; invalid outcome → `-32602`.
- `session/new` assistant binding: read assistant id from `_meta.nvoos.assistant_id` (extension-safe; never from arbitrary top-level fields), validate the principal may use it (credential's assistant binding or user capability), default to the credential's assistant; host returns `configOptions` `assistant` selector when the site exposes multiple assistants (OQ-5). Reject non-empty `mcpServers` with `-32602` until Phase 5.
- `session/load` replays stored history as `user_message_chunk` / `agent_message_chunk` (with `messageId`), `session/list` returns `SessionInfo` with `cwd` = client-provided cwd or `'/'`, `title`, `updatedAt` ISO 8601; `session/delete`/`close`/`resume` idempotent semantics per spec.
- `acp_require_approval` wired: when true, the approval broker is active for `ask` decisions; when false, only policy `ask` decisions from elsewhere still go through the broker if present, or keep existing fail-closed; ensure the setting is read via `wp_mcp_ai_settings` and documented.

### 2.4 Clean-up and documentation

- `includes/class-wp-mcp-ai-federation-wellknown.php`: update the `acp` block to the bridge reality (`bridge_version`, endpoint + prompt/permission endpoints, drop `http+sse` transport claim, accurate capabilities, `registry_id: 'nv-oos'`). Keep backward-compatible keys where harmless.
- `includes/admin/sections/class-wp-mcp-ai-section-orchestration.php`: update descriptions; ensure `acp_require_approval` is real; add a small diagnostic note (Site Health / orchestration page) reporting whether routes are mounted and the bridge version.
- `plugins/nvoos-content-graph-ai-platform/src/ACP/JsonRpcDispatcher.php` (standalone copy): fix `authMethods` to object shape + add the missing `authenticate` stub (or minimum shape conformance); mark README as frozen pending consolidation (Phase 6).
- Docs: rewrite `docs/features/acp-server.md`, `docs/project/ACP_INTEGRATION.md`; mark `RFD_ACP_INTEGRATION.md` superseded for transport/registry; reference `docs/developer/acp-bridge-contract.md`.
- Tests:
  - Extend `tests/acp/test-acp-jsonrpc-dispatcher.php` (initialize shape, authMethods objects, method routing, errors), `test-acp-session-manager.php` (ownership, list metadata, replay, assistant binding), add `test-acp-transport-auth.php` (401 without auth, 200 with credential, 404 when disabled), `test-acp-prompt-stream.php` (order of updates, permission round-trip, cancel), `test-acp-permission.php`.
  - Run: `vendor/bin/phpunit tests/acp/`.

### 2.5 Exit criteria

- No ACP route is accessible without a valid credential/nonce (negative tests green).
- `session/prompt` streams updates in order and respects cancel/permission.
- `initialize` returns valid `authMethods` objects and only truthful capabilities.
- All docs updated; `tests/acp/` green; existing plugin test suite unaffected.

---

## Phase 3 — Laravel Host Parity (3–5 days)

**Goal:** expose the same bridge contract under `/api/v1/acp` backed by the same `lib/core` classes.

### 3.1 `lib/laravel-adapter`

- Bindings in the package service provider:
  - `AcpSessionStoreInterface` → Laravel cache/database implementation (`CacheAcpSessionStore` or `DatabaseAcpSessionStore` — choose in Phase 0/OQ-4; add config keys `acp_session_ttl`, store driver).
  - `AcpPrincipalResolverInterface`/`AcpPrincipal` construction from the authenticated Sanctum/Auth0 user, `ResolveApiTenant` estate, and assistant-bound token conventions (`oos-assistant-<id>`).
  - `AcpChatBridge` wiring with `ChatOrchestrator` + Laravel `SseHandler`/capture and `CancellationToken` backed by session cancel state.
- Tests in `lib/laravel-adapter/tests/`: store contract, principal resolution, dispatcher wiring.

### 3.2 `docker/laravel/app-skeleton`

| File | Change |
|---|---|
| `routes/api.php` | Inside `Route::middleware(['auth:sanctum,auth0', ResolveApiTenant::class])->group(...)`, add a feature-gated group (if `enable_acp_server` false → 404): `Route::prefix('acp')->middleware(['throttle:acp', 'scope:estate,assistant'])->group(...)` with `POST /` (unary), `POST /prompt` (SSE), `POST /permission`, (later `POST /tool-result`) |
| `app/Http/Controllers/AcpController.php` | Thin: validate request envelope, authenticate principal context, call `AcpJsonRpcDispatcher::dispatch()`, return JSON-RPC response |
| `app/Http/Controllers/AcpPromptStreamController.php` | Mirror `ChatStreamController` structure: budget guard (`BudgetGuard`), `SseConnectionRegistry` acquire/release, per-request body validation, `AcpChatBridge` streaming + permission wait/poll, cancellation probe, `response()->stream()` SSE frames (`event: update|permission|done|error`) |
| `app/Http/Controllers/AcpPermissionController.php` | Resolve pending permission for the session owner (estate + principal check) |
| `app/Providers/AppServiceProvider.php` | Register `RateLimiter::for('acp', …)` beside `chat`/`openai`/`mcp` (`Limit::perMinute($acpLimit)->by(user id ?: ip)`) |
| `app/Http/Middleware/…` | No new middleware needed: reuse `EnsurePrincipalScope` and `ResolveApiTenant`; confirm `scope:estate,assistant` declarations are present on every route |
| `resources/settings/catalogue.json` / `coverage.json` | Correct descriptions and buckets: `enable_acp_server` now genuinely enforces the routes; `acp_require_approval` is enforced when the Laravel broker reads the tenant/estate setting (move bucket from `wordpress` once wired) |
| Tests | `tests/Feature/AcpTest.php` (disabled → 404, unauth → 401, scoped token without estate/assistant scope → 403, initialize shape, session lifecycle, scope-limited sessions), `tests/Feature/AcpPromptStreamTest.php` (SSE framing, permission round-trip, cancel, budget/connection caps), `tests/Feature/AcpSettingsTest.php` (setting gate + catalogue parity) |

### 3.3 Operational steps (from the Laravel skill)

```sh
# Sync skeleton → gitignored app (never edit app/ and expect it to survive)
docker exec oos-laravel-app sh -lc \
  'for d in app database routes tests contracts resources config public; do \
     cp -a /workspace/oos/docker/laravel/app-skeleton/$d/. /app/$d/; done'
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan optimize:clear
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan octane:reload
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan test --filter=Acp
```

### 3.4 Exit criteria

- Laravel routes behave identically to WordPress for the bridge contract (test parity table V-1…V-9).
- `enable_acp_server=false` hides the routes (404) and enabled exposes them.
- Skeleton→app sync, `octane:reload`, and `php artisan test` healthy; CI (`laravel-app.yml`) green.

---

## Phase 4 — Stdio Adapter Package `packages/nvoos-acp` (5–8 days)

**Goal:** the registry agent clients spawn, working end-to-end against both hosts.

### 4.1 Package layout

```text
packages/nvoos-acp/
├── package.json                    # name @nvdigitalsolutions/nvoos-acp, bin nvoos-acp, Node >=18, ESM/TS, zero runtime deps
├── tsconfig.json
├── bin/nvoos-acp.js                # #!/usr/bin/env node → dist/cli.js
├── src/
│   ├── cli.ts                      # arg parsing: --setup, --check, --profile, --backend, --assistant, --site, --version, --help
│   ├── config.ts                   # ~/.config/nvoos-acp/config.json (0600), env overrides, profiles, path checks
│   ├── log.ts                      # stderr-only logging with token redaction
│   ├── version.ts
│   ├── protocol/
│   │   ├── ndjson.ts               # strict newline-delimited JSON-RPC framing (stdout purity)
│   │   ├── peer.ts                 # JSON-RPC peer: request/notification dispatch, server→client requests (permission), $/cancel_request
│   │   └── errors.ts               # JSON-RPC error helpers
│   ├── agent/
│   │   ├── connection.ts           # wires peer ↔ host bridge; lifecycle
│   │   ├── protocol-v1.ts          # initialize, authenticate, logout, session/*, request_permission relay
│   │   └── auth.ts                 # agent-auth loopback page + terminal --setup prompts
│   ├── bridge/
│   │   ├── client.ts               # unary JSON-RPC POST, SSE prompt stream parser, permission POST, cancel, headers
│   │   ├── detect.ts               # wp vs laravel detection + endpoint table
│   │   └── types.ts
│   └── index.ts
├── test/
│   ├── ndjson.test.mjs
│   ├── protocol-v1.test.mjs
│   ├── config-auth.test.mjs
│   ├── bridge-client.test.mjs
│   ├── mock-host.mjs               # fixture HTTP + SSE host for unit/e2e tests
│   └── e2e/
│       ├── wp.e2e.test.mjs         # against http://localhost:8000 (opt-in env)
│       └── laravel.e2e.test.mjs    # against http://localhost:8001 (opt-in env)
├── README.md
└── LICENSE
```

### 4.2 Protocol implementation checklist (v1)

| Behaviour | Detail |
|---|---|
| Framing | Read stdin lines, parse JSON, ignore blank lines, reject batches (`-32600` not needed from client, but handle gracefully); write single-line JSON + `\n` to stdout; never `console.log` |
| Initialize | Must be first request; return `{protocolVersion: 1, agentCapabilities, agentInfo, authMethods}`; unknown higher requested version still selects 1 (v1 behaviour); requests before initialize → `-32600` |
| authMethods | Always include `nvoos-connect` (`type: "agent"`); include `nvoos-setup` (`type: "terminal"`, `args: ["--setup"]`) only when `clientCapabilities.auth.terminal === true` |
| authenticate | `nvoos-connect`: if config already valid return `{}`; else start loopback HTTP server on `127.0.0.1:0`, open browser (`xdg-open`/`open`/`start`, failure tolerated — print URL to stderr), serve a small form (site URL, credential password field, optional assistant), validate against host (`initialize` + assistant list), persist config `0600`, return `{}`; timeouts/cancel → `-32000`/`-32800` |
| logout | Delete stored token for active profile; return `{}` |
| session/new | Forward `cwd` and (until Phase 5) reject non-empty `mcpServers` with `-32602`; pass assistant selection; return `{sessionId, configOptions?}` |
| session/prompt | Open `POST …/acp/prompt` SSE; for `update` events send `session/update` notification; for `permission` event send `session/request_permission` request to client and POST outcome to `…/acp/permission`; resolve on `done` with `{stopReason}`; on `error` return JSON-RPC error (or map post-start failures per v1) |
| session/cancel | POST `session/cancel` (or JSON-RPC notification over `/acp`) and return nothing; pending prompt resolves `cancelled` |
| session/load | POST `/acp` `session/load`; replay events arrive as `session/update` notifications before the response (host returns replay list; adapter emits `user_message_chunk`/`agent_message_chunk` then returns `{}`) |
| session/list | Relay and return `{sessions: SessionInfo[], nextCursor?}` with absolute `cwd`, ISO `updatedAt` |
| session/delete / close / resume / set_config_option | Relay; map errors (`-32002`, `-32602`) |
| `$/cancel_request` | If request id matches an in-flight bridge call, abort fetch and answer `-32800` |
| Shutdown | Exit 0 when stdin closes; abort in-flight HTTP, log to stderr only |
| Errors | Map bridge errors to ACP codes; user-safe messages; never include tokens/URLs with secrets |

### 4.3 CLI flows

- `nvoos-acp --setup`: prompts for site URL, bearer credential (hidden), optional assistant id; calls host `initialize` + assistant list to validate; writes `~/.config/nvoos-acp/config.json` (`0600`); prints success to stderr; exits 0. This is the target of `args: ["--setup"]` for terminal auth.
- `nvoos-acp --check`: prints site, backend, bridge version, auth status, assistant name/id to stderr; exits non-zero on failure.
- Token input options: `NVOOS_TOKEN` env (preferred for CI), prompt (hidden), `--token` supported but warns about shell history/process list.
- HTTPS enforced for non-localhost; `--allow-insecure` explicit override for dev.

### 4.4 Packaging and tests

- `package.json`: `"type": "module"`, `"bin": {"nvoos-acp": "bin/nvoos-acp.js"}`, `"files": ["dist","bin","README.md","LICENSE"]`, `"engines": {"node": ">=18"}`, `"publishConfig": {"access": "public"}`, scripts `build` (`tsc`), `test` (`node --test` or vitest matching repo style), `typecheck`, `pack:dry-run`.
- Zero runtime dependencies; dev deps only for TypeScript/testing.
- Tests:
  - `node --test` (or vitest) with `mock-host.mjs` covering every method, auth gating, permission approve/deny/cancel, cancel, framing purity, redaction, 0600 enforcement.
  - `npm pack --dry-run` verifies only intended files ship.
  - Opt-in e2e against `oos-wp` and `oos-laravel-app` using test credentials (documented env vars, never committed).
- Version: `0.1.0` initial; every publish bumps patch/minor; adapter versions are independent of the plugin.

### 4.5 Exit criteria

- `node dist/bin` (or packaged bin) speaks ACP v1 end-to-end against both hosts: initialize → auth/setup → session/new → prompt (streamed text + tool call + permission) → cancel → load → list → close.
- stdout purity test passes; config 0600 test passes; token redaction tests pass.
- `npm pack --dry-run` clean; README documents install, setup, profiles, troubleshooting.

---

## Phase 5 — Conformance, Publishing and Registry Submission (2–4 days)

**Goal:** verified listing in `agentclientprotocol/registry`.

### 5.1 Conformance and validation gates

| Gate | Command | Pass condition |
|---|---|---|
| Core + host tests | `lib/core` PHPUnit, `vendor/bin/phpunit tests/acp/`, `php artisan test --filter=Acp` | All green |
| Adapter unit/e2e | `npm test` in `packages/nvoos-acp`; e2e against Docker hosts | All green |
| ACP TCK v1 | `uvx --from git+https://github.com/agentclientprotocol/acp-tck@<tag> acp-tck --auth-method <id> --timeout 90 --report-json tck-report.json -- node dist/bin/nvoos-acp.js` (pointed at a test host; use `--cancel-prompt` that triggers a long tool turn) | Zero MANDATORY failures/untested, zero CAPABILITY failures for advertised capabilities, not auth-blocked, version not mismatched |
| Registry auth check | In a registry checkout with the new `nv-oos/` folder: `python3 .github/workflows/verify_agents.py --auth-check --agent nv-oos` | `Auth OK: ...` |
| Registry build/validation | `SKIP_URL_VALIDATION=1 uv run --with jsonschema .github/workflows/build_registry.py` pre-publish; full run post-publish | Valid; URL/version/icon checks pass |
| Manual client smoke | Zed (and JetBrains if available): install from a local/registry source, run auth flow, prompt, approve/deny a tool, cancel a turn, resume a session | Documented screenshots/notes |
| Secret scan | Search protocol transcripts + stderr logs for the configured token | Zero matches |

Note on TCK and client MCP servers: if v1 MANDATORY rows require accepting/connecting stdio MCP servers and Phase 5 has not yet implemented the MCP client, record the failure in the TCK report and either (a) implement minimal stdio MCP connect + tools/list + tool-proxy callback in this phase (preferred if it is the only MANDATORY gap), or (b) get the owner's explicit acceptance of a documented non-conformance. Do not hide the gap.

### 5.2 Publish and submit

1. Publish `@nvdigitalsolutions/nvoos-acp@0.1.0` to npm with provenance (`npm publish --provenance --access public`), following `docs/project/releases/NPM_PUBLISHING_GUIDE.md` conventions.
2. Fork `agentclientprotocol/registry`; add:
   - `nv-oos/agent.json` (proposal Appendix A; pin `@nvdigitalsolutions/nvoos-acp@0.1.0`),
   - `nv-oos/icon.svg` (16×16, `currentColor`),
   - optional `nv-oos/README.md` if helpful.
3. Run local verifier and build script against the folder.
4. Open the PR; respond to CI/review. After merge, the hourly job owns version bumps.
5. Post-merge: verify `https://cdn.agentclientprotocol.com/registry/v1/latest/registry.json` contains `nv-oos` and the Zed ACP Registry page lists it.

### 5.3 Documentation updates

- `packages/nvoos-acp/README.md`: install, `--setup`, profiles, env vars, security notes, troubleshooting, link to the bridge contract.
- `docs/features/acp-server.md` / `docs/project/ACP_INTEGRATION.md`: new architecture and bridge endpoints, remove `wp_nonce`-style auth method claims and `http+sse` transport claim.
- `docs/developer/acp-bridge-contract.md`: final, with examples.
- Root `README.md` / `docs/QUICK_REFERENCE.md` short pointer where integration lists live.
- `.github/agents/acp.agent.md`: fix stale PHP 7.4 note and the scope description (now `lib/core` + hosts + adapter).
- `docs/project/proposals/README.md`: mark Proposal 208 status.

### 5.4 Exit criteria

- Registry PR merged (or in review with all CI checks green and gates recorded).
- Releases/tag notes include the adapter version, host compatibility, and rollback (disable `enable_acp_server` / unpublish not needed).
- All docs updated; run logs attached to the PR/issue.

---

## Phase 6 — Follow-ups (Gated)

Not part of the MVP approval; revisit when upstream or demand dictates.

| Item | Trigger |
|---|---|
| ACP v2 dual-stack (`AcpProtocolV2` + router) | v2 Preview → stable; a target client requests v2; official SDK router non-experimental |
| Agent OAuth / PKCE via site OAuth | Owner asks for no-config browser sign-in beyond the loopback form; site OAuth authorize/token contract fits |
| Streamable HTTP transport adapter | Transport RFD stabilizes and clients ship support |
| Client MCP servers polish, tool-proxy hardening | After Phase 5 MCP client lands |
| Slash commands, plans, session titles config options, subagent mapping (NV oOS multi-agent teams) | Product demand |
| Binary distributions (`darwin-*`, `linux-*`, `windows-*`) + preview channel | No-Node user demand; release engineering capacity |
| Content Graph standalone ACP consolidated onto `lib/core` | Package dependency shape allows |
| Session store upgrade (custom table/DB) if transients limit retention | Observed TTL pain |

---

## Cross-Cutting Test Plan

| Layer | Command | Notes |
|---|---|---|
| `lib/core` | `lib/core/vendor/bin/phpunit tests/Unit/Application/Acp/` | New ACP unit suite + golden fixtures |
| WordPress plugin | `vendor/bin/phpunit tests/acp/`; `composer run lint`; `composer run lint:compat` | Include auth negatives, stream order, permission round-trip |
| Laravel | `docker exec oos-laravel-app php artisan test --filter=Acp`; `php artisan test` | After skeleton sync + `octane:reload` |
| Adapter | `npm test` in `packages/nvoos-acp`; `npm run typecheck`; `npm pack --dry-run` | Zero runtime deps |
| E2E | Adapter e2e against `oos-wp` (`localhost:8000`) and `oos-laravel-app` (`localhost:8001`) | Deterministic mock tool for approvals; env-gated |
| Conformance | `acp-tck` v1 with `--auth-method`, `--report-json` | Attach report to PR |
| Registry | `verify_agents.py --auth-check --agent nv-oos`; `build_registry.py` | Run in a registry checkout |
| Security | Negative tests: unauth 401, cross-session `-32002`, foreign assistant `-32002`, permission deny/cancel/disconnect, token scan of transcripts/logs | Part of each suite |

---

## Rollback Plan

- **Per phase:** everything is gated by `enable_acp_server`. Turning the setting off unmounts all ACP routes; existing chat/console surfaces are untouched.
- **WordPress:** revert the phase PRs; the ACP legacy routes can be restored if a consumer still relies on them pre-release.
- **Laravel:** revert the skeleton route/controller PRs and sync; no migration if the session store uses cache/transients; if a DB table is added, drop it in a down migration.
- **Adapter:** npm versions are immutable; publish a patch/fix or deprecate a broken version; registry auto-updates from npm `latest` (keep `latest` on a known-good stable only).
- **Registry:** the entry can be removed or fixed via a follow-up PR to `agentclientprotocol/registry`; the CDN registry is rebuilt on merge.

---

## Effort Summary

| Phase | Min | Max |
|---|---|---|
| 0 — Decisions & fixtures | 1 | 1 |
| 1 — `lib/core` ACP core | 4 | 6 |
| 2 — WordPress host | 4 | 6 |
| 3 — Laravel host parity | 3 | 5 |
| 4 — stdio adapter package | 5 | 8 |
| 5 — Conformance & registry | 2 | 4 |
| **Total (dual-host MVP)** | **19** | **30** |
| WordPress-only path (0,1,2,4,5) | 16 | 25 |

---

## Appendix — Key commands

```sh
# Core
cd lib/core && vendor/bin/phpunit tests/Unit/Application/Acp/

# WordPress plugin
vendor/bin/phpunit tests/acp/
composer run lint
composer run lint:compat

# Laravel (inside container, after skeleton→app sync)
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan optimize:clear
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan octane:reload
MSYS_NO_PATHCONV=1 docker exec oos-laravel-app php artisan test --filter=Acp

# Adapter
cd packages/nvoos-acp
npm test
npm run typecheck
npm pack --dry-run

# Conformance
uvx --from git+https://github.com/agentclientprotocol/acp-tck@<tag> acp-tck \
  --auth-method nvoos-connect \
  --timeout 90 --report-json tck-report.json \
  -- node dist/bin/nvoos-acp.js

# Registry (in a checkout of agentclientprotocol/registry containing nv-oos/)
python3 .github/workflows/verify_agents.py --auth-check --agent nv-oos
SKIP_URL_VALIDATION=1 uv run --with jsonschema .github/workflows/build_registry.py
```
