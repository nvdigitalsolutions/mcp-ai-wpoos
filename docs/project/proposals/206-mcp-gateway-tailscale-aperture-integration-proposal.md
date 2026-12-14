# Proposal 206 — Tailscale / Aperture Integration for the MCP Gateway

**Status:** 🔮 PENDING — decision required (§11). Phase 0–1 artifacts prepared 2026-12-14; Tailscale/Aperture owner actions pending.
**Date:** 2026-12-14
**Estimated effort:** 10–16 dev-days across five phases (§8). **Only Phases 0–1 are recommended for approval now** (3–5 dev-days).
**Priority:** MEDIUM — a security-posture and private-plane capability, not a blocker for the public gateway.
**Author:** NV oOS coding agent (Zed)
**Relates to:** 015 (MCP `2026-07-28`) · 041 (MCP Apps / Remote Sites) · 055 (MCP Gateway) · 061 (MCP Registry publishing) · 094 (gateway policy governance) · 099 (ChatGPT OAuth 2.1 connector) · 101 (ChatGPT plugin directory) · 149 (identity-provider decision) · 156 (identity decision) · 159 (machine-principal decision)
**Skills:** `mcp-ai-wpoos-gateway-ops` · `mcp-ai-wpoos-git-ops`
**Research ledger:** [`206-mcp-gateway-tailscale-aperture-integration-research.md`](./206-mcp-gateway-tailscale-aperture-integration-research.md)
**Implementation plan:** [`206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md`](./206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **Tailscale/Aperture is a second, private plane — not a replacement for the public gateway.** | `https://mcp.nvoos.pro` keeps its current architecture, auth, listings, and deploy path. The private plane is additive. |
| D-2 | **The public edge does not depend on Tailscale.** Static keys and OAuth 2.1/RFC 9728 remain authoritative for ChatGPT, Claude, directory scans, and direct API clients. | A Tailscale or Aperture outage cannot take down the public MCP surface. |
| D-3 | **Aperture is the identity and policy boundary for traffic that flows through it.** The gateway does not pretend to recover end-user identity behind Aperture. | Per-user grants live in Aperture. The gateway sees one shared gateway key per Aperture connector. |
| D-4 | **Phase 1 connects Aperture to the gateway as a shared-credential MCP connector using a dedicated gateway API key.** | No new OAuth client type, no token passthrough, no gateway code change required for the pilot. The gateway's AS metadata does advertise DCR (confirmed live in Phase 0), so per-user OAuth is available; it is deferred to Phase 2 rather than mixed into the pilot. |
| D-5 | **Direct tailnet agents may reach a private gateway replica through `tailscale serve`; identity headers are trusted only on a loopback-bound listener with per-request loopback checks and header stripping.** | A new opt-in middleware (§5.4), default off. The public listener never trusts `Tailscale-*` headers. |
| D-6 | **No Tailscale Funnel for Aperture or for the private gateway.** | Funnel is public, carries no identity headers, has bandwidth limits, and would put an AI gateway on the open internet. Rejected explicitly. |
| D-7 | **Tool-name double-prefixing is accepted in v1.** Aperture exposes `nvoos_<site>_<tool>` for connector ID `nvoos`. | Zero gateway changes for the pilot. A per-key/global prefix mode is an optional Phase 2 item only if pilots prove it intolerable. |
| D-8 | **`tsidp` is an evaluation, not a commitment.** Auth0 remains the public authorization server. | Phase 4 is a time-boxed spike with a written go/no-go; no public-flow migration. |
| D-9 | **The Aperture `Tailnet` and `TailnetSSH` built-in connectors are denied to all NV oOS users by default.** | Node provisioning and SSH are infrastructure-control capabilities; break-glass only, separately granted and audited. |
| D-10 | **Phases 3–4 are gated on a named private-site requirement and a data-processing decision.** | No private gateway replica, no `tsidp`, and no private-site migration until OQ-1 and OQ-4 are answered. |
| D-11 | **Build only the identity/aggregation glue; do not build an identity provider, device-posture engine, mesh, or secret vault.** | The gateway gains a small trusted-identity middleware and a private deploy recipe. Identity, posture, and credential custody are adopted. |
| D-12 | **Aperture is optional.** The minimum viable private plane is Tailscale Serve in front of a private gateway replica; Aperture is adopted only when multi-user grants, credential custody, or LLM governance justify it. | Prevents a default Aperture dependency for a small operator group. |
| D-13 | **The pilot connector sets `disable_standalone_sse: true` until the gateway speaks `2025-11-25` and handles `GET /mcp` with `Accept: text/event-stream` correctly.** | Verified in Phase 0, then fixed in gateway `0.3.5`: the negotiated list includes `2025-11-25` and an SSE `GET /mcp` returns `405`. The connector toggle is now optional. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | **Is there a named private-site or per-user-attribution requirement in the next quarter?** | If no, approve Phases 0–1 only and stop. The pilot still proves the pattern cheaply. | Phase 3 |
| OQ-2 | Which users/groups need private access, and to which sites/tools? | Start with `group:nvoos-ops` and the `demo` site, read-only. | Phase 1 |
| OQ-3 | Is there budget for Tailscale seats plus an Aperture platform-extension quote? | Budget Standard seats for the pilot; request an Aperture quote before Phase 1. | Phase 1 |
| OQ-4 | May MCP request/response payloads transit Aperture (a data plane that terminates TLS), or must private traffic stay on a direct WireGuard path? | If payloads may not transit Aperture, skip Aperture for sensitive sites and use the Phase 3 private gateway replica only. | Phase 3 |
| OQ-5 | Who owns the tailnet policy file, and is it GitOps-managed with tests? | Yes — GitOps + ACL tests before the first production grant. | Phase 1 |
| OQ-6 | Is Tailnet Lock enabled, and who signs new nodes? | Enable it; document the signing custodian before adding Aperture/private-gateway nodes. | Phase 1 |
| OQ-7 | Is the public ChatGPT flow's DCR → CIMD migration in scope? | No — track separately. MCP `2026-07-28` deprecates DCR; this proposal does not change the public AS. | — |
| OQ-8 | **Do private consumers include people or clients on unmanaged devices?** | If yes, gate a separate private hostname with **Cloudflare Access**; if machines only, Tailscale Serve is sufficient. | Phase 3 |

---

## 1. Executive Summary

The question that produced this proposal was: *would it make sense to integrate Tailscale into the MCP gateway?*

**Yes — but as a private, identity-aware plane beside the public gateway, not as its authentication layer and not as its replacement.** Tailscale Aperture is an AI gateway that aggregates MCP servers and HTTP APIs behind a single `/v1/mcp` endpoint and authenticates every request from the caller's Tailscale identity. That is a genuinely different product from `mcp.nvoos.pro`, which is a public, multi-tenant, key- and OAuth-authenticated aggregating proxy for NV oOS sites. The two overlap in “MCP proxy” and diverge in every other property that matters: audience, identity source, tenancy model, deployment, and directory presence.

The recommendation is therefore a **two-plane architecture**:

1. **Public plane (unchanged).** `https://mcp.nvoos.pro` continues to serve ChatGPT, Claude, directory scans, and direct clients with static keys and OAuth 2.1 / RFC 9728. Nothing in this proposal changes its tool names, auth, listings, or Cloudways Velocity deploy.
2. **Private plane (new, optional).** Aperture becomes the front door for operator and internal-agent traffic on the tailnet. It holds the gateway key, applies deny-by-default grants by user/group/tag, adds device-posture conditions, and gives one audited place for MCP tool access. A small private gateway replica, reachable only through `tailscale serve`, covers sites that must never be publicly reachable and provides per-user attribution at the gateway.

The build-versus-adopt answer is not symmetrical. **Build the glue; adopt the identity plane; do not build an identity provider.** §4.2 scores every gap individually. The short version: Tailscale is the right place to buy user/device identity and private transport; Aperture is the right place to buy per-user MCP grants, credential custody, and LLM governance *if those are actually required*; the gateway is the right place to keep the public contract and to add the small amount of trusted-identity glue that makes a private replica useful.

The integration is deliberately asymmetric. Aperture can front the public gateway with a bearer-token connector and **zero gateway code changes**. The reverse — the gateway treating Aperture as an identity provider — is neither possible nor desirable with the current primitives: Aperture's MCP clients authenticate with Tailscale identity, not OAuth, and Aperture's caller-identity forwarding option is gated behind a private feature flag. Designing around that would create a second identity system inside the gateway for no gain.

The security value is real but bounded. Aperture supplies the pieces the gateway lacks: cryptographic device/user identity, deny-by-default tool grants, labels for data-sensitivity grouping, device-posture predicates, and a single credential vault so agents stop holding gateway keys. It does **not** replace the gateway's public OAuth surface, its per-site fan-out, its Fleet Operator upstream model, or its directory listings. It also introduces a new data plane that sees MCP payloads, a new vendor dependency, and a new place to misconfigure grants. The proposal treats those as first-class risks, not footnotes.

**Recommendation:** approve Phases 0–1 (a 3–5 day pilot: one tailnet, one Aperture instance, one read-only gateway key, `demo` only). Defer Phases 2–4 until a concrete private-site or per-user-attribution requirement exists.

---

## 2. Problem Statement

### 2.1 The public gateway is deliberately one principal per key

The gateway's auth model is correct for its audience. `GATEWAY_PUBLIC_KEYS` maps a key to site slugs; OAuth tokens map `site:<slug>` scopes to the same bindings; the policy evaluator can match tool, site, key, time, country, claims, and scopes. What it cannot do is tell **which human or device** is behind a static key, or whether that device is healthy. Every operator using the same key is the same principal in the audit log.

That is acceptable for a public, directory-listed service. It is a poor fit for internal operators who already have a Tailscale identity and a managed device.

### 2.2 Internal and private sites have only two bad options today

A site whose `/wp-json/mcp-ai/v1/mcp` endpoint must not be public can either:

- be exposed publicly so the gateway can reach it, inheriting the public attack surface and the Fleet Operator token's blast radius; or
- stay unreachable, so it has no MCP surface at all.

There is no private transport tier between “public HTTPS” and “nothing”.

### 2.3 Agents still hold gateway keys

The gateway's security posture improves every year, but the client-side secret distribution problem remains: an agent configuration contains a bearer key. Aperture's core proposition is to remove that key from the agent and hold it in one gateway that authenticates callers by tailnet identity. That is a direct fit for operator laptops and internal agent harnesses.

### 2.4 The lethal trifecta is only partly addressed

The gateway's policy engine can deny tools by name, site, time, country, claim, and scope. It has no device-trust signal. An agent on an unmanaged laptop with unrestricted egress and a prompt-injected web page is indistinguishable from a managed laptop on a restricted network. Tailscale device posture and Aperture's label/posture grants add exactly that missing dimension.

### 2.5 What Aperture is not

Aperture is not a public MCP directory endpoint. Its clients are tailnet devices (or devices running its CLI bridge / `ts-unplug`), and it authenticates them with Tailscale identity rather than OAuth discovery. It cannot serve ChatGPT's connector, a directory scanner, or an anonymous internet client. Replacing `mcp.nvoos.pro` with Aperture would delete the public product, not secure it.

---

## 3. What Tailscale and Aperture Actually Provide (verified)

Research performed 2026-12-14. Full source ledger and evidence labels are in the research document. The facts that drive the design:

| Capability | Verified behaviour | Consequence for this proposal |
|---|---|---|
| Aperture MCP aggregation | Aperture acts as an MCP server to clients at `/v1/mcp` and as an MCP client to remote servers. Tools are prefixed `<connectorID>_<tool>`; resources use `<connectorID>-<uri>`. Transport auto-detection covers Streamable HTTP and legacy SSE. | It can front `https://mcp.nvoos.pro/mcp` with a bearer-token connector. Tool names become `nvoos_<site>_<tool>`. |
| Aperture inbound identity | Every request is resolved by querying Tailscale with the remote IP; the result is the user's login name, a stable device ID, and tags. Tagged devices get a synthetic identity such as `tag:api,tag:prod`. No user and no tags = denied. | Aperture is a genuine identity boundary. The gateway cannot see the end user behind it. |
| Aperture grants | Deny-by-default. Grants match `src` (user, group, tag, `*`) and connector FQN patterns (`connectorID/category/resource` or `label:<name>`). Checks run at list and invocation time. | Per-user and per-tool policy belongs in Aperture. Labels are the right unit for data-sensitivity grouping. |
| Aperture connector auth | `bearer_token`, `api_key`, `basic`, `oauth2_client_credentials`, `oauth2_authorization_code`, `oauth2_dcr`. Shared credentials are shared by every granted user; per-user OAuth is isolated per user. | Use `bearer_token` with a dedicated gateway key for Phase 1. The gateway's AS *does* advertise DCR and the Aperture Inspect tool recommends it (verified live), so `oauth2_dcr` per-user identity is a real Phase 2 option; it was deliberately not mixed into the transport pilot. |
| Aperture caller identity forwarding | `send_caller_identity` exists but requires a tailnet upstream; the corresponding `connector_identity_headers` flag is **private** (not self-service) at the time of research. | Do not design on it. The gateway must not assume it can recover the Aperture caller's identity. |
| Aperture data handling | Request/response capture is on by default up to a one-year retention default; zero retention is configurable (`duration: "0"`, `require_export: false`, optionally `purge: ["captures","tools"]`). | Aperture is a data plane that terminates TLS and can see payloads. OQ-4 and zero retention are mandatory pilot tasks. |
| Aperture deployment | Sign-up creates an Aperture instance reachable at `http://<aperture-hostname>` on the tailnet. Aperture can also be used standalone without Tailscale. | The integration's value depends on using it with the tailnet. The instance is a new operational dependency. |
| Tailscale identity | User identity is delegated to an OIDC IdP; node identity is a WireGuard key pair. Tagged devices are owned by tags, not users. `tailscale serve` adds `Tailscale-User-Login`, `Tailscale-User-Name`, `Tailscale-User-Profile-Pic`, strips inbound `Tailscale-*` headers, and does **not** populate user headers for tagged devices. Funnel does not add identity headers at all. | Phase 3 works only for direct user-device traffic through Serve. Aperture-fronted traffic has no user headers. Never trust headers on a public listener. |
| Tailscale `tsidp` | Lightweight OIDC/OAuth server using tailnet `whois` identity; supports MCP authorization endpoints and DCR; explicitly experimental. | A possible private-plane AS, but not a public replacement for Auth0. Phase 4 only. |
| Pricing | Personal free up to 6 users; Standard $8/user/month; Premium $18/user/month. 50 tagged resources included, then $1/resource/month. Aperture is a separately sold platform extension; bring-your-own-key on non-personal plans goes through sales. | Pilot cost is small; production cost needs a quote. See §7. |

---

## 4. Options Considered

| Option | What it means | Verdict |
|---|---|---|
| **A. Do nothing** | Keep the public gateway as the only MCP surface. | Loses private-site reachability, per-user attribution, device posture, and central key custody. Acceptable only if none of those is required. |
| **B. Replace the gateway with Aperture** | Point all clients at Aperture. | **Rejected.** Aperture cannot serve public OAuth clients, ChatGPT, directory scans, or anonymous internet traffic. It would delete the public product. |
| **C. Put Aperture on Funnel as the public front door** | Expose Aperture to the internet. | **Rejected.** Funnel is public, carries no identity headers, has bandwidth limits, and turns an AI gateway into an internet-facing proxy. It defeats the identity model. |
| **D. Aperture private plane + existing public gateway** | Tailnet users go through Aperture; Aperture holds a gateway key and fronts `mcp.nvoos.pro`; public clients unchanged. | **Recommended for Phase 1.** Zero gateway code change, immediate identity/grants/audit value, easy rollback. |
| **E. Private gateway replica + `tailscale serve`** | Run the same gateway on a tailnet host, bound to loopback, reachable only through Serve; private sites use MagicDNS upstreams. | **Recommended for Phase 3**, gated on a real private-site requirement. Adds per-user attribution and removes public exposure for private sites. |
| **F. `tsidp` as the gateway's AS** | Replace Auth0 for tailnet clients. | **Evaluate only (Phase 4).** Experimental; public ChatGPT/Claude flows must stay on Auth0. |
| **G. Reimplement Aperture's features in the gateway** | Build identity, device posture, connector vault, and grants in Node. | **Rejected.** Duplicates a specialist product, adds a large security-critical surface, and still lacks a device trust signal. |

### 4.1 Why the two planes compose

```mermaid
flowchart TB
    subgraph publicPlane [Public plane — unchanged]
        C1[ChatGPT · Claude · directory clients]
        GW[mcp.nvoos.pro<br/>static keys + OAuth 2.1]
        S1[Public NV oOS sites]
        C1 -->|public HTTPS| GW
        GW -->|op_ tokens| S1
    end

    subgraph privatePlane [Private plane — proposed]
        U[Operator and internal agents<br/>tailnet devices]
        AP[Aperture<br/>tag:aperture]
        PGW[Private gateway replica<br/>tag:mcp-private · loopback]
        S2[Private NV oOS sites<br/>MagicDNS]
        U -->|Tailscale identity| AP
        AP -->|bearer gateway key| GW
        U -->|tailscale serve| PGW
        AP -->|optional direct connector| S2
        PGW -->|op_ tokens over tailnet| S2
    end
```

The public plane keeps its directory-grade contract. The private plane adds identity and posture without mutating the public contract. A failure in either plane does not require the other to change.

### 4.2 Build vs adopt, gap by gap

| Gap | Build it in the gateway? | Adopt a product? | Recommendation |
|---|---|---|---|
| **Tailnet user/device identity** | No. An IdP, device certificates, key exchange, and a mesh are a multi-month security product. | Tailscale | **Adopt Tailscale.** This is the one gap that is unambiguously a buy. |
| **Device posture** (OS, disk encryption, EDR, egress) | No. Requires MDM/EDR integrations and a posture policy engine. | Tailscale device posture | **Adopt only if the lethal-trifecta or BYOD threat is real.** Otherwise defer; the gateway's key-level controls still apply. |
| **Credential custody for agents** | No. A secret manager plus a broker plus rotation is a product. | Aperture connector vault | **Adopt Aperture if agents currently hold gateway keys.** If only a few trusted services hold keys, keep the gateway's per-key model. |
| **MCP aggregation** | Already built. The gateway fans out to sites, namespaces tools, applies policy, quotas, and audit. | Aperture adds a second aggregator | **Do not rebuild.** Use the gateway as the upstream; let Aperture aggregate only when a private user needs tools from several sources in one session. |
| **Per-user tool grants** | Partially: OAuth `sub` + claims + policy can express per-principal rules, but there is no user directory and static keys collapse users into one principal. | Aperture grants | **Adopt Aperture for per-user tool policy.** Keep gateway policy for per-key/service and per-site rules. |
| **Private transport to non-public sites** | No. A mesh and NAT traversal are not gateway features. | Tailscale Serve / subnet routers | **Adopt Tailscale.** Build only the private-replica deploy recipe. |
| **Private site MCP surface** | Already built: the plugin exposes `/mcp`; the gateway proxies it. | — | **Build/deploy a private replica.** No new product, no plugin change. |
| **Approval workflow** | The gateway has `require_approval` but no delivery channel. | No Tailscale/Aperture equivalent for gateway approvals | **Build a small approval channel** (Slack/Telegram/email) only if write tools are exposed. Separate from this proposal. |
| **Admin UX for keys/policies** | Env vars + `/admin` inspection/simulation exist; no full UI. | Aperture admin UI covers Aperture's plane, not the public gateway | **Build only if operational pain is measured.** Do not adopt Aperture solely for its UI. |
| **Public OAuth / directory presence** | Already built and live (Auth0, RFC 9728, registry listings). | — | **Keep.** Do not replace with Aperture. |
| **Audit and telemetry** | Gateway audit sink, trace propagation, quotas. | Aperture usage/session capture | **Keep both, scoped by plane.** Do not merge the audit models in v1. |

**The split in one line:** adopt identity, transport, and (optionally) per-user grants/credential custody; build the trusted-identity middleware, the private replica recipe, policy templates, and (if needed) approval delivery; do not build an IdP, posture engine, mesh, secret vault, or a second public aggregator.

### 4.3 Is the two-plane setup the best one?

The best setup depends on which gap is actually causing pain. The decision tree is deliberately small:

| Situation | Best setup | Why |
|---|---|---|
| Only public clients (ChatGPT, Claude, directories, direct API users) | **Current gateway, unchanged.** | It already has the right auth, aggregation, policy, and listings. Tailscale adds nothing to this audience. |
| A few operators need private access to the existing public tools | **Tailscale Serve + a private gateway replica.** Aperture optional. | Smallest new surface: one tailnet host, one Serve route, no third-party data plane. |
| Several users/agents need per-user tool grants and should not hold gateway keys | **Aperture in front of the existing gateway**, with a dedicated read-only key. | Aperture supplies identity, grants, credential custody, and audit in one place. This is the Phase 1 pilot. |
| Private sites must never be publicly reachable | **Private gateway replica behind Serve**, with MagicDNS upstreams. Aperture optional. | Removes public exposure without changing the plugin contract. |
| Both per-user grants and private sites | **Aperture → private gateway replica → private sites.** | Aperture handles identity/grants; the replica handles private transport and upstream tokens. |
| An agent needs infrastructure control (provision nodes, SSH) | **Do not route it through this stack.** Separate, break-glass, audited access. | `Tailnet`/`TailnetSSH` tools are privilege escalation, not MCP fleet access. |

**Recommendation:** the two-plane architecture is the best fit for this estate because it preserves the public product while adding the private capability. But **Aperture is not mandatory for the private plane**. If the pilot shows that a small operator group can live with a private gateway replica behind Serve, skip Aperture and keep the smaller surface. Adopt Aperture when at least two of these are true: (a) more than a handful of users/agents need access, (b) agents must stop holding gateway keys, (c) per-user tool grants or device posture are required, (d) LLM governance is also in scope.

---

## 5. Proposed Design

### 5.1 Topology and trust boundaries

There are **three trust boundaries**, and they must not be conflated:

1. **Tailnet boundary** — WireGuard, node identity, ACL/grants. Tailscale's control plane distributes keys; it does not decrypt node-to-node traffic.
2. **Aperture boundary** — an application gateway that terminates TLS, authenticates the caller by Tailscale identity, applies grants, and sees MCP request/response payloads (subject to retention settings).
3. **Gateway boundary** — the existing MCP authorization and policy layer. For Aperture traffic it sees a shared gateway key, not an end user. For direct Serve traffic it can optionally see a verified Tailscale login.

The design deliberately keeps the Aperture boundary authoritative for Aperture traffic. Any attempt to re-derive the end user at the gateway would require a signed assertion channel that Aperture does not expose on a self-service basis today.

### 5.2 Phase 1 — Aperture fronts the public gateway (no gateway changes)

**Aperture connector configuration (pilot):**

```json
{
  "connectors": {
    "servers": {
      "nvoos": {
        "protocol": "mcp",
        "url": "https://mcp.nvoos.pro/mcp",
        "description": "NV oOS fleet MCP gateway (private pilot, read-only)",
        "labels": ["nvoos", "private"],
        "auth": {
          "type": "bearer_token",
          "secret": "<dedicated gateway key>"
        }
      }
    }
  },
  "grants": [
    {
      "src": ["group:nvoos-ops"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "connectors": ["nvoos/tools/demo_get_environment_status"] }
        ]
      }
    }
  ]
}
```

**What the pilot proves:**

- Aperture can list and call the gateway's tools through Streamable HTTP (including Aperture's transport auto-detection).
- Grants can restrict the surface to one site and a read-only tool prefix.
- The gateway key lives only in Aperture, not in agent configs.
- Aperture's audit/usage views attribute calls to a Tailscale login.
- Disabling the grant removes the tools without touching the gateway.

**What it deliberately does not do:**

- No per-user identity at the gateway.
- No private sites.
- No write tools.
- No side-effecting research tool: `demo_deep_research` is `readOnlyHint: false` and is excluded from the pilot grant.
- No production users beyond the pilot group.

**Load note.** Aperture polls shared-credential MCP connectors every few seconds. Bind the pilot key to **one** site (`demo`) and a narrow tool prefix. Do not bind it to the whole fleet. If the pilot expands to several sites, add a `tools/list` cache or accept the upstream polling cost explicitly.

### 5.3 Gateway-side changes for Phase 1

**None are required.** The gateway already:

- authenticates the Aperture connector's bearer key;
- returns `<site>_<tool>` names;
- accepts the reverse-mapped call;
- applies quotas and the configured policy.

The only configuration work is a dedicated key, an upstream allowlist, and an Aperture grant. **Do not add a per-key gateway policy rule in Phase 1.** The current policy `key` condition matches the raw key string (`req.gatewayKeyId` is the configured key), so such a rule would duplicate the secret in `GATEWAY_POLICY`. Use three layers instead:

1. **Dedicated key binding** — the pilot key is bound to `demo` only.
2. **Upstream Fleet Operator allowlist** — the hard tool boundary; allow only `get_environment_status` on the `demo` operator token.
3. **Aperture grant** — the outer user boundary; allow only `nvoos/tools/demo_get_environment_status` to `group:nvoos-ops`.

If per-key policy becomes necessary later, add a non-secret key label (`GATEWAY_KEY_LABELS` → policy `keyLabel`) first. That is a Phase 2 hardening item, not part of the pilot.

> **Security note:** the upstream allowlist is the primary control. Aperture's grant is the outer control. The dedicated key binding limits blast radius. Do not rely on a gateway policy rule that contains the key itself.

### 5.4 Phase 3 — private gateway replica and trusted tailnet identity

Phase 3 exists only if OQ-1 names a private-site requirement. It has two parts.

#### 5.4.1 Private replica

- Run the same `addons/mcp-gateway` image on a tailnet host (a small VM or an existing Docker host).
- Bind the Node process to `127.0.0.1` (never `0.0.0.0`).
- Expose it with `tailscale serve 8787` (or the chosen port), so only tailnet devices can reach it.
- Point `NVOOS_SITE_<SLUG>_URL` at MagicDNS names (`http://site.internal-name.ts.net/...`) or at the site's tailnet address.
- Use separate `GATEWAY_PUBLIC_KEYS` entries for private consumers; one key per consumer or one key per Aperture connector.
- Keep `GATEWAY_OAUTH_*` unset on the replica unless Phase 4 adopts `tsidp`.

This removes public exposure for private sites without changing the plugin's `/mcp` contract.

The replica is a **gateway-key** surface: callers present `GATEWAY_PUBLIC_KEYS`, not a site assistant or operator token, and tool names keep the `<site>_<tool>` prefix. An agent host that holds a site `op_` credential should instead target a tailnet-only Serve of the site; see [Proposal 207 §5.5](./207-tailscale-remote-agent-access-proposal.md).

#### 5.4.2 Trusted identity middleware (opt-in, default off)

A new `src/middleware/trusted-identity.js` with these rules:

| Rule | Behaviour |
|---|---|
| **Off by default** | `GATEWAY_TRUSTED_IDENTITY` unset or `none` = no header is read. |
| **Loopback only** | Identity is accepted only when `req.socket.localAddress` and `req.socket.remoteAddress` are loopback (`127.0.0.1`, `::1`). Serve proxies from loopback; a direct tailnet connection to the Node port fails the check. |
| **Never on the public listener** | A non-loopback request with `Tailscale-*` headers is treated as hostile: headers are ignored, the attempt is logged, and the request proceeds as an ordinary key-authenticated request. |
| **Allowlist the headers** | Read only `Tailscale-User-Login`, `Tailscale-User-Name`, and (when `--accept-app-caps` is configured) `Tailscale-App-Capabilities`. Ignore everything else. |
| **Decode RFC 2047 Q-encoding** | Serve may encode non-ASCII values. Decode before use; reject malformed values. |
| **Attach claims, do not replace auth** | The request still needs a valid gateway key (or OAuth token). Identity is attached as `gatewayClaims['tailscale.login']`, `['tailscale.name']`, `['tailscale.tags']`, `['tailscale.capabilities']`, and as a `gatewayIdentity` audit field. |
| **Policy can match** | Existing `claims` conditions work unchanged, e.g. `"claims": { "tailscale.login": ["alice@example.com"] }`. |

**Critical limitation:** Serve does not populate user identity headers for tagged devices. Aperture's own egress is a node identity (likely tagged), not the end user. Therefore this middleware is for **direct tailnet user devices → Serve → gateway**, not for Aperture-fronted traffic. For Aperture-fronted traffic, per-user policy lives in Aperture. This is D-3 restated in code.

**Why not use `send_caller_identity`?** It requires a tailnet upstream and the corresponding `connector_identity_headers` flag is private. It is not a self-service contract. If Tailscale makes it generally available, revisit: it would let Aperture forward the caller's identity to a tailnet-hosted gateway, closing the attribution gap without custom code. Until then, do not depend on it.

### 5.5 Phase 2 — optional aggregator ergonomics

Only if the pilot shows that `nvoos_demo_<tool>` is materially harmful to usability:

- Add `GATEWAY_TOOL_PREFIX_MODE=slug|none` (default `slug`).
- Validate `none` only when every configured key binds exactly one site; otherwise boot fails (ambiguous mapping).
- `none` returns raw upstream names; `tools/call` resolves bare names in single-site mode (the path already exists).
- Keep the public gateway on `slug`. Use `none` only on a dedicated private replica.

This is **not** required for Phase 1 and should not be built speculatively. The MCP tool-name grammar is `^[a-zA-Z0-9_-]{1,64}$`; Aperture's added prefix counts toward 64 characters. Before enabling a connector, run a preflight over `tools/list` and fail if any `nvoos_` + `<site>_` + `<tool>` name exceeds 64 characters.

The Phase 0 handshake produced two gateway fixes (implemented in `0.3.5`) and one identity item:

1. **Accept `2025-11-25` in the 2025-era fallback — implemented in `0.3.5`.**
   The gateway previously downgraded `initialize` `2025-11-25` to `2024-11-05`,
   which pushed Aperture onto the legacy standalone-SSE path. The revision is
   now in `SUPPORTED_PROTOCOL_VERSIONS` (gateway and plugin lists), so the
   handshake no longer needs `disable_standalone_sse`.
2. **Correct `GET /mcp` semantics — implemented in `0.3.5`.** A request that
   accepts `text/event-stream` now receives `405 Method Not Allowed` per the
   Streamable HTTP transport; JSON-only and wildcard GETs still receive the
   discovery document. Returning JSON to an SSE request was the specific
   behaviour that stalled Aperture.
3. **Evaluate DCR for per-user identity (D-4 follow-up) — Phase 2.** Aperture
   Inspect confirmed the AS advertises DCR and PKCE S256. Per-user OAuth
   removes the shared-key attribution gap at the gateway; it must be priced
   against client registration churn and a consent flow.

### 5.6 Data flow and retention

| Flow | What Aperture sees | Recommended setting |
|---|---|---|
| Tailnet user → Aperture → public gateway | MCP JSON-RPC requests/responses, tool names, arguments, results; identity metadata; usage/cost data | Zero retention for the pilot (`duration: "0"`, `require_export: false`); short retention only if audit requires it. |
| Tailnet user → Serve → private gateway | Request/response at the gateway; Serve adds identity headers; Tailscale does not decrypt | No Aperture retention. Gateway audit stays the record. |
| Aperture → private site (direct connector) | Full MCP payloads | Only if OQ-4 permits it. Otherwise route through the private gateway. |

Aperture's own documentation states that capture retention is separate from Chat history and hooks. Zero retention does not stop configured hooks from sending content. The pilot must therefore also review hooks and exporters, not just `database.retention`.

### 5.7 What we explicitly do not build

- **No `tsnet`/`tailscaled` sidecar on Cloudways Velocity.** Velocity is managed Node hosting; running a tailnet node there is a new privileged dependency and a new failure domain. If private egress is ever needed from Velocity, use a separate tailnet host as the private gateway (Phase 3) rather than modifying the public app.
- **No Funnel.** See D-6.
- **No token passthrough.** The gateway's OAuth access tokens remain audience-bound to `https://mcp.nvoos.pro` and are never forwarded upstream or into Aperture. Aperture's connector uses a gateway API key, not a gateway OAuth token.
- **No `Tailnet`/`TailnetSSH` grants.** Those tools provision nodes and run SSH; they are infrastructure control, not MCP fleet access.
- **No second identity provider inside the gateway.** Identity comes from Tailscale (via Serve) or from the existing OAuth AS. The gateway does not grow a user database.

### 5.8 People and clients — Cloudflare Access (option, not approved)

Tailscale Serve is the right gate for machines we control; it is the wrong
gate for a client on an unmanaged laptop. For that audience the edge already
has the answer: the gateway is proxied through Cloudflare, so Cloudflare
Access can authenticate humans at the edge without installing anything.

**Shape.** A separate hostname (`mcp-private.nvoos.pro`) points at the same
gateway. An Access application allows the owner, named client emails, or an
IdP group. Cloudflare redirects unauthenticated requests to SSO
(GitHub/Google), then forwards with `Cf-Access-Jwt-Assertion`. The public
`mcp.nvoos.pro` is never gated, so directory listings and ChatGPT/Claude keep
working (D-1, D-2).

**Gateway integration.** A private-listener middleware validates the Access
JWT (JWKS, `aud`, `iss`, `exp`) and maps it onto the fields the gateway already
uses:

```js
req.gatewayKeyId = `access:${ payload.sub }`;
req.gatewayClaims = { email: payload.email, ...payload.custom };
req.gatewayScopes = payload.custom?.scopes ?? [];
```

`src/policy/evaluator.js` already evaluates `claims` and `scopes`, so
per-person tool rules need no new policy engine. The evaluator's no-match
default is allow, so the private hostname must ship a catch-all deny.

**Service tokens** cover scripts and agents that cannot complete an
interactive login (`CF-Access-Client-Id` + `CF-Access-Client-Secret`).

**What it does not do.** Access authenticates; it does not authorize MCP
tools. Tool scoping stays in gateway policy (or Aperture grants, if adopted).
Third-party MCP clients (Claude Desktop, Zed, ChatGPT) do not perform an
Access login; they use OAuth or a service token.

**Hardening.** The hostname is still public DNS, so the origin must accept
traffic only from Cloudflare — allowlist Cloudflare IPs or front it with
Cloudflare Tunnel. Do not trust `Cf-Access-Authenticated-User-Email` alone;
verify the JWT. Match session duration to the longest expected SSE stream.

**Effort.** ~1–2 dev-days for the JWT middleware, tests, and one policy.

---

## 6. Security Analysis

### 6.1 Threat and mitigation table

| # | Threat | Impact | Mitigation |
|---|---|---|---|
| T-1 | Aperture compromise or misconfiguration exposes the gateway key | Fleet access under one key | Dedicated key bound to `demo`/read-only; upstream Fleet Operator allowlist; key rotation (`GATEWAY_PUBLIC_KEYS_PREVIOUS`); Aperture admin restricted to a small group; audit review. |
| T-2 | `Tailscale-*` header spoofing | Forged identity and policy bypass | Trusted identity is loopback-only, per-request checked, off by default, and never enabled on the public listener. Serve strips inbound headers. |
| T-3 | Token passthrough / confused deputy | Cross-service token reuse | Aperture uses a gateway API key, not an OAuth token. Gateway OAuth tokens stay audience-bound; no upstream forwarding. Aperture grants are per connector. |
| T-4 | Over-broad Aperture grants | Agents reach write or sensitive tools | Deny by default; `nvoos/tools/demo_get_environment_status` pilot grant; labels for sensitivity; explicit deny of `Tailnet`/`TailnetSSH`; grant tests. |
| T-5 | Lethal trifecta (private data + untrusted content + egress) | Data exfiltration via a prompt-injected agent | Aperture labels (`hasCustomerData` / `noCustomerData`) plus device-posture predicates (e.g. `hasEgress`); gateway policy for direct tailnet traffic; no write tools and no side-effecting research in the pilot. |
| T-6 | Tool-name length/collision after prefixing | Client rejects or normalises names | Preflight `nvoos_` + `<site>_` + `<tool>` ≤ 64 chars; short connector ID; one connector for the fleet. |
| T-7 | Aperture polling load | Repeated `tools/list` fan-out to sites | Pilot key bound to one site; narrow grant; monitor upstream; consider a gateway list cache only if expansion demands it. |
| T-8 | Payload retention in Aperture | Client data stored in a third-party data plane | Zero retention; review hooks/exporters; OQ-4 decides whether sensitive sites may transit Aperture at all. |
| T-9 | Funnel exposure | Public, unauthenticated AI gateway | Prohibited. No Funnel for Aperture or the private replica. |
| T-10 | `Tailnet`/`TailnetSSH` tools granted to agents | Node provisioning and SSH from an agent | Denied by default; break-glass only; separate grant and audit. |
| T-11 | Tagged-device identity gap | No per-user attribution behind Aperture or Serve for tagged nodes | Document the boundary; use Aperture grants for per-user policy; use Serve only for user devices. |
| T-12 | Aperture/Tailscale outage | Private agents lose MCP access | Public plane unaffected; direct Serve path as fallback for private users; documented incident runbook. |
| T-13 | Tailnet policy drift | Grants silently change | GitOps for the tailnet policy file; ACL tests; configuration audit logs; webhooks. |
| T-14 | Device/key lifecycle | Stale devices retain access | Tags for servers; device approval; key expiry; remove unused auth keys/OAuth clients; offboarding via SCIM. |

### 6.2 Standards mapping

| Standard / guidance | Requirement | How this design complies |
|---|---|---|
| MCP `2026-07-28` Authorization | RFC 9728 protected-resource metadata; RFC 8707 resource indicators; audience validation; no token passthrough; CIMD preferred, DCR deprecated | Public gateway already implements RFC 9728 + audience-bound JWTs. Aperture is a separate identity domain and never receives gateway OAuth tokens. Phase 4 must not regress the public flow. |
| OAuth 2.1 + PKCE | Authorization-code + PKCE for public clients | Unchanged on the public plane. Aperture uses Tailscale identity for its own clients, not OAuth. |
| RFC 9068 | JWT access-token profile and audience checks | Already implemented in `src/oauth/jwt.js`. |
| MCP security best practices | Token passthrough forbidden; SSRF controls; state-handle binding; scope minimization | No passthrough. Aperture's HTTP connectors block redirects and client-supplied credentials; its MCP connectors are operator-configured. Gateway scopes stay `site:<slug>`. |
| NIST SP 800-207 (zero trust) | Per-request, identity-based policy; assume breach | Tailnet identity + Aperture grants + gateway policy; no implicit network trust. |
| OWASP LLM / Agentic guidance | Excessive agency, prompt injection, data exfiltration | Deny-by-default tools, read-only pilot, posture/label grants, no infrastructure tools. |
| Tailscale security best practices | Tags for servers; groups for users; least privilege; device approval; key expiry; audit logs; GitOps; tests | Adopted as Phase 1 operating requirements, not optional hardening. |

### 6.3 The lethal trifecta, concretely

Aperture's own recommended pattern maps directly onto the gateway's fleet:

```json
{
  "grants": [
    {
      "src": ["group:nvoos-ops"],
      "srcPosture": ["posture:noEgress"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "connectors": ["label:nvoosCustomerData"] }
        ]
      }
    },
    {
      "src": ["group:nvoos-ops"],
      "srcPosture": ["posture:hasEgress"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "connectors": ["label:nvoosNoCustomerData"] }
        ]
      }
    }
  ]
}
```

The point is not the exact labels; it is that the gateway alone cannot express “this device has unrestricted egress, so it may not reach customer-data tools.” Aperture can. That is the strongest argument for the integration.

---

## 7. Cost and Effort

### 7.1 Licence and infrastructure (list prices at research time; verify at purchase)

| Item | List price | Pilot assumption | Monthly pilot cost |
|---|---|---|---|
| Tailscale Standard | $8/user/month | 3–5 operators | $24–$40 |
| Tailscale Premium | $18/user/month | Only if advanced logging/posture integration is required | $54–$90 |
| Tagged resources | 50 included; $1/resource/month beyond | Aperture + private gateway + a few sites | $0 in the pilot |
| Ephemeral resources | 1,000 min/month (Standard), 10,000 (Premium) | Not used | $0 |
| Aperture | Separately sold platform extension; bring-your-own-key on non-personal plans via sales | Request a quote | Quote required |
| Private gateway host | Existing VM or small VPS | Only Phase 3 | ~$5–$20 |
| Engineering | — | Phases 0–1 | 3–5 dev-days |

**Pilot total:** seat cost plus the Aperture quote. Do not treat Aperture as free because the Tailscale plan is cheap; it is a separate product line.

### 7.2 Engineering

| Phase | Scope | Effort |
|---|---|---|
| 0 | Decision, tailnet setup, Aperture trial, read-only connector spike | 1–2 days |
| 1 | Grants, retention, audit, runbook, pilot review | 2–3 days |
| 2 | Optional prefix mode, policy examples, tests | 2–3 days |
| 3 | Private replica, trusted identity middleware, spoof tests | 4–6 days |
| 4 | `tsidp` evaluation and decision record | 2–3 days |
| **Total** | | **10–16 days** |

Phases 0–1 are the recommended commitment. Phase 2 is conditional on pilot usability. Phase 3 is conditional on OQ-1. Phase 4 is conditional on OQ-7 and a decision to revisit the public AS.

---

## 8. Phased Plan (summary; detail in the implementation plan)

| Phase | Goal | Exit gate |
|---|---|---|
| **0 — Spike** | Prove Aperture can list/call the public gateway with a read-only key; record protocol/session behaviour and tool-name lengths. | `tools/list` shows `nvoos_demo_get_environment_status`; one `tools/call` succeeds; no public-plane change. |
| **1 — Private pilot** | Deny-by-default grants, zero retention, audit review, runbook, 3–5 pilot users. | A denied tool is denied; a permitted tool is attributed to a Tailscale login; no agent holds a gateway key. |
| **2 — Aggregator ergonomics** | Optional prefix mode and policy hardening. | Default behaviour unchanged; new mode covered by tests; multi-site + `none` fails closed. |
| **3 — Private replica** | Tailnet-hosted gateway, Serve-only exposure, trusted identity claims, private upstreams. | Spoofed headers ignored; loopback identity claims match policy; private site reachable only over tailnet. |
| **4 — `tsidp` evaluation** | Time-boxed OIDC/AS spike for private clients. | Written go/no-go; public Auth0 flow unchanged. |

---

## 9. Success Metrics

| Metric | Target |
|---|---|
| Public-plane regression | Zero changes to `/health`, `/mcp` discovery, OAuth well-known, tool names, or directory smoke tests. |
| Key custody | No agent configuration contains a gateway key in the pilot; the key exists only in Aperture. |
| Grant enforcement | A tool outside the grant is absent from `tools/list` and rejected on `tools/call`. |
| Attribution | Every pilot tool call resolves to a Tailscale login or tag identity in Aperture's audit/usage view. |
| Header spoof resistance | A request with forged `Tailscale-User-Login` on a non-loopback socket is ignored and logged; a loopback Serve request carries the claim. |
| Retention | Pilot capture retention is zero (or the owner-approved short duration), verified in configuration. |
| Tool-name validity | Every exposed name matches `^[a-zA-Z0-9_-]{1,64}$`; `npm run check:tool-names -- --connector nvoos` passes. |
| Load | Pilot polling does not exceed the agreed upstream request budget for `demo`. |
| Rollback | Disabling the Aperture grant removes the tools immediately; deleting the connector restores the pre-pilot state with no gateway change. |

---

## 10. Risks and Stop Conditions

**Stop the pilot if any of these is true:**

1. Aperture cannot complete the MCP handshake with the gateway's stateless `2026-07-28` surface after a reasonable compatibility investigation.
2. The Aperture connector cannot be restricted to a read-only tool subset at both the grant and upstream layers.
3. Zero retention cannot be configured, and OQ-4 does not permit payload retention.
4. Tool names exceed 64 characters after prefixing and Aperture offers no mitigation.
5. The Aperture quote is disproportionate to the pilot's value.
6. Tailnet Lock/device approval cannot be reconciled with the Aperture node's lifecycle.

**Rollback:** delete the Aperture connector and grant; revoke the dedicated gateway key (move it to `GATEWAY_PUBLIC_KEYS_PREVIOUS`, then remove it); no gateway code or public configuration changes are involved in Phases 0–1.

---

## 11. Decision Required

**Approve:**

1. **D-1 through D-12** as the integration doctrine: private plane, public plane unchanged, build glue / adopt identity, Aperture optional, no Funnel, no token passthrough, no infrastructure tools to agents.
2. **Phase 0–1 only** (3–5 dev-days, one tailnet, one Aperture instance, one dedicated key bound to `demo`, grant `nvoos/tools/demo_get_environment_status` only).
3. **A stop-and-review at the end of Phase 1** before any Phase 2–4 commitment.

**Do not approve yet:**

- Phase 3 (private gateway replica) until OQ-1 names a private-site requirement.
- Phase 4 (`tsidp`) until OQ-7 and a separate decision to revisit the public authorization server.
- Any Funnel exposure, any `Tailnet`/`TailnetSSH` grant, or any change to the public gateway's auth model.

**The one-line answer to the original question:** yes, integrate Tailscale — as the identity-aware private plane in front of the gateway, with Aperture holding the keys and grants, while the public gateway stays exactly as it is.

---

## 12. References

Full evidence ledger, source URLs, and access dates are in the research document. Primary sources include:

- Tailscale Aperture: MCP server proxying, connectors, connector reference, configuration reference, how Aperture works, get started.
- Tailscale: identity, Serve, Funnel, security best practices, `tsidp`, pricing.
- Model Context Protocol `2026-07-28`: Authorization, Security Best Practices.
- Tailscale blog: Aperture GA (2026-08-26), “How Tailscale mitigates the lethal trifecta” (2026-08-06).
- Repository: `addons/mcp-gateway/src/utils/config.js`, `src/middleware/auth.js`, `src/policy/evaluator.js`, `src/routes/mcp.js`, `src/utils/namespacer.js`; proposals 055, 094, 099.
