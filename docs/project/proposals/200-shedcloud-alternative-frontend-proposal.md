# 200 — ShedCloud as a Client-Facing App Surface: Evaluation & Integration Proposal

| Field | Value |
|---|---|
| **Status** | 🟡 IN PROGRESS — Phases 0–2 delivered (spike + `addons/shed-client` + live pilot `client-intake-rs5w.shedcloud.app`); Phase 3 decision record drafted ([`decisions/200-PD-1-adopt-client-app-tier.md`](decisions/200-PD-1-adopt-client-app-tier.md), `proposed`) — owner go/no-go pending |
| **Date** | 2026-12-22 |
| **Priority** | MEDIUM — product-surface evaluation, no existing subsystem blocked |
| **Estimated effort** | 4–7 engineer-weeks for Phase 0–2 (spike + MCP bridge + one pilot app); decision gates before any commit beyond Phase 1 |
| **Scope** | New addon `addons/shed-client` (MCP client + REST bridge), optional Forge static-slice deploy target, docs |
| **Depends on** | Proposal 174 (polyglot boundary + licence tiers) · `packages/nvoos-mcp-client` · Proposal 055 (gateway, `mcp.nvoos.pro`) · Proposal 143 (Service Exchange — the client-app buyer path) |
| **Relates to** | Proposal 092 (Astro storefront layer — **not** replaced) · Proposal 083 (Complete Console Velocity) · Proposal 096 (Astro Forge) · `AGENTS.md` §licence boundaries |
| **Explicit non-goals** | Replacing `nvoos-astro-velocity`, the Complete Console SPA, or the WordPress frontend; migrating existing sites to Shed; storing NV oOS secrets in a Shed app; running Shed inside `lib/core`; committing the AGPL server into this repo |

---

## 1. Executive summary

**The question.** The owner asked whether ShedCloud (`https://shedcloud.dev/`) can "fit into the stack" as "an alternative frontend." This proposal answers **yes, but as a narrow product surface — not a replacement for any existing frontend.**

**What Shed is.** An open-source (AGPL-3.0 server, MIT SDK) Node service that hosts static `index.html` folders with, per app: its own subdomain, email-link/Google/passkey sign-in, its own SQLite JSON database with live SSE updates, Google-Docs-style sharing (viewer/editor/owner), versioning with rollback, file uploads, and **an MCP stdio server** that lets an agent deploy, share, query data, and undo changes. It is explicitly positioned as "the open alternative to Claude artifacts and ChatGPT Sites."

**The verdict, in one line.** Shed is a **delivery tier for small, private, data-backed client apps** (client portals, intake forms, dashboards, trackers, voting boards) that an AI builds in chat — not a storefront, not an SSR site, and not a replacement for the Astro/Velocity/console surfaces the repo already owns.

**What that means concretely:**

| Capability | Fits Shed? | Why |
|---|---|---|
| Client-facing portal / form / tracker / dashboard | ✅ **Yes** — the niche | Auth, per-app DB, sharing, live updates are built in |
| Storefront / SEO-critical pages | ❌ **No** | No SSR, no build step, no SEO head control; `nvoos-astro-velocity` owns this |
| Operations console (SPA) | ❌ **No** | Shed serves static files only; the console needs its REST/BFF layer |
| Server-side business logic / secrets | ❌ **No** | Nothing runs on the server; every deployed file is downloadable |
| Anything needing authenticated upstream APIs | ⚠️ **Constrained** | Browser calls need a public/guest-token surface; Shed's `X-Shed` is same-origin only |
| A rapid agent-built client demo | ✅ **Yes** | `shed_deploy` + `shed_share` from any MCP agent is the whole pitch |

**Recommendation.** Approve **Phase 0–1 (a spike and an MCP-client bridge) only.** Build nothing product-facing until a licensing boundary for the AGPL server is recorded (§5) and one pilot client app proves the integration seam. Reject any framing of Shed as a replacement frontend.

---

## 2. Research — What Shed Actually Is

All facts below were read from `shedcloud.dev/docs`, `/start.md`, `/docs/llms.txt`, and the source file `src/mcp.js` in `github.com/emergentai/shed` (default branch `main`) on 2026-12-22.

### 2.1 Architecture (from the official docs)

- **One Node process, one data folder.** A SQLite file (`shed.db`) plus `apps/<app>/data.db` and app versions. Self-hostable via Docker; needs **wildcard DNS** and a wildcard TLS certificate (each app must be its own origin, so the wildcard is not optional).
- **Nothing you upload runs on the server.** Apps are static files plus the data API. There is no SSR, no serverless function, and no build step in Shed itself.
- **An app is a folder with `index.html` at its top.** Frameworks must be built first (`npm run build && shedcloud deploy dist`); output is served as-is.
- **Per-app isolation is via origin + file.** Each app gets its own subdomain; sessions are handed over with a one-time, 60-second code; cookies use the `__Host-` prefix; the data API requires an `X-Shed` header and never answers CORS preflights.
- **Reserved names** prevent app subdomains impersonating `login`, `docs`, `security`, etc.

### 2.2 The app SDK (`/_shed/sdk.js`, MIT)

- `shed.me()` → `{ user, role, app }`; `shed.can(action)`; `shed.login()` / `shed.logout()`.
- `shed.db(name)` → a JSON collection with `add`, `put`, `update`, `remove`, `get`, `list`, `query`, `count`, `group`, `addMany`, and `subscribe` (live updates). Records carry `id` and `_meta { created_by, updated_by, created_at, updated_at }`.
- `shed.files` (upload/list/remove) — off by default; enabled with `SHED_UPLOADS=on`.
- **Rules:** `author` (only the creator can change a record), `private` (own records only), `anonymous` (owners only; no email stored), and `connect_apps` for two apps sharing data live.
- **A raw HTTP API** mirrors the SDK (`GET /_shed/me`, `GET/POST/PATCH/DELETE /_shed/db/<collection>`, SSE at `/_shed/events`, file endpoints), but **every request needs an `X-Shed` header and CORS preflights are never answered** — so it is callable only from inside the app's own page, not from our WordPress backend.

### 2.3 The agent surface

- **`npx shedcloud mcp`** runs an MCP server over **stdio** (newline-delimited JSON-RPC, protocol version `2025-06-18`).
- Tools (read from `src/mcp.js`): `shed_deploy`, `shed_share`, `shed_login`, `shed_whoami`, `shed_list`, `shed_info`, `shed_delete`, `shed_data`, `shed_add_entries`, `shed_update_entry`, `shed_remove_entries`, `shed_init`.
- `/start.md` is a prose agent contract; `/docs/llms.txt` is the doc index. The MCP server is stdio-only — there is no documented HTTP/SSE transport in the repo's server.
- `shed_deploy` returns the app URL and access state; `shed_share` drives the sharing matrix; data tools follow the app's rules "as if typed into the page."

### 2.4 Limits & plans (Cloud)

- Free: 3 apps, 5 MB/deploy, 10,000 records and 10 MB data per app, 5 versions. Solo: $9/mo, 20 apps, 25 MB/deploy, 50,000 records, 100 MB data, 10 versions. Team: $49/mo flat ($25 founding), 10 members, 20 apps, 30 versions.
- Hard service caps: 50 MB deploy, 2,000 files, 256 KB/record, 50,000 records/app, 100 MB JSON/app, 20 versions kept, 30-day undo history, 8 live-connection streams per visitor / 60 per app, 120 uploads per visitor per 10 min, 1,000–5,000 records per list/query page, 2s query timeout.

### 2.5 Licensing (decisive)

| Component | Licence |
|---|---|
| Shed **server** | **AGPL-3.0**, commercial license available |
| Shed **SDK** and style kit | **MIT** |
| Fonts | SIL OFL 1.1 |

This is the single largest constraint on adoption by this repo — see §5.

### 2.6 Industry positioning

Shed competes directly with **Claude artifacts** (key-value storage, Claude sign-in to persist data, outsiders view-only) and **ChatGPT Sites** (one database per site, ChatGPT account required). Shed's claimed differentiators — guests can write, one database per app with live updates and exact totals, cross-app shared data, 30-day data undo, and open-source/self-hostable — are all verified in the docs and source. The pattern it embodies (agent deploys a small app with built-in auth/data/share) is the emerging "AI-app hosting" category; Shed's niche is that it is the **open, self-hostable** entrant.

---

## 3. Where It Fits — and Where It Does Not

### 3.1 The surfaces the repo already owns (do not replace)

| Surface | Tree | What it is | Shed relation |
|---|---|---|---|
| Headless storefront | `examples/nvoos-astro-velocity` | Astro SSR storefront, on-demand SSR + route caching | **Not replaced** — SEO, SSR, and commerce are outside Shed's model |
| Complete Console | `examples/nvoos-complete-velocity` | SPA operations console with BFF/headers | **Not replaced** — needs a server-side auth/API layer |
| Astro Forge | `examples/nvoos-astro-forge` | WP/Woo → static Astro generator | **Possible static-slice target** (small, non-SEO, non-commerce pages) |
| Chat SPA / embedded console | `addons/chat-spa`, `addons/pro/assets/spa-v2` | Chat UI with transport abstraction | **Not replaced** — Shed cannot host an authenticated SPA backend |
| Gateway | `addons/mcp-gateway` | Fleet MCP gateway, `mcp.nvoos.pro` | **Integration seam** — Shed's stdio MCP must be bridged to reach our HTTP gateway |

### 3.2 The actual niche: a client-facing app tier

Shed fits the **Service Exchange** (Proposal 143) buyer path: an expert deploys a service, and the *client-facing* end of that service — an intake form, a client portal, a booking tracker, a small dashboard — is exactly the kind of app Shed hosts. That is the product-surface thesis this proposal evaluates.

```
   Expert (Service Exchange, P143)
        │
        ▼
   ┌─────────────────────────┐        ┌──────────────────────────┐
   │ NV oOS WordPress /      │  MCP   │  Shed (Cloud or self-    │
   │ Gateway (mcp.nvoos.pro) │ ◄────► │  hosted, AGPL server)    │
   │  ~1,745 tools, REST     │ bridge │  per-app subdomain,      │
   └─────────────────────────┘        │  auth, DB, live updates  │
                                      └──────────────────────────┘
                                                  ▲
                                                  │ deploy/share/data
                                      Agent (Claude/Cursor/Zed)
```

### 3.3 Three integration seams (and their constraints)

**Seam 1 — Shed MCP client (the safe, additive one).**
Add an NV oOS MCP **client** that speaks Shed's stdio surface (`npx shedcloud mcp`), wrapped and re-exposed through our gateway. This follows the polyglot boundary (Proposal 174): non-PHP code joins as a **client** over the MCP wire, never as a translation of `lib/core`. It lets an NV oOS assistant deploy, share, and query a client app as a first-class tool.
- **Constraint:** Shed's MCP is stdio-only today. Bridging it into an HTTP gateway requires a stdio↔HTTP shim (we already have the pattern in `bin/mcp-bridge.js` / `packages/nvoos-mcp-bridge`).

**Seam 2 — Shed apps calling NV oOS REST.**
A Shed app is a browser page; it can only call its own `/_shed/*` API plus public, unauthenticated endpoints. Any data from NV oOS must therefore be exposed through a **public or guest-token surface** on our REST (the plugin already issues guest tokens, `X-WP-MCP-AI-Guest`). This is the "no secrets in the app" rule: nothing in a Shed deploy may hold an API key.
- **Constraint:** guest-token surfaces must be scoped narrowly; a Shed app is downloadable by anyone with the link.

**Seam 3 — Forge static-slice deploy target (optional).**
A Forge-generated Astro site could deploy a *small, non-SEO, non-commerce* slice (e.g. an internal dashboard or a live-updates widget) to Shed. This is a convenience, not a strategy, and should stay behind a flag.

### 3.4 What Shed explicitly cannot do (accept these)

- No SSR, no serverless functions, no build step — static files only.
- No server-side secrets; everything deployed is downloadable.
- No authenticated upstream API calls from the browser unless we expose a public surface.
- No SEO/page-head control for crawlable pages.
- Per-record 256 KB, 50,000 records/app, 100 MB JSON/app, 20 versions, 30-day undo.

---

## 4. Proposed Design

### 4.1 Options considered

| Option | Description | Verdict |
|---|---|---|
| **A. Adopt Shed Cloud as a client-app tier** | Use `shedcloud.dev` (Free/Solo/Team) to host AI-built client apps, integrated via MCP | **Recommended for Phase 0–2** — lowest cost, reversible |
| **B. Self-host Shed** | Run the AGPL server on our own Cloudways/Velocity | **Deferred** — needs AGPL boundary decision + wildcard DNS/TLS ops; revisit if a client demands data residency |
| **C. Replace the storefront/console with Shed** | Migrate `nvoos-astro-velocity` / Complete Console to Shed | **Rejected** — capability mismatch (no SSR, no BFF, no secrets) |
| **D. Build nothing** | No integration | **Valid fallback** if Phase 1 pilot shows no client demand |

### 4.2 The integration unit: an `addons/shed-client` MCP client

A small addon that:
1. Spawns `npx shedcloud mcp` over stdio (Node ≥ 22.13).
2. Re-exposes the Shed tools through the existing gateway so NV oOS assistants can call `shed_deploy` / `shed_share` / `shed_data` as normal tools.
3. Holds **no Shed credentials** in the plugin; sign-in stays in `~/.shed/config.json` (or `SHED_TOKEN` for CI), exactly as Shed's CLI expects.
4. Is **fail-closed on writes** — deploy/share/delete require explicit owner confirmation, matching the repo's existing write-auth pattern.

### 4.3 The data boundary (licence + secrets)

- **No Shed code enters this repo.** The MIT SDK may be mirrored only if needed; the AGPL server is never vendored, submoduled, or shipped.
- **No NV oOS secret enters a Shed app.** Deploys are static; treat every Shed app as public.
- **Guest-token REST only** when a Shed app needs NV oOS data, scoped to the minimum tool surface.

### 4.4 Proposed end-state

```
Phase 0 (spike)   → Phase 1 (MCP client bridge)   → Phase 2 (one pilot app)   → Gate
  verify MCP tools     addons/shed-client              a real client portal         go/no-go on
  work from Zed        + gateway exposure              or intake form               productising
```

---

## 5. Risks & Mitigations

| Risk | Severity | Mitigation |
|---|---|---|
| **AGPL-3.0 server** conflicts with the repo's licence tiers (Proposal 174) | **High** | Record an explicit boundary: Shed is an external service/client, never vendored into `includes/`, `addons/pro`, or `lib/core`. Decision required before Phase 1. |
| Shed is **0.x** — SDK/CLI/MCP may change | Medium | Pin `shedcloud` version; treat the MCP surface as unstable; keep the bridge thin and version-gated |
| **No secrets** — a Shed app is downloadable | High | Enforce "public data only" in the SDK client; never deploy `.env`; audit every deploy for keys |
| **Authenticated upstream blocked** | Medium | Expose only guest-token, narrowly scoped REST; document the pattern |
| **Data residency / vendor** | Medium | Shed Cloud stores data in per-app SQLite; self-host (Option B) is the escape hatch, gated on the AGPL decision |
| **MCP is stdio-only** | Low | We already bridge stdio→HTTP (`bin/mcp-bridge.js`); reuse it |
| **Scope creep into "replace the frontend"** | Medium | This proposal's non-goals are binding: Shed is a *tier*, not a replacement |

---

## 6. Recommendation (decision requested)

1. **Approve Phase 0 (spike) only:** verify `npx shedcloud mcp` tool behaviour from Zed; confirm the Free tier is sufficient for a pilot.
2. **Record the AGPL boundary** (§5) before any Phase 1 code.
3. **Defer** all productisation, self-hosting, and Forge-deploy-target work to a follow-up proposal after the Phase 2 pilot.
4. **Reject** the "alternative frontend" framing as a replacement; accept it as a **client-app tier**.

---

## 7. References

- Shed docs (SDK, CLI, limits, security, self-host, deploys, sharing): `https://shedcloud.dev/docs/*`
- Shed agent contract: `https://shedcloud.dev/start.md` · doc index: `https://shedcloud.dev/docs/llms.txt`
- Source: `https://github.com/emergentai/shed` — `src/mcp.js`, `LICENSE` (AGPL-3.0 server, MIT SDK, OFL fonts)
- Repo: Proposal 174 (polyglot boundary / licence tiers), Proposal 055 (gateway), Proposal 143 (Service Exchange), Proposal 092 (Astro storefront), Proposal 083 (Complete Console), Proposal 096 (Astro Forge)
