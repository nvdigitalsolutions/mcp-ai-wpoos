# NV oOS WebUI Ops

**Licence:** proprietary (`LicenseRef-Proprietary`) — see [`LICENSE`](LICENSE) and
`LICENSES/LicenseRef-Proprietary.txt` at the repo root. This bundle is
source-available; the other `extensions/*` bundles and the base plugin are
GPL-3.0-or-later.

A trusted local **Hermes WebUI manifest-bundle extension** that gives the NV oOS
operator a first-party panel in the WebUI rail: live agent/WebUI health, MCP
server and tool counts, active profile and model, a **draft-a-tool-prompt**
sheet (never auto-runs), and the **NV oOS** skin.

## What It Does

- Adds an **NV oOS** button to the WebUI rail (hidden via `show_badge: false`).
- Opens a full overlay with three tabs:
  - **Overview** — Agent alive/offline, MCP tool count, MCP server count,
    active profile, active model, CPU/memory from `/api/system/health`.
  - **Tools** — the live MCP tool list; each row has a **Draft** button that
    inserts `Use the <name> tool (on the <server> server) to: ` into the
    composer and switches to chat.
  - **Health** — a read-only JSON snapshot of `/api/health/agent` and
    `/api/system/health`.
- Registers the **NV oOS** skin (`window.registerHermesSkin`, `scheme: 'dark'`)
  so it appears in **Settings → Appearance**.

## APIs Used (read-only)

Absolute same-origin `fetch('/api/...', { credentials: 'same-origin' })`:

- `GET /api/health/agent`
- `GET /api/system/health`
- `GET /api/mcp/tools`
- `GET /api/mcp/servers`
- `GET /api/profiles`
- `GET /api/profile/active`
- `GET /api/models`

No write endpoints. It **never calls `/api/mcp/call`** and never executes a tool.

## Settings (`settings_schema`)

| Key | Type | Default | Meaning |
|---|---|---|---|
| `show_badge` | boolean | `true` | Show the NV oOS rail button |
| `poll_seconds` | integer | `30` | Refresh interval (paused while the tab is hidden) |
| `default_tab` | enum (`overview`/`tools`/`health`) | `overview` | Tab the panel opens on |

Persisted via `HermesExtensionSettings.settingsForExtension('nv-oos-webui-ops')`
(fallback to `localStorage` key `hermes-ext-nv-oos-webui-ops` on older cores).

## Trust And Permissions

This is trusted local code: extensions run with the WebUI session's authority.
Declared in `extension.json`:

- `webui_api.read` — the seven read endpoints above; `write: []`.
- `webui_navigation: true` — `switchPanel('chat')` to show the drafted prompt.
- `dom.owned: true`, `mutates_core_views: false` — only its own overlay/rail.
- `storage.owned: ["hermes-ext-nv-oos-webui-ops"]` — the legacy fallback key.
- `loopback_sidecar: false`, `network_external: false`,
  `filesystem.arbitrary: false` — no sidecar, no external network, no files.
- `registers_skin: true` — `window.registerHermesSkin` (allowlisted tokens).
- `drafts_composer_prompt: true`, `never_executes_tools: true`.

Rendering note: all upstream values are rendered with `textContent` /
`createElement`. The only `innerHTML` is a **static, trusted SVG** for the rail
button.

## Install

**Managed default:** copy `nv-oos-webui-ops/` into
`~/.hermes/webui/extensions/nv-oos-webui-ops/` (the WebUI reads it on the next
app-shell render — reload the page).

**Manual (env dir):**

```bash
HERMES_WEBUI_EXTENSION_DIR=/path/to/extensions/nv-oos-webui-ops \
HERMES_WEBUI_EXTENSION_MANIFEST=manifest.json ./start.sh
```

## Disable And Uninstall

- Disable: **Settings → Extensions → Installed → nv-oos-webui-ops → toggle**, or
  remove it from `extension-overrides.json`'s `disabled_extensions`.
- Uninstall: remove the directory and its entry in
  `extension-install-manifest.json`, or use the Installed panel.
- Skin: stays registered for the page session; the skin picker falls back to a
  core skin when the extension is disabled.

## Compatibility

- WebUI manifest-bundle contract (`docs/EXTENSIONS.md`) with
  `settings_schema` + `registerHermesSkin`.
- Capability-based: `window.hermesExt.register()` returning `null`, or a
  missing `registerHermesSkin`, degrades cleanly (settings fall back, skin
  skipped).
- Endpoint paths are absolute same-origin; a core rename of any of the seven
  read endpoints would need an update.

## Verification

```bash
node --check extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js
python3 -m json.tool extensions/nv-oos-webui-ops/extension.json
python3 -m json.tool extensions/nv-oos-webui-ops/manifest.json
grep -n "innerHTML" extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js   # only the static SVG
```

Manual: reload the WebUI → the **NV oOS** rail button appears → click it →
Overview shows Agent/MCP/profile/model cards → Tools tab Draft inserts a prompt
into the composer → **Settings → Appearance** lists the **NV oOS** skin.

## Known Limitations

- The panel is read-only; no config write from the UI beyond the extension
  settings.
- `activeModel()` is best-effort across WebUI versions (reads
  `active`/`default`/`current`).
- No sidecar: health relies on the WebUI's own authenticated endpoints.
