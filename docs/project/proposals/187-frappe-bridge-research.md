# Research — Frappe Bridge (Proposal 187)

**Date:** 2026-12-04
**Status:** 📝 Research complete — feeds Proposal 187 and its implementation plan
**Companion:** [Proposal 187](187-frappe-bridge-proposal.md) · [Implementation plan](187-frappe-bridge-implementation-plan.md)

---

## 0. Method and scope

This note records the external standards and primary sources checked before
writing the proposal. Everything below was fetched on **2026-12-04**. Where a
fact is version-sensitive, the proposal treats it as an M0 verification item
rather than an assumption.

The questions researched:

1. How a Frappe app is structured, installed, and served.
2. Frappe authentication and permission primitives.
3. Frappe CSRF and whitelisted-method security (including known failure classes).
4. How to serve a custom page and static assets from a Frappe app.
5. Whether `@rtcamp/frappe-ui-react` is a viable, current component kit.
6. MCP Streamable HTTP and authorization requirements.
7. The ERPNext MCP landscape.
8. Multi-tenant isolation guidance applicable to the bridge.
9. This repository's naming and proposal conventions.

---

## 1. Frappe app anatomy

Source: [Create an App — Frappe Framework docs](https://docs.frappe.io/framework/user/en/tutorial/create-an-app).

Verified facts:

- Apps are scaffolded with `bench new-app <name>` and live under
  `apps/<name>/`.
- The generated tree contains `pyproject.toml`, and inside the app package:
  `hooks.py`, `modules.txt`, `patches.txt`, `public/`, `templates/`, `www/`,
  and a default module directory.
- `public/` holds static files served by nginx in production.
- `www/` holds web pages served by directory path.
- `hooks.py` extends or intercepts framework behaviour; `patches.txt` carries
  migrations.

**Consequence for the bridge:** a React SPA can be shipped as a `www/` page
plus a Vite bundle under `public/`, which is the same pattern used by
Frappe-native SPAs (e.g. Raven). The app does not need a Node runtime in
production; only the build needs Node.

---

## 2. Authentication

Source: [REST API — Frappe Framework docs](https://docs.frappe.io/framework/user/en/api/rest).

Verified facts:

- Frappe generates REST endpoints for DocTypes (`/api/resource/:doctype`) and
  for whitelisted Python methods (`/api/method/<dotted.path>`).
- Three auth modes are documented:
  - **Token auth:** `Authorization: token <api_key>:<api_secret>`; roles are
    checked against the token's user.
  - **Password/session auth:** cookie + session, as used by Desk and websites.
  - **OAuth access token:** `Authorization: Bearer <access_token>`.
- A successful method response is `{ "message": ... }`; an error response
  carries `exc` and `exc_type`.

**Consequence for the bridge:** the browser never holds the NV oOS credential.
The Python layer authenticates to NV oOS with the credential appropriate to the
target runtime (WP assistant credential, or a Laravel Sanctum token), while the
browser authenticates to Frappe with its own session.

---

## 3. Users, roles, and permissions

Source: [Users and Permissions — Frappe Framework docs](https://docs.frappe.io/framework/user/en/basics/users-and-permissions).

Verified facts:

- A **User** has multiple **Roles**; a Role grants actions on a DocType.
- DocType permissions are declared per role, with read/write/create/delete/
  submit/cancel/amend/report/export/import/share/print/email flags, permission
  levels, and "if owner" rules.
- **User Permissions** restrict documents by a Link field value per user.
- Automatic roles: `Guest`, `All`, `Administrator`, `Desk User`.
- Passwords are hashed in `__Auth` (PBKDF2-SHA256); login throttling and
  password policy are configurable.

**Consequence:** the bridge's admin surface can be expressed entirely in
DocType permissions plus `frappe.only_for()` server-side checks. Client-side
button hiding is not a control.

---

## 4. CSRF and whitelisted-method security

Sources:

- [Frappe Framework Security Hardening — Sabbirz (2026-07-20)](https://www.sabbirz.com/blog/frappe-framework-security-hardening)
- [CVE-2026-63654 analysis — TheHackerWire (2026-08-20)](https://www.thehackerwire.com/vulnerability/CVE-2026-63654/)
- [Frappe Bulk Update GET CSRF and a Browser-to-RCE Chain — cryptocat.me (2026-10-20)](https://cryptocat.me/blog/research/analysis/frappe_bulk_update_csrf_rce/)
- Frappe forum: CSRF token sent as `X-Frappe-CSRF-Token`.

Verified facts and failure classes:

- Every `@frappe.whitelist()` method is a reachable HTTP endpoint. Being logged
  in is not authorization; each method must check roles and record-level
  permission (`doc.has_permission("read")`), not just `session.user != "Guest"`.
- `allow_guest=True` bypasses CSRF by design. Guest endpoints need explicit
  rate limiting, input validation, and (for webhooks) signature verification.
- **A bare `@frappe.whitelist()` accepts GET, and Frappe only runs its CSRF
  check on unsafe verbs.** A state-changing method declared without
  `methods=["POST"]` can therefore be invoked via GET without a CSRF token.
  This was the shape of CVE-2026-63654 (bulk workflow approval) and the subject
  of the October 2026 research post.
- CSRF tokens are sent by the client as the `X-Frappe-CSRF-Token` header.
- `frappe.rate_limiter.rate_limit` provides per-endpoint throttling; the key
  must vary per requester to be meaningful.
- `ignore_permissions=True` bypasses the permission engine; every use must be
  deliberate and audited.
- Raw `frappe.db.sql()` must use `%s` placeholders; `frappe.get_all()` and
  `frappe.qb` are preferred.

**Consequence for the bridge:** every state-changing whitelisted method is
declared `methods=["POST"]`, requires a role, and is rate-limited. There is no
`allow_guest` endpoint. The bridge's only `ignore_permissions=True` use is the
append-only audit writer, recorded in a code comment and covered by a test.

---

## 5. Website pages and static assets

Source: [Create an App — Frappe Framework docs](https://docs.frappe.io/framework/user/en/tutorial/create-an-app)
(`www/` and `public/` descriptions).

Verified facts:

- `www/` pages are served by path (`www/nvoos.html` → `/nvoos`).
- `public/` is the static asset root served by nginx in production.
- `bench build --app <name>` builds front-end assets.

**Consequence:** the bridge serves its React bundle from
`/assets/nvoos_bridge/...` and mounts it on `/nvoos`. The build output is
generated, not hand-edited, and the page reads Vite's `manifest.json` to emit
hashed filenames.

---

## 6. `@rtcamp/frappe-ui-react` — package assessment

Sources (fetched 2026-12-04):

- npm registry metadata for
  [`@rtcamp/frappe-ui-react@1.3.0`](https://registry.npmjs.org/@rtcamp%2Ffrappe-ui-react/latest)
- [Repository README](https://github.com/rtCamp/frappe-ui-react)
- [Starter template](https://github.com/rtCamp/frappe-ui-react-starter)

Verified facts:

| Fact | Value |
|---|---|
| Version | `1.3.0` |
| Licence | MIT |
| Published | Updated 2026-12-03; `1.3.0` tarball |
| Unpacked size | ~3.06 MB, 1,554 files |
| React | **`react@^19.2.4` and `react-dom@^19.2.4` are direct dependencies**, not peers |
| Styling | Tailwind CSS v4 is a dependency |
| Prerequisites (README) | Node.js **v24**, TailwindCSS **v4** |
| Exports | `.`, `./icons`, `./theme` (`theme.css`), `./theme-v3`, `./tailwind/preset` |
| Tree-shaking | `sideEffects: false` |
| Heavy transitive surface | TipTap, ECharts, dnd-kit, react-grid-layout, Headless UI, Base UI |
| Installation | `@import '@rtcamp/frappe-ui-react/theme';` plus `@source "…/@rtcamp/frappe-ui-react/dist";` |
| Starter pin | `"@rtcamp/frappe-ui-react": "1.3.0"` with React `^19.2.4`, `@tailwindcss/vite`, Vite 7 |

Risks recorded for the proposal:

- **Duplicate React.** Because React is a dependency rather than a peer, a
  consumer on a different React version can end up with two copies. Mitigate
  with `resolve.dedupe: ['react', 'react-dom']` and a package-manager override.
- **Node 24.** The kit documents Node 24; CI and dev images must match.
- **Bundle weight.** Per-component imports tree-shake, but importing a rich-text
  or chart surface pulls its dependency.
- **Youth.** ~437 downloads/month and 35 GitHub stars at the time of research;
  pin exactly and isolate kit imports behind a small `src/ui/` layer.

---

## 7. MCP Streamable HTTP and authorization

Sources:

- [MCP Transports, 2025-06-18](https://modelcontextprotocol.io/specification/2025-06-18/basic/transports)
- [MCP Authorization, 2025-06-18](https://modelcontextprotocol.io/specification/2025-06-18/basic/authorization)

Verified requirements relevant to the bridge's ERPNext integration:

- Streamable HTTP uses one endpoint supporting POST and GET; POST must accept
  both `application/json` and `text/event-stream`.
- Servers **MUST** validate the `Origin` header; local servers **SHOULD** bind
  to localhost; authentication **SHOULD** be implemented for all connections.
- Session IDs are optional; when issued, the client must echo
  `Mcp-Session-Id`; a missing session on a session-required server is `400`;
  an expired session is `404` and the client re-initializes.
- Clients send `MCP-Protocol-Version` after negotiation.
- Authorization, when supported, follows OAuth 2.1 concepts: Protected
  Resource Metadata, Authorization Server Metadata, optional DCR, PKCE,
  `resource` indicators, audience validation, and **no token passthrough**.
- Invalid or expired tokens **MUST** produce `401`; insufficient scope `403`.

**Consequence:** the bridge does not speak MCP in v1. ERPNext MCP is attached
to NV oOS, which already implements the dual-era handshake and the no-retry
rules. The bridge only renders the resulting chat/tool output.

---

## 8. ERPNext MCP landscape

Search performed 2026-12-04. Representative projects (not an endorsement):

| Project | Transport / shape | Notes |
|---|---|---|
| [`yazelin/erpnext-mcp`](https://github.com/yazelin/erpnext-mcp) | MCP server over the ERPNext REST API | README indexed 2026-02-03 |
| [`rakeshgangwar/erpnext-mcp-server`](https://github.com/rakeshgangwar/erpnext-mcp-server) | TypeScript MCP server for ERPNext/Frappe | Listed on MCP directories |
| Remote read-only ERPNext MCP (LobeHub listing) | HTTP/SSE, deployable | Requires `ERPNEXT_URL`, `ERPNEXT_API_KEY`, `ERPNEXT_API_SECRET`, `MCP_AUTH_TOKEN` |
| "120 tools across 13 categories" (Frappe forum, 2026-02-28) | Frappe REST API | Sales, inventory, purchasing, accounting, HR, CRM, manufacturing, projects, assets, delivery, analytics, setup, generic CRUD |

Findings:

- Token auth to ERPNext/Frappe is `Authorization: token <api_key>:<api_secret>`
  (section 2), **not** `Bearer`. A generic MCP connection type that only maps a
  token to Bearer cannot talk to a server expecting the `token` scheme unless
  the server itself accepts Bearer or a custom header.
- Read-only variants exist and are the safer first integration.
- Tool counts vary widely; curation and an allowlist are mandatory.
- Maturity is uneven; the proposal treats the server as an external dependency
  to be evaluated in a time-boxed M0/M5, not a guaranteed component.

---

## 9. Multi-tenant guidance

Source: [OWASP Multi-Tenant Application Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html).

Rules adopted by the proposal:

- Establish tenant context early and fail closed when it is missing.
- Treat a client-supplied tenant identifier as a **selector only**; verify
  membership/authorization server-side.
- Use 404 rather than 403 for a foreign tenant object, so the response does not
  reveal existence.
- Include the tenant in cache keys whose value or authorization varies by
  tenant.
- Bind credentials to explicit tenant sets and scopes; never give a
  tenant-scoped credential access to another tenant.
- Audit tenant-context failures and cross-tenant denials; never log secrets.

**Consequence:** the bridge stores exactly one target (one WP site or one
Laravel estate) per site. `X-Tenant-Id` is read from Settings, never from the
browser. A future multi-target mode needs a Target DocType and its own review.

---

## 10. Repository conventions

Verified from the working tree:

- `*-velocity` names in `examples/` are Cloudways **Velocity** deployables:
  Node/static apps with `server.js` and no Python runtime
  (`nvoos-complete-velocity`, `nvoos-astro-velocity`,
  `nvoos-helpdesk-velocity`, `schedule-anything-velocity`,
  `funiq-bridge-velocity`). A Frappe bench app cannot run on Velocity, so the
  suffix would be misleading.
- Proposal numbering: the highest existing number is **186**; this proposal is
  **187**.
- Recent proposals follow a decision-record + evidence style (e.g. Proposal
  171), with a separate research companion and implementation plan.

**Consequence:** the app is `nvoos_bridge`; the repo folder is
`examples/nvoos-frappe-bridge/`; the implementation plan is a separate file.

---

## 11. Licensing facts

Verified on 2026-12-04:

| Component | Licence | Source |
|---|---|---|
| Frappe Framework | **MIT** | GitHub API `frappe/frappe` → `license.spdx_id: MIT` |
| ERPNext | **GPL-3.0** | GitHub API `frappe/erpnext` → `license.spdx_id: GPL-3.0` |
| `@rtcamp/frappe-ui-react` | **MIT** | npm registry metadata |
| This repository root | **GPL-3.0** | `LICENSE`; the `examples/` tree inherits it unless marked |

Repository practice for proprietary examples (Proposal 072, applied
2026-10-13):

- The correct SPDX expression is `LicenseRef-Proprietary` (a `LicenseRef-`
  identifier, because SPDX has no "Proprietary" entry), with the licence text
  shipped in the subtree.
- `package.json` uses `"license": "UNLICENSED"`; Rust/Python manifests use a
  proprietary value; every source file carries
  `SPDX-FileCopyrightText` + `SPDX-License-Identifier`, or a `.reuse/dep5`
  file covers the subtree.
- A `LICENSE.txt` plus a README/NOTICE statement is required because the repo
  root is GPL and an unmarked subtree is presumed GPL.
- The dictation app's boundary is defensible because it keeps the GPL plugin
  at arm's length over REST — the same shape as this bridge.

Standards checked for the marking implementation:

- **PEP 639 (Final)** adopts SPDX expressions for Python project metadata.
  `license = "LicenseRef-Proprietary"` is a valid expression; `license-files`
  is the key that ships the texts. The legacy table form (`license = { text
  = … }`) is deprecated.
- **REUSE 2.0** requires the exact licence text in `LICENSES/` (or a
  conventional root file), per-file `SPDX-FileCopyrightText` +
  `SPDX-License-Identifier`, and a DEP-5 copyright file for formats that
  cannot carry a header. A `.license` sidecar is the per-file alternative.
- **Flit** requires `flit_core >= 3.11` for a string `license` and for
  `license-files`. The `flit_core >=3.4,<4` constraint in the Frappe helpdesk
  and Raven manifests is therefore insufficient for PEP 639 metadata.
- A real Frappe app manifest uses `[project]` with `dynamic = ["version"]`,
  `flit_core.buildapi`, and `[tool.bench.frappe-dependencies]`; the licence
  keys belong in the same `[project]` table.

Committed foundation (2026-12-04) under `examples/nvoos-frappe-bridge/`:

| Artefact | Purpose |
|---|---|
| `LICENSE.txt` | Human-facing proprietary record |
| `LICENSES/LicenseRef-Proprietary.txt` | REUSE canonical text |
| `.reuse/dep5` | `Files: *` coverage for header-less files |
| `NOTICE.md` | Third-party licences + GPL boundary |
| `pyproject.toml` | PEP 639 metadata with `flit_core >=3.11,<5` |
| `scripts/check-licence.sh` | Local gate; the repo-wide script does not scan `examples/` |

Packaging facts verified in the working tree (2026-12-04):

- `.distignore` excludes `/examples`, so the WordPress plugin ZIP does not
  ship the bridge.
- `.gitattributes` marks `/examples/` `export-ignore`, so GitHub source ZIPs
  exclude it as well.
- `lib/laravel-adapter` is the precedent: proprietary, visible in the public
  repository, and export-ignored. Visibility does not grant a licence.

`bin/check-license-boundary.sh` scans `includes/`, `lib/core/src`,
`lib/forms-core/src`, `addons/pro/includes`, `addons/canvas`,
`lib/laravel-adapter`, `docker/laravel/app-skeleton`, `plugins/*` and
`packages/*`. It does **not** scan `examples/`, so a proprietary app under
`examples/` must be marked by its author; CI will not catch an unmarked tree.

**Consequence:** the bridge app is marked `LicenseRef-Proprietary` explicitly,
contains no GPL code, and does not add a licence-key check. The Frappe
framework's MIT notice is retained for the framework itself; ERPNext is not a
linked dependency. `scripts/check-licence.sh` is the enforceable local gate
(required files, identifier agreement, PEP 639 keys, `flit_core >=3.11`,
`UNLICENSED` frontend, no foreign SPDX identifiers).

---

## 12. Open items (not verified here)

These are deliberate M0 checks, not assumptions:

1. The exact WordPress non-streaming chat contract (`POST /mcp-ai/v1/chat`
   with streaming disabled, or server-side consumption of the `/chat-client`
   SSE stream).
2. The exact export list and prop names of the kit's components used by the
   bridge (Storybook/source inspection on the pinned version).
3. Whether the target Frappe version supports `@frappe.whitelist(methods=[…])`
   and the `cron` scheduler key as documented.
4. Whether a Laravel machine token can call the chat/test routes with the
   minimal scope set, or whether a dedicated bridge user's personal token is
   required.
5. The chosen ERPNext MCP server's tool schema, write coverage, and whether it
   honours DocType permissions for its API user.
6. Whether the target site's CSP allows the bundle and blocks inline scripts;
   the design avoids inline boot JSON, but the site policy still needs a check.
