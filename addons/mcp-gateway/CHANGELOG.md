# Changelog — NV oOS MCP Gateway

## [0.6.0] — 2026-12-20

- **Route ladder failover (Proposal 215).** `GATEWAY_ROUTE_LADDER` gives a
  tool an ordered candidate list (`pattern:slug>slug[?401]`); a `tools/call`
  advances to the next healthy site on an eligible failure. Only `408`,
  `429`, `502`, `503`, `504`, transport failures, and a `401` when opted in
  (`?401`) fail over; `400`/`403` and policy effects (`-32001`/`-32002`) are
  terminal. A failure after a JSON-RPC result was returned never replays
  (RFC 9110 §9.2.2) unless the tool is on `GATEWAY_RETRY_SAFE_TOOLS`.
  `GATEWAY_ROUTE_LADDER_MAX_ATTEMPTS` bounds candidates; one total deadline
  bounds the chain. Default off — behaviour is unchanged without the env.
- **Circuit breaker.** A site is skipped after `GATEWAY_BREAKER_THRESHOLD`
  consecutive eligible failures and re-probed after
  `GATEWAY_BREAKER_COOLDOWN_MS`. `/health` reports `breakers` per public
  site, `/health/full` the full view; `GET /admin/route` shows the resolved
  ladder and breaker state to the operator.
- **Result metadata.** `tools/call` responses carry
  `_meta.gateway.route = { requested, used, failover, attempts }`.
- **Structured 401.** A `wp_mcp_ai_mcp_auth_required` 401 becomes
  `error.data.code = "operator_token_stale"` and emits an `auth_expired`
  audit event.
- **Admin-token rotation overlap.** `GATEWAY_ADMIN_TOKEN_PREVIOUS` accepts
  the previous operator token during a rotation window (warns once).
- **Secret redaction.** Operator surfaces and logs redact credential-shaped
  keys by default (`src/utils/redact.js`).

## [0.5.1] — 2026-12-15

- Rewrote the `GET /` landing page for the OAuth/own-site story: OAuth 2.1
  sign-in and per-account bound sites lead, followed by API-key auth and
  client configs. `PUBLIC_DEMO_KEY` now renders only in a separate
  "Sandbox — read-only key" section and is never substituted into the
  primary OAuth / API-key examples.

## [0.5.0] — 2026-12-15

- Per-user OAuth site binding: `GATEWAY_OAUTH_USER_SITES` maps account
  identities (email or token subject) to site slugs, and
  `GATEWAY_OAUTH_USER_SITE_CLAIM` reads a site list from a token claim.
  Resolution: an account binding is authoritative and intersects explicit
  `site:<slug>` scopes (no cross-site escalation when a connector requests
  every advertised scope); without a binding, explicit scopes win over
  `GATEWAY_OAUTH_DEFAULT_SITES`. OIDC-only connectors (ChatGPT / Claude)
  reach the signed-in user's own sites instead of a shared sandbox.
  Unverified email claims are skipped for map lookups.
- `GATEWAY_OAUTH_PUBLIC_SITES` allowlist narrows the advertised
  `scopes_supported` / WWW-Authenticate reach to the reviewable sites;
  unset keeps the legacy behaviour of advertising every configured site.
  Unknown slugs in the new settings fail boot.
- `tools/list` now emits a human-readable `title` on every tool (upstream
  `title` → `annotations.title` → derived from the tool name, e.g.
  `get_environment_status` → "Get Environment Status"), satisfying
  directory connectors that require titles alongside the safety hints.
- Clarifies the 403 `insufficient_scope` message for unbound accounts.
- Tests: config parsing for the new settings, advertised-reach metadata,
  account-binding precedence, unverified-email handling, and tool titles.

## [0.4.0] — 2026-12-14

- Cloudflare Access as a third identity source for the private plane.
  A signed `Cf-Access-Jwt-Assertion` header authenticates a person or a
  service token without a shared key, giving per-person attribution in
  logs, audit events, quotas and policy.
- Verification follows Cloudflare's application-token contract: RS256 only,
  `kid`-selected JWKS from `/cdn-cgi/access/certs` (shared cache, refetch on
  an unknown kid), exact `iss` = team domain, exact `aud` = application AUD
  tag, `exp`/`nbf` with 60 s skew, and `type: app`. People map to
  `access:<sub>` with the email as label; service tokens map to
  `access:svc:<client-id>`.
- Fail-closed behaviour: a present-but-invalid Access token is rejected
  rather than downgraded to a static key; an Access identity with no
  configured sites gets 403 `no_sites_bound`; and hosts listed in
  `GATEWAY_ACCESS_REQUIRED_HOSTS` reject a static key with no token, closing
  the origin-bypass path.
- The legacy `Cf-Access-Authenticated-User-Email` header is never read — it
  is unsigned and forgeable.
- Config: `GATEWAY_ACCESS_TEAM_DOMAIN`, `GATEWAY_ACCESS_AUD`,
  `GATEWAY_ACCESS_JWKS_URI`, `GATEWAY_ACCESS_REQUIRED_HOSTS`,
  `GATEWAY_ACCESS_DEFAULT_SITES`. Inert unless the team domain and AUD are
  both set; a partial configuration fails the boot.
- Tests: claim mismatches (iss/aud/type/exp/nbf), alg pinning, service
  tokens with empty and absent `sub`, JWKS cache and rotation refetch, and
  middleware cases for downgrade and origin-bypass attacks.

## [0.3.7] — 2026-12-14

- Stop logging the raw public key. The request identity is now the key's
  `GATEWAY_KEY_LABELS` label when configured, otherwise a stable
  `k_<sha256-prefix>` fingerprint: request logs, audit-sink events, quota
  scopes, rate-limit buckets, the policy-simulation recorder and the admin
  policy view all carry that safe identity. A log reader can no longer
  replay a credential.
- `GATEWAY_KEY_LABELS` (optional; `key=label;…` or a JSON object) names
  keys for humans. Labels must be unique — they scope quotas and rate
  limits — and malformed or duplicate labels fail closed at boot. A label
  for an unconfigured key warns instead of failing.
- The raw key survives only on `req.gatewayKey`, which live policy matching
  and a static `GEO_MAP` still use. `rule.key` matches the raw key, the
  label, or the fingerprint, so existing raw-key rules keep matching (a
  deny rule must never silently stop enforcing). Raw-key rules log a boot
  warning because the recorder cannot replay them.
- Tests: fingerprint/label parsing, auth identity, config validation and
  warnings, policy matching across all three identifiers, GEO_MAP
  fallback.

## [0.3.6] — 2026-12-14

- Validate the `MCP-Protocol-Version` request header: an invalid or
  unsupported version is rejected with `400 Bad Request`, as Streamable HTTP
  requires. An absent header is accepted for stateless and older clients.
- Test: accepted and rejected header cases.

## [0.3.5] — 2026-12-14

- Negotiate MCP `2025-11-25` instead of downgrading it to `2024-11-05`.
  `2025-11-25` is backward compatible for the core `initialize`/`tools`
  surface; omitting it pushed strict aggregators (Aperture) onto the legacy
  standalone-SSE path. The same revision is added to the plugin's supported
  lists so every NV oOS surface agrees.
- Answer `GET /mcp` with `405 Method Not Allowed` when the request accepts
  `text/event-stream`, as Streamable HTTP requires. The endpoint no longer
  returns discovery JSON to a client waiting for an SSE stream. JSON-only and
  wildcard GETs still receive discovery.
- Tests: negotiation cases for `2025-11-25` and GET content negotiation.

## [0.3.4] — 2026-12-10

- Finalize the registry listing description as `NV oOS WordPress and
  Laravel MCP gateway. Demo key: …` (95 chars) and carry the same
  WordPress + Laravel wording into the README, public landing page, and
  plugin metadata. `0.3.3` was published to the registry before the
  WordPress + Laravel copy was finalized; registry versions are immutable,
  so the corrected description ships as `0.3.4` and `0.3.3` should be
  marked deprecated. No runtime behavior change.

## [0.3.3] — 2026-12-10

- Publish the public read-only demo key where directory listings and
  reviewers can see it: the registry `description` (94 chars, within the
  100-char limit), the `Authorization` header help in `server.json`, the
  README "Try it now" block, and the Claude plugin metadata. The key stays
  bound to the `demo` site and exposes only
  `demo_get_environment_status` + `demo_deep_research`; it is
  public-by-design, not a secret. `https://mcp.nvoos.pro/` is still the
  live source — on rotation update the Velocity `PUBLIC_DEMO_KEY`, the
  README, `server.json`, the plugin descriptions, and the directory
  submission pack together, then republish the registry entry. No runtime
  behavior change.

## [0.3.2] — 2026-11-04

- Publish the demo key on the public landing page (`GET /`): a new
  optional `PUBLIC_DEMO_KEY` env var renders the operator-published demo
  credential in a "Try it now" section and substitutes it into the
  copy-paste client configs (HTML-escaped). Unset, the page behaves
  exactly as before (`YOUR_KEY` placeholders, no key material). The key is
  a public-by-design, site-scoped credential — the variable exists so its
  value never has to live in the repo.

## [0.3.1] — 2026-11-03

- Normalize every advertised tool's annotations to the three explicit
  safety booleans the OpenAI plugin portal scan requires — `readOnlyHint`,
  `destructiveHint`, `openWorldHint` — defaulting pessimistically when an
  upstream omits them (read-only tools advertise `destructiveHint: false`;
  un-flagged tools `true`, matching the site plugin's own annotation
  discipline). Upstream-only keys like `idempotentHint` pass through.
- Override the annotations for `deep_research`: it can schedule background
  cron work and persist results to agent memory, so it must not advertise
  `readOnlyHint: true` (the portal scan rejects read-only claims on tools
  with user-visible side effects). Advertised as read-only: false,
  destructive: false, open-world: true.

## [0.3.0] — 2026-11-02

- Add the OpenAI plugin domain-verification route:
  `GET /.well-known/openai-apps-challenge` serves
  `GATEWAY_OPENAI_CHALLENGE_TOKEN` verbatim as `text/plain` (no JSON, no
  trailing newline, `Cache-Control: no-store`) and answers 404 while the
  token is unset — the surface is inert until a portal submission needs it
  (Proposal 101, Phase A).
- Align the `VERSION` constant with `package.json` at 0.3.0 — the 0.2.1
  separator-rename bump updated `package.json` but missed the constant, so
  `/health` reported 0.2.0 and the mirror health test would have failed.

## Unreleased

- Claude Code plugin distribution: add `.claude-plugin/marketplace.json`
  (`nvoos-marketplace`) so the mirror installs by name
  (`/plugin install nvoos-mcp-gateway@nvoos-marketplace`); bump the
  manifest version to 0.3.1; document the version-bump release discipline
  and the slimmer directory-ready plugin (`addons/claude-gateway-plugin`).

- Rename the tool-namespacing separator from `.` to `_`
  (`demo.get_environment_status` → `demo_get_environment_status`): the MCP
  tool-name grammar forbids dots, and OpenAI connectors (ChatGPT/Codex)
  normalize illegal names client-side, silently breaking the call
  round-trip. `tools/call` still accepts legacy dot-prefixed names from
  pre-0.2.1 listings (longest configured slug wins on underscore splits).
  Version bump to 0.2.1.

- Fix the `VERSION` constant in `src/index.js` — the 0.2.0 bump updated
  `package.json` but missed the constant, so `/health` reported 0.1.1 and
  the deploy-verification runbook could not tell builds apart. The constant
  now carries a comment requiring it to track `package.json`; the
  `.claude-plugin/plugin.json` manifest got the same bump; and the health
  test now asserts `/health` reports the `package.json` version instead of
  pinning a hardcoded string.
- Add `PUBLIC_SITE_SLUGS` — a privacy filter for the public `/health`
  endpoint: comma-separated slugs visible without auth (`*` or unset = all
  configured sites, the legacy behaviour). Private client sites stay
  invisible to unauthenticated callers and their degradation no longer
  flips the public status; `/health/full` always reports every site.
  Unknown slugs are logged as boot warnings, never fatal — a typo hides
  sites (the safe direction) and must not take the fleet surface down.

Follow-ups (later phases): Auth0 tenant provisioning (RFC 8414 + DCR +
PKCE, scopes, consent); scripted PKCE end-to-end + ChatGPT "Add custom MCP
server" test; Hub-style create → test → publish lifecycle console (the
Complete Console Gateway page shipped the read-only catalog in 0.2.0).

Registry status: published 2026-11-01 as
`io.github.nvdigitalsolutions/nvoos-mcp-gateway` v0.2.0 (`active`,
`isLatest`) — a remote-only entry with the required `Authorization` header
declared `isSecret`.

## 0.2.0 — 2026-10-28

- **Policy & governance layer (Proposal 094)** — the gateway grows from an
  auth+proxy into a fleet governance point, all env/Git-configured,
  fail-closed, and stdlib-only (no new dependencies):
  - **Per-tool quotas** — `TOOL_QUOTAS=<pattern>:<rate>/<window>:<burst>`
    token buckets scoped `(public key × site × tool)`, RFC 9558
    `RateLimit-*` headers on every MCP response, 429 + JSON-RPC `-32099`
    on breach, and a `peek()` dry-run path that never consumes tokens.
  - **Policy rules engine** — declarative `allow | deny |
    require_approval` rules over tool globs, site, key, time window (IANA
    tz, day-of-week, midnight-crossing ranges), and geo country
    (`CF-IPCountry` + static `GEO_MAP`); first-match-wins; `tools/list`
    catalog filtering (denied tools never enter model context);
    403 + `-32001` / 428 + `-32002` with a redacted preview.
    `SHADOW_POLICY=1` evaluates + logs without enforcing.
  - **W3C trace propagation** — the gateway starts or inherits a
    `traceparent`, stamps it on every upstream request and log line, and
    passes it through so gateway logs join per-site `trace_id` /
    `correlation_id` audit trails on one ID.
  - **Fleet audit sink** — optional `AUDIT_SINK_URL` + `AUDIT_SINK_SECRET`
    HMAC-`sha256=` webhook (the platform OutboundWebhook pattern) emitting
    `deny` / `quota_exceeded` / `require_approval` / `call_ok`; tool
    arguments are never included; retry ×3 then drop, sink outage never
    blocks calls.
  - **Policy inspector** — operator-token `GET /admin/policy` +
    `POST /admin/policy-sim` replaying a candidate policy against the
    200-entry recorded-call ring buffer, plus `dryRun: true` on
    `tools/call` returning the decision envelope without executing.
- **OAuth 2.1 resource server (Phase 1)** — with `GATEWAY_OAUTH_ISSUER` set,
  the gateway becomes an RFC 9728 protected resource alongside static API
  keys (inert — 404 / unchanged 401s — when unconfigured): RFC 9728 metadata
  (`GET /.well-known/oauth-protected-resource` + the `/mcp` path-insertion
  variant), 401 `WWW-Authenticate` challenges with `resource_metadata` +
  scopes, 403 `insufficient_scope` for scope-less tokens,
  zero-dependency JWT validation (node:crypto RS256/384/512 + ES256/384,
  in-memory JWKS cache with TTL + rotation refetch, strict
  iss/aud/exp/nbf/scope, fail-closed), scope-based site binding
  (`site:<slug>`), and **no token passthrough** (OAuth tokens never travel
  upstream — confused-deputy discipline). Config:
  `GATEWAY_OAUTH_ISSUER` / `GATEWAY_OAUTH_JWKS_URI` /
  `GATEWAY_OAUTH_RESOURCE` (absolute https, boot fails closed).
- **Claude Code plugin + CLI example** — `.claude-plugin/plugin.json`
  (sensitive `userConfig` key feeding the MCP Authorization header via
  `${user_config.api_key}`), a `/connect` command, and the gateway skill
  (tool namespacing, scoping, background mode); the mirror sync doubles as
  the marketplace source.
- **Listing prep** — GPL-3.0-or-later `LICENSE` + `license` field (the
  mirror showed as unlicensed) and
  `docs/operations/deployment/mcp-gateway-directory-submission.md`
  (mcpservers.org / mcp.directory / pulsemcp fields + per-directory notes).
- **Icon** — `assets/mcp-gateway.svg` + `/assets` static serving
  (same-origin, 1-day cache) before the auth/404 layers; landing-page logo
  + favicon; Dockerfile copies the asset.

## 0.1.1 — 2026-10-06

- `initialize` negotiates the protocol version with the client
  (`2026-07-28` → `2024-11-05`; highest mutually supported, defaulting to
  `2024-11-05`) instead of hardcoding `2026-07-28` — strict clients (Zed,
  Claude Desktop) no longer abort with "Unsupported protocol version".
- Mirror sync no longer force-pushes: each sync snapshots the subtree as
  one commit on a linear mirror `main`, so hosting auto-deploys (Cloudways
  Velocity) fire on every sync instead of staying on stale clones.

## 0.1.0 — 2026-10-05

- Initial public gateway: bearer API-key auth, per-key rate limits,
  `<site-slug>.<tool>` tool namespacing, health endpoints.
