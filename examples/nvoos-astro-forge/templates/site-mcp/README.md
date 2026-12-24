# Site MCP (Proposal 182)

The read/ops MCP surface for a **managed** forged site. Absent from the static
template by default; `deploy.mcp` in the site profile opts in and the scaffold
copies this directory to `mcp/` in the generated project.

## Capability envelope

| `deploy.mcp` | Tools registered |
|---|---|
| `false` (default) | none — no mount is emitted |
| `true` / `"read"` | `site_status`, `preview_url`, `eca_list`, `eca_get`, `eca_availability`, `content_list`, `content_get` |
| `"write"` | the read set plus `content_create`, `content_update`, `content_delete`, `rebuild_trigger` |

Write tools are **not registered** in a read profile. Registration is driven
by the credential's scopes (the MCP spec allows `tools/list` to vary by
authorization), then narrowed by the operator allowlist (`NVOOS_MCP_TOOLS` /
`deploy.mcp.tools` — Proposal 216). The allowlist never widens access: an
allowlisted write still needs `mcp:write`.

## Credentials (all optional, combinable)

| Provider | How | Scopes |
|---|---|---|
| Public reads | anonymous, when `NVOOS_MCP_READS=public` (default) | `mcp:read` |
| Site token | `Authorization: Bearer nvoos_mcp_<id>_<secret>` | per token, capped by the envelope |
| Manager session | `Cookie` from `/manage`, verified via `/auth/me` | whole envelope |
| OAuth JWT | `Authorization: Bearer <jwt>` (`typ: at+jwt`) | the token's `scope` claim ∩ envelope |

Precedence is strict: an `Authorization` header beats the cookie, and a bad
`Authorization` never falls back to the cookie.

## Environment

| Variable | Purpose |
|---|---|
| `NVOOS_MCP_ENABLED` | `0`/`false` is the operator kill-switch: `/mcp` answers `404` with an empty body before rate limit/auth, and the PRM route is not served (default on) |
| `NVOOS_MCP_TOOLS` | comma-separated tool allowlist; empty (default) exposes every scope-permitted tool, a non-empty list narrows `tools/list` and rejects an excluded `tools/call` with `-32601` |
| `NVOOS_MCP_ACCESS` | `read` (default) or `write` |
| `NVOOS_MCP_READS` | `public` (default) or `auth` |
| `NVOOS_MCP_SPLIT_PUBLISH` | `1` makes `mcp:publish` a separate grant |
| `NVOOS_MCP_TOKENS` | `id:sha256hex[:scope1+scope2],…` |
| `NVOOS_MCP_TOKEN` | legacy single token (`id:hash`, or a raw secret hashed at boot) |
| `NVOOS_MCP_AUTH_MANAGER` | `1` enables the `/manage` session provider |
| `NVOOS_MCP_HOSTS` / `NVOOS_MCP_ORIGINS` | allowlists; the `ASTRO_SITE` host/origin are added automatically |
| `NVOOS_MCP_RATE_MAX` / `_WINDOW_MS` | anonymous per-IP limit (120/min) |
| `NVOOS_MCP_WRITE_RATE_MAX` / `_WINDOW_MS` | per-principal write limit (30/min) |
| `NVOOS_MCP_OAUTH_ISSUER` / `_JWKS_URI` / `_AUDIENCE` | direct OAuth; audience defaults to `ASTRO_SITE/mcp` |
| `NVOOS_MCP_OAUTH_ALGS` | allowlist (default `RS256,ES256`; `none`/HS* rejected) |
| `NVOOS_MCP_DOCS_URL` | `resource_documentation` in the PRM document |
| `NVOOS_TARGET_SITE` | the WordPress origin (ECA catalogue reads) |
| `NVOOS_SSR_API_ORIGIN` | the site's own `/api` BFF (seeded by the front controller) |
| `NVOOS_REBUILD_WEBHOOK_URL` / `_TOKEN` | `rebuild_trigger` |
| `NVOOS_ECA_REST_BASE` | REST collection (default `wp/v2/mcp_ai_eca`) |
| `NVOOS_ECA_AVAILABILITY_URL` | Public availability route (see below) |
| `NVOOS_SITE_NAME` / `NVOOS_BUILD_ID` | `site_status` display |

### ECA availability route

The Pro calendar-booking toolkit registers a public, aggregate-only read at
`GET <cms>/wp-json/nvoos-forge/v1/availability`:

| Mode | Query | Returns |
|---|---|---|
| `reservation` (default) | `date=YYYY-MM-DD&partySize=1..20&venue=` | open slot times from the reservation service; never covers or guest data |
| `eca` | `activity=<id or slug>&date=` | `maxStudents`, `enrolled`, `remaining`, `full`/`waitlist`; never student records |

Set `NVOOS_ECA_AVAILABILITY_URL` to
`https://<cms>/wp-json/nvoos-forge/v1/availability?mode=eca`; the tool appends
`activity` and `date`. For a booking form, call the same route with
`mode=reservation`.

## Header Connect AI menu

A `deploy.mcp` site's scaffold emits a `manifest.mcp` block
(`enabled`, `url`, `installCommand`; public URLs only, no secret). The
forged header (`templates/blog/src/components/ConnectMenu.astro`, rendered in
`Base.astro`'s header-actions slot) shows a **Connect AI** button only when
`manifest.mcp.enabled` is true. It offers copy MCP URL, copy
`claude mcp add --transport http nvoos-site <url>`, open `/llms.txt`, and open
the current page as Markdown — the same menu docs-hub exposes, adapted to the
static/markdown surface.

## OAuth deployment patterns

- **Gateway-fronted (default):** leave OAuth off here. `mcp.nvoos.pro` owns
  OAuth (PRM, Auth0, per-client consent) and calls this mount with its own
  site token. A gateway-audience JWT is rejected by this mount.
- **Direct resource server:** configure issuer/JWKS/audience. The site serves
  `/.well-known/oauth-protected-resource/mcp` and challenges with
  `resource_metadata`. The authorization server must mint tokens with
  `aud = <site>/mcp`.

## Build

`npm run build` runs `astro build`; the `astro:build:done` integration bundles
`mcp/bff.ts` → `dist/mcp-entry.mjs` (esbuild, ESM). `server.js` imports it
fail-soft: a missing or broken bundle logs and `/mcp` falls through; the site
still serves.

## Non-goals

No enrolment, attendance, waitlist, finance, reservation or commerce writes.
Those belong to the NV oOS toolkit/WordPress surfaces, not the public site.
Content writes require a manager session because the CMS authorises editorial
writes by session capability, not by the MCP token.
