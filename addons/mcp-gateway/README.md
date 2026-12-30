# NV oOS MCP Gateway
# ==================

<p align="center"><img src="assets/mcp-gateway.svg" alt="NV oOS MCP Gateway" width="128"></p>

A public, fleet-scoped **Model Context Protocol** endpoint for the
[NV oOS (Open Operator System)](https://github.com/nvdigitalsolutions/mcp-ai-wpoos)
platform — **WordPress** sites and **Laravel** apps. One API key, every bound
site — tools appear namespaced as `<site-slug>_<tool>`.

NV oOS runs on WordPress (GPL-3.0-or-later base plugin) and Laravel
(proprietary runtime); the gateway is runtime-agnostic because every NV oOS
site exposes the same native MCP endpoint.

The gateway is an **MCP aggregating proxy** speaking streamable HTTP
(MCP 2026-07-28): it authenticates callers with a public API key, forwards
`initialize` / `tools/list` / `tools/call` to the bound NV oOS sites' native
`/wp-json/mcp-ai/v1/mcp` endpoints using Fleet Operator tokens, and keeps
the fleet surface collision-free by prefixing tool names per site.

Deployment target: **Cloudways Velocity** (managed Node hosting) at
`https://mcp.nvoos.pro`. See
[`docs/operations/deployment/mcp-gateway-velocity-setup.md`](../../docs/operations/deployment/mcp-gateway-velocity-setup.md).

> **One-way mirror:** this addon is the canonical source and is synced to
> the standalone repo `nvdigitalsolutions/nvoos-mcp-gateway` (branch `main`)
> by `sync-mcp-gateway.yml`, which snapshots the subtree as one commit per
> sync and pushes **without `--force`** — the mirror main stays a linear
> fast-forward line, so hosting platforms (Cloudways Velocity) auto-deploy
> on every sync. Never commit to the standalone repo directly — the next
> sync overwrites it.

---

## Try it now — public demo key

No account needed. This **demo key** is bound to the public
`demo` site (`nvoos.pro`) and exposes exactly two namespaced tools:
`demo_get_environment_status` (read-only live WordPress/PHP/plugin report)
and `demo_deep_research` (multi-step research with citations; **not**
read-only — it can schedule background work and persist results).

```
Authorization: Bearer 4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o
```

Test the listing end to end with one `tools/list` call:

```bash
curl -s https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer 4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

The landing page at <https://mcp.nvoos.pro/> always renders the current
sandbox key under "Sandbox — read-only key" — use that copy if this key
ever rotates.
Operator-issued keys for private fleets are scoped per site and
constrained by each site's Fleet Operator allowlist.

For native-HTTP client configs (Claude Code `.mcp.json`, Codex
`config.toml`) and the prefixed-tool caveat, see
[`docs/operations/agent-host/coding-agent-mcp-tools.md` §5.4](../../docs/operations/agent-host/coding-agent-mcp-tools.md).

## Private-plane pilot (Tailscale / Aperture)

The public gateway is unchanged by Proposal 206. The optional private plane
puts Tailscale identity (and, when justified, Aperture grants) in front of
this gateway for operator/internal agents. Start with the runbook:

- [`docs/operations/deployment/mcp-gateway-tailscale-aperture-setup.md`](../../docs/operations/deployment/mcp-gateway-tailscale-aperture-setup.md)
- Proposal: [`206-mcp-gateway-tailscale-aperture-integration-proposal.md`](../../docs/project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md)

Pilot rule: grant **`nvoos/tools/demo_get_environment_status`** only.
`demo_deep_research` is `readOnlyHint: false` and is not part of a read-only
pilot.

Check that an aggregator's added prefix keeps every tool name legal before
enabling a connector:

```bash
npm run check:tool-names -- \
  --url https://mcp.nvoos.pro/mcp \
  --key "<gateway-key>" \
  --connector nvoos
```

Exit codes: `0` pass, `1` invalid names, `2` usage/transport error. The key is
never printed.

Aperture needed **`disable_standalone_sse: true`** before `0.3.5`: the gateway
downgraded `2025-11-25` to `2024-11-05` and answered `GET /mcp` with JSON,
which stalled Aperture's legacy standalone-SSE connect at `TOOLS: None`.
`0.3.5` negotiates `2025-11-25` and returns `405` for an SSE GET, so the
workaround can be removed after deploy; leaving it on is harmless. See
Proposal 206 §5.8.

For people or clients on unmanaged devices, gate a **separate** hostname with
Cloudflare Access and validate `Cf-Access-Jwt-Assertion`; never gate the public
endpoint. See Proposal 206 §5.8.

## Endpoints

| Route | Auth | Purpose |
|-------|------|---------|
| `GET /mcp` | public | Streamable-HTTP discovery JSON |
| `POST /mcp` | Bearer key | JSON-RPC 2.0 (initialize, ping, notifications, tools/list, tools/call, resources/*, prompts/*) |
| `GET /health` | public | Minimal status + per-site health registry |
| `GET /health/full` | Bearer key | Full view (host-only URLs, bindings) |
| `GET /admin/policy` | Operator token | Effective policy + quota table (read-only) |
| `POST /admin/policy-sim` | Operator token | Replay a candidate policy against recorded calls |
| `GET /admin/catalog` | Operator token | Fleet catalog with per-site lifecycle states |
| `GET /admin/route` | Operator token | Resolved route ladder + breaker state (read-only) |
| `GET /` | public | Human landing page (directory reviewers) |

## Configuration (env only)

| Variable | Required | Purpose |
|----------|----------|---------|
| `GATEWAY_PUBLIC_KEYS` | **yes** | Public keys → site slugs: `key=slug-a,slug-b;key2=slug-c` (or JSON object) |
| `GATEWAY_PUBLIC_KEYS_PREVIOUS` | no | Rotation overlap — previous key map (warns once on use) |
| `GATEWAY_KEY_LABELS` | no | Human-readable names for public keys, same forms as `GATEWAY_PUBLIC_KEYS` (`key=label;…` or JSON object). The label becomes the key's identity in logs, audit events, quota scopes and policy simulation — the raw key is never logged. Unlabelled keys use a stable `k_<digest>` fingerprint. Labels must be unique. |
| `PUBLIC_SITE_SLUGS` | no | Privacy filter for the public `/health` endpoint: comma-separated slugs visible without auth (`*` or unset = all configured sites). `/health/full` always reports every site. |
| `PUBLIC_DEMO_KEY` | no | Operator-published sandbox key rendered in the optional "Sandbox — read-only key" section of the `GET /` landing page (never substituted into the primary OAuth / API-key examples). A public, site-scoped credential — never a secret. The current value is also published in this README and in the registry/listing descriptions; keep those copies in sync on rotation. Unset = the sandbox section is omitted. |
| `NVOOS_SITE_<SLUG>_URL` | per site | Upstream MCP endpoint, full URL incl. `/wp-json/mcp-ai/v1/mcp` |
| `NVOOS_SITE_<SLUG>_TOKEN` | per site | Fleet Operator token (`op_xxxx.SECRET`); never logged or returned |
| `AUTH_MODE` | no | `strict` (default) fails closed at boot when no keys are set |
| `UPSTREAM_TIMEOUT_MS` | no | Per-site timeout for tools/list + notifications (default 20000) |
| `UPSTREAM_TOOL_TIMEOUT_MS` | no | tools/call budget only — long-running tools get more room without slowing tools/list (default: `UPSTREAM_TIMEOUT_MS`) |
| `GATEWAY_OAUTH_ISSUER` | no | OAuth 2.1 authorization server issuer (e.g. Auth0 tenant). Setting it turns the gateway into an RFC 9728 protected resource — see the OAuth section below |
| `GATEWAY_OAUTH_JWKS_URI` | no | JWKS override (default: issuer's `/.well-known/jwks.json`) |
| `GATEWAY_OAUTH_RESOURCE` | no | RFC 8707 resource identifier / token audience (default `https://mcp.nvoos.pro`) |
| `GATEWAY_OAUTH_DEFAULT_SITES` | no | Fallback slugs for a valid OAuth token with no `site:<slug>` scope and no account binding (legacy ChatGPT OIDC-only fallback). Keep it pointed at a sandbox site, if at all — directory policy treats a shared default as sample data. Unset = such tokens get 403 `insufficient_scope` |
| `GATEWAY_OAUTH_PUBLIC_SITES` | no | Allowlist of site slugs advertised in the RFC 9728 document and WWW-Authenticate challenges (`scopes_supported`). Unset = advertise every configured site. Set it to the reviewable reach so unreviewable sites never leak into metadata |
| `GATEWAY_OAUTH_USER_SITES` | no | Per-user site bindings: identities (email or token subject) → site slugs, as `alice@example.com=site-a,site-b;auth0-123=site-c` or a JSON object (`{"alice@example.com":["site-a"]}`). Lets OIDC-only connectors reach the signed-in user's own sites instead of a shared default. Identities match case-insensitively; unverified email claims are skipped |
| `GATEWAY_OAUTH_USER_SITE_CLAIM` | no | Optional claim name carrying a site-slug list or space/comma-separated string (e.g. `https://nvoos.pro/sites`). Takes precedence over `GATEWAY_OAUTH_USER_SITES`. Unknown slugs are ignored |
| `GATEWAY_ACCESS_TEAM_DOMAIN` | no | Cloudflare Access team domain (`https://<team>.cloudflareaccess.com`). Set together with `GATEWAY_ACCESS_AUD` to accept signed `Cf-Access-Jwt-Assertion` tokens |
| `GATEWAY_ACCESS_AUD` | no | Access application AUD tag (Zero Trust → Access controls → Applications → Edit). Opaque; stable unless the application is recreated |
| `GATEWAY_ACCESS_JWKS_URI` | no | Override for the team's `/cdn-cgi/access/certs` endpoint |
| `GATEWAY_ACCESS_REQUIRED_HOSTS` | no | Comma-separated hostnames where an Access token is mandatory (e.g. `mcp-private.nvoos.pro`). Rejects a static key with no token — defence in depth against origin bypass |
| `GATEWAY_ACCESS_DEFAULT_SITES` | no | Site slugs granted to a valid Access identity (Access tokens carry no `site:<slug>` scopes). Empty = 403 `no_sites_bound` |
| `TRUST_PROXY` | yes on Velocity | `1` — NGINX sets X-Forwarded-For |
| `ALLOWED_ORIGINS` | no | Comma-separated CORS origins for browser-based clients |
| `MAX_JSON_BODY` | no | Body limit (default `1mb`) |
| `RATE_LIMIT_GLOBAL` / `_MCP` / `_HEALTH` | no | Per-group budgets (defaults 600/5min, 120/min, 60/min) |
| `TOOL_QUOTAS` | no | Per-tool quotas, compact form: `<pattern>:<rate>/<window>:<burst>` — e.g. `delete_post:5/1h:2,woo_*:60/1m:*`. Most-specific pattern wins. (Proposal 094) |
| `GATEWAY_POLICY` | no | Policy ruleset (JSON string) — see the policy reference below. (Proposal 094) |
| `POLICY_FILE` | no | Alternative: path to a JSON policy file (Git-versioned policy, read at boot). |
| `SHADOW_POLICY` | no | Shadow ruleset (JSON string) — evaluated and logged, never enforced. |
| `GEO_MAP` | no | JSON object mapping public key ids to ISO country codes (used when not behind a trusted proxy). Keys may be raw public keys or their `GATEWAY_KEY_LABELS` label / fingerprint. |
| `GATEWAY_ADMIN_TOKEN` | no | Operator token enabling the `/admin/*` surface (inert without it). |
| `GATEWAY_ADMIN_TOKEN_PREVIOUS` | no | Rotation overlap — previous operator token accepted during a rotation window (warns once). |
| `GATEWAY_ROUTE_LADDER` | no | Per-tool failover: `pattern:slug>slug[?401],…` — e.g. `deep_research:site-a>site-b`. **Default off.** (Proposal 215) |
| `GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS` | no | Max candidates tried per call (default `3`). |
| `GATEWAY_BREAKER_THRESHOLD` | no | Consecutive eligible failures before a site's breaker opens (default `5`). |
| `GATEWAY_BREAKER_COOLDOWN_MS` | no | Open → half-open cooldown (default `30000`). |
| `GATEWAY_RETRY_SAFE_TOOLS` | no | Glob allowlist of **idempotent** tools that may fail over on any non-policy failure even when a result was surfaced (e.g. `get_*,read_*`). Default: only transport/no-result failures are retried. Policy effects are always terminal. |
| `AUDIT_SINK_URL` / `AUDIT_SINK_SECRET` | no | HMAC-signed webhook for governance events (deny, quota_exceeded, call_ok…). Must be set together. |
| `SITE_LIFECYCLE` | no | Per-site catalog states: `slug-a:draft,slug-b:published` (default `published`). |

Slug → env suffix mapping: `site-a` → `NVOOS_SITE_SITE_A_*` (uppercase,
hyphens → underscores).

### Example

```env
GATEWAY_PUBLIC_KEYS=demo-public-key-1234567890=demo-site
NVOOS_SITE_DEMO_SITE_URL=https://demo.example.com/wp-json/mcp-ai/v1/mcp
NVOOS_SITE_DEMO_SITE_TOKEN=op_xxxx.SECRET
AUTH_MODE=strict
TRUST_PROXY=1
```

### Binding the ShedCloud shim as a site (Proposal 200)

`addons/shed-client` is a stdio→HTTP shim for Shed's MCP server. It binds
like any other site — slug `shed` → `NVOOS_SITE_SHED_*`:

```env
NVOOS_SITE_SHED_URL=http://127.0.0.1:8473/mcp
NVOOS_SITE_SHED_TOKEN=<shim shared secret>
GATEWAY_PUBLIC_KEYS=<key>=shed
```

Tools surface as `shed_shed_<tool>`. See `addons/shed-client/README.md` and
`addons/shed-client/env.example` for the shim side and the write gate.

## Policy & quotas (Proposal 094)

Per-tool quotas and declarative policy ride on top of the group budgets.
Sites remain the deep enforcement layer (per-tool RPM, token budgets,
iteration caps, capability boundaries, nefarious-usage auto-shutdown) —
the gateway adds the fleet layer and can only tighten, never weaken.

### Quotas

```env
TOOL_QUOTAS=delete_post:5/1h:2,woo_*:60/1m:*,*:600/5m:*
```

Breaches return HTTP 429 + RFC 9558 headers
(`RateLimit-Limit/Remaining/Reset`, `RateLimit-Policy`) with the JSON-RPC
error `-32099`. Buckets are scoped `(key × site × tool)` — one noisy key
cannot exhaust another's budget.

### Policy grammar

```json
{
  "rules": [
    {
      "id": "no-night-deletes",
      "effect": "deny",
      "tool": { "match": "delete_*" },
      "time": { "window": { "tz": "Europe/London", "days": [1,2,3,4,5], "start": "09:00", "end": "17:00" } },
      "claims": { "https://nvoos.example/tenant_id": [ "acme" ] },
      "scopes": [ "site:demo" ]
    }
  ]
}
```

First match wins. Effects: `deny` (403 + `-32001`), `require_approval`
(428 + `-32002` with a redacted preview). Conditions: `tool.match` (glob),
`site`, `key`, `time.window` (IANA tz, ISO weekdays 1–7, midnight-crossing
windows), `geo.country` (ISO alpha-2), `claims` (every named claim must match
at least one listed value; a missing claim never matches), and `scopes` (every
listed scope must be present). Denied tools are filtered out of `tools/list`
entirely (kept out of model context).

`key` matches the raw public key (legacy rules keep working), the
`GATEWAY_KEY_LABELS` label, or the `k_<digest>` fingerprint. Prefer the label:
the recorder only stores the safe identity, so a raw-key rule matches live but
cannot be replayed by `/admin/policy-sim` (the gateway logs a boot warning for
any rule that still lists a raw key).

### Inspection

- `dryRun: true` on `tools/call` evaluates policy + quotas without
executing or consuming — the result carries `would_execute`, `policy`, and
`quota`.
- `POST /admin/policy-sim` replays a candidate policy against the last 200
recorded calls (argument keys only) and diffs it against the live policy.
- `SHADOW_POLICY` evaluates in parallel and logs — never enforces.

## Tool namespacing
- `tools/list` merges every site bound to the key and prefixes names with
  an underscore separator: `site-a_create_post`, `site-b_woo_get_products`.
  (The underscore is deliberate — the MCP tool-name grammar forbids dots,
  and OpenAI connectors normalize illegal names, breaking dot-prefixed
  round-trips.)
- `tools/call` accepts the prefixed name (always), a legacy dot-prefixed
  name from pre-0.2.1 listings, or a bare name when the key is bound to
  exactly one site (passthrough mode).
- A failing upstream degrades the list to a `_meta.gateway.errors` entry
  instead of failing the whole call.
- Every tool carries a human-readable `title` (upstream `title`, then
  `annotations.title`, otherwise derived from the tool name:
  `get_environment_status` → "Get Environment Status") alongside the three
  explicit safety hints.
- v1 aggregation limitation: `resources/*` and `prompts/*` use the first
  bound site.

## Route ladder & circuit breaker (Proposal 215)

By default a tool name resolves to **one** site, as above. `GATEWAY_ROUTE_LADDER`
adds an ordered candidate list so a `tools/call` can fail over to the next
healthy site:

```env
GATEWAY_ROUTE_LADDER=deep_research:site-a>site-b,get_environment_status:site-a>site-b
```

- `pattern` is the bare upstream tool name (glob `*` allowed, most-specific wins —
the same grammar as `TOOL_QUOTAS`). `>` separates candidates; `?401` opts in to
failing over on an upstream `401` (default off — a 401 is a stale-credential
fault, RFC 9110 §15.5.2).
- **Only eligible failures fail over**: `429`, `408`, `502`, `503`, `504`, a
transport failure, and a `401` only when opted in. `403`/`400`/policy effects
(`-32001`/`-32002`) are terminal; a failure **after a response body began** is
terminal too (a `tools/call` is not idempotent — RFC 9110 §9.2.2).
- **Candidates never widen a key's reach**: a candidate is only tried when it is
in the key's binding *and* passes policy. The ladder can pick among sites the
key already reaches, never add one.
- **Circuit breaker**: a site is skipped after `GATEWAY_BREAKER_THRESHOLD`
consecutive eligible failures; `/health` reports the breaker state per public
site, `/health/full` reports the full view. State is in-memory per process.
- **Result metadata**: a `tools/call` response carries
`_meta.gateway.route = { requested, used, failover, attempts }` so a client and
a trace can see which candidate answered. `GET /admin/route` exposes the
resolved ladder and breaker state to operators.
- **Structured 401**: a `wp_mcp_ai_mcp_auth_required` 401 becomes
`error.data.code = "operator_token_stale"` and emits an `auth_expired` audit
event (gateway-ops runbook step 1, automated).

## Behavior & security

- Protocol negotiation: `initialize` echoes the highest protocol version both
  sides support (`2026-07-28` → `2024-11-05`), defaulting to `2024-11-05`
  when the client sends no version — strict clients (Zed, Claude Desktop)
  abort with "Unsupported protocol version" when the server hardcodes a
  version they do not speak.
- Stateless — no sessions, no SSE in v1 (the July 2026 spec revision makes
  stateless transport first-class).
- Fail-closed: no keys configured in strict mode → boot refuses; a key bound
  to no configured site → 503; unknown key → 401 with `WWW-Authenticate`.
- Rate limits are per public key (one noisy key cannot exhaust another's
  budget); upstream tokens are header-only and never appear in responses,
  logs, or errors. The key's **logged identity** is its
  `GATEWAY_KEY_LABELS` label or a `k_<digest>` fingerprint — never the key
  itself — so a log reader cannot replay a credential. The raw key stays on
  the request object solely for live policy matching and a static
  `GEO_MAP`.
- Auth: static API keys in v1; OAuth 2.1 (RFC 8414 + dynamic client
  registration) is the ChatGPT-connector path — live on the production
  gateway since 2026-11-01 (Auth0 tenant, Proposal 099). Cloudflare Access is
  a third identity source for the private plane (below).

## Cloudflare Access — people and clients (private plane)

The public edge never depends on this. Access puts **identity** in front of a
separate hostname (for example `mcp-private.nvoos.pro`) so people and client
contacts authenticate with SSO and every request carries a per-person audit
identity — without installing anything.

Cloudflare authenticates the person, then forwards a signed
`Cf-Access-Jwt-Assertion` header. The gateway verifies that token and maps it
to an identity; the person never holds a shared credential.

```env
GATEWAY_ACCESS_TEAM_DOMAIN=https://<team>.cloudflareaccess.com
GATEWAY_ACCESS_AUD=<application AUD tag>
GATEWAY_ACCESS_DEFAULT_SITES=demo
GATEWAY_ACCESS_REQUIRED_HOSTS=mcp-private.nvoos.pro
```

What the gateway verifies (Cloudflare's application-token contract):

| Check | Detail |
|-------|--------|
| Header | `Cf-Access-Jwt-Assertion` only — never the `CF_Authorization` cookie (not guaranteed to be forwarded) |
| Signature | RS256 against `…/cdn-cgi/access/certs`, key selected by `kid` (JWKS cached 5 min, refetched once on an unknown `kid` — Cloudflare rotates every 6 weeks and keeps the old key for 7 days) |
| Issuer | exactly the team domain |
| Audience | the application AUD tag, exact match (an opaque hex tag, so no URL-variant matching) |
| Time | `exp` in the future, `nbf` not in the future, 60 s skew |
| Type | `app`; an `org` global-session token is rejected |
| Identity | non-empty `sub` → a person; `common_name` → a service token |

Identity mapping:

| Token | `gatewayKeyId` | `gatewayKeyLabel` |
|-------|----------------|-------------------|
| Person | `access:<sub>` | `email` |
| Service token | `access:svc:<client-id>` | `svc:<client-id>` |

Logs, audit events, quota scopes and policy therefore read
`alice@client.example` (or the service-token id) instead of a shared key, and
rules can target either form: `{"key": ["alice@client.example"]}` or
`{"claims": {"email": ["alice@client.example"]}}`.

Operational rules:

- **The origin must be Cloudflare-only** (Tunnel, or an IP allowlist for the
  Cloudflare ranges). JWT verification is the boundary; a reachable origin can
  be called directly.
- `GATEWAY_ACCESS_REQUIRED_HOSTS` makes the private hostname reject a static
  key with no Access token — defence in depth for an accidentally exposed
  origin.
- **Scripts** use Cloudflare **service tokens**
  (`CF-Access-Client-Id` / `CF-Access-Client-Secret`). They still produce a
  JWT, so attribution and policy work the same way.
- Interactive MCP clients (Claude Desktop, Cursor, ChatGPT) cannot complete an
  Access login — keep them on the public hostname with a scoped key.
- `Cf-Access-Authenticated-User-Email` is **never read**: it is unsigned, and
  anyone who can reach the origin can forge it.
- A present-but-invalid Access token is rejected, never downgraded to another
  credential sent in the same request.

## Claude Code plugin

The addon ships a Claude Code plugin (`.claude-plugin/plugin.json`,
`commands/connect.md`, `skills/gateway/`) that syncs to the mirror repo.
The mirror doubles as the plugin's marketplace (`.claude-plugin/marketplace.json`),
so it installs by name:

```
/plugin marketplace add nvdigitalsolutions/nvoos-mcp-gateway
/plugin install nvoos-mcp-gateway@nvoos-marketplace
```

Enabling the plugin prompts for the gateway API key (stored securely as a
sensitive `userConfig` option) and substitutes it into the MCP server's
`Authorization` header. For a quick evaluation, enter the public
read-only sandbox key from above.

Release discipline: `version` in `.claude-plugin/plugin.json` must be
bumped with every gateway release or installed plugins never see updates.

A slimmer, directory-ready distribution (`nvoos-gateway`, plugin-only files
plus icon) ships in `addons/claude-gateway-plugin/` and syncs to
`nvdigitalsolutions/nvoos-claude-gateway-plugin` — use that for the
Anthropic directory submission.

## OAuth 2.1 resource server (opt-in per deployment; live on mcp.nvoos.pro)

With `GATEWAY_OAUTH_ISSUER` set, the gateway acts as an RFC 9728 protected
resource **alongside** static keys:

- `GET /.well-known/oauth-protected-resource` (+ the `/mcp` path-insertion
  variant) serves the protected-resource metadata document (inert 404 when
  OAuth is unconfigured).
- 401 responses carry `WWW-Authenticate: Bearer resource_metadata="…",
  scope="…"` so MCP clients can run the OAuth 2.1 authorization-code + PKCE
  flow against the configured authorization server.
- JWT bearer tokens validate against the AS JWKS (cached, fail-closed):
  signature, `iss`, `aud` (RFC 8707 resource binding), `exp`/`nbf`, and
  scope.
- Site binding resolves in order: explicit `site:<slug>` token scopes and
  the signed-in account's own binding from `GATEWAY_OAUTH_USER_SITE_CLAIM`
  or `GATEWAY_OAUTH_USER_SITES`. When an account binding resolves it is
  authoritative and intersects explicit scopes (so requesting every
  advertised scope cannot widen a user beyond their own sites). With no
  account binding, explicit scopes win over the optional shared
  `GATEWAY_OAUTH_DEFAULT_SITES` sandbox fallback. Tokens or accounts that
  resolve no configured site get 403 `insufficient_scope`.
- `GATEWAY_OAUTH_PUBLIC_SITES` narrows the advertised `site:<slug>` scopes
  to the reviewable reach; unset advertises every configured site.
- Upstream proxying is unchanged: the gateway always exchanges for the
  site's own Fleet Operator token — OAuth tokens are never forwarded
  upstream (no confused-deputy passthrough).

Authorization server: any OAuth 2.1 AS with RFC 8414 metadata + JWKS
(Auth0 is the platform convention). Dynamic client registration (RFC 7591)
belongs to the AS, not the gateway.

**ChatGPT connector notes** (verified against the live production setup,
2026-11-01):

- The Auth0 API identifier must equal the full MCP server URL, e.g.
  `https://mcp.nvoos.pro/mcp` — ChatGPT binds `resource` to the
  path-insertion metadata URL (RFC 9728 §3.3), and Auth0 matches it
  exactly.
- ChatGPT requests ALL scopes from the AS `scopes_supported` and expects
  an exact match in the token response (else `OAUTH_SCOPES_MISMATCH`) —
  a post-login Action (`api.accessToken.addScope`) grants the OIDC set.
- None of those scopes are `site:*`. Bind OIDC-only users to their own
  sites via `GATEWAY_OAUTH_USER_SITE_CLAIM` / `GATEWAY_OAUTH_USER_SITES`
  (or pair the deployment with `GATEWAY_OAUTH_DEFAULT_SITES=<sandbox-slug>`
  for a shared sandbox). Explicit `site:<slug>` scopes are intersected with
  an account binding when one resolves, and otherwise win over the shared
  fallback.

**Claude Connector directory notes** (verified against the 2026-12-15
submission refusal):

- Directory policy refuses listings that look staging/demo-hosted and
  servers where every signed-in user lands on shared sample data. List the
  production host (`https://mcp.nvoos.pro/mcp`) under a non-demo name, map
  each signed-in account to its own site(s) through the account binding
  above, and keep the public demo key as a separate sandbox path — never
  as the OAuth default.
- Only the sites the reviewer's account can actually exercise belong in
  `GATEWAY_OAUTH_PUBLIC_SITES`; extra `scopes_supported` entries count as
  declared-but-unreviewable reach and block approval. Do not point
  `GATEWAY_OAUTH_DEFAULT_SITES` at `demo` on the directory deployment.
- Tool entries must carry a `title` plus the three explicit safety
  booleans; the gateway derives a title when the upstream tool omits one.

## Development

```bash
npm install
npm test        # node:test suites — fake upstreams, no infrastructure
npm run dev     # node --watch src/index.js
```

Local smoke test against the docker compose dev site:

```bash
GATEWAY_PUBLIC_KEYS="dev-key-1234567890abcd=docker" \
NVOOS_SITE_DOCKER_URL="http://localhost:8000/wp-json/mcp-ai/v1/mcp" \
NVOOS_SITE_DOCKER_TOKEN="<assistant/operator token>" \
PORT=8899 npm start
# → curl http://127.0.0.1:8899/mcp
```

## Ecosystem discovery

**Claude Directory** — [NV oOS MCP Gateway](https://claude.ai/directory/nvoos-mcp-gateway) (community connector):

![NV oOS MCP Gateway in the Claude Directory](assets/listing-claude-directory.png)

**Official MCP Registry** — `io.github.nvdigitalsolutions/nvoos-mcp-gateway` (plus the stdio bridge):

![NV oOS servers in the Official MCP Registry](assets/listing-mcp-registry.png)

The public endpoint `https://mcp.nvoos.pro/mcp` is listed in the **official
MCP Registry** (`registry.modelcontextprotocol.io`) as
`io.github.nvdigitalsolutions/nvoos-mcp-gateway` — a streamable-HTTP remote
with a required `Authorization` header. The registry metadata lives in
[`server.json`](./server.json) and is published with the `mcp-publisher`
CLI. Community directories (mcpservers.org, mcp.directory, PulseMCP, Glama)
carry entries that point back here; the `GET /` landing page is the
directory-reviewer surface. The registry `description` and `_meta.demo`
carry the same public demo key, so listings that auto-import from the
registry show a working credential without a second click — refresh them
with the README on rotation.

## Credits

The gateway bundles four MIT-licensed runtime packages: `cors`, `express`,
`express-rate-limit`, and `helmet`. Full per-package attribution and license
texts are in [`THIRD_PARTY_NOTICES.md`](./THIRD_PARTY_NOTICES.md); the
repo-wide index is [`CREDITS.md`](../../CREDITS.md).

## License

GPL-3.0-or-later — see the repository LICENSE.
