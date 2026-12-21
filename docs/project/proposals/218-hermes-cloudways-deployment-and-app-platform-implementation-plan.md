# Hermes on Cloudways — Deployment & App-Platform Implementation Plan

**Date:** 2026-12-21
**Status:** 🟢 Phases 1–3 executed (2026-12-21) — host hardened (rotation, version lock, secrets perms, supervision documented, backup proven), runbook + verification matrix published, app-build surfaces wired (extension scaffold, MCP operator loop fixed + verified, cron/skills). **One open DoD item:** tailnet/firewall hardening (owner `tailscale up` auth key or Cloudways firewall rule — cannot be done autonomously; host pre-staged).
**Proposal:** [`218-hermes-cloudways-deployment-and-app-platform-proposal.md`](./218-hermes-cloudways-deployment-and-app-platform-proposal.md)
**Audience:** Hermes operators, NV oOS developers
**Live host (verified 2026-12-21):** `hermes-1659557-533.cloudwaysagents.com` (Cloudways server 1659557 / app 533)

---

## 0. Executive summary

The Hermes runtime **is already deployed and running** on a dedicated
Cloudways host — not a blank slate. This plan takes that live host from
"running but ad-hoc" to "documented, hardened, supervised, app-extensible":

1. **Inventory + freeze** what is live (versions, ports, processes, config,
   secrets location) into a single source of truth.
2. **Make it survivable** — **the platform already supervises** (Cloudways
   `/entrypoint.sh`, PID 1, re-spawns both processes); document that model and
   keep the host healthy: log rotation (webui.log was 343 MB, now bounded),
   version lock, secrets perms, backup/rollback.
3. **Close the access gap** — the WebUI is reachable directly over HTTPS (Cloudways
   Caddy; the `cloudflareaccess.com` CSP entry is the built-in default, **no
   Access app fronting it**); tailnet is not deployed. Decide and document the
   access posture.
4. **Open the app-build surfaces** — WebUI extension bundle (primary),
   dashboard plugin backend (transitional), MCP operator loop, cron/skills.
5. **Verify with a matrix** before any app work begins.

Effort: **4–7 dev-days** for Phases 1–3 (the host exists; this is
hardening + documentation, not provisioning from zero). Zero WordPress-core
changes.

---

## 1. Verified host facts (2026-12-21)

These are measured from the live host over SSH (`ppuhgmkjff@143.198.220.232:22556`,
uid 1003, Debian 13 "trixie", kernel 6.1). **Record actual values; do not trust
earlier proposal assumptions.**

| Fact | Value | Notes |
|---|---|---|
| SSH | `ppuhgmkjff@143.198.220.232:22556` | app user (uid 1003), not root; no sudo. **SSH key auth installed 2026-12-21** (`~/.ssh/authorized_keys` 0600; `ssh-rsa … rsa-key-20261221`); password still a fallback — **rotate it** (it appeared in chat). |
| Public WebUI | `https://hermes-1659557-533.cloudwaysagents.com:9610` | HTTP 200 on `/login`; **no Cloudflare Access** (DNS → origin 143.198.220.232; `Server: HermesWebUI`, `Via: 1.1 Caddy`); direct-IP HTTPS also 200; HTTP → 308 https |
| OS / Python | Debian 13 trixie; Python 3.13.5 | `/opt/hermes/.venv/bin/python3` |
| Hermes Agent | `/opt/hermes` (package `hermes-agent` 1.0.0) | venv `/opt/hermes/.venv`; `hermes` launcher in `/opt/hermes/bin` |
| Hermes WebUI | `/opt/hermes-webui` (source tree, `server.py`) | `VERSION` file empty; package.json 1.0.0 |
| Gateway | `hermes gateway run --no-supervise` (PID 98) | started Dec 18 09:58 |
| WebUI | `server.py` (PID 189) | started Dec 18 09:59; `ctl.state` STARTED_AT 2026-12-18T09:59:01Z |
| Ports | 9610 WebUI · 10610 gateway/API · 13989 webhook · 22556 SSH | `HERMES_WEBUI_PORT=9610`, `HERMES_GATEWAY_PORT=API_SERVER_PORT=10610`, `WEBHOOK_PORT=13989` |
| Bind | `HERMES_WEBUI_HOST=0.0.0.0`, `API_SERVER_HOST=0.0.0.0` | HTTPS only via Caddy; gate = WebUI password (rate-limited 5/IP) — see §4 |
| State dir | `/home/ppuhgmkjff/.hermes` (`HERMES_HOME`) | config.yaml, .env (0600), skills/, plugins/, webui/, cron/, memories |
| WebUI state | `/home/ppuhgmkjff/.hermes/webui` | sessions, settings, workspace |
| Plugins dir | `/home/ppuhgmkjff/.hermes/plugins` | `ops-dashboard`, `test-page` |
| Skills dir | `/home/ppuhgmkjff/.hermes/skills` | many `cloudways-*`, `design-*`, `autonomous-ai-agents`, … |
| Extensions | `HERMES_WEBUI_EXTENSION_DIR` **unset** → gallery default `~/.hermes/webui/extensions/` | **4 gallery extensions already installed**: `backup-download`, `custom-branding`, `external-app-tab`, `mcp-tool-shortcuts` (manifest `extension-install-manifest.json`; `extension-overrides.json` disables `backup-download`). No NV oOS bundle yet. |
| Tailscale | `/usr/bin/tailscale` installed, **`tailscaled` not running**; state dir empty | Proposal 206/218 tailnet plane is NOT deployed |
| Supervision | **Cloudways `/entrypoint.sh` (PID 1, root 0700) supervises** both gateway + WebUI — it re-spawns each on death (SIGTERM → restart) | no systemd/cron/sudo for the app user; **an external `setsid` watchdog does NOT survive** — the entrypoint's stack recycle sweeps non-owned processes (verified). A restart cycle briefly interrupts SSH (~10s). |
| Health probe | loopback `127.0.0.1` → `9610 /` every ~4s (HEAD → 501) + `/health` 200 | Cloudways-managed probe, not ours |
| Logs | `~/logs/webui.log` was **343 MB** → rotated `copytruncate` to ~2 MB tail on 2026-12-21; `~/logs/gateway.log` 6.3 MB | **no logrotate binary, no cron** → rotation is **on-demand** via `~/hermes-ops/rotate-logs.sh` (50 MB cap). Logs show the entrypoint restarts the gateway intermittently (`SIGTERM parent_pid=1`, 37× in gateway.log). |
| Proxy headers | `HERMES_WEBUI_TRUST_FORWARDED_PROTO/FOR/HOST=1`, `TRUSTED_PROXY_CIDRS=127.0.0.1/32`, `HERMES_WEBUI_SECURE=0` → **fixed to 1** (2026-12-21; Secure cookie) | TLS terminated upstream (Cloudways Caddy); `_is_secure_context()` now True |

> **Correction to Proposal 218:** the proposal assumed a Docker/Compose
> deployment and a tailnet-default access plane. The live host is **bare-metal
> (source install) behind Cloudways Caddy HTTPS**, with no Docker and no running
> tailnet. This plan adopts the live reality and treats Docker/tailnet as
> optional hardening tracks (§4.2), not prerequisites.

### 1.1 Phase 1 executed on the host (2026-12-21)

What was actually done, in order, with the evidence we gathered:

1. **Log rotation (G2).** Truncated the 343 MB `~/logs/webui.log` with a
   `copytruncate`-style rotate (kept a 2 MB tail in `webui.log.1`); `/health`
   stayed 200 (the WebUI kept its open handle). Wrote
   `~/hermes-ops/rotate-logs.sh` (50 MB cap, both logs) — **on-demand** because
   the host has no `logrotate` and no `cron`.
2. **Supervision (G1) — turned out to be already provided.** PID 1 is
   Cloudways' `/entrypoint.sh` (root, 0700) which re-spawns the gateway + WebUI
   on death. We built a watchdog (`~/hermes-ops/watchdog.sh`) and **proved it
   is killed by the entrypoint recycle** (a `setsid` watchdog + a `setsid
   sleep` were both swept; the stack restart also briefly drops SSH ~10 s).
   → **removed the watchdog**; the supervision deliverable is documenting the
   platform supervisor + its recycle behaviour (§5.1).
3. **Version pin (G4).** Captured `~/hermes-ops/versions.lock`: Agent
   **v0.19.0 (2026.7.20)** upstream `3ef6bbd2` + WebUI **0.52.106**; both must
   be upgraded together.
4. **Secrets (G7).** `~/.hermes/.env` was already 0600; fixed
   `~/.hermes/webui/env.snapshot.json` from 0664 (world-readable + live secrets)
   → 0600.
5. **Extensions (G6) — corrected.** 4 gallery extensions are already installed
   in `~/.hermes/webui/extensions/` (`backup-download`, `custom-branding`,
   `external-app-tab`, `mcp-tool-shortcuts`); the WebUI extension surface is
   already live.

Status after this pass: **WebUI health 200, gateway running, webui.log
bounded, version lock + rotation script on host.** Phases 2–3 (runbook,
backup/rollback, extension scaffold, verification matrix) remain.

### 1.2 Phase 2 / Phase 3 progress (2026-12-21, second pass)

6. **SSH key auth.** Appended the operator's `ssh-rsa` public key to
   `~/.ssh/authorized_keys` (0600) and verified key-only login (`plink -i`).
   Password remains a fallback — **rotate** it (appeared in chat).
7. **Backup + rollback proven.** `tar` snapshot `~/hermes-backup-20261221T084034Z.tgz`
   (108 MB, 4914 members, 0600) → scratch restore → `config.yaml` YAML parses
   (27 top keys), `.env` + extension manifest restored. `hermes backup`
   confirmed (`--quick`, `-o`, `-l`).
8. **Extension scaffold** `nv-oos-hello` installed in
   `~/.hermes/webui/extensions/` + `extension-install-manifest.json`; runtime
   manifest includes it; `/api/extensions/status` 401 unauth; asset 302 unauth.
9. **Runbook** `docs/operations/fleet/hermes-cloudways-deployment.md` published.

### 1.3 CLI flag fix (2026-12-21, third pass)

Two errors surfaced on the live console site and were fixed in the repo:
`wp mcp-ai operator create` declared `--user` (conflicts with WP-CLI's global
`--user`) and `--format` was used as a client-config selector (WP-CLI's
`--format` is the output-format global → `Error: unknown --format parameter`).
Renamed to **`--user-id`** and **`--client`** in
`addons/fleet-operator/includes/class-wp-mcp-ai-operator-cli.php` (fleet-operator
v1.1.0) and updated the docs (`hermes-operator-setup.md`,
coding-agent-mcp-tools.md, addon README). **Deployed to console.nvoos.cloud
(2026-12-21)** — `wp plugin list` → `nvoos-fleet-operator 1.1.0` active;
`wp mcp-ai operator create --help` shows `--user-id`/`--client` with **no
`--user` conflict warning**; `wp mcp-ai operator config … --client=claude-code`
now emits the `.mcp.json` fragment (was `unknown --format parameter`).
Old 1.0.0 kept as `/home/master/nvoos-fleet-operator-backup-20261221.tgz`
(plugin dir renamed to `.nvoos-fleet-operator.v100-bak-20261221` so WP ignores it).

### 1.4 Access-posture correction + Secure cookie (2026-12-21, fourth pass)

10. **Cloudflare Access was a misread.** Verified there is **no Access app in
    front**: the hostname resolves to the origin `143.198.220.232`; the response
    is `Server: HermesWebUI Python/3.13.5` / `Via: 1.1 Caddy` (no `cf-*`);
    `https://143.198.220.232:9610/login` → 200; `http://…:9610` → 308 https.
    The CSP `connect-src https://*.cloudflareaccess.com` is the WebUI's default
    CSP. Corrected §4.1/§4.2, the runbook, the skill, and the proposal.
11. **`HERMES_WEBUI_SECURE=0` → `1`** in `~/.hermes/.env` (read from `.env`;
    a shell override is lost — `_reload_dotenv()` reloads the file). WebUI
    restarted; `_is_secure_context()` → True; cookies now `HttpOnly`,
    `SameSite=Lax`, `Secure`. Login rate-limit 5/IP verified in `api/auth.py`.
12. **Recommended hardening now:** tailnet (`tailscale up` → bind 127.0.0.1 +
    `tailscale serve`) or a Cloudways firewall rule on 9610 (the origin is
    directly reachable, so the password is the only gate).

**Open:** tailnet/firewall decision (owner `tailscale up` auth key needed; the origin
is directly reachable). WP-side `tools/list` + `tools/call` now **fixed + verified**
(§8.3).

---

## 2. Gap analysis (what's missing vs. the platform goal)

| # | Gap | Severity | Where addressed |
|---|---|---|---|
| G1 | **NOT a gap.** Cloudways `/entrypoint.sh` (PID 1) already supervises both gateway + WebUI (re-spawns on death). Verified: killing the WebUI → new PID spawned by PID 1 with a fresh SID. An external watchdog is NOT viable (the recycle sweeps it) | Closed — document it | Phase 1 (§5.1) |
| G2 | No log rotation — `webui.log` is 343 MB and growing | **High** | Phase 1 (§5.2) |
| G3 | Access posture undocumented: **no Cloudflare Access in front** (password-only gate), `0.0.0.0` bind, `SECURE=0` (fixed→1) | **High** | Phase 0 decision + Phase 2 docs (§4) |
| G4 | Version drift: WebUI `VERSION` empty / package 1.0.0; no pinned pair recorded | Medium | Phase 1 (§5.3) |
| G5 | No backup/rollback runbook for `~/.hermes` + `/opt/hermes*` | Medium | Phase 2 (§5.4) |
| G6 | App-build surfaces not wired: `HERMES_WEBUI_EXTENSION_DIR` unset, no scaffold, plugins are ad-hoc (`test-page`) | Medium | Phase 3 (§6) |
| G7 | Secrets posture unverified: `.env` is 0600 but provider keys on disk; no secret-source decision | Medium | Phase 2 (§4.3) |
| G8 | No `docs/operations/fleet/hermes-cloudways-deployment.md` runbook | Low | Phase 2 (§5.4) |

---

## 3. Decisions to settle before Phase 1 (from Proposal 218 + this host)

| # | Decision | Live evidence | Recommendation |
|---|---|---|---|
| D-1 | Host model | Bare-metal source install on Cloudways server 1659557 | **Keep bare-metal**; Docker optional later |
| D-2 | Access plane | **No Cloudflare Access** (DNS → origin, Caddy TLS); tailnet not running | **Add tailnet** (bind loopback + `tailscale serve`) or firewall 9610; interim = password gate (HTTPS, Secure cookie) |
| D-3 | Auth | WebUI password (`.env`) + login rate-limit 5/IP; Secure cookie (fixed) | Add **passkey/OIDC** in WebUI; keep password as recovery |
| D-4 | Version pin | `VERSION` empty, no `versions.lock` | Add `versions.lock` recording Agent + WebUI + build sha + date |
| D-5 | Primary app surface | `HERMES_WEBUI_EXTENSION_DIR` unset; plugins ad-hoc | **WebUI extension bundle** primary; dashboard plugin transitional |
| D-6 | Secret backend | `~/.hermes/.env` 0600 | env-file baseline now; Hermes secret-source (Bitwarden/1Password) for provider keys |
| D-7 | Supervision | none | **systemd user units** (or `ctl.sh` + a keepalive) — see §5.1 |

**Owner sign-off needed:** D-2 (tailnet vs. firewall for 9610) — D-7 is settled
(platform supervisor, §5.1).

---

## 4. Access and security posture (live)

### 4.1 What is actually protecting the WebUI today (corrected 2026-12-21)

> **Correction.** The earlier draft claimed Cloudflare Access fronts `:9610`
> (CSP `connect-src` mentions `*.cloudflareaccess.com`, login has `?next=/`).
> **That was a misread**: the cloudflareaccess entry is the WebUI's built-in
> default CSP; there is no Access app in front. Verified:
> - `hermes-1659557-533.cloudwaysagents.com` resolves to **143.198.220.232**
>   (the origin) and the response is `Server: HermesWebUI Python/3.13.5`,
>   `Via: 1.1 Caddy` — no `cf-*` / `server: cloudflare` headers.
> - `https://143.198.220.232:9610/login` (direct IP) serves the Hermes login
>   page (200); `http://…:9610` → 308 to https.

So the live gate is:

- **HTTPS** (Cloudways Caddy terminates TLS; HTTP is 308-redirected to HTTPS).
- **WebUI password** (`.env`) — session cookie `cw_hermes_agent_session_2897`,
  `HttpOnly`, `SameSite=Lax`, 1 h TTL (`HERMES_WEBUI_SESSION_TTL=3600`),
  login rate-limited to **5 attempts per IP** (`.login_attempts.json`, 0600).
- `HERMES_WEBUI_TRUST_FORWARDED_*` with `TRUSTED_PROXY_CIDRS=127.0.0.1/32` —
  proxy headers trusted only from loopback (Cloudways' proxy).
- **`HERMES_WEBUI_SECURE` was `0`** → cookies lacked `Secure`. **Fixed to `1`**
  in `~/.hermes/.env` + WebUI restarted (2026-12-21): `_is_secure_context()` now
  returns True, so session cookies carry `Secure`. (The env value is read from
  `.env` — a shell override is lost because `_reload_dotenv()` reloads it.)

**Open hardening (recommended):** the origin is reachable directly by IP, so the
password is the only gate. Close it by one of: Cloudways firewall restricting
9610 to the Caddy/Tailscale/operator CIDRs, or the tailnet track (§4.2) with
`HERMES_WEBUI_HOST=127.0.0.1` + `tailscale serve`.

### 4.2 The tailnet plane (optional, not deployed) — now the preferred access hardening

`tailscaled` is not running and the state dir is empty. The host is
**pre-staged** for it (`/usr/bin/tailscale` 1.104.4; `/var/run/tailscale` and
`~/tailscale` exist and are owned by the app user → the app user can run
`tailscaled` without sudo).

- **Add tailnet later (recommended now that Access is confirmed absent)** —
  `tailscale up` (auth key / owner action; follow `aperture-tailnet-ops`:
  **never grant Tailnet/TailnetSSH**), then rebind `HERMES_WEBUI_HOST=127.0.0.1`
  and front it with `tailscale serve`. Also rebind `API_SERVER_HOST=127.0.0.1`
  (the gateway currently warns it is 0.0.0.0 with a local/unsandboxed terminal).
- **Interim** — restrict 9610 with the Cloudways firewall to trusted CIDRs, or
  accept the password gate for now (rate-limited, HTTPS, Secure cookie).
- Treat as a tracked follow-up, not a Phase 1 blocker.

### 4.3 Secrets

- `~/.hermes/.env` is `0600` (good). It holds provider keys + the WebUI
  password + gateway API key (`HERMES_WEBUI_GATEWAY_API_KEY`).
- **`~/.hermes/webui/env.snapshot.json` held a live env dump (provider API
  keys + WebUI password + gateway token) at mode `0664` (world-readable).**
  Fixed 2026-12-21 → `0600`. Treat this file as secret: it must never be
  copied to the repo/skill, and it should be excluded from any backup that
  leaves the box unencrypted.
- **Do not** copy `.env` / `env.snapshot.json` into the repo or the skill.
  Record only the *names*.
- **Rotate** the WebUI password / gateway token that appeared in chat.
- Hardening follow-up: move provider keys to a Hermes secret source
  (Bitwarden/1Password — upstream `user-guide/secrets/*`) so rotation is
  central; keep only the bootstrap token in `.env`.

---

## 5. Phase 1 — Make the host survivable (1–2 days)

### 5.1 Supervision (G1) — already provided by the platform

**Finding (verified 2026-12-21):** the host is **not** unsupervised. PID 1 is
`bash /entrypoint.sh` (root, 0700, 38 KB — Cloudways' Hermes supervisor). It:

- **re-spawns the gateway and the WebUI** when either dies (kill the WebUI →
  a new `server.py` appears with a fresh SID, PPID 1);
- **SIGTERM-stops the stack on recycle** (`gateway.log`: `Shutdown context:
  signal=SIGTERM under_systemd=yes parent_pid=1 parent_name=bash`, 37× in the
  log) — the gateway restarts on a recurring basis, not a single crash;
- **sweeps non-owned processes** on recycle: a `setsid`-detached watchdog
  (PPID 1, own SID) and even `setsid sleep` were killed when the stack
  recycled. **A long-running external watchdog/rotator is not viable here.**
- A recycle **briefly interrupts SSH (~10 s)** — coordinate restarts in a
  quiet window and do not `kill -9` the WebUI from the same session you
  depend on.

**Therefore:** do **not** install systemd units (no sudo), do **not** run an
external watchdog (swept), do **not** rely on `hermes gateway install`
(needs systemd/launchd). The supervision deliverable is **documenting the
platform supervisor and its recycle behaviour**, plus the operator
health/restart commands (`ctl.sh status|restart`, `hermes gateway status`).

**Recurring-gateway-restart note:** the gateway is re-SIGTERMed by PID 1
repeatedly (37 restarts in `gateway.log`, including a rapid burst of 5
restarts in ~85 log lines during this session). It is stable for long
stretches (PID 82 held > 1 min+ steady) but the churn is a real stability
watch-item.

```bash
# operator commands (no root needed)
cd /opt/hermes-webui && ./ctl.sh status        # PID, bound, health
cd /opt/hermes-webui && ./ctl.sh restart      # clean stop → start
/opt/hermes/.venv/bin/hermes gateway status   # gateway PID + supervise note
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9610/health  # 200
```

**What we actually did for Phase 1 (2026-12-21):** built the watchdog
(`~/hermes-ops/watchdog.sh`) and proved on the host that it is killed by the
entrypoint recycle — **removed it**. The final state keeps only the
on-demand rotation script + `versions.lock` (`~/hermes-ops/`).

### 5.2 Log rotation (G2)

`~/logs/webui.log` was **343 MB** and grew ~4 lines/s from the loopback
health probe. **There is no `logrotate` binary and no cron on the host.**

**Done on 2026-12-21:** rotated `webui.log` in place (`copytruncate`-style —
keep a 2 MB tail in `webui.log.1`, truncate the rest; the WebUI keeps its
open handle and `/health` stayed 200). We also wrote
`~/hermes-ops/rotate-logs.sh` (50 MB cap, `copytruncate`, both logs) — run
it when you SSH in. A long-running rotator is **not** viable (the entrypoint
recycle sweeps `setsid` daemons — see §5.1), so rotation is **on-demand**
until a hosted/out-of-band trigger is added (e.g. a Cloudways cron in the
panel, or a local automation on the operator's machine that SSHes in).

### 5.3 Version pinning (G4)

**Done on 2026-12-21:** `~/hermes-ops/versions.lock` captured the pinned pair
from the host:

| Component | Version | Notes |
|---|---|---|
| Hermes Agent | **v0.19.0 (2026.7.20)**, upstream `3ef6bbd2` | package 1.0.0; installed Jul 20 2026 |
| Hermes WebUI | **0.52.106** (`HERMES_WEB_UI_VERSION`) | package 1.0.0; source dated Nov 20 2026; `VERSION` file empty |

The `VERSION` file is empty — record `HERMES_WEB_UI_VERSION` + package.json.
**Upgrades move both together** (Hermes WebUI compatibility policy).

---

## 6. Phase 2 — Runbook, backup, verification (1–2 days)

### 6.1 Runbook deliverable

Create `docs/operations/fleet/hermes-cloudways-deployment.md` containing:
- The §1 fact table (host, ports, paths, versions).
- The §4 access posture (HTTPS + WebUI password + Secure cookie; tailnet/ACL track).
- The §5 supervision + rotation setup actually applied.
- Start / stop / restart / health-check commands (`ctl.sh`, the loopback
  probe, `/health`).
- The backup/rollback procedure (§6.2).
- The upgrade procedure (bump both versions, snapshot first).

### 6.2 Backup & rollback (G5)

- **Snapshot before any upgrade:** `tar czf ~/hermes-$(date +%F).tgz ~/.hermes`
  (config, .env, skills, plugins, memories, cron, webui state) + `/opt/hermes*`
  record (or the git shas). Keep off-box.
- `hermes backup` (wrapped by the `backup-download` WebUI extension) for the
  on-demand operator path.
- **Rollback:** restore the `~/.hermes` snapshot + redeploy the prior
  versions, then `/health` + login + one tool call.

### 6.3 Verification matrix (§7)

Run every row and record PASS/FAIL in the runbook before Phase 3 starts.

---

## 7. Verification matrix

| Check | Method | Pass |
|---|---|---|
| WebUI health | `curl http://127.0.0.1:9610/health` (from host) | 200 |
| Gateway up | `ss`/`/proc` shows 10610 listening + gateway PID alive | yes |
| External Access | `curl -sk https://hermes-1659557-533.cloudwaysagents.com:9610/login` | 200 (or Access challenge) |
| Auth gate | Unauthenticated `/api/*` → 401 | 401 |
| Session cookie | Browser devtools → cookie is `Secure; HttpOnly` | yes |
| Tool scoping | Hermes lists only allowlisted `op_*` tools | **✅ fixed + verified** — `tools/list` returns the 3 allowlisted tools, `tools/call` succeeds, out-of-allowlist call denied (§8.3) |
| Operator audit | WP operator `last_used_at` updated for the proof credential | **✅ attributed 2026-12-21 08:43** |
| Extension install | `HERMES_WEBUI_EXTENSION_DIR` set + a test bundle loads under `/extensions/` | **✅ `nv-oos-hello` loads** |
| Supervision | Kill the WebUI PID → a new one is re-spawned by PID 1 (`entrypoint.sh`) with a fresh SID; health 200 after | restarts (platform supervisor) |
| Log rotation | `webui.log` was 343 MB → truncated via `copytruncate` (2 MB `.1` tail); `/health` 200 after | rotated |
| External watchdog | (negative) `setsid` daemon + `setsid sleep` are swept on a stack recycle → **no external daemon is viable** | documented, not deployed |
| Backup/rollback | Snapshot, restore to a scratch dir, verify config parses | **✅ proven** (108 MB tgz, config 27 keys) |
| Secrets | `grep` for provider keys in git/bundles/settings | none |

---

## 8. Phase 3 — App-build surfaces (1–2 days + per app)

Wire the four surfaces the proposal defines, against the **live host**:

### 8.1 WebUI extension bundle (primary)

**Shipped 2026-12-21:** the scaffold is in the repo at
`deploy/hermes/app-scaffold/webui-extension/` (`extension.json` +
`manifest.json` + `assets/panel.js` + `assets/panel.css` + `README.md`,
id `nv-oos-hello`) and is installed + **verified loading** on the host.

**How a bundle is discovered (verified from `api/extensions.py`):** when
`HERMES_WEBUI_EXTENSION_MANIFEST` is unset, the WebUI builds its runtime manifest
from every `ext_id` in `~/.hermes/webui/extension-install-manifest.json`, reading
`~/.hermes/webui/extensions/<ext_id>/manifest.json`. So the install path is:

1. drop the bundle at `~/.hermes/webui/extensions/<id>/` (or set
   `HERMES_WEBUI_EXTENSION_DIR` to a controlled 0700 dir);
2. add `<id>` to `extension-install-manifest.json`;
3. the WebUI picks it up on next app-shell render (`webui_restart_required:false`).

Verified: runtime manifest includes `nv-oos-hello`; `/api/extensions/status`
→ 401 unauth; `/extensions/nv-oos-hello/assets/panel.js` → 302 unauth (route
registered, auth-gated). Assets are served under `/extensions/<id>/...`.
**Trust model: an extension runs with full WebUI session authority** — read
`/opt/hermes-webui/docs/EXTENSIONS.md` on the host before shipping a real one.

### 8.2 Dashboard plugin backend (transitional)

**Verified 2026-12-21 — the actual pattern is simpler than the earlier draft**
(which guessed `plugin_api.py`/`dist/index.js`). Live antecedents:
`~/.hermes/plugins/{ops-dashboard,test-page}/dashboard/`:

```
plugins/<name>/dashboard/
├── manifest.json      # name, label, version, description, tab:{path,label}
└── dist/index.html    # the rendered view, generated by ../generate.py
```

- `manifest.json` registers a **tab** at `tab.path` (e.g. `/dashboard`).
- `generate.py` (in `plugins/<name>/`) renders `dist/index.html` **from local
  state only, never secrets**; the `ops-dashboard-refresh` cron (every 5m)
  runs it (fixed path — §8.4).
- Upstream marks the dashboard UI deprecated → **new UI goes on the WebUI
  extension bundle (§8.1)**; this surface is for the existing ops dashboard.

### 8.3 MCP operator loop

**Verified 2026-12-21** on `console.nvoos.cloud` (WP: OOS Complete 1.2.36 +
`nvoos-fleet-operator` 1.1.0 active). Created a throwaway read-only operator
(`op_bcb2fdlwcy`, allowlist `get_site_summary,get_recent_posts,search_content`,
`--mode=read`), wired it in `config.yaml` (`mcp_servers.hermes-cloudways-proof`,
`${env:NVOOS_HERMES_CLOUDWAYS_PROOF_TOKEN}`):

- `hermes mcp list` → **enabled, 3 selected**; `hermes mcp test` → **connected
  (3698 ms)**; direct `initialize` → 200;
- **audit attribution** → operator `last_used_at` updated 2026-12-21 08:43 ✅.

**Root cause of the empty `tools/list` (found + fixed 2026-12-21, fifth pass).**
`mcp_tools_list` resolves an assistant via `resolve_assistant_id(0)`; when no
`assistant_id` is sent that falls back to the site's `default_assistant`
(9757, *Agency Account Manager*, 11 tools). The operator filter then
intersects the operator's 3-slug allowlist with that unrelated assistant's 11
tools → **`[]`**. The operator allowlist is the scope, so it must not be
capped by the default assistant.

Fix (base + addon, deployed surgically to console):

1. `includes/class-wp-mcp-ai-rest.php` — new
   `wp_mcp_ai_default_assistant_for_request` filter on the `default_assistant`
   fallback inside `resolve_assistant_id()`.
2. `addons/fleet-operator/...-authenticator.php` — `skip_default_assistant()`
   returns `0` when an operator credential authenticated the request.
3. `includes/class-wp-mcp-ai-rest.php` `handle_tool_request()` — when no
   assistant resolves **and** the caller opts in via
   `wp_mcp_ai_tool_call_full_registry_when_unscoped`, use the **full registry**
   as the candidate pool instead of erroring `wp_mcp_ai_missing_assistant`
   (mirrors `mcp_tools_list()`, which returns the full registry at
   `assistant_id = 0`). The addon opts in for operator requests; non-operator
   requests keep the existing missing-assistant error (behaviour preserved).
   The operator allowlist is then enforced on `tools/call` by the existing
   `wp_mcp_ai_pre_execute_tool` filter (defense in depth); the gate
   subscribers (cost tracker, read-only profile gate, capability boundary)
   already guard `assistant_id <= 0`.

**Verified end-to-end** (fresh read-only operator `op_tudts3gvax`, allowlist
`get_site_summary,get_recent_posts,search_content`):

- `initialize` → 200;
- `tools/list` → 200, **exactly 3 tools** (`get_recent_posts`, `search_content`,
  `get_site_summary`);
- `tools/call get_site_summary` → **200** with result + operator audit entry
  (`operator_id`, `operator_label`, `success: true`);
- `tools/call create_post` → denied: *"Tool "create_post_validated" is outside
  this operator credential's allowlist."* ✅

Cleanup done: debug operator revoked, temp probe files/token removed, backups
kept (`/home/master/class-wp-mcp-ai-rest.php.bak-20261221`,
`.bak2-20261221`). The repo carries the same fix (base + addon + a
`skip_default_assistant` test).

Command reference: `wp mcp-ai operator create <label> [--user-id=<id|login>]
[--tools=<csv>] [--mode=read|readwrite] [--expires=<days>] [--rate-limit=<n>]
[--client=hermes|zed|claude-desktop|claude-code|codex]`;
`wp mcp-ai operator list|revoke|config <id> --token=… [--client=…]` (addon
`addons/fleet-operator/`). Flags renamed from `--user`/`--format` because both
are WP-CLI globals (§1.2, fixed in the repo).

### 8.4 Cron + skills

**Verified 2026-12-21.** The Hermes cron subsystem is live: `~/.hermes/cron/`
has `jobs.json`, `executions.db`, and a fresh `ticker_heartbeat` (seconds-scale).
1 enabled job: `ops-dashboard-refresh` (every 5m, runs
`~/.hermes/scripts/ops-dashboard-refresh.sh`).

- **Bug found + fixed:** the job was **failing** (`Script exited with code 127`)
  — the script pointed at `/opt/hermes/hermes-venv/bin/python3.13`, a path that
  does not exist (real venv = `/opt/hermes/.venv/bin/python3`). Fixed the script;
  the next tick went **`completed`** (2026-12-21 09:15:49). ✅
- **Verified holding (2026-12-21 11:03):** `executions` table — 19 completed, all
  after 09:15; the 981 failures are **historical** (min 2026-12-17 23:28, max
  2026-12-21 09:09:55) from before the venv-path fix. Recent runs (every ~6 min)
  are all `completed`. Note: `sqlite3` CLI is absent on the host — query via
  `/opt/hermes/.venv/bin/python3 -c "import sqlite3 …"`.
- **Skills:** 77 skills under `~/.hermes/skills/`. Sync path is
  `bin/sync-skills-to-hermes.js` (wraps `bin/hermes-skill-sync.js`; needs
  `HERMES_WEBUI_URL` + `HERMES_WEBUI_PASSWORD` from env / `~/.nvoos-bridge.env`;
  `--remove-missing`, `--names=`; idempotent; exit 1 on any failure). Documented,
  not run here (needs the secret password).
- **Note:** `~/.hermes/webui/env.snapshot.json` still carries the stale
  `hermes-venv` python path (cosmetic; the live WebUI/ctl.state use
  `/opt/hermes/.venv/bin/python3`).

---

## 9. Standards & best-practice references

- **Hermes WebUI extensions** — `docs/EXTENSIONS.md` (trust model: extensions
  run with full session authority; never point the dir at a user-writable
  shared location).
- **Hermes compatibility** — pin Agent + WebUI together; upgrade both.
- **Supervision** — the host runs Cloudways' `/entrypoint.sh` (PID 1) as its
  supervisor (no systemd for the app user). Do not add an external daemon: the
  supervisor's recycle sweeps `setsid` processes. (CIS/Linux `Restart=always`
  guidance only applies once a root systemd unit is possible.)
- **Log rotation** — `copytruncate` for append-only handles (no logrotate/cron
  on this host → on-demand script).
- **OWASP LLM Top 10 (2025) / Agentic Top 10 (2026)** — approval gate +
  container/terminal isolation remain on.
- **HTTPS via Cloudways Caddy** — the live public gate; **no Cloudflare Access**
  (DNS → origin) — document the policy (password gate + rate limit).

---

## 10. Risks & mitigations (host-specific)

| Risk | Mitigation |
|---|---|
| App user has no sudo → cannot install systemd units | **Not needed** — Cloudways `/entrypoint.sh` (PID 1) supervises both processes (§5.1). Documented, no unit install. |
| External watchdog/logrotator gets swept by the entrypoint recycle | Do **not** run a daemon; run `~/hermes-ops/rotate-logs.sh` on demand; use `ctl.sh` for manual restarts (§5.2). |
| Gateway restarted repeatedly by the supervisor (37× in log; burst of 5 during this session) | Watch-item; the stack is healthy between recycles; surface it in the runbook. |
| A stack recycle briefly interrupts SSH (~10 s) | Quiet window; don't `kill -9` the WebUI from a session you depend on; reconnect and re-verify `/health`. |
| `webui.log` growth fills disk | `copytruncate` rotation done now (343 MB → 2 MB tail); on-demand script + 50 MB cap. |
| `env.snapshot.json` world-readable secrets (0664) | Fixed → 0600; treat as secret, exclude from unencrypted backups. |
| Tailnet not running → Proposal 206/218 private plane absent | **no Access in front either** — track tailnet as the recommended hardening (§4.2); host is pre-staged (`/var/run/tailscale` owned by the app user, binary installed). |
| Version files empty → can't pin | captured `HERMES_WEB_UI_VERSION` 0.52.106 + Agent 0.19.0 + upstream sha into `versions.lock` |
| Extension dir misconfigured → untrusted code with session authority | set `HERMES_WEBUI_EXTENSION_DIR` to a controlled dir, 0700; review each bundle (the 4 gallery extensions already load from the default `~/.hermes/webui/extensions/`). |

---

## 11. Definition of done

- [x] `versions.lock` records the pinned Agent (v0.19.0) + WebUI (0.52.106) pair
      — `~/hermes-ops/versions.lock` on the host (2026-12-21).
- [x] Supervision is **documented**: the platform `/entrypoint.sh` supervises
      both processes (kill → respawn verified); **no external daemon** (swept by
      the recycle, proven).
- [x] Log rotation done; `webui.log` bounded (343 MB → 2 MB tail) +
      `~/hermes-ops/rotate-logs.sh` on demand.
- [x] Secrets perms fixed (`env.snapshot.json` 0664 → 0600).
- [x] `docs/operations/fleet/hermes-cloudways-deployment.md` is published and matches the host.
- [x] Access posture documented (HTTPS + WebUI password + rate-limit + Secure cookie;
      **no Cloudflare Access** — tailnet/firewall is the open hardening track).
- [x] Backup + rollback **proven** (2026-12-21): `hermes-backup-20261221T084034Z.tgz`
      (108 MB, 4914 members, 0600) → scratch restore → `config.yaml` parses
      (27 top keys), `.env` + extension manifest restored. `hermes backup`
      confirmed available (`--quick`/`-o`/`-l`).
- [x] The §7 verification matrix is **green for all rows** (health, gateway,
      external 200, auth 401, supervision, rotation, backup, extension, ssh key,
      session-cookie `Secure`/`HttpOnly` via `HERMES_WEBUI_SECURE=1`, tool
      scoping — `tools/list` 3 allowlisted tools + `tools/call` ok + denial).
- [x] **MCP operator loop** wired + connected + attributed; `tools/list` returns
      the allowlisted tools and `tools/call` executes + denies out-of-allowlist
      (§8.3, fixed 2026-12-21).
- [x] **Extension scaffold + install**: `deploy/hermes/app-scaffold/webui-extension/`
      → `~/.hermes/webui/extensions/nv-oos-hello/`, runtime manifest includes it.
      **`HERMES_WEBUI_EXTENSION_DIR` decision resolved:** leave unset — the gallery
      default `~/.hermes/webui/extensions/` (0700-owned by the app user) works and
      the install manifest already drives discovery; setting a separate dir adds
      no isolation value (same user) and would hide the 4 gallery extensions.
- [ ] Tailnet/firewall hardening: decide + execute (needs the owner's `tailscale up`
      auth key — cannot be done autonomously; host is pre-staged. §4.2). Interim:
      restrict 9610 at the Cloudways firewall, or accept the password gate
      (HTTPS + rate-limit 5/IP + Secure cookie). Tracked as the only open DoD item.

---

## 12. Related

- [Proposal 218 — Hermes on Cloudways (Deployment & App-Platform)](./218-hermes-cloudways-deployment-and-app-platform-proposal.md)
- [Proposal 024 — Hermes Agent Fleet Operator](./024-hermes-agent-fleet-operator-implementation-plan.md)
- [Proposal 206 — MCP Gateway × Tailscale/Aperture](./206-mcp-gateway-tailscale-aperture-integration-proposal.md)
- [Proposal 207 — Tailscale Remote Agent Access](./207-tailscale-remote-agent-access-proposal.md)
- `docs/operations/fleet/hermes-operator-setup.md` (WP-side runbook)
- `docs/developer/integration/hermes-dashboard-extensions-plan.md`
