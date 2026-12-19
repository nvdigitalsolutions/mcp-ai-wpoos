# NV oOS ACP Bridge Contract (v1)

**Status:** normative for the NV oOS ACP adapter (`@nvdigitalsolutions/nvoos-acp`) and the
WordPress/Laravel hosts.
**Date:** 2026-12-14 · **Proposal:** [208](../project/proposals/208-acp-registry-agent-and-dual-host-proposal.md)

This document defines the **private HTTP bridge contract** between the local ACP stdio adapter
and the NV oOS host (WordPress plugin or Laravel runtime). It is *not* an ACP transport: ACP
is spoken over stdio between the editor client and the adapter. The bridge exists so the
adapter can drive an NV oOS assistant on a remote site.

## Base paths

| Host | Base path |
|---|---|
| WordPress | `/wp-json/mcp-ai/v1` |
| Laravel | `/api/v1` |

## Headers

| Header | Direction | Value |
|---|---|---|
| `Authorization` | adapter → host | `Bearer <credential>` (WordPress assistant credential `cred_…`, Laravel Sanctum / assistant token) |
| `Content-Type` | adapter → host | `application/json` on unary calls |
| `X-NVoOS-Bridge-Version` | adapter → host | `1` |
| `Accept` | adapter → host | `text/event-stream` on the prompt stream |

Hosts report `bridgeVersion: 1` in the `initialize` result `_meta.nvoos.bridgeVersion`.

## Endpoints

### 1. `POST <base>/acp` — unary JSON-RPC

Standard JSON-RPC 2.0 envelope. Supported methods:

| Method | Params | Result |
|---|---|---|
| `initialize` | ACP `InitializeRequest` (`protocolVersion`, `clientCapabilities`, `clientInfo`) | `protocolVersion` (=1), `agentCapabilities`, `agentInfo`, `authMethods`, `_meta.nvoos.bridgeVersion` |
| `authenticate` | `{ methodId }` | `{}` (or `-32602` for unknown/terminal method IDs) |
| `logout` | `{}` | `{}` |
| `session/new` | `{ cwd, mcpServers, _meta? }` | `{ sessionId, configOptions? }` |
| `session/load` | `{ sessionId, cwd?, mcpServers? }` | `{ sessionId, configOptions?, _meta.nvoos.replay: SessionUpdate[] }` |
| `session/list` | `{ cwd?, cursor? }` | `{ sessions: SessionInfo[], nextCursor? }` |
| `session/delete` | `{ sessionId }` | `{}` |
| `session/resume` | `{ sessionId }` | `{ sessionId, configOptions? }` |
| `session/close` | `{ sessionId }` | `{}` |
| `session/cancel` | `{ sessionId }` (notification or request) | no response for notification; `{}` when `id` present |
| `session/set_config_option` | `{ sessionId, configId, value }` | `{ configOptions }` |

`sessions/prompt` is **not** accepted on this endpoint; it runs on the streaming endpoint below.

Error codes follow ACP/JSON-RPC: `-32600`, `-32601`, `-32602`, `-32603`, `-32000`,
`-32002` (with `data.sessionId`), `-32800`.

Authentication failures are HTTP `401`/`403`; a disabled ACP feature (`enable_acp_server`
false) returns HTTP `404`. Well-formed JSON-RPC protocol errors return HTTP `200` with a
JSON-RPC error envelope.

### 2. `POST <base>/acp/prompt` — streaming prompt turn

Request body: `{ "sessionId": "<id>", "prompt": [ ContentBlock, … ] }`.

Response: `Content-Type: text/event-stream` with these SSE events:

```text
event: update
data: { "sessionUpdate": "agent_message_chunk", "messageId": "msg_agent_…", "content": { "type": "text", "text": "…" } }

event: permission
data: { "requestId": "perm_…", "toolCall": { "toolCallId": "call_…", "title": "…", "name": "…", "kind": "other", "status": "pending", "rawInput": {…} }, "options": [ { "optionId": "allow_once", "name": "Allow once", "kind": "allow_once" }, … ] }

event: done
data: { "stopReason": "end_turn" }
```

or on failure:

```text
event: error
data: { "code": -32002, "message": "Resource not found", "data": { "sessionId": "…" } }
```

`update` payloads use the ACP v1 `SessionUpdate` shapes (`agent_message_chunk`,
`tool_call`, `tool_call_update`, `agent_thought_chunk`, `plan`, `usage_update`,
`available_commands_update`, `config_option_update`, `current_mode_update`,
`session_info_update`). The adapter relays them as ACP `session/update` notifications
wrapped per the `SessionNotification` schema: `{ "sessionId": "…", "update": <SessionUpdate> }`.

While a `permission` event is open, the adapter sends `session/request_permission` to the
editor client, then answers on `POST <base>/acp/permission`. The host stream waits (polling
its permission store) until the answer arrives, the session is cancelled, or the timeout
(120 s) expires, in which case the tool call fails closed.

### 3. `POST <base>/acp/permission` — resolve a permission request

Body: `{ "sessionId": "<id>", "requestId": "perm_…", "outcome": { "outcome": "selected", "optionId": "allow_once" } }`
(ACP `RequestPermissionOutcome`).

Response: `200 { "ok": true }` on success. Unknown/expired request or foreign session:
HTTP `404` with `{ "ok": false, "error": { "code": -32002, "message": "…" } }`.
Malformed body: HTTP `422`.

### 4. `POST <base>/acp/tool-result` — reserved (Phase 5)

Reserved for adapter-side MCP tool results. Not implemented in v1 MVP; hosts return `404`.

### 5. `GET <base>/acp/sse` — deprecated

Deprecated in favour of `POST <base>/acp/prompt`; hosts answer `410 Gone` with a JSON
message. Removal in the following minor release.

## Permission options

| `optionId` | `kind` | Effect |
|---|---|---|
| `allow_once` | `allow_once` | Allow this call only |
| `allow_always` | `allow_always` | Allow and remember for this tool in this session |
| `reject_once` | `reject_once` | Deny this call |
| `reject_always` | `reject_always` | Deny and remember for this tool in this session |

Unknown option ids, unknown outcomes, cancellation, disconnect, or timeout are treated as
denial (fail closed). Remembered decisions are stored on the host session record
(`config.permission_decisions`) and are scoped to the session and tool slug.

## Assistant binding

`session/new` accepts `_meta.nvoos.assistant_id` (integer) to choose an assistant; otherwise
the principal's assistant binding is used, falling back to the site default assistant.
Hosts validate the assistant is accessible to the principal; unknown/foreign assistants and
sessions answer `-32002`.

When the host exposes more than one assistant via `AssistantDirectoryInterface`, session
setup responses include a `configOptions` entry `{ "id": "assistant", "name": "Assistant",
"type": "select", "currentValue": "<id>", "options": [...] }`, changeable with
`session/set_config_option`.

## Client MCP servers

ACP requires agents to accept stdio MCP server entries on `session/new` (and
`session/load`). Because the host bridge does not accept client MCP servers, the
local adapter handles them:

- Each stdio entry (`name`, absolute `command`, `args`, `env`) is launched by the
  adapter and sent an MCP `initialize` request followed by
  `notifications/initialized` before `session/new` returns.
- The host receives `mcpServers: []`. Direct host calls with a non-empty
  `mcpServers` list answer `-32602`.
- Non-stdio transports (`http`, `sse`, `acp`) are rejected with `-32602` because
  the adapter does not advertise `mcpCapabilities` for them.
- `env` values are passed only to the child process environment; they are never
  echoed in stdout, stderr, errors, session results, or logs. MCP processes are
  closed when their session is closed/deleted or when the adapter exits.

## Content blocks (v1 MVP)

- `text` — supported.
- `resource` — supported (embedded context; mapped to attached context text).
- `resource_link` — accepted and mapped to a link line.
- `image` / `audio` — rejected with `-32602` (capability not advertised).

## Adapter configuration

Config file: `~/.config/nvoos-acp/config.json` (mode `0600`; `NVOOS_ACP_CONFIG` overrides
path). Named profiles supported; `--profile` / `NVOOS_PROFILE` selects one (default
`default`).

```json
{
  "version": 1,
  "default_profile": "default",
  "profiles": {
    "default": {
      "site_url": "https://example.com",
      "backend": "wp",
      "assistant_id": 0,
      "token": "cred_…",
      "cwd": "/"
    }
  }
}
```

Environment overrides: `NVOOS_SITE_URL`, `NVOOS_TOKEN`, `NVOOS_ASSISTANT`,
`NVOOS_BACKEND` (`wp|laravel`), `NVOOS_PROFILE`.

HTTPS is required except for `http://localhost` / `http://127.0.0.1`; other plain-HTTP
hosts require `--allow-insecure`.

## Session storage and transcript projection

Hosts persist ACP sessions and message history in their own durable store —
`{prefix}mcp_ai_acp_sessions` on WordPress (schema v2: `projection_state`,
`projected_at`) and `nvoos_acp_sessions` on Laravel — with a 30-day default
retention. The bridge contract never exposes the store internals; `session/load`
replays from the primary store and ownership checks are unchanged by projection.

Each content write also projects a read-model row into the host's existing
transcript surface:

- WordPress: `ai_chat_transcripts` JetEngine CCT (`session_key = sessionId`),
  skipped when JetEngine CCT storage is unavailable or `user_id = 0` (token-only
  principal);
- Laravel: `nvoos_transcripts` (`session_id = sessionId`) scoped to the session's
  estate.

The projection copies only user/assistant text (system and other roles dropped)
and an allowlisted `source: acp` + `acp` metadata block (session/principal/tenant/
user/assistant ids, cwd, title, message count, timestamps). It never copies
`config`, permission decisions, credentials, tokens, MCP server configuration or
system prompts. Failures are best-effort (logged content-free, state `failed`),
and retried by `wp mcp-ai acp reconcile` / `php artisan
nvoos:reconcile-acp-projections`; `--force` retries rows recorded as `skipped`.
`session/delete` removes both the primary session and its projected transcript.

## Credential handling

- Tokens are never written to stdout, logs, error messages, `_meta`, `session/list`, or
  session history.
- The adapter redacts token-shaped values from stderr diagnostics.
