# NV oOS ACP Integration

This document explains how external editors (Zed, JetBrains, Neovim, …) connect to
NV oOS assistants over the [Agent Client Protocol](https://agentclientprotocol.com/).

> **Current model (Proposal 208):** the editor speaks ACP v1 over stdio to the
> local adapter `@nvdigitalsolutions/nvoos-acp`. The adapter drives a WordPress or
> Laravel site over the private HTTP bridge. The site itself is not an ACP
> transport endpoint. The normative contract is
> [`docs/developer/acp-bridge-contract.md`](../developer/acp-bridge-contract.md).

## What is ACP?

The **Agent Client Protocol (ACP)** is the standard protocol over which code
editors integrate with AI agents. MCP gives an agent tools; ACP gives the human
an interface to command the agent (sessions, streaming updates, tool-call
lifecycle, permission prompts, cancellation).

## Host setup

### WordPress

1. Ensure PHP 8.2+ and `lib/core` are present (on PHP 8.1 the ACP core is skipped).
2. In **NV oOS → Settings → Orchestration**, enable **Enable ACP Server**.
3. Optionally keep **Require Tool Approval** enabled for interactive
   `session/request_permission` prompts.
4. Create an assistant credential (**NV oOS → Assistants → Credentials**) and copy
   the `cred_…` token. Credentials bound to an assistant lock the session to that
   assistant; an unbound credential defaults to the site's default assistant and
   can switch assistants with `session/set_config_option`.

### Laravel

Enable `NVOOS_ACP_SERVER=true` (or the tenant `enable_acp_server` setting), issue a
Sanctum/assistant token, and use base path `/api/v1`. See the Laravel settings
catalogue and the `throttle:acp` limiter.

## Connecting an IDE

### Configuration file

`~/.config/nvoos-acp/config.json` (mode `0600`; `NVOOS_ACP_CONFIG` overrides the
path):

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
`NVOOS_BACKEND` (`wp|laravel`), `NVOOS_PROFILE`. HTTPS is required except for
`http://localhost` / `http://127.0.0.1`; other plain-HTTP hosts need
`--allow-insecure`.

### Zed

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

### Interactive setup

Choose **Connect an NV oOS site** in the editor's authentication flow (served by
the adapter on `127.0.0.1`), or run `npx @nvdigitalsolutions/nvoos-acp --setup`.
`--check` validates connectivity and credentials without starting a session;
`--profile <name>` selects a named profile.

## Supported protocol surface (v1)

- Methods: `initialize`, `authenticate` (`nvoos-connect`), `logout`,
  `session/new`, `session/load`, `session/list`, `session/delete`,
  `session/resume`, `session/close`, `session/cancel`, `session/prompt`,
  `session/set_config_option`; agent → client: `session/update`,
  `session/request_permission`.
- Content blocks: `text`, embedded `resource`, `resource_link` (`image`/`audio`
  rejected with `-32602`; capability not advertised).
- Tool calls stream `tool_call` + `tool_call_update` (pending → in_progress →
  completed/failed) with credential-redacted `rawInput`/`content`.
- Permissions: `allow_once`, `allow_always`, `reject_once`, `reject_always`;
  remember scope = session × tool slug; everything else fails closed.
- Client-provided **stdio** `mcpServers` are launched and initialized locally by the adapter (`@nvdigitalsolutions/nvoos-acp`) and forwarded to the host as an empty list; non-stdio transports and malformed entries are rejected. Bridging client-MCP tools into remote assistant turns remains a follow-up.

## Security model

- Every bridge route requires authentication; **guest tokens are rejected**.
- Sessions are owned by the principal (WordPress user/token + tenant) and
  assistant binding; foreign sessions answer `-32002 Resource not found`.
  WordPress keeps sessions and history in the `{prefix}mcp_ai_acp_sessions`
  table (30-day retention, `wp_mcp_ai_acp_session_ttl` filter) so they survive
  cache flushes and updates. Laravel keeps the same durable records in
  `nvoos_acp_sessions` (`oos.acp.store=database` default, 30-day TTL; the cache
  store is only a fallback when the table is absent or `oos.acp.store=cache`).
  Both hosts project an allowlisted read-model row into their existing
  transcript surface (`ai_chat_transcripts` CCT on WordPress,
  `nvoos_transcripts` on Laravel) on write and retry via the reconciliation
  commands; the primary
  session table stays authoritative for `session/load`.
- Credentials never appear in logs, `session/list`, history, `_meta`, or tool
  payloads; token-shaped strings are redacted from streamed tool I/O.
- Prompt turns are rate-limited and capped per principal (WordPress defaults:
  60/min, 4 concurrent streams; filterable).

## History

The original RFD ([`RFD_ACP_INTEGRATION.md`](architecture-decisions/RFD_ACP_INTEGRATION.md))
described a site-hosted `http+sse` ACP transport. That transport model is
superseded by the Proposal 208 stdio adapter + private HTTP bridge architecture.
