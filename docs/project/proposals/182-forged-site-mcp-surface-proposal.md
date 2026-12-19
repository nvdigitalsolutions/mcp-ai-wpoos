# 182 — Forged-site MCP surface (managed tier)

Status: **proposal (awaiting approval)** · Date: 2026-12-04 · Owner: forge track
Builds on: 095/107 (velocity `/mcp`), 135 (managed tier), 163 (ECA front-end),
165 (publication gate + `/manage`), 096 (forge generator).

## 1. Summary

The forge generator has its own MCP server (operator-side, port 8472). A
**forged site** ships none. That is correct for the static tier and should stay
that way. The question is whether a **managed** forged site should ship a
site-level `/mcp` like velocity — and for the ECA site, the answer is yes.

Decision:

1. **Static forged sites: no MCP.** No server process exists to mount it; the
   public template must stay lean and free of a write-capable attack surface.
   The parity gate keeps asserting this.
2. **Managed/SSR forged sites: opt-in `/mcp`, ported from velocity.** Reuse the
   velocity runtime (`createAstroMcpNodeHandler`, the BFF order, dual-era
   serving) — do not write a second MCP implementation.
3. **ECA: the site MCP is a read/ops control plane.** The ECA toolkit remains
   the system of record; the site never exposes enrolment, attendance, finance
   or other management writes.

## 2. Why now

- Three forged sites exist. The ECA site is the first with live catalogue data
  (105+ activities), recurring schedules and booking intent — an agent-facing
  read surface is genuinely useful there.
- Velocity proves the runtime: 35 tools (design 14, CMS 6, content 8, ops 5,
  shop 2), fail-closed write auth, Host/Origin/rate gates, dual-era wire
  serving, and a handshake test suite.
- The managed tier already ships a front controller, `/api/*` proxies, the
  publication gate and `/manage`. `/mcp` is a **mount**, not a new runtime.
- The generator MCP (`examples/nvoos-astro-forge/mcp/`) is operator-side: it
  analyzes and scaffolds sites. It cannot answer "what is on this deployed
  site" or "rebuild it from the CMS".

## 3. Scope — what the site MCP is for

| Need | Tool | Data source | Phase |
|---|---|---|---|
| Site identity / health | `site_status` | build id, runtime, gate mode | P0 |
| ECA catalogue read | `eca_list`, `eca_get` | `wp/v2/mcp_ai_eca` (REST on) → later `nvoos-eca/v1` | P0 |
| ECA availability read | `eca_availability` | toolkit/bridge availability route | P2 (after 163 P1) |
| Rebuild / preview | `rebuild_trigger`, `preview_url` | bridge dispatch + preview token | P1 |
| Editorial content | `content_list/get/create/update/delete` (draft-first) | `wp/v2/pages|posts` via the bridge | P2 |
| Design read | `tokens_get`, `contrast_check` | `tokens.dtcg.json` + ADS tokens | P3 |

**Non-goals:** duplicate the ECA toolkit's 35 management tools; enrolment,
attendance, waitlist or finance writes; a second admin UI; an MCP on a static
build; replacing `/manage`.

## 4. Architecture

```text
managed front controller (server.js)
  ├── /api/*      → existing CMS proxy (owns credentials)
  ├── /media/*    → existing media proxy
  ├── /manage     → existing gate/session
  └── /mcp        → dist/mcp-entry.mjs  (ported velocity runtime)
```

- **Mount:** in the generated `server.js` front controller, before the Astro
  handler, exactly as velocity's `serve.mjs` mounts `dist/mcp-entry.mjs`.
- **Build:** an `astro:build:done` integration bundles `mcp/` → `dist/mcp-entry.mjs`
  (velocity's `nvoos-astro-mcp-build` pattern). `astro build` wipes `dist/`, so a
  pre-build step is never enough.
- **Request pipeline:** rate limit → Host validation → Origin validation →
  fail-closed write auth (the velocity order and `-32029`/`-32001` codes).
- **Auth:** read tools open or token-gated by profile; writes require
  `NVOOS_MCP_TOKEN` (timing-safe) and also accept a manager session minted by
  the gate (`manage.v1` HMAC). No anonymous writes. The full multi-mode model —
  public reads, site tokens, manager session, and audience-bound OAuth JWTs,
  with RFC 9728 PRM and RFC 6750 challenges — is specified in
  [`182-…-implementation-plan.md`](182-forged-site-mcp-surface-implementation-plan.md) §4.4.
- **Credentials:** the MCP process never holds CMS credentials. All data access
  goes through the site's existing `/api/*` proxy, which owns the credential.
- **CSP:** `/mcp` is a JSON-RPC endpoint with no inline script; no CSP change.
- **Rate limit:** per-IP (`NVOOS_MCP_RATE_MAX`/`_WINDOW_MS`), 429 with the same
  code as velocity; one audit line per write.

## 5. Distribution and scaffold

The MCP files must **not** ship in the public forge template by default.

- Profile opt-in: `deploy.mcp: true` (or `forge scaffold --mcp`), allowed only
  with `deploy.runtime: 'managed'` — mirror the existing `deploy.manageBundle`
  validation (fail closed on a static profile).
- The scaffold emits `mcp/` + the bundle integration + the dependencies
  (`@modelcontextprotocol/server`, `@modelcontextprotocol/node`, `zod`) only for
  that project. The static template and mirror stay unchanged.
- One project may opt into **read-only** (`deploy.mcp: 'read'`) or
  **read + content writes** (`deploy.mcp: 'write'`); the default is `read`.

## 6. Security invariants

1. Static builds resolve no `/mcp` route (the parity gate stays).
2. Reads never expose drafts, private ECA fields, or CMS credentials.
3. Writes fail closed without a bearer or manager session; rate-limited and
   audited.
4. Host and Origin allowlists are mandatory on the public mount.
5. The ECA toolkit owns management writes; the site MCP has no enrolment/
   attendance/finance tools.
6. The preview token and gate secret are bridge-verified; no key reaches the
   frontend.

## 7. Phases and acceptance

**P0 — read-only ops + ECA (1–2 days)**
- Scaffold flag, `/mcp` mount, `site_status`, `eca_list`, `eca_get`.
- Dual-era handshake tests; Host/Origin/rate-limit tests; "static build has no
  `/mcp`" test.
- Acceptance: managed build serves `tools/list`; a static build does not; an
  unknown tool returns the standard JSON-RPC error.

**P1 — rebuild + preview (2 days)**
- `rebuild_trigger` (the parity gate already declares the collision with the
  generator's tool), `preview_url`.
- Move the shared tools into `SHARED_MCP_TOOLS` in
  `bin/check-astro-app-parity.mjs` in the same PR.

**P2 — content + availability (2–3 days)**
- Content slice (draft-first creates, publish gated on `publish_posts`),
  `eca_availability` once `nvoos-eca/v1` P1 lands (Proposal 163).
- Manager-session auth via the gate.

**P3 — design (optional)**
- `tokens_get`, `contrast_check`, NDS export.

**Acceptance for every phase:** `tools/list` matches the registry; write auth
returns `-32001`; rate limit returns `-32029`; a forged static build still
fails the "no `/mcp`" parity assertion.

## 8. ECA-specific recommendation

The ECA site should be the pilot: `deploy.runtime: 'managed'` +
`deploy.mcp: 'read'`, then `'write'` for editorial pages only.

- **Now:** `eca_list`/`eca_get` can proxy `wp/v2/mcp_ai_eca` (the CPT is already
  REST-enabled with the `mcp_ai_eca_category` taxonomy).
- **After 163 P1:** switch those tools to `nvoos-eca/v1` and add
  `eca_availability`; the tool names do not change.
- **Never:** booking creation, enrolment, attendance or payments from the site
  MCP — those belong to the toolkit's own surface.

## 9. Risks

| Risk | Mitigation |
|---|---|
| Template bloat / attack surface | Opt-in, emitted by scaffold, absent from the public template |
| Two auth models (bearer vs gate session) | Reuse the gate HMAC; one verifier, no new recipe |
| Draft/private data leakage | Contract-level visibility + tests per collection |
| Static-tier confusion | `deploy.mcp` refuses a static profile; docs say so |
| Generator MCP vs site MCP ambiguity | Different scopes; `rebuild_trigger` collision already declared |
| Bundle failure taking the site down | Mount fails soft (log + 404), like velocity's `serve.mjs` |

## 10. References

- Proposal 095/107 — velocity `/mcp` runtime, tool annotations, dual-era wire.
- Proposal 135 — managed tier, front controller, endpoint proxies.
- Proposal 163 — ECA front-end and `nvoos-eca/v1`.
- Proposal 165 — gate, `/manage`, session HMAC.
- `examples/nvoos-astro-velocity/mcp/` — the runtime to port.
- `examples/nvoos-astro-forge/mcp/` — the operator-side generator MCP (no
  overlap beyond `rebuild_trigger`).
- `bin/check-astro-app-parity.mjs` — `SHARED_MCP_TOOLS` / collision registry.
