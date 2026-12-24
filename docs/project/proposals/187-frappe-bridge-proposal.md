# Proposal 187 — Frappe Bridge: a Frappe-native client and admin surface for NV oOS

**Status:** 📝 Draft — source implemented (M0–M5) on 2026-12-04; bench/live validation pending. See the implementation record in the plan.
**Date:** 2026-12-04
**Relates to:** Proposal 171 (a bridge is a protocol boundary, not a system of record) · 159 (machine principals and token scopes) · 149 §21 (tenant selection is a selector, never a grant) · 090 (Laravel adapter) · 015 (read-only profile / tool gating) · 041/066 (MCP Apps, Remote Sites, handshake hardening) · 171 §2 (bridge doctrine) · Skills: `mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-spa-ui`, `mcp-ai-wpoos-spa-rest-contract`, `mcp-ai-wpoos-gateway-ops`
**Author:** NV oOS coding agent (Zed)
**Research companion:** [`187-frappe-bridge-research.md`](./187-frappe-bridge-research.md)
**Implementation plan:** [`187-frappe-bridge-implementation-plan.md`](./187-frappe-bridge-implementation-plan.md)

---

## 0. Decision record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **The Frappe app is a client bridge, not a second backend.** NV oOS remains the system of record for assistants, tools, workflows and estates. Frappe owns only its own settings, health and audit records. | No DocType mirrors of NV oOS entities. No sync engine. No conflict resolution. The "weekend bridge" scope survives review. |
| D-2 | **The NV oOS credential never reaches the browser.** The React SPA calls same-origin Frappe methods; the Python `NvoosClient` calls NV oOS. | CORS stays closed, the credential is stored as a Frappe `Password` field, and the bundle/boot payload contains no secret. |
| D-3 | **The bridge is one deployable Frappe app** (`nvoos_bridge`), with the React source in `frontend/` and the build output in `public/nvoos_bridge/`. | It installs with `bench install-app`, serves `/nvoos` from `www/`, and needs Node only at build time. |
| D-4 | **UI kit: `@rtcamp/frappe-ui-react` pinned to `1.3.0`**, React 19.2.4, Tailwind 4, Node 24 at build time. | Exact pin, `resolve.dedupe` for React, theme import + `@source` per the kit README, and a small `src/ui/` seam so a future replacement is contained. |
| D-5 | **Discovery-first rendering.** The SPA calls `/features` on boot, caches it, and renders only keys whose manifest value is `true`. | Base-only WordPress installs, Laravel estates and connected products degrade without hard-coded assumptions. `endpoint_gaps` must be `[]` for a healthy target. |
| D-6 | **One target per bridge site.** A WordPress site or a Laravel estate, not both. | `X-Tenant-Id` is read from Settings, never from the browser. Multi-target is a future `Target` DocType with its own review. |
| D-7 | **Auth v1 is bridge identity, not user identity.** A single assistant-scoped credential (WP) or a dedicated bridge/service token (Laravel) authenticates the bridge. | Every permitted Frappe user shares the bridge's upstream identity in v1. Per-user upstream tokens are Phase 3 and require a mapping DocType. |
| D-8 | **Non-streaming turns in v1.** Laravel uses `POST /api/v1/assistants/{assistant}/test`; WordPress uses a non-streaming `POST /chat` if available, otherwise the Python client consumes the `/chat-client` SSE server-side and returns the final reply. | A Frappe worker is held for one turn, not for a browser-held stream. Streaming is Phase 3 with a token broker or job model. |
| D-9 | **ERPNext MCP is attached to NV oOS, not to the bridge.** | Configuration is a Remote Site / MCP App in NV oOS. The bridge changes only if the chosen server needs a vendor connection type (e.g. `Authorization: token key:secret`). |
| D-10 | **Admin and backend surfaces are in scope.** Settings, Health, Audit, roles, Test Connection, cache controls and scheduled checks ship in v1. | A Frappe app without an admin surface is an unconfigurable deployment. §3.4 is the contract. |
| D-11 | **Every state-changing whitelisted method declares `methods=["POST"]`.** | Frappe only runs CSRF checks on unsafe verbs; a bare whitelist accepts GET. This closes the CVE-2026-63654 class rather than inheriting it. |
| D-12 | **No `allow_guest` endpoint exists in the bridge.** | The bridge is an internal/portal surface. Authentication is a Frappe session; authorization is a role plus `frappe.only_for()`. Rate limits still apply per user. |
| D-13 | **The audit record stores tool slugs and outcomes, not message content.** | `Nvoos Bridge Audit` carries user, action, backend, assistant, tool names, status, latency and a request id. Content capture is opt-in and off by default. |
| D-14 | **The repo folder is `examples/nvoos-frappe-bridge/`; the bench app is `nvoos_bridge`.** No `-velocity` suffix. | The suffix is reserved for Node/static Velocity deployables; a Frappe bench app cannot run on Velocity. |
| D-15 | **Proposal number 187** — the highest existing entry is 186. | Verified by directory listing on 2026-12-04. |
| D-16 | **Accepted 2026-12-04.** The bridge app is proprietary, source-available to licensees. It is a separate program over HTTP, contains no GPL code, and does not embed a licence check in v1. | §6. Explicit `LicenseRef-Proprietary` marking; entitlement is sold through NV oOS Pro/Complete, not a second key. |

### 0.2 Owner decisions

| # | Question | Recommendation | Why it matters |
|---|---|---|---|
| OQ-1 | **Which runtime is the first acceptance target?** | **WordPress base+pro first**, Laravel second, with both contracts implemented behind `backend`. | WordPress is the larger installed base and the base+pro combination is the user's stated context; Laravel's non-streaming test endpoint is actually the cleaner second target. |
| OQ-2 | **One shared credential or per-user upstream tokens in v1?** | **One shared credential in v1.** Phase 3 adds a `Nvoos Bridge User Token` mapping. | Per-user tokens require a user-mapping lifecycle, rotation and audit that would double the MVP. The shared credential must be documented as such in the UI. |
| OQ-3 | **Role names** | `Nvoos Bridge User` (chat) and `Nvoos Bridge Manager` (settings, health, audit). System Manager always overrides. | Role records are created on install; DocType permissions reference them. |
| OQ-4 | **Audit content** | **Tool slugs + outcome only.** No prompts, replies or tool payloads. | Keeps the audit useful without turning the bridge into a transcript store. |
| OQ-5 | **Where the app lives** | `examples/nvoos-frappe-bridge/`, symlinked into a bench for dev; distribute as a normal Frappe app when stable. | Keeps the design review in this repo without forcing a monorepo release process. |
| OQ-6 | **ERPNext MCP server choice** | Time-box an evaluation of two read-only servers in M5; do not build one in v1. | Server maturity and auth schemes vary; the bridge must not depend on an unvetted tool surface. |
| OQ-7 | **Streaming in v1?** | **No.** Revisit with a token broker/job design once the non-streaming path is stable. | Frappe's WSGI stack makes browser-held SSE a worker-lifecycle problem, not a UI feature. |
| OQ-8 | **Bundle the bridge with NV oOS Complete/Pro or sell it as a standalone SKU?** | **Resolved 2026-12-04: bundle.** The bridge is a distribution channel, not the moat; a separate SKU adds a second entitlement system for a small app. | Pricing, support boundary and update channel. |

OQ-8 is closed. OQ-1–OQ-7 remain open; none of them blocks M0.

---

## 1. Problem statement

A Frappe/ERPNext shop that wants NV oOS has three bad options and one good one.

| Option | Outcome |
|---|---|
| Make Frappe the backend and mirror NV oOS data into DocTypes | Two systems of record, two permission models, permanent sync drift. This is the re-architecture, not a bridge. |
| Iframe the existing React console | Authentication, CSP and responsive layout all fight the host; the result does not look or feel Frappe-native. |
| Port the console into Frappe UI from scratch | Re-implements the contract client and loses the shared console's test coverage. |
| **Bridge: a Frappe-native client over the existing `/features` + chat contracts** | One small app, one credential, no data duplication, and the UI uses the host's design language. |

> **Thesis.** A bridge is a protocol boundary. Its durable asset is the
> contract it speaks, not the data it stores. Frappe should own the session,
> the settings, the health record and the audit trail; NV oOS should own the
> assistants, tools, workflows and tenants; ERPNext should own its business
> records through the MCP server attached to NV oOS. Sharing storage is how a
> bridge becomes a second backend.

---

## 2. Scope

### 2.1 In scope (v1)

- A Frappe app (`nvoos_bridge`) installable on Frappe v15+ with a React SPA at
  `/nvoos`.
- Chat with one configured assistant, non-streaming, with tool-call badges and
  cost/latency reporting.
- Manifest discovery (`/features`) and graceful rendering for WordPress
  base+pro and Laravel targets.
- Admin surface: Settings, Health, Audit, roles, Test Connection, cache clear.
- Backend surface: `NvoosClient`, whitelisted API, scheduler tasks, redaction,
  rate limits, typed errors.
- Optional ERPNext MCP activation through NV oOS (configuration only).

### 2.2 Out of scope (v1)

- Mirroring NV oOS entities into DocTypes; offline mode; two-way sync.
- Managing assistants, tools, workflows or estates from Frappe.
- Streaming responses to the browser.
- Guest/public access or anonymous chat.
- Multi-target routing and per-user upstream identity.
- Deployment on Cloudways Velocity.
- Replacing or porting the NV oOS console; porting Pro toolkits into Frappe.
- Storing chat transcripts in Frappe (NV oOS owns them).

---

## 3. Architecture

### 3.1 Component view

```text
Browser (React 19 + @rtcamp/frappe-ui-react 1.3.0)
  │  same-origin /api/method/nvoos_bridge.api.*
  │  session cookie + X-Frappe-CSRF-Token
  ▼
Frappe site (nvoos_bridge)
  ├── www/nvoos.html + www/nvoos.py        page shell (no inline secrets)
  ├── api.py                               whitelisted, role-gated, POST-only writes
  ├── nvoos/client.py                      NvoosClient (the only NV oOS code)
  ├── nvoos/tasks.py                       features refresh + health check
  ├── Desk: Settings / Health / Audit       admin surface
  └── public/nvoos_bridge/                 Vite build output (generated)
  │
  │  bearer credential + optional X-Tenant-Id
  ▼
NV oOS (WordPress base+pro or Laravel)
  └── /features, /assistants, chat turn
  │
  │  MCP Streamable HTTP (optional)
  ▼
ERPNext MCP server  ──token auth──►  ERPNext / MariaDB
```

### 3.2 Trust boundaries

1. **Browser → Frappe.** Same-origin session; CSRF for POST; role checks on
   every method. The browser is untrusted.
2. **Frappe → NV oOS.** Server-to-server bearer credential from Settings,
   decrypted only inside `NvoosClient`. This is the only place a secret exists
   in clear text.
3. **NV oOS → ERPNext MCP.** Governed by NV oOS's existing Remote Site/MCP App
   and machine-principal rules (Proposal 159). The bridge is not a party.

### 3.3 Compatibility matrix

| Component | WordPress base+pro | Laravel runtime | Bridge behaviour |
|---|---|---|---|
| Discovery | `GET /wp-json/mcp-ai/v1/features` → `backend: wordpress`, `contract: mcp-ai/v1` | `GET /api/v1/features` → `backend: laravel`, `contract: mcp-ai/v1` | Render only `true` keys; show `endpoint_gaps` in Health. |
| Assistants | `GET /mcp-ai/v1/assistants` if the credential permits; otherwise the configured `assistant_id` is the only choice | `GET /api/v1/assistants` with `estate:assistants.list` (machine token) | Selector appears only when more than one assistant is returned. |
| Chat turn | `POST /mcp-ai/v1/chat` (non-streaming; exact flag verified in M0) or server-side `/chat-client` SSE | `POST /api/v1/assistants/{id}/test` `{message}` → `{success, data:{reply, tool_calls, latency_ms, cost}}` | One non-streaming turn; tool slugs rendered as badges. |
| Pro features | Keys report `not-installed` when Pro is absent; `toolkit-shaped` keys have no route | Entitlement gates per route | No hard-coded Pro assumptions. |
| Tenancy | One site = one tenant; no header | `X-Tenant-Id` from Settings; selector-only | A bridge site targets exactly one WP site or one estate. |
| Auth error | `401`/`403` | `401`/`403`/`409 tenant_required` | Mapped to human messages, never a raw upstream body. |

### 3.4 Admin and backend functionality — yes

The question “would it also include admin/backend functionality?” is yes, by
construction: a Frappe app is half admin surface, and the bridge needs one to be
operable.

**Admin surfaces (Desk):**

| Surface | Kind | Gate | Purpose |
|---|---|---|---|
| `Nvoos Bridge Settings` | Single DocType form | System Manager, Nvoos Bridge Manager | Target backend, base URL, assistant id, tenant id (Laravel), credential (`Password`), TLS/timeout/limits, enabled, audit toggle |
| `Nvoos Bridge Health` | Single DocType (read-only form) | Manager read; server write | Last check, status (`ok`/`degraded`/`down`), latency, manifest counts, gaps, credential expiry |
| `Nvoos Bridge Audit` | List + form (read-only) | Manager read; server-only create | Append-only events: user, action, backend, assistant, tool slugs, status, latency, request id |
| Test Connection | Settings/Health action | Manager | Calls `/features`, updates Health, invalidates cache |
| Clear cache | Settings action | Manager | Clears `features` and `assistants` cache keys |
| Roles | Frappe Role records | System Manager | `Nvoos Bridge User`, `Nvoos Bridge Manager` |
| Scheduled jobs | `scheduler_events` | System | Hourly features refresh; 15-minute health check; daily audit retention (Phase 3) |

**Backend surfaces (Python):**

| Surface | Responsibility |
|---|---|
| `NvoosClient` | Base URL, bearer credential, optional `X-Tenant-Id`, timeouts, JSON validation, error mapping, response-size cap |
| `api.py` | `boot`, `features`, `assistants`, `chat`, `health`, `clear_cache`; role checks; POST-only writes; rate limits |
| Cache | `features` (300 s), `assistants` (300 s), health snapshot; keys are site-scoped by Frappe |
| Audit writer | One `ignore_permissions=True` insert, redacted, never blocking the turn |
| Redaction | Recursive keys containing `token`, `secret`, `password`, `credential`, `authorization` |
| Tasks | `refresh_features`, `check_health`, `prune_audit` (Phase 3) |

**What the backend deliberately does not do:** persist conversations, mirror
assistants/tools, proxy arbitrary URLs, accept user-supplied target URLs, or
hold a streaming connection open to the browser.

---

## 4. Contract

### 4.1 Bridge API (server-side, same-origin)

| Method | Verb | Gate | Upstream |
|---|---|---|---|
| `boot` | GET | authenticated user | none; returns `user`, `csrf_token`, `backend`, `enabled`, `roles` |
| `features` | GET | User/Manager | `GET /features` (cached) |
| `assistants` | GET | User/Manager | `GET /assistants` (cached; optional) |
| `chat` | POST | User/Manager + rate limit | runtime-specific non-streaming turn |
| `health` | GET | Manager | cached health snapshot + live `/features` |
| `test_connection` | POST | Manager | `/features` + optional assistants |
| `clear_cache` | POST | Manager | deletes cache keys |

No method accepts a URL, a credential, a tenant id, or an assistant id from the
browser when Settings already defines it. `chat` accepts only a message string
(and an assistant id only when the selector is enabled and the id is in the
cached list).

### 4.2 Upstream notes that must be encoded in `NvoosClient`

- **Laravel test turn** returns `{success, data:{reply, tool_calls, latency_ms,
  cost}}`; `data.reply` can be `null` when the provider returns no text.
- **WordPress** advertises `rest.chat`, `rest.tools`, `rest.sse`, `rest.mcp` in
  the assistants index; a non-streaming chat flag is verified in M0. If absent,
  the Python client consumes the `/chat-client` SSE frames server-side and
  returns the final text.
- **Envelopes differ by runtime and endpoint.** The bridge normalises to one
  `ChatResult` and one `BridgeError`; React never sees a raw upstream shape.
- **`/features` is authoritative.** A key that is `false` hides its UI; a key
  that is `toolkit-shaped` has no route to call.
- **No retries on 401/403/429 or a timeout.** A retry on a non-idempotent chat
  turn can double-charge a provider.

### 4.3 Response shapes (bridge-owned)

```json
// success
{ "success": true, "data": { "reply": "…", "tool_calls": ["web_search"],
  "iterations": 2, "latency_ms": 1840, "cost": { "total": 0.0021 } } }

// failure
{ "success": false, "error": { "code": "rate_limited",
  "message": "Too many requests. Try again in 30 seconds.",
  "request_id": "…", "retry_after": 30 } }
```

---

## 5. Security model

| Control | Rule | Enforcement |
|---|---|---|
| Authentication | Frappe session; no guest access | `@frappe.whitelist(methods=[…])`; `allow_guest` never set |
| Authorization | Role + per-method check | `frappe.only_for(("Nvoos Bridge User", "Nvoos Bridge Manager"))`; admin methods Manager/System Manager |
| CSRF | POST-only state changes; token header | `methods=["POST"]`; React sends `X-Frappe-CSRF-Token` |
| Secret storage | Credential is a `Password` field; decrypt at use | `get_password` inside `NvoosClient`; never `get_single_value` for the secret |
| Secret exposure | No credential in boot, bundle, logs, errors, audit | Redaction helper + tests; response bodies truncated and redacted |
| SSRF | Target URL is admin-only; no user-supplied URLs | HTTPS required except `developer_mode`; optional private-range denial; host resolved once if a deny-list is enabled |
| Tenancy | One target; `X-Tenant-Id` from Settings only | OWASP multi-tenant rule: selector, not grant; 404 for foreign objects comes from NV oOS |
| Rate limiting | Per user and per endpoint | `frappe.rate_limiter` (or a cache counter if the decorator's key shape does not fit) |
| Audit | Append-only; no content by default | DocType permissions (no write/delete for any role) + one server-side insert |
| MCP | No token passthrough; audience validation | NV oOS owns the MCP credential; the bridge never sees it |
| Supply chain | Exact kit pin; lockfile; audit | `@rtcamp/frappe-ui-react@1.3.0`, `npm audit`, CI on Node 24 |
| CSP | No inline boot JSON | Boot is fetched via `api.boot`; the page only includes the hashed module |

---

## 6. Licensing

### 6.1 Decision

**Approved 2026-12-04.** The bridge app is **proprietary, source-available
to licensees**:

- App code (Python, TypeScript/React, DocTypes, templates) carries
  `SPDX-License-Identifier: LicenseRef-Proprietary`; `package.json` uses
  `"license": "UNLICENSED"`; `pyproject.toml` declares a proprietary licence;
  a `LICENSE.txt` scopes the subtree.
- It contains no GPL code. It talks to the GPL WordPress plugin over HTTP at
  arm's length and to the Laravel runtime over HTTP; neither is linked or
  embedded. Frappe Framework is MIT; ERPNext is GPL-3.0 but is not linked —
  the bridge reaches it only through an MCP server attached to NV oOS.
- The proposal, research and plan documents remain under the repository's
  documentation licence; they are not product code.

### 6.2 Why proprietary is defensible

| Question | Answer |
|---|---|
| Does the bridge derive from GPL plugin code? | No. It is a separate Frappe app; it consumes `/features`, assistants and chat over HTTP. No imports, no copied GPL source. |
| Does Frappe's MIT licence force openness? | No. MIT permits proprietary downstream apps; the framework's own MIT notice stays intact. |
| Does ERPNext's GPL force openness? | Not for this app: the bridge does not import or link ERPNext. ERPNext is reached by NV oOS's MCP client, and the MCP server is a separate process. |
| Can customers read the Python source? | Yes — Python on a bench is readable. "Proprietary" is a licence, not obfuscation. If source secrecy is required, host the bridge as a managed service. |

### 6.3 What not to do

- Do not copy code from `includes/` (GPL) into the app. Use the HTTP contract.
- Do not add MIT/GPL headers to the app tree. `bin/check-license-boundary.sh`
  does not scan `examples/`, so this is an author responsibility (the
  conclusion of the `examples/` proprietary-licensing research, Proposal 072).
- Do not put a licence-key check inside the bridge in v1. Gate value at the
  NV oOS entitlement layer (Pro/Complete), or sell the bridge as part of that
  subscription. A second licence system is attack surface and support cost.

### 6.4 Distribution

- Private repository or customer tarball; `bench get-app` from a private
  remote.
- One EULA covering the app, the update channel and the support boundary.
- External contributions require a DCO/CLA, or the tree stays closed.
- The repository excludes `/examples` from the WordPress plugin ZIP
  (`.distignore`) and from `git archive` (`.gitattributes`), so the
  proprietary app cannot leak into a GPL release artifact.
- The repository is public today; visibility does not grant a licence. If
  source confidentiality is required, move the app to a private repository
  before implementation.

### 6.5 Marking committed in this repository

The foundation is committed under `examples/nvoos-frappe-bridge/`:

| Artefact | Purpose |
|---|---|
| `LICENSE.txt` | Human-facing proprietary licence record |
| `LICENSES/LicenseRef-Proprietary.txt` | REUSE 2.0 canonical licence text |
| `.reuse/dep5` | Covers files that cannot carry an SPDX header |
| `NOTICE.md` | Third-party licences and the GPL boundary |
| `pyproject.toml` | PEP 639 `license = "LicenseRef-Proprietary"` + `license-files` |
| `scripts/check-licence.sh` | Local gate, because the repo-wide script does not scan `examples/` |

The gate is part of G1 and G6; a release without a green run is not a
release. The `pyproject.toml` uses `flit_core >=3.11`, because a string
`license` value and `license-files` are not supported by the `<4` constraint
used in some Frappe apps.

---

## 7. Standards applied

| Standard / source | Rule | Where |
|---|---|---|
| Frappe framework docs (app anatomy, REST, permissions) | `bench new-app`, `www/` pages, `public/` assets, token auth, DocType roles | §3, plan M1–M2 |
| Frappe CSRF/whitelist guidance + CVE-2026-63654 class | State-changing whitelisted methods must be POST and role-checked | D-11, §5 |
| OWASP Multi-Tenant Security Cheat Sheet | Tenant id is a selector; 404 over 403; tenant-keyed caches; audit denials | D-6, §5 |
| MCP Streamable HTTP / Authorization (2025-06-18) | Origin validation, session semantics, bearer tokens, audience, no passthrough | §3.3, ERPNext MCP section |
| Frappe UI React prerequisites | Node 24, Tailwind 4, theme import + `@source`, React 19 | D-4, plan M4 |
| Proposal 171 bridge doctrine | Share the contract, never the storage | D-1 |
| Proposal 159 machine principals | Scoped, expiring, rotatable credentials | Laravel target, §5 |

---

## 8. Delivery summary

| Phase | Deliverable | Estimate |
|---|---|---|
| M0 | Contract verification, fixture server, kit export audit, CSP/Frappe version check | 2 days |
| M1 | App skeleton, Settings/Health/Audit DocTypes, roles, hooks | 3 days |
| M2 | `NvoosClient` + whitelisted API + tests | 4 days |
| M3 | Admin surfaces (Test Connection, health, cache, scheduler, audit) | 3 days |
| M4 | React SPA (chat, assistant selector, manifest gating, a11y) | 6 days |
| M5 | ERPNext MCP activation + auth-mapping note | 2–4 days |
| M6 | Hardening, docs, packaging, rollback rehearsal | 3 days |
| **Total** | | **23–25 days (range 19–30)** |

MVP (M0–M4) is **18 days**, range 15–22. The implementation plan is the
authoritative breakdown with gates and acceptance criteria.

---

## 9. Success metrics

1. A new bench can install the app and send a first chat turn in **≤ 10
   minutes**, following the README.
2. Bridge overhead (Frappe API + client framing, excluding provider time) is
   **≤ 150 ms p95**.
3. **Zero secret exposure**: tests prove the credential is absent from boot,
   chat responses, errors, logs and audit rows.
4. **Manifest parity**: the rendered feature set equals the `true` keys of
   `/features`; `endpoint_gaps` is `[]` for a healthy target.
5. **Role isolation**: a `Nvoos Bridge User` cannot read Settings, Health or
   Audit, and cannot call an admin method directly.
6. **CSRF/POST**: a GET to any state-changing method is rejected; a POST
   without the CSRF token is rejected.
7. **Tenant isolation** (Laravel): a browser-supplied `X-Tenant-Id` is ignored;
   the configured estate is the only one reached.
8. **Admin operability**: a manager can rotate the credential, see Health move
   to `ok`, and find the change in the audit trail.

---

## 10. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| WordPress non-streaming chat shape differs from the assumption | Medium | Medium | M0 fixture capture before M2; fallback is server-side SSE consumption |
| `@rtcamp/frappe-ui-react` is young and changes | Medium | Medium | Exact pin + lockfile; kit imports isolated in `src/ui/`; Storybook/source check in M0 |
| Duplicate React in the bundle | Medium | Low | `resolve.dedupe`, package-manager override, bundle assertion |
| Node 24 requirement conflicts with CI | Low | Medium | Pin CI image; document the build prerequisite |
| Target site CSP blocks the bundle | Low | Medium | Boot via API, no inline data; CSP check in M0 |
| Frappe security drift / unpatched version | Medium | High | Pin a patched Frappe; `methods=["POST"]`; dependency review; upgrade runbook |
| ERPNext MCP is immature or write-heavy | High | Medium | Read-only server first; curated tool list; dedicated assistant; no bridge writes |
| Private-network ERPNext rejected by SSRF guard | Medium | Low | Public HTTPS endpoint or an explicit, documented allowlist exception |
| Shared credential blurs user identity | High | Medium | Documented in Settings/UI; per-user mapping is Phase 3 |
| Proprietary subtree left unmarked (repo default is GPL) | Medium | High | `LICENSE.txt` + SPDX/DEP-5 + `UNLICENSED` manifest; verified at G1/G6 |
| A licensee expects source secrecy | Medium | Medium | Source-available EULA; managed-service option documented in §6.4 |
| Scope creep into assistant/workflow management | High | High | D-1 and §2.2; any new DocType mirror requires a new proposal |

---

## 11. What “done” looks like

- `examples/nvoos-frappe-bridge/` contains the app source, the pinned
  `frontend/`, fixtures and a README with install, configure, rotate and
  troubleshooting steps.
- A dev bench installs it, a manager configures a target, a user chats, a tool
  call is visible, and Health reports the target as `ok`.
- The same app runs against a WordPress base+pro fixture and a Laravel fixture.
- ERPNext MCP is documented as an NV oOS-side attachment, with the exact auth
  mapping and a read-only starting set.
- The security checklist in the implementation plan is fully checked, with the
  evidence linked from the plan.

---

## Appendix A — Repository layout

```text
examples/nvoos-frappe-bridge/          # == apps/nvoos_bridge on a bench
├── README.md
├── pyproject.toml
├── nvoos_bridge/                      # Python package root
│   ├── hooks.py
│   ├── modules.txt
│   ├── patches.txt
│   ├── api.py
│   ├── nvoos/
│   │   ├── __init__.py
│   │   ├── client.py                  # NvoosClient
│   │   ├── errors.py                  # BridgeError + mapping
│   │   ├── redact.py
│   │   ├── audit.py
│   │   └── tasks.py
│   ├── nvoos_bridge/                  # default module
│   │   └── doctype/
│   │       ├── nvoos_bridge_settings/
│   │       ├── nvoos_bridge_health/
│   │       └── nvoos_bridge_audit/
│   ├── public/nvoos_bridge/           # Vite build output (generated)
│   ├── templates/
│   └── www/
│       ├── nvoos.py
│       └── nvoos.html
└── frontend/                          # React source
    ├── package.json                   # kit pinned to 1.3.0
    ├── vite.config.ts
    ├── index.html
    └── src/
        ├── main.tsx
        ├── App.tsx
        ├── api.ts
        ├── ui/                        # kit seam
        └── chat/
```

## Appendix B — Settings DocType fields

| Field | Type | Notes |
|---|---|---|
| `enabled` | Check | Disables every API method except `boot` |
| `backend` | Select | `wordpress` \| `laravel` |
| `base_url` | Data | HTTPS; trailing slash stripped; no embedded credentials |
| `assistant_id` | Data/Int | Required; the default and fallback assistant |
| `tenant_id` | Data | Laravel only; sent as `X-Tenant-Id` |
| `credential` | Password | Encrypted; decrypted only in `NvoosClient` |
| `verify_tls` | Check | Default on; off only in developer mode |
| `request_timeout` | Int | 3–120 seconds |
| `features_ttl` | Int | 60–3600 seconds |
| `max_message_chars` | Int | 1–32000 |
| `rate_limit_per_hour` | Int | Per user; 0 disables (manager only) |
| `audit_enabled` | Check | Default on |
| `audit_include_content` | Check | Default off; requires owner approval to enable |
| `credential_expires_on` | Date | Optional; Health warns when near |

## Appendix C — Health DocType fields

`last_checked_at`, `status`, `latency_ms`, `backend`, `contract`,
`endpoint_contract_version`, `endpoint_true`, `endpoint_false`, `gaps` (JSON),
`assistants_count`, `last_error` (redacted), `credential_expires_on`.

## Appendix D — Audit DocType fields

`timestamp`, `user`, `action`, `backend`, `assistant_id`, `tool_names` (JSON),
`outcome`, `http_status`, `duration_ms`, `request_id`, `detail` (redacted JSON).
