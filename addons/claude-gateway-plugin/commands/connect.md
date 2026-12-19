---
description: Connect and verify the NV oOS MCP Gateway from Claude Code
---

# Connect to the NV oOS MCP Gateway

## Verify the connection

Open `/mcp` in Claude Code and confirm the `nvoos` server appears with its
tool count. If the server shows an auth error, re-check the Gateway API key
in `/config` — it must be a key issued by the gateway operator, sent as a
bearer token in the `Authorization` header.

## Smoke-test a call

Ask Claude to list the MCP tools and call a read-only one, e.g.:

> Call the deep_research tool (prefixed with the site slug, e.g.
> demo_deep_research) with topic "Ada Lovelace" and depth "basic".

## Timeout tuning for long tools

Long-running tools (deep_research at standard/comprehensive depth) can
exceed the default client-side tool timeout. Prefer `run_mode: "background"`
in the tool arguments — results are cached for one hour and retrieved on
the next call — or raise the tool timeout for this session in Claude Code's
configuration.

## OAuth alternative (no API key)

The gateway serves RFC 9728 protected-resource metadata and its Auth0
tenant supports dynamic client registration, so Claude Code can complete
an OAuth 2.1 sign-in from `/mcp` when a remote server entry has no
`Authorization` header. When a server has an `Authorization` header
configured, Claude Code uses that header and does not fall back to OAuth
for that server — so the OAuth route is a separate server entry, not a
reconfiguration of the plugin's `nvoos` server.

## Key management

For a quick test, use the public read-only demo key
`4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o` — bound to the `demo` site
(`demo_get_environment_status`, `demo_deep_research`). The live value is
always shown on the gateway website under "Try it now".

Keys are issued by the operator of the gateway and map to a set of sites.
Tool scoping is enforced server-side by each site's Fleet Operator
allowlist. Rotate keys via `/config` when a key is compromised — the
gateway supports overlap rotation without downtime.
