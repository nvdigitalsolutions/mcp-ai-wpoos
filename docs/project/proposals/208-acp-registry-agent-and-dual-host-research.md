# Proposal 208 — Research Ledger: ACP Registry Agent & Dual-Host ACP Support

**Date:** 2026-12-14
**Companion to:** [`208-acp-registry-agent-and-dual-host-proposal.md`](./208-acp-registry-agent-and-dual-host-proposal.md) · [`208-acp-registry-agent-and-dual-host-implementation-plan.md`](./208-acp-registry-agent-and-dual-host-implementation-plan.md)
**Method:** Primary-source review of the Agent Client Protocol (ACP) specification (v1 stable and v2 preview), the ACP Registry repository (`FORMAT.md`, `CONTRIBUTING.md`, `AUTHENTICATION.md`, `.github/workflows/verify_agents.py`, `.github/workflows/client.py`), the ACP Test Compatibility Kit (`agentclientprotocol/acp-tck`), the `agentclientprotocol/claude-agent-acp` reference adapter, and direct inspection of the NV oOS codebase (WordPress plugin, `lib/core`, `lib/laravel-adapter`, `docker/laravel/app-skeleton`, `packages/`). No live WordPress/Laravel site was modified and no registry PR was opened for this research; "verified" host facts are quoted from code paths with `file:line` references.

**Evidence labels**

- **[verified]** — stated in a primary source, or directly observed in the codebase / registry source.
- **[inferred]** — a conclusion drawn from verified facts; not directly stated upstream.
- **[open]** — requires a live spike or owner decision to resolve.

---

## 1. Executive Findings

1. **The ACP Registry lists agent *distributions*, not hosted assistants.** An entry is a folder (`<id>/agent.json` + `icon.svg`) describing either `npx`, `uvx`, or platform-`binary` payloads that a client *spawns as a local subprocess* and speaks ACP over **stdio**. There is no mechanism to register a configured WordPress site, a remote HTTP endpoint, or a per-user assistant. A WordPress-site assistant can only reach the registry through a local adapter package. **[verified]**
2. **Stdio is the only standardized ACP transport.** Streamable HTTP + WebSocket is an active RFD with a different wire model (connection/session header pairs, `202 Accepted`, long-lived GET streams, HTTP/2, required cookie support) and is not part of core v1 or stable v2. A private HTTP bridge between the adapter and the NV oOS host is therefore not an ACP transport and must not be advertised as one. **[verified]**
3. **ACP v1 is the right target for GA; v2 is Preview and a consolidation release.** v2 renames auth methods, changes `session/load` → `session/resume` + `replayFrom`, moves completion to `state_update`, removes client `fs/*` and `terminal/*`, and makes capabilities presence-based objects. The spec's own migration guidance is to keep version-specific wire adapters behind shared application logic. **[verified]**
4. **The registry's authentication check is a live stdio handshake.** `verify_agents.py --auth-check` installs/extracts the distribution in a sandbox (`HOME` redirected to a temp dir, minimal environment allowlist, `TERM=dumb`), spawns it, sends a raw JSON-RPC `initialize`, and requires `authMethods` to be a list of **objects** whose `type` (or `_meta.terminal-auth` / `_meta.agent-auth`) resolves to `agent` or `terminal`. Any non-JSON stdout is a hard failure. A flat string list — which is what NV oOS returns today — raises `AttributeError` in `parse_auth_methods` and fails. **[verified from `client.py`]**
5. **Quirk in the registry client:** its `initialize` request sends `clientCapabilities.fs`, `terminal: true`, and `_meta` hints, but **not** `auth.terminal: true`. Per the ACP spec an agent *may* advertise `terminal` methods only when the client advertises `auth.terminal`. An adapter that gates terminal auth strictly on that capability would expose no auth methods to the registry validator and fail the check. The adapter must therefore also expose an `agent`-type method (the default when `type` is omitted) that can complete without a terminal. **[verified from `client.py` vs the v1 authentication spec]**
6. **The registry auto-updates versions hourly** from npm, PyPI, and GitHub Releases. Package specs must pin an exact version (`@scope/pkg@x.y.z`), never `@latest`; distribution versions must match `version`; `license_url` is mandatory. **[verified]**
7. **The conformance bar is a separate, stricter thing than the registry check.** `acp-tck` launches the agent as a stdio subprocess and drives initialize, session lifecycle, prompt/cancel, auth, permissions, error codes, JSON-RPC hygiene and capability negatives. Its verdict fails on any `MANDATORY` failure *or* `MANDATORY` requirement never exercised, and on any `CAPABILITY` failure for a capability the agent advertised. v1 scope explicitly includes `session/new` with stdio MCP servers "accepted and connected to". **[verified from the TCK README]**
8. **The NV oOS ACP surface is currently an incomplete custom HTTP+SSE implementation.** `includes/acp/` advertises `loadSession: true` but `session/load` does not replay history; advertises `image: true` while the bridge defers images; returns `authMethods` as strings; has no `authenticate`/`logout`; `session/prompt` blocks until the full LLM turn finishes and queues a single update through a transient polled by a separate SSE endpoint; there is no `session/request_permission` flow at all; and the transport's `permission_callback` returns `true` for every caller. **[verified — file/line table in §9]**
9. **Two ACP-related settings exist but are inert.** `acp_require_approval` is registered in the WordPress orchestration settings UI but is read nowhere in the codebase. `enable_acp_server` gates the WordPress routes but on Laravel only flips a `GetSiteSummaryTool` feature flag — there are no Laravel ACP routes, controllers, dispatcher, or `.well-known/ai-peer` endpoint. **[verified]**
10. **`lib/core` already has the seams the ACP bridge needs** — except one. `ChatOrchestrator::handleChatStreaming()` emits typed SSE events (`message` deltas/final, `tool_execution` start/tool_start/tool_result, `status`, `error`) through an injectable `SseHandler` (a non-final class that can be subclassed to capture events); `CancellationToken` provides cooperative cancellation; `ToolRegistry` exposes a `tools/pre_execute` waterfall with `allow`/`deny`/`ask` decisions. The missing seam is approval handling: a `KIND_ASK` decision currently fails closed with `approval_required` ("No approval service is wired yet"). An ACP permission broker needs a contract here. **[verified]**
11. **Reference adapters are ordinary npm packages with an optional binary channel.** `@agentclientprotocol/claude-agent-acp` publishes npm, ships standalone executables as GitHub release assets, serves v1 and v2 behind an env-selected dual-stack, and publishes a `preview` dist-tag per main push. This is a proven packaging shape for NV oOS's adapter. **[verified]**
12. **Proxy chains are a future composability path, not a requirement.** The RFD defines a conductor plus `proxy/initialize` / `proxy/successor`, implemented in the Rust SDK behind `unstable_proxy_chains`. Nothing in the registry or clients requires it. **[verified]**

---

## 2. The ACP v1 protocol baseline (verified)

### 2.1 Initialization and version negotiation

- `initialize` carries `protocolVersion` (integer major) plus optional `clientCapabilities` and `clientInfo`. The agent replies with its chosen `protocolVersion`, `agentCapabilities`, optional `agentInfo` (`name`, `title`, `version`), and `authMethods`. **[verified]**
- New capabilities are additive; omitted capabilities **must** be treated as unsupported. Capabilities may be booleans (core) or objects (optional families) in v1. **[verified]**
- Client capability keys relevant to NV oOS: `auth.terminal` (boolean; gates advertising `terminal` auth methods), `fs.readTextFile`/`fs.writeTextFile`, `terminal`, `elicitation`, `plan`, `session.configOptions.boolean`, `session.notices`, `session.compaction`, `subagents`. **[verified]**
- Agent capabilities: `loadSession` (boolean, gates `session/load`), `promptCapabilities` (`image`, `audio`, `embeddedContext`; baseline must support `text` and `resource_link`), `mcpCapabilities` (`http`, `sse`; stdio MCP is mandatory for all agents), `sessionCapabilities` (`list`, `delete`, `title`, `additionalDirectories`, `systemPrompt`, `resume`, `close`), and `auth` (`logout`, `status`). **[verified]**
- Requests other than `initialize` that arrive before initialization **should** receive `-32600`. **[verified]**

### 2.2 Authentication

- `authMethods` entries are objects with `id`, `name`, optional `description`, and optional `type` (`agent` default, or `terminal`). A `terminal` method additionally carries `args` and `env`; the client launches the same configured program with those args/env, waits for exit 0, then reconnects and re-initializes. The client never sends `authenticate` for a terminal method. **[verified]**
- `authenticate` accepts `{ methodId }` for protocol-driven (`agent`) methods and returns `{}`. **[verified]**
- `logout` is only callable when `agentCapabilities.auth.logout` is advertised; `auth/status` + `auth/status_update` are opt-in via `agentCapabilities.auth.status`. **[verified]**
- Agent Auth is defined as: agent starts a local HTTP server, opens the user's browser, receives the callback, stores credentials. **[verified from registry `AUTHENTICATION.md`]**

### 2.3 Session setup and lifecycle (v1)

- `session/new` takes `cwd` (absolute path) and `mcpServers` (array) and returns `sessionId`; v1 responses may also carry `configOptions` and `modes`. **[verified]**
- Baseline session methods **must** exist: `session/new`, `session/prompt`, `session/cancel`, `session/update`. Optional methods are advertised via capability markers: `list` (+`session/list` with cursor pagination and `SessionInfo` objects carrying `sessionId`, `cwd`, `title`, `updatedAt`), `delete`, `resume`, `close`, `set_title`, `additionalDirectories`, `systemPrompt`. **[verified]**
- `session/load` is gated by `loadSession` and **must** replay the full conversation as `session/update` notifications before responding. `session/close` must cancel ongoing work and is idempotent. **[verified]**
- Workspace root security: the root set (`cwd` + `additionalDirectories`) is a boundary only when a sandbox enforces it; agents should fail closed on paths outside it. **[verified]**

### 2.4 Prompt turn, streaming and cancellation

- `session/prompt` takes `sessionId` + `prompt` (ContentBlock[]) and stays pending for the entire turn, returning `{ stopReason }` from `end_turn | max_tokens | max_turn_requests | refusal | cancelled`. **[verified]**
- While pending, the agent emits `session/update` notifications: `agent_message_chunk`, `agent_thought_chunk`, `user_message_chunk`, `tool_call`, `tool_call_update`, `plan`, `available_commands_update`, `config_option_update`, `current_mode_update`, `usage_update`, `session_info_update`, plus capability-gated `notice`, `compaction_*`, `subagent_*`. **[verified]**
- `session/cancel` is a notification. The agent stops LLM/tool work, sends pending updates, and **must** answer the original `session/prompt` with `stopReason: "cancelled"`. Client libraries that throw on abort must not leak an error response. **[verified]**
- Tool calls: `tool_call_update` carries `toolCallId`, `title`, `name`, `kind` (`read|edit|delete|move|search|execute|think|fetch|switch_mode|other`), `status` (`pending|in_progress|completed|failed`), `content` (content blocks, diff, terminal, session), `locations`, `rawInput`, `rawOutput`. **[verified]**
- `session/request_permission` is a **server→client request** carrying `sessionId`, `toolCall`, and `options` (`optionId`, `name`, `kind`: `allow_once|allow_always|reject_once|reject_always`). The client answers `{ outcome: { outcome: "selected", optionId } }` or `{ outcome: { outcome: "cancelled" } }`. The agent owns remembered decisions; agents must not treat an unrecognised outcome as approval. **[verified]**
- Error codes: `-32700`, `-32600`, `-32601`, `-32602`, `-32603`, `-32800` (cancelled), `-32000` (auth required), `-32002` (resource not found; unknown sessions **should** set `data.sessionId`). Implementation-specific codes must avoid the JSON-RPC/ACP reserved ranges. **[verified]**

### 2.5 Session config options

- v1 config options are returned from session setup (or via `config_option_update`) as `{ id, name, description?, category?, type: "select", currentValue, options[] }`; `type: "boolean"` requires client capability. `session/set_config_option` takes `{ sessionId, configId, value }` and must answer with the **complete** updated list. Config options supersede the deprecated `modes` API; agents should send both during the transition. **[verified]**

### 2.6 Security guidance (protocol-level)

- ACP does not sandbox the agent; the client treats every agent-authored string, URI, and path as untrusted. Permission requests are advisory — the agent is responsible for honouring them. **[verified]**
- Credentials **must not** appear in `_meta`, session updates, `session/list`, replayed history, logs, or model context. MCP server configs (`env`, `headers`) are credentials. **[verified]**
- An agent serving multiple users **should** scope `session/list`, load/resume, permission requests and elicitations to the user owning the session. **[verified]**
- Agents should treat embedded resources, files, tool results and MCP results as data, not instructions; request permission before sending data off-machine after reading untrusted content. **[verified]**

---

## 3. ACP v2 (Preview) — what changes and why it matters now

- v2 is a consolidation release; it is in Preview but buildable. Version negotiation selects the version per connection; v1-only peers will remain common, and the spec recommends keeping v1 working alongside v2 using **thin version-specific protocol layers behind shared application logic** (do not translate payloads generically). **[verified]**
- Key changes: `initialize` uses `info` + `capabilities` on both sides (presence-based object markers); `authenticate` → `auth/login`, `logout` → `auth/logout`; no `session/load` (use `session/resume` with `replayFrom: {type:"start"}`); `session/prompt` returns `{messageId}` on insertion and completion arrives as `state_update` (`running` / `idle` / `requires_action` / `unknown`, with `stopReason` including a new `error` reason); every message chunk carries a required `messageId`; `tool_call` is removed in favour of upsert `tool_call_update` + `tool_call_content_chunk`; client `fs/*` and `terminal/*` are removed; config options replace modes and use `configId` + a `type` discriminator; `session/list`, `session/resume`, `session/close` become baseline under `capabilities.session`; session-directed messages and subagent updates require no capability. **[verified]**
- `streamable HTTP` remains out of stable v2; it is an RFD (§4). **[verified]**

---

## 4. Transports

- **stdio** is the only transport defined today: newline-delimited JSON-RPC 2.0, client spawns the agent, **nothing non-JSON on agent stdout**, logs to stderr, UTF-8. **[verified]**
- **Streamable HTTP & WebSocket RFD** (active; reference work in Goose and SDKs):
  - `POST /acp` for client→server messages; `initialize` returns `200` with JSON + `Acp-Connection-Id`; all other POSTs return `202 Accepted` immediately and responses arrive on GET streams correlated by JSON-RPC `id`.
  - `GET /acp` opens long-lived SSE streams: connection-scoped (only `Acp-Connection-Id`) and session-scoped (`+ Acp-Session-Id`).
  - `GET` with `Upgrade: websocket` upgrades on the same endpoint.
  - HTTP/2 required for multiplexing; clients must accept/store/return cookies for sticky sessions; JSON-RPC batches are rejected with `-32600`; SSE resumability is deferred to v2. **[verified]**
- **Implication for NV oOS:** a WordPress/Laravel site cannot assume HTTP/2 multiplexing + long-lived GET streams across shared hosting, and clients do not yet expect that transport. The stdio adapter remains the conformance boundary; the host-side HTTP API is a private bridge contract. **[inferred]**

---

## 5. ACP Registry — schema, validation and lifecycle

### 5.1 Manifest and layout

- Repository layout: `<agent-id>/agent.json`, `<agent-id>/icon.svg`, optional `README.md`. Directory name must equal `id`, lowercase letters/digits/hyphens starting with a letter, unique. **[verified]**
- Required fields: `id`, `name`, `version` (numeric semver `x.y.z`), `description`, `license_url`, `distribution` (at least one of `binary`, `npx`, `uvx`). Optional: `repository`, `website`, `authors`, `license` (SPDX), `icon`. **[verified — `FORMAT.md`, `CONTRIBUTING.md`, `agent.schema.json` references]**
- `binary` requires platform targets (`darwin-aarch64`, `darwin-x86_64`, `linux-aarch64`, `linux-x86_64`, `windows-aarch64`, `windows-x86_64`, optional `-musl`), each with `archive`, `cmd`, optional `args`, `env`, `sha256`. Supported archives: `.zip`, `.tar.gz`, `.tgz`, `.tar.bz2`, `.tbz2`, raw binary. Missing OS families warn, do not block. **[verified]**
- `npx` / `uvx` require `package`; package specs are checked against `version` and must not use `@latest`. **[verified]**
- Icon: exactly 16×16, square, SVG, monochrome `currentColor`/`none`/`inherit` only; hardcoded colours fail validation. **[verified]**
- Preview channel is optional: a `preview` block holds exactly `version` + `distribution` in `X.Y.Z-preview.N` form; preview entries are not auth-checked or URL-probed, and are stripped from published stable registries. **[verified]**

### 5.2 Registry CI: what actually runs

- Schema validation against `agent.schema.json`; ID/length/pattern; version format and version-matching against distribution URLs/package specs; URL reachability (HTTP 200 / exists on npm/PyPI); icon validation. **[verified — `CONTRIBUTING.md`]**
- Auth check via `.github/workflows/verify_agents.py --auth-check` (and locally `python3 .github/workflows/verify_agents.py --auth-check --agent <id>`):
  - Distribution is installed/extracted into `.sandbox/<dist_type>/<agent_id>/`.
  - Agent process environment is restricted to a small allowlist (`PATH`, `HOME` pointed at the sandbox, `TMPDIR`, etc.) plus sanitized `env` declared in `agent.json`; `TERM=dumb`. **[verified]**
  - Raw JSON-RPC handshake: `initialize` with `protocolVersion: 1`, `clientInfo`, `clientCapabilities` (`terminal: true`, `fs.readTextFile/writeTextFile: true`, `_meta: { terminal_output: true, "terminal-auth": true }`). **It does not send `auth.terminal: true`** (§1.5). **[verified]**
  - `authMethods` parsing (`client.py:parse_auth_methods`): reads direct `type`; else `_meta` keys `terminal-auth` → `terminal`, `agent-auth` → `agent`; else defaults to `agent`. Then requires at least one method with type `agent` or `terminal`. A flat list of strings throws before validation. **[verified]**
  - `read_jsonrpc` raises a hard error on any non-JSON line written to stdout: *"Per the ACP spec, agents MUST NOT write anything to stdout that is not a valid ACP message."* **[verified]**
  - Default auth timeout 120 s (includes `npx` download time); the npx path may retry with a sandbox `npm install` if the shim error pattern appears. **[verified]**
- Basic launch check (no `--auth-check`) runs the process for 10 s with `stdin=DEVNULL` and accepts "still running", exit 0, or error strings matching a needs-input/env allowlist. **[verified]**

### 5.3 Automated updates

- Hourly job checks npm latest, PyPI latest, and GitHub Releases latest tag/assets and opens commits/PRs to bump `version` (and pinned spec). Binary bumps without a GitHub `repository` may still require manual PRs. **[verified]**
- Aggregated registry is published at `https://cdn.agentclientprotocol.com/registry/v1/latest/registry.json` (plus JetBrains variants; preview JetBrains file replaces entries). **[verified]**

---

## 6. Conformance testing (`acp-tck`)

- Launches the agent as a stdio subprocess (fresh process per test) with repo-pinned spec schemas; runs v1 by default, v2 via `--protocol-version 2`. **[verified]**
- Requirement tiers: `MANDATORY` (spec MUST — failure **or** untested makes verdict non-conformant), `CAPABILITY` (only applies if advertised; failure counts), `ADVISORY` (SHOULD, reported only), `INFORMATIONAL` (probes). Verdict also blocked when session tests were skipped because auth was required and no `--auth-method` was supplied, or when the negotiated version did not match the suite. **[verified]**
- v1 coverage includes: initialize/version negotiation incl. unsupported-version probe; session lifecycle (`new` incl. stdio MCP server acceptance, `load`, `resume`, `list`, `delete`, `close`); prompt turns + cancel race; modes/config options; prompt content capabilities; permission denial semantics; plans; auth surface (`authMethods`, `authenticate`, `logout`, `auth/status`); client-capability negatives (must not call unadvertised `fs/*`, `terminal/*`, `elicitation/create` or send gated updates); error codes; extensibility/`_meta`; JSON-RPC/stdio hygiene; `$/cancel_request`. **[verified]**
- Useful flags: `--auth-method ID`, `--allow-logout`, `--timeout`, `--cancel-prompt`, `--report-json`. **[verified]**

---

## 7. Ecosystem patterns

- **`@agentclientprotocol/claude-agent-acp`** (reference adapter): npm package + standalone executables per OS/arch attached to GitHub releases; `preview` dist-tag on every main push; `CLAUDE_AGENT_ACP_PROTOCOL=auto|v1|v2` selects dual-stack behaviour; v1 and v2 are served by separate implementations (`src/` v1 and `src/v2/`) rather than translating payloads. It also implements optional extensions through `_meta` namespaces. **[verified]**
- **SDKs:** TypeScript, Python, Rust, Kotlin, Java libraries are published; the TypeScript SDK exposes an experimental v2 entry point with `agentProtocolRouter().withV1(...).withV2(...)` and a runnable dual-version example; the Rust SDK carries proxy-chain support behind `unstable_proxy_chains`. **[verified]**
- **Proxy chains RFD:** conductor + `proxy/initialize` / `proxy/successor`; proxies can inject context, filter tools, and provide MCP servers via MCP-over-ACP; the protocol version only goes *down* along a chain; cancellation is hop-local. Useful later if NV oOS wants shared context-injection or tool-filter proxies; not required for a first-party agent. **[verified]**
- **Related RFDs:** MCP-over-ACP (stateless MCP `2026-07-28` tunnelled over ACP), configurable LLM providers, token usage, session fork/rewind/archive. Not in MVP scope. **[verified]**

---

## 8. Standards and external references

| Standard | Relevance |
|---|---|
| ACP v1 spec (initialization, authentication, session setup, prompt turn, tool calls, session list/delete/config options, errors, security, transports) | Wire contract and conformance target |
| ACP v2 Preview + migration guide | Dual-stack seam design; avoid lock-in |
| ACP Registry `FORMAT.md`, `CONTRIBUTING.md`, `AUTHENTICATION.md`, `verify_agents.py`, `client.py` | Submission requirements and exact CI behaviour |
| ACP TCK | Independent conformance suite |
| JSON-RPC 2.0 | Message envelope, error object, reserved code ranges |
| MCP `2026-07-28` | Client-provided MCP server transport in `session/new`; existing NV oOS dialect |
| OAuth 2.0 + PKCE (RFC 7636), RFC 8252 (native app loopback redirect) | Future Agent Auth flow if site OAuth is reused |
| OWASP ASVS / Cheat Sheets (Secrets Management, Multi-Tenant Security, CSRF, Input Validation); CWE-522/532/200 | Token storage, session isolation, auth boundaries |
| SemVer 2.0.0; SPDX identifiers | Registry version pinning and `license` field |
| npm provenance / SLSA | Supply-chain integrity for the published adapter |

---

## 9. NV oOS current state (verified from code)

### 9.1 WordPress plugin ACP surface

| Area | Current behaviour | Reference |
|---|---|---|
| Route registration | `rest_api_init` callback mounts ACP only when `wp_mcp_ai_settings['enable_acp_server']` is truthy | `includes/class-wp-mcp-ai-rest.php:275-301` |
| Routes | `POST /wp-json/mcp-ai/v1/acp`, `GET /wp-json/mcp-ai/v1/acp/sse` | `includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php:45-71` |
| Auth | `check_permissions()` returns `true`; README states auth is delegated to the dispatcher, but the dispatcher has no auth check — session operations rely on `get_current_user_id()` outside the REST auth context | transport file `:79-82`; `includes/acp/transport/README.md:41` |
| `initialize` | Returns `protocolVersion: 1`, `agentCapabilities` (`loadSession: true`, `image: true`, `embeddedContext: true`, `mcpCapabilities: {http: true, sse: false}`), `agentInfo`, `authMethods: ['wp_nonce','bearer_credential','bearer_auth0','guest']` (array of strings — invalid ACP `AuthMethod[]`) | `includes/acp/class-wp-mcp-ai-acp-jsonrpc-dispatcher.php:125-155` |
| Methods | Only `initialize`, `session/new`, `session/prompt`, `session/load`, `session/list`, `session/cancel` | dispatcher `:89-115` |
| Missing methods | `authenticate`, `logout`, `session/delete`, `session/resume`, `session/close`, `session/set_config_option`, `session/set_mode`, `auth/status` | — |
| `session/new` | Generates `sess_` + `wp_generate_password(16)`, stores transient 24 h, ignores `cwd`/`mcpServers`, has no assistant binding | `includes/acp/class-wp-mcp-ai-acp-session-manager.php:51-73` |
| `session/load` | Returns `{sessionId}` only; **does not replay history** despite advertising `loadSession: true` | session manager `:81-96` |
| `session/list` | Returns `{sessions: [{id}]}` — not ACP `SessionInfo` (`sessionId`, `cwd`, `title`, `updatedAt`) | session manager `:103-130` |
| `session/prompt` | Calls `WP_MCP_AI_Chat_Service::process_chat_request()` non-streaming; then writes **one** `agent_message_chunk` into a transient `acp_updates_{session}` | `includes/acp/class-wp-mcp-ai-acp-session-bridge.php:47-147,155-171` |
| Streaming | Separate `GET /acp/sse` polls transients in a 300 s loop with 1 s sleep | transport `:106-157` |
| Tool calls / permission | No `tool_call` updates, no `session/request_permission` flow; `acp_require_approval` is registered in `includes/admin/sections/class-wp-mcp-ai-section-orchestration.php:339` and referenced nowhere else in the codebase | — |
| Cancellation | `session/cancel` sets a transient flag (`acp_sess_{id}_cancel`); the chat path never checks it | session manager `:138-161` |
| CLI shim | `bin/acp-shim.php` always answers `-32000 "CLI Shim active. Core HTTP transport wiring pending."` and exits without reading config | `bin/acp-shim.php:25-53` |
| Federation advertisement | `.well-known/ai-peer` publishes an `acp` block with `http+sse`, `version: 1`, `registry_id: 'nv-oos'`, same inaccurate capability list | `includes/class-wp-mcp-ai-federation-wellknown.php:177-188` |
| Standalone copy | Content Graph AI Platform carries its own namespace copy (`src/ACP/ACPService.php`, `JsonRpcDispatcher`, `SessionManager`, `SessionBridge`, `TransportHttp`) mounted only when the base plugin is absent | `plugins/nvoos-content-graph-ai-platform/src/ACP/` |
| PHP target | Root plugin `composer.json` requires PHP `>=8.1`; `includes/acp/README.md` and `.github/agents/acp.agent.md` still state 7.4 compatibility (doc drift) | `composer.json:34` |

### 9.2 `lib/core`

- No ACP namespace exists. `Application/` is organised per domain (`Chat`, `OpenAi`, `Provider`, `Session`, `Tool`, …); `Domain/Contract` holds interfaces; `Domain/Decision/PreToolDecision` and `Domain/Event/ToolsPreExecute` model the pre-execute waterfall. PHP target `^8.2`. **[verified]**
- `ChatOrchestrator` constructor takes a concrete `SseHandler` plus `ToolRegistry`, `ProviderRouter`, `EventDispatcherInterface`, `ErrorFactoryInterface`, `CostCalculator`. `handleChatStreaming()` emits:
  - `status` — `type` `generating`, `rejected`, `budget_limit`, `max_iterations`, `cancelled`, `cancelled` with deadline reason;
  - `message` — streaming deltas shaped as OpenAI-style `{choices:[{delta:{content}}]}` and a final payload;
  - `tool_execution` — `type` `start` / `tool_start` / `tool_result` with `tool_name`, `tool_id`, `result`;
  - `error` — `{code, message}`;
  - then `sendDone()`. **[verified]**
- `SseHandler` is a non-final class (`sendHeaders`, `sendEvent`, `sendDone`, `sendPing`) — a subclass can capture events without touching the HTTP sink. **[verified]**
- `ToolRegistry::execute()` pipeline: `tools/pre_execute` waterfall (`PreToolDecision::allow|deny|ask`) → guards → `tools/execute` waterfall → tool body → `tools/post_execute`. `KIND_ASK` currently returns an `approval_required` error with the comment "No approval service is wired yet". **[verified — `lib/core/src/Application/Tool/ToolRegistry.php:284-313`]**
- `CancellationToken` exists with `isCancelled()` and a `REASON_DEADLINE`; the streaming loop checks it before tool calls and chunk emission. **[verified]**
- Existing WP approval infrastructure (`includes/agents/class-wp-mcp-ai-agent-approval-gate.php`, `includes/class-wp-mcp-ai-approval-queue.php`) and transcript storage (`includes/repositories/class-wp-mcp-ai-transcript-repository.php`) exist but are not wired into the ACP path. **[verified]**

### 9.3 Laravel runtime

- `lib/laravel-adapter/config/nvoos.php` defines `enable_acp_server => env('NVOOS_ACP_SERVER', false)`. `SettingsStore` carries the default and maps flag `acp_server` → `enable_acp_server`. A contract test lists both. **[verified]**
- `docker/laravel/app-skeleton/resources/settings/catalogue.json` describes `enable_acp_server` as exposing `/acp` REST routes and `.well-known/ai-peer` advertisement; `coverage.json` buckets `enable_acp_server` as `enforced` (read by `GetSiteSummaryTool` feature flag) and `acp_require_approval` as `wordpress` ("changing it here has no effect on either runtime"). **[verified]**
- **No ACP implementation exists in Laravel:** no `/acp` entries in `routes/api.php`, `routes/ai.php`, `routes/web.php`; no ACP controller; no `.well-known/ai-peer` route; no session store. **[verified]**
- Patterns the ACP routes must mirror:
  - Authenticated tenant group: `Route::middleware(['auth:sanctum,auth0', ResolveApiTenant::class])->group(...)`. **[verified]**
  - OpenAI facade group uses `['throttle:openai', 'scope:estate,assistant']`; chat streams use `throttle:chat` and `SseConnectionRegistry` per-user concurrent SSE cap + `BudgetGuard` before opening the stream. **[verified — `routes/api.php`, `ChatStreamController`]**
  - `EnsurePrincipalScope` default-denies scoped tokens on routes without a `scope:` declaration and must run after `auth:sanctum`. **[verified]**
  - Assistant-bound tokens follow the `oos-assistant-<id>` convention in `OpenAiChatCompletionsController`; personal tokens carry `*`. **[verified]**
  - `ChatOrchestrator::handleChatStreaming(messages, assistantConfig, userId, assistantId, options, CancellationToken)` is called directly with an abort probe; responses are emitted via a core `SseHandler`. **[verified]**
- Build/run discipline: `docker/laravel/app-skeleton/` is the source, `docker/laravel/app/` is a synced gitignored copy; `php artisan optimize:clear` and `octane:reload` are required for new routes to answer over HTTP. Laravel tests run in `oos-laravel-app` via `php artisan test` (and SQLite in CI). **[verified from `mcp-ai-wpoos-laravel-runtime` skill]**

### 9.4 Repository package conventions

- `packages/nvoos-mcp-bridge`: plain-JS `bin/` package, `type: module` absent (CJS-style), `engines.node >= 18`, `license: GPL-3.0-or-later`, `publishConfig.access: public`, tests with `node --test`. **[verified]**
- `packages/nvoos-mcp-client`: TypeScript (`tsc`), ESM (`type: module`), `main/module/types` → `dist/`, vitest, zero runtime dependencies, MIT. **[verified]**
- Publishing/versioning guidance lives under `docs/project/releases/` (`NPM_PUBLISHING_GUIDE.md`, `npm-alpha-publishing.md`, etc.). **[verified]**

---

## 10. Open spikes for Phase 0

| # | Spike | Question | Evidence needed |
|---|---|---|---|
| S-1 | Registry validator dry-run | Does an `agent`-type method pass `verify_agents.py --auth-check` when the validator omits `auth.terminal`? What exact `authMethods` shape gives a green check? | Local checkout of `agentclientprotocol/registry`, run `verify_agents.py --auth-check --agent nv-oos` against a stub package |
| S-2 | TCK baseline run | What is the TCK verdict for an adapter with no client MCP server support, and what fails as `MANDATORY`? | `uvx --from git+https://github.com/agentclientprotocol/acp-tck@<tag> acp-tck -- node dist/index.js` against a stub |
| S-3 | WordPress worker budget | How long can `/wp-json/mcp-ai/v1/acp/prompt` hold a PHP-FPM worker per host? Does the existing async chat continuation path apply? | Load probe on `oos-wp`; inspect timeout config |
| S-4 | Session store | Transients vs custom post type vs existing transcript repository for ACP session metadata/history on WP; cache vs DB table on Laravel | Code spike + decision note |
| S-5 | Zed/JetBrains client behaviour | Does Zed advertise `clientCapabilities.auth.terminal` today? Does it install an `npx` registry entry with no extra args? | Manual test in Zed against local registry checkout |
| S-6 | Laravel `.well-known` routing | Does an explicit `Route::get('/.well-known/ai-peer', ...)` in `routes/web.php` survive Octane and the existing middleware stack? | Route test in `oos-laravel-app` |
| S-7 | Assistant credential scope | Can an existing `cred_…` assistant credential authenticate the ACP bridge routes and select the matching assistant, or is a dedicated scope needed? | Inspect `WP_MCP_AI_REST_Authenticator`; test request |
| S-8 | Streamable HTTP RFD tracking | When does the transport RFD stabilize and do Zed/JetBrains ship a client? | Watch upstream RFD + client release notes |

### 10.1 Spike results (2026-12-14)

- **S-1 (registry validator, partial):** cloned `agentclientprotocol/registry` (`main`), copied the staged `registry/nv-oos` folder, and ran `SKIP_URL_VALIDATION=1 uv run --with jsonschema .github/workflows/build_registry.py` — accepted with `Added agent: nv-oos v0.1.0` (49 total, 48 registry agents; `agent.json` + `icon.svg` schema/icon checks passed). `python3 .github/workflows/verify_agents.py --auth-check --agent nv-oos` could not pass locally: the pinned `@nvdigitalsolutions/nvoos-acp@0.1.0` is not published to npm yet, and on Windows the verifier spawns bare `npx` without the `.cmd` shim (`FileNotFoundError: [WinError 2]`). Re-run after the npm publish with provenance.
- **S-2 (TCK baseline → conformance):** first run of `acp-tck` v0.5.0 (protocol v1) against `packages/nvoos-acp/bin/nvoos-acp.js` backed by the mock test host gave `NOT CONFORMANT` (3 MANDATORY, 3 CAPABILITY, 5 ADVISORY failures): `session/update` notifications missing the `{sessionId, update}` envelope, `session/new` rejecting stdio MCP servers, `session/set_config_option` not returning updated complete config options, closed/unknown session errors, `session/list` cursor/cwd filtering, and `session/close` not cancelling an in-flight prompt. After fixing the adapter (wrapped notifications, minimal stdio MCP client with `initialize` + `notifications/initialized` and no env echoing, normalised permission options) and the mock host (session lifecycle/close/config/list semantics), the rerun is **CONFORMANT**: MANDATORY 38 PASS/0 FAIL, CAPABILITY 14/0, ADVISORY 21/0, INFORMATIONAL 4/0 (1 mandatory auth-method-empty SKIP, 39 capability SKIPs for unadvertised capabilities, 16 advisory SKIPs, 1 informational SKIP).
- **S-5 (client auth capability):** not manually tested in Zed/JetBrains yet; the adapter gates the `terminal` auth method on `clientCapabilities.auth.terminal === true` and always advertises the `agent`-type `nvoos-connect` method (which is what `verify_agents.py --auth-check` exercises).
- **S-3/S-4/S-6/S-7/S-8:** resolved in Phase 1–3 implementation notes (session stores, Laravel routes, credential authentication through the existing REST authenticator); the live-host e2e checks remain opt-in via `NVOOS_ACP_E2E_*` env vars.

---

## 11. Sources

**ACP specification (agentclientprotocol.com, fetched 2026-12-14)**

- Initialization — `/protocol/v1/initialization`
- Authentication — `/protocol/v1/authentication`
- Session Setup — `/protocol/v1/session-setup`
- Session List — `/protocol/v1/session-list`
- Session Config Options — `/protocol/v1/session-config-options`
- Prompt Turn — `/protocol/v1/prompt-turn`
- Tool Calls — `/protocol/v1/tool-calls`
- Errors — `/protocol/v1/error`
- Security Considerations — `/protocol/v1/security`
- Transports — `/protocol/v1/transports`
- Migrating from v1 (ACP v2) — `/protocol/v2/migration`
- Streamable HTTP & WebSocket Transport RFD — `/rfds/streamable-http-websocket-transport`
- Agent Extensions via ACP Proxies RFD — `/rfds/proxy-chains`
- ACP Agent Registry RFD — `/rfds/acp-agent-registry`
- Testing / ACP TCK — `/libraries/testing`

**Registry repository (github.com/agentclientprotocol/registry, main, fetched 2026-12-14)**

- `FORMAT.md`, `CONTRIBUTING.md`, `AUTHENTICATION.md`
- `.github/workflows/verify_agents.py`, `.github/workflows/client.py`

**Conformance kit**

- `github.com/agentclientprotocol/acp-tck` — `README.md`

**Reference adapter**

- `github.com/agentclientprotocol/claude-agent-acp` — `README.md`

**NV oOS code (inspected 2026-12-14)**

- `includes/acp/**`, `includes/class-wp-mcp-ai-rest.php`, `includes/class-wp-mcp-ai-federation-wellknown.php`, `includes/admin/sections/class-wp-mcp-ai-section-orchestration.php`, `bin/acp-shim.php`
- `plugins/nvoos-content-graph-ai-platform/src/ACP/**`
- `lib/core/src/Application/Chat/ChatOrchestrator.php`, `lib/core/src/Application/Tool/ToolRegistry.php`, `lib/core/src/Infrastructure/Streaming/SseHandler.php`, `lib/core/src/Domain/**`
- `lib/laravel-adapter/**`, `docker/laravel/app-skeleton/**`
- `packages/nvoos-mcp-bridge/package.json`, `packages/nvoos-mcp-client/package.json`
- `.agents/skills/mcp-ai-wpoos-laravel-runtime/SKILL.md`
