# Proposal 207 — Tailscale Remote Access for Coding Agents (T3 Code) and the Agent Compute Plane

**Status:** 🔮 PENDING — decision required (§14). Research complete 2026-12-14; no host has been provisioned under this proposal.
**Date:** 2026-12-14
**Estimated effort:** 2.5–5 dev-days for the recommended baseline (Phases 0–2b). 9–13 dev-days for the pooled and co-hosted end state (Phases 3–4).
**Priority:** MEDIUM — developer productivity and blast-radius reduction, not a release blocker.
**Author:** NV oOS coding agent (Zed)
**Relates to:** 206 (Tailscale/Aperture private gateway plane) · 024 (External Operators — shipped in `addons/fleet-operator`) · 055 (MCP Gateway) · 094 (gateway policy governance) · 041 (MCP Apps / Remote Sites) · 149 / 156 / 159 (identity and machine-principal decisions) · 174 (polyglot boundary: this is an operational plane, not a new runtime)
**Skills:** `aperture-tailnet-ops` · `nv-local-dev-stacks` · `mcp-ai-wpoos-gateway-ops`
**Research ledger:** [`207-tailscale-remote-agent-access-research.md`](./207-tailscale-remote-agent-access-research.md)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **Tailscale is the transport and device-identity boundary for the agent access plane; T3 Code remains the application authorization boundary.** | Tailnet membership alone never authorizes an agent action. A request must pass a tailnet grant *and* present a valid, scoped T3 session. |
| D-2 | **No Funnel, no router port-forwarding, no `0.0.0.0` bind.** | The only ingress is `tailscale serve` on the host, proxying to `127.0.0.1`. The public internet has no route to T3. |
| D-3 | **Serve terminates TLS with a `*.ts.net` certificate provisioned through Tailscale and proxies only to loopback.** | The daemon handles the certificate; no files are installed or renewed by hand. No wildcard DNS; no public CA exposure beyond the CT log entry for the host name. |
| D-4 | **The recommended production host is a dedicated, tagged Linux machine. The developer workstation is the pilot and travel option, not the default production host.** | Availability, blast radius, and non-interactive execution improve materially. The workstation path remains zero-cost and is explicitly supported. |
| D-5 | **User devices are untagged; servers are tagged. Tags never annotate laptops, phones, or tablets.** | Device identity stays tied to a person for revocation. Server identity survives staff changes. |
| D-6 | **Device trust is either device approval (default) or Tailnet Lock (high-assurance, plan-dependent) — never both.** | The two features are mutually exclusive. The choice is recorded before the first host joins. |
| D-7 | **Deny-by-default grants: `group:nvoos-ops` → `tag:agent-host` on 443 only.** | No east-west access between agent hosts, no SSH from the tailnet by default, no access for unlisted members. |
| D-8 | **A T3 managed policy caps runtime mode, disables the relay unless approved, disables cookie import, the preview tunnel, and telemetry, and whitelists providers.** | The host fails closed on an invalid policy. A compromised client cannot lift the cap from Settings. |
| D-9 | **One pairing credential per device. Pairing URLs are treated as passwords.** | A leaked code cannot silently enroll a second device; revocation is per session. |
| D-10 | **The agent host holds no production secrets and no long-lived cloud keys.** | Use short-lived, scoped GitHub credentials and provider keys stored in T3 secret references or the OS keychain. The host is treated as a semi-trusted execution environment. |
| D-11 | **T3 Connect is an approved fallback only if the owner accepts relay data flow; otherwise `connect: false`.** | The primary path is direct WireGuard. The relay exists for networks where Tailscale cannot be installed. |
| D-12 | **Tailscale Services (a pooled, stable hostname) is deferred until a second agent host or a stable endpoint is actually required.** | Avoids operational complexity before it buys anything. The design keeps the door open. |
| D-13 | **T3 is not placed behind Aperture.** | Aperture governs MCP tool grants, not agent-host access. The two planes stay separate; Proposal 206's public/private gateway split is unchanged. |
| D-14 | **The plugin is a tool provider and governance surface, never the agent host.** | No PTY, terminal, process execution, or Tailscale node management in WordPress. The agent runs on the host; the plugin exposes scoped MCP tools and audit. |
| D-15 | **The provider CLI, not T3, consumes the plugin's MCP endpoint.** | T3 exposes its own `/mcp` to outside agents; it is not documented as an MCP client. Claude Code and Codex on the host connect to the plugin, and `tools/list` is filtered server-side. Two credential tiers exist: an assistant credential (`cred_…`) scopes to one assistant's `tools`; an External Operator credential (`op_…`, shipped in `addons/fleet-operator`) adds audience binding, an independent allowlist, read-only mode, rate limit, expiry, revocation, and audit attribution — prefer it for an unattended host. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | Pilot on the workstation first, or provision the dedicated host immediately? | Pilot on the workstation for one week, then move production to the dedicated host. | Phase 1 |
| OQ-2 | Which agent providers are approved? | Claude Code and Codex only; leave Cursor, OpenCode, and ACP Registry agents out of `allowedDrivers` until reviewed. | Phase 2 |
| OQ-3 | May source code and prompts transit the T3 Connect relay? | Default **no**; keep the direct Tailscale path and set `connect: false`. Revisit only for travel on networks where Tailscale cannot be installed. | Phase 2 |
| OQ-4 | Device approval or Tailnet Lock? | Device approval for a small team; Tailnet Lock if the plan includes it and a signing custodian is named. | Phase 0 |
| OQ-5 | Which group owns `tag:agent-host`, and who can approve new hosts? | `group:nvoos-ops`; two named approvers. | Phase 0 |
| OQ-6 | May the agent host reach production sites, customer data, or production credentials? | No. Keep it on its own GitHub identity and a read-mostly checkout. | Phase 2 |
| OQ-7 | Is a stable pool hostname needed now? | No. Defer Tailscale Services until there are two or more hosts. | Phase 4 |
| OQ-8 | Is T3 telemetry acceptable? | No; set `telemetry: false` and keep provider telemetry decisions separate. | Phase 2 |
| OQ-9 | Is the unattended host standard Windows or Linux? | Linux (systemd user service with lingering). Windows is supported for attended use; its pre-login queue behaviour is a known trap. | Phase 2 |
| OQ-10 | Personal or Standard tailnet? | Personal for a solo operator; Standard when more than six users or when team policy/audit needs it. | Phase 0 |
| OQ-11 | Which tool profile should the coding agent get? | A dedicated assistant with read-only site status, content search, Woo read, and remote-site read tools. Add write tools only after the pilot. | Phase 2b |

---

## 1. Executive Summary

The linked article describes a genuinely useful personal setup: run **T3 Code Server** on the machine that owns the repositories and agent CLIs, put **Tailscale Serve** in front of its loopback port, and pair the phone, browser, and desktop clients to that host. The important idea is not the specific command sequence. It is the separation of concerns:

- **T3 Code** is a client/server system. The server owns the workspace, Git checkout, terminal, provider processes, and credentials. Clients are replaceable windows into that environment.
- **Tailscale** supplies a private, encrypted path and a device identity, without exposing the service to the internet.
- **Pairing and sessions** are T3's own application-level authorization. Tailscale proves *which device*; T3 proves *which client session* and *what it may do*.

That separation is what makes the pattern safe enough to recommend. It is also what the article under-specifies: a tailnet with default-allow ACLs, a shared pairing code, an unrestricted runtime mode, or a laptop that only works while its owner is logged in can each quietly defeat the model.

This proposal turns the article into an **NV oOS agent access plane**: a documented, least-privilege setup that reuses the tailnet work already started for the MCP gateway (Proposal 206) without touching the public gateway, the plugin's REST surface, or the WordPress runtime. It recommends:

1. **A dedicated, tagged Linux agent host** running T3 Code as a systemd user service with lingering, bound to `127.0.0.1:3773`, fronted by `tailscale serve` on 443. The developer workstation remains the pilot and travel configuration.
2. **Deny-by-default tailnet grants** that allow only `group:nvoos-ops` to reach `tag:agent-host` on 443. No host-to-host access, no SSH from the tailnet by default, no Funnel.
3. **A T3 managed policy** that caps runtime mode at `auto-accept-edits` (or `approval-required`), disables T3 Connect unless the relay is explicitly approved, disables browser cookie import, the preview tunnel, and telemetry, and whitelists the approved provider drivers.
4. **Two independent locks** — a tailnet grant and a T3 session — with per-device pairing, revocable sessions, and a documented revocation runbook.
5. **A phased rollout** that starts with tailnet hygiene and a workstation pilot, moves to the dedicated host, then optionally co-hosts a private MCP replica (Proposal 206 Phase 3) and a pooled endpoint via Tailscale Services.
6. **A scoped tool plane** where the coding agent's CLI — not T3 — connects to the plugin's MCP endpoint with a dedicated assistant credential, or with an External Operator credential when the host must be unattended and independently revocable. The plugin scopes `tools/list` to that credential, so the agent sees a curated surface instead of ~1,500 tools.

The recommendation is deliberately conservative on exposure and deliberately pragmatic on cost. A solo operator can run the whole baseline on the free Personal tailnet plus an existing machine. The only mandatory spend is the host if one does not already exist.

**Recommendation:** approve Phases 0–2b (2.5–5 dev-days). Defer Phase 3 until Proposal 206 Phase 3 is approved, and Phase 4 until a second agent host exists.

---

## 2. Problem Statement

### 2.1 The laptop is both the workspace and the control plane

A coding agent is only useful while its host is reachable. On a workstation that means:

- the machine must be awake, online, and not suspended;
- the OS user must usually be logged in for the provider CLI's credentials and keychain to be available;
- a corporate sleep, VPN, or endpoint policy can interrupt the session;
- every credential in the user's environment — cloud CLIs, SSH keys, browser cookies, password-manager sessions — is in the agent's blast radius;
- the same machine is used for browsing, email, and everything else, so prompt-injected content and agent execution share a trust domain.

The article's reboot section is the honest version of this: the host can look reachable while work is queued, because the Windows user session is not there yet. That is an availability problem and a *false-assurance* problem.

### 2.2 Remote access currently has two bad extremes

For a host that must not be public, the choices today are:

- **Expose it**: a public tunnel, port-forward, or Funnel. This inherits internet scanning, credential stuffing, and the full application attack surface.
- **Leave it unreachable**: no remote work at all.

Tailscale adds the missing middle: a private path with device identity and a deny-by-default policy. T3 adds the missing application layer: per-client sessions with scopes and revocation. Neither alone is sufficient. A tailnet that allows every member to reach every port is a flat network; a T3 server bound to `0.0.0.0` with a shared pairing code is a public service with extra steps.

### 2.3 What the article gets right, and what it leaves out

The article correctly recommends:

- `tailscale serve` rather than Funnel;
- a background Serve configuration (`--bg`);
- one pairing credential per client, not a reused code;
- verifying `tailscale status` before troubleshooting Serve;
- treating the reboot story as four independent components (Tailscale, Serve, T3, provider auth).

It does not cover:

- tailnet access policy (grants/ACLs), tags, device approval, or Tailnet Lock;
- T3's managed policy and runtime-mode ceiling;
- the distinction between T3 Connect and a direct tailnet path;
- host hardening and credential scoping;
- negative testing (proving that a non-granted device cannot connect);
- the Windows non-interactive login trap beyond a warning.

Those omissions are the substance of this proposal.

### 2.4 Relationship to Proposal 206

Proposal 206 adds a **private MCP plane** beside the public gateway. This proposal adds an **agent access plane** beside the developer workstation. They share a tailnet and a policy file, but they govern different things:

| Plane | What it exposes | Identity | Authorization |
|---|---|---|---|
| Public gateway (unchanged) | `mcp.nvoos.pro` | Static keys, OAuth 2.1 / RFC 9728 | Gateway policy + upstream site |
| Private MCP plane (206) | A private gateway replica or Aperture | Tailscale identity, optional Aperture grants | Aperture grants + gateway policy |
| Agent access plane (this proposal) | T3 Code on an agent host | Tailscale device identity | T3 sessions + scopes + managed policy |

The planes can share a host, but not a port, a hostname, or a tag. Co-hosting is covered in §8.7.

---

## 3. What the Components Actually Do (verified)

Research performed 2026-12-14. Evidence labels: **[verified]** from a primary source or direct observation, **[inferred]** a conclusion drawn from verified facts, **[open]** requires a live spike. Full citations are in the research ledger.

| Capability | Verified behaviour | Consequence |
|---|---|---|
| T3 client/server split | A T3 server runs on the host that owns the code and CLIs; desktop, web, mobile, and other hosts connect as clients. Routes (LAN, Tailscale, SSH, T3 Connect) change reachability, not the execution model. **[verified]** | The phone is a window, not a second workspace. The host remains the single source of truth. |
| T3 route trust | Routes are untrusted hints. A client must verify that a route answers as the expected environment before sending credentials, and a token paired over HTTPS must never downgrade to HTTP. **[verified]** | Do not "fix" a broken Serve route by switching to plain HTTP. |
| T3 authorization | The environment issues its own scoped sessions. Pairing delegates scopes; exchange can narrow but never widen. DPoP binds tokens to a client key. Every RPC checks its required scope. **[verified]** | Tailnet access is necessary but not sufficient. The app layer is real authorization, not decoration. |
| T3 session lifetime | Paired devices stay signed in while active; sessions unused for 30 days must re-pair. Pairing credentials are one-time and exchanged for a persistent session. **[verified]** | A stolen device is revocable; an unused one ages out. |
| T3 managed policy | A policy can set defaults, lock settings, cap runtime mode, restrict clients/providers, and disable T3 Connect, cookie import, preview tunneling, linked environments, webhook tasks, and telemetry. It is enforced server-side for every client. **[verified]** | This is the main lever for making a remote host behave like a managed endpoint. |
| T3 managed policy failure mode | T3 refuses to start if a policy is unreadable, invalid, uses unknown keys, or conflicts with another source. Removing `remote` from allowed clients revokes paired devices and refuses startup if a Serve route still forwards to T3. **[verified]** | Fail-closed. A stale route cannot silently outlive the policy that allowed remote access. |
| T3 background service | Linux: systemd user service with lingering. macOS: starts at login, stops at logout. Windows: Task Scheduler while signed in. **[verified]** | Linux is the only platform that cleanly supports an unattended host. |
| Tailscale Serve | Proxies a local service to the tailnet over HTTPS, requires HTTPS certificates, supports `--bg` persistence across reboot, and only supports `http://127.0.0.1` targets for proxying. **[verified]** | Bind T3 to loopback; let Serve own 443. |
| Tailscale Serve identity headers | Serve adds `Tailscale-User-*` headers on user-device traffic, strips inbound `Tailscale-*` headers, and does not populate user headers for tagged devices. **[verified]** | Useful if a proxy is added later; irrelevant to T3's own auth. Never trust the headers on a non-loopback listener. |
| Tailscale Funnel | Public exposure through relays; ports 443/8443/10000; bandwidth-limited; no identity headers. **[verified]** | Explicitly rejected (D-2). |
| Tailscale Services | A stable MagicDNS name + TailVIP backed by one or more hosts. Hosts must be tagged; approval is required; TCP only; `tailscale serve --service=` configures a host. **[verified]** | The right tool for an agent pool, not for the first host. |
| Tailscale grants | Deny-by-default, directional, locally enforced. Grants are the recommended syntax for new policy files; ACLs are legacy but supported indefinitely. **[verified]** | Write new policy as grants, with tests. |
| Tailscale tags | Tags are for non-user devices; applying a tag removes the user identity. 50 tagged devices are included; tagged devices have key expiry disabled by default. **[verified]** | Tag servers, never laptops or phones. Inventory tags quarterly. |
| Device trust | Device approval is available on all plans and can be pre-approved by auth key. Tailnet Lock requires signatures from trusted nodes, is listed for Personal and Enterprise plans, and is mutually exclusive with device approval. **[verified]** | Pick one gate before the first host joins. |
| HTTPS certificates | Enabling HTTPS publishes machine names and the tailnet DNS name to the Certificate Transparency ledger. A randomized tailnet name can be selected; the name cannot be changed later except between the default and the randomized name. **[verified]** | Choose a neutral tailnet name and neutral host names *before* enabling HTTPS. |
| Key expiry | Default 180 days; configurable 1–180 days; tagged devices default to no expiry; expired devices can be temporarily extended. **[verified]** | User devices expire; tagged servers are documented exceptions with an inventory. |
| T3 Connect | Account-based relay; free accounts link up to 3 hosts, Pro 10, Premier 100. A relay token is never an environment login. **[verified]** | A fallback, not the primary path, unless relay data flow is accepted. |

---

## 4. Recommended Topologies

Five workable shapes. They differ in availability, blast radius, cost, and operational burden — not in the T3 execution model.

| Option | Shape | Availability | Blast radius | Phone UX | Cost | Ops burden | Fit |
|---|---|---|---|---|---|---|---|
| **A. Workstation + Serve** | T3 and agents run on the developer's daily machine; Serve on 443 | Low–Medium (sleep, reboot, login) | **High** (personal credentials, browser, email) | Excellent | Very low | Low | Pilot, travel, solo use |
| **B. Dedicated host + Serve** | Tagged Linux mini-PC/VM runs T3; Serve on 443 | High | Medium (scoped credentials, dedicated OS user) | Excellent | Low–Medium | Medium | **Recommended baseline** |
| **C. T3 Connect relay** | Host and clients sign in to a T3 account; no tailnet required | High (relay-dependent) | High (account trust + third-party relay) | Excellent | Low (3 hosts free) | Low | Fallback where Tailscale cannot be installed |
| **D. Tailscale Services pool** | Stable `svc:` name backed by two or more tagged hosts; drain/approve per host | Very high | Medium | Excellent | Medium | High | Scale, maintenance without downtime |
| **E. SSH-managed** | Desktop app connects over SSH and manages a remote server + port forwarding | High | Medium–High (shell access) | Poor (desktop-first) | Low | Medium | Break-glass, server maintenance |

### 4.1 Recommendation

**Baseline: Option B.** A dedicated Linux host is the smallest change that fixes both problems in §2.1: it stays awake, it can run without an interactive login, and it does not carry the developer's browsing, email, or personal cloud credentials. It also gives the agent a separate GitHub identity and a separate provider key, which turns a compromise from "the developer's entire digital life" into "a scoped checkout and a revocable key".

**Pilot and travel: Option A.** The article's setup is the fastest way to prove the pattern. Use it for a week, with the same policy and pairing discipline, before buying or provisioning anything.

**Fallback: Option C** only if the owner accepts that code, prompts, and tool output transit T3's relay. If not, keep `connect: false` and use Option A/B.

**Scale: Option D** when there are two or more hosts, or when maintenance must not break the endpoint. Tailscale Services gives a stable name, a virtual IP, approval, and drain semantics. It requires tagged hosts and a plan that supports the feature.

**Break-glass: Option E** for host maintenance and incident response. It is not the phone path.

### 4.2 Why not just Funnel?

Funnel is a public endpoint. It removes the device identity signal, exposes the T3 login surface to the internet, and adds a relay in the path. It is the opposite of the design goal. If a public demo is ever required, publish a read-only artifact, not an agent host.

### 4.3 Alternatives considered

The article's shape is not the only way to get remote agent access. The alternatives are credible; each solves a different problem better, and none solves the whole problem.

| Alternative | Best for | Why it is not the recommendation |
|---|---|---|
| **Claude Code Remote Control** | The simplest single-vendor phone experience | One provider; vendor relay; less control over host policy and the tool plane |
| **VS Code Remote Tunnels / code-server / JetBrains Gateway** | Editor-first remote development | Familiar IDE, but the agent experience is secondary; the tool plane is still separate |
| **SSH + tmux + Tailscale SSH** | Terminal-native, minimal-surface remote work | No rich phone UI; no multi-client session model; break-glass, not the daily path |
| **Coder / Daytona / DevPod + Tailscale** | Team-scale, reproducible workspaces with RBAC | A control plane to operate; overkill for one host; still needs an agent UI |
| **T3 Connect alone (no tailnet)** | Networks where Tailscale cannot be installed | Relay data flow and account trust; no device identity; not the private default |
| **Tailscale Funnel** | A public demo | Public exposure; rejected by D-2 |
| **A plugin-native agent host** | "One product" | WordPress should not own a PTY or agent runtime; it is the wrong security boundary and violates the polyglot doctrine (Proposal 174) |

The composition in §5 is better than any single alternative because it assigns each concern to the component that already owns it: Tailscale for transport and device identity, T3 for the agent UI and sessions, the provider CLI for MCP tool consumption, and the plugin for scoped tools and audit.

---

## 5. Reference Architecture (Option B)

```mermaid
flowchart LR
    Client[T3 client on phone or laptop] -->|WireGuard| Net[Tailnet grants]
    Net -->|HTTPS 443| Serve[tailscale serve on agent host]
    Serve -->|127.0.0.1:3773| Server[T3 server sessions and scopes]
    Server --> Claude[Claude Code]
    Server --> Codex[Codex]
    Claude --> Repo[Git checkout and worktrees]
    Codex --> Repo
    Server -.->|optional 443| MCP[Private MCP replica]
```

### 5.1 Components

| Component | Host | Identity | Responsibility |
|---|---|---|---|
| T3 client | Phone, laptop, browser | T3 session (scoped, DPoP-bound where supported) | UI; never owns the repo or credentials |
| Tailscale client | Phone, laptop, agent host | User node or tagged node | Encrypted path; device identity; policy enforcement |
| `tailscaled` + Serve | Agent host | `tag:agent-host` | TLS termination; loopback proxy; identity headers on user traffic |
| T3 server | Agent host | Environment ID + session store | Workspace, threads, provider processes, scopes, revocations |
| Provider CLIs | Agent host | Provider account (scoped) | Claude Code / Codex execution |
| Git checkout | Agent host | Deploy key or GitHub App token | Source of truth for the worktree |
| Private MCP replica (optional) | Agent host or separate host | `tag:mcp-private` / `svc:` | Proposal 206 Phase 3 surface |

### 5.2 Trust boundaries

1. **Internet → tailnet.** No inbound route. Tailscale's coordination plane distributes keys and policy; WireGuard carries traffic. Tailnet Lock, if enabled, removes trust in the coordination plane for node admission.
2. **Tailnet → Serve.** A grant decides whether a device may open TCP 443 on the host. This is *network* authorization.
3. **Serve → T3.** Loopback only. T3 sees a local connection; it does not trust Tailscale headers for authentication.
4. **T3 → agent.** A scoped session invokes a provider. The runtime-mode ceiling and the approval rules decide what the agent may do.
5. **Agent → host.** The agent runs as the host's OS user. This is the real blast radius; §6.4 is the control set.
6. **Agent → internet.** Tailnet grants do not restrict egress. Host firewall, DNS policy, or an egress proxy does.

### 5.3 Traffic matrix

| Source | Destination | Port | Decision | Enforcement |
|---|---|---|---|---|
| `group:nvoos-ops` | `tag:agent-host` | 443 | Allow | Tailnet grant |
| `group:nvoos-ops` | `tag:agent-host` | 22 | Deny (break-glass only) | Tailnet grant + host SSH config |
| Other tailnet members | `tag:agent-host` | any | Deny | Deny-by-default grants |
| `tag:agent-host` | `tag:agent-host` | any | Deny | No self-grant |
| `tag:agent-host` | `svc:mcp-private` (optional) | 443 | Allow | Separate grant |
| `tag:agent-host` | Internet | 443 | Allow (provider APIs, Git) | Host firewall/egress policy, not tailnet policy |
| Internet | `tag:agent-host` | any | Deny | No public route; no Funnel |

### 5.4 Why the app layer is not optional

A tailnet grant is a network permission. It says nothing about *which client session* is acting, whether the device is healthy, or whether the agent may push to `main`. T3's session scopes and runtime modes supply that. Removing either layer produces a known failure:

- Tailscale only → any member on any device can reach the T3 login page; a shared or leaked pairing code becomes the only gate.
- T3 only → the service is reachable from wherever it is bound; loopback becomes a hope, not a control.

### 5.5 The tool plane: giving the agent plugin tools

The agent becomes useful for NV oOS work when it can inspect and operate the estate (site status, content, WooCommerce, remote sites, docs) without being given a terminal on WordPress. The integration point is the **provider CLI**, not T3.

**Direction (verified).** T3 exposes its own `/mcp` endpoint so outside agents (Claude Code, Codex, ChatGPT) can drive T3. T3 is the MCP *server* in that relationship. It is not documented as an MCP *client* that consumes third-party MCP servers. The provider CLIs are the MCP clients: Claude Code has `claude mcp add --transport http`, and Codex has `[mcp_servers.<name>]` with `url`, `bearer_token_env_var`, `enabled_tools`, and `disabled_tools`.

**Short-term — no plugin code.**

1. Create a dedicated assistant, e.g. `Coding Agent — NV oOS Tools`, with a curated `tools` list. Start read-only.
2. Issue an assistant credential (`cred_…`).
3. Configure the CLI on the agent host. Use the **site's native MCP endpoint** when assistant-level filtering is the goal.

```bash
# Claude Code
claude mcp add --transport http nvoos https://site.example/wp-json/mcp-ai/v1/mcp \
  --header "Authorization: Bearer cred_xxxxx.SECRET"
```

```toml
# Codex (~/.codex/config.toml)
[mcp_servers.nvoos]
url = "https://site.example/wp-json/mcp-ai/v1/mcp"
bearer_token_env_var = "NVOOS_MCP_TOKEN"
enabled_tools = ["get_environment_status"]
default_tools_approval_mode = "prompt"
```

4. Verify that `tools/list` returns only the assistant's tools. This is already enforced server-side: `WP_MCP_AI_REST_MCP_Methods::mcp_tools_list()` and `WP_MCP_AI_REST::handle_tools_list()` build the list from `$assistant_config['tools']` when an assistant is resolved, and a direct call outside the allow-list returns `wp_mcp_ai_tool_forbidden` (403).
5. Endpoint choice matters:
   - **Native site endpoint** (`/wp-json/mcp-ai/v1/mcp`): the credential is the caller credential (assistant or operator), `tools/list` is scoped to that credential, and tool names are unprefixed.
   - **Public gateway** (`mcp.nvoos.pro`): the caller authenticates with a **gateway public key**, and the gateway forwards with a Fleet Operator token. It is a fleet aggregation surface, not an assistant-credential surface; scoping is by gateway key bindings and the upstream Fleet Operator allowlist. Tool names are prefixed `<site>_<tool>`. Per-operator upstream scoping comes from the External Operator credentials shipped in `addons/fleet-operator`; the gateway key remains the caller identity.
   - **Private transport**: a tailnet-only Serve of the site (or an HTTPS alias) instead of the public endpoint. The Proposal 206 private replica is a gateway surface with gateway-key auth and prefixed tool names, not an operator-token endpoint.
6. Keep client-side `enabled_tools` as a second gate even though the server filters. It protects against a misconfigured assistant and documents intent.

**Already shipped — External Operators (Proposal 024).** The stronger gate is not future work. `addons/fleet-operator` ships external-operator credentials (`op_<id>.<secret>`) that are:

- **audience-bound** to the site URL (an `op_` token cannot replay against a sibling site);
- **allowlisted** by tool slug, glob, or `group:<toolkit>` entry;
- **mode-capped** (`read` or `readwrite` — `read` refuses any mutating tool with `wp_mcp_ai_operator_read_only`);
- **rate-limited**, **expiring**, and **revocable** independently of the assistant;
- **attributed**: every call logs `operator_id`, `operator_label`, and `operator_user` through `WP_MCP_AI_Logger`.

Enforcement is two-sided: `tools/list` is filtered through `wp_mcp_ai_mcp_tools_list`, and `tools/call` re-checks the allowlist in `wp_mcp_ai_pre_execute_tool` (`wp_mcp_ai_operator_tool_forbidden`). Manage operators at **Settings → External Operators**, or with `wp mcp-ai operator <create|list|revoke|config>`. The config generator emits Hermes YAML/env, Zed `context_servers`, Claude Desktop `mcpServers`, a Claude Code `.mcp.json` fragment (native HTTP, `${VAR}` header, plus the equivalent `claude mcp add` command), and a Codex `config.toml` block (`bearer_token_env_var`, timeouts, literal `enabled_tools`). Select one with `--format=hermes|zed|claude-desktop|claude-code|codex`.

**Which tier to use.** An assistant credential is simpler and scopes per assistant. An operator credential is the better fit for an unattended agent host: independent lifecycle, a hard read-only mode, a request rate cap, and audit entries that name the operator rather than the assistant. The runbook in `docs/operations/agent-host/coding-agent-mcp-tools.md` covers both.

**Remaining gaps (real, not blockers).** Per-operator upstream identity at the public gateway; the optional A2A and fleet-hub phases.

**Private route.** For sites that must not be public, point the CLI at a tailnet-only Serve of the site (or an HTTPS alias to it) and keep the `op_` credential. Operator audience is verified against the site's canonical `home_url()`, not the request host, so the alias authenticates; emit the fragment for that host with `wp mcp-ai operator config <id> --token=… --format=… --site=https://<host>.ts.net`. The Proposal 206 private replica is a **gateway** with gateway-key auth and `<site>_<tool>` prefixes: it is the fleet-aggregation path, not a substitute for a site endpoint, and a `cred_`/`op_` token will not authenticate there. Keep the public plane unchanged.

**Do not** add a terminal, PTY, process manager, or Tailscale node manager to the plugin. That is the agent host's job and a different security boundary.

---

## 6. Security Architecture

### 6.1 The two-lock rule

Every request must satisfy both:

1. **Network lock:** the source is a tailnet node with a grant to `tag:agent-host:443`.
2. **Application lock:** the client presents a valid T3 session with the scope required by the RPC.

Neither lock is allowed to imply the other. This is the operational form of NIST SP 800-207's "no implicit trust granted to assets or user accounts based solely on their physical or network location".

### 6.2 Tailnet policy

Write the policy as **grants** (the current recommendation), with tests. Skeleton in Appendix A. Rules:

- `group:nvoos-ops` is the only source for the agent host.
- Port 443 only. SSH is a separate, break-glass grant, never bundled.
- No `autogroup:member` destination rules for the host.
- No host-to-host grants. If the private MCP replica must be reached from the agent host, add one explicit `tag:agent-host → svc:mcp-private:443` grant.
- Keep the policy file in Git, review changes, and run the policy tests before saving.
- Name tags by role and environment (`tag:agent-host`, `tag:mcp-private`), not by person.

### 6.3 Device trust

Choose one gate before the first host joins:

| Gate | Plan | Best for | Trade-off |
|---|---|---|---|
| **Device approval** | All plans | Small teams; simple onboarding; pre-approved auth keys | Per-device, not per-node; a shared device is approved once |
| **Tailnet Lock** | Documented for Personal and Enterprise | High-assurance tailnets; protection against a malicious control plane | Disablement secrets must be custodied; max 20 signing nodes; cannot be combined with device approval |

Recommendation: **device approval** for the pilot. Revisit Tailnet Lock if the tailnet moves to Enterprise or if the threat model includes the coordination plane. Record the disablement-secret custodian before enabling it.

Key expiry:

- User laptops and phones: 30–90 days.
- Tagged servers: expiry disabled by default; record the exception in the host inventory and review quarterly.
- Never disable expiry on a laptop to avoid a re-login.

### 6.4 Host hardening

| Control | Requirement |
|---|---|
| OS user | Dedicated non-admin user for T3 and agents. Never run T3 or Chrome as root. |
| Disk | Full-disk encryption (LUKS, BitLocker, FileVault). |
| Patching | Unattended security updates; reboot window; T3 updates on a pinned cadence. |
| Inbound | No public listeners. Host firewall default-deny; Tailscale traffic arrives on `tailscale0`. |
| Egress | Allow provider APIs and Git only; block arbitrary browsing where practical. |
| Endpoint protection | EDR/Defender or equivalent; alert on suspicious child processes. |
| Secrets | No production secrets. Provider keys in T3 secret references or OS keychain; GitHub via a fine-grained token or GitHub App with short expiry. |
| SSH | Key-only, no password auth; separate key; `AllowUsers` restricted; fail2ban or equivalent. |
| Backups | Encrypt `~/.t3/userdata`; repositories are recoverable from Git. Test restore. |
| Inventory | Host name, tag, owner, purpose, key-expiry exception, last review date. |

### 6.5 T3 managed policy

The managed policy is the difference between "a server with settings" and "a managed endpoint". Skeleton in Appendix B. Recommended values:

| Key | Value | Why |
|---|---|---|
| `limits.maxRuntimeMode` | `auto-accept-edits` or `approval-required` | Caps every thread, including threads created by a client that asks for more. |
| `limits.clients` | `["desktop","local-browser","remote"]` | Remote access is explicit. Removing `remote` revokes paired devices and fails startup if a Serve route remains. |
| `limits.connect` | `false` (unless OQ-3 approves the relay) | Keeps traffic on the direct WireGuard path. |
| `limits.browserCookieImport` | `false` | Prevents the agent browser from importing the user's cookies. |
| `limits.previewTunnel` | `false` | Removes remote `localhost` tunneling and port forwarding from the browser surface. |
| `limits.telemetry` | `false` | No product telemetry from the host. |
| `limits.linkedEnvironments` | `false` | No cross-host agent delegation until reviewed. |
| `limits.providers.allowedDrivers` | `["claudeAgent","codex"]` | Whitelist. Exclude `acpRegistry` unless arbitrary agents are intended. |
| `settings.defaultRuntimeMode` | `approval-required` | Safe default for new threads. |

Validate with `t3 policy check` before deployment, restart the server, and verify with `t3 policy show`. A policy that fails to load prevents startup by design.

### 6.6 Pairing and session lifecycle

1. On the host, create a one-time pairing credential: `t3 pair` (or `t3 auth pairing create`), optionally with `--scope`.
2. On the client, add an environment pointing at `https://<host>.<tailnet>.ts.net` and enter the code.
3. The client exchanges the code for its own session. The code is not reusable.
4. Revoke a lost device in **Settings → Sharing & access** or with `t3 auth session revoke <id>`.
5. Sessions unused for 30 days require re-pairing.
6. Never paste a pairing URL into a ticket, chat, screenshot, or log. Treat it as a password.

Scope guidance: start with the default grant for a trusted personal client; use narrower scopes (`orchestration:read`, `source-control:write`, `filesystem:read`, `filesystem:write`, `terminal:operate`) for shared or automation clients. Remember that `terminal:operate` and `orchestration:operate` already imply OS-user execution; withholding `access:write` is what limits credential minting.

### 6.7 Agent permission model

- Default to `approval-required` or `auto-accept-edits`; do not run `full-access` on a remote host.
- Require human approval for project scripts, worktree layout commands, and pushes whose hooks are agent-writable. T3 already enforces these paths; the policy keeps them reachable only through a person.
- Treat the host's OS user as the security boundary: `filesystem:read` can read anything that user can read, and writes stay inside the workspace root. Do not put unrelated sensitive files in that user's home.
- Disable the preview tunnel and browser cookie import. These are convenience features with a real exfiltration surface.
- Keep the agent's GitHub identity separate from the human's. Prefer a GitHub App installation token scoped to the repositories the agent needs.

### 6.8 Data handling

- **Tailscale path:** WireGuard-encrypted device-to-device; Tailscale's coordination plane sees metadata, not payload. With Tailnet Lock, node admission does not depend on trusting the coordination plane.
- **Serve:** TLS terminates on the host; the certificate is issued by Let's Encrypt through Tailscale's DNS-01 flow. The host name appears in CT logs.
- **T3 Connect:** a relay and account trust boundary. A relay token is not an environment login, but traffic does transit the relay. Decide explicitly (OQ-3).
- **Provider CLIs:** prompts, code, and tool output go to the provider under the provider's terms. This proposal does not change that; it narrows *where* the data lives.
- **Telemetry:** disabled by policy on the host. Client-side telemetry is a separate decision.

### 6.9 Logging and audit

| Source | What it answers | Where |
|---|---|---|
| Tailscale config audit log | Who changed tags, grants, key expiry, device approval, Tailnet Lock | Admin console; export where the plan allows |
| Tailscale network flow logs | Which device connected to which service, when (plan-dependent) | Admin console / log stream |
| `tailscale serve status --json` | What is actually proxied on the host | Host |
| T3 Sharing & access | Which sessions exist, when last used, revoke | T3 UI / `t3 auth --help` (session revoke) |
| `t3 service status` + journal | Service health, restarts, log path | Host |
| Host auth + EDR | SSH logins, suspicious processes | Host / SIEM |
| Git provider audit | Pushes, PRs, token use | GitHub |

Minimum alerts: host offline for 10 minutes; T3 service down; disk > 85%; new device awaiting approval; new T3 session from an unexpected client label; repeated 401/403 at Serve.

### 6.10 Threat model

| Threat | Path | Control | Residual |
|---|---|---|---|
| Stolen unlocked phone with an active session | Physical possession | Device passcode/biometrics; revoke T3 session; revoke Tailscale device; remote wipe | Until revocation, the thief has the session's scopes |
| Pairing URL/code leak | Screenshot, chat, log | One-time code; per-device issuance; treat as password; revoke session | A leak before exchange can enroll one device |
| Compromised tailnet device | Malware on a member laptop | Deny-by-default grants; device approval/lock; EDR; app-layer session required | A compromised *granted* device can reach the login page |
| Tailscale control-plane compromise | Malicious node insertion | Tailnet Lock (if enabled); device approval otherwise | Without Tailnet Lock, admission trusts the control plane |
| Prompt injection drives destructive action | Web page, repo content, tool output | Runtime-mode ceiling; approval for scripts/pushes; no production secrets; separate host; egress limits | A determined injection can still change the checkout |
| Host compromise via an exposed service | Misbound port, Funnel, router forward | Loopback bind; no Funnel; host firewall; `ss` verification | A local privilege escalation is outside this proposal |
| Host-name leak via CT logs | HTTPS enablement | Randomized tailnet name; neutral host names; decide before enabling | Names remain public forever |
| Reboot leaves the host reachable but agents queued | Windows user session absent | Linux + lingering; reboot test; health check that runs a real prompt | Provider-side auth expiry can still queue work |
| DNS rebinding / Host header attack | Browser reaches a local service | Loopback bind; Serve-only ingress; validate Host if a proxy is added | T3's own origin checks are the next layer |
| Session scope creep | Broad default grant | Per-device scopes; `access:write` discipline; managed policy cap | A full-access session is equivalent to the OS user |
| Relay data flow | T3 Connect | `connect: false`; explicit OQ-3 decision | Travel on locked-down networks may need the relay |
| Public exposure by misconfiguration | Funnel, `0.0.0.0`, UPnP | Negative tests; config review; no Funnel grant | Human error remains the top risk |

---

## 7. Industry Standards Mapping

| Standard / guidance | Relevant requirement | Control in this design |
|---|---|---|
| **NIST SP 800-207** (Zero Trust Architecture) | Access is granted per session; no implicit trust from network location; policy is dynamic and least-privilege; all communication is secured regardless of location | Tailnet grant + T3 session; deny-by-default grants; HTTPS everywhere; no "inside = trusted" |
| **NIST IR 7966** (SSH access management) | Interactive and automated SSH access must be inventoried, key-based, and auditable | SSH is a break-glass grant; key-only; separate key; host inventory; logs |
| **OWASP ASVS** (session management) | Session binding, revocation, no secrets in URLs, secure transport | Pairing secret in the URL fragment and exchanged immediately; DPoP where supported; revocable sessions; HTTPS |
| **OWASP Top 10 for LLM Applications 2025** (LLM01 prompt injection, LLM06 excessive agency) | Treat model output as untrusted; minimize agency and permissions | Runtime-mode ceiling; approval gates; scoped tools; no production secrets; separate host |
| **CIS Benchmarks** | Host hardening baseline | Dedicated user, disk encryption, patching, firewall, minimal services |
| **CA/Browser Forum / ACME** | Certificate lifecycle and transparency | Serve auto-provisions the certificate; CT-log hygiene before enabling HTTPS |

The mapping is not a certification claim. It is a design checklist: each row names the control that would be examined if the setup were audited.

---

## 8. Recommended Setup — Runbooks

> **Owner-action markers.** Steps marked **[OWNER]** require tailnet admin access. Everything else can be run on the host.

### 8.0 Tailnet pre-flight **[OWNER]**

1. Decide the tailnet DNS name. If the default is organization-identifying, select the randomized name **before** enabling HTTPS. The name cannot be changed later except between the default and the randomized name.
2. Enable **MagicDNS**.
3. Enable **HTTPS Certificates**; acknowledge the Certificate Transparency disclosure.
4. Choose **device approval** or **Tailnet Lock** (D-6). Do not enable both.
5. Create `group:nvoos-ops` and `tag:agent-host` / `tag:mcp-private`; assign tag owners.
6. Paste the policy skeleton (Appendix A), run the policy tests, save.
7. Review admin roles: Owner, Admin, Network admin, IT admin. Use the minimum for each person.
8. Turn on configuration audit logging and, if the plan includes it, network flow logs.
9. Record the tailnet name, tag owners, approvers, and key-expiry policy in the host inventory.

### 8.1 Windows workstation pilot (Option A)

Use this to prove the pattern before provisioning a host.

```powershell
# 1. Prerequisites
winget install OpenJS.NodeJS.LTS
winget install Tailscale.Tailscale
winget install T3Tools.T3Code

# 2. Tailscale
tailscale status
tailscale ip -4

# 3. Start T3 (foreground, first run)
npx t3@latest serve
# Note the printed connection string, token, and pairing URL.
# Open http://localhost:3773 and add the repository root (not src/).

# 4. Put Serve in front of the loopback port (separate elevated shell if needed)
tailscale serve --bg 3773
tailscale serve status

# 5. From the phone (Tailscale connected), open:
#    https://<host>.<tailnet>.ts.net/
```

Notes:

- T3 may try to launch Codex even when only Claude is configured. Disable unused providers in **Settings → Providers**.
- HTTPS certificates must already be enabled in the admin console (§8.0); otherwise Serve prints an enablement URL on first use.
- Use either the desktop app or a CLI server on the same T3 home, not both. The desktop app stops its local server when its last window closes; the background service is the unattended path.
- If the main screen says "No provider available" on Windows, distinguish auth from PATH: `where.exe claude`, `claude --version`, `claude auth status`, `Get-Command claude | Format-List *`. Set an absolute `binaryPath` if the service cannot see the CLI.
- `npx t3 serve --tailscale-serve` may fail to configure Serve on Windows. Configure Serve manually, as above.
- If Serve says "Logged out" after browser authentication, run `tailscale up`; if needed, restart the Tailscale service from an elevated shell, then `tailscale up` again.
- Pin the T3 version for a pilot (`npx t3@<version>`) and read release notes before updating.

### 8.2 Linux dedicated host (Option B — recommended)

```bash
# 1. Base packages + Tailscale
sudo apt-get update && sudo apt-get install -y curl git jq ufw
curl -fsSL https://tailscale.com/install.sh | sh

# 2. Join the tailnet (the tag must already exist in tagOwners)
sudo tailscale up --advertise-tags=tag:agent-host
# Approve the device (or sign it, under Tailnet Lock) in the admin console.

# 3. Firewall (tailscale0 exists after step 2)
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow in on tailscale0
sudo ufw enable

# 4. Let the operator use the Tailscale CLI without root (Serve/status)
sudo tailscale set --operator="$USER"

# 5. T3 CLI + background service
npm install -g t3
# If the global prefix is not user-writable, use npx or a user-owned prefix; do not sudo npm.
t3 service install
sudo loginctl enable-linger "$(id -un)"
t3 service status

# 6. Serve on 443, proxying to loopback
tailscale serve --bg 3773
tailscale serve status

# 7. Verify the bind is loopback-only
ss -ltnp | grep 3773
# Expected: 127.0.0.1:3773, not 0.0.0.0:3773
```

Optional but recommended for a host under memory pressure:

```bash
t3 service protect   # previews OOM-killer protection; optionally protects Tailscale/SSH too
```

Create the managed policy (Appendix B) at `/etc/t3code/policy.json`, then:

```bash
t3 policy check /etc/t3code/policy.json

t3 service restart
t3 policy show
```

### 8.3 WSL2 variant

Two valid shapes:

- **Windows Tailscale + T3 in WSL (recommended for a workstation):** sign in to Tailscale on Windows, keep WSL localhost forwarding enabled, run T3 in WSL bound to `127.0.0.1:3773`, and run `tailscale serve --bg 3773` on Windows. The Serve proxy reaches the forwarded port.
- **Tailscale inside WSL:** WSL joins as its own node. This is a second device to approve, inventory, and expire. It also complicates MagicDNS and route selection. Use it only if the Windows host must not join the tailnet.

Keep repositories inside the Linux filesystem if the agent operates on them from Linux; crossing the `/mnt/c` boundary is slow and can produce permission surprises.

### 8.4 Container variant (sketch)

There is no assumed official image. Build one so the toolchain is reproducible:

```dockerfile
FROM node:22-bookworm-slim
RUN apt-get update \
 && apt-get install -y --no-install-recommends git openssh-client ca-certificates curl jq \
 && rm -rf /var/lib/apt/lists/*
RUN npm install -g t3
RUN useradd -m -s /bin/bash agent
USER agent
WORKDIR /workspace
ENV T3CODE_HOST=127.0.0.1
ENV T3CODE_PORT=3773
EXPOSE 3773
CMD ["t3", "serve"]
```

```yaml
services:
  t3:
    build: .
    restart: unless-stopped
    ports:
      - "127.0.0.1:3773:3773"
    volumes:
      - ./t3-home:/home/agent/.t3
      - ./workspace:/workspace
```

Run `tailscale serve --bg 3773` on the Docker host, not in the container. Provider authentication must be completed inside the container's environment; the CLI's credentials live in the mounted T3 home. Do not run the container as root.

### 8.5 Phone pairing

1. Install Tailscale on the phone and sign in to the same tailnet.
2. Install the T3 mobile app.
3. On the host, create a pairing credential: `t3 pair`.
4. In the app, add an environment: `https://<host>.<tailnet>.ts.net`.
5. Enter the pairing code. The app exchanges it for its own session.
6. On Android, order routes LAN → Tailscale → T3 Connect so direct routes get a chance first.
7. Confirm the session appears in **Settings → Sharing & access**; label it with the device name.

### 8.6 Multiple hosts and Tailscale Services (Phase 4)

Prerequisites: Tailscale v1.86+ on service hosts, tagged hosts, and admin approval (or an `autoApprovers` policy).

```bash
# On each tagged host, advertise the same service
tailscale serve --service=svc:agent-pool --https=443 127.0.0.1:3773
tailscale serve status --json
```

```json
"autoApprovers": {
  "services": {
    "svc:agent-pool": ["tag:agent-host"]
  }
}
```

Grant access to the service, not to individual hosts:

```json
{
  "src": ["group:nvoos-ops"],
  "dst": ["svc:agent-pool"],
  "ip": ["443"]
}
```

Maintenance: `tailscale serve drain svc:agent-pool`, wait for connections to close, update, re-advertise. Do not remove the endpoint before draining.

T3's client-side load balancing (per client, with Prefer/Normal/Less often/Manual) can then select a host for new threads in shared projects. Name environments with a machine qualifier (e.g. `nvoos — agent-1`) so clients that do not group by environment remain distinguishable.

### 8.7 Co-hosting the private MCP plane (optional, gated on Proposal 206 Phase 3)

- Use a separate tag (`tag:mcp-private`) and a separate hostname or `svc:` name. Do not path-mount the T3 SPA under a subpath; absolute asset paths and WebSocket routing are fragile.
- Run the private gateway replica on `127.0.0.1:8787` and `tailscale serve --bg --https=8443 8787` (or put it on its own host/service name with 443).
- Keep the public gateway unchanged (Proposal 206 D-1). The agent host is not the public gateway.
- Grant `tag:agent-host → svc:mcp-private:443` only if agents must call MCP tools directly. Otherwise, keep the planes disconnected.
- If a proxy is added in front of the private gateway, bind it to loopback and trust `Tailscale-User-*` headers only there.

### 8.8 Reboot and unattended-operation matrix

| Component | Windows | Linux | macOS |
|---|---|---|---|
| Tailscale | Service starts at boot | Service starts at boot | Starts at login |
| Serve config (`--bg`) | Resumes after reboot / `tailscale up` | Resumes after reboot / `tailscale up` | Resumes after reboot |
| T3 server | `t3 service install` → Task Scheduler, signed-in only | systemd user service + lingering | LaunchAgent, login only |
| Provider auth | May be unavailable before interactive login; requests queue | Works under lingering if credentials are non-interactive; test it | May require an unlocked login session |
| Unattended verdict | **Not reliable** | **Recommended** | Not recommended |

Test gate: reboot the host, do **not** log in, and send a trivial prompt from the phone. A host that answers the web UI but queues the prompt has not passed.

### 8.9 Revocation and offboarding

1. Revoke the T3 session: **Settings → Sharing & access** or `t3 auth session revoke <id>`.
2. Revoke the Tailscale device: admin console → Machines → remove, or expire the key.
3. If the host is compromised: isolate it from the tailnet, snapshot for forensics, rotate provider keys and the GitHub token, remove the SSH key from `authorized_keys`, and rebuild from the image.
4. Remove the host from the inventory; if it was a service host, drain it first.
5. Record the incident and the timeline in the operations log.

---

## 9. Verification Matrix

Run these before declaring the pilot successful. Positive tests prove the path; negative tests prove the boundary.

| # | Test | Expected |
|---|---|---|
| 1 | `tailscale status` on host and phone | Both connected to the same tailnet |
| 2 | `tailscale serve status --json` on host | HTTPS 443 → `http://127.0.0.1:3773` |
| 3 | `curl -I https://<host>.<tailnet>.ts.net/` from the phone | HTTP 200/3xx; TLS valid |
| 4 | Phone T3 app adds the environment and pairs | Environment visible; thread can run |
| 5 | `ss -ltnp \| grep 3773` on host | Only `127.0.0.1:3773` |
| 6 | `t3 policy show` | Fingerprint present; policy loaded |
| 7 | Reboot (Linux) without login; send a prompt | Prompt executes; no queue stall |
| 8 | `tailscale funnel status` | No Funnel configured |
| 9 | A tailnet member **not** in `group:nvoos-ops` tries 443 | Connection refused/timeout |
| 10 | The agent host tries to reach another agent host on 443 | Denied |
| 11 | A revoked T3 session reconnects | Rejected; re-pair required |
| 12 | A used pairing code is presented again | Rejected |
| 13 | Remove `remote` from `limits.clients` while a Serve route exists | T3 refuses startup (fail-closed) |
| 14 | From outside the tailnet, resolve the FQDN and attempt TCP 443 | No route / timeout; no public listener |
| 15 | Attempt SSH from a non-ops device | Denied by tailnet grant and host config |
| 16 | Check the CT log entry for the host name | Only the intended, non-sensitive name |

Document the results with timestamps and the host version. A failed negative test is a release blocker, not a cosmetic issue.

---

## 10. Operations

### 10.1 Routine checks

| Cadence | Check |
|---|---|
| Daily (automated) | Host online; T3 service active; disk < 85%; Serve route present |
| Weekly | New devices/sessions review; failed-auth anomalies; T3/provider updates available |
| Monthly | Tag inventory; key-expiry exceptions; backup restore sample; policy diff |
| Quarterly | Access review (group membership, tag owners, approvers); Tailnet Lock signing nodes (if enabled); rotate long-lived credentials |

### 10.2 Upgrade policy

- Pin T3 to a known version; read release notes; update during a maintenance window; re-run the verification matrix after a minor update.
- Keep Tailscale current; subscribe to security bulletins.
- Keep provider CLIs current, but pin if a change breaks non-interactive auth.
- Managed policy keys can change between T3 versions. Upgrade T3 **before** deploying a policy that uses newer keys; an unknown key prevents startup.

### 10.3 Incident playbooks

| Incident | First 15 minutes | Recovery |
|---|---|---|
| Lost phone with an active session | Revoke the T3 session; revoke the Tailscale device; remote wipe | Re-pair a new device; review audit logs |
| Pairing code leaked | Revoke any unexpected session; issue a new code per device | Confirm no unknown environment was added |
| Host appears online but agents stall | Check `t3 service status`, provider auth, and user session | Restart the service; re-authenticate the provider; consider Linux migration |
| Tailscale outage | Direct tailnet path is down; relay may still work if enabled | Use the relay only if approved; otherwise wait; do not enable Funnel |
| Host compromise | Isolate, snapshot, revoke keys and sessions | Rebuild from image; rotate all host credentials |
| Tailnet policy mistake | Roll back the policy file from Git; re-run tests | Post-incident review; add a policy test |

### 10.4 Availability expectations

- Tailscale path: dependent on the coordination plane for key/policy distribution and on DERP relays for NAT traversal; established direct paths survive brief control-plane outages.
- T3 server: dependent on the host and the provider CLIs.
- Provider APIs: the dominant external dependency. A provider outage is not a host outage; surface it as such.

Do not promise "always on" for a single host. Promise "reachable when the host and provider are healthy", and monitor those two things separately.

---

## 11. Cost and Effort

### 11.1 Recurring cost

| Item | Cost | Notes |
|---|---|---|
| Tailscale Personal | $0 up to 6 users | Non-commercial; sufficient for a solo operator |
| Tailscale Standard | $8/user/month | Team policy, audit, support |
| Tailscale Premium | $18/user/month | Higher limits and posture features |
| Tagged devices | 50 included; $1/resource/month after | Servers only; do not tag user devices |
| T3 Connect | Free up to 3 hosts; Pro 10; Premier 100 | Only if the relay is approved |
| Agent host (mini PC) | ~$300–700 one-off | Estimate; depends on RAM/CPU and local pricing |
| Agent host (cloud VM) | ~$10–40/month | Estimate; egress and provider costs separate |
| Provider subscriptions | Existing | Claude/Codex plans are unchanged |

### 11.2 Effort

| Phase | Work | Effort |
|---|---|---|
| 0 | Tailnet hygiene, policy, device trust, audit | 0.5 dev-day |
| 1 | Workstation pilot + phone pairing + negative tests | 0.5–1 dev-day |
| 2 | Dedicated Linux host, managed policy, scoped credentials, reboot test | 1–2 dev-days |
| 2b | Tool-plane integration: dedicated assistant, credential, CLI MCP config, negative tests | 0.5 dev-day |
| 3 | Optional private MCP co-hosting (gated on 206 Phase 3) | 1–2 dev-days |
| 4 | Tailscale Services pool, drain runbook, monitoring | 2–4 dev-days |
| — | **Recommended baseline (0–2b)** | **2.5–5 dev-days** |
| — | **Full end state (0–4)** | **9–13 dev-days** |

---

## 12. Phased Implementation Plan

### Phase 0 — Tailnet hygiene (0.5 day)

- [ ] Choose the tailnet name; enable MagicDNS and HTTPS.
- [ ] Choose device approval or Tailnet Lock; record the custodian.
- [ ] Create groups, tags, and tag owners.
- [ ] Add the grants and policy tests; save; export the policy to Git.
- [ ] Enable audit logging; record the inventory fields.
- **Exit gate:** policy tests pass; an unlisted member cannot reach a test port.

### Phase 1 — Workstation pilot (0.5–1 day)

- [ ] Install Tailscale, T3, and the provider CLI on the workstation.
- [ ] Add the repository root; run a trivial thread.
- [ ] Configure Serve (`--bg`) and verify loopback-only binding.
- [ ] Pair the phone; run a prompt from cellular.
- [ ] Run verification tests 1–8 and 13–15.
- **Exit gate:** phone works over cellular; no public listener; no Funnel; the user accepts the laptop's availability limits.

### Phase 2 — Dedicated agent host (1–2 days)

- [ ] Provision the host (mini PC or VM); encrypt the disk; patch.
- [ ] Create the non-admin agent user; install Tailscale, Node, T3, Git, provider CLIs.
- [ ] Tag the host; approve/sign it; install the service with lingering.
- [ ] Configure Serve; install the managed policy; validate with `t3 policy check`.
- [ ] Create the scoped GitHub identity and provider keys; confirm non-interactive auth.
- [ ] Run verification tests 1–16, including a reboot without login.
- **Exit gate:** reboot test passes; policy loaded; secrets scoped; inventory complete.

### Phase 2b — Tool-plane integration (0.5 day)

- [ ] Create the dedicated assistant and curated tool list (read-only first), or create an External Operator credential with `--mode=read` for an unattended host.
- [ ] Issue the credential; store it in the host's secret store, not in shell history.
- [ ] Configure Claude Code and Codex with the site's native MCP endpoint (or the private replica); add `enabled_tools` as a second gate.
- [ ] Verify `tools/list` equals the scoped list; a non-allowlisted call returns 403.
- [ ] Run a read-only tool from a T3 thread; confirm the audit entry names the credential (and, for an operator, the operator label).
- **Exit gate:** the agent sees only the curated tools; write tools are absent; attribution is visible.

### Phase 3 — Private MCP co-hosting (1–2 days, gated on 206 Phase 3)

- [ ] Add `tag:mcp-private` and a `svc:` name or second hostname.
- [ ] Deploy the private gateway replica on `127.0.0.1:8787`.
- [ ] Serve it on 443 or 8443; add the explicit grant from the agent host if needed.
- [ ] Re-run Proposal 206's private-plane tests; confirm the public plane is unchanged.
- **Exit gate:** 206 Phase 3 acceptance plus this proposal's negative tests.

### Phase 4 — Pooled endpoint (2–4 days, gated on a second host)

- [ ] Define `svc:agent-pool`; add auto-approval for `tag:agent-host`.
- [ ] Advertise both hosts; approve; verify the stable name.
- [ ] Rehearse drain, upgrade, and re-advertise.
- [ ] Enable T3 client load balancing where useful; name environments with a machine qualifier.
- [ ] Add monitoring for service host count and health.
- **Exit gate:** one host can be drained without breaking the endpoint; failover tested.

---

## 13. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| T3 is young and changes quickly | High | Medium | Pin versions; read release notes; managed policy validated per release; keep the previous version installable |
| Windows user-session trap | High | Medium | Linux for unattended; reboot test; health check that runs a prompt |
| Tailscale control-plane dependency | Low | High | Direct paths survive brief outages; documented fallback; Tailnet Lock for admission assurance |
| CT-log host-name leak | Medium | Low–Medium | Randomized tailnet name; neutral host names; decide before enabling HTTPS |
| Pairing code leakage | Medium | High | One-time per-device codes; treat as passwords; session revocation |
| Prompt injection + excessive agency | Medium | High | Runtime ceiling; approval gates; no production secrets; separate host; egress limits |
| Policy drift / over-tagging | Medium | Medium | GitOps policy; tests; monthly tag inventory |
| Relay data-flow surprise | Low | High | `connect: false` unless OQ-3 approves; document the exception |
| Serve/WebSocket compatibility regression | Low | High | Phase 1 gate; pin Tailscale/T3; fall back to SSH or relay if needed |
| Host compromise | Low | High | Disk encryption, EDR, scoped credentials, rebuild-from-image, key rotation |

---

## 14. Decision Required

Approve **Phases 0–2b** (2.5–5 dev-days) to establish the tailnet policy, prove the workstation pilot, move production to a dedicated Linux agent host with a managed T3 policy, and give the agent a curated tool plane through a dedicated assistant credential or a read-only External Operator credential.

Defer **Phase 3** until Proposal 206 Phase 3 is approved (private MCP plane). Defer **Phase 4** until a second agent host exists.

The decision also records:

- **OQ-3**: whether T3 Connect relay traffic is permitted (recommended: no).
- **OQ-4**: device approval or Tailnet Lock (recommended: device approval for the pilot).
- **OQ-6**: whether the agent host may touch production secrets (recommended: no).
- **OQ-9**: Linux as the unattended standard (recommended: yes).
- **OQ-11**: the initial tool profile (recommended: read-only estate tools; no writes until the pilot proves the boundary).

---

## Appendix A — Tailnet Policy Skeleton (huJSON)

Replace the placeholder identities and validate in the policy editor before saving. Tailscale's `tests` block is part of the gate, not documentation.

```json
{
  "groups": {
    "group:nvoos-ops": ["owner@example.com"],
    "group:contractors": ["contractor@example.com"]
  },

  "tagOwners": {
    "tag:agent-host": ["group:nvoos-ops"],
    "tag:mcp-private": ["group:nvoos-ops"]
  },

  "grants": [
    {
      "src": ["group:nvoos-ops"],
      "dst": ["tag:agent-host"],
      "ip": ["443"]
    },
    {
      "src": ["group:nvoos-ops"],
      "dst": ["svc:mcp-private"],
      "ip": ["443"]
    }
  ],

  "tests": [
    { "src": "group:nvoos-ops",     "accept": ["tag:agent-host:443"] },
    { "src": "group:contractors",   "deny":   ["tag:agent-host:443"] },
    { "src": "tag:agent-host",      "deny":   ["tag:agent-host:443"] },
    { "src": "group:nvoos-ops",     "accept": ["svc:mcp-private:443"] }
  ]
}
```

Notes:

- The `svc:mcp-private` grant and test are valid only after the service exists (Phase 3). Remove them until then.
- SSH is deliberately absent. If break-glass SSH is required, add a separate grant for `tag:agent-host` on 22, limited to a named group, and document it.
- Grants govern tailnet traffic only. They do not restrict the host's internet egress.

## Appendix B — T3 Managed Policy Skeleton

Deploy to `/etc/t3code/policy.json` (Linux), `C:\Program Files\T3Code\policy.json` (Windows), or `/Library/Application Support/T3Code/policy.json` (macOS). Use one source only.

```json
{
  "schemaVersion": 1,
  "organization": "NV oOS",
  "limits": {
    "maxRuntimeMode": "auto-accept-edits",
    "clients": ["desktop", "local-browser", "remote"],
    "connect": false,
    "browserCookieImport": false,
    "previewTunnel": false,
    "telemetry": false,
    "linkedEnvironments": false,
    "providers": {
      "allowedDrivers": ["claudeAgent", "codex"]
    }
  },
  "settings": {
    "defaultRuntimeMode": { "value": "approval-required", "locked": false }
  }
}
```

Validate, restart, and verify:

```bash
t3 policy check /etc/t3code/policy.json
t3 service restart
t3 policy show
```

If you later need the relay, set `"connect": true` **and** record the data-flow decision. If you need to disable remote access entirely, remove `"remote"` from `clients`; T3 will revoke paired devices and refuse to start while a Serve route still forwards to it.

## Appendix C — Host Checklist

- [ ] Dedicated non-admin user; no root execution
- [ ] Full-disk encryption
- [ ] Unattended security updates
- [ ] Host firewall default-deny inbound
- [ ] Tailscale installed, tagged, approved/signed
- [ ] `tailscale serve --bg 3773` configured
- [ ] T3 bound to `127.0.0.1:3773` (`ss` verified)
- [ ] T3 service installed; lingering enabled (Linux)
- [ ] Managed policy validated and loaded
- [ ] Provider CLIs authenticated non-interactively
- [ ] Separate GitHub identity; scoped token
- [ ] No production secrets in the host environment
- [ ] `connect: false` unless relay approved
- [ ] Backup of `~/.t3/userdata` tested
- [ ] Inventory entry: host, tag, owner, purpose, expiry exception, review date
- [ ] Revocation runbook rehearsed

## Appendix D — Command Cheat Sheet

```bash
# Tailscale
tailscale status
tailscale ip -4
tailscale serve --bg 3773
tailscale serve status --json
tailscale serve reset
tailscale funnel status
tailscale whois <ip>            # identity of a peer
tailscale netcheck              # NAT/DERP quality

# T3
t3 serve
t3 pair
t3 status --json
t3 service install
t3 service status
t3 service restart
t3 policy check /etc/t3code/policy.json
t3 policy show
t3 auth --help
t3 auth session revoke <id>
t3 doctor --dry-run

# Host verification
ss -ltnp | grep 3773
systemctl --user status t3code.service
journalctl --user -u t3code.service -n 100
```

## Appendix E — Sources

Primary sources and the full evidence ledger are in
[`207-tailscale-remote-agent-access-research.md`](./207-tailscale-remote-agent-access-research.md).
Key references:

- T3 Code: remote access, background service, managed policy, internals (`05_remote`, `04_environment-auth`).
- Tailscale: Serve CLI, grants/ACL policy, tags, device approval, Tailnet Lock, key expiry, HTTPS certificates, Services.
- Standards: NIST SP 800-207, NIST IR 7966, OWASP ASVS, OWASP Top 10 for LLM Applications 2025, CIS Benchmarks.
- Practitioner: the linked Ardalis article (2026-08-19).
