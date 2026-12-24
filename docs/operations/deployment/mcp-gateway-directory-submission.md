# MCP Gateway — Directory Submission Pack

Ready-to-paste listing fields for submitting the NV oOS MCP Gateway to
MCP directories. Verify the live endpoint before submitting:
`https://mcp.nvoos.pro/health`.

## One-line description

> Fleet-scoped MCP server for NV oOS WordPress and Laravel sites — one API
> key, every bound site; tools namespaced as `<site-slug>_<tool>` over
> streamable HTTP. Read-only demo key:
> `4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o`.

## Longer description (listing body)

> **NV oOS Gateway** is a public, fleet-scoped MCP server for the NV oOS
> (Open Operator System) platform — **WordPress and Laravel** sites. It speaks
> streamable HTTP (MCP 2026-07-28 with protocol negotiation back to
> 2024-11-05) and aggregates the native MCP bridges of every bound site behind
> one endpoint: authenticate once with a public API key and the whole fleet's
> tools appear namespaced as `<site-slug>_<tool>`.
>
> - **Try it now** — the public, read-only demo key is
>   `4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o`. It is bound to the public
>   `demo` site and exposes exactly two tools:
>   `demo_get_environment_status` and `demo_deep_research`. No account
>   needed; the live value is always rendered at
>   `https://mcp.nvoos.pro/` under "Try it now".
> - Per-key rate limits and key rotation (two-step, no downtime)
> - Server-side scoping: each site's Fleet Operator allowlist decides what a
>   key can see and call; read-only demo keys available
> - Graceful degradation: a failing site shows up in `_meta.gateway.errors`
>   without breaking the fleet
> - Stateless — no sessions; `/health` (public) and `/health/full` (keyed)
>   endpoints for monitoring

## Listing fields

| Field | Value |
|---|---|
| Name | NV oOS Gateway |
| Website / landing | `https://mcp.nvoos.pro/` |
| Source | `https://github.com/nvdigitalsolutions/nvoos-mcp-gateway` (GPL-3.0-or-later) |
| License | GPL-3.0-or-later (gateway); upstream NV oOS sites keep their own licence — GPL-3.0-or-later on WordPress, proprietary on Laravel |
| Runtimes | NV oOS WordPress 6.0+ or Laravel 12 / Octane |
| Category | Developer Tools / Web & CMS |
| Transport | Streamable HTTP (`POST https://mcp.nvoos.pro/mcp`) |
| Auth | Bearer API key in the `Authorization` header (required) |
| Demo key | `4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o` — public, read-only, bound to the `demo` site. The landing page at `https://mcp.nvoos.pro/` is the live source; refresh this row, the README, and `server.json` together on rotation. |
| Health | `https://mcp.nvoos.pro/health` (public, no auth) |
| Logo | `https://mcp.nvoos.pro/assets/nvoos-logo.png` (512×512, NV oOS branding) |

## Install config — Claude Desktop / Claude Code

```json
{
  "mcpServers": {
    "nvoos": {
      "type": "http",
      "url": "https://mcp.nvoos.pro/mcp",
      "headers": { "Authorization": "Bearer 4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o" }
    }
  }
}
```

Claude Code CLI:

```text
claude mcp add --transport http nvoos https://mcp.nvoos.pro/mcp --header "Authorization: Bearer 4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o"
```

## Install config — Zed / VS Code / Cursor (stdio relay)

```text
npx -y @nvdigitalsolutions/nvoos-mcp-bridge
# env: MCP_AI_BASE_URL=https://mcp.nvoos.pro/mcp
# env: MCP_AI_TOKEN=4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o
```

## Per-directory notes

- **mcpservers.org** — PR-based; fields above cover the requirements. The
  demo key must show at least one tool that succeeds end-to-end (see open
  item below) because reviewers probe the listing.
- **mcp.directory / pulsemcp** — same fields; follow each site's current
  submission form.
- **Official MCP Registry (registry.modelcontextprotocol.io)** — ✅
  **PUBLISHED 2026-11-01** as
  `io.github.nvdigitalsolutions/nvoos-mcp-gateway` v0.2.0 (`active`,
  `isLatest`) via `mcp-publisher` — a remote-only entry declaring the
  required `Authorization` header (`isSecret`), with the demo key issued
  per-consumer by the operator (never embedded in metadata). The earlier
  assumption that static-key remotes were rejected was wrong: the registry
  accepts bearer-authenticated public remotes.
- **ChatGPT native MCP connector** — ✅ OAuth LIVE 2026-11-01: Auth0
  tenant (`https://nvoos.us.auth0.com`) + DCR + scopes provisioned, gateway
  env wired (`GATEWAY_OAUTH_ISSUER` / `_JWKS_URI` / `_RESOURCE`), RFC 9728
  metadata + 401 challenges verified, security probe suite clean (see
  [Proposal 099](../../project/proposals/099-chatgpt-oauth-mcp-connector-proposal.md)).
  Phase 4 “Add custom MCP server” walkthrough completed 2026-11-01 —
  ChatGPT connects via Auth0 and tools surface namespaced (`demo_*`).
  `addons/chatgpt-plugin` remains the legacy per-site bridge.

## Claude Connector directory (Anthropic)

The 2026-12-15 auto-refusal cited three blockers: a demo-style listing and
address, every OAuth user landing on the shared `demo` sample site, and
`scopes_supported` declaring sites the reviewer could not exercise. All three
are fixed in gateway **0.5.1** (PRs #9017, #9018): OAuth sessions are bound to
the signed-in account's own sites, the 401/RFC 9728 metadata advertises only
`site:read` + `site:nvoos`, and the landing page leads with OAuth while the
read-only sandbox key sits in its own section. The 10:53 UTC hold expired
2026-12-15; the resubmission fields below were finalised on 2026-12-16.

### Submission fields

| Field | Value |
|---|---|
| Name | `NV oOS MCP Gateway` |
| Slug | `nvoos-mcp-gateway` |
| Server label | `nvoos-mcp-gateway` |
| Source URL | `https://mcp.nvoos.pro/mcp` — URL configuration: Everyone uses the same URL |
| Authentication | Always required → OAuth sign-in → Dynamic Client Registration (RFC 7591) |
| One-liner | OAuth MCP endpoint for NV oOS WordPress and Laravel sites — namespaced <site-slug>_<tool> tools scoped to the sites bound to your account. |
| Categories | Productivity, Data & Analytics |
| Author | NV Digital Solutions — `https://nvdigitalsolutions.com` |
| Documentation | `https://mcp.nvoos.pro/` |
| Support | `support@nvdigitalsolutions.com` |
| Privacy / Terms | `https://nvdigitalsolutions.github.io/nvoos-claude-gateway-plugin/privacy` / `https://nvdigitalsolutions.github.io/nvoos-claude-gateway-plugin/terms` |
| Logo URL | `https://mcp.nvoos.pro/assets/nvoos-logo.png` (verified 200 image/png) |
| Tools | `nvoos_deep_research`, `nvoos_get_environment_status` (the bound-account names; `demo_*` only via the sandbox key) |
| Prompts | none |
| Read/write | Read and write — 1 of 2 tools (`nvoos_deep_research`) is annotated non-read-only because it may schedule background work and store results in agent memory; the bound site's allowlist is otherwise read-only (environment status + deep research) |
| API ownership | We own the API |

### Description

```text
NV oOS MCP Gateway connects Claude to NV oOS (Open Operator System) WordPress and Laravel sites through one streamable-HTTP MCP endpoint.

Sign in with OAuth 2.1 (dynamic client registration) and Claude receives namespaced `<site-slug>_<tool>` tools for the NV oOS sites bound to your account. Each site enforces its own server-side Fleet Operator allowlist, and the gateway applies per-account rate limits and quotas.

The endpoint is stateless JSON-RPC over streamable HTTP, supports MCP protocol negotiation, and degrades gracefully when an upstream site is unavailable. Every tool carries a human-readable title and safety annotations (read-only, destructive, open-world).

A public read-only sandbox is available for evaluation at https://mcp.nvoos.pro/.
```

### Permissions summary

```text
Read access to the NV oOS site(s) bound to your account: environment status (WordPress, PHP and NV oOS configuration details) and deep research (multi-step web research with citations, using the site's own content as optional context). Research results may be stored in the site's agent memory when you invoke the tool with memory enabled. No content edits or deletions. Each site enforces its own Fleet Operator tool allowlist, and the gateway applies per-account rate limits and quotas.
```

- **Sensitive data types:** No entries.
- **Has an MCP App:** No.
- **Branding & media:** Logo URL only; background pattern, hero video and
  carousel empty.

### Personal health data

Select **Other / depends on configuration** and paste:

```text
The gateway itself does not store or process personal health information; it forwards each tool call to the NV oOS site the signed-in account is bound to and returns that site's response.

The review account is bound to a site whose Fleet Operator allowlist exposes only read-only environment status and deep research, which handle no PHI. The public demo sandbox likewise exposes only demo_get_environment_status and demo_deep_research, which handle no PHI.

A customer site can independently enable NV oOS healthcare toolkits (member/patient records, prescriptions, medical records, imaging/DICOM, vitals). If its administrator also grants those tools in that site's allowlist, results returned to that site's own bound users may include health information; the gateway does not retain it.
```

### Prerequisites

```text
An OAuth 2.1 account that the gateway operator has bound to one or more NV oOS sites. The bound site determines which namespaced `<site-slug>_<tool>` tools Claude receives; no API key is needed for OAuth connections. The review account is bound to the `nvoos` site, whose Fleet Operator allowlist is read-only: environment status and deep research.

Each connected site needs the NV oOS Complete plugin, a Fleet Operator connection to the gateway, and a Fleet Operator tool allowlist granting the tools to expose.

For evaluation without an account, the public read-only sandbox at https://mcp.nvoos.pro/ provides a sandbox key that reaches the `demo` site's two read-only tools (demo_get_environment_status, demo_deep_research). Direct MCP clients outside the connector can also authenticate with a site-scoped gateway key issued by the gateway operator.
```

### Integration snippets

Claude API copy text:

```text
Use this remote MCP server with the Claude Messages API:

{
  "mcp_servers": [
    { "type": "url", "url": "https://mcp.nvoos.pro/mcp", "name": "nvoos" }
  ]
}

Claude handles OAuth 2.1 sign-in through the connector; no API key is required. Tools appear namespaced as <site-slug>_<tool> for the sites bound to your account.
```

Claude Code copy text:

```text
claude mcp add --transport http nvoos https://mcp.nvoos.pro/mcp
# then run /mcp in Claude Code and complete OAuth sign-in
```

Claude Code external link: `https://mcp.nvoos.pro/`

### Additional notes (reviewer-only)

```text
Review account: the gateway operator's OAuth account bound to the `nvoos` site on nvoos.pro (WordPress, NV oOS Complete; configured in `GATEWAY_OAUTH_USER_SITES`; give its email to Anthropic in the console, not in this public pack). It exposes the read-only Fleet Operator allowlist: get_environment_status and deep_research (deep_research may schedule background work and store results in agent memory, hence readOnlyHint: false; output is read-only). The server is the production gateway at https://mcp.nvoos.pro/mcp; no staging/demo host is involved. A public read-only sandbox key is available at https://mcp.nvoos.pro/ for evaluation.

The gateway stores no PHI. Health-related tool output can only occur if a bound site's administrator enables NV oOS healthcare toolkits and grants them in that site's allowlist; the review account's site does not enable them.
```

### Deployment checks before submitting

- `GATEWAY_OAUTH_USER_SITES` or `GATEWAY_OAUTH_USER_SITE_CLAIM` maps the
  reviewer's account to its own site(s). Do **not** set
  `GATEWAY_OAUTH_DEFAULT_SITES=demo` on the directory deployment — that
  binds every OAuth user to shared sample data.
- `GATEWAY_OAUTH_PUBLIC_SITES` lists only the reviewable site(s), so the
  RFC 9728 document and 401 challenges stop advertising unreviewable sites
  (`site:ideabits`, `site:sascha`).
- Confirm `/health` reports version `0.5.1` and that `tools/list` shows a
  `title` and the three safety hints on every tool, then connect as a custom
  connector and call every tool before ticking "Self-tested".
- After connecting, confirm the listed tools are `nvoos_deep_research` and
  `nvoos_get_environment_status`. If the capture still shows `demo_*`, the
  connector session is not OAuth-bound — check the account binding above.
  An unbound account returns `403 insufficient_scope`.
- Keep the public demo key as a separate sandbox path on the landing page;
  the listing name itself must not say "Demo". Gateway 0.5.1's `GET /`
  landing page leads with OAuth sign-in and per-account site reach; the
  sandbox key is rendered only in its own read-only section.

## Demo key rotation

The demo key is public-by-design (read-only, bound to `demo`, rate-limited),
but it is mirrored in several places. On rotation:

1. Update `PUBLIC_DEMO_KEY` in the Velocity env — the landing page's
   sandbox section updates automatically.
2. Update the README, `addons/mcp-gateway/server.json` (description +
   `Authorization` header help), the Claude and ChatGPT plugin descriptions,
   and this pack.
3. Bump and republish the registry entry — published versions are
   immutable, so a description change needs a new version.
4. Refresh any directory listing that caches the description (Glama,
   publicmcps, clauderules, mcp.directory) after the registry re-import.

## Open items before submitting

1. ~~Demo tool that succeeds~~ — DONE 2026-11-01: `get_environment_status`
   allowlisted on the demo operator and verified end-to-end through the
   gateway (`tools/call demo.get_environment_status` returns a live report).
2. ~~Logo~~ — DONE 2026-11-01: `addons/mcp-gateway/assets/nvoos-logo.png`
   (512×512, converted from the NV oOS favicon), served at
   `https://mcp.nvoos.pro/assets/nvoos-logo.png` once the mirror sync +
   auto-deploy lands.
3. **Uptime monitor** — point an external monitor at `/health` before the
   listing goes up; include the status-page URL in the listing if available.
   In-fleet option: the media worker's status module monitors the gateway as
   a synthetic-only external target
   (`STATUS_ENABLED=1` +
   `STATUS_EXTERNAL_TARGETS=gateway=https://mcp.nvoos.pro/health` +
   `STATUS_SYNTHETIC_ENABLED=1`), with the worker's public `/status` page
   (`STATUS_PUBLIC_PAGE=1`) as the listing's status URL.
