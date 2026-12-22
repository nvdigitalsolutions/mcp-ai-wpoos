# Hermes on Cloudways — Deployment Runbook

Operational runbook for the dedicated **Hermes Agent + Hermes WebUI** host on
Cloudways (separate from the WordPress fleet). This is the "how to operate it"
companion to the Proposal 218 plan.

> Plan: [`docs/project/proposals/218-hermes-cloudways-deployment-and-app-platform-implementation-plan.md`](../../project/proposals/218-hermes-cloudways-deployment-and-app-platform-implementation-plan.md)
> Proposal: [`docs/project/proposals/218-hermes-cloudways-deployment-and-app-platform-proposal.md`](../../project/proposals/218-hermes-cloudways-deployment-and-app-platform-proposal.md)
> WP-side operator credential: [`hermes-operator-setup.md`](./hermes-operator-setup.md)

**Never store secrets in this file.** Passwords, tokens and provider keys live
on the host (`~/.hermes/.env`, 0600) and in the operator's password manager.

---

## 1. Host facts (verified 2026-12-21)

| Item | Value |
|---|---|
| Hostname | `<hermes-host>` |
| Cloudways server / app | <server-id> / <app-id> |
| SSH | `<ssh-user>@<host-ip>` **port <ssh-port>** (app user uid 1003, **no sudo**) |
| OS / Python | Debian 13 "trixie", kernel 6.1; Python **3.13.5** (`/opt/hermes/.venv`) |
| Hermes Agent | `/opt/hermes` — **v0.19.0 (2026.7.20)**, upstream `3ef6bbd2`, pkg 1.0.0 |
| Hermes WebUI | `/opt/hermes-webui` — **0.52.106**, pkg 1.0.0, `server.py` |
| Gateway | `hermes gateway run --no-supervise` — port **10610** |
| WebUI | `/opt/hermes-webui/server.py` — port **9610** |
| Webhook | port **13989** |
| State dir | `<hermes-home>/.hermes` (config.yaml, `.env` 0600, skills/, plugins/, webui/, cron/, memories/) |
| WebUI state | `<hermes-home>/.hermes/webui` (sessions, settings.json, workspace, `env.snapshot.json` **0600**) |
| Plugins | `<hermes-home>/.hermes/plugins` — `ops-dashboard`, `test-page` |
| Extensions | `~/.hermes/webui/extensions/` — `backup-download`, `custom-branding`, `external-app-tab`, `mcp-tool-shortcuts`, `nv-oos-webui-ops` |
| Ops scripts | `~/hermes-ops/rotate-logs.sh`, `~/hermes-ops/versions.lock` |
| Logs | `~/logs/webui.log` (bounded to ~2 MB tail 2026-12-21), `~/logs/gateway.log` (6.3 MB) |
| Public WebUI | `https://<hermes-host>:9610` — HTTPS via Cloudways Caddy (**no Cloudflare Access**), WebUI password gate |

Ports (decode from `/proc/net/tcp` if `ss`/`netstat` missing — both are):
`2972`=10610 · `258A`=9610 · `36A5`=13989 · `581C`=<ssh-port>.

### Connecting

**SSH key auth is installed (2026-12-21)** — the app user `<ssh-user>` now has a
key in `~/.ssh/authorized_keys` (0600). Use the private key (`.ppk` in the
operator's key store, never in the repo):

```bash
PLINK="/c/Program Files/PuTTY/plink.exe"
"$PLINK" -ssh -P <ssh-port> -batch \
  -i "/path/to/hermes_private_key.ppk" \
  <ssh-user>@<host-ip> "whoami; hostname"
```

Password auth still works as a fallback (the app-user password in the password
manager); **rotate it** — it is no longer needed for the day-to-day path.

- First connect: drop `-batch` and accept the host key (or pipe `y`).
- For non-trivial commands use `-m scriptfile` (strip CR with
  `sed -i 's/\r$//'`), not a long inline string.
- `$HOME` is `<hermes-home>`.

---

## 2. Access posture

> **Corrected 2026-12-21.** There is **no Cloudflare Access** in front of `:9610`.
> Earlier docs inferred it from the CSP `connect-src https://*.cloudflareaccess.com`
> entry — that is the WebUI's built-in default CSP, not an Access gate.
> Verified: the hostname resolves to **<host-ip>** (origin)
> and the response is `Server: HermesWebUI Python/3.13.5`, `Via: 1.1 Caddy`
> (no `cf-*` headers); `https://<host-ip>:9610/login` (direct IP) also 200;
> `http://…:9610` → 308 to https.

- **HTTPS** (Cloudways Caddy terminates TLS; HTTP is 308-redirected to HTTPS).
- **WebUI password** in `.env`; session cookie `cw_hermes_agent_session_2897`,
  `HttpOnly`, `SameSite=Lax`, 1 h TTL (`HERMES_WEBUI_SESSION_TTL=3600`);
  login rate-limited **5 attempts per IP** (`.login_attempts.json`, 0600).
- `HERMES_WEBUI_TRUST_FORWARDED_PROTO/FOR/HOST=1` with
  `TRUSTED_PROXY_CIDRS=127.0.0.1/32` — proxy headers trusted only from loopback
  (Cloudways' proxy).
- **`HERMES_WEBUI_SECURE` was `0`** (cookies lacked `Secure`) → **set to `1`**
  and WebUI restarted (2026-12-21). `_is_secure_context()` is now True so
  session cookies carry `Secure`. (Read from `.env` — a shell override is lost
  because `_reload_dotenv()` reloads the file.)
- `HERMES_WEBUI_HOST=0.0.0.0` and `API_SERVER_HOST=0.0.0.0` are reachable
  directly — the **password** is the only gate. The gateway (10610) is also
  0.0.0.0 and logs a warning about the unsandboxed local terminal (§9).
- **Tailnet:** not deployed (`tailscaled` not running, no state/auth). The host
  is **pre-staged** (`/usr/bin/tailscale` 1.104.4; `/var/run/tailscale` and
  `~/tailscale` exist, owned by the app user). Recommended hardening: `tailscale up`
  (auth key / owner action; follow `aperture-tailnet-ops` — **never grant
  Tailnet/TailnetSSH**), then rebind `HERMES_WEBUI_HOST=127.0.0.1` (+ `API_SERVER_HOST`)
  and front with `tailscale serve`. Interim: restrict 9610 in the Cloudways
  firewall to trusted CIDRs.

---

## 3. Supervision (how the host keeps itself up)

The host is **not** unsupervised. PID 1 is `bash /entrypoint.sh` (root, 0700) —
Cloudways' Hermes supervisor:

- **re-spawns** the gateway and the WebUI when either dies (kill the WebUI → a
  new `server.py` appears with a fresh SID, PPID 1);
- **SIGTERM-stops the stack on recycle** (`gateway.log`: `Shutdown context:
  signal=SIGTERM under_systemd=yes parent_pid=1 parent_name=bash`);
- **sweeps non-owned processes** on recycle — a `setsid` watchdog (PPID 1, own
  SID) and even a `setsid sleep` are killed. **Do not run an external
  watchdog/daemon** (it will be swept and fights the supervisor).
- A recycle **briefly interrupts SSH (~10 s)** — don't `kill -9` the WebUI from
  the session you depend on; reconnect and re-check `/health`.

No sudo, no systemd, no cron, no logrotate on this host — do not try to install
systemd units or `hermes gateway install` (needs systemd/launchd).

**Recurring gateway restarts (watch-item):** the supervisor re-SIGTERMs the
gateway repeatedly — 37 restarts in `gateway.log`, including a 5-restart burst.
The stack is healthy between recycles (PID stable for minutes). Not a hard
fault; monitor it.

---

## 4. Start / stop / restart / health

All as `<ssh-user>`, no root:

```bash
# WebUI
cd /opt/hermes-webui
./ctl.sh status      # PID, bound 0.0.0.0:9610, health (sessions/streams)
./ctl.sh restart     # clean stop (drain up to 90 s) → start
./ctl.sh logs --lines 50

# Gateway
/opt/hermes/.venv/bin/hermes gateway status
# restart = let the supervisor do it (kill the PID) or:
/opt/hermes/.venv/bin/hermes gateway run --no-supervise &   # last resort

# Health (from the host)
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9610/health   # 200

# From outside (direct / hostname; HTTPS via Caddy)
curl -sk -o /dev/null -w '%{http_code}\n' \
  https://<hermes-host>:9610/login              # 200 / Access challenge
```

The Cloudways loopback probe hits `9610 /` (HEAD) every ~4 s → `501` in
`webui.log` — that is the managed health probe, **not a fault**.

---

## 5. Log rotation (on-demand)

No `logrotate`/`cron` on the host, and a long-running rotator is swept by the
supervisor recycle. So rotation is **on-demand**:

```bash
~/hermes-ops/rotate-logs.sh          # 50 MB cap, copytruncate, both logs
```

It keeps a 2 MB tail in `<log>.1` and truncates in place; the WebUI/gateway keep
their open file handles (`/health` stays 200). `webui.log` was rotated from
**343 MB → ~2 MB** on 2026-12-21. Run it when you SSH in (or from your local
automation that connects via SSH).

---

## 6. Backup & rollback

**Proven 2026-12-21** (snapshot → scratch restore → `config.yaml` parses, 27 top keys; `.env`, extension manifest restored):

- **Canonical:** `hermes backup` (zip of config/skills/sessions/data; excludes the
  agent codebase). `--quick` snapshots only critical state (config, state.db,
  `.env`, auth, cron); `-o <path>`; `-l <label>`.
- **Full `~/.hermes` tarball** (what we verified):
  ```bash
  tar czf ~/hermes-backup-$(date -u +%Y%m%dT%H%M%SZ).tgz \
    --warning=no-file-changed -C "$HOME" .hermes
  chmod 600 ~/hermes-backup-*.tgz
  ```
  `tar` exits **1** when a file changes while reading (logs/state.db on a live
  dir) — that is expected, not a failure; verify with `tar tzf … >/dev/null`.
- **Keep it off-box** — the archive holds `~/.hermes/.env` and
  `~/.hermes/webui/env.snapshot.json` (live secrets). Encrypt before copying
  anywhere; never put it in a repo or chat.
- **Rollback:** stop the stack, restore the snapshot over `~/.hermes`, redeploy
  the prior pinned versions (`~/hermes-ops/versions.lock`), then verify
  `/health` 200 + login + one tool call.
- Snapshot on the host now:
  `~/hermes-backup-20261221T084034Z.tgz` (108 MB, 4914 members, 0600).

## 7. Upgrade procedure

1. Snapshot `~/.hermes` (§6).
2. **Upgrade Agent + WebUI together** (they share internals). Record the target
   versions in `~/hermes-ops/versions.lock`.
3. Restart the stack (let the supervisor recycle or use `ctl.sh restart`).
4. Verify: `/health` 200, login, one tool call, `ctl.sh status`.

---

## 8. MCP operator loop (verified 2026-12-21 — tools/list + tools/call fixed)

Wiring was proven end-to-end on `console.nvoos.cloud` with a throwaway read-only
operator (`op_bcb2fdlwcy`, allowlist `get_site_summary,get_recent_posts,
search_content`, `--mode=read`, 30d):

| Step | Result |
|---|---|
| `wp mcp-ai operator create` → token + Hermes fragment | created; allowlist recorded (3 tools, read) |
| Token appended to `~/.hermes/.env` (`NVOOS_HERMES_CLOUDWAYS_PROOF_TOKEN`) | ok |
| `mcp_servers.hermes-cloudways-proof` added to `config.yaml` | `hermes mcp list` → **enabled, 3 selected** |
| `hermes mcp test hermes-cloudways-proof` | **connected (3698 ms)** |
| Direct MCP `initialize` | 200, server `Agency Account Manager` 1.2.36 |
| **Audit attribution** | operator `last_used_at` updated 2026-12-21 08:43 ✅ |
| **`tools/list`** | **200 — exactly the 3 allowlisted tools** ✅ (fixed 2026-12-21) |
| **`tools/call` (allowlisted)** | **200** with result + operator audit entry ✅ |
| **`tools/call` (out of allowlist)** | 403-denied: *"Tool "create_post_validated" is outside this operator credential's allowlist."* ✅ |

**Root cause of the empty `tools/list` (fixed).** `mcp_tools_list` resolves an
assistant via `resolve_assistant_id(0)`, which falls back to the site's
`default_assistant` (9757, *Agency Account Manager*, 11 tools). The operator
filter then intersects the operator's 3-slug allowlist with that unrelated
assistant's 11 tools → `[]`. The operator allowlist is the scope, so it must
not be capped by the default assistant. Fix (base + addon, deployed surgically
to `console.nvoos.cloud`):

1. `includes/class-wp-mcp-ai-rest.php` — new
   `wp_mcp_ai_default_assistant_for_request` filter on the `default_assistant`
   fallback in `resolve_assistant_id()`.
2. `addons/fleet-operator/includes/class-wp-mcp-ai-operator-authenticator.php` —
   `skip_default_assistant()` returns `0` when an operator authenticated.
3. `includes/class-wp-mcp-ai-rest.php` `handle_tool_request()` — with no
   assistant (operator credential) and the caller opt-in
   `wp_mcp_ai_tool_call_full_registry_when_unscoped`, use the **full registry**
   as the candidate pool instead of erroring `wp_mcp_ai_missing_assistant`
   (mirrors `mcp_tools_list()` at `assistant_id = 0`). The addon opts in for
   operator requests; non-operator requests keep the existing error. The
   allowlist is enforced on `tools/call` by `wp_mcp_ai_pre_execute_tool`
   (defense in depth); the gate subscribers (cost tracker, read-only profile
   gate, capability boundary) guard `assistant_id <= 0`.

The repo carries the same fix (base + addon + a `skip_default_assistant` test).
Cleanup: debug operator revoked, temp probe files/token removed, backups kept
(`/home/master/class-wp-mcp-ai-rest.php.bak-20261221`,
`.bak2-20261221`).

> **Gotcha:** `yaml.safe_dump` on `config.yaml` is fine here (the file has no
> comments) — it added only the new block (verified by diff).
> `plink -m script` does **not** receive positional args — embed the value in
> the script, don't rely on `$1`.

---

## 9. Known issues / gotchas

- **Cron job `ops-dashboard-refresh`** (every 5m) was failing (`exit 127` — script
  pointed at the non-existent `/opt/hermes/hermes-venv/bin/python3.13`). Fixed
  2026-12-21 to `/opt/hermes/.venv/bin/python3`; next tick **`completed`**.
  Check with `sqlite3 ~/.hermes/cron/executions.db`. The cron ticker is alive
  (`~/.hermes/cron/ticker_heartbeat` fresh).
- **`~/.hermes/webui/env.snapshot.json`** has a stale `hermes-venv` python path
  (cosmetic; live WebUI/ctl.state use `/opt/hermes/.venv/bin/python3`).
- **`cloudways` MCP server 401** — `gateway.log` shows `Failed to connect to MCP
  server 'cloudways': Client error '401 Unauthorized' for url
  'https://mcp.cloudways.com/mcp/'`; it retries then parks and self-probes
  every 300 s. Refresh the Cloudways MCP credential (`config.yaml` → the
  `cloudways` `mcp_servers` entry / its header).
- **Gateway 0.0.0.0 exposure** — the gateway warns that `API_SERVER_HOST=0.0.0.0`
  + `terminal.backend: local` (unsandboxed) means dispatched agent work runs as
  the host user with full terminal/file access. Consider firewalling 10610 /
  the tailnet track (§2).
- **Stack recycle drops SSH ~10 s** — see §3.
- **`webui.log` growth** — health-probe noise; rotate on demand (§5).
- **`~/.hermes/bin` is root-owned** (empty) — the app user cannot write there;
  ops scripts live in the app-user-owned `~/hermes-ops/`.
- **Extension trust** — an extension runs with full WebUI session authority;
  only install code you trust as much as the WebUI source.

---

## 10. Verification checklist (Phases 1–3, run 2026-12-21)

| Check | Result |
|---|---|
| WebUI health `http://127.0.0.1:9610/health` | **200** ✅ |
| Gateway running (`hermes gateway status`) | running (PID 82) ✅ |
| External `https://…:9610/login` | **200** (no Access challenge — direct HTTPS gate) ✅ |
| WebUI kill → platform re-spawn (new PID, fresh SID, PPID 1) | ✅ (platform supervisor) |
| External `setsid` watchdog survives recycle | ❌ swept (documented — no daemon) |
| `webui.log` rotated (343 MB → ~2 MB tail) | ✅ |
| `versions.lock` pinned (Agent 0.19.0 + WebUI 0.52.106) | ✅ |
| `env.snapshot.json` perms 0664 → 0600 | ✅ |
| Extension gallery loads (4 extensions) | ✅ |
| **Cron**: `ops-dashboard-refresh` tick after fix | **completed** ✅ |
| **Secure cookie**: `HERMES_WEBUI_SECURE=1` + `_is_secure_context()` True | ✅ |
| **No Cloudflare Access** (direct HTTPS origin, password gate) | documented ✅ |
| **SSH key auth** (`plink -i` no password) | ✅ |
| **Backup + rollback** (snapshot → scratch restore → config.yaml parses) | ✅ |
| **MCP operator wiring** (token, connect, attribution) | ✅ (tools/list + tools/call ✅, out-of-allowlist denied) |
| **Scaffold** `nv-oos-hello` loads + `/api/extensions/status` 401 unauth | ✅ (runtime manifest includes it; asset 302 unauth) |
| External `https://…:9610/login` | **200** ✅ |
| Auth gate (unauth `/api/extensions/status`) | **401** ✅ |
| Ports 9610/10610/13989 listening | ✅ |
| Secrets grep in repo/skill/`hermes-ops` | none ✅ |

**Still open (Phases 2–3):** tailnet decision (owner `tailscale up` auth key). The `nv-oos-hello` scaffold lives in
`deploy/hermes/app-scaffold/webui-extension/` and is installed on the host
in `~/.hermes/webui/extensions/nv-oos-hello/` (registered in
`extension-install-manifest.json`).

> Note: `mcp-tool-inventory` is registered in `extension-install-manifest.json`
> but its extension directory does not exist (pre-existing leftover) — that is
> why it is absent from the runtime manifest. Not ours; clean it up later.

---

## 11. WebUI enhancement + NV oOS bundle (Proposal 219, 2026-12-21)

### 11.1 `nv-oos-webui-ops` (the NV oOS WebUI bundle)

Source: `extensions/nv-oos-webui-ops/` (repo). Installed at
`~/.hermes/webui/extensions/nv-oos-webui-ops/` and registered in
`extension-install-manifest.json` (backup: `.bak-20261221`).

- Rail button **NV oOS** → overlay with **Overview** (agent alive, MCP
  server/tool counts, active profile/model, CPU/memory), **Tools** (live MCP
  tool list, each row **Draft** inserts `Use the <name> tool …: ` into the
  composer — never executes), **Health** (read-only JSON snapshot).
- Registers the **NV oOS** skin (`window.registerHermesSkin`) → Settings → Appearance.
- `settings_schema`: `show_badge` (bool), `poll_seconds` (int), `default_tab` (enum).
- Read-only same-origin fetches only (`health/agent`, `system/health`,
  `mcp/tools`, `mcp/servers`, `profiles`, `profile/active`, `models`); no
  sidecar, no network_external, no filesystem.

Deploy (no WebUI restart needed for a manifest bundle — just reload):
```bash
tar czf /tmp/nv-oos-webui-ops.tgz -C extensions nv-oos-webui-ops
"$PLINK" -ssh -P <ssh-port> -batch -i "$KEY" "$HOST" \
  'tar xzf - -C ~/.hermes/webui/extensions' < /tmp/nv-oos-webui-ops.tgz
```

Verify (auth'd status API):
```bash
# → nv-oos-webui-ops: effective_enabled=true storage_owned=true schema=show_badge,poll_seconds,default_tab
```

**Gotcha:** the gallery-installed runtime manifest reads `permissions` and
`settings_schema` from the **manifest.json entry** (`extensions[0]`), not from
`extension.json`. `settings_schema` is only honored when the entry carries
`permissions.storage.owned: true` — otherwise `storage_owned=false` and the
schema is dropped.

### 11.2 Curated gallery install — ✅ done 2026-12-21

Installed **17 no-sidecar extensions** via `POST /api/extensions/install`
(server-side `sha256` verified; registry is `hermes-webui.github.io/hermes-webui-extensions`):
`message-pins`, `model-favorites`, `auto-list`, `session-export-pdf`,
`theme-toggle`, `skin-pack`, `e-ink-skin`, `flightdeck`, `sigakhwa-click`,
`mobile-haptics`, `mobile-conversations`, `user-avatar`, `custom-avatar`,
`assistant-avatar`, `selene`, `theme-creator`, `chat-tiling`.
Status: **26 enabled / 27 total** (1 disabled: pre-existing `backup-download`).

> **Installing from the shell** (no browser needed): the install endpoint is
> `POST /api/extensions/install {id, download_url, sha256}` and needs the
> session cookie + `X-Hermes-CSRF-Token` (read from the authenticated shell
> HTML's `csrfToken:"…"`). The cookie is `Secure` (`HERMES_WEBUI_SECURE=1`) so
> Python's `urllib` won't re-send it over `http://127.0.0.1` — attach the
> `Set-Cookie` pair as a manual `Cookie:` header. Script:
> `~/hermes-ops/install-extensions.py` (no-sidecar wave) and
> `~/hermes-ops/install-sidecars.py` (sidecar extensions, install only).

**Blocked on 0.52.106** (`min_webui_version`): `typography` (≥0.52.184),
`project-folders` (≥0.52.515) — upgrade WebUI first (§7). `min_webui_version` is
not enforced server-side, so do NOT force-install them.

### 11.3 Sidecars — installed, NOT consented (decision 2026-12-21)

The 4 `token-v1` sidecar extensions are installed (`profile-avatars` 17798,
`sysinfo` 17796, `btop` 17797, `rss-feeds` 17797) but **no consent granted and
no sidecar process running** — they show the "next step" card, inert.

Why: the loopback port is reachable by any local process and `token-v1` does not
defend against same-UID code; no systemd/cron so a sidecar won't auto-restart;
`btop`/`rss-feeds` both bind **17797** (pick one); no `docker`/`speedtest-cli`/
`OPENCODE_GO_API_KEY` so `sysinfo` Docker/speedtest and `opencode-go-usage` are
empty; `desktop-companion` is native. Marginal value over the client-side
avatar extensions already installed.

To enable **one** later: start its sidecar, then grant consent in Settings →
Extensions → Diagnostics → Loopback sidecars:

```bash
cd ~/.hermes/webui/extensions/profile-avatars/sidecar && \
  HERMES_WEBUI_STATE_DIR=$HOME/.hermes/webui \
  nohup /opt/hermes/.venv/bin/python3 -S -u sidecar.py \
  > ~/logs/profile-avatars-sidecar.log 2>&1 &
curl -sS http://127.0.0.1:17798/health   # expect {"ok": true, ...}
```

The token (`~/.hermes/webui/sidecar-auth/<id>.token`) is minted on consent.
It will NOT auto-restart after a host recycle.

**NV oOS Cognition** (`examples/nvoos-dictate`) is a local-first Windows Tauri
app using Tauri IPC — it has no HTTP loopback server and is **not** a sidecar
candidate. Use it as a desktop companion beside the WebUI (dictate into the
composer). A future Tauri loopback bridge would be its own proposal.

### 11.4 Tailnet state

The host's pre-staged userspace `tailscaled` was started 2026-12-21
(`--tun=userspace-networking --statedir=~/tailscale --socket=/run/tailscale/tailscaled.sock`,
log `~/logs/tailscaled.log`) and reports `Logged out.` — the actual join is the
owner's `tailscale up --auth-key=…` (no auth key in env). Local operator
Tailscale is also unauthenticated (`NoState`). Until then the access plane stays
HTTPS + WebUI password + Secure cookie (no Cloudflare Access).

## 12. MCP-first orchestration, skills & BMAD/MAD context (Proposal 222, 2026-12-22)

The host is now MCP-first and BMAD-context-aware.

### 12.1 Composio removed (host only)

- `composio:` block deleted from `~/.hermes/config.yaml` (backup `config.yaml.bak-222-*`).
- `~/.hermes/scripts/composio-bridge/` and `~/.hermes/skills/.archive/composio-cli/` deleted.
- `~/.hermes/skills/.usage.json` composio entries pruned (valid JSON).
- `hermes-server-diagnostics` skill's composio example rewritten to generic MCP wording.
- The repo's WordPress **Composio Connect addon** is untouched.
- Verify: `grep -rn -i composio ~/.hermes/config.yaml ~/.hermes/skills | grep -v .archive` → empty
  (the only remaining matches are the synced `.context/tool-registry.md`, which
  describes the WordPress Pro addon, not the MCP server).

### 12.2 New host skills

| Skill | What it does |
|---|---|
| `hermes-mcp-orchestration` | routing table (cloudways / nv-oos-* / wordpress-mcp), tools/list→tools/call, allowlist contract, read-first/confirm-before-write; `reference/servers.md` |
| `hermes-bmad-context` | run a BMAD role/phase (0–9) using `.bmad/agents/*.yaml` + `.context/*.md`; `reference/bmad-agents.md`, `reference/bmad-teams.md`, `reference/context/` |

Both authored in the repo `.agents/skills/` and synced flat to
`~/.hermes/skills/<name>/` via `bin/sync-skills-to-hermes.js`.
The `reference/` files cannot ride the WebUI save API (SKILL.md only) — they are
copied over SSH:
- `bin/hermes-222-sync-bmad-context.sh` → `.bmad/` + `.context/` into
  `~/.hermes/skills/hermes-bmad-context/reference/{bmad,context}/`.
- `hermes-mcp-orchestration/reference/servers.md` copied with `plink … 'cat > …'`.

### 12.3 MCP servers after

`cloudways` (enabled), `nv-oos-console-nixenv-agent` (enabled), plus three
`nv-oos-*-agent` (disabled); **composio gone**. See §8 for the operator loop.
