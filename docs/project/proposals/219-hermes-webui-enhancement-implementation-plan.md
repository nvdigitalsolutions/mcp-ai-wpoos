# Hermes WebUI Enhancement — Implementation Plan

**Date:** 2026-12-21
**Status:** ✅ Phases 0–2 executed (2026-12-21) — bundle built + deployed + verified on host; Phases 3–5 are operator actions (gallery one-click, optional sidecar wave, optional WebUI upgrade).
**Companion:** [`219-hermes-webui-enhancement-proposal.md`](./219-hermes-webui-enhancement-proposal.md) · [`219-hermes-webui-enhancement-research.md`](./219-hermes-webui-enhancement-research.md)
**Runbook:** [`docs/operations/fleet/hermes-cloudways-deployment.md`](../../operations/fleet/hermes-cloudways-deployment.md)

---

## Status (2026-12-21)

| Phase | State | Evidence |
|---|---|---|
| 0 — snapshot + versions | ✅ | `~/hermes-backup-20261221-112553.tar.gz` (104 MB); health 200; `HERMES_WEBUI_PASSWORD` present |
| 1 — build `nv-oos-webui-ops` | ✅ | `extensions/nv-oos-webui-ops/` — `node --check` / `json.tool` clean; only `innerHTML` is the static rail SVG; **licence `LicenseRef-Proprietary`** (see §11.4) |
| 2 — deploy + verify | ✅ | bundle in `~/.hermes/webui/extensions/nv-oos-webui-ops/`; install-manifest registered (`.bak-20261221` kept); `GET /api/extensions/status` → `effective_enabled: true`, `storage_owned: true`, schema `show_badge/poll_seconds/default_tab`; JS/CSS serve 200 |
| 3 — gallery no-sidecar wave | ✅ done (2026-12-21) | 17 extensions installed via `POST /api/extensions/install` (sha256-verified): `message-pins`, `model-favorites`, `auto-list`, `session-export-pdf`, `theme-toggle`, `skin-pack`, `e-ink-skin`, `flightdeck`, `sigakhwa-click`, `mobile-haptics`, `mobile-conversations`, `user-avatar`, `custom-avatar`, `assistant-avatar`, `selene`, `theme-creator`, `chat-tiling`. Status → 22 enabled |
| 4 — sidecar wave | ⏸ installed, **not consented** (recommended) | 4 sidecar extensions installed (`profile-avatars`, `sysinfo`, `btop`, `rss-feeds`); **no** `sidecar-proxy-consent` granted, **no** sidecar process running — see §Phase 4 decision |
| 5 — WebUI upgrade to unlock `typography`/`project-folders` | ⏸ deferred | needs version pin + Agent+WebUI together upgrade (218 §7) — see §Phase 5 decision |

**Tailnet note:** the host's pre-staged userspace `tailscaled` was started
(`--tun=userspace-networking --statedir=~/tailscale --socket=/run/tailscale/tailscaled.sock`,
log `~/logs/tailscaled.log`) and reports `Logged out.` — joining the tailnet is
an owner action (`tailscale up --auth-key=…`); no auth key is in the env. Local
Tailscale on the operator machine is likewise unauthenticated (`NoState`).

**Docs-contract fix:** `deploy/hermes/app-scaffold/webui-extension/assets/panel.js`
was unscoped → added a `ts:deploy` scope to `.github/docs-scopes.json`, a
GPL-3.0-or-later SPDX header to that file, and a `ts:deploy` budget entry to
`.github/docs-budget.json` (1 file / 0 spdx / 1 overview).

---

## 0. Gate — pre-flight (do this first)

```bash
PLINK="/c/Program Files/PuTTY/plink.exe"
KEY="/c/Users/rasta/Documents/ssh keys/hermes_private_key.ppk"
HOST="ppuhgmkjff@143.198.220.232"

# 0.a Snapshot state (rollback point) — proposal 218 §6 procedure
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" \
  'cd ~ && tar czf ~/hermes-backup-$(date +%Y%m%d-%H%M%S).tar.gz .hermes && ls -lh ~/hermes-backup-*.tar.gz | tail -1'

# 0.b Record versions
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" 'cat ~/hermes-ops/versions.lock'

# 0.c Confirm WebUI auth is ON (sidecar token-v1 requires it)
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" \
  'grep -c "^HERMES_WEBUI_PASSWORD=" ~/.hermes/.env'

# 0.d Health
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" 'curl -sS http://127.0.0.1:9610/health | head -c 200'
```

**Exit gate:** snapshot exists, health 200, `HERMES_WEBUI_PASSWORD` present.

---

## Phase 1 — Build `extensions/nv-oos-webui-ops/` (the NV oOS bundle)

### Files

```
extensions/nv-oos-webui-ops/
├── extension.json        # author metadata + permissions + settings_schema
├── manifest.json         # runtime loader {extensions:[{id,scripts,stylesheets,name}]}
├── README.md             # what/who/install/disable/uninstall/APIs/trust/perms/limits
└── assets/
    ├── nv-oos-webui-ops.js
    └── nv-oos-webui-ops.css
```

### Contract (must match `docs/EXTENSIONS.md`)

| Requirement | Value for this bundle |
|---|---|
| `id` | `nv-oos-webui-ops` (slug `[a-z0-9-]`) |
| `capabilities` | `["manifest-bundle"]` |
| `permissions.storage.owned` | `true` (required for `settings_schema`) |
| `permissions.network_external` | `false` |
| `permissions.loopback_sidecar` | `false` |
| `permissions.dom.owned` | `true`; `mutates_core_views` `false` |
| `settings_schema` | `show_badge` (boolean, true), `poll_seconds` (integer, 30), `default_tab` (enum `overview`/`tools`/`health`, `overview`) |
| `manifest.json` | `{extensions:[{id,name,scripts:["assets/nv-oos-webui-ops.js"],stylesheets:["assets/nv-oos-webui-ops.css"]}]}` |

### Behavior

1. `const ext = window.hermesExt.register('nv-oos-webui-ops')` — returns `null`
   on older/non-enabled core → bail out cleanly (no throw).
2. Read settings via `ext.settings.get('show_badge' | 'poll_seconds' | 'default_tab')`.
3. **Fetch (absolute same-origin only):**
   - `GET /api/health/agent` → gateway/model health
   - `GET /api/mcp/tools` → `{tools:[{server,name,...}]}` count
   - `GET /api/profiles` + `GET /api/profile/active` → active profile
   - `GET /api/models` → active model label (best-effort)
4. Poll on an interval (`poll_seconds`), paused when `document.hidden`.
5. Render into an **extension-owned** rail button + overlay panel
   (`id="nv-oos-ops-overlay"`, class prefix `nv-oos-`). All values rendered via
   `textContent` / `createElement`. No `innerHTML` with upstream data.
6. Register the **skin** once: `window.registerHermesSkin({name:'NV oOS', value:'nv-oos', scheme:'dark', tokens:{...allowlisted...}})`.
   Tokens only from the allowlist (`--bg`, `--surface`, `--text`, `--accent`,
   `--accent2`, `--accent-rgb`, `--border`, `--sidebar`, …).
7. Never auto-execute a tool: the Tools tab **drafts** `Use the <name> tool …: `
   into `#msg` and focuses it (same draft-not-execute model as
   `mcp-tool-shortcuts`).

### Commands

```bash
# static checks
node --check extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js
python3 -m json.tool extensions/nv-oos-webui-ops/extension.json >/dev/null
python3 -m json.tool extensions/nv-oos-webui-ops/manifest.json >/dev/null
grep -n "innerHTML" extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js   # expect: none (or only static shell)
```

**Exit gate:** checks pass; no `innerHTML` with upstream values.

---

## Phase 2 — Deploy the bundle to the host

The managed extension dir is `~/.hermes/webui/extensions/`; the WebUI reads it
on every app-shell render, so **no restart** is needed for a manifest-bundle
edit (only a page reload). Deploy with a tarball over the SSH pipe (no `scp`):

```bash
# local: tar the bundle (from repo root)
tar czf /tmp/nv-oos-webui-ops.tgz extensions/nv-oos-webui-ops

# host: extract into the managed extension dir
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" \
  'mkdir -p ~/.hermes/webui/extensions && tar xzf - -C ~/.hermes/webui/extensions --strip-components=1' \
  < /tmp/nv-oos-webui-ops.tgz
```

> Note: `--strip-components=1` strips `extensions/`, yielding
> `~/.hermes/webui/extensions/nv-oos-webui-ops/`. Adjust if the tar layout
> differs.

Verify from the host (loopback, but `/api/extensions/status` is auth-gated —
use the cookie the operator already has, or check the filesystem + the
app-shell injection):

```bash
"$PLINK" -ssh -P 22556 -batch -i "$KEY" "$HOST" \
  'ls -la ~/.hermes/webui/extensions/nv-oos-webui-ops && cat ~/.hermes/webui/extensions/nv-oos-webui-ops/manifest.json'
```

**Exit gate:** bundle directory present with `extension.json`, `manifest.json`,
`assets/*`; after a browser reload the WebUI loads the script (no console
errors) and the NV oOS rail button appears.

### 2.1 Register in the install manifest (so the Installed list shows it)

Gallery installs write `extension-install-manifest.json`. A hand-deployed
bundle is still loaded from its `manifest.json`, but to make it appear with
version/file metadata in **Settings → Extensions → Installed**, merge an entry:

```json
{
  "version": "1",
  "installed": {
    "nv-oos-webui-ops": {
      "version": "0.1.0",
      "files": ["README.md", "assets/nv-oos-webui-ops.css", "assets/nv-oos-webui-ops.js", "extension.json", "manifest.json"],
      "installed_at": "2026-12-21T00:00:00+00:00"
    }
  }
}
```

Back up the file first (`cp extension-install-manifest.json{,.bak}`), then
write it atomically.

---

## Phase 3 — Curated gallery install (no-sidecar wave)

Operator action in **Settings → Extensions → gallery → Install** (hash-verified
by the WebUI installer). Install, in order of value:

| Order | Entry | Why |
|---|---|---|
| 1 | `message-pins` | Pin messages; jump-to in long sessions |
| 2 | `model-favorites` | Star models → Favorites group in the picker |
| 3 | `auto-list` | Markdown list continuation in composer |
| 4 | `session-export-pdf` | PDF export / copy Markdown from the titlebar |
| 5 | `theme-toggle` | Sun/moon quick toggle (writes `/api/settings`) |
| 6 | `skin-pack` | Dracula/Gruvbox/One Dark/Tokyo Night/Rosé Pine/Solarized |
| 7 | `e-ink-skin` | Light e-ink scheme |
| 8 | `flightdeck` | Live agent instruments beside chat (read-only) |
| 9 | `sigakhwa-click` | Click-to-ask in Mermaid + text-selection asks |
| 10 | `mobile-haptics`, `mobile-conversations` | Phone ergonomics |
| 11 | `user-avatar`, `custom-avatar`, `assistant-avatar` | Avatars (local) |
| 12 | `selene`, `theme-creator` | Extra skins / live theme editor |
| 13 (optional) | `chat-tiling` | Compare saved conversations |

**Do NOT install yet:** `typography` (needs 0.52.184), `project-folders`
(needs 0.52.515), and any `sidecar: true` entry (Phase 4).

**Exit gate:** each shows under **Installed**; reload shows the feature; no
console errors.

---

## Phase 4 — Sidecar wave — decision: installed, NOT consented (2026-12-21)

**Outcome:** the 4 `token-v1` sidecar extensions are installed (`profile-avatars`
17798, `sysinfo` 17796, `btop` 17797, `rss-feeds` 17797) but **no
`sidecar-proxy-consent` was granted and no sidecar process is running.** They
appear in Settings → Extensions with the "next step" card, inert.

**Why (research-backed):**

- Upstream `docs/EXTENSIONS.md`: *"the loopback port a sidecar binds is
  reachable by any local process"* and `token-v1` *"does not defend against
  arbitrary same-UID code"*. Security delta on a single-user host is neutral.
- **Operational cost on this host is real:** no systemd/cron → sidecars are
  `nohup` processes that die on recycle; `btop` and `rss-feeds` both bind
  **17797** (cannot coexist); no `docker` CLI, no `speedtest-cli`, no
  `OPENCODE_GO_API_KEY` → `sysinfo` Docker/speedtest cards and
  `opencode-go-usage` are empty here; `desktop-companion` is native.
- **Benefit is marginal:** `profile-avatars` overlaps the already-installed
  client-side avatar extensions (`user-avatar`, `custom-avatar`,
  `assistant-avatar`); `btop`/`sysinfo` are read-only monitors.
- Industry/upstream guidance: prefer a static extension; add a loopback sidecar
  only for something you cannot otherwise do.

**If you later want one:** start its sidecar as the WebUI user, then grant
consent from Settings → Extensions, e.g.:

```bash
cd ~/.hermes/webui/extensions/profile-avatars/sidecar && \
  HERMES_WEBUI_STATE_DIR=$HOME/.hermes/webui \
  nohup /opt/hermes/.venv/bin/python3 -S -u sidecar.py \
  > ~/logs/profile-avatars-sidecar.log 2>&1 &
curl -sS http://127.0.0.1:17798/health
```

Then approve the sidecar proxy in **Settings → Extensions → Diagnostics →
Loopback sidecars** (`POST /api/extensions/sidecar-proxy-consent`). Note: it
will not auto-restart after a host recycle (no systemd). Pick **one** of
`btop` / `rss-feeds` for 17797.

**Exit gate (if ever consented):** sidecar card shows healthy; proxy calls
succeed; 401 when token missing.

---

## Phase 5 — Upgrade WebUI — decision: deferred (2026-12-21)

`typography` (≥0.52.184) and `project-folders` (≥0.52.515) are blocked on this
build. `min_webui_version` is **not enforced server-side** (0.52.106), so
force-installing them would appear to work then fail at runtime on newer core
APIs. The running version string reports `unknown` (`WEBUI_VERSION='unknown'`),
so a safe upgrade needs the version pin resolved first. Upgrading means
**Agent + WebUI together** (shared internals) per 218 §7.

**Recommended path when taken:** backup → resolve/pin the target version →
upgrade both → re-verify health, extensions status, operator loop → then
install `typography` + `project-folders`. Not worth an unplanned upgrade while
the box is healthy.

**Exit gate:** `versions.lock` updated; health 200; `project-folders` installs.

---

## Native app note — NV oOS Cognition (`examples/nvoos-dictate`)

Cognition is a **local-first Windows Tauri desktop app**; its UI↔backend channel
is **Tauri IPC**, not an HTTP loopback server (`tauri.conf.json` CSP allows only
`ipc:`/`http://ipc.localhost`; no `TcpListener`). It therefore **cannot be a
Hermes WebUI sidecar** (a sidecar must speak HTTP on `127.0.0.1` with `/health`
+ the `token-v1` header), and shouldn't be contorted into one — a dictation app's
value is local/private audio→transcript, and wrapping it in a WebUI extension
(full session authority) would *increase* trust surface for no benefit.

**Correct relationship:** keep Cognition as a **desktop companion** used
alongside the WebUI (dictate into the WebUI composer with Cognition in focus).
If a real cross-tool feature ever needs it, add a small loopback HTTP bridge
in Tauri (e.g. 127.0.0.1:17780 + `/health`) — then it is a legitimate
`token-v1` sidecar — but only when a concrete feature needs it (track as its own
proposal, not a toggle).

---

## Verification matrix

| Check | Command / place | Expected |
|---|---|---|
| Bundle JSON valid | `python3 -m json.tool` | parses |
| JS syntax | `node --check` | exit 0 |
| No unsafe render | `grep innerHTML` (review) | none on upstream data |
| Extension loaded | WebUI console (browser) | no errors; rail button present |
| Status entry | `GET /api/extensions/status` | `nv-oos-webui-ops`, `effective_enabled:true`, `settings_schema` non-empty |
| Skin present | **Settings → Appearance** | `NV oOS` skin selectable |
| Gallery installs | **Settings → Extensions → Installed** | entries listed; `typography`/`project-folders` gated |
| Rollback | untar `~/hermes-backup-*.tar.gz` | restores pre-install state |
| Health | `curl 127.0.0.1:9610/health` | 200 |

---

## Rollback

- **Bundle:** delete `~/.hermes/webui/extensions/nv-oos-webui-ops/` and remove
  its entry from `extension-install-manifest.json`, or uninstall from
  **Settings → Extensions**.
- **Gallery wave:** uninstall each card, or restore the Phase 0 snapshot
  (restores `extension-install-manifest.json`,
  `extension-overrides.json`, and `extensions/`).
- **Never** `kill -9` the WebUI from SSH (drops the tunnel; 218 §3).

---

## Task checklist

- [x] T0-01 snapshot `~/.hermes` + record versions + confirm auth on
- [x] T1-01 scaffold `extensions/nv-oos-webui-ops/{extension.json,manifest.json,README.md,assets/*}`
- [x] T1-02 implement rail button + overlay + settings + skin
- [x] T1-03 static checks (`node --check`, `json.tool`, `innerHTML` review)
- [x] T2-01 deploy bundle to host extension dir
- [x] T2-02 merge install-manifest entry (backup first)
- [x] T2-03 browser reload + console clean + status entry
- [x] T3-01 install no-sidecar gallery wave (17 installed, 26 enabled)
- [ ] T4-01 (optional) sidecar wave behind `token-v1` consent — **deferred, not consented**
- [ ] T5-01 (optional) upgrade WebUI → unlock version-gated entries — **deferred**
- [x] T6-01 record results here + in the runbook + host skill reference

---

## Licensing (mixed-licence repo decision, 2026-12-21)

`nv-oos-webui-ops` is **proprietary** (`LicenseRef-Proprietary`), per the
operator's intent to sell it later. The other `extensions/*` bundles and the
base plugin stay GPL-3.0-or-later.

| Piece | Value |
|---|---|
| `extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js` | `SPDX-License-Identifier: LicenseRef-Proprietary` |
| `extensions/nv-oos-webui-ops/package.json` | `"license": "UNLICENSED"` (normalises to `LicenseRef-Proprietary`) |
| `extensions/nv-oos-webui-ops/LICENSE` | points at `LICENSES/LicenseRef-Proprietary.txt` |
| `.github/docs-scopes.json` → `product_licences` | `"extensions/nv-oos-webui-ops": "LicenseRef-Proprietary"` |

**Mechanics:** `resolve_licence()` prefers a nearest `package.json` licence,
then `product_licences` (longest prefix), then the `ts:extensions` GPL fallback.
So the bundle-local `package.json` is the authoritative switch.
`extensions/` is excluded from the wp.org ZIP (`.distignore`) and is not a
boundary-script product tree, so the proprietary bundle never leaks into a GPL
artefact. Because a proprietary file must carry its own SPDX tag, the
docs-contract gate enforces the match (`ts:extensions`, 4 files / 3 overview
budget).
