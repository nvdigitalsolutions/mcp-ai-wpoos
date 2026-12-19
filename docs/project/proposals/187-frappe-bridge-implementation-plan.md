# Implementation Plan — Frappe Bridge (Proposal 187)

**Date:** 2026-12-04
**Revision:** 1
**Status:** ✅ **Implemented (MVP M0–M5).** Bench-validated; see the
implementation record below.
**Companion:** [Proposal 187](187-frappe-bridge-proposal.md) · [Research](187-frappe-bridge-research.md)
**Target:** `examples/nvoos-frappe-bridge/` (bench app `nvoos_bridge`)
**Estimated effort:** 19–30 engineering days; MVP (M0–M4) 15–22 days

---

## Implementation record (2026-12-04)

**Status:** Source implemented for M0–M5; validated on a live Frappe 16.62.2
bench (one site, fixture target).

### What was built

- **M0:** zero-dependency contract fixture server and a self-check for both
  runtimes, the SSE fallback and the error variants.
- **M1:** app package, `hooks.py`, install-time roles (the chat role is
  Desk-less; the manager role has Desk access), three DocTypes
  (Settings / Health / Audit), settings validation.
- **M2:** `NvoosClient`, typed errors, recursive redaction, cache wrapper,
  whitelisted API, 24 Python tests.
- **M3:** Settings form actions, Health/Audit controllers, scheduler tasks.
- **M4:** React 19 + kit 1.3.0 SPA, Vite build into `public/`, Vitest and
  Playwright against a static harness.
- **M5:** ERPNext MCP operator runbook (no bridge code).
- **M6:** licence gate, `scripts/verify.sh`, operations docs.

### Measurements

| Check | Result |
|---|---|
| Fixture contract self-check | **PASS** |
| Python unit/static tests | **24 passed** |
| `compileall` | **OK** |
| Licence gate | **PASS** |
| Frontend unit tests | **2 passed** |
| Vite build | **324.74 kB JS / 96.19 kB gzip**; CSS **124.63 kB / 20.69 kB gzip**; 4,523 modules |
| Playwright E2E | **1 passed** (static harness) |
| React dedupe | one copy (`npm ls react react-dom`) |
| Bundle secret grep | no credential, no `X-Tenant-Id` |

### Bench validation (live)

Bench: `frappe` 16.62.2, venv Python 3.14.10, site `bridge.localhost`
(`frappe` + `nvoos_bridge` only; ERPNext is installed on a separate site).
Target: the bundled fixture server on `127.0.0.1:4319`, `developer_mode` on so
an HTTP base URL is legal.

| Suite | Scope | Result |
|---|---|---|
| In-process (34) | whitelist verbs, no guest methods, role gating, settings validation (scheme/host/port/userinfo/fragment/backend/tenant), bounds, credential preservation, `ignore_permissions` scan | **34/34** |
| Live contract (40) | `features`, `assistants`, `test_connection`, `health`, `chat`, Health snapshot, audit rows (ok + error), audit/health secret scan, cache clearing | **40/40** |
| HTTP (38) | login, `boot` + CSRF token, CSRF on every POST, GET-on-POST rejection, guest 403s, `/nvoos` render, hashed JS/CSS 200s, bundle secret grep | **38/38** |

Two defects were found by the bench run and fixed:

1. **`_` shadowed in `_validate_target`.** `_ = parsed.port` made `_` a local
   variable for the whole method, so every validation error after it raised
   `TypeError: 'NoneType' object is not callable` (and a blank URL raised
   `UnboundLocalError`). Renamed to `_port`.
2. **CSS `<link>` was in `page_content`.** Moved to the `style` block; the
   rendered page now puts it before `</head>` and the module `<script>` in the
   `script` block.

### Gates

| Gate | Status |
|---|---|
| G0 | Fixtures/contracts pass; kit exports verified by the build; live WordPress non-streaming flag still unverified; SSE fallback implemented |
| G1 | **Pass** — install, migrate, both roles and all three DocTypes verified on the bench |
| G2 | **Pass** — CSRF, method gating, guest denial, role gating, cache and rate-limit paths exercised over HTTP |
| G3 | Settings validation **pass** in-process; Desk walkthrough of the form JS still manual |
| G4 | Build/unit/E2E harness **pass**; live Frappe `/nvoos` page + hashed assets **pass**; live WP/Laravel still the fixture |
| G5 | Runbook delivered; server not deployed |
| G6 | Licence/compile/verify **pass**; load and threat-model review pending |

### Deviations

1. **`ignore_permissions` is 2, not 1.** The audit writer and the server-owned
   Health snapshot both need it; a static test asserts exactly two.
2. **`pyproject.toml` uses a static version `0.1.0`.** `bench new-app` would
   use a dynamic version; merge the licence keys if the scaffold is rerun.
3. **WordPress chat is JSON-first with a server-side SSE fallback.** The live
   non-streaming flag remains an M0 bench check.
4. **The Vite manifest entry key is `index.html`, not `src/main.tsx`.**
   `www/nvoos.py` resolves the entry by `isEntry` with a final fallback.
5. **The kit emits a CSS `@import` order warning** for the Inter font. It is
   non-fatal; add a font `<link>` if the fallback face is unacceptable.
6. **Vitest prints sourcemap warnings** from the kit's `dist`; non-fatal.
7. **The CSS `<link>` moved to the `style` block** and the module `<script>` to
   the `script` block; verified in `</head>` on the bench. Superseded by the
   bench-validation item above.
8. **The manual bench installer helper was deleted.** An ad-hoc
   `fixtures/app_registry_fix.py` (it rewrote `sites/apps.json` with a
   hard-coded index) was used once while registering the app in a scratch
   bench. It is not part of the app and is not shipped.
9. **Error code for HTTP 401 is `credential_invalid`**, not `unauthorized`.
   This is the deliberate `_STATUS_MAP` vocabulary; the API and the SPA agree.
10. **The chat reply does not take focus.** The M5 note said "focus moves to the
    reply"; with a `role="log"` live region the reply is already announced, and
    moving focus on every turn would interrupt anyone typing the next message.
    The log announces; focus stays in the composer.

### Known limitations

- The bench run used one site with no ERPNext installed; multi-site tenancy
  and an ERPNext-coexisting site are unverified.
- No CSP/reverse-proxy in front of Frappe was exercised; `/nvoos` and the
  hashed assets were served by the Frappe dev server.
- The Desk Settings form was not clicked through; its methods are covered over
  HTTP.
- No live WordPress or Laravel target; the fixture server is the contract
  oracle.
- No ERPNext MCP server deployed.
- Node 24 is required for the frontend build.
- Non-streaming turns only (by design).

### Next bench session

1. Symlink the app, `install-app`, `migrate`, confirm the three roles and
   DocTypes.
2. Exercise Settings validation, Test Connection, Health and Audit as a
   Manager; confirm a User gets `PermissionError`, and confirm a blank
   credential field preserves the stored secret without double-encrypting it.
3. Run the CSRF and GET-rejection checks against the real whitelisted methods.
4. Build the frontend, `bench build`, confirm the hashed JS/CSS return 200 and
   `/nvoos` is styled.
5. Point at a live WordPress base+pro and a Laravel estate; run Test Connection
   and one chat turn on each.
6. Then attach the ERPNext MCP per `docs/erpnext-mcp.md`.

### Chat parity pass (2026-12-04)

Scope and standards: [`187-frappe-bridge-chat-parity-plan.md`](../../docs/project/proposals/187-frappe-bridge-chat-parity-plan.md).

Delivered:

- **Conversations** — a pure store (`frontend/src/sessions.ts`) persisted to
  `localStorage`: up to 20 conversations, 50 messages each, titled from the
  first user message, with the legacy single-transcript key migrated on first
  load. The rail lists them; New chat starts one; delete removes one.
- **Transcript semantics** — the log is a named `role="log"` live region mounted
  even while empty (a region inserted with its first message is not reliably
  announced); the waiting state is `role="status"`; errors stay `role="alert"`.
- **Error copy** — `frontend/src/errors.ts` maps every bridge code to a
  sentence; the raw code stays as small print.
- **Assistant projection** — `nvoos_bridge/nvoos/present.py` returns exactly
  `{id, label, provider, model}` and drops the upstream `raw` object
  (`tests/test_present.py` asserts the key set and the absence of `raw`).
- **Model readout** — `provider · model` under the assistant control, from the
  projection; the fixture and the harness carry both fields.

Verification: `bash scripts/verify.sh` green — licence, Python unit (including
`test_present`), fixture contracts, frontend unit **33 passed**, build, and the
Playwright harness suite **2 passed**. On the bench, `bench build --app
nvoos_bridge` picks up the new bundle and `/nvoos` serves
`index-DYDbmxu3.js` (200, 342 KB).

Not included, deliberately: the dock overlay (nothing to overlay until the V7
surfaces exist), attachments (no control to gate), server-side transcripts.

---

## 0. Shape of the work

### 0.1 Ordering rules

1. **No DocType mirrors of NV oOS entities.** Settings, Health and Audit are
   bridge-owned. Assistants, tools, workflows and estates stay upstream.
2. **Gate before surface.** M0 verifies the two chat contracts and the kit
   exports before any UI is written.
3. **The browser never holds the NV oOS credential.** If a design needs it in
   the page, the design is wrong.
4. **Every state-changing whitelisted method is POST and role-gated.**
   `methods=["POST"]` is not optional (Proposal 187 D-11).
5. **Every displayed feature key comes from `/features`.** No hard-coded Pro or
   runtime assumptions.
6. **Every secret passes through the redaction helper** before it can reach a
   log, an error, an audit row or a response.
7. **No retry on a chat turn.** A retry can double-charge a provider.
8. **Admin ships with chat.** A bridge without Settings/Health is not
   deployable; M3 is not a follow-up.
9. **Kit imports live in `frontend/src/ui/` only.** A kit replacement or fork
   must not touch chat logic.
10. **The frontend builds on Node 24.** The kit documents Node 24; CI and dev
    images must match.

### 0.2 Phase dependencies

```text
M0 ──► M1 ──► M2 ──► M3
                 │
                 ├──► M4 ──► M6
                 └──► M5 ──► M6
```

M4 needs M2's API and M3's settings to render. M5 needs M2's assistant list and
a running NV oOS target. M6 runs after both M4 and M5.

### 0.3 Ground truth verified before writing this plan

| Fact | Value / location |
|---|---|
| Frappe app scaffold | `bench new-app <name>`; tree includes `hooks.py`, `modules.txt`, `patches.txt`, `public/`, `templates/`, `www/`, `pyproject.toml` |
| Frappe REST method envelope | `/api/method/<dotted.path>`; success `{message}`, error `exc`/`exc_type` |
| Frappe token auth | `Authorization: token <api_key>:<api_secret>`; Bearer for OAuth |
| Frappe CSRF | `X-Frappe-CSRF-Token`; CSRF only runs on unsafe verbs; a bare whitelist accepts GET |
| WP namespace | `mcp-ai/v1` (`WP_MCP_AI_REST::REST_NAMESPACE`) |
| WP features | `GET /wp-json/mcp-ai/v1/features` → `backend: wordpress`, `contract: mcp-ai/v1`, `endpoint_contract_version`, `endpoints`, `endpoint_reasons`, `endpoint_gaps` |
| WP assistants | `GET /wp-json/mcp-ai/v1/assistants`; the index advertises `rest.chat`, `rest.tools`, `rest.sse`, `rest.mcp` |
| WP chat | `POST /wp-json/mcp-ai/v1/chat`; `/chat-client` SSE also exists. Non-streaming flag: **M0** |
| Laravel features | `GET /api/v1/features` → `backend: laravel`, `contract: mcp-ai/v1`, `endpoint_gaps`, `endpoint_urls` |
| Laravel assistants | `GET /api/v1/assistants` (requires `assistant.rest:list` + `estate:assistants.list`) |
| Laravel non-streaming turn | `POST /api/v1/assistants/{assistant}/test` `{message}` → `{success, data:{reply, tool_calls, latency_ms, cost, iterations}}` |
| Laravel streaming | `POST /api/v1/chat-client` / `/chat/stream` (SSE) |
| Kit version | `@rtcamp/frappe-ui-react@1.3.0`, MIT, React 19.2.4 direct dep, Tailwind 4, Node 24 |
| Kit wiring | `@import '@rtcamp/frappe-ui-react/theme'` + `@source '…/dist'` |
| Naming | `-velocity` reserved for Velocity Node/static apps; app is `nvoos_bridge` |

### 0.4 Non-negotiable constraints

| Constraint | Enforcement |
|---|---|
| No credential in any response | Test greps `boot`, `chat`, error payloads and the built bundle for the seeded secret |
| No GET state change | Test issues GET to every POST method and asserts a rejection |
| No guest access | `allow_guest` never appears in the tree; grep test |
| No runtime `ignore_permissions` except two documented writers | Static test asserts exactly 2: the audit writer and the server-owned Health snapshot |
| No mirror DocTypes | Contract test asserts the only DocTypes are Settings/Health/Audit (plus future approved ones) |
| One target per site | Settings has no target list; `X-Tenant-Id` comes from Settings only |
| No upstream token in logs | Redaction tests for nested payloads and exception messages |
| Pinned kit | `package.json` exact `1.3.0`; lockfile committed |
| Proprietary marking | App tree carries `LicenseRef-Proprietary`; `package.json` is `UNLICENSED`; `LICENSE.txt` exists; no GPL or MIT headers in app files |
| PEP 639 metadata | `pyproject.toml` uses `license = "LicenseRef-Proprietary"`, `license-files`, and `flit_core >=3.11` |
| No GPL code | No copy from `includes/`; the bridge uses the HTTP contract only |

---

## 1. M0 — De-risk and measure (2 days)

Nothing user-facing is built. M0 answers the questions that could change the
plan.

### 1.1 Deliverables

- A zero-dependency fixture server under
  `examples/nvoos-frappe-bridge/fixtures/nvoos-fixture/` that replays:
  - WordPress: `GET /wp-json/mcp-ai/v1/features`, `GET …/assistants`,
    `POST …/chat` (success, 401, 403, 429, 500, timeout, malformed JSON).
  - Laravel: `GET /api/v1/features`, `GET /api/v1/assistants`,
    `POST /api/v1/assistants/1/test` (success, 401, 403, 409, 429, 500).
- Sanitised real captures where a live instance is available; synthetic
  fixtures otherwise, labelled as such.
- A short note appended to this section recording:
  - The exact WordPress non-streaming chat request/response.
  - The kit's export list and prop signatures for the components the bridge
    will use.
  - The target Frappe version and whether `@frappe.whitelist(methods=[…])` and
    `scheduler_events["cron"]` behave as documented.
  - The target site's CSP behavior for a hashed module script.
  - Whether a Laravel machine token can call the chosen chat route with the
    minimal scope set, or a dedicated bridge user's token is required.

### 1.2 Verification commands

```bash
# Frappe version and app tooling
bench version
bench --site dev console <<< 'import frappe; print(frappe.__version__)'

# Kit facts
npm view @rtcamp/frappe-ui-react@1.3.0 dependencies peerDependencies engines
npm ls react react-dom            # after the frontend skeleton, M4

# Fixture replay
node fixtures/nvoos-fixture/server.mjs --port 4319
curl -s localhost:4319/wp-json/mcp-ai/v1/features | jq '.backend, .contract'
curl -s localhost:4319/api/v1/features | jq '.backend, .contract'
```

### 1.3 Gate G0

- [ ] Both manifests replay with the correct `backend` and `contract`.
- [ ] Every error variant returns a deterministic status and body.
- [ ] The WordPress non-streaming chat contract is recorded, or the fallback
      (server-side SSE consumption) is confirmed as the design.
- [ ] The kit exports and props for the chosen components are recorded.
- [ ] Frappe version/decorator/scheduler checks pass.
- [ ] CSP check passes (hashed module allowed; no inline boot required).
- [ ] Target order (WP first / Laravel first) and the Node 24 image are
      recorded.

If G0 fails, the plan stops and reports; it does not "work around" a failed
contract.

---

## 2. M1 — App skeleton and admin data model (3 days)

### 2.1 Scaffold

```bash
bench new-app nvoos_bridge
# Move the generated app into the repo and link it back for the dev bench:
mv apps/nvoos_bridge <repo>/examples/nvoos-frappe-bridge
ln -s <repo>/examples/nvoos-frappe-bridge apps/nvoos_bridge
bench --site dev install-app nvoos_bridge
```

### 2.2 DocTypes

| DocType | Type | Key fields |
|---|---|---|
| `Nvoos Bridge Settings` | Single | Proposal 187 Appendix B |
| `Nvoos Bridge Health` | Single | Proposal 187 Appendix C |
| `Nvoos Bridge Audit` | Standard, no user write | Proposal 187 Appendix D |

Permissions:

- Settings: System Manager + Nvoos Bridge Manager read/write; no User access.
- Health: Manager/System Manager read; no role write (server only).
- Audit: Manager/System Manager read; no role create/write/delete (server only).

Roles are created in `after_install` (idempotent) and in a patch for existing
sites. DocType JSON ships with `"autoname"`/`"issingle"` set; the audit list is
read-only in the UI.

### 2.3 Validation (`Nvoos Bridge Settings.validate`)

- `base_url`: `https` required unless `frappe.conf.developer_mode`; no
  userinfo; strip trailing slash; reject whitespace and fragments.
- `backend == "laravel"` requires `tenant_id` (or documents that `default` is
  intentional) and a numeric `assistant_id`.
- `backend == "wordpress"` requires `assistant_id`.
- Bounds: `request_timeout` 3–120; `features_ttl` 60–3600;
  `max_message_chars` 1–32000; `rate_limit_per_hour` 0–1000.
- `credential` is only written when non-empty; leaving it blank preserves the
  stored value (the "password field ships the value" trap).
- `audit_include_content` change is audit-logged.

### 2.4 Hooks and tasks

```python
# hooks.py (shape, not final)
scheduler_events = {
    "hourly": ["nvoos_bridge.nvoos.tasks.refresh_features"],
    "cron": {"*/15 * * * *": ["nvoos_bridge.nvoos.tasks.check_health"]},
}
after_install = "nvoos_bridge.nvoos.install.after_install"
```

`tasks.py` guards on `enabled`, `frappe.flags.in_test`, and a missing Settings
record; it returns `SUCCESS` rather than alerting when the app is not
configured.

### 2.5 Licensing marking

Because the repository root is GPL-3.0 and `examples/` inherits it, the app
subtree is marked explicitly (Proposal 072 practice). **The foundation is
already committed** under `examples/nvoos-frappe-bridge/`:

- `LICENSE.txt` (human-facing record) and
  `LICENSES/LicenseRef-Proprietary.txt` (REUSE canonical text).
- `.reuse/dep5` covering `Files: *` for header-less files.
- `pyproject.toml` with `license = "LicenseRef-Proprietary"`,
  `license-files`, and `flit_core >=3.11,<5` (PEP 639).
- `NOTICE.md` with the third-party licences and the GPL boundary.
- `scripts/check-licence.sh`, the local gate.

M1 must preserve these when `bench new-app` generates the package: if the
scaffold rewrites `pyproject.toml`, merge the `license`, `license-files` and
`flit_core` entries back. Add `"license": "UNLICENSED"` to
`frontend/package.json` when M4 creates it, and SPDX headers (or rely on the
DEP-5 coverage) for every first-party source file.

### 2.6 Gate G1

- [ ] Fresh-site install succeeds; roles exist exactly once.
- [ ] Manager can read/write Settings; User gets `PermissionError`.
- [ ] Settings validation rejects http, userinfo, bad bounds and missing ids.
- [ ] Blank credential preserves the stored secret.
- [ ] `bench migrate` is idempotent; a second install/migrate changes nothing.
- [ ] A sanitised `bench export-fixtures`/DB dump contains no credential value.
- [ ] `LICENSE.txt`, the manifest licence fields and the SPDX/DEP-5 marking
      are present; no GPL or MIT header appears in app code.
- [ ] `bash scripts/check-licence.sh` passes after the scaffold and after
      `npm init` in M4.

---

## 3. M2 — `NvoosClient` and the whitelisted API (4 days)

### 3.1 Files

```text
nvoos_bridge/
├── api.py
└── nvoos/
    ├── client.py
    ├── errors.py
    ├── redact.py
    ├── audit.py
    └── tasks.py
```

### 3.2 Client behaviour

- `requests.Session` with:
  - `Authorization: Bearer <credential>` for both runtimes in v1. (WP
    assistant credentials are bearer tokens; Laravel Sanctum tokens are bearer
    tokens. The ERPNext `token key:secret` scheme is not used here — it belongs
    to the MCP server on the NV oOS side.)
  - `X-Tenant-Id` only when `backend == "laravel"`, read from Settings.
  - `Accept: application/json`; `Content-Type: application/json` for POST.
  - `timeout=(3.05, request_timeout)`.
- URL construction from `base_url` + the runtime prefix; no user input.
- Response-size cap (e.g. 1 MB) and JSON validation.
- `BridgeError(code, message, status, request_id, retry_after)`.
- Status mapping: 401 `credential_invalid`, 403 `forbidden`, 404 `not_found`,
  409 `tenant_required`, 429 `rate_limited`, 5xx `upstream_error`, timeout
  `timeout`, connection `unreachable`, JSON `bad_upstream_response`.
- Redaction before any error message or audit row is written.

### 3.3 API methods

| Method | Verb | Roles | Behaviour |
|---|---|---|---|
| `boot` | GET | any authenticated | `{user, csrf_token, backend, enabled, roles}`; no secret |
| `features` | GET | User/Manager | cached 300 s; returns the manifest plus `fetched_at` |
| `assistants` | GET | User/Manager | cached; returns a summary list |
| `chat` | POST | User/Manager | validates length; rate-limits; one non-streaming turn |
| `health` | GET | Manager | cached snapshot + live features if stale |
| `test_connection` | POST | Manager | features + assistants; updates Health; clears cache |
| `clear_cache` | POST | Manager | deletes `features`/`assistants` keys |

Every method carries `@frappe.whitelist(methods=["POST"])` or
`methods=["GET"]` as appropriate and `frappe.only_for(...)`. `chat` also
enforces `rate_limit_per_hour` per user.

### 3.4 Runtime mapping

```python
# Laravel
POST {base}/api/v1/assistants/{assistant_id}/test
{"message": "…"}
-> {"success": true, "data": {"reply": "…", "tool_calls": ["…"],
                              "latency_ms": 1840, "cost": {...}}}

# WordPress (M0-confirmed shape)
POST {base}/wp-json/mcp-ai/v1/chat
{"assistant_id": "…", "messages": [{"role": "user", "content": "…"}],
 "stream": false}
# or, if non-streaming is unavailable:
POST {base}/wp-json/mcp-ai/v1/chat-client  (SSE consumed server-side,
                                            final assistant text returned)
```

Normalise to:

```json
{"reply": "…", "tool_calls": ["…"], "iterations": 2,
 "latency_ms": 1840, "cost": {"total": 0.0021}}
```

### 3.5 Tests

- Client unit tests with `responses`/`requests-mock`: success, each error
  status, timeout, malformed JSON, oversized body, tenant header presence and
  absence.
- Redaction: nested `Authorization`, `token`, `secret`, `password`,
  `credential` keys; exception messages.
- API tests: User vs Manager; GET on a POST method; POST without CSRF; rate
  limit; oversized message; disabled bridge; unknown assistant; no secret in
  any response.
- Cache tests: TTL, clear, stale fallback.

### 3.6 Gate G2

- [ ] All client/API tests green.
- [ ] `bench execute nvoos_bridge.api.features` returns the fixture manifest.
- [ ] A GET to every POST method is rejected.
- [ ] A POST without `X-Frappe-CSRF-Token` is rejected.
- [ ] No test-visible secret in any response or log capture.
- [ ] A rate-limit test hits the limit and returns `retry_after`.

---

## 4. M3 — Admin surfaces (3 days)

### 4.1 Settings form

- Sections: Connection, Assistant, Limits, Audit.
- `depends_on` for Laravel-only fields.
- Buttons: **Test connection**, **Clear cache** (server-side methods; no
  credential in the request).
- The credential field is write-only: blank on load; blank on save preserves.

### 4.2 Health

- Read-only Single DocType form: status badge, last check, latency, manifest
  counts, gaps JSON (prettified), assistants count, credential expiry warning.
- A manager-only button on Settings and Health calls `test_connection`.

### 4.3 Audit

- List view with filters (user, action, outcome, date); form read-only.
- No user create/write/delete permission; the writer inserts with
  `ignore_permissions=True` and a comment explaining why.
- `detail` is redacted; message content is absent unless
  `audit_include_content` is explicitly enabled (owner decision).

### 4.4 Scheduler

- `refresh_features` hourly: fetch `/features`, update Health, log a
  transition only (not every success).
- `check_health` every 15 minutes: fetch `/features`, measure latency, update
  status; a failure writes a redacted `last_error`.
- Both are no-ops when the bridge is disabled or unconfigured.

### 4.5 Gate G3

- [ ] Manager can configure a fixture target and see Health become `ok`.
- [ ] A bad credential moves Health to `down` with a redacted error.
- [ ] A User cannot see Settings, Health or Audit in Desk or via API.
- [ ] Audit contains the test-connection event and no secret.
- [ ] Scheduler methods run manually and are idempotent.
- [ ] Cache clear makes the next `features` call fetch upstream.

---

## 5. M4 — React SPA (6 days)

### 5.1 Scaffold and wiring

```bash
cd examples/nvoos-frappe-bridge/frontend
npm init -y
npm install react@19.2.4 react-dom@19.2.4 @rtcamp/frappe-ui-react@1.3.0
npm install -D vite @vitejs/plugin-react typescript @types/react @types/react-dom
npm install -D tailwindcss @tailwindcss/vite
```

`vite.config.ts`:

```ts
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  plugins: [react(), tailwindcss()],
  base: '/assets/nvoos_bridge/nvoos_bridge/',
  resolve: { dedupe: ['react', 'react-dom'] },
  build: {
    outDir: '../nvoos_bridge/public/nvoos_bridge',
    emptyOutDir: true,
    manifest: true,
  },
});
```

`src/index.css`:

```css
@import "tailwindcss";
@import "@rtcamp/frappe-ui-react/theme";
@source "../../node_modules/@rtcamp/frappe-ui-react/dist";
```

`package.json` overrides pin `react`/`react-dom` to `19.2.4` so the kit's direct
dependency cannot introduce a second copy.

### 5.2 Page shell

`www/nvoos.py`:

- Require a logged-in user (redirect to `/login` otherwise).
- Read `public/nvoos_bridge/.vite/manifest.json`, resolve the `src/main.tsx`
  entry, and pass the hashed JS/CSS URLs to the template.
- No secret, no inline JSON.

`www/nvoos.html`:

```html
{% extends "templates/web.html" %}
{% block page_content %}
<div id="nvoos-root"></div>
<script type="module" src="{{ entry_js }}"></script>
{% endblock %}
```

### 5.3 App behaviour

- `boot()` on load: session user, CSRF token, backend, `enabled`, roles.
- If disabled: a calm "bridge not configured" state for Users; a link to
  Settings for Managers.
- Assistant selector: rendered only when `assistants` returns more than one
  and the manifest says the key is `true`; otherwise the configured assistant is
  implicit and labelled.
- Chat: message list, composer (Enter sends, Shift+Enter newline), pending
  state, cancel is not offered in v1 (non-streaming), error banner with a retry
  button only for transport errors (never automatic).
- Tool calls: badges from `tool_calls`; no arguments rendered.
- Feature gating: hide upload/attachments if `media` is false; hide any future
  surface whose key is false.
- Role gating: Managers get a link to the Settings form; Users do not.
- A11y: labelled controls, focus moves to the reply, `aria-live="polite"` for
  status, no colour-only state, keyboard-only path.

### 5.4 Tests

- Vitest + Testing Library: boot states, selector visibility, chat success,
  error mapping, disabled state, role link.
- Playwright against the fixture server through a Frappe page (or a mocked
  `/api/method` route in a static harness):
  - sign in, send a message, see the reply and a tool badge;
  - 401 shows the credential error, not a stack trace;
  - page source and built assets contain no seeded secret;
  - a User cannot see the Settings link.
- Bundle checks: `npm ls react` shows one copy; initial JS/CSS size recorded in
  the plan (budget set from the M0 measurement, ceiling 500 KB gzip for the
  initial route).
- Asset checks: the hashed JS and CSS return 200 through the site; no 404
  (Filament-style "page renders but unstyled" is the failure mode to avoid).

### 5.5 Gate G4

- [ ] The page renders styled through Frappe (CSS 200, no console errors).
- [ ] Chat works end-to-end against the fixture for both runtime contracts.
- [ ] Manifest-gated elements appear/disappear with the fixture flags.
- [ ] No credential in page source, bundle, network responses or console.
- [ ] CSRF header is present on POST; a request without it fails.
- [ ] Playwright and unit suites green; bundle has one React copy.
- [ ] Manual smoke on a real WordPress base+pro site and a real Laravel estate.

---

## 6. M5 — ERPNext MCP activation (2–4 days)

This phase is configuration and documentation, not bridge code, unless the
chosen server cannot accept the runtime's generic connection auth.

### 6.1 Steps

1. Deploy a **read-only** ERPNext MCP server over HTTPS.
2. Register it in NV oOS:
   - WordPress Pro: Remote Site with `connection_type: mcp_server` (or a vendor
     type if `Authorization: token key:secret` is required and the generic
     type only offers Bearer/header).
   - Laravel: `nvoos_remote_sites` with `mcp_server`; if `token key:secret` is
     required, add a vendor connection type following the `quickbooks_mcp`
     pattern.
3. Attach it as an MCP App to one dedicated assistant (max 10 per assistant).
4. Curate the tool list to read operations first.
5. Verify `tools/list` and one read tool through a chat turn.

### 6.2 Documentation

- The exact auth mapping (`token` vs `Bearer` vs custom header).
- The private-network/SSRF constraint and the approved exception process.
- The read-only starting set and the approval path for writes.
- That the bridge holds no ERPNext credential.

### 6.3 Gate G5

- [ ] The assistant lists ERPNext tools.
- [ ] A read tool returns real data through a chat turn.
- [ ] No write tool is enabled.
- [ ] The bridge's own configuration is unchanged (proves the separation).

---

## 7. M6 — Hardening and release (3 days)

### 7.1 Security review

Walk Proposal 187 §5 and check every row with evidence:

- [ ] No `allow_guest` in the tree.
- [ ] Every state-changing method is POST; GET is rejected.
- [ ] Every method has a role check; a low-privilege user is tested.
- [ ] CSRF missing/invalid is rejected.
- [ ] Rate limit works per user.
- [ ] Credential absent from boot, chat, errors, logs, audit and bundle.
- [ ] `ignore_permissions` appears exactly once (audit writer).
- [ ] Target URL validation rejects http (outside dev), userinfo and fragments.
- [ ] `X-Tenant-Id` comes only from Settings; a browser-supplied header is
      ignored.
- [ ] Audit rows contain no message content by default.
- [ ] Dependency audit and lockfile review pass.
- [ ] `bash scripts/check-licence.sh` passes on the release tree.

### 7.2 Operability

- Load test: 10 concurrent turns; record bridge overhead and upstream latency
  separately.
- Health transition test: `ok → down → ok` with a credential rotation.
- Rotation runbook: paste a new credential; Test Connection; confirm Health;
  old credential revoked upstream.

### 7.3 Documentation and packaging

- `README.md`: install, configure, roles, rotate, troubleshoot, security notes,
  upgrade, uninstall, and the proprietary licence notice.
- Version `0.1.0`; tag; `bench get-app` instructions for a private remote.
- Distribution: private repository or customer tarball; one EULA covering the
  app, updates and support; external contributions under a DCO/CLA or closed.
- No licence-key check inside the bridge; entitlement stays in NV oOS.
- Rollback: disable the bridge, revert the app, confirm NV oOS data untouched
  (the bridge never wrote there).

### 7.4 Gate G6

- [ ] All security checkboxes checked with links to tests/logs.
- [ ] README reviewed by someone who did not write it, on a clean bench.
- [ ] Rollback rehearsal passes.
- [ ] Release notes state the v1 limits (non-streaming, shared credential,
      one target).

---

## 8. Test matrix

| Layer | What | Tool |
|---|---|---|
| Python unit | Client mapping, errors, redaction, URL building, bounds | pytest / Frappe test runner |
| Frappe integration | Roles, CSRF, rate limit, cache, DocType validation, scheduler no-ops | Frappe test runner |
| Frontend unit | Boot states, selector, chat, errors, gating | Vitest + Testing Library |
| E2E | Sign-in, chat, tool badge, 401 path, no-secret grep, asset 200s | Playwright |
| Contract | `/features` and chat fixture parity for both runtimes | Fixture server + Playwright/Python |
| Security | GET rejection, CSRF, role matrix, tenant header, secret grep | Python + Playwright |
| Compatibility | WP base+pro, WP base-only, Laravel | Manual + fixtures |
| Operability | Health transitions, cache clear, rotation | Manual scripted run |

---

## 9. Estimates

| Milestone | Days | Notes |
|---|---|---|
| M0 | 2 | Fixtures, contract capture, kit audit |
| M1 | 3 | Skeleton, DocTypes, roles, validation |
| M2 | 4 | Client, API, tests |
| M3 | 3 | Admin surfaces, scheduler |
| M4 | 6 | SPA, build, tests, a11y |
| M5 | 2–4 | Configuration + optional vendor auth |
| M6 | 3 | Hardening, docs, release |
| **Total** | **23–25 (range 19–30)** | MVP M0–M4: 18 (15–22) |

The largest variance is M4 (kit/component fit) and M5 (ERPNext MCP maturity).

---

## 10. Deliverables

- `examples/nvoos-frappe-bridge/` app source, fixtures, frontend and README.
- `LICENSE.txt` + SPDX/DEP-5 marking, `UNLICENSED` frontend manifest, and
  third-party notices (Frappe, React, the UI kit).
- Proposal 187 + research + this plan, updated with M0 findings and live
  measurements.
- A test report with the security checklist evidence.
- An ERPNext MCP configuration note with the chosen server and auth mapping.

---

## 11. Rollout

1. **Dev bench:** install, configure against the fixture; run gates G1–G4.
2. **Staging:** a real WordPress base+pro site and a real Laravel estate;
   rotate a credential; confirm Health and audit.
3. **Production:** install, configure, one assistant, one user group; keep the
   bridge read-only at NV oOS (chat profile/read-only profile) for the first
   week.
4. **Expand:** enable write-capable tools only after the read path and audit are
   trusted; then consider per-user tokens and streaming.

---

## 12. Open items carried from Proposal 187

- OQ-1 runtime order; OQ-2 shared vs per-user credential; OQ-3 role names;
  OQ-4 audit content; OQ-5 repo location; OQ-6 ERPNext MCP server; OQ-7
  streaming.
- M0 must also record the Frappe version floor (v15 vs v16) and the exact
  `methods=`/`cron` behavior on that version.
