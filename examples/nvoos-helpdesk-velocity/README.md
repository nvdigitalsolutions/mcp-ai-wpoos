# NV oOS Helpdesk — Velocity App

A self-contained support desk for **Cloudways Velocity**: agent inbox, customer
portal, business-hours SLAs, round-robin assignment, saved replies, a knowledge
base, CSAT, reports and an audit trail. Node.js, **zero runtime dependencies**,
one persistent data directory.

The product surface is modelled on [Frappe Helpdesk](https://github.com/frappe/helpdesk)
(agent/customer portals, configurable SLAs, assignment rules, knowledge base,
saved replies). This is an **independent implementation** — no Frappe code,
schemas or assets are included. Frappe Helpdesk itself runs on Python, the
Frappe Framework, MariaDB and Redis; Cloudways Velocity is a managed Node.js
runtime, so a direct fork is not deployable there. What is portable is the
*product contract*, and that is what this example implements.

> **One-way mirror.** The deployed repository
> `nvdigitalsolutions/nvoos-helpdesk-velocity` is assembled and force-pushed by
> `.github/workflows/sync-nvoos-helpdesk-velocity.yml`. Never commit to the
> mirror directly; open PRs against `examples/nvoos-helpdesk-velocity/` in the
> monorepo.

![Agent inbox](docs/screenshots/inbox.png)

## What it does

| Area | Capability |
|---|---|
| **Agent inbox** | Saved views, status/priority/assignee/SLA filters, search, bulk assign/status/tag, keyboard triage (`j`/`k`, `x`, `Enter`) |
| **Ticket detail** | Public replies, staff-only internal notes, attachments, activity timeline, merge, escalate, resolve/reopen |
| **SLA engine** | First-response and resolution targets per priority, IANA timezone, working weekdays, daily hours, lunch break, holidays, pause states, at-risk and breach detection |
| **Assignment** | Ordered rules on priority/category/channel/subject/tag; direct or round-robin team assignment |
| **Customer portal** | Self-service KB search before submitting, own ticket list, replies, satisfaction rating |
| **Knowledge base** | Categories, markdown articles, public / signed-in / staff-only access, drafts, archival, helpful votes, search |
| **Saved replies** | Shared or personal macros with `{{ticket.ref}}`, `{{requester.first_name}}` variables |
| **CSAT** | 1–5 rating with comment on resolved tickets; dashboard reports 4–5 share |
| **Reporting** | Created/resolved volume, open/breached/unassigned, FRT, MTTR, CSAT, SLA compliance, workload by agent, category/channel breakdowns |
| **Governance** | Admin-only users/teams/SLA/rules, full audit trail, HMAC-signed outbound webhooks, audited CSV export |
| **Security** | Server-side sessions, scrypt passwords, CSRF + Origin checks, role-scoped queries, strict CSP, type-sniffed uploads, rate limits |

Screens: [login](docs/screenshots/login.png) ·
[ticket](docs/screenshots/ticket.png) ·
[dashboard](docs/screenshots/dashboard.png) ·
[knowledge base](docs/screenshots/knowledge-base.png) ·
[article](docs/screenshots/article.png) ·
[SLA settings](docs/screenshots/settings-sla.png)

## Quick start

Requires Node.js **20.19+** (tested on 24).

```bash
cd examples/nvoos-helpdesk-velocity
npm run serve          # http://localhost:4190
```

`npm run serve` seeds a complete demo workspace on first boot. The seed is
disabled when `NODE_ENV=production` unless `NVOOS_HELPDESK_DEMO=1` is explicit.

### Demo accounts

| Role | Email | Password |
|---|---|---|
| Admin | `admin@demo.nvoos.local` | `demo-admin-123` |
| Agent | `maya@demo.nvoos.local` | `demo-agent-123` |
| Customer | `jordan@demo.nvoos.local` | `demo-customer-123` |

Demo credentials are **only** created when demo mode is on. For a real
workspace, set `NVOOS_HELPDESK_DEMO=0` (or `NODE_ENV=production`) and use the
first-run setup screen to create the administrator.

## Scripts

| Command | Purpose |
|---|---|
| `npm run serve` / `start` / `dev` | Boot the app (Velocity entry: `node server.js`) |
| `npm run build` | Copy `src/client` → `dist` and stamp `build-info.json` |
| `npm run lint` | `node --check` every JS module |
| `npm test` | 22 unit/integration tests (`node:test`) |
| `npm run smoke` | Hermetic HTTP smoke: fresh setup + seeded demo workspace |
| `npm audit` | Nothing to audit — the runtime has no dependencies |

## Architecture

```
Browser
  │  HTML/CSS/ES modules (no framework, strict CSP)
  ▼
Velocity app (Node, single process)
  ├── static: dist/ (or src/client when dist is absent)
  ├── /api/v1/*         auth, tickets, messages, KB, reports, admin
  ├── data/store.json   atomic, coalesced JSON persistence
  ├── data/uploads/     type-sniffed attachments (≤5 MB)
  ├── webhook worker    HMAC-SHA256 signed outbox, retry with backoff
  └── optional AI       OpenAI-compatible reply drafting (off by default)
```

- **No database server, no npm runtime packages.** The store is deliberately
  single-process; see [docs/architecture.md](docs/architecture.md) for the
  scale path.
- **One origin.** No CORS surface. Sessions are HttpOnly cookies; the CSRF
  token is bound to the session.
- **Business-hours SLA math is pure and tested**, including DST gaps/overlaps,
  holidays, lunch breaks and pause extensions. See
  [docs/sla-model.md](docs/sla-model.md).

Full detail: [architecture](docs/architecture.md) ·
[data model](docs/data-model.md) ·
[SLA model](docs/sla-model.md) ·
[security](docs/security.md) ·
[standards mapping](docs/standards.md) ·
[Velocity runbook](docs/velocity-setup.md).

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `PORT` | `4190` | Listen port (Velocity injects it) |
| `NODE_ENV` | `development` | `production` disables the demo seed and enables Secure cookies |
| `NVOOS_HELPDESK_DEMO` | `1` outside production, `0` in production | Seed demo data on an empty store |
| `NVOOS_HELPDESK_DATA_DIR` | `./data` | Persistent store + uploads |
| `NVOOS_HELPDESK_BASE_URL` | — | Public origin, used for cookie/origin decisions |
| `NVOOS_HELPDESK_TRUST_PROXY` | `0` | Trust `X-Forwarded-For` / `X-Forwarded-Proto` behind Velocity |
| `NVOOS_HELPDESK_SECURE_COOKIES` | `NODE_ENV=production` | Force Secure cookies |
| `NVOOS_HELPDESK_WEBHOOK_URL` | — | Outbound event receiver |
| `NVOOS_HELPDESK_WEBHOOK_SECRET` | — | HMAC-SHA256 signing secret (required with URL) |
| `NVOOS_HELPDESK_AI_BASE_URL` | — | OpenAI-compatible base URL (e.g. `https://api.openai.com/v1`) |
| `NVOOS_HELPDESK_AI_API_KEY` | — | Enables “Draft with AI” when set with base URL |
| `NVOOS_HELPDESK_AI_MODEL` | `gpt-4o-mini` | Drafting model |
| `NVOOS_HELPDESK_RETENTION_DAYS` | `730` | Documented retention policy shown in the UI |

Copy [`.env.example`](.env.example) for a local checklist. Velocity environment
values are set in the Cloudways panel.

## API

All routes are under `/api/v1` and return `{ data }` or
`{ error: { code, message, details?, requestId } }`.

| Group | Routes |
|---|---|
| Auth | `GET /bootstrap`, `POST /setup`, `POST /login`, `POST /logout`, `GET /me`, `GET /meta`, `PATCH /me`, `POST /me/password` |
| Tickets | `GET/POST /tickets`, `GET/PATCH /tickets/:ref`, `POST /tickets/:ref/messages`, `/resolve`, `/reopen`, `/escalate`, `/merge`, `/satisfaction`, `/ai/draft`, `POST /tickets/bulk`, `GET /tickets/export.csv` |
| Knowledge base | `GET /kb/categories`, `GET/POST /kb/articles`, `GET/PATCH/DELETE /kb/articles/:ref`, `GET /kb/suggest`, `POST /kb/articles/:id/vote` |
| Saved replies | `GET/POST /saved-replies`, `PATCH/DELETE /saved-replies/:id`, `GET /saved-replies/:id/render` |
| Views | `GET/POST /views`, `PATCH/DELETE /views/:id` |
| Admin | `/settings/sla`, `/settings/assignment-rules`, `/settings/users`, `/settings/teams`, `/settings/kb-categories`, `/settings/audit`, `/settings/outbox` |
| Reporting | `GET /reports/overview?range=7d\|30d\|90d` |
| Files | `POST /uploads` (base64 JSON), `GET /uploads/:id` |
| Health | `GET /api/health`, `GET /api/ready` |

Writes require `X-CSRF-Token` plus a same-origin `Origin`. Ticket references
accept `T-1042`, `1042` or the internal id.

## Data and backups

`NVOOS_HELPDESK_DATA_DIR` contains:

```
store.json     # users, sessions, tickets, messages, SLA records, audit, outbox
uploads/       # attachment bytes (random names; metadata in store.json)
```

Writes are atomic (`write temp → fsync → rename`) and coalesced. A corrupt
store **fails closed** rather than silently resetting. Back up the whole
directory before upgrades. Run exactly one Node process per data directory
(PM2 instances: **1**).

**Cloudways Velocity persistent storage (required).** Velocity deployments now
make the app tree match the Git repo exactly and delete files that are not in
the repo — which would delete `data/store.json` and `data/uploads/`. Set the
data directory (`data` by default, or the folder `NVOOS_HELPDESK_DATA_DIR`
points at) as the app's **persistent storage folder** in the Velocity
deployment settings before deploying. One folder per app; subfolders are
covered. See
[`docs/operations/deployment/velocity-persistent-storage.md`](../../docs/operations/deployment/velocity-persistent-storage.md).

## Deployment

Create a Cloudways **Node.js** app connected to
`nvdigitalsolutions/nvoos-helpdesk-velocity`:

| Setting | Value |
|---|---|
| Root directory | repo root |
| Entry file | `server.js` (default) |
| Build command | `npm run build` (no dependencies) |
| Node version | 22 LTS or newer |
| Environment | `NVOOS_HELPDESK_TRUST_PROXY=1`, `NVOOS_HELPDESK_BASE_URL=https://<host>` |
| Data directory | `data` inside the app root (default) or the folder in `NVOOS_HELPDESK_DATA_DIR` |
| Persistent storage folder | **Required:** the data directory (e.g. `data`) — set in Velocity deployment settings; deployments delete untracked files |

Health: `GET /api/health`; readiness: `GET /api/ready`. Full runbook:
[docs/velocity-setup.md](docs/velocity-setup.md).

## Design standards

The implementation follows ITIL-aligned incident handling, standard SLA
practice (response vs resolution targets, business calendars, pause states,
priority-based targets) and the feature norms of modern helpdesks. Security
controls map to OWASP ASVS-style requirements and NIST SP 800-63B password
guidance; the UI targets WCAG 2.2 AA. Sources and the exact mapping are in
[docs/standards.md](docs/standards.md).

## Verification

- `npm run lint` — syntax gate for every module.
- `npm test` — SLA math (DST, holidays, breaks, pauses, at-risk), store
  persistence/corruption, password/session/CSRF, and a full API flow including
  RBAC, internal-note hiding, reopen semantics, CSAT, KB, CSV and rate limits.
- `npm run smoke` — boots the real `server.js` twice (fresh + demo), exercises
  setup, tickets, replies, resolution, reports, KB, CSV and ETag caching.
- A Playwright pass (screenshots in `docs/screenshots/`) verifies login, inbox,
  ticket detail, internal notes, dashboard, KB and settings with zero browser
  console/page errors and no CSP violations.

## Limitations and roadmap

Deliberately out of v1: inbound email (IMAP) and outbound SMTP, live chat,
telephony, SSO/SAML, MFA, multi-brand, custom-field builder, real-time
websockets, and horizontal scaling. The JSON store and single-process model are
appropriate for a self-hosted desk in the thousands-of-tickets range; a
Postgres-backed store and a job queue are the next step for larger fleets.
See [docs/architecture.md](docs/architecture.md#scale-path).

## License

MIT — see [LICENSE](LICENSE). The example is intentionally permissive so it
can be reused as a reference implementation. The NV oOS plugin, Pro toolkit and
other repository components are separate works under their own licenses and
are not relicensed by this example. Frappe Helpdesk is acknowledged as product
inspiration; no Frappe code is included (see [NOTICE](NOTICE) and
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)).
