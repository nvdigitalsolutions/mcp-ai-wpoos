# V7 Scope — Console Surfaces Inside the Frappe Bridge (Proposal 187)

**Date:** 2026-12-04
**Status:** 🔎 Scope for approval — not scheduled.
**Parent:** [Bench & Live Validation Plan](./187-frappe-bridge-bench-validation-plan.md) §7 decision 1
**Companions:** [Proposal 187](./187-frappe-bridge-proposal.md) · [Implementation plan](./187-frappe-bridge-implementation-plan.md) · [Bench validation plan](./187-frappe-bridge-bench-validation-plan.md)

---

## 0. The question this answers

The bridge ships one page (`/nvoos`) with chat and three admin tabs. The
Complete Console ships 43 nav routes over the same NV oOS API. The question is
**not** "how do we port 43 routes" — most of them are editors, builders or write
flows that do not belong in a Frappe portal. The question is:

> Which console surfaces can be shown **read-only**, live, behind the existing
> roles — without breaking 187's "no DocType mirrors" rule?

This document classifies all 43 routes, defines the one architecture that makes
the read-only ones cheap and safe, and prices the work. Nothing here is
scheduled until it is approved.

---

## 1. Constraints that decide the answer

These come from Proposal 187 and are not renegotiable in V7:

1. **No DocType mirrors.** Upstream entities are never persisted locally. A
   surface reads live (with a short cache) and renders; it never syncs.
2. **Read-only.** No surface in V7 issues a mutating request. Approvals,
   workflow runs, settings writes, syncs and imports stay in the console or
   wp-admin.
3. **The credential never reaches the browser.** Every upstream call is made by
   the Python client; the SPA only calls same-origin Frappe methods.
4. **Two roles, no sprawl.** `Nvoos Bridge User` (chat + system overview) and
   `Nvoos Bridge Manager` (everything else). A third role is a decision, not a
   default.
5. **The upstream contract is untrusted input.** NV oOS responses are validated
   and projected, never forwarded (`API10:2023 — Unsafe Consumption of APIs`).

Anything that needs a write, an editor, or a long-lived local copy is out by
construction — which is most of the console.

---

## 2. Inventory — all 43 console routes

Tier is a statement about **fit**, not about effort: A and B are read-only and
safe behind the existing roles; C is read-only but its data is domain/customer
specific; D is an editor, builder or write flow and is out.

### Tier A — system overview (7)

| Console route | Surface | Why it fits | Est. |
|---|---|---|---|
| `/assistants` | Assistants | List + detail; provider/model/tools; no secrets | 0.5 d |
| `/tools` | Tools | Browse/search; schema inspector is the valuable part | 0.75 d |
| `/diagnostics` | Diagnostics | Health cards; the operator question "is it working?" | 1 d |
| `/operations` | Operations | Cron, DLQ and timeline **lists** (retry/remove deferred) | 1 d |
| `/pro-ops` | Pro Ops | Components, incidents, maintenance windows (read-only) | 1.5 d |
| `/orchestration-stats` | Orchestration | Agent inventory, roles, recent workflows | 1 d |
| `/analytics` | Analytics | Usage totals and trend; no exports in v1 | 1 d |

### Tier B — configuration inventory (8, redaction-sensitive)

| Console route | Surface | Why it needs care | Est. |
|---|---|---|---|
| `/token-manager` | Tokens | **Metadata only**: label, created, last used, prefix. Never the secret, never a full token | 0.75 d |
| `/connections` | Remote sites | Endpoint + status only; no headers, no credentials | 0.5 d |
| `/security-center` | Security posture | Score + finding titles; no payloads | 1 d |
| `/schedule-manager` | Schedules | Next run, status; **no run-now** | 0.5 d |
| `/triggers` | Triggers | Config summary; no enable/disable | 0.5 d |
| `/slash-commands` | Slash commands | Name + description; no invoke | 0.5 d |
| `/chat-channels` | Channels | Provider + status; no message content | 0.5 d |
| `/toolkits` | Toolkits | Enablement state per toolkit; no toggles | 0.5 d |

### Tier C — domain data (10, per-client decision)

Read-only lists only. Whether they ship at all is a commercial decision: a
photography client does not need `/crm`, a CRM client does not need `/products`.

| Console route | Surface | Note |
|---|---|---|
| `/teams`, `/professions`, `/org-teams` | Org structure | Three lists, one presenter family |
| `/crm`, `/pm` | CRM / projects | List + detail read-only |
| `/paper-store` | Research records | Read-only |
| `/products`, `/content` | Catalogue / posts | List only; no edit |
| `/approvals` | Human-in-the-loop queue | **List only** — decision buttons are a write flow |
| `/dashboards` | Saved dashboards | Read-only render; no editing |

### Tier D — out of scope (16)

| Route(s) | Why not |
|---|---|
| `/media`, `/documents` | 2.8 MB / 1.7 MB canvas editors |
| `/knowledge-graph` | 600 KB graph island; its own product |
| `/docs` | Docs hub is a separate surface |
| `/blueprints`, `/workflows` | Authoring + DAG builder (`@xyflow`) |
| `/gateway`, `/portability` | Key management and bundle import/export (writes) |
| `/settings` | Plugin settings are writes; the bridge has its own Settings |
| `/calendar`, `/fnb` | Booking writes |
| `/ecommerce`, `/ezuite`, `/shopify-sync`, `/flowhub` | Commerce syncs (writes) |
| `/media-ops` | Media pipeline actions |
| `/` | The console dashboard is a Console-URL launcher; `/nvoos` is the page |

**Count:** 7 + 8 + 10 + 16 = 41, plus `/` and `/chat` (already shipped) = 43. ✔

---

## 3. Architecture — one facade, not twenty endpoints

```mermaid
graph LR
    A["/nvoos SPA"] -->|"GET api/method/nvoos_bridge.api.surface<br/>name + params"| B["Surface facade"]
    B --> C["Surface registry<br/>(allowlist)"]
    C --> D["NvoosClient.get()<br/>GET only"]
    D --> E["NV oOS REST"]
    B --> F["Presenter<br/>(field allowlist)"]
    F --> A
    B --> G["frappe.cache<br/>site+user+surface"]
    B --> H["Rate limit<br/>per user, per surface"]
```

### 3.1 One whitelisted method

```python
@frappe.whitelist(methods=["GET"])
def surface(name: str, params: str | None = None) -> dict:
    """Read one console surface. `name` is a registry key, never a URL."""
```

Why one method and not twenty:

- **SSRF (API7:2023)** — the browser can only name a registered surface; it can
  never supply a path or host.
- **One place** for role checks, parameter clamping, byte caps, caching, rate
  limiting and redaction. Twenty methods would drift.
- **Function-level authorization (API5:2023)** — the registry assigns each
  surface a minimum role, and the test iterates the registry rather than
  remembering to test each method.

### 3.2 Surface descriptor

```python
SURFACES = {
    "assistants": Surface(
        path="/assistants",                 # fixed upstream path
        roles=USER_ROLES,                   # minimum role
        params={"search": "str?"},          # allowlist + types, clamped
        presenter=present_assistants,       # field allowlist
        cache_ttl=60,                       # seconds; 0 = never
        max_bytes=256_000,                  # hard cap on the upstream body
        audit=False,                        # True for Tier B
    ),
    "tokens": Surface(
        path="/tokens",
        roles=MANAGER_ROLES,
        params={"page": "int?"},
        presenter=present_tokens,           # drops every secret field
        cache_ttl=0,
        max_bytes=128_000,
        audit=True,
    ),
}
```

### 3.3 Presenter rule (API3:2023 — property-level authorization)

A presenter returns a **new dict with named keys**. It never spreads the upstream
object and never returns an upstream key it did not name. The contract is tested
by exact key-set equality, so a new upstream field cannot leak by default:

```python
def present_tokens(raw):
    return [
        {
            "label": t["label"],
            "prefix": t["prefix"],          # never the secret
            "created_at": t["created_at"],
            "last_used_at": t.get("last_used_at"),
        }
        for t in raw["tokens"]
    ]
```

Test: `set(response_keys) == EXPECTED_KEYS[surface]`. Adding a field is a
deliberate edit to the expectation, which is the point.

### 3.4 Caching, limits, audit

| Concern | Rule |
|---|---|
| Cache key | `nvoos_bridge:surface:{site}:{user}:{surface}:{sha1(params)}` — user included whenever the response is user-scoped |
| TTL | 60 s for system surfaces, 0 (never) for tokens/connections/security |
| Byte cap | `max_bytes` per surface; read with a hard limit and fail the surface (not the page) on exceed |
| Rate limit | Separate bucket from chat: `nvoos_bridge:read:{user}:{surface}:{window}` |
| Audit | Tier B reads write one row (`surface`, user, params hash) — never the payload |
| Upstream verbs | `GET` only; a unit test asserts the client exposes no mutating helper for surfaces |

### 3.5 Availability manifest

`boot()` already returns the session, roles and backend. It gains a `surfaces`
map so the SPA renders only what this site can serve — the same "endpoint map"
idea the console uses:

```json
{ "surfaces": { "assistants": true, "tokens": false, "analytics": true } }
```

A surface is `false` when its NV oOS endpoint key is absent from `/features`, or
when the site has the feature disabled. This reuses the manifest the bridge
already caches, so no new upstream call is introduced.

---

## 4. Standards mapping

| Standard | Where it bites | Control in V7 |
|---|---|---|
| [OWASP API1:2023 — BOLA](https://owasp.org/API-Security/editions/2023/en/0x11-t10/) | A user reading an object from another estate | Tenant comes only from Settings; presenter scopes by it; test with two estates |
| API3:2023 — property-level authz | Excessive data exposure (tokens, headers, emails) | Presenter allowlist + exact key-set test |
| API4:2023 — resource consumption | A surface that fans out or returns 10 MB | `max_bytes`, page caps, per-surface rate limit, no polling |
| API5:2023 — function-level authz | A User calling a Manager surface | Registry role + `frappe.only_for` + HTTP test per registry row |
| API7:2023 — SSRF | A surface that accepts a path/host | Registry key only; fixed upstream paths |
| API10:2023 — unsafe consumption | Trusting NV oOS JSON | Schema check before presenting; malformed payload → surface error |
| [Frappe roles](https://docs.frappe.io/framework/user/en/basics/users-and-permissions) | Role model | Two roles; registry declares the minimum; no DocType perms needed |
| [WCAG 2.2 SC 2.5.8](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) / 1.4.3 | New tables and icon buttons | 24×24 px targets, 4.5:1 text, axe per surface |
| [Playwright best practices](https://playwright.dev/docs/best-practices) | Surface tests | Role locators, web-first assertions, one trace on retry |

---

## 5. Work breakdown

### V7.0 — Facade and contracts (2 days)

- [ ] `Surface` dataclass + registry + `surface()` method + `boot().surfaces`.
- [ ] `NvoosClient.get()` with the same host/TLS validation as chat; no
      redirect to another host.
- [ ] Presenter convention + exact key-set test harness.
- [ ] Cache, byte cap, per-surface rate limit, audit row for Tier B.
- [ ] ADR: "why one facade" (this section) recorded in the app docs.

**Gate V7-G0:** the facade serves one fixture surface; unknown name → 404; a
mutating verb is impossible; the key-set test fails when a field is added.

### V7.1 — Tier A (6–7 days)

- [ ] Seven surfaces; four generic lists + three bespoke card layouts.
- [ ] Shared `SurfaceFrame` (title, loading, empty, error, retry, "as of").
- [ ] Playwright per surface: renders, error state, permission denied.
- [ ] axe per surface; target size and contrast checks.

**Gate V7-G1:** a Manager sees all seven on a live target; a User sees the
subset declared in the registry.

### V7.2 — Tier B (4–5 days)

- [ ] Eight surfaces, all list-shaped; every presenter drops secret fields.
- [ ] Redaction suite: seeded secrets must not appear in any response, page
      source, or network body for any Tier B surface.
- [ ] Audit rows for tokens/connections/security reads.

**Gate V7-G2:** the redaction suite is green with a deliberately planted secret
in the fixture.

### V7.3 — Tier C, per client (3–4 days **if** approved)

- [ ] Only the surfaces the client needs; no default bundle.
- [ ] Approval queue is a list; no decision buttons.

**Gate V7-G3:** the client signs off the surface list; the rest stay hidden by
the availability manifest.

### V7.4 — Hardening (2 days)

- [ ] BOLA test with two estates; registry-wide role test; byte-cap test;
      cache-isolation test (two users, one surface).
- [ ] Bundle budget: initial route +60 KB gzip, each surface ≤ 80 KB, total
      ≤ 500 KB (the console's 2.8 MB island is the cautionary tale).
- [ ] Keyboard-only pass; screen-reader labels on tables.

**Gate V7-G4:** all of §6 green; budget recorded.

**Total:** 14–20 days depending on Tier C.

---

## 6. V7 acceptance matrix

| ID | Check | Pass |
|---|---|---|
| S1 | Unknown surface name | 404, no upstream call |
| S2 | User calls a Manager surface | `PermissionError` (HTTP), no data |
| S3 | Two estates | Estate A never sees B's rows |
| S4 | Presenter key set | exact match per surface |
| S5 | Planted secret (token, header) | absent from every response and browser surface |
| S6 | 10 MB upstream body | surface fails cleanly at `max_bytes` |
| S7 | Upstream 500 / malformed JSON | mapped surface error, no upstream body |
| S8 | Rate limit | 429 + `retry_after`, other surfaces unaffected |
| S9 | Cache isolation | user A's cached response never served to B |
| S10 | Availability manifest | a disabled surface is absent from `boot()` |
| S11 | axe | 0 serious/critical per surface |
| S12 | Bundle | initial +60 KB, surface ≤ 80 KB, total ≤ 500 KB |

---

## 7. Risks

| Risk | Likelihood | Mitigation |
|---|---|---|
| Scope creep into writes ("just add retry") | High | V7 is read-only by definition; a write surface is a new proposal |
| Field leakage through a careless presenter | Medium | Exact key-set test; planted-secret suite |
| Upstream fan-out makes the Frappe worker the bottleneck | Medium | Per-surface cache + rate limit; no polling; measure in V7.4 |
| Cross-estate leakage | Low | Tenant from Settings only; S3 on every release |
| Bundle growth (the 2.8 MB lesson) | Medium | Budget gate in CI (S12) |
| Role sprawl | Medium | Two roles frozen for V7; a third needs sign-off |
| Tier C chooses itself | Medium | Explicit client sign-off (V7-G3) |

---

## 8. Recommendation

1. **Approve V7 for Tier A + B only** — 15 read-only surfaces, 12–14 days,
   behind the roles that already exist. That is the largest slice that is
   defensibly "the same product" rather than a second console.
2. **Treat Tier C as per-client configuration**, not a release milestone.
3. **Keep Tier D out**, and say so in the product docs so nobody asks for the
   media studio in a portal.
4. **Do V7 after the bench/live validation plan**, because V7's gates reuse its
   harness (seeded users, two estates, redaction sweep). Building V7 first would
   mean rebuilding the proof.

---

## 9. Explicit non-goals

- No write actions of any kind (approve, retry, run, sync, toggle, import).
- No editors or canvas surfaces.
- No local copies of upstream entities, no DocTypes beyond the three existing.
- No streaming in V7 (still non-streaming).
- No new credentials or tokens in the browser.
- No change to the chat surface's contract.
