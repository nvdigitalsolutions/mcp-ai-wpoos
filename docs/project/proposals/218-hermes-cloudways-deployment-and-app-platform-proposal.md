# Hermes on Cloudways — Deployment, Hardening & App-Platform Proposal

**Date:** 2026-12-21
**Status:** ✅ Implemented (Phases 1–3, 2026-12-21) — see [`218-…-implementation-plan.md`](./218-hermes-cloudways-deployment-and-app-platform-implementation-plan.md) and `docs/operations/fleet/hermes-cloudways-deployment.md`. Only open DoD item: tailnet/firewall hardening (owner action).
**Phase:** 1 — Proposal / Research
**Author:** Agent (nv-oos-analyst)
**Related:** [024 Hermes Agent Fleet Operator](./024-hermes-agent-fleet-operator-implementation-plan.md) · [206 MCP Gateway × Tailscale/Aperture](./206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [207 Tailscale Remote Agent Access](./207-tailscale-remote-agent-access-proposal.md) · [083 NV oOS Complete Console](./083-nvoos-complete-console-app-proposal.md)

---

## Executive Summary

> **Live-state correction (verified on the host, 2026-12-21):** the host runs
> bare-metal (source install) on Cloudways server 1659557 / app 533 and is
> reachable over HTTPS via **Cloudways Caddy — there is no Cloudflare Access**
> in front (the `cloudflareaccess.com` CSP entry is the WebUI's built-in default
> CSP). The live gate is the WebUI password + HTTPS; `HERMES_WEBUI_SECURE` was
> set to `1` (Secure cookie). Tailnet is not deployed. See the implementation
> plan §4 for the verified posture.

NV oOS already ships the WP-side half of the Hermes story: the Fleet
Operator addon issues scoped `op_*.SECRET` operator credentials, generates
Hermes `config.yaml`/`.env` fragments, and the repo ships four Hermes-side
dashboard/WebUI extensions under `extensions/` plus a stdio MCP bridge
(`bin/hermes-mcp-server.js`) that drives a remote Hermes WebUI from Zed.

What is **not** yet documented or built is the **hosting side**: where the
Hermes Agent + Hermes WebUI actually *runs*, how it is reached securely from
a browser, how it survives upgrades and reboots, and — the immediate goal —
**how developers build new apps against it** (custom Hermes dashboard
plugins, WebUI extensions, MCP tool lambdas, cron/automation jobs, and
skills packs).

This proposal defines a repeatable, hardened deployment of **Hermes Agent +
Hermes WebUI on Cloudways** (the host family already used for the NV oOS
fleet), exposed through the existing Tailscale/Aperture private plane
(Proposal 206) or a Cloudflare-proxied public hostname, and specifies the
**app-build surfaces** developers will target: the two Hermes extension
models, the WebUI REST + MCP APIs, the WebUI extension manifest-bundle
format, and the NV oOS→Hermes operator credential loop.

The deliverable is a **platform, not one-off config**: a provisioning
runbook (`docs/operations/fleet/hermes-cloudways-deployment.md`), a Docker
Compose deployment with systemd/supervisor supervision, an app-scaffold
for Hermes dashboard plugins and WebUI extension bundles, and a
verification matrix that proves auth, tool scoping, and upgrade safety
before a developer starts writing features.

**Estimated effort:** 6–10 dev-days for the platform baseline (Phase 0–2),
plus 1–2 days per app scaffold (Phase 3). Zero WordPress-core changes.

---

## 1. Problem Statement

### What exists today

| Capability | Where | State |
|---|---|---|
| Operator credential (site-bound, allowlist, read-only, rate-limit, audit) | `addons/fleet-operator/` | Shipped (Proposal 024 reconciliation, 2026-12-14) |
| Hermes config generation (Hermes YAML, Zed, Claude Desktop, Claude Code, Codex) | `class-wp-mcp-ai-operator-config-generator.php` | Shipped |
| Zed → Hermes WebUI bridge (sessions, chat, skill sync) | `bin/hermes-mcp-server.js` | Shipped |
| Hermes dashboard fleet plugin + 3 WebUI extensions | `extensions/nv-oos-fleet/`, `extensions/{backup-download,external-app-tab,mcp-tool-shortcuts}/` | Shipped |
| **Hosted Hermes Agent + WebUI runtime** | — | **Not documented / not provisioned** |
| **Secure remote access to that runtime** | — | **Ad-hoc** (`HERMES_WEBUI_URL` + password env file) |
| **App-build scaffold** | — | **Not started** |

### The gap

1. **No stated hosting contract.** The repo assumes *some* Hermes box
   (`https://hermes-box.example.com:9610`) exists, but nothing describes the
   machine's layout, the Hermes version pin, the Python environment, the
   persistence volumes, or the backup/rollback procedure. A developer cannot
   stand up the target they are building apps *against*.
2. **No secure-exposure stance.** Hermes WebUI defaults to `127.0.0.1:8787`
   and is a credential-bearing control plane. Exposing it publicly (the "so I
   can build apps" instinct) is exactly what the Hermes docs warn against
   when untrusted extensions are installed. The correct posture — the
   Tailscale/Aperture private plane from Proposal 206 — exists as a
   separate design but is not wired to Hermes.
3. **No app-build surface inventory.** Developers need to know which of the
   **two** Hermes extension systems to target (dashboard plugin vs WebUI
   manifest-bundle), which REST routes are stable, and how the `op_*` loop
   is consumed. That inventory is scattered across `extensions/README.md`,
   the dashboard-extension plan, and the Hermes upstream docs.
4. **Version-skew trap.** Hermes WebUI is coupled to Hermes Agent internals
   until the stable agent boundary lands (upstream #1925/#2491); the two must
   be pinned and upgraded **together**. Nothing in the repo enforces this.

---

## 2. Goals & Non-Goals

### Goals

1. **Stand up Hermes Agent + Hermes WebUI on Cloudways** (or a
   Cloudways-accessible VPS if the managed stack cannot run Python 3.11+
   under a long-lived process — see Decision D-1) with a documented,
   repeatable provisioning path.
2. **Expose it securely** via the existing private plane (Tailscale Serve /
   Aperture, Proposal 206) as the default, with a gated public-HTTPS path
   behind Cloudflare Access + strong auth for operators who need it.
3. **Publish the app-build contract**: the two extension models, the WebUI
   REST API, the MCP operator loop, the cron/automation surface, and the
   generated scaffolds.
4. **Prove it with a verification matrix** — auth, tool scoping, audit
   attribution, upgrade safety, backup/restore — before any app work begins.
5. **List source of truth** for Hermes versions, ports, volumes, secrets,
   and the upgrade/rollback procedure.

### Non-Goals

- Rebuilding Hermes' own UI or forking `hermes-agent`.
- Exposing the Hermes WebUI publicly with `--host 0.0.0.0` + password only.
- Replacing the Fleet Operator addon or the `op_*` credential model.
- Changing WordPress-core behaviour. The WP side is done (Proposal 024).
- Running Hermes on WordPress shared hosting (it needs a long-lived
  Python 3.11+ process, not PHP-FPM).

---

## 3. Research Findings

### 3.1 Hermes ecosystem (verified against upstream docs/source, 2026-12-21)

| Piece | Facts that drive the design |
|---|---|
| **Hermes Agent** (Nous Research, `NousResearch/hermes-agent`) | Python 3.11+; runs as a persistent process (CLI, TUI, gateway, dashboard). Config at `~/.hermes/config.yaml` + `.env`. MCP client + server. 6 terminal backends (local, Docker, SSH, Daytona, Singularity, Modal). |
| **Hermes WebUI** (`nesquena/hermes-webui`, MIT, ~19.9k★) | No build step, Python stdlib HTTP server + vanilla JS. Default bind `127.0.0.1:8787`. Optional password auth (`HERMES_WEBUI_PASSWORD`), passkeys/WebAuthn, OIDC. State dir `~/.hermes/webui`. Docker images published to GHCR (amd64+arm64). Compose files: single, two-container, three-container. |
| **Hermes WebUI API** | `POST /api/auth/login` → session cookie (24h signed HMAC HTTP-only cookie); `GET /api/sessions`; `POST /api/chat/start` (async, returns `stream_id`); `GET /api/chat/stream/status`; `GET /api/approval/pending`; `POST /api/approval/respond`; `GET /api/session`; skills API (`/api/skills/save`). Health: `GET /health`. |
| **Dashboard extension system** (legacy, `hermes dashboard`) | Themes (`~/.hermes/dashboard-themes/*.yaml`), UI plugins (`~/.hermes/plugins/<name>/dashboard/manifest.json` + IIFE bundle using `window.__HERMES_PLUGIN_SDK__`), backend plugins (`plugin_api.py` exporting a FastAPI `router`, mounted at `/api/plugins/<name>/`). **Upstream now marks this deprecated** in favour of the Desktop Plugin SDK; the shared `/api/plugins/<name>` namespace and `plugin_api.py` survive. |
| **WebUI extensions** (`hermes-webui-extensions`, manifest-bundle) | `extension.json` + `manifest.json` + `assets/`, installed via `HERMES_WEBUI_EXTENSION_DIR` / served under `/extensions/assets/`. Trust model: trusted local code in the WebUI origin; PRs disclose API/DOM use, network, filesystem, sidecar. Registry with sha256 verification + one-click install shipped (Settings → Extensions). |
| **Version coupling** | WebUI branches are tested against the **matching** Hermes Agent release; "upgrade both together". Pin both; never `latest` on one side. |

### 3.2 Industry standards & best practices

| Area | Standard | Implication |
|---|---|---|
| **Remote access** | Tailscale Serve / Aperture private plane (Proposal 206), zero public exposure; deny-by-default grants; tag-based ACLs | Default access for Hermes WebUI is tailnet-only HTTPS; public path gated separately |
| **Reverse proxy** | TLS termination at the proxy; `X-Forwarded-Proto`; SSE-compatible (no buffering — set `HERMES_WEBUI_SSE_CHUNKED=1` behind buffering proxies) | Caddy/Nginx config with SSE passthrough; proxy is the only public listener |
| **Container hardening** | Non-root user, read-only root FS where possible, dropped caps, memory caps, healthcheck, restart policy | Compose service spec (§5.2) |
| **Runtime supply chain** | Pin image **digests** (not `:latest`), verify sha256 of extension bundles (Hermes already does this on install) | Pin Hermes Agent + WebUI tags together in a lockfile |
| **Secrets** | No secrets in the UI bundle, `settings.json`, or git; env-file / secret manager, `0600` perms; Hermes' own redaction convention | `~/.hermes/.env` 0600, or Bitwarden/1Password secret source (Hermes docs) |
| **Auth** | Password + passkey/OIDC; session cookie HMAC; rate-limited login (Hermes ships PBKDF2 login rate limiter) | Prefer passkey/OIDC on any public path; password only as recovery |
| **Prompt-injection / agent safety** | OWASP LLM Top 10 (2025) + OWASP Top 10 for Agentic Applications (2026); dangerous-command approval gate; container isolation | Keep Hermes' `security.tirith` + approval gate on; run terminal backend in Docker on the host |
| **Observability** | Structured logs, health endpoint, audit trail per operator | `hermes doctor`; WebUI `/health`; WP-side operator audit (`operator_id`) |
| **Backup / rollback** | Snapshot `~/.hermes` (state.db, config, skills, memories, webui state) + backup before every Hermes upgrade; `hermes backup` command | Backup-download WebUI extension already wraps `hermes backup` |
| **Change management** | Pin versions in git; document upgrade procedure; rollback = restore snapshot + prior image tags | §7 and §8 runbook |

### 3.3 Repo anchors (what already exists to build on)

- `extensions/` — Hermes-side code, excluded from the wp.org build via
  `.distignore`. `extensions/README.md` indexes the four shipped extensions
  and the two extension systems.
- `extensions/nv-oos-fleet/dashboard/plugin_api.py` — the reference FastAPI
  backend plugin pattern (`router = APIRouter()`, `sites.yaml` 0600).
- `bin/hermes-mcp-server.js` — reference WebUI API client (login,
  cookie re-login, async chat, skill sync).
- `addons/fleet-operator/` — the `op_*` credential issuer + config
  generator the Hermes deployment consumes.
- `docs/operations/fleet/hermes-operator-setup.md` — WP-side runbook
  (§1–§7).
- `docs/developer/integration/hermes-dashboard-extensions-plan.md` — the
  dashboard-extension design and load-offload rationale.

### 3.4 Cloudways constraint (to verify in Phase 0)

Cloudways-managed PHP applications do **not** run arbitrary long-lived
Python processes. Hermes therefore needs one of:

| Option | Fit | Notes |
|---|---|---|
| **A. Cloudways VPS / "Cloudways Cloud" server, Docker** | ✅ Primary | A Cloudways server where we control the OS can run Docker Compose (Hermes images). Keeps the fleet on the Cloudways account + Tailscale plane. |
| **B. Cloudways Velocity app** | ⚠️ Conditional | Velocity is a Node/static build host; Hermes WebUI is a long-lived Python HTTP server — only viable if Velocity supports a persistent process entry (`server.js`/custom runtime). Treat as out of scope unless Velocity exposes a long-running server. |
| **C. Dedicated small VPS (Hetzner CX22, ~$4–8/mo)** | ✅ Fallback | Matches the upstream "VPS — self-hosted" recommendation; join it to the tailnet. |

Phase 0 is a **Go/No-Go feasibility probe** that settles A vs B vs C before
any build effort.

---

## 4. Target Architecture

```mermaid
flowchart TD
    Dev[Developer browser] -->|HTTPS, tailnet-only| TS[Tailscale Serve / Aperture<br/>Proposal 206 private plane]
    TS -->|reverse proxy, TLS| W[Hermes WebUI<br/>127.0.0.1:8787]
    W -->|in-process| A[Hermes Agent<br/>~/.hermes]
    A -->|MCP Streamable HTTP| WP1[WP Site A<br/>/wp-json/mcp-ai/v1/mcp]
    A -->|MCP Streamable HTTP| WP2[WP Site B]
    A -->|MCP Streamable HTTP| WP3[WP Site C]
    Dev -->|Zed stdio MCP| Bridge[bin/hermes-mcp-server.js] --> W
    Owner -->|op_*.SECRET| WP1
    W -->|plugin_api.py routes| Ext[nv-oos-fleet<br/>/api/plugins/nv-oos-fleet/*]
    Ext -->|httpx, op_ token per site| WP1
    A -->|cron, skills, memory| State[(~/.hermes<br/>state.db, skills, memories, webui)]
```

### 4.1 Runtime topology (single host, Docker Compose)

| Container | Role | Bind | Persistence |
|---|---|---|---|
| `hermes-webui` | WebUI + in-process agent (single-container quickstart) | `127.0.0.1:8787` | `~/.hermes` volume, `~/workspace` volume |
| `caddy` (or host Nginx) | TLS termination + reverse proxy, SSE passthrough | `:443` (tailnet) | config only |
| Tailscale sidecar / host tailscaled | Private-plane transport | — | tailnet node state |

> The two/three-container Hermes Compose variants are optional; the
> **single-container** setup is the default because WebUI-triggered tools run
> in the WebUI container (upstream #681). If isolation is needed later, the
> two-container split is documented and can be adopted without changing the
> access plane.

### 4.2 Version pinning & lockfile

- `compose.yaml` pins **both** images by digest: `ghcr.io/nesquena/hermes-webui@sha256:…`
  and the matching Hermes Agent release.
- A `versions.lock` (checked in) records the pinned pair + date.
- Upgrades are a two-line bump in `versions.lock` + `docker compose pull`,
  always **both together**. Rollback = redeploy previous tags + restore the
  pre-upgrade `~/.hermes` snapshot.

### 4.3 Access planes

| Plane | Use | Control |
|---|---|---|
| **Tailnet private (default)** | Operator + developer access, all app work | Tailscale Serve, ACL `group:nvoos-ops → tag:hermes-host:443`; WebUI binds loopback only |
| **Public HTTPS (gated)** | Only if a non-tailnet client must reach it | Cloudflare Access (or OIDC) in front; passkey/OIDC sign-in; password + `op_*` secrets never exposed; rate limits on `/api/auth/login` |

> The Hermes docs explicitly state **do not expose the WebUI on a public
> interface with `--host 0.0.0.0` while running untrusted plugins** — our
> `nv-oos-fleet` plugin holds fleet credentials, so the tailnet plane is the
> default and the public plane is opt-in with Access in front.

---

## 5. Deployment Design

### 5.1 Host preparation (Phase 0–1)

1. Provision a Cloudways server (or fallback VPS) with the tailnet joined
   per Proposal 206. Record server ID, egress IP, OS.
2. Install Docker Engine + Compose plugin. Create an unprivileged `hermes`
   user owning `~/.hermes` and `~/workspace` (UID/GID matched in `.env`).
3. Confirm Python 3.11+ is available inside the image (it is — `python:3.12-slim`);
   no host Python needed for the Docker path.
4. Open **no** public ports. The only listener is loopback `:8787`; the proxy
   listens on the tailnet interface.

### 5.2 Compose baseline (`deploy/hermes/compose.yaml`)

```yaml
services:
  hermes-webui:
    image: ghcr.io/nesquena/hermes-webui@sha256:<pinned>
    restart: unless-stopped
    user: "${WANTED_UID}:${WANTED_GID}"
    ports:
      - "127.0.0.1:8787:8787"
    environment:
      HERMES_WEBUI_HOST: "0.0.0.0"            # inside container; published loopback-only
      HERMES_WEBUI_STATE_DIR: "/home/hermeswebui/.hermes/webui"
      HERMES_WEBUI_PASSWORD: "${HERMES_WEBUI_PASSWORD}"
      HERMES_WEBUI_SSE_CHUNKED: "1"           # behind a buffering proxy
      HERMES_WEBUI_AGENT_CACHE_MAX: "25"
    volumes:
      - "${HERMES_HOME:-$HOME/.hermes}:/home/hermeswebui/.hermes"
      - "${HERMES_WORKSPACE:-$HOME/workspace}:/workspace"
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://127.0.0.1:8787/health"]
      interval: 30s
      timeout: 5s
      retries: 3
    mem_limit: 2g
    security_opt: ["no-new-privileges:true"]
    cap_drop: ["ALL"]
```

> Hermes Agent can also be installed via the official installer
> (`curl -fsSL https://raw.githubusercontent.com/NousResearch/hermes-agent/main/scripts/install.sh | bash`)
> for a bare-metal host; the Docker path is preferred for reproducible
> upgrades. Both are documented in the runbook with a single source of truth
> for `~/.hermes`.

### 5.3 Reverse proxy (SSE-safe)

- TLS terminated at the proxy; `X-Forwarded-Proto: https`.
- `proxy_buffering off` and a long read timeout on the SSE/chat routes
  (`/api/chat/stream/status`, `/sse`).
- Set `HERMES_WEBUI_SSE_CHUNKED=1` so the upstream emits chunked SSE.
- WebSocket upgrades allowed for the WebUI control socket.
- Forward only `/` and `/extensions/`; never expose `/api/plugins/*` to an
  untrusted origin without the auth gate.

### 5.4 Secrets

- `~/.hermes/.env` `0600`, owned by `hermes`; never committed.
- Prefer a Hermes **secret source** (Bitwarden Secrets Manager or 1Password,
  upstream docs `user-guide/secrets/*`) for LLM provider keys so rotation is
  central and keys never sit in plaintext on disk longer than needed.
- WebUI password in the Composer `.env` (0600); passkey/OIDC preferred on
  the public plane.
- WP-side `op_*.SECRET` tokens stay on WordPress (issued by Fleet Operator)
  and are referenced in config as `${env:NVOOS_CONSOLE_TOKEN}` — never pasted
  into `settings.json`.

### 5.5 Backup & rollback

- Pre-upgrade snapshot: `tar` (or volume snapshot) of `~/.hermes` +
  `~/workspace` metadata.
- `hermes backup` (wrapped by the `backup-download` WebUI extension) for the
  on-demand operator path.
- Rollback: restore snapshot + `docker compose up` with the prior digest pair.

---

## 6. The App-Build Platform

This is the part the request is *for*: once the runtime is up, developers
build against one of four surfaces.

### 6.1 Surface A — Hermes **dashboard plugin** (legacy's surviving backend)

- **When:** a backend route + UI tab inside the dashboard (the `nv-oos-fleet`
  pattern).
- **Shape:** `~/.hermes/plugins/<name>/dashboard/{manifest.json, dist/index.js, plugin_api.py}`.
- **Backend:** FastAPI `router = APIRouter()`, mounted at
  `/api/plugins/<name>/`, behind the dashboard auth gate.
- **Status:** upstream marks the dashboard UI surface deprecated in favour
  of the Desktop Plugin SDK; the `/api/plugins/<name>` + `plugin_api.py`
  namespace is shared and survives. **Treat as transitional** — prefer
  Surface B for new UI.

### 6.2 Surface B — **WebUI extension** (manifest-bundle, primary for new work)

- **When:** a self-contained UI panel/tool that runs same-origin in the WebUI.
- **Shape:** `extensions/<id>/{extension.json, manifest.json, assets/, screenshots/}`.
- **Install:** `HERMES_WEBUI_EXTENSION_DIR` served under `/extensions/assets/`;
  one-click install from the registry with sha256 verification.
- **Trust:** trusted local code; PRs disclose API/DOM use, network,
  filesystem, sidecar. Keep extensions small (< ~200 LOC, few-KB bundle).
- **This is the primary target for new NV oOS Hermes apps.**

### 6.3 Surface C — **MCP tool lambdas** (the `op_*` loop)

- **When:** the app's value is "call NV oOS tools from Hermes" or vice versa.
- **Shape:** add a WP site to `~/.hermes/config.yaml` as an `mcp_servers`
  entry (`url: https://site/wp-json/mcp-ai/v1/mcp`,
  `Authorization: Bearer ${env:NVOOS_CONSOLE_TOKEN}`), scoped by the
  Fleet Operator allowlist (and optional read-only mode).
- **Result:** Hermes agents call `mcp_<site>_<tool>` directly; tool
  execution stays on WordPress where the data lives.
- **Generator:** `wp mcp-ai operator config <id> --client=hermes` (was `--format=`; renamed — see the implementation plan §1.3).

### 6.4 Surface D — **Cron / automation + skills**

- **Cron:** Hermes' built-in scheduler runs jobs with full memory/skills
  access and delivers to Telegram/Discord/Slack/etc. Keep jobs idempotent.
- **Skills:** `SKILL.md` files; NV oOS repo `.agents/skills/` sync via
  `bin/sync-skills-to-hermes.js` or `hermes_sync_skills`.

### 6.5 Scaffold deliverable (`deploy/hermes/app-scaffold/`)

A tiny generator (Phase 3) that emits a working starter for Surface B
(primary) and Surface A (transitional):

```text
deploy/hermes/app-scaffold/
├── webui-extension/        # extension.json + manifest.json + assets/
│   ├── extension.json
│   ├── manifest.json
│   └── assets/panel.js
├── dashboard-plugin/       # manifest.json + dist/index.js + plugin_api.py
└── README.md               # which surface to pick + verification steps
```

Exit criteria for the scaffold: a fresh `nv-oos-hello` extension installs,
appears in Settings → Extensions, passes the registry safety scan, and its
backend route answers 401 before auth and 200 after.

---

## 7. Security Design (standards mapping)

| Control | Implementation | Standard |
|---|---|---|
| Private-by-default access | Tailscale Serve / Aperture; loopback WebUI; no public port | Proposal 206; Tailscale ACLs |
| Public path hard-gated | Cloudflare Access / OIDC + passkey; login rate limit | Hermes auth; OWASP ASVS |
| Least-privilege tool scope | `op_*` allowlist + read-only mode + per-site `write: true` | Proposal 024; WP VIP Secure MCP |
| No secrets in bundles | env-file / secret source, 0600, redaction | Hermes redact convention; WP best practice |
| Container hardening | non-root, `cap_drop: ALL`, `no-new-privileges`, mem cap | CIS Docker benchmark |
| Agent safety | `security.tirith` on; dangerous-command approval gate; Docker terminal backend | OWASP LLM Top 10 (2025); OWASP Agentic Top 10 (2026) |
| Supply chain | pinned image digests; extension sha256 verify | SLSA-style pinning |
| Audit trail | WP-side `operator_id` attribution + Hermes session/log store | Proposal 024 reconciliation |

---

## 8. Implementation Plan

### Phase 0 — Feasibility & target decision (0.5–1 day)
- Probe Cloudways (Option A) vs Velocity (B) vs dedicated VPS (C) for a
  long-lived Python 3.11+ process + Docker.
- Confirm tailnet join path (Proposal 206/207) and the egress IP.
- **Exit:** written Go/No-Go + chosen host, recorded in the runbook header.

### Phase 1 — Provisioned, hardened runtime (2–4 days)
- Compose baseline (§5.2), proxy (§5.3), secrets (§5.4), healthcheck.
- Pinned `versions.lock`; backup/rollback runbook.
- **Exit:** WebUI `/health` 200 over the tailnet; login works; no public
  listener; `hermes doctor` clean.

### Phase 2 — App surfaces + verification matrix (2–3 days)
- Document + verify Surfaces A–D against the live host.
- Run the verification matrix (§9) end to end.
- Publish `docs/operations/fleet/hermes-cloudways-deployment.md`.
- **Exit:** matrix green; a developer can add a site to `nv-oos-fleet` and
  call a scoped `op_*` tool from Hermes.

### Phase 3 — App scaffold (1–2 days + per-app)
- Emit the `webui-extension/` + `dashboard-plugin/` scaffolds (§6.5).
- Wire the scaffold into `extensions/install.sh` / docs.
- **Exit:** `nv-oos-hello` installs and verifies; one reference app built
  and committed under `extensions/`.

### Phase 4 (optional, gated) — Public plane
- Only if a non-tailnet client is required: Cloudflare Access + OIDC/passkey,
  rate limits, audit review.
- **Exit:** Access-gated public host passes the security review in §7.

---

## 9. Verification Matrix

| Check | Method | Pass |
|---|---|---|
| Runtime up, private only | `curl http://127.0.0.1:8787/health` from host; `ssh`/tailnet probe from outside | 200 local, refused from public |
| Tailnet access | `curl https://<tailnet-host>/health` | 200 |
| Auth | Open WebUI → login required; unauthenticated `/api/*` → 401 | 401 |
| Tool scoping | Hermes lists only allowlisted `op_*` tools | subset only |
| Audit | WP activity log shows `operator_id` attribution | attributed |
| Extension install | Install `nv-oos-hello` from registry | sha256 verified, visible |
| Upgrade safety | Bump `versions.lock`, `compose pull`, health + login + tool call | green |
| Rollback | Restore snapshot + prior digests | health + login green |
| Secrets | `grep` secrets in git / bundles / `settings.json` | none |

---

## 10. Decisions Required

| # | Decision | Options | Recommendation |
|---|---|---|---|
| D-1 | **Host** | A Cloudways VPS (Docker) · B Velocity · C dedicated VPS | **A**, fallback C; settle in Phase 0 |
| D-2 | **Access plane** | Tailscale private (default) · Cloudflare public (gated) | **Tailscale private**; public only if required |
| D-3 | **Auth on the private plane** | password · passkey · OIDC | passkey/OIDC where available; password recovery only |
| D-4 | **Hermes version pin** | `latest` · digest-pinned pair | **digest-pinned pair** (both together) |
| D-5 | **Primary app surface** | dashboard plugin · WebUI extension · MCP lambdas | **WebUI extension** + MCP lambdas; dashboard plugin transitional |
| D-6 | **Secret backend** | `~/.hermes/.env` 0600 · Bitwarden/1Password source | env-file baseline; secret source for provider keys |
| D-7 | **Scaffold languages** | JS only · JS + Python backend | JS extension + optional Python `plugin_api.py` |

---

## 11. Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Cloudways cannot run long-lived Python (Option A fails) | Phase 0 Go/No-Go; fall back to C; keep tailnet plane identical |
| Hermes WebUI ↔ Agent version skew breaks imports | pin + upgrade both together (`versions.lock`); document rollback |
| Dashboard plugin system deprecated upstream | prefer WebUI extensions + `/api/plugins/<name>` backend; treat dashboard UI as transitional |
| Public exposure of a credential-bearing WebUI | tailnet default; public only behind Cloudflare Access + passkey/OIDC; never `0.0.0.0` |
| Prompt-injected tool calls reaching WP | `op_*` allowlist + read-only mode + `security.tirith` + approval gate |
| Secret leakage into bundles/settings | env-file 0600 / secret source; grep gate in CI; redaction convention |
| SSE buffered by proxy → chat stalls | `proxy_buffering off`; `HERMES_WEBUI_SSE_CHUNKED=1` |

---

## 12. References

**Hermes (upstream):**
- Hermes WebUI — <https://github.com/nesquena/hermes-webui>
- Hermes WebUI extensions — <https://github.com/hermes-webui/hermes-webui-extensions>
- Hermes Agent docs — <https://hermes-agent.nousresearch.com/docs>
- Extending the Dashboard (deprecated) — <https://hermes-agent.nousresearch.com/docs/user-guide/features/extending-the-dashboard>
- Hermes WebUI remote access — `docs/remote-access.md` (repo)
- Hermes WebUI Docker — `docs/docker.md` (repo)
- Hermes WebUI compatibility policy — README §Compatibility

**Standards:**
- MCP Authorization draft — <https://modelcontextprotocol.io/specification/draft/basic/authorization>
- OWASP LLM Top 10 (2025) — <https://owasp.org/www-project-top-10-for-large-language-model-applications/>
- OWASP Top 10 for Agentic Applications (2026) — <https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/>
- CIS Docker Benchmark; Tailscale ACL model

**Repo anchors:**
- `extensions/README.md` — two extension systems + index
- `extensions/nv-oos-fleet/dashboard/plugin_api.py` — backend plugin reference
- `bin/hermes-mcp-server.js` + `bin/sync-skills-to-hermes.js` — WebUI client + skill sync
- `addons/fleet-operator/` — `op_*` issuer + config generator
- `docs/operations/fleet/hermes-operator-setup.md` — WP-side runbook
- `docs/developer/integration/hermes-dashboard-extensions-plan.md` — dashboard-extension design
- [Proposal 024](./024-hermes-agent-fleet-operator-implementation-plan.md) · [206](./206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [207](./207-tailscale-remote-agent-access-proposal.md)
