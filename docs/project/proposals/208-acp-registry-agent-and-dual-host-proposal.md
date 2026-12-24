# Proposal 208 — ACP Registry Agent & Dual-Host ACP Support

**Status:** ✅ IMPLEMENTED (2026-12-14) — Phases 1–4 shipped and locally green; Phase 5 local gates pass. External publish/TCK/registry-submission actions remain pending (see [Implementation Status](#implementation-status-2026-12-14)).
**Date:** 2026-12-14
**Estimated effort:** 19–30 dev-days across six phases (§8). The WordPress-to-registry path (Phases 0–2, 4–5) is 16–25 dev-days; Laravel parity (Phase 3) adds 3–5 dev-days and can run in parallel with Phase 4 once the bridge contract is frozen.
**Priority:** HIGH — unlocks the official ACP Registry listing and protocol-level IDE support (Zed, JetBrains) for both NV oOS runtimes.
**Author:** NV oOS coding agent (Zed)
**Relates to:** 015 (MCP `2026-07-28`) · 041 (Remote Sites) · 055 (MCP Gateway) · 061 (MCP Registry publishing) · 099 (ChatGPT OAuth 2.1) · 149 (Laravel admin parity) · 159 (machine principal) · 190 (OpenAI-compatible facade) · 206 (Tailscale/Aperture private plane) · 207 (Tailscale remote agent access)
**Skills:** `mcp-ai-wpoos-laravel-runtime` · `mcp-ai-wpoos-gateway-ops` · `mcp-ai-wpoos-git-ops` · `mcp-ai-wpoos-spa-rest-contract` · `mcp-ai-wpoos-polyglot-boundary`
**Research ledger:** [`208-acp-registry-agent-and-dual-host-research.md`](./208-acp-registry-agent-and-dual-host-research.md)
**Implementation plan:** [`208-acp-registry-agent-and-dual-host-implementation-plan.md`](./208-acp-registry-agent-and-dual-host-implementation-plan.md)
**Prior documents:** [`docs/project/ACP_INTEGRATION.md`](../ACP_INTEGRATION.md) · [`docs/project/architecture-decisions/RFD_ACP_INTEGRATION.md`](../architecture-decisions/RFD_ACP_INTEGRATION.md) · [`docs/features/acp-server.md`](../../features/acp-server.md) — all three describe the pre-registry HTTP+SSE design and are superseded for transport/registry purposes by this proposal.

---

## Implementation Status (2026-12-14)

Phases 1–4 are implemented and locally green. Phase 5's local gates pass; the remaining Phase 5 items need credentials or external network actions and were **not** performed in this workspace.

| Area | Implementation | Verification |
|---|---|---|
| Shared core | `lib/core/src/Application/Acp/**` + ACP contracts + `ToolRegistry` approval-broker hook + `ChatOrchestrator` SSE seam | `lib/core` PHPUnit ACP suites green |
| WordPress host | `includes/acp/**` thin adapters, authenticated HTTP bridge (`POST /acp`, `/acp/prompt`, `/acp/permission`; `GET /acp/sse` → 410; `/acp/tool-result` → 404), approval broker wiring, federation block | `tests/acp/*` green |
| Laravel host | `lib/laravel-adapter` cache stores, principal factory, DI bindings; `docker/laravel/app-skeleton` `Acp*` controllers, middleware, routes, throttle, settings catalogue/coverage | Adapter `--filter "Acp|ServiceProviderTest"` + Laravel feature `--filter=Acp` green |
| Local stdio adapter | `packages/nvoos-acp` — `@nvdigitalsolutions/nvoos-acp@0.1.0`, MIT, zero runtime dependencies; CLI (`--setup`, `--check`, stdio agent), 0600 config, privilege checks, backend auto-detection, SSE prompt streaming, permission relay, cancellation, session load/list/profile support, client stdio MCP server launch + `initialize` handshake (non-stdio transports rejected; env never echoed) | `npm test` 47/47 green; `npm pack --dry-run` clean; **ACP TCK v0.5.0 (protocol v1): CONFORMANT** — 38 MANDATORY, 14 CAPABILITY, 21 ADVISORY, 4 INFORMATIONAL passed; 0 failures (adapter backed by `test/tck-host.mjs`, `--auth-method nvoos-connect --cancel-prompt hang`) |
| Registry staging | `packages/nvoos-acp/registry/nv-oos/agent.json` + `icon.svg` (16×16 `currentColor`), pinned `@nvdigitalsolutions/nvoos-acp@0.1.0`; not submitted upstream | `SKIP_URL_VALIDATION=1 build_registry.py` accepted the entry (`Added agent: nv-oos v0.1.0`, 48 agents built); `verify_agents.py --auth-check` pending npm publish (and the Windows verifier cannot spawn bare `npx`, `FileNotFoundError`) |
| Docs | `docs/developer/acp-bridge-contract.md`, `docs/features/acp-server.md`, `docs/project/ACP_INTEGRATION.md`, RFD, `.github/agents/acp.agent.md`, `packages/nvoos-acp/README.md`, `packages/README.md`, root README + quick reference | Updated |

**Not yet performed (external actions):** `npm publish --provenance --access public` for `@nvdigitalsolutions/nvoos-acp@0.1.0`; `agentclientprotocol/registry` PR + `verify_agents.py --auth-check` (requires the package to exist on npm); manual Zed/JetBrains smoke test; opt-in `npm run test:e2e` against the live Docker WordPress/Laravel hosts (the TCK run used the mock test host). See the plan's cross-cutting test plan for commands.

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **The ACP Registry entry is a local stdio adapter package, not the WordPress/Laravel site.** One npm package `@nvdigitalsolutions/nvoos-acp`, registry id `nv-oos` (matching the existing `registry_id` in the `.well-known/ai-peer` document). | The site keeps its existing deployment model. Users install the adapter once from their IDE's registry page and point it at one site + assistant. |
| D-2 | **The adapter is the ACP conformance boundary. Host HTTP endpoints are a private NV oOS *bridge contract*, not a claimed ACP transport.** | We do not advertise `http+sse` as an ACP transport, and we do not implement the Streamable HTTP RFD now. Endpoint naming uses `mcp-ai/v1/acp/...` and `/api/v1/acp/...` only as a bridge API, versioned separately (`X-NVoOS-Bridge-Version`). |
| D-3 | **Share the ACP protocol + application logic in `lib/core`** (`Nvoos\Core\Application\Acp\*`, `Nvoos\Core\Domain\Contract\Acp*`). WordPress and Laravel hosts implement thin transports and stores only. | One implementation instead of the current WordPress copy plus the Content Graph standalone copy. `lib/core` is PHP `^8.2`; the WordPress plugin is `>=8.1`, so the shared layer lives in the `nvoos/core` package and the plugin continues to bundle/require it as it already does. |
| D-4 | **Target ACP v1 stable for GA.** A version-adapter seam (`AcpProtocolV1`, later `AcpProtocolV2`) isolates wire shapes from application logic. v2 Preview is out of MVP scope. | The spec's own migration guidance is followed: shared application logic, separate version-specific wire adapters; no generic v1↔v2 payload translation. Revisit v2 when the TypeScript/Rust SDK routers are non-experimental and at least one target client requests it. |
| D-5 | **MVP authentication is terminal auth plus an agent-auth browser flow, both served by the adapter.** The adapter advertises `{ id: "nvoos-connect", name: "Connect an NV oOS site", type: "agent" }` and — only when the client sends `clientCapabilities.auth.terminal: true` — `{ id: "nvoos-setup", name: "Set up from the terminal", type: "terminal", args: ["--setup"] }`. Agent auth opens a loopback page on `127.0.0.1` where the user enters site URL + credential; terminal auth prompts in the terminal. Both persist one config file at `~/.config/nvoos-acp/config.json` with mode `0600`. | Satisfies the registry's auth check (the validator's `parse_auth_methods` defaults to `agent`), works in clients without terminal capability, and needs no site-side auth endpoint. `logout` deletes the stored credential and advertises `agentCapabilities.auth.logout: {}`. No OAuth/PKCE in MVP. |
| D-6 | **Sessions are host-persisted and principal-scoped.** A `AcpSessionStoreInterface` port holds session metadata (`assistant_id`, `cwd`, `title`, `updated_at`, principal/tenant) and message history for `session/load` replay. | WordPress: existing transient store upgraded (longer TTL or existing transcript repository — OQ-4/Phase 0 spike). Laravel: cache/database store. Sessions are bound to principal + tenant + assistant; unknown/foreign sessions answer `-32002` with `data.sessionId`. |
| D-7 | **Assistant binding precedence:** adapter config (`--assistant` / `NVOOS_ASSISTANT` / profile) → `session/new` response `configOptions` assistant selector when the site exposes multiple assistants. The default is the site's configured default assistant when no id is supplied. | Users get one default assistant and can switch assistants per session where the host returns an assistant catalogue. |
| D-8 | **`session/prompt` execution is streamed from the host via SSE and relayed as ACP `session/update` notifications.** The adapter opens `POST …/acp/prompt` and translates bridge events 1:1 to ACP updates; `stopReason` is returned when the stream ends. | Fixes the current block-then-single-update behaviour. Exact event mapping is in Appendix B and the plan's Phase 1/2 mapping tables. |
| D-9 | **Tool permissions map to ACP `session/request_permission` through a new `ToolApprovalBrokerInterface` consulted by `ToolRegistry` on `KIND_ASK`.** Without a broker wired, the existing fail-closed `approval_required` behaviour is preserved. | The dead `acp_require_approval` setting is wired to the ACP bridge policy: when enabled, tools whose `tools/pre_execute` waterfall returns `ask` round-trip through the client with `allow_once` / `allow_always` / `reject_once` / `reject_always`. Remembered decisions are stored host-side per session/principal. Disconnect or cancel answers `cancelled` and fails closed. |
| D-10 | **Capabilities are advertised only when implemented.** `initialize` drops the current false claims (`loadSession`, `image`, `mcpCapabilities.http`). MVP advertises `loadSession` only after replay works; `promptCapabilities.embeddedContext` only; no MCP client server capability until Phase 5 implements stdio MCP server connections; `sessionCapabilities.list` / `delete` / `close` / (optional `resume`, `title`, `systemPrompt`) per implementation. | Clients and the TCK trust capability negotiation; over-advertising is a conformance failure. |
| D-11 | **Registry distribution is `npx` only in MVP, pinned exact version, repository `nvdigitalsolutions/mcp-ai-wpoos`, license MIT with `license_url` pointing at `packages/nvoos-acp/LICENSE`.** `/icon.svg` is 16×16 monochrome `currentColor`. No binaries in MVP. | Matches the registry schema and the `claude-agent-acp` package-first pattern, and follows the repo's MIT default for `packages/` (Proposal 174): the adapter is newly authored with no GPL derivation. Binaries are a later optional channel. Version bumps flow automatically from npm hourly after merge. |
| D-12 | **Laravel parity is in scope and reuses the same bridge contract under `/api/v1/acp`.** Routes sit in the authenticated tenant group with `auth:sanctum,auth0`, `ResolveApiTenant`, `scope:estate,assistant`, a dedicated `throttle:acp` limiter, and are gated on `enable_acp_server` (`NVOOS_ACP_SERVER`). Assistant-bound tokens use the existing `oos-assistant-<id>` convention. | Both hosts ship the same feature. The setting stops being inert (Laravel) and the `coverage.json` `wordpress` bucket for `acp_require_approval` is corrected when wired. |
| D-13 | **Security hardening of the existing ACP routes is an in-scope prerequisite, not a follow-up.** `permission_callback` must authenticate via the existing REST authenticator; all session operations enforce principal + tenant + assistant ownership; SSE channels bind to an authenticated session; credentials never appear in logs, `_meta`, updates, or error strings. | Fixes the current unauthenticated ACP transport (`check_permissions` returns `true`). The proposal treats this as a P0 defect release-blocking the registry listing. |
| D-14 | **Content Graph AI Platform's standalone ACP copy is frozen, brought to the same `authMethods` shape immediately, and retired onto `lib/core` when that package is available to it.** | No third implementation. The standalone copy remains only as a stop-gap between Phases 2 and 6. |
| D-15 | **Conformance gates:** `acp-tck` v1 (zero MANDATORY failures, zero CAPABILITY failures for advertised capabilities, auth not blocked), `verify_agents.py --auth-check --agent nv-oos`, PHPUnit (WP + `lib/core`), Laravel `php artisan test`, adapter vitest + e2e against Docker `oos-wp` and `oos-laravel-app`, and negative security tests. | Nothing is submitted to the registry until every gate is green and recorded. |
| D-16 | **No runtime Node requirement for site operators.** The adapter is an editor-side npm package; the WordPress/Laravel servers never execute Node. | Keeps shared hosting/WordPress.org compatibility intact. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | Confirm registry id `nv-oos` and npm package name `@nvdigitalsolutions/nvoos-acp`. | `nv-oos` (already in the federation document) and `@nvdigitalsolutions/nvoos-acp` (matches `nvoos-mcp-bridge`/`nvoos-mcp-client` scope). | Phase 0 |
| OQ-2 | Adapter license: GPL-3.0-or-later or MIT? | **Resolved (2026-12-14): MIT.** The adapter is newly authored TypeScript with no GPL-derived source, matches the `packages/` MIT default, and stays usable by GPL and proprietary consumers; `license_url` points at `packages/nvoos-acp/LICENSE`. | Phase 0 |
| OQ-3 | Which credential should the adapter use by default: existing assistant bearer credential (`cred_…`) or a dedicated ACP-scoped credential? | Start with the existing assistant credential if it authenticates the bridge routes and resolves to the assistant/user (Phase 0 spike S-7). Add a dedicated scope only if existing credentials cannot be tightly bound to one assistant. | Phase 0 / Phase 2 |
| OQ-4 | Session store on WordPress: extended transients, existing transcript repository, or a small custom table? | Reuse the existing transcript repository for message history and a transient/meta record for ACP session metadata if it meets replay and scoping needs; otherwise add a lightweight store through the existing repository layer. Decide in the Phase 0 spike. | Phase 0 / Phase 2 |
| OQ-5 | Multiple assistants per site: default-only, config option, or both? | Both: a configured default plus a `configOptions` `assistant` selector when the site returns more than one assistant. | Phase 4 |
| OQ-6 | Multi-site usage: profiles in one config or one config per site? | Profiles (`default` + named profiles) in one config file, selected with `--profile` or `NVOOS_PROFILE`. | Phase 4 |
| OQ-7 | Binary distributions (no-Node users) — now or later? | Later (Phase 6). MVP is `npx`. | — |
| OQ-8 | Should `acp_require_approval` default to on for sites enabling ACP? | Default on for tools whose policy returns `ask`; keep `allow_once` / `reject_once` as the default option set, and respect chat-profile read-only mode regardless of ACP settings. | Phase 2 |
| OQ-9 | How is host bridge compatibility negotiated? | Adapter sends `X-NVoOS-Bridge-Version: 1` on every bridge request and records the host's reported version from `initialize`; mismatch produces a clear stderr hint and a protocol error on incompatible calls. | Phase 0 |
| OQ-10 | Do we adopt the Streamable HTTP transport when the RFD stabilizes? | Track only (spike S-8). The bridge contract isolates transport; swapping the adapter's host client is a later, contained change. | Phase 6 |

---

## 1. Executive Summary

The question that produced this proposal was: *"Would I be able to add an assistant configured to a WP site to the ACP registry?"*

**Yes — but not by registering the site or the assistant.** The ACP Registry ([registry live announcement](https://zed.dev/blog/acp-registry), [registry repository](https://github.com/agentclientprotocol/registry)) lists *agent distributions*: a folder with `agent.json` and an icon describing an npm/PyPI package or platform binaries that an ACP client spawns locally and talks to over **stdio**. A configured WordPress assistant is a remote, per-site, credential-bound runtime; it cannot be an entry. It can be reached through a **local stdio adapter** that is generic in the registry and configured per user (site URL, assistant, credential). That adapter is what gets registered, and it is what makes the same NV oOS assistant usable from Zed, JetBrains, and every other ACP client.

The second question was whether that adapter must also work with the **Laravel backend**. Yes: NV oOS is one engine with two hosts (`lib/core` behind WordPress and Laravel), and an adapter that only spoke WordPress routes would split the product. Today the Laravel runtime has the `enable_acp_server` setting, the settings-catalogue description, and a feature flag — and no ACP implementation at all. The WordPress runtime has an ACP implementation that is incomplete and does not match the protocol (flat-string `authMethods`, unauthenticated routes, a blocking prompt path with a single queued update, no history replay despite advertising `loadSession`, no permission flow, a dead `acp_require_approval` setting).

The proposal is therefore a three-layer programme:

1. **Shared ACP application layer in `lib/core`** — JSON-RPC dispatcher, session manager, chat bridge, content/tool-call mapping, approval broker contract, and a version-adapter seam so ACP v2 can be added later without rewriting application logic.
2. **Two thin host transports exposing a private *bridge contract*** — WordPress REST (`mcp-ai/v1/acp`, `…/acp/prompt`, `…/acp/permission`) and Laravel REST (`api/v1/acp`, `…/acp/prompt`, `…/acp/permission`) — both authenticated, tenant/assistant scoped, streaming `session/prompt` over SSE, and wiring tool approvals through `session/request_permission`.
3. **A zero-runtime-dependency stdio adapter package (`@nvdigitalsolutions/nvoos-acp`)** — the ACP agent process clients spawn. It speaks ACP v1 on stdio, relays to the host bridge, handles terminal and browser (agent-auth) setup, and is submitted to `agentclientprotocol/registry` as `nv-oos` with an `npx` distribution and a 16×16 monochrome icon.

The security work is not peripheral. The current WordPress transport returns `true` from `permission_callback`, so the ACP JSON-RPC surface is effectively unauthenticated; the registry check itself is a live stdio handshake that rejects anything non-JSON on stdout and requires a typed `authMethods` object list; and ACP security guidance makes the agent responsible for honouring permission outcomes, scoping sessions per user, and never leaking credentials into `_meta`, updates, lists, or logs. Phase 2 includes fixing these as release blockers.

**Recommendation:** approve all phases 0–5 (19–30 dev-days). The fastest defensible cut is the WordPress path to a registry listing (Phases 0, 1, 2, 4, 5 — 16–25 dev-days) with Laravel parity (Phase 3 — 3–5 dev-days) landing alongside Phase 4/5 so the listing is truthful for both runtimes. Phase 6 (v2, binaries, OAuth reuse, Streamable HTTP) is gated on upstream movement.

---

## 2. Problem Statement

### 2.1 The registry cannot represent a configured site

An ACP client (Zed, JetBrains, etc.) installs a registry entry by fetching a distribution and spawning it as a local process. The process is launched in an isolated sandbox/home during validation and in the user's environment thereafter; it speaks newline-delimited JSON-RPC on stdin/stdout. There is no registry field for a site URL, a per-user assistant, a bearer credential, or a remote transport. The existing federation document already reserves `registry_id: "nv-oos"` in the `.well-known/ai-peer` ACP block, but no registry manifest or adapter package exists.

### 2.2 The current WordPress ACP implementation is incomplete and non-conformant

Verified from the codebase (research ledger §9.1):

- `includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php` returns `true` from `check_permissions()` on both routes; the dispatcher performs no authentication; sessions depend on `get_current_user_id()` outside the REST auth context.
- `includes/acp/class-wp-mcp-ai-acp-jsonrpc-dispatcher.php` returns `authMethods` as a flat string array (`wp_nonce`, `bearer_credential`, …), which is not the ACP `AuthMethod[]` shape and fails the registry auth check when parsed. There is no `authenticate`, `logout`, `auth/status`, `session/delete`, `session/resume`, `session/close`, or `session/set_config_option`.
- `session/load` is advertised via `loadSession: true` but returns `{sessionId}` without replaying history; `session/list` returns `{id}` objects instead of `SessionInfo`; `session/new` ignores `cwd` and `mcpServers` and has no assistant binding.
- `session/prompt` calls `WP_MCP_AI_Chat_Service::process_chat_request()` synchronously, emits one `agent_message_chunk` into a transient, and relies on a separate 300 s polling SSE endpoint. There is no `tool_call` / `tool_call_update`, no `session/request_permission`, no `session/cancel` reach into the orchestrator, and no stop-reason mapping.
- `acp_require_approval` is defined in the admin UI and referenced nowhere in runtime code.
- `bin/acp-shim.php` is an architectural placeholder that always returns `-32000`.
- The standalone Content Graph AI Platform plugin carries a second, namespaced copy of the same classes.
- The federation `.well-known/ai-peer` document advertises `http+sse` ACP transport and capability flags that do not match reality.

### 2.3 The Laravel runtime has no ACP surface

`lib/laravel-adapter/config/nvoos.php` defines `enable_acp_server` via `NVOOS_ACP_SERVER` (default `false`); `SettingsStore` maps the `acp_server` flag; the settings catalogue promises `/acp` REST routes and `.well-known/ai-peer` advertising. None of these exist: no routes in `docker/laravel/app-skeleton/routes/{api,ai,web}.php`, no controller, no dispatcher, no `.well-known/ai-peer`. `lib/core` has no ACP namespace; only `GetSiteSummaryTool` reads the flag. `coverage.json` classifies `enable_acp_server` as enforced and `acp_require_approval` as WordPress-only ("changing it here has no effect on either runtime").

### 2.4 Users expect three things the current design cannot deliver

1. **Install once from the IDE.** Registry entry → install → authenticate against their site → pick an assistant → chat with tools.
2. **Real IDE-grade behaviour.** Streaming tokens, visible tool calls with statuses, permission prompts for risky tools, cancellation that actually stops work, session history and resume, clear errors.
3. **Parity across NV oOS runtimes.** A WordPress site and a Laravel estate should present the same adapter experience with the same bridge contract.

### 2.5 Security debt blocks a public listing

Listing an adapter in a public registry invites arbitrary sites and credential holders to connect. The host routes currently accept unauthenticated dispatches; session ownership checks exist only inside an HTTP request where `get_current_user_id()` is populated by WordPress cookie auth, which does not apply to bearer credentials from a CLI adapter. Credentials must never appear in client-visible updates, `_meta`, logs, or error strings, and the approval flow must fail closed when a client disconnects or cancels.

---

## 3. What the ACP Ecosystem Requires (verified summary)

Full citations and nuances are in the research ledger. The requirements that constrain this proposal:

| Requirement | Consequence for NV oOS |
|---|---|
| Registry entries are local distributions (`npx` / `uvx` / `binary`) launched over stdio | Ship `@nvdigitalsolutions/nvoos-acp`; no direct site listing |
| `agent.json` schema + 16×16 monochrome `currentColor` SVG icon + `license_url` + pinned version (no `@latest`) | CI-validated manifest and icon in a PR to `agentclientprotocol/registry` |
| Auth check spawns the distribution and sends `initialize`; `authMethods` must be an array of objects with `type` resolving to `agent` or `terminal`; its client does **not** send `auth.terminal` | Advertise an `agent`-type method unconditionally; add the `terminal` method only when the client advertises terminal support |
| Stdout must contain nothing but valid ACP JSON-RPC lines | All logs/diagnostics go to stderr; strict NDJSON framing |
| Registry validator sandbox uses a temp `HOME` and minimal env; per-user config cannot live in `agent.json` | Config lives in `~/.config/nvoos-acp/config.json` (0600) written by the adapter's own auth flows; env overrides (`NVOOS_SITE_URL`, `NVOOS_TOKEN`, `NVOOS_ASSISTANT`) supported for CI/heads |
| Registry versions auto-bump hourly from npm/PyPI/GitHub Releases | Publish stable versions only to `latest`; every release must keep the host bridge contract compatible (semver on the adapter; bridge-version header) |
| ACP v1 baseline: `session/new`, `session/prompt`, `session/cancel`, `session/update`; `initialize` negotiation; typed error codes | Shared dispatcher implements all baseline methods; version negotiation returns `1` for v1 requests and handles later-version requests by selecting `1` |
| `session/load` must replay history; `session/list` returns `SessionInfo`; config options and capabilities are trustworthy | Advertise only implemented capabilities; implement replay before advertising `loadSession` |
| `session/request_permission` is a server→client request with `allow_once` / `allow_always` / `reject_once` / `reject_always`; unrecognised outcomes are never approval | Host `tools/pre_execute` `ask` decisions reach the client through the adapter; outcomes are matched by `optionId`; disconnect/cancel → fail closed |
| Cancellation is a notification; the pending prompt must answer `stopReason: "cancelled"` | Adapter relays `session/cancel` to the host; host sets `CancellationToken`; stream ends with `done` / `cancelled` |
| v2 is Preview; keep version-specific wire adapters behind shared application logic | `AcpProtocolV1` seam in `lib/core`; no generic v1↔v2 translation |
| TCK v1 includes stdio MCP servers accepted and connected on `session/new` | Plan includes an adapter MCP stdio client + tool-proxy round-trip (Phase 4/5) or an explicit documented non-conformance decision |
| ACP security: no secrets in `_meta`/logs/updates; sessions scoped per user; permission outcomes honoured | Explicit security architecture (§6) and negative test matrix (§9) |

---

## 4. Options Considered

| Option | Description | Verdict |
|---|---|---|
| **A. Register the site/assistant directly** | Publish a registry entry pointing at the WordPress/Laravel endpoint or a per-site package. | **Rejected.** The registry has no remote endpoint or per-user configuration; clients spawn local stdio processes. |
| **B. Keep the existing HTTP+SSE ACP surface as the agent contract** | Adapter forwards stdio to `/wp-json/mcp-ai/v1/acp` + `/acp/sse`. | **Rejected.** The surface is non-standard, incomplete, cannot express bidirectional permission requests, and is unauthenticated. Kept only as the internal bridge shape, reworked. |
| **C. Shared `lib/core` ACP + private host bridge API + stdio adapter** | Recommended architecture in §5. | **Selected.** One protocol implementation, both hosts, a truthful conformance boundary at the adapter, and a clean upgrade path to v2/Streamable HTTP. |
| **D. Bridge the adapter to the OpenAI-compatible facade** | Use `/api/v1/openai/v1/chat/completions` (Laravel, Proposal 190) for chat only. | **Rejected for the listing.** Loses ACP session lifecycle, streamed tool events, and permissions; acceptable only as an emergency fallback, not the product. |
| **E. Wait for Streamable HTTP RFD / implement it on the site** | Serve ACP remotely with `Acp-Connection-Id`/`Acp-Session-Id`, long-lived GET streams, HTTP/2, WebSocket. | **Deferred.** RFD is active, not core; WordPress shared hosting and PHP-FPM workers make long-lived streams expensive; clients do not expect it yet. Track only (S-8). |
| **F. Proxy-chain conformance (`proxy/initialize`)** | Wrap the adapter as an ACP proxy component. | **Not now.** No client or registry requirement; the adapter is a terminal agent. Revisit if shared context-injection proxies become desirable. |

---

## 5. Reference Architecture

```text
┌───────────────────────────────────────────────────────────────────────────────┐
│  ACP client (Zed, JetBrains, …)                                               │
│  spawns the adapter as a stdio subprocess, speaks ACP v1 JSON-RPC (NDJSON)    │
└───────────────────────────────────┬───────────────────────────────────────────┘
                                    │ stdin/stdout (stdio is the conformance boundary)
                                    ▼
┌───────────────────────────────────────────────────────────────────────────────┐
│  packages/nvoos-acp — @nvdigitalsolutions/nvoos-acp  (the registry agent)     │
│  CLI: nvoos-acp [--profile p] [--setup] [--check] [--version]                 │
│  • JSON-RPC peer (requests + server→client requests, notifications)           │
│  • protocol-v1 handlers: initialize, authenticate, logout, session/*          │
│  • auth: agent-auth loopback browser flow + terminal-auth --setup             │
│  • config: ~/.config/nvoos-acp/config.json (0600) + env overrides             │
│  • backend bridge client: unary JSON-RPC + SSE prompt stream + permission POST│
│  • (later) stdio MCP client for client-provided mcpServers                    │
└───────────────┬───────────────────────────────────────────┬───────────────────┘
                │ HTTPS: Authorization: Bearer cred_…        │ (same bridge contract)
                │ X-NVoOS-Bridge-Version: 1                 │
                ▼                                           ▼
┌───────────────────────────────────────┐  ┌────────────────────────────────────┐
│ WordPress host                        │  │ Laravel host                       │
│ POST /wp-json/mcp-ai/v1/acp           │  │ POST /api/v1/acp                   │
│ POST /wp-json/mcp-ai/v1/acp/prompt    │  │ POST /api/v1/acp/prompt            │
│ POST /wp-json/mcp-ai/v1/acp/permission│  │ POST /api/v1/acp/permission        │
│ auth: REST authenticator (cred/nonce) │  │ auth: sanctum/auth0 + tenant + scope│
│ gate: enable_acp_server               │  │ gate: enable_acp_server            │
│ includes/acp/* thin adapters          │  │ app/Http/Controllers/Acp*          │
└───────────────┬───────────────────────┘  └─────────────────┬──────────────────┘
                │                                            │
                └────────────────────┬───────────────────────┘
                                     ▼
┌───────────────────────────────────────────────────────────────────────────────┐
│  lib/core — Nvoos\Core\Application\Acp\*   (framework-agnostic, PHP ^8.2)     │
│  AcpJsonRpcDispatcher · AcpSessionManager · AcpChatBridge · AcpContentMapper  │
│  AcpToolCallMapper · AcpApprovalBroker · AcpProtocolV1 (wire shapes)          │
│  Domain/Contract: AcpSessionStoreInterface · ToolApprovalBrokerInterface      │
│  Existing engine: ChatOrchestrator · ToolRegistry · CancellationToken · Sse   │
└───────────────────────────────────────────────────────────────────────────────┘
```

### 5.1 Shared ACP application layer (`lib/core`)

New namespace `Nvoos\Core\Application\Acp` plus contracts under `Nvoos\Core\Domain\Contract`:

| Component | Responsibility |
|---|---|
| `AcpJsonRpcDispatcher` | Validates JSON-RPC 2.0 envelopes, enforces pre-initialize rules, routes methods, maps domain errors to ACP error codes (`-32600`, `-32601`, `-32602`, `-32000`, `-32002`, `-32800`), returns `null` for notifications. |
| `AcpProtocolV1` | Owns v1 wire shapes: `initialize` result builder (capability gating from client capabilities), `authMethods` objects, session method params/results, `SessionInfo`, `configOptions`, `session/update` payloads. The future `AcpProtocolV2` replaces only this layer. |
| `AcpSessionManager` | Session lifecycle against `AcpSessionStoreInterface`: create (assistant binding + principals), load (history), list (cursor pagination), delete, resume, close, cancel flags, title/updatedAt maintenance, ownership enforcement. |
| `AcpChatBridge` | Runs the turn through `ChatOrchestrator::handleChatStreaming()` with a capturing `SseHandler` subclass, translates orchestrator events into v1 `session/update` notifications, maps stop reasons, and emits prompt completion. |
| `AcpContentMapper` | ACP ContentBlock ↔ NV oOS chat message mapping; `text` + `resource` (embeddedContext) in MVP; explicit rejection of unadvertised block types with `-32602`. |
| `AcpToolCallMapper` | Tool slug → `toolCallId` / `title` / `name` / `kind` / `locations` / `rawInput` / `rawOutput`; status transitions; redaction policy for arguments/results. |
| `AcpApprovalBroker` | Implements `ToolApprovalBrokerInterface`; converts a `PreToolDecision::ask` into a permission request sent over the host's client channel (SSE event → adapter → client → POST back), waits with timeout/cancellation, remembers `allow_always` / `reject_always` outcomes per session, and fails closed on disconnect/cancel/unknown outcomes. |
| `AcpEventCapture extends SseHandler` | Overrides `sendHeaders` / `sendEvent` / `sendDone` to capture orchestrator events in memory/callbacks instead of writing to HTTP. (`SseHandler` is non-final; no engine change is required for the capture itself.) |
| `ToolApprovalBrokerInterface` (Domain contract) | Consulted by `ToolRegistry` when `tools/pre_execute` returns `KIND_ASK`; when unset, current fail-closed `approval_required` behaviour is unchanged. |

Design rules carried from the engine's conventions: no framework code in `lib/core`; collaborators arrive through constructors; ACP is a new protocol surface beside `OpenAi`, `Chat`, and `Workflow` — it does not duplicate provider logic or tool implementations; every error is typed.

### 5.2 Bridge contract (private, host-agnostic)

The adapter speaks this contract to either host. It is documented in `docs/developer/acp-bridge-contract.md` (Phase 0 deliverable) and versioned with `X-NVoOS-Bridge-Version: 1`.

| Endpoint | Method | Purpose | Response |
|---|---|---|---|
| `<base>/acp` | POST | Unary JSON-RPC dispatch: `initialize` (host identity/capabilities/auth methods), `session/new`, `session/load`, `session/list`, `session/delete`, `session/resume`, `session/close`, `session/set_config_option`, `session/cancel`, `authenticate`/`logout` (host-side capability check when applicable). | `application/json` JSON-RPC result/error |
| `<base>/acp/prompt` | POST | Start a prompt turn: `{ sessionId, prompt, messageId? }`. | `text/event-stream` events: `update` (ACP `SessionUpdate` object), `permission` (`{requestId, toolCall, options}`), `done` (`{stopReason}`), `error` (JSON-RPC error object) |
| `<base>/acp/permission` | POST | Resolve a pending permission: `{ sessionId, requestId, outcome }` where outcome matches ACP `RequestPermissionOutcome`. | `{ok: true}` or JSON-RPC error |
| `<base>/acp/tool-result` | POST (Phase 5) | Deliver the result of an adapter-side MCP tool call back to the host turn. | `{ok: true}` or JSON-RPC error |

Rules:

- All endpoints require the same authentication as chat; unauthenticated requests return 401/403, feature-disabled hosts return 404.
- `session/cancel` sets the `CancellationToken` for the turn; the stream finishes with `done: {stopReason: "cancelled"}`.
- A turned-off feature (`enable_acp_server` false) hides all endpoints.
- Response shape is JSON-RPC 2.0; HTTP status is always 200 for well-formed JSON-RPC envelopes (auth/permission failures are HTTP errors before dispatch).
- `GET …/acp/sse` is deprecated in the same release and removed in the following minor; the prompt stream replaces it.

### 5.3 Session storage and assistant binding

- `AcpSessionStoreInterface` stores: `session_id` (opaque, `sess_` + CSPRNG), principal id, tenant/estate id, `assistant_id`, `cwd`, `title`, `created_at`, `updated_at`, message log (for replay), remembered permission decisions, and cancellation flag.
- WordPress implementation: repository/transient hybrid decided in Phase 0 (S-4/OQ-4), scoped to the authenticated user/credential; WordPress user meta session index is updated with ownership checks (fix existing cross-user gaps).
- Laravel implementation: cache/database store bound in the service provider, keyed by estate + principal + assistant; TTL policy mirrors WordPress.
- Assistant resolution: adapter config/flag → `session/new` `_meta.nvoos.assistant_id` (extension-safe) → host default assistant. Hosts validate the principal may use the assistant (tenant + scope) and answer `-32002` for a non-existent/foreign assistant, indistinguishable from not found.

### 5.4 Event and state mapping

| Host / orchestrator signal | ACP v1 `session/update` / response |
|---|---|
| `message` event with `choices[0].delta.content` | `agent_message_chunk` (`content: {type:"text", text}`), `messageId` stable per assistant message |
| Final `message` payload (no delta) | If no deltas were streamed (e.g. buffered output guard), emit one `agent_message_chunk` with the response text; otherwise no-op |
| `tool_execution` `type: start` | Emit `tool_call` for each tool in the iteration (`toolCallId` from the provider tool-call id, `title` from tool name/description, `name` slug, `kind` from tool metadata, `status: "pending"`, `rawInput` redacted per policy) |
| `tool_execution` `type: tool_start` | `tool_call_update` `{status: "in_progress"}` |
| `tools/pre_execute` → `ask` | `session/request_permission` (server→client request) before the tool runs; wait for client answer |
| `tool_execution` `type: tool_result` | `tool_call_update` `{status:"completed"|"failed", content:[{type:"content",content:{type:"text",text}}], rawOutput?}` |
| `status` `type: generated`/`generating` | Optional `usage_update` / no direct ACP update |
| `status` `type: rejected` (guardrail) | End turn with `stopReason: "refusal"` (and explanatory agent text if produced) |
| `status` `type: max_iterations` | `stopReason: "max_turn_requests"` |
| `status` `type: budget_limit` | `stopReason: "max_tokens"` |
| `status` `type: cancelled` / `deadline` | `stopReason: "cancelled"` |
| `error` event | If during turn: emit an error outcome (v1 returns an error response for fatal setup failures; post-start failures emit text/error and `stopReason: "refusal"` per v1 semantics) |
| `available_commands_update` (future) | Slash-command catalogue mapped from NV oOS slash commands |
| `config_option_update` | Assistant/model selector updates |
| `session/load` | Replay stored user + assistant messages as `user_message_chunk` / `agent_message_chunk` before responding |

Tool `kind` is derived from the tool definition metadata (`readOnlyHint`, tool category); unknown tools map to `other`. `rawInput`/`rawOutput` are redacted for keys matching the existing secret patterns and never include credentials.

### 5.5 Capabilities advertised (MVP)

```json
{
  "protocolVersion": 1,
  "agentCapabilities": {
    "loadSession": true,
    "promptCapabilities": { "embeddedContext": true },
    "sessionCapabilities": { "list": {}, "delete": {}, "close": {}, "resume": {} },
    "auth": { "logout": {} }
  },
  "agentInfo": { "name": "nv-oos", "title": "NV oOS", "version": "<package>" },
  "authMethods": [
    { "id": "nvoos-connect", "name": "Connect an NV oOS site", "description": "Open a local page to enter your site URL and credential", "type": "agent" }
  ]
}
```

- When the client sends `clientCapabilities.auth.terminal: true`, append `{ "id": "nvoos-setup", "name": "Set up from the terminal", "type": "terminal", "args": ["--setup"] }`.
- `image` / `audio` advertising waits until images are actually passed through; `mcpCapabilities.http`/`sse` are omitted until implemented; `sessionCapabilities` markers are added only in the same PR that implements the method.
- `sessionCapabilities.resume` / `delete` / `close` / `list` shapes follow v1 (`{}` marker objects).

### 5.6 Adapter (`packages/nvoos-acp`)

- **Runtime:** Node ≥ 18, ESM/TypeScript, **zero runtime dependencies** for MVP (strict NDJSON JSON-RPC is small and fully testable; the official `@agentclientprotocol/sdk` is evaluated in Phase 6 for v2 routing).
- **Entry points:** `nvoos-acp` (stdio agent), `nvoos-acp --setup` (interactive terminal auth: site URL, credential with hidden input, optional assistant, connection test, write config), `nvoos-acp --check` (connectivity + assistant list diagnostics), `--profile`, `--version`, `--help`.
- **Config precedence:** `NVOOS_SITE_URL` / `NVOOS_TOKEN` / `NVOOS_ASSISTANT` / `NVOOS_BACKEND` env → profile in `~/.config/nvoos-acp/config.json` → error `-32000` (auth required). `NVOOS_ACP_CONFIG` overrides path. File mode `0600`, refusing group/world-readable files. HTTPS required except `http://localhost`/`127.0.0.1` (explicit `--allow-insecure` needed otherwise).
- **Backend detection:** explicit `--backend wp|laravel`; otherwise probe `<site>/wp-json/mcp-ai/v1/acp` then `<site>/api/v1/acp` and cache the result in config.
- **Protocol behaviour:**
  - `initialize` negotiates version 1; returns `agentInfo` with the package version; capability/auth advertisement per §5.5.
  - `authenticate` for `nvoos-connect`: allows an already-configured session to return `{}`; otherwise starts a `127.0.0.1` loopback HTTP server, opens the browser to a local form, validates the entered site URL + credential against the host (`initialize` + assistant list), stores the profile, and returns `{}` on success. Errors return JSON-RPC error `-32000`/`-32602` with user-safe text.
  - `logout`: deletes the stored credential for the active profile, returns `{}`.
  - `session/new`: forwards `cwd`/`mcpServers` (MVP: rejects non-empty `mcpServers` with `-32602` until Phase 5 connects them; see §9 TCK note), forwards assistant selection, returns `sessionId` + `configOptions` (`assistant` selector when the host lists >1).
  - `session/prompt`: opens the host stream, forwards `update` events as ACP `session/update` notifications, turns `permission` events into `session/request_permission` requests to the client and posts the outcome back, returns `{stopReason}` from `done`; maps transport failures to JSON-RPC errors.
  - `session/cancel`: posts `session/cancel` to the host; pending prompt resolves `cancelled`.
  - `session/load` / `resume` / `list` / `delete` / `close` / `set_config_option`: relay to the host and adapt shapes.
  - `$/cancel_request`: supported for in-flight requests (v1 RFD-gated; low effort).
  - stdout purity: only JSON-RPC lines; all logging to stderr behind `--verbose`/`NVOOS_ACP_DEBUG`, with token redaction.
- **Styling of CLI output:** human-readable errors on stderr including actionable hints ("run `nvoos-acp --setup`").

### 5.7 Registry manifest

`agentclientprotocol/registry/nv-oos/agent.json` (draft, Appendix A) + `nv-oos/icon.svg` (16×16, `fill="currentColor"`). Submission PR is opened only after the verification gates in §9 pass; the package is published to npm first with provenance so URL/version validation succeeds.

---

## 6. Security Architecture

### 6.1 Threat model

| Threat | Vector | Control |
|---|---|---|
| Unauthenticated ACP access | Existing transport returns `permission_callback => true` | Fix in Phase 2: permission callback runs the existing REST authenticator for every ACP route; bearer credential/nonce required; unauthenticated → 401 |
| Credential theft from disk | Adapter config readable by other local users | `0600` file mode, refuse lax permissions, optional OS keychain later; `logout` deletes; never echoed to stdout/stderr; `--token` warns (argv exposure) and env (`NVOOS_TOKEN`) is preferred for CI |
| Credential leakage in protocol | Secrets in `_meta`, updates, `session/list`, logs, error strings | Redaction helper in adapter and host mapper; security tests scan all outbound protocol payloads for the configured token |
| Cross-session / cross-tenant access | Guessing/using another session id on list/load/prompt/cancel/permission | Opaque CSPRNG ids; every operation loads the session by id **and** principal/tenant/assistant; foreign/unknown → `-32002` with `data.sessionId`; `session/list` filtered by principal |
| Unauthorized tool execution / prompt injection | Model requests a destructive tool; untrusted content steers it | Existing `ToolRegistry` guards + chat-profile read-only mode remain authoritative; `ask` policy → permission round-trip; `UntrustedContentGuard` stays; no approval based on `title`; deny/cancel/disconnect fails closed |
| SSRF / data egress through client MCP servers | Client supplies `mcpServers` pointing somewhere | MVP rejects non-empty `mcpServers` with `-32602`; Phase 5 MCP client connects only local stdio commands the user's client already launched, and sends headers only to configured origins |
| Resource exhaustion / worker starvation | Long-lived prompt streams, many concurrent sessions | Per-credential/per-user stream caps (Laravel `SseConnectionRegistry`; add equivalent WordPress cap), turn deadline via `CancellationToken`, request size limits, rate limiters, max turn duration |
| Session fixation / CSRF via cookie auth | Browser cookie auth on ACP routes | Same `X-WP-Nonce` requirement as other REST routes; bearer tokens are the adapter path; CORS policy unchanged |
| Supply chain | Malicious npm publish | npm provenance (`--provenance`), 2FA, minimal/zero deps, lockfile review, release checklist in `docs/project/releases/` |
| Protocol downgrade / confusion | Client sends unknown version or malformed params | Version negotiation returns 1 for v1; unsupported params → `-32602`; unknown methods → `-32601`; notifications never receive responses |

### 6.2 Authentication and authorization mapping

| Host | Adapter credential | Resolution | Authorization |
|---|---|---|---|
| WordPress | Existing assistant bearer credential (`cred_…`) or WP nonce for same-origin | REST authenticator → user + assistant context (S-7) | Credential's assistant binding must match the session's assistant; existing capability checks for tools apply; chat profile read-only respected |
| Laravel | Sanctum personal token or `oos-assistant-<id>` assistant-scoped token | `auth:sanctum,auth0` + `ResolveApiTenant` + `EnsurePrincipalScope` | Route declares `scope:estate,assistant`; assistant-bound token limited to its assistant; estate must match session record |

ACP `authMethods` on the adapter are local setup methods; the site credential is a bearer credential presented on the bridge. The host's `initialize` result (if used by the adapter for discovery) reports the bridge version and supported features, not WordPress auth methods, so the adapter never advertises `wp_nonce`/`guest` as if they were ACP auth methods.

### 6.3 Secrets and data handling

- The adapter never stores the credential in logs, error messages, config backups, or OS temp files. Loopback setup forms accept the token in a password field and never echo it.
- Host responses redact token-like values from tool arguments/results included in `rawInput`/`rawOutput` and error messages.
- ACP updates are metadata, not authorization: the client's permission answer is matched by `optionId` against the request; unknown kind/outcome is treated as refusal.
- Audit: session creation/close, permission decisions, cancellation, and auth failures go through existing audit/logger hooks; no payload secrets.

---

## 7. Industry Standards Mapping

| Standard / source | How this proposal complies |
|---|---|
| ACP v1 specification (initialization, auth, session setup, prompt turn, tool calls, config options, error codes, security, transports) | Shared `AcpProtocolV1` wire layer; conformance gated by TCK v1; stdio adapter is the transport boundary |
| ACP v2 migration guidance | Version-specific wire adapters behind shared application logic; no generic conversion; v2 deferred |
| ACP Registry manifest, `CONTRIBUTING.md`, `AUTHENTICATION.md` | `agent.json` with required fields, pinned `npx` spec, `license_url`, `nv-oos/icon.svg` (16×16, `currentColor`), `type: "agent"` auth method guaranteed |
| Registry validator (`verify_agents.py`, `client.py`) | Local `--auth-check` run in Phase 5; stdout purity enforced; env sandbox respected (config in `$HOME/.config/nvoos-acp`, not repo) |
| ACP TCK | v1 suite in CI; zero MANDATORY failures/untested, CAPABILITY failures tracked; `--auth-method` used where auth is required |
| JSON-RPC 2.0 | Envelope validation; reserved error range respected; notifications never answered; batches not used |
| MCP `2026-07-28` | Client-supplied MCP servers over stdio in Phase 5; existing NV oOS MCP dialect untouched |
| RFC 8252 / RFC 7636 | Agent-auth loopback redirect pattern; PKCE only if site OAuth is reused later |
| OWASP ASVS & Cheat Sheets (Secrets Management, Multi-Tenant Security, CSRF, Input Validation) | Token storage, tenant/session scoping, nonce checks for cookie auth, parameter validation, fail-closed approvals |
| SemVer 2.0.0 + SPDX | Adapter versioning; registry version pinning; `MIT` license identifier and `license_url` |
| npm provenance / SLSA | Provenance publishing, 2FA, dependency minimalism |

---

## 8. Phases and Effort

| Phase | Goal | Deliverables | Effort |
|---|---|---|---|
| **0 — Decisions & fixtures** | Freeze the bridge contract and resolve spikes | Decision answers; `docs/developer/acp-bridge-contract.md`; golden JSON-RPC fixtures; spike notes (S-1…S-8); registry validator dry-run on stub | 1 day |
| **1 — `lib/core` ACP core** | One implementation of protocol v1 + application logic | `Nvoos\Core\Application\Acp\*`, `Domain\Contract\AcpSessionStoreInterface`, `ToolApprovalBrokerInterface`, `ToolRegistry` ask hook, `AcpEventCapture`, unit tests + golden fixtures | 4–6 days |
| **2 — WordPress host** | Auth, streaming, permissions, sessions, discovery fixed; thin adapters over core | Reworked `includes/acp/*`; new `…/acp/prompt` + `…/acp/permission`; REST auth fix; `acp_require_approval` wired; assistant binding; replay/list/delete/close/config options; federation block corrected; admin UI/docs; PHPUnit (`tests/acp/`); Content Graph `authMethods` fix | 4–6 days |
| **3 — Laravel host parity** | Same bridge contract under `/api/v1/acp` | `lib/laravel-adapter` bindings; `app-skeleton` routes/controllers/limiters/middleware/scope; setting gate; `coverage.json` correction; feature tests; skeleton sync + Octane reload verified | 3–5 days |
| **4 — stdio adapter package** | The registry agent, end-to-end against both hosts | `packages/nvoos-acp` (TS, zero deps), CLI/setup/check, protocol v1 handlers, bridge client (unary + SSE + permission), auth flows (terminal + loopback agent auth), logout, config/redaction; vitest + mock-host fixtures; e2e against Docker `oos-wp` and `oos-laravel-app` | 5–8 days |
| **5 — Conformance & registry** | Verified listing | `acp-tck` v1 report (fix mandatory/advertised-capability failures); `verify_agents.py --auth-check --agent nv-oos` green; publish npm with provenance; PR adding `nv-oos/agent.json` + `icon.svg`; manual Zed smoke (registry install → auth → prompt → tool approval → cancel); docs updated | 2–4 days |
| **6 — Follow-ups (gated)** | After upstream/owner demand | ACP v2 dual-stack via router seam; agent OAuth/PKCE via site OAuth; Streamable HTTP transport evaluation; slash commands / plans / subagents mapping; binary distributions; preview channel; Content Graph consolidation onto `lib/core` | TBD |

**Recommended approval:** Phases 0–5 (19–30 dev-days). Laravel parity (Phase 3) can run in parallel with Phase 4 once Phase 1's contract is stable. MVP registry listing is feasible on the WordPress path alone in 16–25 dev-days; do not submit the PR until both hosts are green if the listing is to claim dual-host support.

---

## 9. Verification Matrix

| # | Scenario | WordPress | Laravel | Level |
|---|---|---|---|---|
| V-1 | Unauthenticated `POST /acp`, `/acp/prompt`, `/acp/permission`, legacy `/acp/sse` | 401 | 401/403 | Security test |
| V-2 | Valid credential: `initialize` returns v1, accurate capabilities, object `authMethods` | Pass | Pass | Unit + e2e |
| V-3 | `session/new` creates session bound to principal/tenant/assistant; wrong assistant → `-32002` | Pass | Pass | Unit + e2e |
| V-4 | `session/prompt` streams `agent_message_chunk` for tokens and ends with `stopReason: end_turn` | Pass | Pass | e2e |
| V-5 | Tool call emits `tool_call` pending → in_progress → completed with content | Pass | Pass | e2e with a deterministic tool |
| V-6 | Approval required: `session/request_permission` → allow once executes; reject does not execute; cancel/disconnect fails closed | Pass | Pass | e2e + negative |
| V-7 | `session/cancel` stops the turn (`stopReason: cancelled`) and aborts the orchestrator | Pass | Pass | e2e |
| V-8 | `session/load` replays history; `session/list` returns `SessionInfo`; `session/delete`/`close` behave per spec | Pass | Pass | Unit + e2e |
| V-9 | Cross-user/cross-session access to prompt/load/cancel/permission is refused, indistinguishable from unknown | Pass | Pass | Security test |
| V-10 | Adapter stdout contains only JSON-RPC lines; `--setup` writes 0600 config; token never appears in logs/updates/errors | Pass | — | Adapter tests |
| V-11 | Adapter `initialize` passes `verify_agents.py --auth-check` shape rules (`client.py` parse) | — | — | Registry verifier |
| V-12 | `acp-tck` v1: zero MANDATORY failures/untested, zero CAPABILITY failures for advertised capabilities, auth not blocked | Pass | Pass | TCK |
| V-13 | Laravel route disabled when `enable_acp_server` false → 404; enabled → works; `octane:reload` step documented | — | Pass | Feature test |
| V-14 | `llm` e2e: `NVOOS_ACP_SERVER=1` + `php artisan test` + WP `vendor/bin/phpunit tests/acp/` + `lib/core` PHPUnit | Pass | Pass | CI |

---

## 10. Operations

- **Registry maintenance:** once merged, versions bump hourly from npm. Release process: merge to the package's release branch → publish stable with provenance → registry picks up new version; never publish `@latest` manually in `agent.json`.
- **Version compatibility:** adapter major minor semver independent from the plugin; bridge compatibility checked via `X-NVoOS-Bridge-Version` and the host's `initialize` metadata. A host that does not support bridge v1 returns a clear JSON-RPC error that the adapter surfaces with an actionable message.
- **Deprecations:** `GET …/acp/sse` deprecated with Phase 2, removed in the following release; `.well-known/ai-peer` `transports` stops claiming `http+sse` and documents the bridge contract instead; pre-registry docs (`docs/project/ACP_INTEGRATION.md`, `docs/features/acp-server.md`, `RFD_ACP_INTEGRATION.md`) are marked superseded for transport/registry details.
- **Support diagnostics:** `nvoos-acp --check` prints site, backend, bridge version, assistant list, and auth status to stderr; WP/Laravel Site Health/Diagnostics expose whether ACP is enabled and the route health (without secrets).
- **Telemetry:** none by default; opt-in debug logs to stderr.

---

## 11. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| ACP spec moves (v2 Preview, unstable v1 fields) | Medium | Medium | Pin to stable v1; version-adapter seam; TCK pinned to a spec revision per run; monitor upstream RFD |
| PHP-FPM worker starvation on long prompt streams | Medium | High | Turn deadline via `CancellationToken`, per-user stream caps (add WP equivalent), cancellation propagation, document concurrency; consider async continuation (`ChatContinuationInterface`) for long turns |
| Permission round-trip fragility (disconnects, timeouts) | Medium | High | Explicit pending-request store with TTL, `cancelled` outcome on disconnect/cancel, fail-closed default, dedicated tests |
| Registry PR rejection (icon/auth/versioning) | Low | Medium | Local `verify_agents.py` + schema validator before PR; follow icon/auth rules exactly; pinned version matches package |
| Credential sprawl / insecure storage on user machines | Medium | High | 0600 config, env-preferred in CI, `logout`, docs, secret redaction tests; keychain optional later |
| TCK marks mandatory gaps (e.g. stdio MCP servers) | Medium | Medium | Phase 4/5 MCP stdio client or explicitly documented non-conformance decision (OQ/§3); TCK report attached to PR |
| Duplicate Content Graph standalone ACP copy drifts | Medium | Low | Apply the `authMethods` shape fix immediately; Phase 6 consolidates onto `lib/core` |
| Existing unauthenticated routes exploited before Phase 2 ships | Medium | Critical | Treat as release blocker; consider an immediate hotfix gating `check_permissions()` to authenticated requests even before the full refactor |
| Laravel Octane stale routes / skeleton-app drift | Medium | Medium | Follow the `mcp-ai-wpoos-laravel-runtime` skill: sync skeleton→app, `optimize:clear`, `octane:reload`; tests in CI |
| Unexpected client behaviour (Zed/JetBrains terminal auth support) | Low | Medium | Agent-auth loopback method covers clients without terminal capability; manual matrix in Phase 5 |

---

## 12. Decision Required

1. Approve the three-layer architecture (D-1…D-4) and the private bridge contract (D-2, Appendix B).
2. Answer OQ-1…OQ-10 (at minimum registry id, license, credential model).
3. Approve Phases 0–5 (19–30 dev-days). Confirm whether Laravel parity (Phase 3) is required before registry submission or may follow immediately after.
4. Confirm the security fixes in Phase 2 are approved as in-scope (including the immediate `check_permissions` hotfix).

---

## Appendix A — Draft `agent.json` and icon

```json
{
  "id": "nv-oos",
  "name": "NV oOS",
  "version": "0.1.0",
  "description": "Drive an NV oOS assistant on a WordPress or Laravel site from any ACP client.",
  "repository": "https://github.com/nvdigitalsolutions/mcp-ai-wpoos",
  "website": "https://nvdigitalsolutions.com/wpoos",
  "authors": ["NV Digital Solutions"],
  "license": "MIT",
  "license_url": "https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/packages/nvoos-acp/LICENSE",
  "icon": "icon.svg",
  "distribution": {
    "npx": {
      "package": "@nvdigitalsolutions/nvoos-acp@0.1.0",
      "args": []
    }
  }
}
```

`nv-oos/icon.svg`: 16×16 viewBox, square, all `fill`/`stroke` values `currentColor`/`none`/`inherit` only. Example shape (to be replaced with the approved mark):

```svg
<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16">
  <path fill="currentColor" d="M2 2h12v12H2z"/>
</svg>
```

## Appendix B — Bridge contract (v1) — summary

| Endpoint | Request | Response |
|---|---|---|
| `POST <base>/acp` | JSON-RPC 2.0 envelope (`initialize`, `session/new`, `session/load`, `session/list`, `session/delete`, `session/resume`, `session/close`, `session/set_config_option`, `session/cancel`, `logout`) | JSON-RPC 2.0 result/error, HTTP 200 |
| `POST <base>/acp/prompt` | `{ "sessionId": "…", "prompt": [ContentBlock…] }` | `text/event-stream`: `event: update` → `SessionUpdate`; `event: permission` → `{ "requestId", "toolCall", "options" }`; `event: done` → `{ "stopReason" }`; `event: error` → JSON-RPC error object |
| `POST <base>/acp/permission` | `{ "sessionId": "…", "requestId": "…", "outcome": { "outcome": "selected", "optionId": "…" } }` | `{ "ok": true }` / JSON-RPC error |
| `POST <base>/acp/tool-result` (Phase 5) | `{ "sessionId", "toolCallId", "result" }` | `{ "ok": true }` |

Headers on every request: `Authorization: Bearer <credential>`, `Content-Type: application/json`, `X-NVoOS-Bridge-Version: 1`.

Base paths: WordPress `/wp-json/mcp-ai/v1`; Laravel `/api/v1`.

Error codes: standard ACP/JSON-RPC codes; `-32000` auth required / setup needed; `-32002` unknown or foreign session/assistant (with `data.sessionId` where applicable); `-32602` malformed params or unsupported block type; `-32601` unknown method; `-32800` cancelled request.

## Appendix C — ACP v1 method coverage

| Method | Adapter (client-facing) | Shared `lib/core` | WordPress bridge | Laravel bridge |
|---|---|---|---|---|
| `initialize` | ✅ | ✅ | ✅ | ✅ |
| `authenticate` / `logout` | ✅ (adapter-local) | — | host capability check only | host capability check only |
| `session/new` | ✅ | ✅ | ✅ | ✅ |
| `session/prompt` | ✅ | ✅ | ✅ `/acp/prompt` | ✅ `/acp/prompt` |
| `session/cancel` | ✅ | ✅ | ✅ | ✅ |
| `session/update` (notifications) | ✅ | ✅ | ✅ SSE events | ✅ SSE events |
| `session/request_permission` (server→client) | ✅ | ✅ | ✅ permission round-trip | ✅ permission round-trip |
| `session/load` | ✅ | ✅ | ✅ | ✅ |
| `session/list` | ✅ | ✅ | ✅ | ✅ |
| `session/delete` | ✅ | ✅ | ✅ | ✅ |
| `session/resume` | ✅ | ✅ | ✅ | ✅ |
| `session/close` | ✅ | ✅ | ✅ | ✅ |
| `session/set_config_option` | ✅ | ✅ | ✅ | ✅ |
| `$/cancel_request` | ✅ | ✅ | ✅ | ✅ |
| Client MCP servers (`session/new`) | Phase 5 | Phase 5 | Phase 5 | Phase 5 |

## Appendix D — Primary sources

See the research ledger §11 for the full list. Key links:

- ACP specification: <https://agentclientprotocol.com/> (v1 protocol pages and v2 migration guide)
- Streamable HTTP & WebSocket RFD: <https://agentclientprotocol.com/rfds/streamable-http-websocket-transport>
- ACP Registry repository: <https://github.com/agentclientprotocol/registry>
- Registry introduction: <https://zed.dev/blog/acp-registry>
- ACP TCK: <https://github.com/agentclientprotocol/acp-tck>
- Reference adapter: <https://github.com/agentclientprotocol/claude-agent-acp>
