# 182 — Forged-site MCP surface: implementation plan

Status: **draft implementation plan (awaiting approval)** · Date: 2026-12-04 · Owner: forge track
Parent: [`182-forged-site-mcp-surface-proposal.md`](182-forged-site-mcp-surface-proposal.md)
Builds on: 095/107 (velocity `/mcp`), 135 (managed tier), 163 (ECA front-end),
165 (publication gate + `/manage`), 096 (forge generator), 183 (reservations), 185 (POD storefront).

This plan turns Proposal 182 into an ordered, testable build. It keeps the
proposal's decisions (static = no MCP, managed = opt-in port of the velocity
runtime, ECA = read/ops control plane) and adds the standards review, the exact
seams in the forge generator, the tool contracts, a **multi-mode authentication
model**, and the gates that must pass.

---

## 1. Decision summary

1. **Static forged sites ship no `/mcp`.** No server process exists; the public
   template stays lean. The parity gate keeps asserting the absence.
2. **Managed forged sites may opt in.** `deploy.mcp` is `false` (default) or a
   capability envelope: `true`/`'read'` = read-only, `'write'` = read + gated
   writes, or an object for full control. The scaffold emits the MCP source, the
   esbuild build integration, the runtime dependencies, the PRM route and the
   front-controller mount **only** for that project.
3. **One runtime, ported from velocity.** `auth.ts` and `ratelimit.ts` are
   byte-synced from `examples/nvoos-astro-velocity/mcp/` (the parity gate
   asserts it). `context.ts` extends velocity's with the resolved `principal`,
   and `bff.ts` is a site extension — same fail-closed pipeline order, checked
   by the parity gate — because it resolves four credential types and serves
   the RFC 9728 document.
4. **The site MCP is a read/ops plane.** ECA management (enrolment, attendance,
   waitlist, finance), reservations and commerce writes stay on the toolkit /
   WordPress side. The only writes are `rebuild_trigger` (velocity semantics)
   and draft-first editorial content (P2/P3), both fail-closed and audited.
5. **All credential modes are supported natively and can be combined per
   site** — anonymous public reads, site bearer tokens, manager session, and
   OAuth 2.1 JWT access tokens — behind **one credential resolver** with one
   subject model and one scope map. No mode is bolted on as a special case.
6. **OAuth is audience-bound and discovered via RFC 9728.** A site only
   advertises OAuth when it is configured as its own resource server
   (`aud = <origin>/mcp`). Gateway-fronted sites keep OAuth at the gateway and
   the site accepts only its own site token. A token minted for the gateway is
   **never** accepted by a site (no token passthrough).
7. **The ECA site is the pilot**: `deploy.runtime: 'managed'`, `gatePublish`
   already present, `deploy.mcp: 'read'` first.

---

## 2. What we are building (context this plan must fit)

| Surface | Reality today | Consequence for the site MCP |
|---|---|---|
| Velocity storefront | 35-tool `/mcp` runtime, dual-era wire, fail-closed write auth, Host/Origin/rate gates, audit line, esbuild bundle at `dist/mcp-entry.mjs`, mounted in `scripts/serve.mjs` | This is the reference runtime; port, don't reinvent |
| Forge generator | Its own operator MCP (`examples/nvoos-astro-forge/mcp/`, 35 tools) that analyzes/scaffolds sites | Different scope and credentials; never share tools with the site MCP except `rebuild_trigger` (declared collision) |
| Managed tier | `server.js` front controller (`renderFrontController`, middleware adapter), `/api/*`, `/media/*`, `/manage`, gate | `/mcp` and the PRM well-known route are two more stages before the Astro handler |
| ECA site | Managed, `gatePublish`, 105+ activities from `wp/v2/mcp_ai_eca` | P0 read surface; catalogue is public data |
| Reservations | `nvoos-booking/v1` (availability, holds, requests, cancel) shipped | Site MCP never creates/cancels bookings; optional read-only availability later, and only if the toolkit exposes a safe public read |
| Ecommerce | Storefront blocks + Printful sync shipped | No commerce writes on the site MCP; `shop_*` reads are out of scope for P0–P3 |
| CMS contract | `addons/nvoos-astro-bridge` registers every controller under **both** `funiq/v1` and `nvoos-commerce/v1` (`BaseController`) | Velocity's `content_*` tools work unchanged against a forged managed site's `/api` proxy |
| MCP Gateway | Live with Auth0 issuer, PRM (root + `/mcp`), audience checks, static keys + OAuth coexistence | The gateway is the OAuth surface for gateway-fronted sites; per-site direct OAuth is opt-in |

---

## 3. Standards review (researched 2026-12-04)

### 3.1 Wire protocol — MCP `2026-07-28` (latest)

- **Streamable HTTP**: one POST endpoint; reply is JSON or a request-scoped SSE
  stream. **No GET stream, no protocol-level sessions** in this revision. GET /
  DELETE → `405`. Ignore `Mcp-Session-Id` and `Last-Event-ID`.
- **Per-request metadata** in `params._meta`
  (`io.modelcontextprotocol/protocolVersion`, `clientCapabilities`; `clientInfo`
  optional) mirrored into headers on every modern POST:
  `MCP-Protocol-Version`, `Mcp-Method`, and `Mcp-Name` for
  `tools/call`/`resources/read`/`prompts/get`. Mismatch → `400` + `-32020`
  (`HeaderMismatch`); version mismatch → `400` + `-32022`.
- **`server/discover` is mandatory** for modern servers; responses carry
  `resultType: "complete"` and cache hints (`ttlMs`, `cacheScope`) on list and
  discover results.
- **Backward compatibility**: dual-era servers answer legacy `initialize`
  sessions. Our SDK v2 (`createMcpHandler(..., { legacy: 'stateless' })`)
  already serves both eras; the conformance suite proves it on the forged mount.
- **Tool rules**: deterministic `tools/list` order; annotations are
  **untrusted** unless the server is trusted; defaults are pessimistic
  (`readOnlyHint=false`, `destructiveHint=true`), so every tool declares hints;
  no-parameter tools should use `{type:'object', additionalProperties:false}`;
  protocol errors are JSON-RPC errors, execution errors are `isError:true`
  results. **`tools/list` may vary by the authorization presented on the
  request** — this is the hook for scope-based filtering.
- **Security**: servers MUST validate `Origin` (DNS-rebinding guard) and SHOULD
  authenticate every connection; SSE consumers benefit from
  `X-Accel-Buffering: no`.

### 3.2 Authorization — a resource server with several credential types

Normative sources: MCP Authorization spec; **RFC 9728** (protected resource
metadata), **RFC 6750** (bearer usage), **RFC 9068** (JWT access tokens),
**RFC 8707** (resource indicators), **RFC 8414** (AS metadata), **RFC 8725**
(JWT BCP), **RFC 7662** (introspection).

What the standards require or recommend:

- When OAuth is supported, an MCP server **MUST implement RFC 9728 protected
  resource metadata (PRM)** and clients MUST use it for AS discovery.
- PRM lives at a well-known URL **path-inserted** from the resource identifier:
  resource `https://site.example/mcp` → `https://site.example/.well-known/oauth-protected-resource/mcp`
  (RFC 9728 §3.1). `resource` in the document MUST be byte-identical to the
  resource identifier used to build the URL (§3.3).
- `WWW-Authenticate` challenges: `401` for missing/invalid credentials, `403`
  + `error="insufficient_scope"` for a scope shortfall; the `scope` attribute
  names the required scopes; `resource_metadata` points at the PRM (§5).
  **When no credential was presented, `error` SHOULD be omitted** (RFC 6750
  §3.1).
- **RFC 9728 §5.4 explicitly permits multiple `WWW-Authenticate` schemes** —
  the standards basis for combining OAuth with site bearer tokens on one
  endpoint.
- **JWT access tokens (RFC 9068)**: verify `typ` is `at+jwt`, `iss` exact,
  `aud` contains this resource, signature via the AS JWKS, `exp` with small
  clock skew; reject `alg: none` and never accept a symmetric algorithm when
  the AS is asymmetric (alg-confusion). Validate per RFC 8725.
- **Token passthrough is forbidden**: the server must only accept tokens issued
  for it and must not forward caller tokens downstream.
- **Scope minimisation**: initial read scope only; privileged operations use a
  targeted `scope` challenge; no omnibus scopes; log elevation.
- **Static bearer tokens are legitimate** under RFC 6750 (`b64token` from “any
  source”): they are resource credentials for this site. They must be
  high-entropy, stored only as a hash, rotated, and compared in constant time.
- **Manager sessions** are cookie credentials, not bearer tokens: they must be
  same-origin only, CSRF-resistant (`application/json` POST + Origin check),
  and never passed upstream.

### 3.3 Security best practices (MCP security guidance)

| Attack | Mitigation baked into this plan |
|---|---|
| DNS rebinding | `hostHeaderValidation` + `originValidation`; same-origin pass-through only when Origin host === validated Host |
| Token passthrough / confused deputy | The site MCP never forwards caller tokens; data access goes through `/api/*` with server-side wiring. Gateway-fronted sites terminate OAuth at the gateway, which holds its own site credential and applies per-client consent |
| SSRF | No tool accepts an arbitrary URL. JWKS fetches are limited to the configured `https` URI; content/ECA tools hit the contract base only |
| JWT alg confusion / cross-JWT confusion | `jose` verification with an explicit algorithm allowlist, `typ: at+jwt`, exact `iss`, audience match |
| Draft/private leakage | Content tools pass the manager cookie through and never return drafts without `canManage`; ECA tools read an allowlisted public projection |
| State-handle hijacking | No cross-call handles are minted; preview tokens are HMAC-signed, expiring, single-purpose |
| Scope escalation | Tool→scope map enforced server-side; annotations are not authorization; `tools/list` filters by principal scopes |
| Credential confusion | One resolver, strict precedence (`Authorization` > cookie), no scope merging, one failure mode (`invalid_token`) |
| TokenDescription poisoning | Tool text is static and reviewed in-repo; the gateway/registry is the trust boundary for third-party tools |

### 3.4 Operational standards

- Rate limit **before** any parsing; per-IP for anonymous, per-principal+IP for
  authenticated; `429` + `Retry-After` + `-32029`; `Cache-Control: no-store` on
  every `/mcp` response.
- Fail-closed auth; one structured audit line per write and per auth failure
  (never the token).
- Fail-soft mount: a missing/broken bundle logs and 404s, never takes the site
  down (velocity's proven behaviour).
- No credentials in the MCP process: data access goes through the site's own
  `/api/*` proxy, which owns the sealed credential.
- CSP unchanged: `/mcp` and the PRM route are JSON/JSON-RPC, no inline script.
- JWKS caching with a bounded TTL and fail-closed behaviour on fetch errors.

---

## 4. Architecture

```mermaid
flowchart TB
    subgraph Velocity["Velocity reference runtime (existing)"]
      V["mcp/ → dist/mcp-entry.mjs\ncreateMcpHandler + toNodeHandler"] --> VS["serve.mjs\nrate → Host → Origin → auth"]
    end
    subgraph Forge["Forge repo (this work)"]
      T["templates/site-mcp/\ncopied per managed opt-in site"] --> B["astro:build:done\n esbuild → dist/mcp-entry.mjs"]
      S["scaffold.ts\ndeploy.mcp validation + emission"] --> T
      S --> P["site package.json\ndeps only when enabled"]
      S --> FC["front controller\n/mcp + PRM routes"]
      S --> D[".deploy tree\nserver.js + dist + deps"]
    end
    subgraph Site["Forged managed site (runtime)"]
      FC --> M["/mcp\ncredential resolver\n(public · site token · manager · OAuth JWT)"]
      FC --> PRM["/.well-known/oauth-protected-resource/mcp\n(when OAuth is enabled)"]
      M --> API["/api/* (BFF proxy)\nowns the credential"]
      API --> WP["WordPress\nnvoos-commerce/v1 + funiq/v1"]
      M --> EC["ECA catalogue\nwp/v2/mcp_ai_eca (P0)"]
      M -. OAuth JWKS .-> AS["Authorization server\n(gateway/Auth0)"]
    end
    subgraph Gateway["Gateway-fronted pattern (recommended default)"]
      G["mcp.nvoos.pro\nOAuth RS + per-client consent"] -->|site token, never the caller token| M
    end
```

### 4.1 Request pipeline (ported from velocity, extended)

1. per-principal/IP rate limit → `429` / `-32029` (+ `Retry-After`)
2. `hostHeaderValidation` (allowlist) → mismatch rejected
3. same-origin pass-through OR `originValidation` → cross-origin rejected
4. **PRM route** (`/.well-known/oauth-protected-resource/mcp`) answered before
   auth — it is public metadata by definition
5. read the body once (the SDK's `toNodeHandler(req,res,body)` third argument)
6. **credential resolution** (§4.4): anonymous / site token / manager session /
   OAuth JWT
7. **scope check** for the requested tool (from the tool registry)
8. `401`/`403` with the correct `WWW-Authenticate` challenge, or continue
9. write calls emit one audit line
10. SDK handler runs inside `mcpRequestContext` (cookie, origin, principal, env
    snapshot)

### 4.2 Environment contract (emitted into the site's deploy notes)

| Variable | Required | Default / derivation |
|---|---|---|
| `NVOOS_MCP_TOKENS` | for site-token auth | `id:sha256hex[:scope1+scope2]` comma list; rotation by adding an id |
| `NVOOS_MCP_TOKEN` | legacy alias | single `id:hash`; merged into the list |
| `NVOOS_MCP_HOSTS` | yes at deploy | `deploy.publicOrigin` host + `localhost,127.0.0.1,[::1]` |
| `NVOOS_MCP_ORIGINS` | yes at deploy | `deploy.publicOrigin` (same-origin browser writes pass without an entry) |
| `NVOOS_SSR_API_ORIGIN` | derived | `http://127.0.0.1:${PORT}` seeded before the SSR rewrite (velocity's `seedMcpEnv`) |
| `NVOOS_MCP_RATE_MAX` / `_WINDOW_MS` | no | `120` / `60000` (anonymous, per IP) |
| `NVOOS_MCP_WRITE_RATE_MAX` / `_WINDOW_MS` | no | `30` / `60000` (per principal) |
| `NVOOS_MCP_OAUTH_ISSUER` | for direct OAuth | `https://nvoos.us.auth0.com` (gateway's issuer) or a site-specific issuer |
| `NVOOS_MCP_OAUTH_JWKS_URI` | for direct OAuth | derived from issuer metadata when omitted; must be `https` |
| `NVOOS_MCP_OAUTH_AUDIENCE` | for direct OAuth | default `${publicOrigin}/mcp` |
| `NVOOS_MCP_OAUTH_ALGS` | no | `RS256,ES256` (explicit allowlist; no `none`, no HS*) |
| `NVOOS_MCP_PRM_CACHE_MAX_AGE` | no | `300` |

### 4.3 Front-controller mount

`renderFrontController()` (in `lib/gate-runtime.ts`) gains two stages placed
**before** the `/api` and Astro stages, mirroring `serve.mjs`:

```js
const mcpEnv = seedMcpEnv( process.env );
const mcp = await import( './dist/mcp-entry.mjs' )
  .then( ( mod ) => mod.createSiteMcp( mcpEnv ) )
  .catch( ( error ) => {
    if ( error.code !== 'ERR_MODULE_NOT_FOUND' ) {
      console.error( '[front] /mcp disabled:', error.message );
    }
    return null;
  } );
// createSiteMcp() returns { handler, prm? } — prm is present only when
// direct OAuth is configured. …later, in route():
if ( mcp?.prm && path === '/.well-known/oauth-protected-resource/mcp' ) {
  return mcp.prm( req, res );
}
if ( mcp?.handler && path === '/mcp' ) return mcp.handler( req, res );
```

The scaffold currently derives `frontController = managed && gatePublish`. This
work changes it to `managed && ( gatePublish || deploy.mcp )` so an MCP-enabled
site always gets the front controller, and rejects `deploy.mcp` on a static or
non-front-controller profile.

### 4.4 Credential model (the core of “support all options”)

**Two independent axes.**

- **Capability** — `deploy.mcp.access: 'read' | 'write'`. Write tools are not
  registered at all in a read profile (absence is the strongest denial).
- **Authentication** — which credential types can turn a request into a
  principal: `siteToken`, `managerSession`, `oauth` (each enabled/disabled), and
  `reads: 'public' | 'auth'` for anonymous access.

**Principal.**

```ts
interface McpPrincipal {
  kind: 'anonymous' | 'site-token' | 'manager' | 'oauth';
  id: string;                 // token id, manager subject, or OAuth sub
  scopes: Set<'mcp:read' | 'mcp:write' | 'mcp:publish'>;
  audience?: string;          // OAuth only
  clientId?: string;          // OAuth only (audit)
  jti?: string;               // OAuth only (audit)
}
```

**Resolution order (single pass, no merging).**

1. `Authorization: Bearer …` present:
   - JWT (`typ: at+jwt`, 3 segments) → OAuth validation if enabled; otherwise
     `401 invalid_token`. **Never** fall back to the cookie.
   - Prefix `nvoos_mcp_` → constant-time hash compare against the token list;
     unknown id or bad hash → `401 invalid_token`.
   - Any other format → `401 invalid_token`.
2. Else, `Cookie` present and manager-session auth enabled → call
   `/auth/me` (`canManage`) through `NVOOS_SSR_API_ORIGIN`. Invalid/expired →
   `401 invalid_token` **only when the requested tool requires auth**; for
   public reads the stale cookie is ignored.
3. Else anonymous. Anonymous scope = `reads === 'public' ? ['mcp:read'] : []`.

**Scope grants.**

| Principal | Scopes |
|---|---|
| anonymous | `mcp:read` iff `reads: 'public'`, else none |
| site token | its configured subset, capped by the envelope (default: all envelope scopes) |
| manager session | all envelope scopes |
| OAuth JWT | `scope` claim ∩ envelope (write scope never granted by a read-profile site) |

**Hierarchy:** by default `mcp:write` implies `mcp:publish` and read access,
because operator tokens and manager sessions carry the whole envelope. Set
`auth.splitPublish: true` to require `mcp:publish` explicitly for publishing.
OAuth tokens are never widened: their `scope` claim is the ceiling.

**Tool → scope map** (single source in `tools/scopes.ts`; parity-tested):

| Tool | Required scope |
|---|---|
| `site_status` | none (public minimal projection); authenticated adds build/contract detail |
| `eca_list`, `eca_get` | `mcp:read` (anonymous allowed iff `reads: 'public'`) |
| `eca_availability` | `mcp:read` |
| `content_list`, `content_get` | `mcp:read` |
| `rebuild_trigger`, `preview_url` | `mcp:write` |
| `content_create`, `content_update`, `content_delete` | `mcp:write` (publish: `mcp:publish`) |
| publish status inside the content tools | `mcp:publish` (implied by `mcp:write` by default; `splitPublish: true` makes it a separate grant) |
| `tokens_get`, `contrast_check` | `mcp:read` |

**HTTP challenges (emitted by our wrapper, before the SDK).**

| Situation | Status | `WWW-Authenticate` | JSON-RPC |
|---|---|---|---|
| No credential, tool requires auth | `401` | `Bearer realm="site-mcp"` + [`resource_metadata="…"`] + `scope="<tool scope>"` (no `error`) | `-32001` |
| Bad/expired/unknown token | `401` | `… , error="invalid_token", error_description="…"` | `-32001` |
| Valid token, missing scope | `403` | `… , error="insufficient_scope", scope="mcp:write"` | `-32001` |
| Unknown tool (valid principal) | `200` | — | `-32602` |
| Rate limited | `429` (+ `Retry-After`) | — | `-32029` |

The `resource_metadata` parameter is included only when direct OAuth is enabled
(a site must not advertise an AS that will not mint a token for it).

**PRM document (only when direct OAuth is enabled).**

```json
{
  "resource": "https://eca.directory/mcp",
  "authorization_servers": ["https://nvoos.us.auth0.com"],
  "scopes_supported": ["mcp:read", "mcp:write"],
  "bearer_methods_supported": ["header"],
  "resource_name": "ECA directory MCP",
  "resource_documentation": "https://eca.directory/help/mcp/"
}
```

Served at `/.well-known/oauth-protected-resource/mcp` (RFC 9728 path
insertion), `Cache-Control: public, max-age=300`, GET/HEAD only. `resource` is
asserted equal to the configured audience at boot; a mismatch fails the build.

**OAuth JWT validation (direct OAuth).**

- Library: **`jose`** — vetted with the repo gate on 2026-12-04:
  `PASS jose@6.2.19 [npm 3d, 232114114/wk, MIT, 7907★, deps 0]`. Re-run
  `node bin/vet-npm-package.mjs jose` before bumping it (repo vetting gate).
- `jwtVerify` with `issuer`, `audience`, `algorithms` (config allowlist),
  `typ: 'at+jwt'`, `clockTolerance: 60`.
- Require `iss`, `aud`, `exp`, `iat`, `sub`; record `client_id` and `jti` when
  present. Reject `alg: none` and any algorithm outside the allowlist.
- JWKS via `createRemoteJWKSet` with a timeout; `https` only; bounded cache;
  fetch failure → `401 invalid_token` and a log line (fail closed).
- Never forward the JWT upstream; never accept an `aud` other than this site's
  resource identifier.

**Site tokens (RFC 6750 bearer from this site).**

- Format `nvoos_mcp_<id>_<43-char base64url>`; fits the RFC 6750 `b64token`
  character set. Parse by iterating the configured token records and matching
  `nvoos_mcp_<id>_` prefixes (ids are operator-chosen, so never split blindly).
- Only `sha256(secret)` is stored, in the runtime env — never in the repo,
  profile or mirror branch.
- `NVOOS_MCP_TOKENS` is `id:hash[:scope1+scope2],…`: the hash is 64 hex chars
  (colons are unambiguous), scopes are `+`-joined, records are comma-separated.
- Multiple ids per site for rotation; compare with `timingSafeEqual`; log the
  token **id**, never the secret.
- `forge mcp-token --site <name> [--scopes mcp:read]` prints the secret once and
  the exact `NVOOS_MCP_TOKENS` line to set in Velocity. It does not write the
  secret anywhere.

**Manager session.**

- Same velocity rule: cookie → `/auth/me` → `canManage`; full envelope scopes.
- Same-origin only; `application/json` POSTs force a CORS preflight and the
  Origin check rejects cross-origin writes. CSRF relies on those two controls
  plus the gate's `SameSite` cookie.

**Deployment patterns for OAuth (choose per site).**

| Pattern | Site config | Who owns OAuth | When |
|---|---|---|---|
| **Gateway-fronted (default)** | `oauth: false`, site token for the gateway | `mcp.nvoos.pro` (Auth0, PRM, per-client consent) | Third-party connectors (ChatGPT/Claude) on a site without its own AS |
| **Direct resource server** | `oauth: { issuer, jwksUri, audience }` | The configured AS, with an API/audience **per site** | A site that must issue/verify tokens itself; requires an AS that can mint that audience |
| **Static-only** | `oauth: false`, site tokens only | None | Operator/agent access, no OAuth clients |

Gateway-fronted sites **must not** accept gateway tokens directly: the gateway
forwards with its own site credential (no token passthrough), and the site's
`aud` check would reject a gateway-audience JWT by design.

---

## 5. Repository layout (single source of truth)

```text
examples/nvoos-astro-forge/
  templates/site-mcp/                 # canonical, reviewed source (NOT copied by default)
    auth.ts ratelimit.ts stdio.ts     # auth.ts + ratelimit.ts byte-synced from velocity
    context.ts                        # velocity's + the resolved principal
    auth/credentials.ts               # resolver: anonymous | site token | manager | oauth
    auth/oauth.ts                     # jose JWT verification + JWKS (RFC 9068/8725)
    auth/prm.ts                       # RFC 9728 document + RFC 6750 challenges
    server.ts                         # scope-filtered registry
    tools/{eca,content,ops,scopes,util}.ts
    bff.ts                            # rate → Host → Origin → credentials → SDK
    README.md                         # operator-facing modes and env
  lib/site-mcp-config.ts              # deploy.mcp normalization + validation
  lib/site-mcp-runtime.ts             # emitted esbuild hook + build scripts
  lib/scaffold.ts                     # emission, deps, front-controller forcing
  lib/types.ts                        # ForgeMcp / ForgeMcpOptions
  sites/eca.json                      # pilot profile (deploy.mcp: "read")
```

Rules:

- `templates/blog/**` must contain **zero** MCP files. The parity gate asserts it.
- `templates/site-mcp/{auth,bff,context,ratelimit,stdio}.ts` are byte-identical
  to velocity's copies. A deliberate divergence must be recorded beside the
  existing byte-identity assertion (the `mail.ts` precedent).
- The site `tools/util.ts` annotation presets are byte-identical to velocity's;
  new presets require a parity-registry update.
- `tools/scopes.ts` is the only place a tool's required scope is declared; the
  registry and the `tools/list` filter both read it.

---

## 6. Tool surface

All tools follow the spec's tool rules: explicit annotations, deterministic
registration order, zod input schemas, `text()` + `structuredContent` results,
`isError:true` for execution failures, and the scope map from §4.4.

### P0 — read-only ops + ECA (`access: 'read'`)

| Tool | Annotations | Scope | Input | Output | Backend |
|---|---|---|---|---|---|
| `site_status` | `READ_ONLY_TOOL` | none (minimal) / `mcp:read` (detail) | `{}` | name, runtime, tool count (public); + build id, gate mode, contract reachability (authenticated) | local config + `/api/health` |
| `eca_list` | `READ_ONLY_TOOL` | `mcp:read` | `{ search?, category?, limit? (≤50), cursor? }` | paginated `{ items:[{id,slug,title,summary,categories,schedule}], nextCursor }` | `wp/v2/mcp_ai_eca` (public fields only) |
| `eca_get` | `READ_ONLY_TOOL` | `mcp:read` | `{ id?, slug? }` (one required) | full public activity record | same |

Rules: never return `status=draft`, private meta, contact details of other
members, or enrolment data. Project an **allowlist** of fields, not `data`.

### P1 — rebuild + preview + OAuth

| Tool | Annotations | Scope | Notes |
|---|---|---|---|
| `rebuild_trigger` | velocity's preset (idempotent write) | `mcp:write` | Joins `SHARED_MCP_TOOLS` semantics with velocity (identical title, annotation and `NVOOS_REBUILD_WEBHOOK_URL` backend). Remains a declared collision with the generator's `rebuild_trigger` |
| `preview_url` | velocity's preset (read-only) | `mcp:read` | Composes a URL only — it mints nothing, exactly as velocity's tool |

P1 also ships the **direct-OAuth path**: JWT verification, PRM route,
`WWW-Authenticate` challenges, and the deployment-pattern validation.

### P2 — content + availability

| Tool | Annotations | Scope | Notes |
|---|---|---|---|
| `content_list`, `content_get` | velocity's presets | `mcp:read` | Target `<contract>/content/pages|posts`; the bridge aliases `funiq/v1` and `nvoos-commerce/v1`, so these are velocity tools with the same semantics → `SHARED_MCP_TOOLS` |
| `content_create`, `content_update`, `content_delete` | velocity's presets | `mcp:write` (publish: `mcp:publish`) | Draft-first; publish requires the `mcp:publish` scope and is audited |
| `eca_availability` | `READ_ONLY_TOOL` | `mcp:read` | Only after Proposal 163 P1 exposes a public availability read; proxies it, never computes slots in the MCP process |

Publishing remains gated: `content_create/update` default to draft; a publish
status requires `mcp:publish` (manager sessions and operator tokens carry it by
default) and is audited.

**Content writes require a manager session.** The CMS authorises editorial
writes by session capability, not by the MCP token, so a site token or an
OAuth JWT can call `rebuild_trigger` but cannot edit content. This is the
honest boundary: the alternative would be issuing a second CMS credential to
the MCP process, which §4.4 forbids.

### Implementation notes (2026-12-04)

- `preview_url` is read-only (it composes a URL; velocity's tool does the same),
  so it is a `SHARED` read tool, not a write.
- `jose` is imported statically by `auth/oauth.ts`, so every MCP-enabled
  project declares it even when direct OAuth is off; the provider is disabled
  at runtime when the issuer/JWKS are absent.
- `content.ts` is self-contained (no Portable Text types, no velocity preview
  signer) but keeps velocity's tool names, titles and annotations.

### P3 — design (optional)

`tokens_get`, `contrast_check` from velocity's design slice, `mcp:read`,
against the site's generated `tokens.dtcg.json`. `nds_export` is out of scope
for a forged site.

### Naming and parity

- Velocity tools copied verbatim (same name, title, annotations) move into
  `SHARED_MCP_TOOLS` in `bin/check-astro-app-parity.mjs`.
- Site-only tools (`eca_*`) go into a new `SITE_ONLY_MCP_TOOLS` list; the gate
  asserts they collide with neither app and that every tool in the site
  registry is either SHARED or SITE_ONLY.
- The gate also compares the **third copy**: `templates/site-mcp` vs velocity.
- The gate asserts every tool has a scope entry in `tools/scopes.ts` and that
  the scope vocabulary is exactly `mcp:read`, `mcp:write`, `mcp:publish`.

---

## 7. Phases, tasks and acceptance

**Status 2026-12-04:** implemented. P0–P3 core shipped (site_status, preview,
ECA reads, content reads/writes with the manager-session boundary,
rebuild_trigger), the credential resolver supports all four modes, PRM +
challenges are live, the ECA profile is enabled with `deploy.mcp: "read"`, and
275+ forge tests plus the parity gate pass. `eca_availability` is registered
but returns `not_configured` until Proposal 163 P1 sets
`NVOOS_ECA_AVAILABILITY_URL`.

### P0 — scaffold + read surface + credential framework (2–3 days)

Tasks:

1. `lib/types.ts`: `mcp?: false | true | 'read' | 'write' | McpOptions` where
   `McpOptions = { access, reads, auth: { siteToken?, managerSession?,
   oauth? } }`; JSDoc states static is refused.
2. `lib/scaffold.ts`:
   - validate (`mcp` ⇒ managed; `managerSession` ⇒ `manage`; `oauth` ⇒ issuer +
     jwks + audience; write without any write-capable credential ⇒ error);
   - force `frontController`;
   - copy `templates/site-mcp/` → `<target>/mcp/`;
   - add esbuild + SDK + `jose` deps only when OAuth is on;
   - inject the build integration via the existing `FORGE:` markers;
   - emit the env table into the deploy notes.
3. `templates/site-mcp/`: runtime port + `site_status`, `eca_list`, `eca_get`.
4. Credential framework: `credentials.ts`, `prm.ts` (builder only), scope map,
   challenges, principal-aware rate limiter, audit line.
5. `renderFrontController`: `/mcp` + PRM stages + fail-soft import +
   `seedMcpEnv` equivalent.
6. `bin/check-astro-app-parity.mjs`: third-source checks (byte identity,
   presets, pipeline order, tool registry, scope map, static-template absence).
7. ECA profile: `deploy.mcp: 'read'` (behind the flag until P0 merges).

Acceptance:

- Scaffolding a managed profile with `deploy.mcp` emits `mcp/`, a
  `dist/mcp-entry.mjs` after build, and a `server.js` that mounts `/mcp`.
- A static profile with `deploy.mcp` fails with an actionable error; a default
  scaffold contains no MCP file and no MCP dependency.
- Anonymous reads work for `eca_*` when `reads: 'public'`; with `reads: 'auth'`
  they return `401` + a `Bearer` challenge.
- A site token authenticates (`nvoos_mcp_…`), an unknown id/hash is `401`
  `invalid_token`, and a read-scoped token gets `403 insufficient_scope` on a
  write tool.
- A manager cookie authenticates only same-origin and only on a `manage` site.
- `Authorization` beats a cookie; an invalid `Authorization` never falls
  through to the cookie.
- PRM route returns the exact `resource` for the audience and is absent when
  OAuth is off.
- Managed build: `tools/list` returns the P0 tools filtered by scope; unknown
  tool → `-32602` on HTTP 200; GET `/mcp` → `405`.
- Handshake suite passes for both eras (modern `server/discover` + legacy
  `initialize`, plus the legacy-initialize-with-modern-header 400 case).

### P1 — write tools + direct OAuth (2–3 days)

- Port `rebuild_trigger`, `preview_url`; register them only for `access:
  'write'`.
- `jose` JWT verification (`typ`, `iss`, `aud`, `alg`, `exp`), JWKS caching,
  PRM route served, challenges carry `resource_metadata` + `scope`.
- Token generation CLI (`forge mcp-token`) and rotation docs.
- Gateway-fronted deployment note: the site keeps `oauth: false` and accepts
  the gateway's site token only.

Acceptance: write with a valid bearer/session succeeds and is audited; without,
fails closed; `429` carries `Retry-After`; cross-origin POST rejected unless
allowlisted or same-origin; a JWT with the wrong `aud`, `iss`, `typ`, or `alg`
is `401 invalid_token`; an expired JWT is `401`; a read-scoped JWT gets
`403 insufficient_scope` on a write tool.

### P2 — content + availability (2–3 days)

- Port velocity's `content_*` slice (contract aliased), scope-gated.
- Draft visibility test: a draft list without a manager session (or
  `mcp:publish`) returns no drafts; with one, drafts appear.
- Add `eca_availability` when 163 P1 lands.
- Verify `tools/list` differs correctly between anonymous, read-token, and
  write-token requests (the spec permits per-request variation).

Acceptance: create → draft; update → still draft; publish without
`mcp:publish` denied; publish with it allowed and audited; non-Latin content
unaffected.

### P3 — design (1–2 days, optional)

- `tokens_get`, `contrast_check`; parity entries; no writes.

### Every phase

`astro check`, unit suite, conformance suite, parity gate, licence-boundary
gate, and the "static build has no `/mcp`" assertion.

---

## 8. Security implementation checklist

| Requirement | Where |
|---|---|
| Origin validation on every connection (DNS rebinding) | `templates/site-mcp/bff.ts` (`originValidation` + same-origin pass-through) |
| Host allowlist | `hostHeaderValidation` with `deploy.publicOrigin` |
| One credential resolver, no merging | `auth/credentials.ts` |
| Timing-safe site-token compare, hash-at-rest | `auth/credentials.ts` |
| Manager session verification | `auth/credentials.ts` → `${NVOOS_SSR_API_ORIGIN}/auth/me` (`canManage`) |
| OAuth JWT validation (typ/iss/aud/alg/exp) | `auth/oauth.ts` (`jose`) |
| PRM document matches the resource | `auth/prm.ts` (+ boot assertion) |
| RFC 6750 challenges (401/403, scope, no error when credential absent) | `bff.ts` auth-failure path |
| No token passthrough | Tool handlers call the site's `/api/*`; no caller Authorization header is forwarded |
| Scope map enforced server-side | `tools/scopes.ts` + registry |
| `tools/list` filtered by principal | `server.ts` registry |
| Tool annotations explicit | every tool passes a preset; parity gate checks the preset set |
| Deterministic tool order | static registration order; conformance test compares two `tools/list` responses |
| Rate limit before parsing, per principal | pipeline order asserted by the parity gate |
| Audit per write and per auth failure | one JSON line (tool/kind/principal id/ip/outcome) |
| Draft/private data | content tools require `canManage` for non-public status; ECA tools allowlist fields |
| Static tier cannot mount | scaffold validation + `server.js` shim has no `/mcp` + parity assertion |
| Bundle failure cannot 500 the site | fail-soft import + 404/fallthrough |
| No secrets in the repo | site-token hashes only in runtime env; `forge mcp-token` prints once |
| JWT replay / theft | short-lived tokens (≤1h), `iat`/`exp` checks, audited writes |
| Gateway confused deputy | gateway per-client consent; site never accepts gateway-audience tokens |

**Explicitly out of scope (non-goals):** enrolment, attendance, waitlist,
finance, reservations, commerce writes, a second admin UI, replacing `/manage`,
any MCP on a static build, and per-site authorization servers in the scaffold
(direct OAuth is configuration against an existing AS, not an AS implementation).

---

## 9. Testing strategy

| Layer | Test | Gate |
|---|---|---|
| Unit | `eca_list/get` projection (drafts/private fields dropped), scope map, arg validation | `vitest` |
| Unit | Credential resolver: precedence, no merging, unknown formats, hash compare | `vitest` |
| Unit | OAuth: `typ`/`iss`/`aud`/`alg`/`exp` matrix, JWKS fetch failure (fail closed), `alg: none`, HS256 confusion | `vitest` (fake JWKS) |
| Unit | PRM builder: path insertion, exact `resource`, scopes, absent when OAuth off | `vitest` |
| Conformance | `server/discover` (supportedVersions + cache hints), legacy `initialize`, header-mismatch `-32020`, modern `tools/list`/`tools/call`, GET `405` | `vitest` + real `node:http` |
| Mount | `/mcp` + PRM dispatched before `/api`; missing bundle falls through; method/body parsing | integration test |
| Security | 401 challenge (no `error`) without credential, `invalid_token`, `insufficient_scope` 403, `429` + `Retry-After`, cross-origin rejected, audit line, read profile has no write tools, `tools/list` scope filtering | integration test |
| Scaffold | managed+`deploy.mcp` emits files/deps/mount/PRM; static+`deploy.mcp` errors; default has none; invalid OAuth config errors | `vitest` on `scaffold.ts` |
| Parity | byte identity (`auth.ts`, `ratelimit.ts`), preset set, pipeline order, SHARED/SITE_ONLY/collision registries, scope map, public-template absence | `node bin/check-astro-app-parity.mjs` |
| E2E | managed ECA build serves `tools/list` over HTTPS; static build 404s `/mcp`; PRM fetch + `WWW-Authenticate` round-trip | Playwright/CI smoke |

CI additions: the site-MCP conformance suite for the template, the auth matrix
(anonymous/public, anonymous/auth, site token read, site token write, manager,
OAuth read, OAuth write, OAuth wrong audience), and the scaffold matrix
(`managed+read`, `managed+write`, `static+mcp → error`, `oauth without
issuer → error`).

---

## 10. Rollout and operations

1. Land P0 behind the documented flag; regenerate the ECA site with
   `deploy.mcp: 'read'`; deploy via the mirror branch; verify with
   `curl -X POST https://eca.directory/mcp` (discover) and the MCP Inspector.
2. Set `NVOOS_MCP_HOSTS`/`NVOOS_MCP_ORIGINS` from `deploy.publicOrigin`.
3. Mint an operator token with `forge mcp-token --site eca`; store the hash
   line in Velocity's env, deliver the secret out of band; never commit it.
4. Confirm `/api/health`, `/mcp` and (when enabled) the PRM route coexist
   behind the gate; confirm the static template still fails the "no `/mcp`"
   parity assertion.
5. Choose the OAuth pattern per site (§4.4): gateway-fronted (default) or
   direct resource server. For gateway-fronted, register the site in the
   gateway with its site token; the gateway keeps its own OAuth surface.
6. Rotation: add a second token id, deploy, migrate clients, remove the old id.
7. Later: `'write'` for editorial only on ECA; Dapper/ecommerce stays `'read'`
   or off.

Rollback: remove `deploy.mcp` and redeploy — the scaffold stops emitting the
mount; the fail-soft import makes a stale `dist/mcp-entry.mjs` harmless. Revoke
tokens by removing their ids from the env.

---

## 11. Risks and open decisions

| Risk | Mitigation |
|---|---|
| Duplicate runtime drifts from velocity | byte-identity check in the parity gate |
| Tool-name collision with the generator | `MCP_NAME_COLLISIONS` entry for `rebuild_trigger`; registry check |
| Draft leakage through content tools | manager-session/scope requirement + allowlisted projection + tests |
| Credential confusion | one resolver, strict precedence, no merging, one failure code |
| JWT alg/cross-JWT confusion | `jose` allowlist, `typ: at+jwt`, exact `iss`, audience match |
| Token leakage in logs/repos | hashes only, print-once CLI, token id in audit, never the secret |
| Gateway confused deputy | per-client consent at the gateway; no token passthrough; site rejects gateway-audience tokens |
| JWKS outage | bounded cache + fail closed (401) + log; public reads unaffected only if `reads: 'public'` |
| Template bloat | opt-in emission; default scaffold has no MCP files |
| Bundle break takes the site down | fail-soft mount, as velocity |

Open decisions for approval (recommendations adopted in the implementation):

1. **Default read posture** — `reads: 'public'` for ECA (adopted).
2. **Canonical location** — `templates/site-mcp/` (adopted).
3. **`deploy.mcp` shape** — capability envelope + options object (adopted),
   with `true`/`'read'`/`'write'` shorthands.
4. **Site-token scope granularity** — per-token scopes (adopted).
5. **OAuth default** — gateway-fronted first; direct resource server opt-in
   (adopted).
6. **`mcp:publish` split** — distinct scope, implied by write unless
   `splitPublish: true` (adopted).

---

## 12. References

- MCP specification `2026-07-28`: transports, Streamable HTTP, authorization,
  security best practices, tools, versioning.
- RFC 9728 — OAuth 2.0 Protected Resource Metadata (PRM, well-known path
  insertion, `WWW-Authenticate`, §5.4 multiple schemes).
- RFC 6750 — Bearer Token Usage (challenges, `invalid_token`,
  `insufficient_scope`, no error when no credential).
- RFC 9068 — JWT Profile for OAuth 2.0 Access Tokens (`typ: at+jwt`, `iss`,
  `aud`, `exp` validation).
- RFC 8707 — Resource Indicators; RFC 8414 — AS Metadata; RFC 8725 — JWT BCP;
  RFC 7662 — Token Introspection (future opaque-token option).
- `jose@6.2.19` — vetted 2026-12-04 with `node bin/vet-npm-package.mjs jose`:
  `PASS [npm 3d, 232114114/wk, MIT, 7907★, deps 0]`.
- `docs/project/proposals/182-forged-site-mcp-surface-proposal.md` — scope.
- `docs/project/proposals/095-*`, `107-*` — velocity `/mcp` rationale.
- `docs/project/proposals/135-*` — managed tier and front controller.
- `docs/project/proposals/165-*` — gate, `/manage`, session HMAC.
- `examples/nvoos-astro-velocity/mcp/` — the runtime to port.
- `examples/nvoos-astro-forge/mcp/` — operator-side generator MCP.
- `bin/check-astro-app-parity.mjs` — shared/collision/byte-identity gate.
- `.agents/skills/mcp-ai-sdk-v2-server-ops/SKILL.md` — dual-era wiring and
  conformance recipe.
- `.agents/skills/mcp-ai-wpoos-gateway-ops/SKILL.md` — gateway OAuth, PRM,
  audience contract, static-key coexistence.
