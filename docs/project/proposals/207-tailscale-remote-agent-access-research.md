# Proposal 207 — Research Ledger: Tailscale Remote Access for Coding Agents

**Date:** 2026-12-14
**Companion to:** [`207-tailscale-remote-agent-access-proposal.md`](./207-tailscale-remote-agent-access-proposal.md)
**Method:** Primary-source review of T3 Code documentation and internals, Tailscale product documentation, and the linked practitioner article, plus a standards review (NIST, OWASP, CIS). No host was provisioned and no live tailnet was modified for this research; product behaviour is taken from current documentation and labelled accordingly.

**Evidence labels**

- **[verified]** — stated in a primary source or directly observed in documentation.
- **[inferred]** — a conclusion drawn from verified facts; not directly stated by the vendor.
- **[open]** — requires a live spike to resolve.

---

## 1. Executive Findings

1. **T3 Code is a client/server system, and routes are not the security boundary.** The server owns the workspace and agent processes; Tailscale, SSH, LAN, and T3 Connect only change how a client reaches it. T3's own internals call routes "untrusted hints" and require the client to verify that a route answers as the expected environment before sending credentials. **[verified]**
2. **T3 has a real application authorization layer.** The environment issues scoped sessions; pairing delegates scopes; exchange can narrow but never widen; DPoP binds tokens to a client key; every RPC declares and checks its required scope. **[verified]**
3. **Tailscale supplies transport and device identity, not application authorization.** A tailnet grant decides whether a device can open a port. It does not decide which T3 session is acting or what the agent may do. The two layers are complementary, not substitutes. **[verified]**
4. **`tailscale serve` is the correct ingress.** It terminates TLS with a Tailscale-managed certificate, proxies only to `http://127.0.0.1`, and persists across reboot with `--bg`. Funnel is public, carries no identity headers, and is explicitly unsuitable. **[verified]**
5. **T3 managed policy is the main lever for a managed endpoint.** It enforces defaults and limits for every client, including runtime-mode ceilings, allowed providers, T3 Connect, cookie import, preview tunneling, linked environments, and telemetry. It fails closed: an invalid policy prevents startup. **[verified]**
6. **Removing `remote` from allowed clients is a genuine kill switch.** T3 revokes paired devices and refuses startup if a Tailscale Serve route still forwards to it. **[verified]**
7. **Unattended operation is a Linux story.** Linux uses a systemd user service with lingering; macOS starts at login and stops at logout; Windows uses Task Scheduler while signed in. The linked article's reboot experience (reachable but queued) matches the Windows limitation. **[verified]**
8. **Tailnet policy should be grants, not legacy ACLs.** Tailscale recommends grants for all new policy files and supports policy tests. Tags are for servers, not user devices. **[verified]**
9. **Device approval and Tailnet Lock are mutually exclusive.** Device approval is available on all plans; Tailnet Lock is documented for Personal and Enterprise and requires trusted signing nodes plus custodied disablement secrets. **[verified]**
10. **HTTPS enablement has a permanent naming consequence.** Machine names and the tailnet DNS name are published to the Certificate Transparency ledger; the tailnet name cannot be changed later except between the default and the randomized name. Decide before enabling. **[verified]**
11. **Tailscale Services is the right scale-out primitive, not the starting point.** It provides a stable MagicDNS name and TailVIP backed by multiple tagged hosts, with approval and drain semantics; hosts must be tagged, the protocol is TCP-only, and hosts need v1.86+. **[verified]**
12. **The practitioner article is a valid personal setup but omits the controls that make it production-safe.** It covers Serve, pairing, and reboot behaviour; it does not cover grants, tags, device trust, managed policy, host hardening, or negative testing. **[verified from the article; gap analysis is inferred]**

---

## 2. T3 Code

### 2.1 Product model

- T3 Code provides an interface for coding agents (Claude Code, Codex, Cursor, Grok, OpenCode, and others) and separates the **T3 server** (code, tools, credentials) from **T3 clients** (browser, desktop, mobile). **[verified]**
- A host can be reached over multiple routes (LAN, Tailscale, VPN, public URL, SSH, T3 Connect). T3 learns LAN and Tailscale routes when network access is enabled and can switch routes. **[verified]**
- The host must stay awake and running while remote work is in progress. **[verified]**

### 2.2 Remote access routes

| Route | How it works | Security-relevant behaviour |
|---|---|---|
| **Tailscale HTTPS** | `t3 serve --tailscale-serve` or manual `tailscale serve --bg 3773` | Tailnet-only; TLS via Tailscale; T3 still authenticates the client. `--tailscale-serve-port` if 443 is taken; remove with `tailscale serve --https=443 --set-path=/ off`. |
| **LAN** | `t3 up --lan` / `t3 serve --lan` | Binds beyond loopback; anyone on the network can reach the port, gated by pairing. Not recommended for untrusted networks. |
| **T3 Connect** | Account-based relay; `t3 up` / desktop toggle | Relay and cloud identity are a separate trust boundary. Free accounts link 3 hosts; Pro 10; Premier 100. A relay token is never an environment login. |
| **SSH** | Desktop-managed SSH; runtime at `~/.t3/runtime`; automatic port forwarding | Desktop-first; requires provider CLIs on a non-interactive login shell's `PATH`; 2FA/Duo hosts may need `ControlMaster`. |
| **Hosted web** | `app.t3.codes` | Requires an HTTPS endpoint (T3 Connect or Tailscale HTTPS). Plain HTTP LAN pairing works only in a local browser or the desktop/mobile app. |

**[verified]** from `docs/user/remote-access.md`.

### 2.3 Identity, sessions, and scopes

- The environment keeps its ID across restarts and endpoint changes. Routes do not change the execution model. **[verified]**
- Pairing delegates scopes; exchanging a bootstrap credential can narrow a grant, never widen it. **[verified]**
- `access:write` is required to mint credentials; every scope the new credential carries must be held by the caller. Revocation is not capped by the caller's scopes. **[verified]**
- Scoped tokens can be requested with `--scope` on `t3 pair`, `t3 auth pairing create`, or `t3 auth session issue` (e.g. `orchestration:read`, `source-control:write`, `filesystem:read`, `filesystem:write`, `terminal:operate`, `relay:configure`). **[verified]**
- Browser cookies, bearer tokens, and DPoP tokens share the scoped session model. DPoP binds tokens to a proof key; an invalid proof must fail rather than fall back to bearer. **[verified]**
- WebSocket tickets are minted over authenticated HTTP so long-lived tokens never appear in socket URLs. **[verified]**
- Paired devices stay signed in while active; sessions unused for 30 days must re-pair. **[verified]**
- Pairing credentials are one-time. Pairing URLs and codes should be treated as passwords. **[verified]**

### 2.4 Managed policy

- A managed policy sets defaults, locks settings, and restricts capabilities for every user on a machine. It is enforced by the server for all clients. **[verified]**
- Sources: macOS device profile or `/Library/Application Support/T3Code/policy.json`; Windows GPO/registry or `C:\Program Files\T3Code\policy.json`; Linux `/etc/t3code/policy.json`. Use one source. **[verified]**
- T3 refuses to start if a policy is unreadable, invalid, uses unknown keys from a newer version, or conflicts with another source. Validate with `t3 policy check`; inspect with `t3 policy show`. **[verified]**
- Limits include `maxRuntimeMode`, `clients`, `connect`, `webhookTasks`, `browserCookieImport`, `previewTunnel`, `worktreeLayoutCommands`, `linkedEnvironments`, `telemetry`, `providers.allowedDrivers`, provider instance pinning, and update mode/feed. **[verified]**
- `maxRuntimeMode` caps all threads (`approval-required`, `auto-accept-edits`, `auto`, `full-access`); threads above the cap cannot run until lowered. **[verified]**
- Omitting `remote` from `clients` restricts the server to loopback, revokes paired devices, disables LAN/Tailscale Serve/T3 Connect, and refuses startup if a Tailscale Serve route still forwards to T3 Code. **[verified]**
- Policies do not cover provider CLIs, WSL distro policy (a server started inside WSL reads that distro's policy), or local administrators/port forwarding. OS/MDM controls remain necessary. **[verified]**

### 2.5 Background service and platform behaviour

- `t3 service install` installs and starts a background user service; `t3 service status` reports health and the log path; `t3 service restart` switches to a newly installed version. **[verified]**
- Linux requires systemd user services with lingering (`sudo loginctl enable-linger "$(id -un)"`). Never run T3 Code as root; Chrome's sandbox rejects root. **[verified]**
- macOS starts at login and stops at logout. Keep the Mac logged in and awake for unattended access. **[verified]**
- Windows runs windowless via Task Scheduler while signed in and auto-restarts on exit. Lock the screen instead of signing out for unattended access. **[verified]**
- `t3 service protect` previews OOM-killer protection and can optionally protect Tailscale and SSH. **[verified]**
- `service.env` in the T3 home can set `T3CODE_PORT`, `T3CODE_HOST`, etc.; values are literal; `chmod 600` if it holds secrets. **[verified]**

### 2.6 Known traps from the practitioner article

- T3 may attempt to launch Codex when only Claude is configured, producing `ProviderAdapterProcessError` / `spawn codex ENOENT`. Disable unused providers in **Settings → Providers**. **[verified]**
- "No provider available" on Windows can be an auth problem or a PATH/executable-visibility problem. `where.exe claude`, `claude --version`, `claude auth status`, and `Get-Command claude` distinguish them. **[verified]**
- `t3 serve --tailscale-serve` can fail on Windows with `TailscaleCommandSpawnError`. Configure Serve manually with `tailscale serve --bg 3773`. **[verified]**
- After browser authentication, Serve can still report "Logged out". Run `tailscale up`; if needed, restart the Tailscale service from an elevated shell, then `tailscale up` again. **[verified]**
- Reboot: Tailscale and a `--bg` Serve config can resume; an `npx t3 serve` process does not. A Windows host can appear reachable while agent work queues until the user logs in. **[verified]**
- Multi-workstation: each host gets its own Tailscale hostname; each client/environment relationship needs its own pairing credential; naming environments with a machine qualifier helps disambiguate duplicate projects. **[verified]**

---

## 3. Tailscale

### 3.1 Serve

- `tailscale serve` shares a local service within the tailnet. It offers HTTPS/HTTP reverse proxy, file server, and static text modes. **[verified]**
- HTTPS mode uses an automatically provisioned TLS certificate; the daemon terminates TLS. **[verified]**
- For reverse proxying, only `http://127.0.0.1` targets are supported. **[verified]**
- `--bg` runs persistently; Serve resumes after reboot or `tailscale up`. Without `--bg`, Serve must be restarted manually. **[verified]**
- `tailscale serve status --json` reports the active configuration; `reset` clears it; `off` removes a specific mapping. **[verified]**
- Serve adds `Tailscale-User-Login`, `Tailscale-User-Name`, and `Tailscale-User-Profile-Pic` on user-device traffic, strips inbound `Tailscale-*` headers, and does not populate user headers for tagged devices. When using these headers for authentication, bind the backend to localhost. **[verified]**

### 3.2 Funnel

- Funnel exposes a service publicly through relay servers; it requires TLS, MagicDNS, and a `funnel` node attribute. **[verified]**
- It supports ports 443, 8443, and 10000; traffic is bandwidth-limited; it does not add identity headers. **[verified]**
- Rejected for this design: public exposure and no device identity. **[inferred from verified behaviour]**

### 3.3 Services

- A Tailscale Service has a MagicDNS name, a TailVIP, a resource definition, and one or more hosts. **[verified]**
- Hosts must use a tag-based identity; a user-authenticated device cannot be a service host. **[verified]**
- Hosts need Tailscale v1.86+; TCP is the only supported transport; approval is required unless an `autoApprovers` policy applies. **[verified]**
- `tailscale serve --service=svc:<name> --https=443 <target>` configures and advertises a host; `drain` stops new connections while existing ones close; `advertise` brings a host back. **[verified]**
- Services are valid destinations in grants and in policy tests. **[verified]**
- Clients on Tailscale 1.94+ do not need `accept-routes` to use Services; Linux 1.93 or earlier does. **[verified]**

### 3.4 Grants, tags, and policy tests

- Tailscale recommends grants for all new tailnet policy files; ACLs remain supported indefinitely but receive no new features. **[verified]**
- Grants are deny-by-default, directional, and locally enforced. **[verified]**
- Tags identify non-user devices; applying a tag removes the user identity. Tag owners are defined in `tagOwners`. **[verified]**
- 50 tagged devices are included on all plans; additional tagged resources are $1/resource/month. **[verified]**
- Tagged devices have key expiry disabled by default. **[verified]**
- Policy tests (`tests`) verify `accept`/`deny` outcomes before saving. **[verified]**
- Best practice: descriptive tag names by role/environment; do not tag user devices; document tag conventions; audit tags. **[verified]**

### 3.5 Device trust and key lifecycle

- Device approval is available on all plans. A device awaiting approval cannot send or receive traffic. Auth keys can be pre-approved; the API can automate approval via the `nodeNeedsApproval` webhook. **[verified]**
- Tailnet Lock requires new node keys to be signed by trusted signing nodes. It is documented for Personal and Enterprise plans, supports a maximum of 20 signing nodes, and requires secure custody of disablement secrets. **[verified]**
- Tailnet Lock and device approval are mutually exclusive. **[verified]**
- Key expiry defaults to 180 days; admins can set 1–180 days; tagged devices default to no expiry; expired devices can be temporarily extended for 30 minutes. **[verified]**

### 3.6 HTTPS and naming

- HTTPS requires MagicDNS and the HTTPS Certificates feature. **[verified]**
- Enabling HTTPS publishes machine names and the tailnet DNS name to the Certificate Transparency ledger. **[verified]**
- A randomized tailnet DNS name can be selected; the tailnet name cannot be changed later except between the default and the randomized name. **[verified]**
- Certificates are 90-day Let's Encrypt certificates; `tailscale cert` produces files the admin must renew, while the Caddy integration renews automatically. Serve provisions its certificate automatically; confirm renewal behavior in the pilot. **[verified for the certificate lifecycle; renewal-by-Serve is inferred]**

### 3.7 MCP direction and the tool plane

- T3's "Outside agents" documentation exposes T3's own `/mcp` so external agents can read projects/threads and launch or message threads. The examples add T3 to Claude Code and Codex as an MCP server. T3 is the **server** in that relationship. **[verified]**
- T3 is not documented as an MCP **client** that consumes third-party MCP servers. Do not assume the plugin can be added to T3 directly. **[inferred; open if T3 ships outbound MCP]**
- Claude Code is an MCP client: `claude mcp add --transport http <name> <url> --header "Authorization: Bearer …"`. It supports HTTP/SSE/stdio/WebSocket, OAuth, tool search, and per-tool permissions. **[verified]**
- Codex is an MCP client: `[mcp_servers.<name>]` with `url`, `bearer_token_env_var`, `http_headers`, `enabled_tools`, `disabled_tools`, and `default_tools_approval_mode`. **[verified]**
- The plugin already scopes `tools/list` to the assistant: `mcp_tools_list()` resolves the assistant, applies token scope, and builds the list from `$assistant_config['tools']`; `handle_tools_list()` does the same for the REST path. A direct call outside the allow-list returns `wp_mcp_ai_tool_forbidden` (403). **[verified in code]**
- The public gateway is a different credential model: callers authenticate with a gateway public key, and the gateway forwards with Fleet Operator tokens. Assistant and operator credentials apply to the site's native MCP endpoint. Do not conflate the two. **[verified from the gateway README]**
- Consequence: a dedicated assistant plus an assistant credential gives a server-filtered tool surface today on the native endpoint. **[inferred]**
- Proposal 024 is largely **shipped**: `addons/fleet-operator` provides `op_` operator credentials (audience binding, tool allowlist, read-only mode, rate limit, expiry, revocation) and audit attribution, with `tools/list` filtered via `wp_mcp_ai_mcp_tools_list` and `tools/call` enforced via `wp_mcp_ai_pre_execute_tool`. **[verified in code, 2026-12-14]**
- The operator config generator emits Hermes YAML/env, Zed and Claude Desktop `mcpServers` fragments (npx bridge), a Claude Code `.mcp.json` fragment (native HTTP with a `${VAR}` header and the equivalent `claude mcp add` command), and a Codex `config.toml` block (`bearer_token_env_var`, timeouts, literal `enabled_tools`). Selectable with `--format`. **[verified in code, 2026-12-14]**
- Discrepancy reconciled 2026-12-14 in the 024 proposal: assistant- and operator-scoped requests both filter `tools/list`; the strict protocol enum is relaxed; the remaining gaps are config generation for non-Hermes clients, per-operator upstream identity at the gateway, and the optional A2A/hub phases. **[verified]**

---

## 4. Standards Reviewed

| Standard | What it contributes to this design | Evidence |
|---|---|---|
| **NIST SP 800-207, Zero Trust Architecture** | Access is granted per session, not per network location; policy is dynamic and least-privilege; all communication is secured; the enterprise monitors asset integrity. | [csrc.nist.gov/pubs/sp/800/207/final](https://csrc.nist.gov/pubs/sp/800/207/final) |
| **NIST IR 7966, Security of Interactive and Automated Access Management Using SSH** | SSH access must be inventoried, key-based, and auditable; automated access needs its own controls. | [csrc.nist.gov/pubs/ir/7966/final](https://csrc.nist.gov/pubs/ir/7966/final) |
| **OWASP ASVS** | Session binding, revocation, secure transport, and no secrets in URLs. | [owasp.org/www-project-application-security-verification-standard](https://owasp.org/www-project-application-security-verification-standard/) |
| **OWASP Top 10 for LLM Applications 2025** | LLM01 prompt injection and LLM06 excessive agency are the relevant risks for an agent host. | [genai.owasp.org/llm-top-10](https://genai.owasp.org/llm-top-10/) |
| **CIS Benchmarks** | Host hardening baseline: patching, firewalling, minimal services, access control. | [cisecurity.org/cis-benchmarks](https://www.cisecurity.org/cis-benchmarks) |
| **CA/Browser Forum Baseline Requirements** | Certificate transparency and lifecycle expectations for public TLS. | [cabforum.org](https://cabforum.org/working-groups/server/baseline-requirements/) |

The standards are used as a design checklist, not as a compliance claim. NV oOS has separate compliance workstreams (for example the SGI transparency proposal and the security-hardening proposals); this ledger does not assert certification.

---

## 5. Practitioner Source (the linked article)

**Source:** Steve Smith, "How to Set Up T3 Code and Tailscale on Windows and Phone", 2026-08-19. <https://ardalis.com/how-to-set-up-t3-code-and-tailscale-on-windows-and-phone/>

What it establishes:

- The T3 server/client split and the value of continuing a session from a phone. **[verified]**
- Windows install path: `winget install T3Tools.T3Code`, `winget install OpenJS.NodeJS.LTS`, `npx t3@latest serve`. **[verified]**
- Serve setup: `tailscale serve 3773`, then `tailscale serve --bg 3773`; `tailscale serve status` verifies. **[verified]**
- Serve is tailnet-only; Funnel is public and is the wrong tool. **[verified]**
- Pairing is per client; a new client needs a new credential; pairing is not bidirectional. **[verified]**
- Multi-workstation topology: each host has its own hostname; each client/environment pair needs its own pairing. **[verified]**
- Troubleshooting: verify `tailscale status` and `tailscale ip -4`; run `tailscale up`; restart the Windows service if needed. **[verified]**
- Reboot reality: Tailscale and Serve can persist; an interactive `npx` server does not; a Windows host may queue agent work until login. **[verified]**
- Future directions: scheduled task, WSL, containers, and an "agent compute pool". **[verified as the author's suggestions]**

What it does not cover (and this proposal adds):

| Topic | Article | This proposal |
|---|---|---|
| Tailnet grants/ACLs and tests | Not covered | Appendix A; §6.2 |
| Tags and tag ownership | Not covered | §6.3, §8.0 |
| Device approval / Tailnet Lock | Not covered | §6.3 |
| T3 managed policy and runtime ceiling | Not covered | §6.5, Appendix B |
| Host hardening and credential scoping | Partial | §6.4 |
| Negative testing | Not covered | §9 |
| Relay data-flow decision | Not covered | D-11, OQ-3 |
| Stable pooled endpoint | Conceptual | §8.6 (Tailscale Services) |
| Co-hosting the private MCP plane | N/A | §8.7, Proposal 206 |

---

## 6. Gap Analysis and Design Consequences

| Verified fact | Design consequence |
|---|---|
| Routes are untrusted hints; T3 verifies the environment before sending credentials | Do not troubleshoot a broken Serve route by downgrading to HTTP. Fix the route or use the approved fallback. |
| Tailscale supplies an endpoint; auth remains the environment's responsibility | Always keep T3 session auth. A tailnet grant is not a login. |
| Serve proxies only to `http://127.0.0.1` | Bind T3 to loopback. Verify with `ss`; never bind `0.0.0.0`. |
| T3 policy fails closed and `remote` omission blocks startup with a stale Serve route | Use `remote` as a deliberate kill switch; expect startup refusal as a safety feature, not a bug. |
| Windows background service runs only while signed in | Use Linux for unattended hosts. Test reboot-without-login before claiming availability. |
| HTTPS publishes names to CT | Choose the randomized tailnet name and neutral host names before enabling HTTPS. |
| Device approval and Tailnet Lock are mutually exclusive | Record the choice and custodian before the first host joins. |
| Tagged devices lose user identity and default to no key expiry | Tag servers only; inventory and review exceptions quarterly. |
| Services require tagged hosts and approval | Phase 4, not Phase 1. Do not tag the developer's laptop to make Services work. |
| T3 managed policy does not cover provider CLIs, WSL, or local admins | Pair the policy with OS/MDM controls and scoped provider credentials. |
| T3 is an MCP server, not an MCP client | Integrate plugin tools at the provider CLI, not in T3. |
| Assistant- and operator-scoped `tools/list` already filter | The tool plane needs no plugin code. Use an External Operator credential for an unattended host: independent expiry, rate limit, read-only mode, and audit attribution. |

---

## 7. Open Questions for the Pilot

| # | Question | Why it is open | How to resolve |
|---|---|---|---|
| 1 | Does Serve proxy T3's WebSocket upgrades cleanly under sustained use? | T3 recommends Tailscale HTTPS, but Serve's docs do not explicitly document WebSocket behaviour. **[open]** | Phase 1: run a long thread, a terminal stream, and a file tree refresh over cellular; watch for 101/426/502 in the host log. |
| 2 | Does non-interactive provider auth survive a Linux reboot without login? | T3's service supports lingering, but provider CLIs have their own credential stores and may require a keyring unlock. **[open]** | Phase 2: reboot, do not log in, send a prompt; inspect `journalctl --user -u t3code`. |
| 3 | Does the chosen plan include Tailscale Services and Tailnet Lock? | Plan availability differs; Tailnet Lock is documented for Personal and Enterprise. **[open]** | Confirm in the admin console/billing before Phase 0 decisions. |
| 4 | Which T3 version and managed-policy keys are current at deployment time? | T3 changes quickly; an unknown policy key prevents startup. **[open]** | Pin a version, run `t3 policy check`, and read release notes before updating. |
| 5 | Does the Windows Task Scheduler service behave correctly with the screen locked and the user signed in? | The docs say it runs while signed in; real-world sleep/lock behavior varies by policy. **[open]** | Phase 1: lock the screen, wait, send a prompt; record the result. |
| 6 | Is the T3 Connect relay acceptable for any data class? | It is a third-party relay and account trust boundary. **[open]** | OQ-3; default `connect: false`. |
| 7 | Is a public demo ever required? | If yes, publish a read-only artifact, not an agent host. **[open]** | Product decision; not part of this proposal. |

---

## 8. Source Ledger

All sources accessed 2026-12-14.

| # | Source | URL | Used for |
|---|---|---|---|
| 1 | T3 Code — Remote access | <https://github.com/pingdotgg/t3code/blob/main/docs/user/remote-access.md> | Routes, pairing, sessions, Tailscale HTTPS, scopes, multi-host |
| 2 | T3 Code — Background service | <https://github.com/pingdotgg/t3code/blob/main/docs/user/background-service.md> | Linux/macOS/Windows service behaviour, `service.env`, `service protect` |
| 3 | T3 Code — Managed policy | <https://github.com/pingdotgg/t3code/blob/main/docs/user/managed-policy.md> | Policy sources, limits, fail-closed behaviour, `remote` kill switch |
| 4 | T3 Code — Internals: remote architecture | <https://github.com/pingdotgg/t3code/blob/main/docs/internals/05_remote.md> | Routes as untrusted hints, peer links, loopback preview tunnel, SSH cleanup |
| 5 | T3 Code — Internals: environment authentication | <https://github.com/pingdotgg/t3code/blob/main/docs/internals/04_environment-auth.md> | Scoped sessions, DPoP, RPC authorization, filesystem boundary |
| 6 | Tailscale — `tailscale serve` | <https://tailscale.com/kb/1242/tailscale-serve> | Flags, loopback-only proxy, `--bg` persistence, status/reset/off |
| 7 | Tailscale — Manage permissions using ACLs | <https://tailscale.com/kb/1018/acls> | Deny-by-default, directionality, grants recommendation |
| 8 | Tailscale — Grants syntax | <https://tailscale.com/docs/reference/syntax/grants> | Grant structure and semantics |
| 9 | Tailscale — Tags | <https://tailscale.com/kb/1068/tags> | Tag semantics, ownership, 50-device allowance, key expiry |
| 10 | Tailscale — Device approval | <https://tailscale.com/kb/1099/device-approval> | Approval flow, pre-approved keys, API automation |
| 11 | Tailscale — Tailnet Lock | <https://tailscale.com/kb/1226/tailnet-lock> | Signing nodes, disablement secrets, limits, mutual exclusion |
| 12 | Tailscale — Key expiry | <https://tailscale.com/kb/1028/key-expiry> | Defaults, custom periods, tagged-device behaviour |
| 13 | Tailscale — Enabling HTTPS | <https://tailscale.com/kb/1153/enabling-https> | MagicDNS, CT ledger, name immutability, certificate lifecycle |
| 14 | Tailscale — Services | <https://tailscale.com/docs/features/tailscale-services> | Service hosts, tagging, approval, drain, grants |
| 15 | Tailscale — Serve command (Services flags) | <https://tailscale.com/docs/reference/tailscale-cli/serve> | `--service`, `--accept-app-caps`, `--set-path` |
| 16 | Ardalis — T3 Code + Tailscale on Windows and phone | <https://ardalis.com/how-to-set-up-t3-code-and-tailscale-on-windows-and-phone/> | Practitioner setup, Windows traps, reboot experience |
| 17 | NIST SP 800-207 | <https://csrc.nist.gov/pubs/sp/800/207/final> | Zero-trust tenets and terminology |
| 18 | NIST IR 7966 | <https://csrc.nist.gov/pubs/ir/7966/final> | SSH access management guidance |
| 19 | OWASP ASVS | <https://owasp.org/www-project-application-security-verification-standard/> | Session and transport verification categories |
| 20 | OWASP Top 10 for LLM Applications 2025 | <https://genai.owasp.org/llm-top-10/> | LLM01 prompt injection, LLM06 excessive agency |
| 21 | CIS Benchmarks | <https://www.cisecurity.org/cis-benchmarks> | Host hardening baseline |
| 22 | CA/Browser Forum Baseline Requirements | <https://cabforum.org/working-groups/server/baseline-requirements/> | Certificate transparency and lifecycle |
| 23 | T3 Code — Outside agents | <https://github.com/pingdotgg/t3code/blob/main/docs/user/outside-agents.md> | T3 as MCP server; Claude/Codex client examples |
| 24 | Claude Code — Connect to tools via MCP | <https://docs.anthropic.com/en/docs/claude-code/mcp> | `claude mcp add --transport http`; header auth; tool search |
| 25 | OpenAI Codex — Model Context Protocol | <https://developers.openai.com/codex/mcp> | `config.toml` `mcp_servers`, bearer token, enabled/disabled tools |
| 26 | Plugin — MCP `tools/list` filtering | `includes/class-wp-mcp-ai-rest-mcp-methods.php`, `includes/class-wp-mcp-ai-rest.php` | Assistant-scoped list and `wp_mcp_ai_tool_forbidden` (403) |
| 27 | Proposal 024 + `addons/fleet-operator` — External Operators (shipped 2026-12-14) | [`024-hermes-agent-fleet-operator-implementation-plan.md`](./024-hermes-agent-fleet-operator-implementation-plan.md) | `op_` audience-bound credentials; `tools/list` filtered via `wp_mcp_ai_mcp_tools_list`; `tools/call` enforced via `wp_mcp_ai_pre_execute_tool`; operator audit attribution; Hermes, Zed, Claude Desktop, Claude Code, and Codex config formats |
| 28 | Plugin MCP Gateway README | `addons/mcp-gateway/README.md` | Public-key caller auth; Fleet Operator upstream tokens; prefixed tool names |

---

## 9. Evidence Summary

| Claim | Label | Basis |
|---|---|---|
| T3 routes do not change execution and are untrusted hints | verified | T3 internals 05_remote |
| T3 sessions are scoped and revocable | verified | T3 internals 04_environment-auth |
| Serve proxies only to loopback and persists with `--bg` | verified | Tailscale Serve docs |
| Funnel is public and adds no identity headers | verified | Tailscale Serve/Funnel docs; Proposal 206 research |
| Tailnet grants are deny-by-default and testable | verified | Tailscale ACL/grants docs |
| Device approval and Tailnet Lock are mutually exclusive | verified | Tailscale Tailnet Lock docs |
| HTTPS publishes names to CT and the tailnet name is effectively fixed | verified | Tailscale HTTPS docs |
| Tailscale Services requires tagged hosts and approval | verified | Tailscale Services docs |
| Windows unattended T3 is unreliable before interactive login | verified | T3 background-service docs + practitioner article |
| A dedicated Linux host reduces blast radius and improves availability | inferred | Consequence of verified platform behaviour |
| Serve proxies WebSockets cleanly for T3 | open | T3 recommends Tailscale HTTPS; Serve docs are silent on WebSocket specifics |
| Non-interactive provider auth survives Linux reboot | open | Depends on provider CLI credential storage |
| T3 is an MCP server to outside agents, not a documented MCP client | verified | T3 outside-agents doc |
| Assistant-scoped MCP requests filter `tools/list` | verified | Plugin MCP methods and REST paths |
| The public gateway uses a public key and Fleet Operator upstream tokens, not assistant credentials | verified | Gateway README |
| A dedicated assistant credential is enough for a scoped tool plane | inferred | Plugin code plus Claude Code/Codex MCP support |
| T3 consumes third-party MCP servers | open | Not documented |
