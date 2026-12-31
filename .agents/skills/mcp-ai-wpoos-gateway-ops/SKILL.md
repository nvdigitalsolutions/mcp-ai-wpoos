---
type: Skill
name: mcp-ai-wpoos-gateway-ops
description: "NV oOS MCP Gateway (addons/mcp-gateway → nvoos-mcp-gateway mirror → Cloudways Velocity at mcp.nvoos.pro): public-key management, the upstream-401 token re-mint loop, deploy verification, the OAuth 2.1 / ChatGPT connector track (Auth0, DCR, PKCE), registry publishing via mcp-publisher, and directory submissions. Use when operating the gateway, debugging auth/upstream errors, deploying to Velocity, or continuing MCP directory submissions."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# mcp-ai-wpoos — Gateway ops

## What / where

- Canonical source: `addons/mcp-gateway/` (Node, express, zero-added-deps, env-configured, fail-closed).
- One-way mirror: `nvdigitalsolutions/nvoos-mcp-gateway` (`main`) via `.github/workflows/sync-mcp-gateway.yml` — snapshot commit per sync, no `--force`, version-guarded (older `package.json` versions are skipped). Never commit to the mirror directly.
- Deploy target: Cloudways Velocity at **`https://mcp.nvoos.pro`** (app `6711241`, server `1677389`, repo `nvdigitalsolutions/nvoos-mcp-gateway@main`). Auto-deploy is enabled on the link, but it has silently missed pushes — on 2026-12-14 the mirror advanced three times (0.3.5, 0.3.6, 0.4.0) and nothing deployed until a console Redeploy. The Cloudways MCP `velocity_tools` surface is **read-only with the current token**: app / build-config / deployment-history / env-var reads work, but every write (`velocity_build_config_update` with `deploy: true`, `velocity_env_vars_upsert`) returns `403 insufficient_scope`. Deploys and env edits need the console.
- Tracking issue: **#6902**. Deploy guide: `docs/operations/deployment/mcp-gateway-velocity-setup.md`. Submission pack: `docs/operations/deployment/mcp-gateway-directory-submission.md`.

## Live map (verified 2026-11-03)

| Slug | Site | Visibility |
|---|---|---|
| `demo` | `https://nvoos.pro` | Public — demo key, listings |
| `client-a` | `<client-site-1>` | Private client — own key |
| `client-b` | `<client-site-2>` | Private client — own key |
| `console` | `https://console.nvoos.cloud` | (not bound at time of writing) |

- `PUBLIC_SITE_SLUGS=demo` — public `/health` reports only `demo`; `/health/full` (keyed) reports every site.
- **OAuth 2.1 is configured** (Auth0 tenant `https://nvoos.us.auth0.com`) —
  see the OAuth section below; static keys + OAuth coexist.
- Demo key (public by design, **not a secret**; published on the landing
  page, READMEs, and listing descriptions): bound to `demo` only,
  allowlisted `get_environment_status` + `deep_research`. Mirrored in
  `addons/mcp-gateway/server.json`, the plugin READMEs/descriptions, and
  the directory submission pack — sync every copy on rotation.
- Client sites carry their **own** public keys (one key may bind both sites when the same client owns them).
- Real slug → site mapping is kept in the local ops skill, not here.

## Public keys — GATEWAY_PUBLIC_KEYS

- Syntax: `key=slug-a,slug-b;key2=slug-c` (or a JSON object `{"key":["slug-a"]}`).
  `;` = entry separator, `=` = key→sites, `,` = multiple sites. A trailing `;`
  is harmless. Whitespace is trimmed.
- Keys are 32-byte `base64url` (`node -e "console.log(require('crypto').randomBytes(32).toString('base64url'))"`)
  — the alphabet can never contain `;`, `,`, or `=`, so no quoting is needed.
  Minimum length 16 (`MIN_KEY_LENGTH`).
- **One variable, one line**: the Velocity dashboard must have a single
  `GATEWAY_PUBLIC_KEYS` row holding the whole map — duplicate rows do not
  merge.
- **Fail-closed**: a key bound to an unconfigured slug (no
  `NVOOS_SITE_<SLUG>_URL`/`_TOKEN`) is a boot error and takes the whole
  gateway down — add the site vars in the same env edit as the key.
- Rotation: new key in `GATEWAY_PUBLIC_KEYS`, old one in
  `GATEWAY_PUBLIC_KEYS_PREVIOUS` (accepted with a one-time warning), remove
  once consumers switched.
- **The logged identity is never the key** (0.3.7): `GATEWAY_KEY_LABELS`
  (`key=label;…` or a JSON object) names keys; request logs, audit-sink
  events, quota scopes, rate-limit buckets, the policy-sim recorder and
  `GET /admin/policy` all carry the label, or a stable `k_<digest>`
  fingerprint when unlabelled. Label every operator/client key so audit
  lines are readable — e.g.
  `GATEWAY_KEY_LABELS=<demo-key>=demo;<client-key>=client-a`. Labels must
  be unique (they scope quotas); malformed or duplicate labels fail the
  boot, a label for an unconfigured key only warns.
- `GEO_MAP` and policy `rule.key` accept the raw key, the label or the
  fingerprint. Prefer the label in rules: the recorder stores only the
  safe identity, so a raw-key rule matches live but cannot be replayed by
  `/admin/policy-sim` — 0.3.7 logs a boot warning for such rules.
- `PUBLIC_SITE_SLUGS` (added 2026-11-01, PR #7347): comma-separated slugs
  visible on the public `/health`; unset/`*` = all (legacy). Hidden sites
  stay invisible publicly and their degradation does not flip the public
  `status`; `/health/full` always reports everything. Unknown slugs are
  **boot warnings, never fatal** (a typo hides sites — the safe direction).
- `PUBLIC_DEMO_KEY` (added 0.3.2, PR #7446): optional — when set, the
  public landing page (`GET /`) renders the operator-published sandbox
  credential in an optional "Sandbox — read-only key" section
  (HTML-escaped) and never substitutes it into the primary OAuth /
  API-key examples. Unset = the sandbox section is omitted. Public-by-design;
  the Velocity env is the source, mirrored into the landing page, READMEs,
  and listing descriptions (the registry `description` carries it — 94
  chars, inside the 100-char limit). On rotation update the env and every
  mirror, then bump + republish the registry entry.

## Upstream 401 playbook (the recurring failure)

Symptom (Proposal 215, 0.6.0): a `tools/call` error carries
`error.data.code: "operator_token_stale"` (a `wp_mcp_ai_mcp_auth_required`
401 is now classified) and an `auth_expired` audit event is emitted; a
tools/list still degrades to `_meta.gateway.errors.<slug>` so other sites
keep flowing.

1. Identify the host: `GET /health/full` with any key → `sites.<slug>.url`.
   The `breaker` field shows whether the site is cooling down.
2. Probe the site directly:
   `curl -s -X POST https://<host>/wp-json/mcp-ai/v1/mcp -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{...}}'`
   — the plugin's structured `{"code":"wp_mcp_ai_mcp_auth_required",...}`
   401 means the **operator token is stale/rotated** (not a bot-wall; a
   Cloudways Anti-Bot/Imunify wall would return HTML/403).
3. Fix on the target site: Settings → External Operators → re-mint the
   demo/client operator's token (**full `op_xxxx.SECRET`**, both halves, no
   trailing whitespace) and set its Allowed tools (least privilege —
   e.g. `get_environment_status` for public demo keys).
4. Update `NVOOS_SITE_<SLUG>_TOKEN` in the Velocity env (env edits restart
   the app — `/health` `uptime` resets).
5. Verify: `tools/list` shows no `_meta.gateway.errors` + one safe
   `tools/call` (e.g. `<slug>.get_environment_status`).

**Route ladder & breaker (Proposal 215, 0.6.0):**

- `GATEWAY_ROUTE_LADDER=pattern:slug>slug[?401]` fails a `tools/call` over
  to the next candidate on eligible errors (429/408/502/503/504/transport;
  401 only with `?401`). Default off. Response metadata:
  `_meta.gateway.route = { requested, used, failover, attempts }`.
- `GATEWAY_BREAKER_THRESHOLD` (default 5) / `GATEWAY_BREAKER_COOLDOWN_MS`
  (default 30000). `/health` shows `breakers.<slug>: open|half_open|closed`;
  `/health/full` shows the full breaker view; `GET /admin/route` shows the
  resolved ladder + breaker state (read-only).
- `GATEWAY_ADMIN_TOKEN_PREVIOUS` — admin token rotation overlap (warns once).
- A candidate is only tried when the key is bound to it AND policy allows; the
  ladder never widens a key's reach. A `403`/policy deny is terminal.
- **Compatibility when upgrading to 0.6.0** (verified against the 0.5.1 tree):
  `initialize`, `ping`, `tools/list`, OAuth, auth/middleware, policy, quotas
  and `resources/*` / `prompts/*` are byte-identical. The only additions are
  `_meta.gateway.route` on `tools/call`, the `breakers` field on `/health`
  (and `breaker` per site on `/health/full`), and `error.data.code:
  "operator_token_stale"` on a stale-operator 401. Existing clients (Claude
  Desktop/Code, ChatGPT connector, OpenAI-compatible) are unaffected; the
  ladder is default-off, so a deploy with no env edit changes nothing.

## Deploy verification ladder

- **Version marker**: the `version` field of `GET /health` (public) and
  `GET /health/full` (keyed) must equal `addons/mcp-gateway/package.json`'s
  `version` — there is **no `/health.version` route** (it 404s; verified live
  2026-11-03). The `VERSION` constant in `src/index.js` is a hardcoded string
  that must track it (PR #7345 added the comment + a health test that
  enforces the contract — a version bump that misses the constant now fails
  the suite). Historical: the 0.2.0 bump forgot it and `/health` lied 0.1.1.
- **0.2.0 fingerprints** (independent of the marker): `traceparent` response
  header + RFC 9558 `RateLimit-*` headers (the policy layer).
- **Restart clock**: `uptime` tells when the app last restarted — compare
  against the mirror-sync time to judge whether a deploy landed.
- **Redeploy is a console action** (verified 2026-12-14). Read state
  headlessly instead: `velocity_app_list` → app `6711241`,
  `velocity_deployment_history_list` → last `commit_sha`/`status`,
  `velocity_build_config_get`, `velocity_env_vars_list` (returns values, so
  treat the output as secret). To ship: console → **Deployment Settings →
  Save & Deploy**, or **Deployments → Redeploy** (pulls HEAD of `main`).
- **Auto-deploy can miss pushes silently.** On 2026-12-14 the link was
  `active` with `auto_deploy: true`, the mirror advanced three times, and no
  deployment record was created — production stayed on 0.3.4 for ~3.6 days
  while the mirror was on 0.4.0. The sync workflow's `deploy-verify` job now
  polls `/health` after each push and fails on a version mismatch; it does not
  redeploy (writes are console-only), so compare `/health` `version` with
  `addons/mcp-gateway/package.json` and redeploy from the console when they
  differ.
- **Stale deploy** (mirror advanced, `/health` version behind, uptime older
  than the sync): Velocity auto-deploy missed it → Deployment Manager shows
  a commit not in the mirror history → disconnect/reconnect the GitHub repo
  and redeploy (§7 of the setup guide). Also the CI-skip-marker incident:
  a squash body absorbing `[ci skip]` runs zero workflows — recover with a
  follow-up PR touching `addons/mcp-gateway/**` or
  `gh workflow run sync-mcp-gateway.yml --ref alpha-working`.
- **Env edit pitfall**: paste-append, never replace the whole env set — the
  replace dropped three site-var groups in one session (2026-11-01).

## Policy rules: claims, scopes and the audience contract (P1-6, 2026-12-03)

The policy evaluator (`src/policy/evaluator.js`) can match on the **validated
token claims**, not just tool/site/key/time/country:

- `claims`: every named claim must match at least one listed value. A claim
  may be a scalar or an array in the token; a missing claim, `null` or a
  non-scalar value **never matches** (absence is never a wildcard).
- `scopes`: every listed scope must be present.
- Both compile to sets like `site`/`key` and validate at boot. Rules without
  the new conditions are unchanged.
- Auth middleware attaches `req.gatewayClaims` / `req.gatewayScopes`; API-key
  requests get empty defaults, so a claim-conditional rule fails closed for
  static-key traffic unless that is intended.

```json
{ "id": "tenant-writes", "effect": "deny", "tool": { "match": "write_*" },
  "claims": { "https://nvoos.example/tenant_id": ["acme"] },
  "scopes": ["site:demo"] }
```

**Audience:** a signature-valid token with **no `aud` is a hard 401**
(`invalid_audience`), pinned by `audienceMatches()` and an end-to-end
`validateAccessToken()` case (`undefined`, `null`, `''` all fail). Accepted
forms are the resource URI, its trailing-slash form and the `/mcp` or parent
form; a bare host never satisfies an endpoint resource. This is PD-2 rule 4
(`docs/project/proposals/decisions/177-PD-2-identity-and-claims.md`).

## Cloudflare Access — people & clients (Proposal 206, 0.4.0)

Identity in front of a *separate* hostname (`mcp-private.nvoos.pro`); the
public edge never depends on it. People authenticate with SSO and the gateway
receives a per-person identity — nothing for them to install.

```env
GATEWAY_ACCESS_TEAM_DOMAIN=https://<team>.cloudflareaccess.com
GATEWAY_ACCESS_AUD=<application AUD tag>
GATEWAY_ACCESS_DEFAULT_SITES=<slug>
GATEWAY_ACCESS_REQUIRED_HOSTS=mcp-private.nvoos.pro   # optional, recommended
```

- Verify the **`Cf-Access-Jwt-Assertion` header**, never the `CF_Authorization`
  cookie, and never `Cf-Access-Authenticated-User-Email` (unsigned and
  forgeable by anyone reaching the origin).
- Checks: RS256 only; `kid` → `/cdn-cgi/access/certs`; exact `iss` (team
  domain); exact `aud` (the AUD tag is opaque hex, not a URL); `exp`/`nbf` with
  60 s skew; `type: app` (an `org` global-session token is rejected).
- Identity: a person maps to `access:<sub>` with the email as label; a service
  token maps to `access:svc:<client-id>`. Policy can match either form, or
  `claims.email`.
- Fail closed: a bad token is never downgraded to a static key; no
  `GATEWAY_ACCESS_DEFAULT_SITES` → 403 `no_sites_bound`; hosts in
  `GATEWAY_ACCESS_REQUIRED_HOSTS` reject a key-only request (origin bypass).
- **The origin must be Cloudflare-only** (Tunnel or a Cloudflare IP
  allowlist). JWT verification cannot stop direct-to-origin traffic.
- Scripts use **service tokens** (`CF-Access-Client-Id` / `-Secret`); they
  still produce a JWT, so attribution works. Interactive MCP clients (Claude
  Desktop, Cursor, ChatGPT) cannot complete an Access login — keep them on the
  public host with a scoped key.
- AUD tag: Zero Trust → Access controls → Applications → Edit → Application
  Audience tag. Stable unless the application is recreated.
- Key rotation: Cloudflare rotates the signing key every 6 weeks and keeps the
  old one for 7 days; the gateway's 5-minute JWKS TTL plus refetch-on-unknown
  `kid` covers it — never pin a key.

## OAuth 2.1 / ChatGPT connector (Proposal 099, Phases 0–3 shipped 2026-11-01)

Live state: the gateway is **OAuth-configured** — Auth0 tenant
`https://nvoos.us.auth0.com` wired via `GATEWAY_OAUTH_ISSUER` /
`GATEWAY_OAUTH_JWKS_URI` / `GATEWAY_OAUTH_RESOURCE=https://mcp.nvoos.pro`
(+ legacy `GATEWAY_OAUTH_DEFAULT_SITES=demo`, PR #7373 — a shared sandbox
fallback only; directory deployments should bind accounts instead via
`GATEWAY_OAUTH_USER_SITES` / `GATEWAY_OAUTH_USER_SITE_CLAIM` and advertise
reviewable reach via `GATEWAY_OAUTH_PUBLIC_SITES`, gateway 0.5.0).
`GET /.well-known/oauth-protected-resource` (root + `/mcp` variant) serves the
RFC 9728 document; unauth 401s carry
`WWW-Authenticate: Bearer, resource_metadata="…", scope="site:read site:demo …"`.
Static keys keep working (dual mode). **ChatGPT connector LIVE 2026-11-01** —
Phase 4 walkthrough completed (see the connector notes below).

- **Auth0 checklist** (Phase 1, done live): create API with
  **Identifier = `https://mcp.nvoos.pro`** (canonical token `aud`), add
  permissions `site:read` / `site:<slug>` per site (colon names allowed).
  **ChatGPT needs a second API with Identifier = the full server URL
  `https://mcp.nvoos.pro/mcp`** — the connector binds `resource` to the
  path-insertion metadata URL (RFC 9728 §3.3) and Auth0 matches it exactly
  (missing → error page `access_denied : Service not found: …`).
  **DCR toggle: Dashboard → Settings → Advanced → “Dynamic Application
  Registration”** — the docs’ “Settings → Applications” path is stale (cost a
  search round live). Smoke: `POST https://<tenant>/oidc/register` → 400
  “dynamic client registration is disabled” when off, **201 + client_id**
  when on (Auth0 issues a client_secret even for `none` auth — harmless).
  API alternative `flags.enable_dynamic_client_registration` unverified —
  a tenant-flags PATCH 400'd live for another flag; use the dashboard.
- **Both API identifiers must exist at all times** (verified failure
  2026-12-04, issue #8692): the root RFC 9728 doc
  (`/.well-known/oauth-protected-resource`) advertises
  `resource: https://mcp.nvoos.pro`, so a client that reads it requests
  that audience and dies at authorize with
  `access_denied : Service not found: https://mcp.nvoos.pro` if the root
  API is missing — while the `/mcp` variant keeps working and masks the
  gap (a directory's daily tool scan was the only visible victim).
  **Third-party (DCR) clients need explicit grants even under `Allow all
  apps allowed`** (Auth0 “API Access Policies for Applications”):
  configure **Settings → Default Permissions for Third Party
  Applications → User-Delegated Access = Authorized** with the `site:*`
  scopes on **every** API; per-app grants do not scale because
  directories DCR a fresh client each scan. Symptom when missing:
  `invalid_request : Client "tpc_…" is not authorized to access
  resource server "…"`.
- **DCR’d clients get NO connections** → authorize fails with
  `invalid_request : no connections enabled for the client`. Fix (verified
  live 2026-11-01): promote the DB connection to a domain connection via
  the Management API — `PATCH /api/v2/connections/<con_…>` with
  `{"is_domain_connection":true}` — which enables it for every app
  including DCR ones (the dashboard “Enable Application Connections”
  tenant toggle did NOT take in this tenant). Management API access:
  reuse the auto-created **“Auth0 Management API (Test Application)”**
  (pre-authorized; secret in its Settings) or create an M2M app — gotcha:
  the client-grant must target the **Management API** (`audience
  https://<tenant>/api/v2/`), not the gateway API.
- **Auth0 serves RFC 8414** at `/.well-known/oauth-authorization-server`
  (separate from the OIDC `openid-configuration` document) with
  `registration_endpoint` + `code_challenge_methods_supported: ["S256","plain"]`
  — S256 presence is the OpenAI requirement; “plain” is Auth0-default and
  harmless (PKCE never reaches the gateway — it only validates bearer
  tokens).
- **Implicit-grant hardening (done 2026-11-01)**: `disable_implicit_grant`
  is NOT a writable tenant flag — `PATCH /api/v2/tenants/settings` with
  `flags.disable_implicit_grant` → 400 “Additional properties not allowed”
  (verified atomic: no other flag changed). The real lever is per
  application: **Application → Settings → Advanced → Grant Types**. Exposure
  is nil in practice anyway: DCR’d clients register `authorization_code`
  only, and the gateway never uses the implicit flow.
- **PKCE harness**: `node --test --test-concurrency=1 src/oauth/pkce-e2e.test.js`
  (PR #7362) — fake AS + full ChatGPT-connector flow, 7 tests; the OAuth group
  (`pkce-e2e` + `jwt` + `oauth` + `resource-server`) is 27/27. Gotcha: the
  fake AS uses `express.urlencoded` — never re-read the stream in handlers
  (`end` never fires → hang); form fields arrive parsed in `req.body`.
- **Security probes** (all rejected live 2026-11-01): `alg:none` → 401,
  attacker-signed RS256 with an unknown `kid` → 401 `unknown_kid` (the
  gateway trusts only the AS JWKS), HS256 alg-confusion → 401
  `invalid_token`, short/unknown static keys → 401, `/admin/*` +
  `/health/full` unauth → 401, `http` → 301 https, TLS valid (WE1),
  helmet headers + HSTS present, Auth0 JWKS has no private material.
- **Phase 4 walkthrough — DONE live 2026-11-01** (owner-verified connect):
  ChatGPT → MCP servers → add `https://mcp.nvoos.pro/mcp` → DCR (fresh
  client per attempt) → authorize → Auth0 consent → tools appear namespaced.
  Connector quirks (all verified live): it requests ALL AS-metadata scopes
  (Auth0's OIDC set, never `site:*`) and requires an exact match in the
  token response (else `OAUTH_SCOPES_MISMATCH`) → post-login Action
  `api.accessToken.addScope(...)` for the OIDC set, wrapped in try/catch (an
  unguarded throw breaks EVERY tenant login with the generic “service
  outage” page); scope-less tokens fall back to
  `GATEWAY_OAUTH_DEFAULT_SITES` (PR #7373).
- **Free diagnostics (no dashboard needed)**: the authorize endpoint is a
  probe — its error pages expand to “TECHNICAL DETAILS” naming the cause
  (`Service not found: …`, `no connections enabled…`, `Unknown client…`);
  a session-less browser reproduces server-side failures (client/browser
  issues show the “couldn't find your session” template instead).
  DCR without `redirect_uris` → 400 payload error when DCR is on (proves
  the toggle without creating a client).

## ChatGPT plugin directory submission (Proposal 101, live 2026-11-03)

The public-directory plugin for the demo MCP (`addons/chatgpt-gateway-plugin`,
0.1.0) — the “NV oOS Gateway” entry locked to `https://mcp.nvoos.pro/mcp`.
Distinct from the Proposal 099 connector above (that stays for power users;
this is the directory discoverability layer). Plan doc:
`docs/project/proposals/101-nvoos-gateway-chatgpt-plugin-implementation-plan.md`.

- **Shipped**: gateway 0.3.0 deployed (2026-11-03 — `/health` version
  0.3.0); challenge route live (`GET /.well-known/openai-apps-challenge`
  → 404 JSON `challenge_not_configured` until `GATEWAY_OPENAI_CHALLENGE_TOKEN`
  is set at E.4 — set it only while completing a submission, then unset);
  plugin scaffold (dual manifests, 3 `demo_*` skills, canonical-URL
  `bin/validate.mjs`); mirror `nvdigitalsolutions/nvoos-chatgpt-gateway-plugin`
  seeded + sync workflow; **GitHub Pages live** at
  `https://nvdigitalsolutions.github.io/nvoos-chatgpt-gateway-plugin/`
  (landing + privacy + terms from `docs/`; Pages API shows `status: built`).
- **Key-type confusion is the recurring mistake**: the demo site's **operator
  token** (`op_xxxx.SECRET`, what the gateway holds server-side in
  `NVOOS_SITE_DEMO_TOKEN`) is NOT a gateway key — the gateway rejects it with
  `unauthorized` / “Unknown API key”. Gateway client keys are 32-byte
  `base64url`. To smoke upstream without the gateway: POST the op_ token
  straight to `https://nvoos.pro/wp-json/mcp-ai/v1/mcp`.
- **Tier-1 smoke (C.4, done 2026-11-03, recorded in the addon README's
  “Verification” section — never the key itself)**: gateway key → `tools/list`
  (two `demo_*` tools, `_meta.gateway.sites:["demo"]`, no errors) →
  `tools/call demo_get_environment_status` (live WP/PHP/plugin report).
  Upstream annotations verified: `readOnlyHint: true` both; `openWorldHint`
  true only for `deep_research` (matches plan E.5 expectations).
- **Registry listing** — ✅ **0.3.2** republished 2026-12-04; **0.3.3**
  published 2026-12-10 (demo key in the description, WordPress-only copy —
  immutable) and **0.3.4 staged 2026-12-10** with the final `NV oOS WordPress
  and Laravel MCP gateway` description (95 chars). The repo now carries
  **0.6.0** (Proposal 215: `GATEWAY_ROUTE_LADDER` failover with `_meta.gateway.route`,
  `GATEWAY_BREAKER_THRESHOLD`/`GATEWAY_BREAKER_COOLDOWN_MS` breaker, `GET /admin/route`,
  `GATEWAY_ADMIN_TOKEN_PREVIOUS` rotation overlap, `operator_token_stale` classification,
  `GATEWAY_RETRY_SAFE_TOOLS`; plus 0.5.x per-user OAuth site binding,
  `GATEWAY_OAUTH_PUBLIC_SITES`, `tools/list` titles and the 0.5.1 OAuth-first landing
  page); no 0.4.0/0.5.x/0.6.0 publish run was verified in-window, so publish **0.6.0**
  and mark the superseded 0.3.3/0.3.4/0.5.x versions `deprecated`. Re-run
  `mcp-publisher login github` (the JWT expires) + `publish` from `addons/mcp-gateway/`
  on every version bump.
- **Walkthrough recording (D.2)**: gateway-side demo recorded
  `C:\Users\%USERNAME%\Videos\nvoos-gateway-walkthrough.mp4` (H.264, ~47 s: demo
  page live calls → `/health` → OAuth well-known → Pages listing). Recording
  tricks: the CDP screencast emits frames on change only (idle-compressed,
  AV1) — transcode with ffmpeg to H.264 before upload; browser demos of live
  gateway calls need a local Node proxy (the gateway sends no CORS headers).
  The portal's ChatGPT-UI segment (add MCP server → Auth0 consent → tools
  appear) must be owner-recorded in ChatGPT — never share the ChatGPT
  account password in chat; if one leaks, rotate it.
- **Open Phase E blockers**: OpenAI portal org verification; ZIP upload +
  metadata findings loop; MCP connect (OAuth → DCR) with the portal redirect
  URI allowlisted in Auth0; domain verification via the challenge token;
  Scan Tools reconciliation (exact `demo_*` list is authoritative for the
  review block; watch `demo_nvoos_get_profile` — don't reference it, and
  policy-deny it if the scan flags `_meta["openai/profile"]`); dedicated
  Auth0 reviewer test user (no MFA, no site account).

## Claude Code plugin distribution (2026-11-04)

Two marketplace-installable distributions, both pointing at the same gateway:

- **Gateway addon plugin** — `addons/mcp-gateway/.claude-plugin/`
  (`nvoos-mcp-gateway`; manifest `version` tracks the gateway release,
  currently 0.6.0). Marketplace `nvoos-marketplace` ships in the same
  folder, so the mirror installs by name:
  `/plugin marketplace add nvdigitalsolutions/nvoos-mcp-gateway` →
  `/plugin install nvoos-mcp-gateway@nvoos-marketplace`.
- **Slim directory plugin** — `addons/claude-gateway-plugin/` (`nvoos-gateway`,
  0.1.4; plugin-only files + icon + `docs/` privacy/terms Pages scaffold).
  Marketplace `nvoos-claude-marketplace`; mirror
  `nvdigitalsolutions/nvoos-claude-gateway-plugin` (sync via
  `sync-claude-gateway-plugin.yml` — subtree split + force-push, secret
  `CLAUDE_GATEWAY_PLUGIN_REPO_TOKEN`). This is the artifact for the
  **Anthropic plugin directory** submission (needs a paid claude.ai plan +
  the developer portal at claude.ai/directory/manage + GitHub Pages enabled
  on the mirror for the privacy/terms URLs).

Release discipline: bump `.claude-plugin/plugin.json` `version` with every
release or installed plugins never see updates. No `claude` CLI on this
machine — `node bin/validate-claude-plugin.mjs <dir> --strict` (monorepo
root; deliberately not shipped in the plugin distribution, which keeps the
directory scan clean) checks the manifest, marketplace catalog, component
front matter, and README/LICENSE requirements; the sync workflow runs it in
a `validate` job.

Manifest hygiene (0.1.3+, after the 2026-12-14 directory findings): the
Anthropic automated review gates **key-based sign-in** and **third-party
egress** behind human review — both are intrinsic to a remote gateway, so
the response is an appeal, never a behaviour change. Keep the demo
credential literal **out of `plugin.json` and `marketplace.json`** (an
opaque token in metadata reads as a bundled secret); it may live in the
README, the `connect` command and the `gateway` skill, and the live value
always renders at `https://mcp.nvoos.pro/`. Do **not** add `network` (or
any other field outside the directory's whitelist): for unverified
organizations the directory refuses every top-level field Claude Code
does not read, and its allowed extras are only `categories`, `tags`,
`contributors`, `_comment` and `$comment`. 0.1.2 shipped `network.hosts`
and was refused for it. The listing icon must sit at
**`.claude-plugin/icon.png`** (`.jpg` for JPEG) with `icon` pointing
there — `assets/icon.png` also raised a finding.

Directory text scan (0.1.4+, after the 2026-12-15 AUTO_REFUSED): the
automated directory policy matches words and refuses **install wording**
(including "install steps in plain words"), **shell commands** (`claude mcp
add`, `/plugin marketplace add`, `/plugin install`), **package-manager or
downloader names** (`npm`, `npx`, `curl`, ...), **variables such as
`$TOKEN`** (except the sanctioned `${user_config.KEY}` binding in MCP
server headers), and **settings/credentials file names** (`settings.json`,
`.mcp.json`, `config.toml`, `.env`). It scans every shipped file, including
README, skills, commands, docs and `plugin.json`. Keep raw web addresses
out of shipped prose except the top-level README — only manifest link
fields and the MCP endpoint URL belong in `plugin.json`; once live, an
update that touches URLs elsewhere can be held. `node
bin/validate-claude-plugin.mjs <dir> --strict` now scans the shipped text
for these patterns and fails CI; the sync workflow's `validate` job runs
it before mirroring.

OAuth alternative: the gateway's RFC 9728 metadata + Auth0 DCR are what
Claude Code's `/mcp` OAuth flow discovers — documented in the slim
plugin's `connect` command. Verified live for the ChatGPT connector, not
yet recorded end-to-end from Claude Code.

## Claude Connector directory (Anthropic)

**Status 2026-12-30 — listed as a Community connector.** The public page
`https://claude.ai/directory/nvoos-mcp-gateway` (signed-out view works; search
`claude.ai/directory?q=nvoos`) shows **NV oOS MCP Gateway**, "Made by NV Digital
Solutions", Connector URL `https://mcp.nvoos.pro/mcp`, Added December 2026 —
description "OAuth MCP gateway for your NV oOS site — namespaced tools over
streamable HTTP: environment status and cited deep research." A Community
listing carries Anthropic's "not verified" disclaimer.

The connector submission (not the Claude Code plugin, which was approved
as 0.1.4) was auto-refused on 2026-12-15 for three reasons: a demo-style
listing name (`NV oOS Demo MCP Gateway` / slug `nvoos-mcp-demo-gateway`),
every OAuth user landing on the shared `demo` sample site, and
`scopes_supported` declaring sites the reviewer could not exercise
(`site:ideabits`, `site:sascha`). Re-submit after 2026-12-15 10:53 UTC.

Gateway 0.5.0 (`addons/mcp-gateway`) supplies the fixes:

- `GATEWAY_OAUTH_USER_SITES` (identity=slug list or JSON) and
  `GATEWAY_OAUTH_USER_SITE_CLAIM` (claim carrying slugs) bind the signed-in
  account to its own sites. An account binding intersects explicit
  `site:<slug>` scopes; without one, scopes win over the
  `GATEWAY_OAUTH_DEFAULT_SITES` fallback. Unverified emails are skipped
  for map lookups.
- `GATEWAY_OAUTH_PUBLIC_SITES` is the advertised-reach allowlist: only
  those slugs appear in `scopes_supported` / 401 challenges. Unset =
  every configured site (legacy).
- `tools/list` emits a `title` on every tool (upstream title →
  `annotations.title` → humanised tool name) beside the normalized
  `readOnlyHint` / `destructiveHint` / `openWorldHint` booleans.
- Gateway 0.5.1 rewrites the `GET /` landing page (`resource_documentation`)
  to lead with OAuth sign-in and per-account site reach; the public sandbox
  key sits in a separate "Sandbox — read-only key" section.

Listing fields: Name **NV oOS Gateway**, slug `nvoos-mcp-gateway`, same URL
`https://mcp.nvoos.pro/mcp`, auth **Always required → OAuth sign-in →
Dynamic Client Registration (RFC 7591)**, author **NV Digital Solutions**,
docs `https://mcp.nvoos.pro/`, support `support@nvdigitalsolutions.com`,
privacy/terms on the `nvoos-claude-gateway-plugin` GitHub Pages site.
The live card renders the title as **NV oOS MCP Gateway** (verified 2026-12-30).
Before resubmitting: set the Velocity env for per-user binding and public
sites, remove `GATEWAY_OAUTH_DEFAULT_SITES=demo` if it would catch the
reviewer, verify the live metadata, then connect as a custom connector and
call every tool. Full pack:
`docs/operations/deployment/mcp-gateway-directory-submission.md`.

## Public directory listings & screenshots (verified 2026-12-30)

| Directory | Public page | Capture notes |
|---|---|---|
| Claude Directory | `https://claude.ai/directory/nvoos-mcp-gateway` (search `claude.ai/directory?q=nvoos`) | Community connector; page is public signed-out — safe to screenshot |
| ChatGPT Plugins | `chatgpt.com/plugins` → search "nv oos" | **Sign-in required** (signed-out `/apps` and `/plugins` redirect to login). "NV oOS Gateway · NV Digital Solutions" is the top hit. Screenshot the `main` element, not the viewport — the viewport includes the personal chat sidebar |
| Official MCP Registry UI | `https://registry.modelcontextprotocol.io/?q=nvoos` | Public; shows NV oOS Gateway + NV oOS MCP Bridge (UI shows the registry's published latest, not `package.json`) |

README images for these are committed inside the mirrored folders (the sync
copies them): `addons/mcp-gateway/assets/listing-claude-directory.png`,
`addons/mcp-gateway/assets/listing-mcp-registry.png`,
`addons/claude-gateway-plugin/docs/listing-claude-directory.png`,
`addons/chatgpt-gateway-plugin/assets/listing-chatgpt-plugins.png`. They are
static PNGs — re-capture when a listing changes. `*.png` is hidden by the
clone's `.git/info/exclude`, so `git add -f` them.

## Registry publishing (mcp-publisher)

- Binary: `%USERPROFILE%/.mcp-publisher/mcp-publisher.exe` (device-flow
  session stored on the machine; **the JWT expires — re-run
  `mcp-publisher login github` before publish**; the flow prints a GitHub
  device code and polls).
- `validate` hits the live registry schema (no auth). **`description` must
  be ≤ 100 chars** (422 otherwise; the bridge entry used 95).
- `publish` from the `addons/mcp-gateway/` dir (resolves `server.json` from
  the CWD). Entry: `io.github.nvdigitalsolutions/nvoos-mcp-gateway`
  (remote-only; no packages/ownership marker needed for remotes).
- Verify: `GET https://registry.modelcontextprotocol.io/v0.1/servers?search=<name>`
  → `count:1`, `_meta.io.modelcontextprotocol.registry/official.status: active`.
  Detail URL: `/v0.1/servers/<encodeURIComponent(name)>/versions/<version>`.
- Propagation: mcp.directory, PulseMCP, and Glama **auto-import from the
  official registry** — no manual submission; check +24h/+7d. Only
  **mcpservers.org** needs a manual form (https://mcpservers.org/submit).
- Demo-key rule: the key is public-by-design and now lives **in
  `server.json` (description + header help), the READMEs, and each
  directory listing** — keep every copy in sync on rotation. Never put
  client-site keys anywhere public.
- Published versions are immutable: changing `server.json`'s
  `description` requires a version bump + republish (`isLatest` moves on
  the new version).

## Assets & tests

- `addons/mcp-gateway/assets/` is served at `/assets` (static middleware).
  Logo for listings: `https://mcp.nvoos.pro/assets/nvoos-logo.png`
  (512×512, converted from the brand favicon via PowerShell System.Drawing;
  ship the source JPG alongside).
- The local `.git/info/exclude` ignores `*.png`/`*.jpg` (per-worktree guard)
  — `git check-ignore -v <path>` before adding, then `git add -f` for
  deliberate assets.
- Tests: `npm test` hangs on Windows after the quota suites (pre-existing;
  run targeted files instead — `node --test src/routes/health.test.js
  src/utils/config.test.js src/middleware/auth.test.js`). `node --test <dir>`
  does not recurse — pass explicit files or the package script.
- **Doc-contract ratchet** (Proposal 166, `bin/check-file-docs.php --strict`):
  every new TS/JS file under `addons/` must carry an `@fileoverview` (or
  `@file`) tag in its top docblock — otherwise `ts:addons.missing_overview`
  climbs past its budget and both the *Documentation contract* and *Licence
  boundary intact* jobs fail on the same cause. A file needs the tag plus
  two meaningful lines (≥20 chars, not the filename, not the blocked
  "this file contains" phrasing). New-file gate: `--new-files-only
  --base=origin/alpha-working`; explain one file: `--explain=<path>`. Only
  run the whole `--strict` ratchet after committing — it compares against
  the repo tree.
- **CI lint gates that bite on a new module**: `node --check` over every
  non-test JS (syntax gate), and the PR keeps the gateway tests at 250
  (`node --test "src/**/*.test.js"`).

## Private plane — Tailscale / Aperture (Proposal 206, piloted 2026-12-14)

The public edge never depends on this. Aperture is an optional aggregator in
front of the gateway for operator/internal agents.

| Item | Value |
|---|---|
| Connector | `protocol: mcp`, `url: https://mcp.nvoos.pro/mcp`, `auth: bearer_token` |
| Required option | `disable_standalone_sse: true` before gateway `0.3.5`; optional after (SSE GET now returns `405`) |
| Labels | `["nvoos","private"]` (grants target `label:` names) |
| Grant path | `<connectorID>/tools/<tool>` — e.g. `nvoos/tools/demo_get_environment_status` |
| Secret storage | Aperture keeps a `keyid:` reference, not the raw key |
| Retention | Zero retention; purge `captures` + `tools`; review hooks |

Why the flag was required: before `0.3.5` the gateway downgraded `initialize`
`2025-11-25` → `2024-11-05` and answered `GET /mcp` with JSON discovery, so
Aperture's legacy connect waited on a stream that never arrives and reported
`TOOLS: None`. `0.3.5` accepts `2025-11-25` and returns `405` for an SSE GET;
the flag is now optional.

Pilot rules:

- Grant **one read-only tool**, never `demo_*` (`deep_research` is
  `readOnlyHint: false`).
- Policy rules: label the key (`GATEWAY_KEY_LABELS`) and put the label in
  `rule.key`. From 0.3.7 `gatewayKeyId` is the label/fingerprint, not the raw
  key; a raw-key rule still matches live but cannot be replayed by
  `/admin/policy-sim`. Pair policy with the upstream Fleet Operator allowlist
  and the Aperture grant.
- A config save can restart the Aperture node: a `502` naming the tailnet host
  for ~30 s is a restart, not a connector failure.
- Verify with the chat tool picker (`nvoos 1/1`) and `Admin → Logs`
  attribution.
- People/clients on unmanaged devices: a separate hostname behind Cloudflare
  Access, with `Cf-Access-Jwt-Assertion` validated and mapped to
  `gatewayClaims`. Never gate the public `mcp.nvoos.pro`.

## Cross-references

- `mcp-ai-wpoos-schedule-anything-ops` — the Velocity deploy/mirror-sync
  mechanics shared with the other Velocity apps.
- `mcp-ai-wpoos-git-ops` — sibling-PR conflict resolution, shared-worktree
  rules, `.git/info/exclude` force-add.
- Docs: `docs/operations/deployment/mcp-gateway-velocity-setup.md`,
  `docs/operations/deployment/mcp-gateway-directory-submission.md`,
  `docs/project/proposals/061-mcp-registry-publishing-implementation-plan.md`.
