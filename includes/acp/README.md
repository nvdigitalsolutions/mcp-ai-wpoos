# ACP — Agent Client Protocol (WordPress host)

## Purpose

WordPress adapters for the Agent Client Protocol implementation. The protocol
logic, session lifecycle, content/tool-call mapping, approval broker and chat
bridge live in the shared core at `lib/core/src/Application/Acp/`; this folder
only provides WordPress storage (database table), principal resolution, the REST
transport, and orchestrator/registry wiring.

The public ACP surface is the local stdio adapter `@nvdigitalsolutions/nvoos-acp`
(see `packages/nvoos-acp`). WordPress exposes the private HTTP bridge specified in
`docs/developer/acp-bridge-contract.md`.

## Tier

| | |
|---|---|
| **Distribution** | Base (core) — requires PHP 8.2+ and `lib/core` for ACP to mount |
| **PHP target** | 8.1-compatible syntax; ACP routes only mount when lib/core ACP classes are available |
| **Loaded by** | `includes/class-wp-mcp-ai-rest.php` constructor (`require_once` chain) |
| **Optional dependencies** | none |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_ACP_Session_Store` | `class-wp-mcp-ai-acp-session-store.php` | Implements `AcpSessionStoreInterface` and `AcpProjectionStateInterface` over the `{prefix}mcp_ai_acp_sessions` table (schema v2: `projection_state`/`projected_at`; 30-day retention, filter `wp_mcp_ai_acp_session_ttl`; read-through migration of legacy `acp_sess_`/`acp_hist_` transients; `acp_cancel_` transient) |
| `WP_MCP_AI_ACP_Transcript_Projector` | `class-wp-mcp-ai-acp-transcript-projector.php` | Implements `AcpSessionProjectorInterface`; upserts one `ai_chat_transcripts` JetEngine CCT row per ACP session (`session_key = session_id`) with allowlisted metadata only |
| `WP_MCP_AI_ACP_Permission_Store` / `WP_MCP_AI_ACP_Permission_Emitter` | `class-wp-mcp-ai-acp-permission-store.php` | Permission request state (`acp_perm_`) + stream emitter |
| `WP_MCP_AI_ACP_Principal` | `class-wp-mcp-ai-acp-principal.php` | Builds `AcpPrincipal` from the REST auth context |
| `WP_MCP_AI_ACP_Session_Manager` | `class-wp-mcp-ai-acp-session-manager.php` | Thin wrapper over `Nvoos\Core\Application\Acp\AcpSessionManager`; wraps the default store in `ProjectingAcpSessionStore` and exposes `reconcile_projections()` |
| `WP_MCP_AI_ACP_Session_Bridge` | `class-wp-mcp-ai-acp-session-bridge.php` | Thin wrapper over `AcpChatBridge` + orchestrator resolution |
| `WP_MCP_AI_ACP_JSONRPC_Dispatcher` | `class-wp-mcp-ai-acp-jsonrpc-dispatcher.php` | Delegates to `AcpJsonRpcDispatcher` |
| `WP_MCP_AI_ACP_Server` | `class-wp-mcp-ai-acp-server.php` | Small factory (`dispatcher()`, `session_manager()`, `bridge_version()`) |
| `WP_MCP_AI_ACP_Transport_HTTP` | `transport/class-wp-mcp-ai-acp-transport-http.php` | REST routes under `mcp-ai/v1/acp` |

## Routes

- `POST /wp-json/mcp-ai/v1/acp` — unary JSON-RPC.
- `POST /wp-json/mcp-ai/v1/acp/prompt` — SSE prompt turn (`update` / `permission` / `done` / `error`).
- `POST /wp-json/mcp-ai/v1/acp/permission` — resolve a pending permission request.
- `POST /wp-json/mcp-ai/v1/acp/tool-result` — reserved (404).
- `GET /wp-json/mcp-ai/v1/acp/sse` — deprecated (410 Gone).

Every route authenticates through `WP_MCP_AI_REST_Authenticator`; guest tokens
are rejected (401). Cookie users need `edit_posts` by default (filter
`wp_mcp_ai_acp_required_capability`, 403 otherwise). `enable_acp_server` false →
404. `acp_require_approval` wires `AcpApprovalBroker` on the orchestrator's
`ToolRegistry` for the prompt turn (restored afterwards).

## Inputs / Outputs / Neighbors

- **Reads from:** `WP_MCP_AI_REST_Authenticator` auth context (assistant credential or cookie + capability), `wp_mcp_ai_settings['enable_acp_server']` and `['acp_require_approval']`, assistant configuration via the orchestrator, sessions and history from the `{prefix}mcp_ai_acp_sessions` table, and the short-lived `acp_cancel_*` / `acp_perm_*` transients (plus legacy `acp_sess_*` / `acp_hist_*` transients for read-through migration).
- **Writes to:** the `{prefix}mcp_ai_acp_sessions` table (session records, message history, and projection state), the projected `ai_chat_transcripts` JetEngine CCT rows (best-effort read model when JetEngine CCT storage is available and the session has a WordPress user owner), `acp_cancel_*` and `acp_perm_*` transients, SSE prompt responses (`update` / `permission` / `done` / `error`), and tool executions through `ToolRegistry` (approval-gated).
- **Upstream callers:** [`includes/class-wp-mcp-ai-rest.php`](../class-wp-mcp-ai-rest.php) (route registration) and the `@nvdigitalsolutions/nvoos-acp` stdio adapter via the `mcp-ai/v1/acp*` routes.
- **Downstream collaborators:** [`lib/core/src/Application/Acp/`](../../lib/core/src/Application/Acp/) (protocol, dispatcher, session manager, chat bridge, approval broker), [`ToolRegistry`](../../lib/core/src/Application/Tool/ToolRegistry.php), [`ChatOrchestrator`](../../lib/core/src/Application/Chat/ChatOrchestrator.php), [`includes/class-wp-mcp-ai-federation-wellknown.php`](../class-wp-mcp-ai-federation-wellknown.php), and [`class-wp-mcp-ai-section-orchestration.php`](../admin/sections/class-wp-mcp-ai-section-orchestration.php).
- **Events fired:** filters `wp_mcp_ai_acp_required_capability`, `wp_mcp_ai_acp_rate_limit_window`, `wp_mcp_ai_acp_rate_limit_max`, `wp_mcp_ai_acp_max_concurrent_streams`, `wp_mcp_ai_acp_session_ttl`, `wp_mcp_ai_acp_transcript_projection` (disable projection), `wp_mcp_ai_acp_projection_reconcile_batch` (cron batch size, default 100).
- **Events listened to:** `rest_api_init` (route registration) via the REST controller; `wp_mcp_ai_acp_projection_reconcile` (hourly cron scheduled on activation/`init` when the session table exists); `init` (scheduling guard).
- **Maintenance:** hourly reconciliation cron and `wp mcp-ai acp reconcile [--limit=<n>] [--force] [--dry-run]` retry `pending`/`failed` (and optionally `skipped`) sessions; `wp mcp-ai acp reconcile --force` re-projects sessions skipped before JetEngine was activated.

## Conventions

- Session records and message history live in the `{prefix}mcp_ai_acp_sessions`
  table, never in transients — transients with an external object cache live in
  Redis and vanish on a cache flush (Breeze purge, plugin update), which broke
  `session/load` for previous conversations. Only the short-lived cancellation
  flag and permission requests use transients.
- The transcript CCT projection is a best-effort, one-way read model. The
  `{prefix}mcp_ai_acp_sessions` table is always the source of truth for
  `session/load`; a projection failure is logged (content-free) and retried by
  reconciliation, never surfaced to the ACP client. Token-only principals
  (`user_id = 0`) and sites without JetEngine CCT storage are recorded as
  `skipped`.
- The projected CCT row carries allowlisted metadata only (`source: acp` plus
  the `acp` block: session/principal/tenant/user/assistant IDs, cwd, title,
  message count and timestamps). Permission decisions, credentials, tokens, MCP
  server configuration and system prompts must never be projected.
- Protocol logic belongs in `lib/core`; keep files here thin and PHP 8.1-safe.
  Never add 8.2-only syntax to `includes/acp/` — core classes are conditionally
  loaded (guarded with `class_exists` / `interface_exists`).
- Tokens and credential-shaped values never reach streams or history. Use
  `AcpToolCallMapper` redaction for any tool I/O.
- New bridge endpoints/methods start in `lib/core` + the bridge contract doc, then
  get adapters here and in Laravel.

## Tests

```bash
vendor/bin/phpunit tests/acp/
```

- `tests/acp/test-acp-session-manager.php`
- `tests/acp/test-acp-session-store.php`
- `tests/acp/test-acp-transcript-projector.php`
- `tests/acp/test-acp-jsonrpc-dispatcher.php`
- `tests/acp/test-acp-session-bridge.php`
- `tests/acp/test-acp-transport-auth.php`
- `tests/acp/test-acp-prompt-stream.php`
- `tests/acp/test-acp-permission.php`
- `tests/acp/test-acp-principal.php`

## Also Load

- [`docs/developer/acp-bridge-contract.md`](../../docs/developer/acp-bridge-contract.md)
- [`docs/features/acp-server.md`](../../docs/features/acp-server.md)
- [`lib/core/src/Application/Acp/`](../../lib/core/src/Application/Acp/)
- [`.context/security-checklist.md`](../../.context/security-checklist.md)

## See Also

- Sibling: [`../a2a/`](../a2a/) — agent-to-agent protocol.
- Adapter: [`packages/nvoos-acp`](../../packages/nvoos-acp/)
- Laravel parity: [`docker/laravel/app-skeleton/app/Http/Controllers/AcpController.php`](../../docker/laravel/app-skeleton/app/Http/Controllers/AcpController.php)
