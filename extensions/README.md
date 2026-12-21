# Extensions — Hermes-side companions to NV oOS

One home for all Hermes-side extension code. **Nothing in this tree ships with
the WordPress plugin** — `extensions` is excluded from the wp.org build via
`.distignore`.

## Index

| Extension | Runtime target | What it does | Status |
|---|---|---|---|
| [`nv-oos-fleet/`](nv-oos-fleet/) | `hermes dashboard` plugin system (`~/.hermes/plugins/`) | Fleet console: register NV oOS WordPress sites, monitor (health, logs, jobs w/ live SSE, analytics, security), gated control actions, MCP config apply | complete; functional test suite |
| [`backup-download/`](backup-download/) | Hermes WebUI manifest-bundle (`HERMES_WEBUI_EXTENSION_DIR`) | Floating 💾 Backup button wrapping `hermes backup` via a loopback sidecar | complete |
| [`external-app-tab/`](external-app-tab/) | Hermes WebUI manifest-bundle | Pin a self-hosted web app (Grafana, Vaultwarden, …) as an iframe tab in the WebUI | complete |
| [`mcp-tool-shortcuts/`](mcp-tool-shortcuts/) | Hermes WebUI manifest-bundle | Pin MCP tools; one click drafts a review-before-send prompt into the composer | complete |
| [`nv-oos-webui-ops/`](nv-oos-webui-ops/) | Hermes WebUI manifest-bundle (`~/.hermes/webui/extensions/`) | NV oOS operator panel: live health/MCP/profile/model, draft-a-prompt, NV oOS skin | complete (Proposal 219) |

Two different extension systems live side by side:

- **`nv-oos-fleet`** targets the **Hermes web dashboard plugin system**
  (`~/.hermes/plugins/<name>/dashboard/manifest.json` + IIFE bundle +
  FastAPI `plugin_api.py`; see
  [Hermes docs](https://hermes-agent.nousresearch.com/docs/user-guide/features/extending-the-dashboard)).
- **`backup-download`, `external-app-tab`, `mcp-tool-shortcuts`, `nv-oos-webui-ops`**
  target the **Hermes WebUI extension system** (`extension.json` + `manifest.json`
  manifest-bundle format, installed via `HERMES_WEBUI_EXTENSION_DIR` /
  served under `/extensions/assets/`). See each folder's README for its
  install command, permissions model, and verification steps.

## Licensing

NV oOS is a **mixed-licence repository** (GPL-3.0-or-later base plugin, MIT
`lib/core`, proprietary Pro/Laravel/Canvas addons — see
`bin/check-license-boundary.sh`). **`extensions/` is a developer-facing companion
tree, excluded from the wp.org ZIP (`.distignore`), and is NOT one of the
enumerated product trees** in the boundary script.

- **Current default:** `extensions/**` is scoped **GPL-3.0-or-later**
  (`.github/docs-scopes.json` `ts:extensions` fallback). The `backup-download`,
  `external-app-tab` and `mcp-tool-shortcuts` bundles carry
  `// SPDX-License-Identifier: GPL-3.0-or-later` headers. **Exception:**
  `nv-oos-webui-ops/` is **proprietary** (`LicenseRef-Proprietary` — see its
  `LICENSE`, `package.json` `"license": "UNLICENSED"`, and the
  `product_licences` entry `extensions/nv-oos-webui-ops`).
- **Per-bundle relicensing is a deliberate change** if a bundle is later sold
  or separately licensed (e.g. the NV oOS WebUI bundle as a standalone
  Hermes-product):
  1. change that file's `SPDX-License-Identifier` header;
  2. add the per-path `product_licences` entry in `.github/docs-scopes.json`
     (a prefix map; overrides the `ts:extensions` fallback), and/or a
     bundle-local `package.json` with `"license": "UNLICENSED"`;
  3. update the `.github/docs-budget.json` `ts:extensions` entry if the counts
     change;
  4. for proprietary: keep it out of any GPL artefact (it already is —
     `extensions/` never ships in the plugin ZIP) and record the licence in
     the bundle's `LICENSE` + `README.md`.

**Rule of thumb:** a bundle that is distributed *with the GPL plugin* stays
GPL; a bundle that is *sold/licensed separately* gets its own licence + scope.
Do not relicense silently — the docs-contract gate (`ts:extensions`) treats a
licence mismatch as a violation, so the scope entry and the header must move
together.

## nv-oos-fleet — install

```bash
bash extensions/install.sh                  # copies plugin + theme into ~/.hermes
hermes dashboard restart                     # backend routes mount at startup

curl http://127.0.0.1:9119/api/dashboard/plugins
curl http://127.0.0.1:9119/api/plugins/nv-oos-fleet/meta
```

Then pick the **NV oOS** theme and add sites under the **NV oOS Fleet** tab.
Sites need an operator token issued on the WordPress side
(`Settings → External Operators`, or
`wp mcp-ai operator create --label "hermes-dashboard" --read-only`).

See [`nv-oos-fleet/` docs and plans](../docs/developer/integration/hermes-dashboard-extensions-plan.md)
for the full feature set and the load-offload rationale.

## Security (all extensions)

- `nv-oos-fleet` stores site credentials only in
  `~/.hermes/plugins/nv-oos-fleet/dashboard/sites.yaml` (0600); no endpoint
  ever returns tokens. Write paths require the site entry's `write: true`
  flag **and** the site-side operator allowlist.
- The WebUI extensions are trusted local code: each folder's README declares
  its permissions (storage keys, sidecar, iframe/CSP needs) and its own
  safety contract (e.g. mcp-tool-shortcuts never calls `/api/mcp/call`).
- Never expose the dashboard/WebUI with `--host 0.0.0.0` while extensions
  that hold credentials are installed.
- `mcp-config/apply` backs up `~/.hermes/config.yaml` before editing and
  writes `.env` entries with 0600.

## Permissions & trust (nv-oos-fleet)

The dashboard manifest format has no permissions field, so the trust contract
is declared here — mirroring the WebUI `extension.json` permissions model:

- **API**: reads/writes only its own routes under `/api/plugins/nv-oos-fleet/*`.
- **Network**: outbound HTTPS to registered sites only; `https://` enforced
  unless a site opts into `allow_insecure`; no arbitrary URLs.
- **Storage**: `sites.yaml` (0600) in its own directory; all other caches are
  in-memory only.
- **Filesystem**: `sites.yaml`, and — for the explicit apply action —
  `~/.hermes/config.yaml` (backed up first) + `~/.hermes/.env` (0600).
  Nothing else.
- **Sidecar/native host/iframes**: none.
- **DOM**: only its own tab and the declared slots (`header-right`,
  `chat:bottom`, `sessions:bottom`).
- **Write paths**: gated on the site entry's `write: true` flag **and** the
  site-side operator allowlist; the Tools view requires an explicit confirm
  before any `tools/call` (review-before-execute, never auto-runs).
- **Input validation**: every value interpolated into an upstream URL path
  (collection, record_id, tool name, job_id) is pattern-checked and rejected
  with 422; free-text fields are length-capped.

## Extension-change checklist (WebUI manifest-bundles)

Before adding or changing a WebUI extension bundle in this tree (Proposal 219):

1. **Permissions match the code.** `extension.json` `permissions` must list
   exactly the endpoints/keys/DOM the code touches. NV bundles keep
   `network_external: false`, `loopback_sidecar: false`,
   `filesystem.arbitrary: false`.
2. **Settings via `settings_schema`**, not ad-hoc localStorage — declare
   `permissions.storage.owned` (true or the key list) and a typed schema
   (boolean/string/number/integer/enum; defaults must match the type).
3. **Absolute same-origin fetches** — `fetch('/api/...', {credentials:'same-origin'})`;
   never route-relative (breaks on `/session/[id]`).
4. **Escape by construction** — `textContent` / `createElement`; no `innerHTML`
   with upstream data (a static trusted SVG is fine).
5. **Capability detection, not version checks** — `window.hermesExt.register()`
   returning `null` / missing `registerHermesSkin` must degrade cleanly.
6. **No sidecar without `token-v1`** — and only when WebUI password auth is on
   (`auth-off` fails closed with 403).
7. **Rollback documented** — disable via **Settings → Extensions**, uninstall
   the directory, or restore the pre-install `~/.hermes` snapshot.
8. **Record the bundle in this README index** (table row above).

## Development

Static checks:

```bash
python3 -m py_compile extensions/nv-oos-fleet/dashboard/plugin_api.py
node --check extensions/nv-oos-webui-ops/assets/nv-oos-webui-ops.js
node --check extensions/nv-oos-fleet/dashboard/dist/index.js
node --check extensions/external-app-tab/assets/external-app-tab.js
bash -n extensions/install.sh
python3 -m json.tool extensions/*/extension.json
python3 -m json.tool extensions/*/manifest.json
```

Rendering rule: all data in the fleet bundle is rendered through
`React.createElement` (text escaping by default). Never introduce
`dangerouslySetInnerHTML` / raw `innerHTML` into `dist/index.js` — upstream
values (site labels, log lines, tool descriptions) are untrusted.

Functional backend test (mocked upstream WP site; throwaway venv):

```bash
cd extensions
python3 -m venv .venv && .venv/bin/python -m pip install fastapi httpx pyyaml
.venv/bin/python tests/backend_smoke.py
```

UI changes are picked up by `curl …/api/dashboard/plugins/rescan`; backend
(`plugin_api.py`) changes require a dashboard restart.
