# ACP HTTP Transport

## Purpose

REST transport for the private ACP bridge contract (`POST /wp-json/mcp-ai/v1/acp`,
`/acp/prompt`, `/acp/permission`, deprecated `/acp/sse`, reserved `/acp/tool-result`).
The transport authenticates, validates request shapes, streams SSE frames, wires
the approval broker for prompt turns, and delegates protocol work to `lib/core`.

## Tier

| | |
|---|---|
| **Distribution** | Base |
| **PHP target** | 8.1-compatible syntax (mounts only when lib/core ACP classes exist, PHP 8.2+) |
| **Loaded by** | `includes/class-wp-mcp-ai-rest.php` (`rest_api_init` when `enable_acp_server`) |
| **Optional dependencies** | `includes/rest/class-wp-mcp-ai-sse-handler.php` |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_ACP_Transport_HTTP` | `class-wp-mcp-ai-acp-transport-http.php` | ACP adapter over the HTTP bridge |

The class extends `WP_MCP_AI_REST_Controller_Base` and registers:
- `POST /wp-json/mcp-ai/v1/acp` — unary JSON-RPC (`handle_request`)
- `POST /wp-json/mcp-ai/v1/acp/prompt` — SSE prompt turn (`handle_prompt_stream`)
- `POST /wp-json/mcp-ai/v1/acp/permission` — permission resolution (`handle_permission`)
- `POST /wp-json/mcp-ai/v1/acp/tool-result` — reserved, 404 (`handle_tool_result_reserved`)
- `GET /wp-json/mcp-ai/v1/acp/sse` — deprecated, 410 (`handle_sse_deprecated`)

## Auth and limits

- `check_permissions()` requires `enable_acp_server` (else 404) and authenticates
  via `WP_MCP_AI_REST_Authenticator`. Guest tokens → 401. Cookie users require
  `edit_posts` (filter `wp_mcp_ai_acp_required_capability`) → 403 otherwise.
- Prompt turns are rate-limited (`wp_mcp_ai_acp_rate_limit_max` / `_window`, default
  60/60 s) and capped per principal (`wp_mcp_ai_acp_max_concurrent_streams`,
  default 4), returning HTTP 429 before streaming starts.

## Streaming

Production output uses `WP_MCP_AI_SSE_Handler` (`send_sse_headers`,
`send_sse_event`, `finish()` — which respects `WP_MCP_AI_TESTS_RUNNING`). Tests
inject a frame writer via `set_frame_writer(callable)` to capture
`(event, data)` pairs without touching headers or exiting.

Prompt frames: `update` (ACP `SessionUpdate`), `permission`
(`{requestId, toolCall, options}`), `done` (`{stopReason}`), `error` (JSON-RPC
error object). While a permission is pending, the approval broker polls the
transient permission store (120 s timeout, fail closed) until
`POST /acp/permission` records the answer.

## Conventions

- Never echo raw request bodies; wrap protocol errors in JSON-RPC envelopes (HTTP
  200) and keep auth failures as HTTP 401/403.
- Keep the controller thin: content mapping, session ownership and decision logic
  run in `lib/core`.

## Tests

```bash
vendor/bin/phpunit tests/acp/test-acp-transport-auth.php tests/acp/test-acp-prompt-stream.php tests/acp/test-acp-permission.php
```

## Also Load

- [`docs/developer/acp-bridge-contract.md`](../../../docs/developer/acp-bridge-contract.md)
- [`docs/features/acp-server.md`](../../../docs/features/acp-server.md)
- [`.context/security-checklist.md`](../../../.context/security-checklist.md)
