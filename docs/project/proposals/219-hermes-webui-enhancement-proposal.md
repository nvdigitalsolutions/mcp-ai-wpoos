# Hermes WebUI Enhancement — Extension Bundle & Well-Maintained Bells-and-Whistles Proposal

**Date:** 2026-12-21
**Status:** 🚧 Phase 1 started (2026-12-21; PR open) — `extensions/nv-oos-webui-ops/` built + deployed + verified on host; gallery waves are operator actions. See [`219-…-implementation-plan.md`](./219-hermes-webui-enhancement-implementation-plan.md) for the executed status.
**Phase:** 1 — Proposal / Research
**Author:** Agent (nv-oos-analyst)
**Related:** [218 Hermes on Cloudways — Deployment & App-Platform](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) · [024 Hermes Agent Fleet Operator](./024-hermes-agent-fleet-operator-implementation-plan.md) · [206 MCP Gateway × Tailscale/Aperture](./206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [207 Tailscale Remote Agent Access](./207-tailscale-remote-agent-access-proposal.md)

**Companion docs:**
- Implementation plan — [`219-hermes-webui-enhancement-implementation-plan.md`](./219-hermes-webui-enhancement-implementation-plan.md)
- Research notes — [`219-hermes-webui-enhancement-research.md`](./219-hermes-webui-enhancement-research.md)
- Deployment runbook — [`docs/operations/fleet/hermes-cloudways-deployment.md`](../../operations/fleet/hermes-cloudways-deployment.md)

---

## Executive Summary

Proposal 218 stood up the hosting side of the Hermes integration on Cloudways
(the dedicated Cloudways server/app, WebUI **0.52.106**, Agent **0.19.0**) and left a
documented gap: the WebUI already exposes a rich **extension contract**
(`docs/EXTENSIONS.md`) and points at a **vetted one-click gallery**
(`hermes-webui/hermes-webui-extensions`), but the host carries only the four
ad-hoc extensions from the 218 scaffold (`backup-download`, `custom-branding`,
`external-app-tab`, `mcp-tool-shortcuts`) plus the `nv-oos-hello` scaffold.

This proposal defines the **next step**: turn the now-wired surfaces into a
real, maintainable extension set and a first **NV oOS-specific WebUI bundle**
(a status/operator panel + an NV oOS skin), while adopting the **industry
supply-chain standards** the upstream project already encodes — hash-pinned
installs (`sha256` + `artifact_size`), least-privilege permission
declarations, capability-based feature detection, auth-gated sidecar proxy
(`token-v1`), and "upgrade Agent + WebUI together" pinning.

**Scope of this proposal**

1. **Inventory & gap analysis** — what the upstream WebUI already has (no
   extension needed) vs. what the vetted gallery adds vs. what the host can
   install today given `min_webui_version` constraints (`typography` needs
   `0.52.184`, `project-folders` needs `0.52.515` — the host is **0.52.106**).
2. **Well-maintained bell-and-whistle install set** — a curated, no-sidecar
   first wave (`message-pins`, `model-favorites`, `auto-list`,
   `session-export-pdf`, `theme-toggle`, `skin-pack`, `e-ink-skin`,
   `sigakhwa-click`, `flightdeck`, `mobile-haptics`, `mobile-conversations`,
   `user-avatar`, `custom-avatar`, `assistant-avatar`, `selene`,
   `theme-creator`) installed through WebUI's own hash-verifying installer;
   sidecar entries (`btop`, `sysinfo`, `profile-avatars`, `rss-feeds`,
   `opencode-go-usage`) deferred behind a `token-v1` consent pass.
3. **NV oOS WebUI bundle** — a real manifest-bundle extension in `extensions/`
   (`nv-oos-webui-ops`), beyond the hello scaffold: an **NV oOS** rail panel
   that renders live WebUI health + MCP server/tool inventory + active
   profile/model, using only same-origin `fetch('/api/...')` (absolute URLs,
   per the extension-entry rule), a `settings_schema` for the handful of
   knobs, and an `nv-oos` **skin** registered via `window.registerHermesSkin`.
4. **Standards adoption** — an extension-change checklist so every future NV
   bundle ships with: `extension.json` permissions that match the code,
   no `innerHTML` on untrusted data, `settings_schema` instead of ad-hoc
   localStorage, and a documented rollback (snapshot `~/.hermes` before any
   gallery install).

**Estimated effort:** 2–4 dev-days for the bundle + plan docs; the gallery
install wave is a ~1-hour operator pass (one-click per card). Zero
WordPress-core changes.

---

## 1. Problem Statement

### What exists today (verified on host, 2026-12-21)

| Surface | State |
|---|---|
| Host WebUI | `/opt/hermes-webui`, **0.52.106** (stdlib Python HTTP server + vanilla JS, no bundler) |
| Extension contract | `docs/EXTENSIONS.md` on host: manifest-bundle, `settings_schema`, `registerHermesSkin`, `registerHermesTtsEngine`, message actions, turn events, loopback sidecar `token-v1` proxy |
| Extension dir | `~/.hermes/webui/extensions/` (managed default; `HERMES_WEBUI_EXTENSION_DIR` unset) |
| Installed | `backup-download` (disabled), `custom-branding`, `external-app-tab`, `mcp-tool-shortcuts`, `nv-oos-hello` |
| Registry URL | `https://hermes-webui.github.io/hermes-webui-extensions/registry.json` (generated 2026-11-23, **28 entries**) |
| Auth posture | WebUI password enabled; same-origin cookie + CSRF; `HERMES_WEBUI_SECURE=1` |
| Network | Cloudways Caddy HTTPS, **no Cloudflare Access**, **no Tailnet** (`tailscale` installed, `tailscaled` not running) |

### The gaps

1. **No curated WebUI enhancement set.** The host has four ad-hoc extensions
   and a hello scaffold; the vetted gallery is untouched. "What are the
   well-maintained bells and whistles, and which ones are safe to install on
   this version?" is unanswered.
2. **No real NV oOS WebUI bundle.** `nv-oos-hello` proves injection but does
   not surface NV oOS state. The dashboard plugin (`extensions/nv-oos-fleet/`)
   targets the *other* Hermes extension system (`hermes dashboard`, port 9119)
   which is **not running** on this host (no dashboard plugin dir, no
   dashboard-theme dir).
3. **No extension supply-chain discipline written down for this host.** The
   upstream contract is strict (hash-verified installs; permissions declared in
   `extension.json`; `token-v1` sidecars fail closed without auth). The repo
   should carry the checklist so future bundles stay compatible.

---

## 2. Research Findings

### 2.1 What the upstream WebUI already ships (no extension needed)

The `nesquena/hermes-webui` README's feature list is already broad — most of
the "bells and whistles" people ask for are **core**: SSE streaming,
multi-provider, message queue while processing, edit/regenerate/retry/cancel,
tool + subagent cards, Mermaid, thinking blocks, approval cards, file
attachments, Prism syntax highlighting, context token ring, session
rename/duplicate/delete/search/pin/archive/projects/tags/export/import,
workspace tree + git badge, voice input, profiles with custom endpoints,
passkeys/WebAuthn + native OIDC, 2-axis theming (Theme × Skin), and slash
commands.

> **Conclusion:** the enhancement work is **not** "reimplement features" — it
> is (a) install the vetted gap-fillers and (b) add NV oOS-specific surface.

### 2.2 The extension contract (from host `docs/EXTENSIONS.md`)

- **Trust model:** extensions run with **full WebUI session authority**. Only
  enable trusted code. Manifest entries live in the extension dir or
  `HERMES_WEBUI_EXTENSION_DIR`; the managed default is
  `~/.hermes/webui/extensions/`.
- **Capabilities:** same-origin CSS/JS injection; manifest-bundle;
  `settings_schema` (boolean/string/number/integer/enum; honored only when
  `permissions.storage.owned === true`); `registerHermesSkin` (allowlisted
  `--*` color tokens + `scheme`); `registerHermesTtsEngine`; message actions
  (max 2 page-wide); turn lifecycle events (`turn:start|complete|error|cancel`).
- **Sidecar proxy:** loopback-only, `proxy_auth: "token-v1"` recommended for
  mutating sidecars; mints per-extension token at
  `STATE_DIR/sidecar-auth/<id>.token` (0600); **auth-off posture fails closed
  (403)** — this host has password auth on, so `token-v1` is viable.
- **URL rules:** injected assets must be same-origin paths starting
  `/extensions/` or `/static/`; no scheme/host/fragment; no dot-segments.
- **Remote images / iframes:** default self+data+blob; widened by
  `HERMES_WEBUI_CSP_IMG_EXTRA` / `HERMES_WEBUI_CSP_FRAME_EXTRA`.

### 2.3 The vetted gallery (registry, 28 entries)

Registry entry shape: `{id, name, description, version, author, assets,
capabilities, lifecycle, permissions, download, sha256, artifact_size,
min_webui_version?}`. The WebUI installer (`POST /api/extensions/install`)
**requires** an `https://hermes-webui.github.io/...` download URL, verifies
`sha256`, enforces zip-slip/size limits, and records the install in
`extension-install-manifest.json`.

| Group | Entries |
|---|---|
| **Install now (no sidecar, version OK)** | `message-pins`, `model-favorites`, `auto-list`, `session-export-pdf`, `theme-toggle`, `skin-pack`, `e-ink-skin`, `sigakhwa-click`, `flightdeck`, `mobile-haptics`, `mobile-conversations`, `user-avatar`, `custom-avatar`, `assistant-avatar`, `selene`, `theme-creator`, `chat-tiling` |
| **Sidecar (`token-v1`) — after consent** | `btop` (17797), `sysinfo` (17796), `profile-avatars` (17798), `rss-feeds` (17797), `opencode-go-usage` (17799), `desktop-companion` (native, 17787 legacy) |
| **Blocked by `min_webui_version` on 0.52.106** | `typography` (≥0.52.184), `project-folders` (≥0.52.515) — **upgrade WebUI first** |

### 2.4 Industry standards the plan adopts

| Standard | How it is applied here |
|---|---|
| **Supply-chain integrity** (hash-pinned artifacts, SLSA-style) | Install only via the WebUI installer (sha256 + size verify); never `curl \| sh` a registry zip by hand |
| **Least privilege** | `extension.json` `permissions` must match the code (`network_external:false` for NV bundles; explicit `webui_api.read` list) |
| **Capability-based feature detection** | Prefer `window.hermesExt.register(id)` returning `null` over version checks; `settings.supported` fallback |
| **Fail-closed auth** | Sidecars use `token-v1` only when WebUI password auth is on; otherwise stay in the no-sidecar wave |
| **Upgrade-together pinning** | Agent + WebUI share internals (`218` §7); record both versions in `versions.lock` before upgrades |
| **Defense in depth** | Same-origin fetch only; escape all rendered upstream values; scope MutationObservers; disconnect during own writes |
| **Reversibility** | Snapshot `~/.hermes` before the install wave; uninstall through the same extension panel |

---

## 3. Proposed Solution

### 3.1 Workstream A — Curated gallery install (operator one-click)

Install the no-sidecar wave through **Settings → Extensions → gallery**. The
installer handles hash verification and the install manifest; each install is
a card action, no shell needed. Defer the sidecar entries until the operator
grants `sidecar-proxy-consent` (requires WebUI auth on — already true).

### 3.2 Workstream B — NV oOS WebUI bundle `extensions/nv-oos-webui-ops/`

A real manifest-bundle extension (beyond the `nv-oos-hello` scaffold):

- **Rail panel** "NV oOS": renders live WebUI health, MCP server count /
  tool count, active profile and model, and lets an operator **draft** (never
  auto-run) a tool prompt into the composer — mirroring the repo's
  `mcp-tool-shortcuts` draft-not-execute contract.
- **Settings schema** (`settings_schema`): `show_badge` (bool),
  `poll_seconds` (integer), `default_tab` (enum) — persisted via
  `HermesExtensionSettings`.
- **Skin**: registers `nv-oos` via `window.registerHermesSkin` (dark scheme;
  brand accent tokens only from the allowlist).
- **Fetch discipline**: absolute same-origin `fetch('/api/...', {credentials:'same-origin'})`;
  never route-relative (breaks on `/session/<id>`).
- **Escape discipline**: only `textContent`/`createElement`; no `innerHTML`
  with upstream data.

### 3.3 Workstream C — The extension-change checklist

A short checklist (added to `extensions/README.md`) every future NV bundle
must pass: permissions match code, settings via `settings_schema`, no
`innerHTML` on untrusted values, absolute same-origin fetches, no sidecar
without `token-v1`, rollback documented.

---

## 4. Benefits

- **Operators** get a curated, hash-verified enhancement set without
  hand-auditing zips.
- **NV oOS** gets a first-party WebUI surface (status panel + brand skin) that
  stays inside the supported extension contract — no WebUI source edits.
- **Maintainers** get a repeatable checklist so extension drift is caught
  before it ships.

## 5. Implementation Plan

See [`219-hermes-webui-enhancement-implementation-plan.md`](./219-hermes-webui-enhancement-implementation-plan.md)
for phases, task IDs, commands, and the verification matrix. Summary:

| Phase | Scope | Effort |
|---|---|---|
| 0 | Snapshot `~/.hermes` + record versions | 0.5 h |
| 1 | Build `extensions/nv-oos-webui-ops/` (manifest, panel, skin, settings) | 1–2 d |
| 2 | Deploy to host extension dir; verify in `/api/extensions/status` | 0.5 h |
| 3 | Gallery no-sidecar install wave (operator one-click) | 1 h |
| 4 | Sidecar wave behind `token-v1` consent (optional) | 0.5 h |
| 5 | Upgrade WebUI to unlock `typography` / `project-folders` (optional) | 1 d + 218 §7 |

## 6. Effort Estimation

2–4 dev-days total. Phase 1 (the NV bundle) carries most of the work; the
gallery waves are operator time, not engineering.

## 7. Success Metrics

- `GET /api/extensions/status` lists `nv-oos-webui-ops` with
  `effective_enabled: true` and a non-empty `settings_schema`.
- The NV oOS rail panel renders live data from `/api/health/agent` and
  `/api/mcp/tools` without console errors.
- The `nv-oos` skin appears in **Settings → Appearance**.
- Gallery wave entries appear under **Settings → Extensions → Installed**;
  blocked entries (`typography`, `project-folders`) are visibly gated, not
  force-installed.

## 8. Decisions Requested

| ID | Decision | Recommendation |
|---|---|---|
| D-1 | Install the no-sidecar wave now? | **Yes** — all are read-only or local-DOM; hash-verified by the installer |
| D-2 | Enable sidecar wave (`btop`, `sysinfo`, …) now? | **Defer** — consent is per-extension and `token-v1` fails closed; do it explicitly |
| D-3 | Upgrade WebUI to unlock `typography`/`project-folders`? | **Later** — follow 218 §7 (backup, upgrade Agent+WebUI together, verify) |
| D-4 | Bundle id + scope for the NV extension | **`nv-oos-webui-ops`** — status panel + skin, no sidecar |
| D-5 | Where do NV bundles live in the repo? | **`extensions/<id>/`** (existing home; excluded from wp.org build) |
| D-6 | Licence of `nv-oos-webui-ops` | **`LicenseRef-Proprietary`** (operator may sell it later); other `extensions/*` stay GPL-3.0-or-later — see implementation plan §Licensing |

---

## 9. Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Extension runs with full session authority | Only install vetted-gallery + repo-owned bundles; document in checklist |
| Version drift (WebUI upgraded under a bundle) | Capability-based feature detection; re-verify after upgrades |
| Sidecar token mis-configuration | `token-v1` fails closed; consent per extension; auth-on already enforced |
| Public exposure without Cloudflare Access | Password auth is on; revisit tailnet (206/207) before enabling sidecars |

---

## 10. Sources

- Upstream WebUI: <https://github.com/nesquena/hermes-webui> — `README.md`, `docs/EXTENSIONS.md`, `THEMES.md`, `docs/extension-entry.md`, `docs/remote-access.md`, `docs/docker.md`, `ARCHITECTURE.md`
- Vetted library: <https://github.com/hermes-webui/hermes-webui-extensions> — `registry.json` (generated 2026-11-23; 28 entries)
- Host contract copies: `/opt/hermes-webui/docs/EXTENSIONS.md`, `/opt/hermes-webui/docs/THEMES.md`, `/opt/hermes-webui/api/extensions.py`
- Proposal 218 (host facts, upgrade procedure, backup/rollback): [`218-hermes-cloudways-deployment-and-app-platform-proposal.md`](./218-hermes-cloudways-deployment-and-app-platform-proposal.md)
- NV oOS extension home: [`extensions/README.md`](../../../extensions/README.md)
