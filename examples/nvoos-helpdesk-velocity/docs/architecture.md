# Architecture

## Runtime shape

```mermaid
flowchart TB
    B[Browser SPA<br/>ES modules, strict CSP] -->|same-origin fetch| N[Velocity app<br/>Node.js single process]
    N --> S[Static assets<br/>dist/ or src/client]
    N --> A[/api/v1/*<br/>auth · tickets · KB · admin/]
    A --> D[(data/store.json<br/>atomic writes)]
    A --> U[(data/uploads/<br/>type-sniffed)]
    A --> R[Reports<br/>in-memory aggregation]
    A --> W[Webhook worker<br/>HMAC + retry]
    W -->|HTTPS| X[Operator endpoint]
    A -->|optional| L[OpenAI-compatible<br/>drafting API]
```

One origin, one process, one data directory. There is no CORS surface, no
separate build server, no runtime npm dependency and no external database.

## Module map

| Path | Responsibility |
|---|---|
| `server.js` | Velocity default entry; imports `scripts/serve.mjs` |
| `scripts/serve.mjs` | Loads config, opens the store, wires the HTTP server, graceful shutdown |
| `scripts/build.mjs` | Copies `src/client` → `dist`; stamps `build-info.json` |
| `scripts/smoke.mjs` | Hermetic HTTP smoke (fresh + demo workspace) |
| `src/server/config.mjs` | Environment parsing and defaults |
| `src/server/util.mjs` | ApiError, cookies, JSON body limits, CSV escaping, rate limiter, IDs |
| `src/server/auth.mjs` | scrypt passwords, opaque sessions, CSRF, roles, pruning |
| `src/server/store.mjs` | State shape, load/normalize, coalesced atomic persistence |
| `src/server/sla.mjs` | Timezone/DST helpers, business calendars, pause/resume, evaluation |
| `src/server/domain.mjs` | Validation, ticket lifecycle, assignment, serialization, KB access, audit/events |
| `src/server/routes.mjs` | Auth, meta, tickets, messages, uploads, public KB reads |
| `src/server/routes-settings.mjs` | Views, saved replies, SLA, rules, users, teams, audit, outbox, reports, profile |
| `src/server/reports.mjs` | KPI and series aggregation |
| `src/server/webhooks.mjs` | Signed delivery with exponential backoff |
| `src/server/ai.mjs` | Optional drafting; public transcript only |
| `src/server/seed.mjs` | Fictional demo workspace |
| `src/server/app.mjs` | Route matching, security headers, CSRF/Origin, static serving, error envelope |
| `src/client/app.js` | Boot, shell, hash router, shortcuts |
| `src/client/views/*` | Login/setup, inbox, ticket, portal, KB, dashboard, settings |
| `src/client/lib/*` | API, DOM primitives, safe markdown, session state |

## Request lifecycle

1. **Static or API?** `/api/*` goes to the router; everything else is served
   from the client directory with ETag revalidation.
2. **Security headers** are applied to every response: `nosniff`,
   `X-Frame-Options: DENY`, restrictive `Permissions-Policy`,
   `Cross-Origin-Resource-Policy: same-origin`, and a strict CSP on HTML.
3. **Origin check** on every mutating request. A browser `Origin` must equal
   the request host (or `NVOOS_HELPDESK_BASE_URL` when behind a proxy).
4. **Session resolution** from the HttpOnly cookie (`id.token`); only the
   SHA-256 of the token is stored. Expired sessions are pruned.
5. **CSRF** on writes: a session-bound token must match `X-CSRF-Token`.
   Pre-auth login/setup uses a double-submit cookie issued by `/bootstrap`.
6. **Body parsing** only for `application/json`, capped at 1 MB.
7. **Route handler** performs validation, authorization, domain mutation,
   audit, and event enqueue. All responses use a stable envelope.
8. **Persistence** is coalesced for ~120 ms, written to a temp file, fsynced,
   then renamed. A corrupt store fails closed at boot.

## Client

- Hash routing (`#/inbox`, `#/tickets/T-1042`, `#/portal`, `#/kb/:slug`,
  `#/dashboard`, `#/settings`). Deep links work without server rewrites.
- No framework and no runtime dependencies. A small `h()` helper builds DOM;
  user-authored text is inserted with `textContent`, except the escaped
  markdown renderer.
- The markdown subset escapes the entire input before emitting a fixed set of
  tags. Raw HTML is never accepted.
- CSP is strict (`script-src 'self'`, `style-src 'self'`, no inline styles).
  Charts are SVG with presentation attributes; progress bars are native
  `<progress>` elements.
- Accessibility: skip link, landmarks, labelled controls, focus-visible
  outlines, native `<dialog>` focus handling, `aria-live` toasts, keyboard
  triage (`j`/`k`, `Enter`, `x`), and a shortcuts dialog (`?`).
- Polling (30 s) refreshes the ticket conversation and SLA clocks without a
  websocket; it stops when the route changes or the tab is hidden.

## Persistence and concurrency

The store is a plain object persisted as JSON. Mutations are synchronous
in-memory operations, so Node's single thread provides atomicity within the
process. Persistence is serialized and coalesced; a crash can lose at most the
last ~120 ms of writes, never a partially written file.

**Run exactly one process per data directory.** PM2 cluster mode or multiple
Velocity instances must not share `data/`. Attachments are written before the
message reference; orphaned uploads are harmless and can be reaped by a
scheduled job.

## Scale path

| Pressure | Change |
|---|---|
| Larger ticket volume | Replace `store.mjs` with SQLite (`node:sqlite`) or Postgres; the domain layer already works on plain objects |
| Many concurrent agents | Add real-time transport (SSE/WebSocket) and optimistic collision detection |
| Horizontal scale | Move sessions and rate limits to Redis; run a single writer or use row-level locking |
| Email volume | Add an inbound IMAP/webhook adapter that creates tickets and appends messages idempotently by `Message-ID` |
| Multi-brand | Add a `tenantId` to every entity and scope every query; one deployment per tenant is the safer first step |
| Heavy reporting | Materialize daily aggregates; keep the wall-clock vs business-hours distinction explicit |

## Why not a Frappe port?

Frappe Helpdesk is a Python application on the Frappe Framework, backed by
MariaDB and Redis. Cloudways Velocity runs a managed Node.js process behind
nginx/PM2. Packaging the Frappe stack would require a different host class
(Docker/VM), not a Velocity app. This project therefore reimplements the
product contract — tickets, portals, SLAs, routing, knowledge, macros — on the
runtime the example targets. See [standards.md](standards.md) for the
feature-to-standard mapping and [../NOTICE](../NOTICE) for the licensing
boundary.
