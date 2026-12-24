# Hermes WebUI Enhancement — Research Notes

**Date:** 2026-12-21
**Companion to:** [`219-hermes-webui-enhancement-proposal.md`](./219-hermes-webui-enhancement-proposal.md) · [`219-hermes-webui-enhancement-implementation-plan.md`](./219-hermes-webui-enhancement-implementation-plan.md)

> Narrow, targeted research (per operator instruction): upstream WebUI contract
> + vetted gallery + host facts. No broad scans.

---

## 1. Upstream facts (`nesquena/hermes-webui`)

| Topic | Finding | Source |
|---|---|---|
| Architecture | Stdlib Python HTTP server + vanilla JS; **no bunder/framework/build step**; `server.py`, `api/*.py`, `static/*.js` | `ARCHITECTURE.md`, repo tree |
| Version on host | **0.52.106** (pkg `1.0.0`) | Proposal 218 §1, host `versions.lock` |
| Extension contract | Manifest-bundle; CSS/JS injection; `settings_schema`; skins; TTS engines; message actions; turn events; loopback sidecar `token-v1` | `/opt/hermes-webui/docs/EXTENSIONS.md` |
| Extension trust | Runs with **full WebUI session authority** — only trusted code | `docs/EXTENSIONS.md` (top) |
| Installer | `POST /api/extensions/install` — requires `https://hermes-webui.github.io/...` download URL, verifies **sha256**, enforces zip-slip/size limits, records `extension-install-manifest.json` | `/opt/hermes-webui/api/extensions.py` (`install_extension`) |
| Registry | `https://hermes-webui.github.io/hermes-webui-extensions/registry.json` — 28 entries, generated 2026-11-23 | live fetch |
| `min_webui_version` | `typography` ≥ 0.52.184; `project-folders` ≥ 0.52.515 — **both blocked on 0.52.106** | registry |
| Auth/posture | Password auth on; cookie + CSRF (`X-Hermes-CSRF-Token`); `HERMES_WEBUI_SECURE=1` | host `.env`, `api/auth.py` |
| Remote access | SSH tunnel or Tailscale Serve preferred; `0.0.0.0`+password fallback | `docs/remote-access.md` |

## 2. Extension API surface actually present on the host

Confirmed by grepping `/opt/hermes-webui/static/extension_settings.js`,
`boot.js`, and `/opt/hermes-webui/api/extensions.py`:

- `window.hermesExt.register(id)` → `{id, settings, storage, events, messages}`
  or `null` (untrusted/disabled/unknown).
- `window.hermesExt.settings.forExtension(id).get/set/.supported`,
  `window.hermesExt.storage.forExtension(id)`.
- `window.registerHermesSkin({name, value?, label?, scheme:'light'|'dark',
  colors:[≤3], tokens:{allowlist}})` → `true|false`; tokens restricted to an
  allowlist (`--bg`, `--surface`, `--text`, `--accent`, `--accent-rgb`,
  `--border`, `--sidebar`, …); no `--font-*` tokens.
- Message actions: `ext.messages.registerAction({id,label,icon,roles,
  getPressed,onInvoke})`; page-wide limit 2.
- Turn events: `ext.events.on('turn:start'|'turn:complete'|'turn:error'|'turn:cancel', cb)`.
- Status API: `GET /api/extensions/status` (auth) returns `extensions[]` with
  `effective_enabled`, `storage_owned`, `settings_schema`, plus
  `gallery_installed`.

## 3. Gallery inventory (registry, 28 entries)

| id | version | sidecar | min_webui | notes |
|---|---|---|---|---|
| assistant-avatar | 0.4.0 | – | – | Canvas 2D companion |
| auto-list | 0.1.0 | – | – | list continuation |
| btop | 0.2.1 | ✔ (17797) | – | system monitor page |
| chat-tiling | 1.0.0 | – | – | compare conversations |
| custom-avatar | 0.1.0 | – | – | local avatar |
| custom-branding | 0.1.0 | – | – | installed already |
| desktop-companion | 0.1.0 | ✔ native (17787) | – | external runtime |
| e-ink-skin | 0.1.0 | – | – | light skin |
| external-app-tab | 0.1.0 | – | – | installed already |
| flightdeck | 0.2.0 | – | – | live agent instruments |
| mcp-tool-shortcuts | 0.1.0 | – | – | installed already |
| message-pins | 0.1.0 | – | – | pin messages |
| mobile-conversations | 0.1.1 | – | – | phone conversations button |
| mobile-haptics | 0.1.0 | – | – | vibrate on turn finish |
| model-favorites | 0.1.0 | – | – | star models |
| opencode-go-usage | 0.1.0 | ✔ (17799) | – | external usage |
| profile-avatars | 0.1.1 | ✔ (17798) | – | per-profile avatars |
| project-folders | 2.0.0 | – | **0.52.515** | blocked on host |
| rss-feeds | 0.1.0 | ✔ (17797) | – | RSS/Atom reader |
| selene | 1.1.5 | – | – | theme + layout |
| session-export-pdf | 0.1.0 | – | – | PDF via print |
| sigakhwa-click | 0.1.0 | – | – | click-to-ask |
| skin-pack | 0.1.0 | – | – | 6 skin families |
| sysinfo | 0.2.0 | ✔ (17796) | – | speed test + Docker card |
| theme-creator | 0.3.6 | – | – | live color editor |
| theme-toggle | 2.3.1 | – | – | sun/moon, writes `/api/settings` |
| typography | 0.1.0 | – | **0.52.184** | blocked on host |
| user-avatar | 0.2.0 | – | – | user avatar |

## 4. Industry standards applied

| Standard | Practical rule here |
|---|---|
| Supply-chain integrity | Install via WebUI installer only (sha256 + size verify); never hand-fetch a registry zip |
| Least privilege | `extension.json` permissions must match the code; `network_external:false` for NV bundles |
| Capability-based feature detection | `hermesExt.register()` returning `null` is the version check |
| Fail-closed auth | `token-v1` sidecars only with WebUI password on; otherwise skip |
| Upgrade-together pinning | Agent + WebUI share internals — upgrade together, record in `versions.lock` (218 §7) |
| Defense in depth | Same-origin absolute fetches; escape upstream values; scope observers |
| Reversibility | Snapshot `~/.hermes` before installs; uninstall from the same panel |

## 5. Open questions (for the operator)

1. Do you want the sidecar wave now, or keep it to no-sidecar entries?
2. Should the NV oOS bundle be `nv-oos-webui-ops` (status panel + skin), or a
   smaller single-purpose extension first?
3. Is a WebUI upgrade acceptable to unlock `typography` / `project-folders`?
