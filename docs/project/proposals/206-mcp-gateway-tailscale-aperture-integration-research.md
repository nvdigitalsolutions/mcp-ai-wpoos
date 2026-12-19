# Proposal 206 — Research Ledger: Tailscale / Aperture and the MCP Gateway

**Date:** 2026-12-14
**Companion to:** [`206-mcp-gateway-tailscale-aperture-integration-proposal.md`](./206-mcp-gateway-tailscale-aperture-integration-proposal.md)
**Method:** Primary-source review of Tailscale and Model Context Protocol documentation, plus direct inspection of `addons/mcp-gateway/`. No live Aperture instance was provisioned for this research; product behaviour is taken from current documentation and labelled accordingly.

**Evidence labels**

- **[verified]** — stated in a primary source or directly observed in repository code.
- **[inferred]** — a conclusion drawn from verified facts; not directly stated by the vendor.
- **[open]** — requires a live spike to resolve.

---

## 1. Executive Findings

1. **Aperture is a real MCP gateway, not just an LLM proxy.** It aggregates remote MCP servers and HTTP APIs behind `/v1/mcp`, acts as an MCP server to clients and an MCP client to upstreams, prefixes tool names by connector ID, and enforces deny-by-default grants at list and call time. **[verified]**
2. **Aperture authenticates callers with Tailscale identity.** It queries Tailscale with the remote IP and receives the user's login, a stable device ID, and tags. Tagged devices get a synthetic identity; a node with no user and no tags is denied. **[verified]**
3. **Aperture cannot serve public MCP clients.** Its clients are tailnet devices, or devices running its CLI bridge / `ts-unplug`. It does not present the public OAuth protected-resource metadata and consent flow that ChatGPT and directory clients require. **[inferred from verified client model]**
4. **The gateway already has the public half right.** Static keys, OAuth 2.1 / RFC 9728, audience-bound JWTs, per-key site bindings, policy rules, quotas, and audit are implemented and live. Nothing in this research justifies changing that surface. **[verified in code and prior proposals]**
5. **Aperture can front the gateway with zero gateway changes.** A `bearer_token` MCP connector pointed at `https://mcp.nvoos.pro/mcp` can list and call the gateway's tools; grants restrict which prefixed tools a user sees. **[verified from connector docs; live handshake is open]**
6. **Aperture is a data plane that can see MCP payloads.** Capture retention defaults to a one-year maximum unless configured otherwise; zero retention is available. This is the single most important legal/security question for the integration. **[verified]**
7. **Caller-identity forwarding is not a self-service contract.** Aperture documents `send_caller_identity`, but the corresponding `connector_identity_headers` flag is private. Designs must not depend on it. **[verified]**
8. **The `Tailnet` and `TailnetSSH` built-in connectors are infrastructure control.** They provision nodes and run SSH. Granting them to a general agent group would be a privilege-escalation path. **[verified]**
9. **Tailscale's pricing is seat-based; Aperture is a separate platform extension.** Standard is $8/user/month, Premium $18/user/month; 50 tagged resources are included. Aperture needs a quote for business use. **[verified]**
10. **The right architecture is two planes, not one.** Public gateway for public clients; Aperture plus an optional private gateway replica for tailnet users and private sites. **[inferred; the central recommendation]**

---

## 2. Aperture: Product and Architecture

### 2.1 Positioning

Tailscale describes Aperture as a private AI platform for teams: an AI gateway that centralises model access, holds provider keys, records sessions, applies guardrails, and proxies MCP servers and HTTP APIs. It entered general availability on 2026-08-26. The GA announcement adds token purchasing, Tailscale/Tailscale SSH MCP endpoints, Projects, and custom default tool permissions. **[verified]**

Aperture can also be used standalone without Tailscale, according to the pricing FAQ. That mode is out of scope here: the integration's value comes from Tailscale identity and grants. **[verified]**

### 2.2 MCP aggregation

- Aperture exposes one `/v1/mcp` endpoint and aggregates tools/resources from configured remote servers. **[verified]**
- Tool names are prefixed `<connectorID>_<toolName>`; resources use `<connectorID>-<uri>`; the prefix is stripped before forwarding. **[verified]**
- Connector IDs must match `[a-zA-Z][a-zA-Z0-9]*` — letters and digits only, starting with a letter. Underscores and hyphens are reserved separators. `tailscale`, `internal`, and `aperture` are reserved IDs. **[verified]**
- Transport auto-detection tries Streamable HTTP first and falls back to legacy SSE. The same detection applies to clients connecting to Aperture. **[verified]**
- Capability updates: shared-credential MCP connectors are polled every few seconds; an unreachable server's tools are removed until recovery; per-user OAuth connectors are discovered per user. A connector setting `send_caller_identity` is not polled. **[verified]**
- Aperture retries a tool call once after a connection error. **[verified]**

**Compatibility note.** Aperture's documented MCP client walkthrough uses `Mcp-Session-Id` and protocol `2025-06-18`, and returns `tools/list` as `text/event-stream`. The gateway's surface is stateless `2026-07-28` JSON-RPC. Aperture's transport auto-detection should bridge this, but the handshake is **[open]** until Phase 0.

### 2.3 Inbound identity and authentication

- Aperture resolves each request by querying Tailscale with the remote IP. It receives the user's login name, a persistent device identifier, and tags. The identity is trusted because it comes from the Tailscale control plane, not the client. **[verified]**
- Tagged devices have no user account. Aperture creates a synthetic login by sorting tags alphabetically and joining them with commas (e.g. `tag:api,tag:prod`). A device with no user and no tags is denied. **[verified]**
- Clients outside the tailnet connect through an Aperture CLI bridge or `ts-unplug`; each instance joins the tailnet as its own device, so attribution depends on one instance per person. **[verified]**
- Aperture's own MCP endpoint requires no separate `Authorization` header when called from a tailnet device. **[verified]**

**Consequence:** Aperture is an identity boundary. The gateway behind it sees one connector credential, not the end user. Per-user policy must be expressed in Aperture grants. **[inferred]**

### 2.4 Grants

- Deny by default. A user without a matching grant gets no connector capabilities. **[verified]**
- Grants match `src` (user, group, tag, `*`) and `app.tailscale.com/cap/aperture` capabilities. Connector access uses `connectorID/category/resource` FQN globs or `label:<name>` patterns. **[verified]**
- Categories are `tools`, `resources`, `templates` (MCP) and `proxy` (HTTP). `*` matches within a segment; `**` crosses segments. **[verified]**
- Labels are exact-match, whole-connector grants. Labels only add access; they never restrict. A broad `**` grant still reaches a connector labelled `restricted`. **[verified]**
- Grants are additive and allow-only. There is no deny rule inside Aperture grants; restriction comes from removing broad grants and granting narrowly. **[verified]**
- The shipped default configuration grants everyone who can reach the gateway `role:admin`, all models, and `label:system`. It must be narrowed immediately in any pilot. **[verified]**
- A `srcPosture` condition can require device-posture predicates, e.g. `posture:noEgress` / `posture:hasEgress`. **[verified in Tailscale's lethal-trifecta post]**

### 2.5 Connector authentication

| Type | Fields | Sharing model | Relevant to this proposal |
|---|---|---|---|
| `bearer_token` | `secret` | Shared by every granted user | **Phase 1 choice** for the gateway connector. |
| `api_key` | `secret`, `name`, `in` (`header`/`query`) | Shared | Possible if a gateway variant expects a named header. |
| `basic` | `username`, `password` | Shared | Not used. |
| `oauth2_client_credentials` | `client_id`, `client_secret`, `token_url`, optional `scopes` | Shared; Aperture mints/refreshes | Could be used if the gateway ever exposes a client-credentials grant. It does not today. |
| `oauth2_authorization_code` | `client_id`, `auth_url`, `token_url`, optional secret/scopes | Per user | Not applicable: the gateway is a resource server, not an OAuth authorization-code client target. |
| `oauth2_dcr` | `url`, optional scopes | Per user; Aperture discovers the AS and registers a client | Not applicable to the gateway today; relevant to upstream sites with DCR. |

**[verified]**

**Credential isolation.** Shared-credential connectors give every granted user the same upstream credential. Aperture's docs explicitly recommend the narrowest scope, preferably read-only. **[verified]**

### 2.6 System and built-in connectors

- The `aperture` system connector ships with every gateway; its tools depend on registration and grants. The default grant is `label:system`. **[verified]**
- Built-in `Tailnet` provisions nodes and needs a Tailscale OAuth client secret. `TailnetSSH` uses the gateway's Tailscale identity and runs commands on tailnet machines. **[verified]**
- Both are granted like any connector and can be denied by ID or label. They cannot carry the reserved `system` label. **[verified]**

**Security judgement:** these are infrastructure-control tools. They are not part of “MCP fleet access” and must be denied to NV oOS user groups by default. **[inferred]**

### 2.7 Data handling and retention

- Aperture records request method, path, body, and headers; response status, headers, and body; extracted metrics; and session context. It redacts standard upstream auth headers and `add_headers` values in stored captures. Other client-supplied headers remain in plaintext until removed. **[verified]**
- Retention defaults to one year unless Tailscale configured a different default; the default is also the maximum. `duration: "0"` with `require_export: false` gives zero retention. `purge: ["captures", "tools"]` also removes tool-use data. **[verified]**
- Zero retention does not delete Chat history and does not stop configured hooks from sending content. **[verified]**
- S3 export supports S3-compatible storage. **[verified]**

**Consequence:** Aperture is a data processor for MCP payloads unless zero retention is configured. The pilot must set zero retention and review hooks/exporters. Sensitive sites should not transit Aperture unless the owner accepts that data flow (OQ-4). **[inferred]**

### 2.8 Limits and operational behaviour

- HTTP connector responses are capped at 50 MB; larger responses are truncated without an error. **[verified]**
- HTTP connectors block upstream redirects, strip client `Authorization`, `Cookie`, and `Tailscale-*` headers, strip `Set-Cookie`, and reject `TRACE`/`CONNECT`. **[verified]**
- Connector URL validation blocks internal/reserved ranges for HTTP connectors except RFC 1918, ULA, and Tailscale CGNAT, which are permitted. This is intentional for tailnet upstreams but differs from generic MCP SSRF guidance. **[verified]**
- A connector can show **Ready** while an upstream call fails; status describes access/authorization, not upstream health. **[verified]**
- Aperture is reachable at `http://<aperture-hostname>` on the tailnet; the admin dashboard is at `/admin/`. **[verified]**

### 2.9 Pricing and deployment

- Tailscale Personal is free for up to 6 users (non-commercial). Standard is $8/user/month; Premium is $18/user/month. **[verified]**
- 50 tagged resources are included; additional tagged resources are $1/resource/month. Ephemeral minutes are 1,000/month on Standard and 10,000/month on Premium. **[verified]**
- Aperture is listed as a platform extension separate from the plans; the pricing FAQ says it can be used standalone. Bring-your-own-key on a plan other than Personal goes through sales. **[verified]**
- Aperture's GA post says each new instance includes an initial token allowance. **[verified]**

---

## 3. Tailscale Primitives

### 3.1 Identity model

- Tailscale does not provide user identity; it delegates authentication to an OIDC identity provider. It does establish node identity from a WireGuard key pair and binds a user identity to a device. **[verified]**
- Access control uses users, groups, tags, and node identity. Tagged devices are owned by tags, not users. **[verified]**
- A node with no user and no tags cannot be resolved by Aperture; a tagged device gets a synthetic identity. **[verified]**

### 3.2 Tailscale Serve

- Serve routes traffic from tailnet devices to a local service. It requires HTTPS certificates. **[verified]**
- It adds `Tailscale-User-Login`, `Tailscale-User-Name`, and `Tailscale-User-Profile-Pic`; it strips inbound `Tailscale-*` headers to prevent spoofing. **[verified]**
- Identity headers are **not** populated for tagged devices. **[verified]**
- Serve can forward selected app capabilities in `Tailscale-App-Capabilities` when started with `--accept-app-caps` (Tailscale v1.92+). **[verified]**
- Best practice: when using identity headers for authentication, bind the backend to localhost; otherwise a direct caller can forge the headers. **[verified]**

**Consequence:** the trusted-identity middleware must be loopback-only and must never run on the public listener. This matches Tailscale's own guidance. **[inferred]**

### 3.3 Tailscale Funnel

- Funnel exposes a local service to the internet through relay servers. It requires TLS, MagicDNS, and a `funnel` node attribute. **[verified]**
- It supports ports 443, 8443, and 10000; traffic is bandwidth-limited; it does not add identity headers. **[verified]**
- Funnel relay servers cannot decrypt the proxied traffic, but the local service still terminates TLS and sees plaintext. **[verified]**

**Consequence:** Funnel is unsuitable for Aperture or a private gateway. It would expose the service publicly and remove the identity signal that makes the integration valuable. **[inferred]**

### 3.4 `tsidp`

- `tsidp` is an experimental OIDC/OAuth server that uses Tailscale `whois` identity. It exposes standard OIDC endpoints and supports MCP authorization endpoints, including DCR. **[verified]**
- It requires MagicDNS and HTTPS; it is deployed as a Docker container with a `tsnet` state directory, an auth key or OAuth client, and a `tailscale.com/cap/tsidp` grant. **[verified]**
- It is explicitly experimental and may break. **[verified]**

**Consequence:** a possible private-plane authorization server, but not a public replacement for Auth0. Phase 4 evaluation only. **[inferred]**

### 3.5 Security best practices (Tailscale)

The official guidance relevant to this proposal:

- Upgrade clients; subscribe to security bulletins; enable MFA at the IdP.
- Use access-control policies with least privilege; use groups for users and tags for devices.
- Use Tailscale SSH check mode and session recording where SSH is used.
- Review configuration audit logs; subscribe to webhooks; offboard users.
- Write ACL tests; assign admin roles by function; enable device approval; customise key expiry.
- Protect the network boundary; enable HTTPS; use on-demand/JIT access.
- Remove unused OAuth clients and auth keys; prevent DNS rebinding by validating the Host header.
- Manage the tailnet policy file with GitOps and infrastructure as code.
- Use device postures and network flow logs.

**[verified]**

### 3.6 Credential lifecycle

- Auth keys can be reusable, ephemeral, pre-approved, or tagged. Tagged devices have key expiry disabled by default. **[verified]**
- OAuth clients are the recommended alternative to long-lived auth keys for automation; remove unused clients. **[verified]**
- The best-practice guidance is to use an auth key with a tag so the device is tagged on authentication. **[verified]**

**Pilot requirement:** Aperture and the private gateway are tagged server nodes (`tag:aperture`, `tag:mcp-private`), provisioned with OAuth clients or tagged one-off auth keys, and documented in the tailnet policy file. **[inferred]**

---

## 4. MCP Standards (`2026-07-28`)

### 4.1 Authorization

- MCP servers act as OAuth 2.1 resource servers and **MUST** implement RFC 9728 protected-resource metadata. **[verified]**
- Clients **MUST** use RFC 8707 resource indicators in authorization and token requests. **[verified]**
- Servers **MUST** validate that tokens were issued for them as the intended audience (RFC 8707 / RFC 9068). **[verified]**
- Servers **MUST NOT** accept or transmit tokens issued for other resources. Token passthrough is explicitly forbidden. **[verified]**
- Client registration priority is Client ID Metadata Documents (CIMD), pre-registration, then Dynamic Client Registration. **DCR is deprecated** in `2026-07-28`, retained for backwards compatibility. **[verified]**
- Authorization servers **MUST** implement OAuth 2.1 with PKCE; discovery may be RFC 8414 or OIDC Discovery. **[verified]**
- Scope challenges should be precise; clients should accumulate scopes across step-up rounds. **[verified]**

**Implication:** the public gateway's current RFC 9728 + audience-bound JWT implementation remains correct. The DCR dependency is a future public-plane concern (ChatGPT requires DCR today), not something this proposal changes. Aperture is outside this authorization model. **[inferred]**

### 4.2 Security best practices

The MCP security guidance reviewed:

- **Confused deputy** in MCP proxies: static client IDs + DCR + consent cookies can skip consent. Mitigation: per-client consent, exact redirect URI matching, state validation, CSRF protection, frame-ancestors/X-Frame-Options. **[verified]**
- **Token passthrough**: audience validation failures and forwarding unvalidated tokens; explicitly forbidden. **[verified]**
- **SSRF**: validate OAuth metadata URLs, block private/link-local ranges, enforce HTTPS, validate redirects, consider an egress proxy, beware DNS rebinding/TOCTOU. **[verified]**
- **State-handle hijacking**: never treat possession of a handle as authentication; bind handles server-side to the authenticated user; use secure random handles. **[verified]**
- **Local MCP server compromise**: consent before executing local commands; sandbox; restrict HTTP transports. **[verified]**
- **OAuth authorization URL validation**: allow only http/https (loopback http for dev); reject `javascript:`, `data:`, `file:`; no shell execution. **[verified]**
- **stdio proxy escalation**: sandbox spawned processes; restrict filesystem; log usage. **[verified]**
- **Mix-up attacks**: validate `iss` (RFC 9207). **[verified]**
- **Localhost redirect impersonation / CIMD trust policies**: display redirect hostnames; apply domain trust policies. **[verified]**
- **Scope minimisation**: start minimal, step up, avoid omnibus scopes. **[verified]**

**Implication:** Aperture's HTTP connectors already block redirects and strip credentials, which aligns with parts of this guidance. Its permission of RFC 1918/ULA/CGNAT addresses is a deliberate tailnet exception, not a generic SSRF posture. The gateway's public OAuth implementation already performs audience validation and never forwards tokens. **[inferred]**

---

## 5. Gateway Current State (repository evidence)

### 5.1 Configuration

`addons/mcp-gateway/src/utils/config.js` documents and parses:

- `GATEWAY_PUBLIC_KEYS` / `_PREVIOUS` — key → site slugs, two syntaxes, timing-safe auth.
- `PUBLIC_SITE_SLUGS` — public health visibility filter.
- `NVOOS_SITE_<SLUG>_URL` / `_TOKEN` — upstream MCP endpoint and Fleet Operator token.
- `AUTH_MODE=strict` — fail closed.
- `UPSTREAM_TIMEOUT_MS`, `UPSTREAM_TOOL_TIMEOUT_MS`.
- `GATEWAY_OAUTH_ISSUER`, `_JWKS_URI`, `_RESOURCE`, `_DEFAULT_SITES`.
- `GATEWAY_OPENAI_CHALLENGE_TOKEN`.
- `TOOL_QUOTAS`, `GATEWAY_POLICY`, `POLICY_FILE`, `SHADOW_POLICY`, `GEO_MAP`, `GATEWAY_ADMIN_TOKEN`, `SITE_LIFECYCLE`.

**[verified]**

### 5.2 Authentication

`src/middleware/auth.js`:

- Extracts `Authorization: Bearer`.
- Resolves static keys timing-safely across current and previous maps.
- Falls back to OAuth JWT validation when configured and the token looks like a JWT.
- Attaches `req.gatewayKeyId`, `req.gatewaySites`, `req.gatewayClaims`, `req.gatewayScopes`.
- Fails closed when a key resolves to no configured site.
- OAuth subject becomes `oauth:<sub>`; site bindings come from `site:<slug>` scopes or `GATEWAY_OAUTH_DEFAULT_SITES`.

**[verified]**

### 5.3 Policy

`src/policy/evaluator.js`:

- First-match-wins, default allow when no policy exists, deny-default once rules exist.
- Conditions: `tool` glob, `site`, `key`, `time.window` (tz/days/start/end), `geo.country`, `claims` (all named claims must match at least one value; missing claim never matches), `scopes` (all required).
- Input shape mirrors Rego for a future OPA/WASM swap.

`src/routes/mcp.js` builds the policy input with the **unprefixed** tool name and the site slug, plus key/time/country/claims/scopes. `tools/list` filters out tools the policy denies for that key. **[verified]**

### 5.4 Tool naming

`src/utils/namespacer.js`:

- Names are `<site-slug>_<tool>` (underscore).
- The separator is `_` because the MCP tool-name grammar is `^[a-zA-Z0-9_-]{1,64}$`; dots are not permitted.
- Legacy dot-prefixed names are still accepted on `tools/call` for pre-0.2.1 clients.
- `splitToolName` uses the longest configured slug to avoid `demo2_x` parsing as `demo` + `2_x`.

**[verified]**

### 5.5 Composition and deployment

`src/index.js`:

- Helmet, trace middleware, request logger, global limiter.
- OAuth well-known routes, challenge route, static assets, landing, health, admin.
- `GET /mcp` public discovery; `POST /mcp` behind auth + MCP limiter.
- `TRUST_PROXY=1` enables Express trust proxy for Cloudways NGINX.
- JSON body limit 1 MB by default.

`package.json`: Node `>=22.12.0`; runtime dependencies are Express, helmet, cors, express-rate-limit; zero-added-deps stance. **[verified]**

### 5.6 Live verification (2026-12-14)

A read-only check against the production public gateway, using the published demo key:

```text
GET https://mcp.nvoos.pro/health
→ {"status":"ok","service":"design-mcp-gateway","version":"0.3.4","sites":{"demo":"ok"}}

tools/list → demo_get_environment_status   readOnlyHint: true,  openWorldHint: false
tools/list → demo_deep_research            readOnlyHint: false, openWorldHint: true
```

Findings:

1. **The public plane is healthy and unchanged** at gateway `0.3.4`.
2. **`demo_deep_research` is not read-only.** A “read-only pilot” must grant only `nvoos/tools/demo_get_environment_status`; `demo_*` would include a side-effecting tool.
3. **Tool-name preflight passes** with the `nvoos_` prefix: `nvoos_demo_get_environment_status` is 33 characters and `nvoos_demo_deep_research` is 24, both within the 64-character MCP grammar.
4. **The gateway’s `gatewayKeyId` is the raw configured key**, not a separate label. A policy rule with a `key` condition therefore duplicates the secret into `GATEWAY_POLICY`. The pilot must use the upstream Fleet Operator allowlist and the Aperture grant, not a per-key policy rule. A non-secret key-label feature is a future hardening item.

### 5.7 Existing gateway proposals

- Proposal 055 defines the public aggregating proxy and explicitly defers OAuth.
- Proposal 094 defines the policy engine (tool/site/key/time/geo, later claims/scopes).
- Proposal 099 adds OAuth 2.1 / Auth0 and records the live ChatGPT connector.
- The gateway skill records the live fleet, demo key, mirror, Velocity deploy, OAuth tenant, and the recurring upstream-401 playbook.

**[verified]**

### 5.8 Aperture pilot evidence (2026-12-14)

The Phase 0 handshake was executed against a live Aperture instance on tailnet
`nvdigitalsolutions.github` (`tail029f03.ts.net`), node `aperture`
(`100.122.157.3`, `1.107.0-Aperture-v0.0.93`).

**Aperture's URL inspection found the gateway's full OAuth surface.** `POST
/api/connectors/inspect` on `https://mcp.nvoos.pro/mcp` reported:

- HTTP `401` with `WWW-Authenticate: bearer`.
- Protected-resource metadata found via the challenge.
- Authorization-server metadata found; **PKCE S256 supported**.
- **Dynamic Client Registration is offered**; Aperture recommends
  `OAuth2 dynamic registration (DCR)` and would register its own client on
  first user connect.

This contradicts the earlier assumption that the gateway has no DCR server.
The Phase 0 pilot nevertheless kept the shared `bearer_token` connector (D-4)
so that transport, grants and tool filtering were validated one variable at a
time. DCR-based per-user identity is the Phase 2 upgrade and must be priced
against its AS-side effects (client registration records, consent flow).

**Handshake blocker: legacy standalone SSE.** A first save produced
`TOOLS: None`. Diagnosis:

```text
GET /mcp  Accept: text/event-stream
→ HTTP 200, Content-Type: application/json
   {"name":"NV oOS Gateway","version":"0.3.4","protocolVersion":"2026-07-28",...}

POST /mcp initialize {"protocolVersion":"2025-11-25"}
→ result.protocolVersion = "2024-11-05"
```

The gateway answers `GET /mcp` with its JSON discovery document, not an SSE
stream, and downgrades `2025-11-25` to `2024-11-05`. Aperture therefore takes
the legacy path and waits on a standalone server event stream that never
arrives. Enabling the per-connector Advanced option **“Disable standalone
server event stream (older MCP versions)”** (`disable_standalone_sse: true`)
resolved it: `TOOLS(1/2)` appeared immediately, and the connector reported
`Ready`.

**Both gaps are fixed in gateway `0.3.5`** (`fix/mcp-gateway-protocol-compat`):
`SUPPORTED_PROTOCOL_VERSIONS` now includes `2025-11-25`, and a `GET /mcp` that
accepts `text/event-stream` returns `405` per the Streamable HTTP transport.
The connector toggle above remains safe to leave on but is no longer required.
A new JS test covers the negotiation case and the GET content negotiation; a
PHP test covers the mirrored plugin negotiation.

**Grant-scoped tool surface verified.** Aperture discovered two gateway tools
but the chat surface exposed only one:

- Connector page: `TOOLS(1/2)` — `demo_get_environment_status`,
  `demo_deep_research`.
- Chat tool dialog: `nvoos 1/1`, sole entry “Nvoos Demo Get Environment
  Status”. `demo_deep_research` is absent from the model's tool list.

**End-to-end read-only call succeeded.** Aperture Chat (`Aperture-Chat/1.0`,
`nvdigitalsolutions@github`) called `demo_get_environment_status` and returned
live data:

```text
WordPress 7.2 · PHP 8.2.36 · https://nvoos.pro
```

**Attribution and retention.** Admin → Logs showed
`nvdigitalsolutions · Aperture-Chat/1.0 · 5 requests · 2 tool uses`. Retention
was set to **Zero retention** with both `Captures` and `Tool use data` in the
purge set; Aperture purged the five pilot captures and now reports “Sensitive
data is never written to disk.” **No hooks were configured**, so nothing
forwards request payloads.

**Grant configuration that shipped in the pilot.**

| Source | Role | Models | Connectors |
|---|---|---|---|
| `everyone` | user | all models | `label:system` |
| `nvdigitalsolutions@github` | admin | — | `nvoos/tools/demo_get_environment_status` |

The dangerous `everyone → admin` default was deleted after the owner-scoped
admin grant was in place (Aperture refuses a save that removes the saving
user's admin, so ordering matters). No `Tailnet` or `TailnetSSH` connector
appears in any grant.

**Operational note.** Saving Aperture config restarted the node twice during
the pilot; the admin API returned `502 Could not reach
http://aperture.tail029f03.ts.net … context deadline exceeded` and recovered
within ~30 s. Treat a 502 immediately after a config write as a restart, not a
connector failure.

**[verified]**

---

## 6. Compatibility Matrix

| Area | Gateway behaviour | Aperture behaviour | Risk | Resolution |
|---|---|---|---|---|
| Transport | Stateless `2026-07-28` JSON-RPC over Streamable HTTP; `GET /mcp` returns a JSON discovery document even for `Accept: text/event-stream`; `initialize` with `2025-11-25` downgrades to `2024-11-05`. | `/v1/mcp` prefers the legacy standalone SSE stream for protocol `2025-11-25` and earlier, and stalls when the server answers with JSON. | **High** (verified) | Set the per-connector Advanced option `disable_standalone_sse: true`. Gateway follow-up: accept `2025-11-25` in the 2025-era fallback instead of downgrading to `2024-11-05`, and return SSE or `405` for `GET /mcp` with `Accept: text/event-stream`. |
| Client auth | Static keys or audience-bound OAuth JWTs. | Tailscale identity via `whois`; no bearer header on tailnet calls. | Low (different domains) | Aperture connector uses a gateway `bearer_token`. |
| Tool naming | `<site>_<tool>`; legacy dot accepted. | `<connectorID>_<tool>`; strips prefix on forward. | Low | Use short connector ID `nvoos`; preflight total length ≤ 64. |
| Tool listing | Fans out to bound sites; per-site degradation in `_meta`. | Polls shared-credential connectors every few seconds; removes tools when upstream is unreachable. | **Medium** (load) | Pilot key bound to one site; monitor; consider cache only if expanded. |
| Tool calls | Reverse-maps prefix; forwards to owning site; policy/quota before dispatch. | Retries once on connection error. | Low | Ensure tool idempotency where retries matter. |
| Response size | Node/Express default; no explicit cap. | 50 MB HTTP connector cap; MCP responses pass through. | Low | Not relevant to typical tool results. |
| Identity | Key-level principal; OAuth subject; claims. | Per-user/tag identity; not forwarded by default. | **High** (attribution gap) | Per-user policy in Aperture; Phase 3 Serve for direct tailnet traffic. |
| Authorization | RFC 9728 metadata via `WWW-Authenticate`; AS metadata advertises PKCE S256 **and DCR** (verified by Aperture Inspect). | No public OAuth resource metadata; clients use tailnet identity. | Low (separate planes) | Do not point public clients at Aperture. Phase 2 may adopt DCR for per-user gateway identity. |
| Credential model | Fleet Operator `op_` tokens upstream, never exposed. | Holds connector credentials; strips client auth on HTTP proxy. | Low | Dedicated gateway key; rotate; upstream allowlist. |
| Retention | Gateway logs request metadata; no payload capture by default. | Captures payloads under retention policy. | **High** | Zero retention; review hooks/exporters; OQ-4. |
| Deployment | Cloudways Velocity; mirror repo; env-only. | Tailscale-hosted instance on the tailnet; admin dashboard. | Low | Aperture is additive; no Velocity change. |

---

## 7. Threat Model Notes

### 7.1 What Tailscale protects

- Node-to-node traffic is WireGuard-encrypted; the control plane distributes public keys and does not hold node private keys. **[verified]**
- Access is identity-aware: grants decide who can reach what. **[verified]**

### 7.2 What Tailscale does not protect

- Traffic outside the tailnet. Tailscale explicitly says it does not protect devices from other traffic. **[verified]**
- A service that listens on a public interface. Identity headers are only trustworthy when the service is loopback-bound behind Serve. **[verified]**
- A compromised user device or a malicious insider with admin rights. Aperture's lethal-trifecta post is explicit that the pattern prevents external exploitation, not a malicious admin. **[verified]**

### 7.3 What Aperture protects

- Central credential custody: agents no longer hold provider/connector keys. **[verified]**
- Per-user/tag grants and device-posture predicates. **[verified]**
- Audit/usage attribution and session capture (subject to retention). **[verified]**
- Hook-based allow/block/modify at request and response stages. **[verified]**

### 7.4 What Aperture does not protect

- The upstream gateway's own auth and policy. Aperture's grant is not a substitute for the gateway's key binding or upstream Fleet Operator allowlist. **[inferred]**
- Public clients. Aperture is not a public OAuth resource server. **[inferred]**
- Payload confidentiality from the Aperture data plane unless retention is zero and hooks/exporters are controlled. **[inferred]**

### 7.5 The identity chain, step by step

| Path | Identity seen at Aperture | Identity seen at gateway | Available per-user policy |
|---|---|---|---|
| User device → Aperture → public gateway | Tailscale login/tags | Shared gateway key | Aperture only |
| User device → Serve → private gateway | n/a (Serve is the proxy) | `Tailscale-User-Login` (user devices only) | Gateway claims + policy |
| Tagged node → Serve → private gateway | n/a | No user header; app-capability header possible | Gateway claims from app capabilities, if configured |
| Aperture → private site (direct connector) | Aperture node identity | n/a (site sees Aperture) | Aperture only |

This table is the core reason for D-3 and D-5. **[inferred from verified primitives]**

---

## 8. Industry Patterns

- **MCP aggregation is gateway-owned.** The MCP spec does not define aggregation; prefixes are the common collision-avoidance strategy (AgentGateway, mcp-proxy, Gravitee; already documented in Proposal 055). Aperture follows the same pattern. **[verified via repo + Aperture docs]**
- **AI gateways split into two classes.** Public, multi-tenant MCP gateways (directory-facing, OAuth/key auth) and private, identity-aware AI gateways (tailnet/SSO, credential vault, posture). Aperture is squarely the second. The NV oOS gateway is the first. Composing them is architecturally normal; replacing one with the other is not. **[inferred]**
- **Zero-trust guidance favours per-request identity and least privilege** (NIST SP 800-207). Tailscale grants + Aperture labels/posture + gateway policy form three layers of the same principle. **[inferred]**
- **The lethal trifecta is now an operational design pattern**, not just a warning: label data sensitivity, mark device egress posture, and let the gateway deny the combination. Aperture documents this pattern directly. **[verified]**
- **DCR is on a deprecation path in MCP `2026-07-28`.** Public connector work should plan for CIMD, but that is orthogonal to this private-plane proposal. **[verified]**

---

## 9. Source Ledger

| # | Source | URL | Date / validation | Used for |
|---|---|---|---|---|
| S1 | Tailscale Aperture product page | https://aperture.tailscale.com/ | Accessed 2026-12-14 | Positioning |
| S2 | Aperture GA announcement | https://tailscale.com/blog/aperture-ga | 2026-08-26 | GA features, tokens, Tailnet/TailnetSSH, Projects |
| S3 | How Tailscale mitigates the lethal trifecta | https://tailscale.com/blog/aperture-lethal-trifecta | 2026-08-06 | Labels, posture, grants example |
| S4 | Aperture MCP server proxying | https://tailscale.com/docs/aperture/mcp-server | Validated 2026-09-29 | Aggregation, prefixing, grants, transports, limitations |
| S5 | Aperture connectors (hub) | https://tailscale.com/docs/aperture/connectors | Validated 2026-09-29 | Connector model |
| S6 | Aperture connectors reference | https://tailscale.com/docs/aperture/connectors/reference | Validated 2026-10-09 | Fields, IDs, labels, statuses, auth, proxy limits |
| S7 | Kinds of connector | https://tailscale.com/docs/aperture/connectors/kinds-of-connector | Validated 2026-09-29 | Built-in vs custom, `send_caller_identity` tailnet requirement |
| S8 | How connectors work | https://tailscale.com/docs/aperture/connectors/how-connectors-work | Validated 2026-10-09 | Auth model, polling, grant categories, HTTP limits |
| S9 | Set up an authenticated MCP connector | https://tailscale.com/docs/aperture/connectors/set-up-authenticated-mcp-connector | Validated 2026-09-29 | Bearer/client-credentials config; session walkthrough |
| S10 | Aperture configuration reference | https://tailscale.com/docs/aperture/configuration | Validated 2026-11-25 | Grants, quotas, hooks, retention, connector auth, flags |
| S11 | Get started with Aperture | https://tailscale.com/docs/aperture/get-started | Accessed 2026-12-14 | Tailnet reachability, admin URL |
| S12 | How Aperture works | https://tailscale.com/docs/aperture/how-aperture-works | Validated 2026-11-10 | Identity via remote IP, tagged identity, telemetry |
| S13 | Tailscale identity | https://tailscale.com/docs/concepts/tailscale-identity | Validated 2026-02-11 | User/node identity, tags, `tsidp`, `tsnet` |
| S14 | Tailscale Serve | https://tailscale.com/docs/features/tailscale-serve | Validated 2026-01-20 | Identity headers, stripping, tagged-device gap, loopback guidance |
| S15 | Tailscale Funnel | https://tailscale.com/docs/features/tailscale-funnel | Validated 2026-01-20 | Public exposure, no identity headers, limits |
| S16 | `tsidp` | https://tailscale.com/docs/features/tsidp | Validated 2026-03-10 | OIDC/OAuth, whois, MCP endpoints, experimental status |
| S17 | Best practices to secure your tailnet | https://tailscale.com/docs/reference/best-practices/security | Validated 2026-01-20 | Tags, groups, posture, device approval, GitOps, logging |
| S18 | Tailscale pricing | https://tailscale.com/pricing | Accessed 2026-12-14 | Seat pricing, tagged resources, ephemeral minutes, Aperture extension |
| S19 | MCP `2026-07-28` Authorization | https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization | Accessed 2026-12-14 | RFC 9728/8707/9068, audience, CIMD/DCR, scopes |
| S20 | MCP `2026-07-28` Security Best Practices | https://modelcontextprotocol.io/specification/2026-07-28/basic/security_best_practices | Accessed 2026-12-14 | Confused deputy, token passthrough, SSRF, state handles, scope minimisation |
| S21 | Repository: `addons/mcp-gateway/src/utils/config.js` | local | Inspected 2026-12-14 | Env contract |
| S22 | Repository: `addons/mcp-gateway/src/middleware/auth.js` | local | Inspected 2026-12-14 | Key/OAuth auth, claims |
| S23 | Repository: `addons/mcp-gateway/src/policy/evaluator.js` | local | Inspected 2026-12-14 | Policy grammar |
| S24 | Repository: `addons/mcp-gateway/src/routes/mcp.js` | local | Inspected 2026-12-14 | Policy input, list filtering, prefix dispatch |
| S25 | Repository: `addons/mcp-gateway/src/utils/namespacer.js` | local | Inspected 2026-12-14 | Tool-name grammar, underscore prefix |
| S26 | Repository: `addons/mcp-gateway/src/index.js` | local | Inspected 2026-12-14 | Route composition, trust proxy |
| S27 | Repository proposals 055, 094, 099 | local | Read 2026-12-14 | Gateway history and invariants |

**Dead ends / corrections**

- `https://tailscale.com/docs/features/funnel` returns 404; the correct path is `/docs/features/tailscale-funnel`.
- `https://tailscale.com/docs/aperture/grants` returns 404; grant syntax is documented in S6/S10.
- Aperture's `send_caller_identity` behaviour is referenced in S7 but not fully specified in the public configuration reference; the `connector_identity_headers` flag is listed as private in S10. Treat the feature as unavailable for design purposes.
- No live Aperture instance was provisioned; all runtime compatibility claims are **[open]** and belong in Phase 0.

---

## 10. What Would Change the Recommendation

| Change | Effect on the proposal |
|---|---|
| Tailscale makes `send_caller_identity` / connector identity headers generally available | Phase 3 becomes simpler: Aperture could forward the caller's identity to a tailnet-hosted gateway, closing the attribution gap without Serve-only traffic. |
| Aperture adds a public OAuth resource-server mode (RFC 9728 + CIMD) | The two planes could converge for some clients; revisit the “Aperture cannot serve public clients” assumption. |
| Aperture adds a per-user gateway OAuth passthrough that preserves audience | The gateway could see per-user tokens; but token passthrough remains forbidden by MCP, so this would need a token-exchange design, not passthrough. |
| The gateway gains its own device-posture signal | The lethal-trifecta argument weakens; Aperture becomes primarily a credential vault and aggregator. |
| No private-site or per-user requirement materialises | Stop after Phase 1. The pilot still removes keys from agent configs and proves the pattern. |
| Aperture pricing or data-processing terms are unacceptable | Use Tailscale Serve + a private gateway replica without Aperture; lose aggregation/grants, keep identity and private transport. |
| MCP CIMD becomes mandatory for public connectors and Auth0 lags | A separate public-plane migration; does not affect this private-plane proposal. |
| Aperture's documented session-based MCP client cannot interop with the gateway's stateless surface | Stop the pilot at Phase 0; revisit when Aperture supports `2026-07-28` natively. |

---

## 11. Open Questions After Research

| # | Question | Why it remains open | Owner |
|---|---|---|---|
| RQ-1 | Does Aperture's MCP client complete a `2026-07-28` stateless handshake with the gateway? | Documentation shows a session-based `2025-06-18` walkthrough; auto-detection is claimed but untested against this server. | Phase 0 |
| RQ-2 | What is the exact `send_caller_identity` header contract? | Not publicly specified; gated behind a private flag. | Tailscale / future |
| RQ-3 | Does Aperture enforce or truncate tool names beyond 64 characters after prefixing? | Not documented; the gateway's grammar caps at 64. | Phase 0 preflight |
| RQ-4 | What is Aperture's business pricing and data-processing agreement? | Pricing page points to sales; retention/subprocessor terms need review. | Owner / legal |
| RQ-5 | Can Aperture's polling interval be tuned? | Docs say “every few seconds”; no configuration field is documented. | Phase 0/1 |
| RQ-6 | Does Aperture's CLI bridge / `ts-unplug` meet the device-management standard? | Each bridge is a tailnet device; attribution depends on one per person. | Phase 1 |
| RQ-7 | Can the tailnet policy file be GitOps-managed with tests in this estate? | Best practice, but current ownership is undocumented. | Phase 1 |
