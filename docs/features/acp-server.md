# Agent Client Protocol (ACP) Server

**Status:** Bridge v1 (Proposal 208)
**Registry agent id:** `nv-oos`
**Local adapter:** `@nvdigitalsolutions/nvoos-acp` (stdio, `npx`)
**Bridge transport:** private HTTP JSON-RPC + SSE between the adapter and the host
**Protocol:** ACP v1 (JSON-RPC 2.0 over stdio between the editor and the adapter)

NV oOS ships an ACP v1 agent through a local stdio adapter. Editors (Zed,
JetBrains, Neovim, …) launch the adapter; the adapter talks to a WordPress site
(these endpoints) or the Laravel runtime over a private bridge. The site is **not**
an ACP transport endpoint itself.

The normative bridge contract lives in
[`docs/developer/acp-bridge-contract.md`](../developer/acp-bridge-contract.md).
Design and research: [Proposal 208](../project/proposals/208-acp-registry-agent-and-dual-host-proposal.md).

## Architecture

| Layer | Where | Role |
|---|---|---|
| ACP v1 core | `lib/core/src/Application/Acp/` | Protocol shapes, dispatcher, session lifecycle, content/tool-call mapping, approval broker, chat bridge (framework-agnostic) |
| Contracts | `lib/core/src/Domain/Contract/Acp*`, `ToolApprovalBrokerInterface` | Session store, permission store, permission emitter, approval broker |
| WordPress host | `includes/acp/` | Thin adapters: database-backed session store (schema v2), JetEngine transcript projector, transient permission store, WP principal, REST transport, approval wiring |
| Laravel host | `lib/laravel-adapter` + `docker/laravel/app-skeleton` | Parity bindings, durable session store, transcript projector, `/api/v1/acp*` controllers, throttle and feature gate |
| Local adapter | `packages/nvoos-acp` | ACP stdio agent (`npx @nvdigitalsolutions/nvoos-acp`) |

## Enabling the ACP bridge (WordPress)

1. Ensure PHP 8.2+ and `lib/core` are present (the ACP core is skipped on PHP 8.1).
2. Go to **NV oOS → Settings → Orchestration**.
3. Enable **Enable ACP Server** (`enable_acp_server`). Routes are mounted at
   `rest_api_init`; a disabled feature answers `404`.
4. Leave **Require Tool Approval** (`acp_require_approval`) enabled for interactive
   `session/request_permission` prompts when tool policy returns `ask`. When
   disabled, `ask` decisions keep the non-interactive fail-closed behaviour.

## Bridge endpoints

Base path: `/wp-json/mcp-ai/v1` (WordPress) or `/api/v1` (Laravel).

| Method | Route | Purpose |
|---|---|---|
| POST | `/acp` | Unary JSON-RPC: `initialize`, `authenticate`, `logout`, `session/new`, `session/load`, `session/list`, `session/delete`, `session/resume`, `session/close`, `session/cancel`, `session/set_config_option` |
| POST | `/acp/prompt` | Streaming prompt turn (SSE events: `update`, `permission`, `done`, `error`) |
| POST | `/acp/permission` | Resolve a pending permission request (`{ok:true}` / 404 / 422) |
| POST | `/acp/tool-result` | Reserved; answers `404` in v1 |
| GET | `/acp/sse` | Deprecated; answers `410 Gone` |

### Authentication

Every route requires authentication — **guest tokens are rejected** (HTTP 401).

- Assistant credential bearer token (`Authorization: Bearer cred_…`) — resolves the
  owning user and assistant binding.
- Auth0 / mesh / OAuth bearer tokens.
- WordPress cookie + `X-WP-Nonce` (users also need `edit_posts` by default,
  filterable via `wp_mcp_ai_acp_required_capability` → 403 otherwise).
- WordPress Application Passwords.

Malformed JSON-RPC is returned as HTTP 200 with a JSON-RPC error envelope
(`-32700`, `-32600`, `-32601`, `-32602`, `-32603`, `-32000`, `-32002` with
`data.sessionId`, `-32800`). Auth failures stay HTTP 401/403; a disabled feature
or unknown session returns 404 only where the contract says so (permission endpoint).

### Session storage

WordPress stores ACP sessions and message history in the
`{prefix}mcp_ai_acp_sessions` table (installed on activation or lazily on the
first ACP request; dropped on uninstall when “Delete data on uninstall” is on).
Sessions are retained for 30 days by default — filter
`wp_mcp_ai_acp_session_ttl` — and expired rows are pruned lazily. Legacy
transient-backed sessions (`acp_sess_*` / `acp_hist_*`) are migrated into the
table on first access. Keeping sessions out of transients means a Breeze purge,
object-cache flush or plugin update no longer deletes previous conversations.
The short-lived cancellation flag (`acp_cancel_*`) and permission requests
(`acp_perm_*`) remain transients.

Schema v2 adds `projection_state` (`pending` / `synced` / `failed` / `skipped`)
and `projected_at` so the transcript projection below can be retried. Every
content write resets the row to `pending`; recording projection state updates
only those two columns.

Laravel stores ACP sessions in the `nvoos_acp_sessions` table
(`DatabaseAcpSessionStore`) with the same 30-day default TTL
(`NVOOS_ACP_SESSION_TTL` / `oos.acp.session_ttl`), lazy expiry on read, and a
daily `nvoos:prune-acp-sessions` sweep. The cache store remains the fallback
whenever the table is absent or `oos.acp.store=cache`; only the cancellation
flag lives in the cache (`nvoos_acp_cancel_<id>`, 1 hour).

### Transcript projection (Proposal 209)

Both hosts project ACP sessions into their existing conversation surfaces so a
previous ACP conversation also appears where users already look for chats:

- **WordPress:** one `ai_chat_transcripts` JetEngine CCT row per ACP session
  (`session_key = session_id`) when JetEngine CCT storage is available and the
  principal has a WordPress user owner (`user_id > 0`). Token-only principals
  and sites without CCT storage are recorded as `skipped` and can be retried
  with `wp mcp-ai acp reconcile --force` after activating JetEngine.
- **Laravel:** one `nvoos_transcripts` row per ACP session
  (`session_id = session_id`) in the session's estate.

Projection is a **best-effort, one-way read model**: `{prefix}mcp_ai_acp_sessions`
and `nvoos_acp_sessions` remain the source of truth for `session/load`. A
projection failure is logged without conversation content
(`ACP transcript projection failed`, session id, operation and exception class),
marks the row `failed`, and never interrupts an ACP turn. Reconcilers retry
`pending` and `failed` rows (and `skipped` with `--force`):

- WordPress: hourly `wp_mcp_ai_acp_projection_reconcile` cron (batch size filter
  `wp_mcp_ai_acp_projection_reconcile_batch`, default 100) and
  `wp mcp-ai acp reconcile [--limit=<n>] [--force] [--dry-run]`. Disable
  projection with the `wp_mcp_ai_acp_transcript_projection` filter.
- Laravel: `php artisan nvoos:reconcile-acp-projections [--limit=<n>] [--force] [--dry-run]`
  every fifteen minutes, plus `nvoos:prune-acp-sessions [--days=<n>] [--dry-run]`
  daily. Disable projection with `oos.acp.transcript_projection=false`.

Only allowlisted metadata is projected (`source: acp` plus an `acp` block with
session/principal/tenant/user/assistant ids, cwd, title, message count and
timestamps). Permission decisions, credentials, API keys, tokens, MCP server
configuration, system prompts and stored `config` never enter the projection.
Deleting a session (`session/delete`) removes both the primary row and the
projected transcript; expiry leaves the transcript in place. WordPress privacy
export/erase includes ACP sessions.

### Streaming prompt turn

`POST /acp/prompt` body: `{sessionId, prompt: ContentBlock[]}`.

SSE frames:

```text
event: update
data: {"sessionUpdate":"agent_message_chunk","messageId":"msg_agent_…","content":{"type":"text","text":"…"}}

event: permission
data: {"requestId":"perm_…","toolCall":{…},"options":[{"optionId":"allow_once",…},…]}

event: done
data: {"stopReason":"end_turn"}
```

or `event: error` with a JSON-RPC error object. Permission requests are scoped to
the session and tool slug; `allow_always`/`reject_always` are remembered on the
session record (`config.permission_decisions`). Timeouts (120 s), cancellation,
disconnects and unknown outcomes fail closed as denial.

## Capabilities (truthful)

- `loadSession: true` (history replay via `_meta.nvoos.replay` on `session/load`)
- `promptCapabilities.embeddedContext: true` only (no `image`, no `audio`)
- `sessionCapabilities`: `list`, `delete`, `resume`, `close`
- `auth.logout: {}`
- Client-provided **stdio** `mcpServers` are accepted: the local adapter (`@nvdigitalsolutions/nvoos-acp`) launches and initializes them locally (MCP `initialize` handshake), then forwards an empty `mcpServers` list to the host bridge. Non-stdio transports (`http`/`sse`/`acp`) and malformed entries are rejected with `-32602`. Direct host calls with a non-empty `mcpServers` list are also rejected with `-32602`.
- `authMethods`: always `nvoos-connect` (`type: "agent"`, loopback browser setup);
  `nvoos-setup` (`type: "terminal"`, `args: ["--setup"]`) is advertised only when
  the client sends `clientCapabilities.auth.terminal === true`.

## Discovery

`/.well-known/ai-peer` advertises the bridge under `protocols.acp`:

```json
{
  "version": 1,
  "bridge_version": 1,
  "endpoint": "https://example.com/wp-json/mcp-ai/v1/acp",
  "prompt_endpoint": "https://example.com/wp-json/mcp-ai/v1/acp/prompt",
  "permission_endpoint": "https://example.com/wp-json/mcp-ai/v1/acp/permission",
  "transports": ["http-bridge"],
  "auth_methods": ["bearer_credential", "bearer_auth0", "wp_nonce", "application_password"],
  "registry_id": "nv-oos"
}
```

## Connecting an editor

The adapter is configured once per machine (config file
`~/.config/nvoos-acp/config.json`, mode `0600`) with a site URL, backend (`wp` or
`laravel`), optional assistant id and an assistant credential. Environment
overrides: `NVOOS_SITE_URL`, `NVOOS_TOKEN`, `NVOOS_ASSISTANT`, `NVOOS_BACKEND`,
`NVOOS_PROFILE`, `NVOOS_ACP_CONFIG`.

Zed `settings.json` example:

```json
{
  "agent_servers": {
    "NV oOS": {
      "command": "npx",
      "args": ["-y", "@nvdigitalsolutions/nvoos-acp@latest"],
      "env": {
        "NVOOS_SITE_URL": "https://example.com",
        "NVOOS_TOKEN": "cred_…",
        "NVOOS_BACKEND": "wp"
      }
    }
  }
}
```

Alternatively call `auth` in the editor and pick **Connect an NV oOS site**, which
opens a local form to enter the URL and credential. `--setup` runs the same flow
in the terminal.

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| 404 on `/acp` | `enable_acp_server` is off, or PHP < 8.2 / `lib/core` absent, so routes were not mounted |
| 401 | Missing/invalid credential; guest tokens are rejected |
| 403 | Cookie-authenticated user lacks `edit_posts` (filter `wp_mcp_ai_acp_required_capability`) |
| `-32002` on `session/load` | Session belongs to another user/tenant, was deleted, or is past the retention window (30-day default); table-backed sessions survive cache flushes |
| ACP session missing from the conversation list | Projection is best-effort: check the host reconciliation command (`wp mcp-ai acp reconcile --dry-run` / `php artisan nvoos:reconcile-acp-projections --dry-run`). WordPress requires JetEngine CCT storage and a WordPress user owner; token-only sessions are intentionally skipped |
| Permission prompt never resolves | Keep the prompt stream open and `POST /acp/permission`; the broker fails closed after 120 s |
| `-32602` on `session/new` | Missing/relative `cwd`, malformed or non-stdio `mcpServers` (direct host calls with a non-empty list are also rejected), or unknown/foreign `_meta.nvoos.assistant_id` |
