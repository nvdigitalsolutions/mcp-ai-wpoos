# PD-1 — Adopt ShedCloud as a client-facing app tier?

- **Status:** proposed (draft for owner decision after the live pilot)
- **Date:** 2026-12-22
- **Decision-makers:** NV Digital product lead (owner)
- **Consulted:** Engineering (Proposal 200), Service Exchange (Proposal 143)
- **Informed:** NV oOS maintainers
- **Scope:** platform
- **Parent:** [200 — ShedCloud as a Client-Facing App Surface](../200-shedcloud-alternative-frontend-proposal.md)
- **Plan:** [200 — ShedCloud implementation plan](../200-shedcloud-alternative-frontend-implementation-plan.md)

## Context and Problem Statement

Proposal 200 asked whether ShedCloud can be "an alternative frontend". The
research verdict is **not a replacement** (no SSR, no build step, no secrets,
not the storefront/console) but a possible **delivery tier for small,
private, data-backed client apps**. The Phase 1 bridge (`addons/shed-client`)
and Phase 2 pilot (`examples/nvoos-shed-pilot`, live at
`https://client-intake-rs5w.shedcloud.app/`) prove the integration seam and
the data boundary. The open question is whether to **adopt** the tier, **self-host**
it, or **stop** — and on what evidence.

## Decision Drivers

- **Data boundary:** the pilot must carry no secrets and stay owner-only/private (it does).
- **Licence boundary:** Shed's server is AGPL-3.0; it must never enter this repo (client-only integration).
- **Client value:** an expert (Service Exchange, Proposal 143) needs a *client-facing* surface — an intake form, a portal, a tracker — without a custom app.
- **Operational cost:** a hosting dependency outside NV oOS; must stay small and reversible.
- **Stability:** Shed is `0.x`; the integration is pinned (`SHED_VERSION`) and drift-gated.

## Considered Options

1. **Adopt as a client-app tier (Shed Cloud)** — use `shedcloud.dev` (Free/Solo/Team) integrated via the MCP client bridge.
2. **Self-host Shed (Option B)** — run the AGPL server on our own infrastructure.
3. **Stop** — no product-surface integration; keep the client app as an example only.

## Decision Outcome

Chosen option (recommended): **adopt as a client-app tier, at the free/solo
tier, behind the existing gateway, for small client-facing apps only** —
because the pilot proved the seam and the boundary at near-zero cost, and it
is fully reversible. **Self-host** is deferred to a trigger (§Self-host trigger),
not refused. **The storefront and console are explicitly not replaced.**

> This is a draft. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because a client-facing intake/portal/dashboard app ships in minutes with sign-in, sharing and live data built in.
- Good, because the integration is a thin MCP client (`addons/shed-client`) — no Shed code in-tree, no new server to run.
- Good, because it is reversible: disable the gateway `shed` site and delete the pilot app.
- Bad, because it adds an external hosting dependency (Cloud, `0.x`) outside NV oOS.
- Bad, because every Shed app is **publicly downloadable** — a public-data-only discipline must hold (the static-audit test enforces it).
- Bad, because AGPL-3.0 bars any future vendoring — self-host stays an operator-run external service.

### Confirmation

- Phase 1: `addons/shed-client` tests green (14/14), gateway binding + negative tests green.
- Phase 2: pilot live, owner-only, `author` rule active, `shed_data` round-trip proven, static-audit 4/4.
- Re-check: `shed info client-intake-rs5w` shows access = owner-only; the drift gate matches `shedcloud@0.10.0`.

### Self-host trigger (deferred Option B)

Move to a self-hosted Shed only if a client requires **data residency** (or
a contract forbids Shed Cloud) **and** the AGPL boundary permits an
operator-run external server (never in-tree). Until then, Cloud.

## Pros and Cons of the Options

### Option 1 — Adopt (Shed Cloud)

- Good, because the pilot is live and verified; cost is near zero (Free, 1/3 apps).
- Good, because the client-facing tier fills a gap no existing surface covers (small, private, data-backed app).
- Bad, because of the external dependency and the `0.x` API.

### Option 2 — Self-host

- Good, because data residency and no third-party dependency.
- Bad, because it needs wildcard DNS + TLS + email + backups and the AGPL boundary decision; it is not needed today.

### Option 3 — Stop

- Good, because zero ongoing cost.
- Bad, because it abandons a proven, cheap client-app tier and the Service Exchange buyer path has no client-facing surface.

## More Information

**Evidence to attach before accepting**

- The live app URL + access state (`shed info`).
- A second user (non-owner) sign-in + submit (viewer/edit share).
- `shed_data` read-back through the gateway.
- The static-audit test result.
- Owner's AGPL boundary sign-off (§1.1 of the implementation plan).

**Sources**

- [ShedCloud docs](https://shedcloud.dev/docs/) · [SDK](https://shedcloud.dev/docs/sdk.md) · [Security](https://shedcloud.dev/docs/security.md) · [Limits](https://shedcloud.dev/docs/limits.md) · [Self-host](https://shedcloud.dev/docs/self-host.md)
- [Shed source](https://github.com/emergentai/shed) — `src/mcp.js`, `package.json` (AGPL-3.0-only server, MIT SDK)
- [MCP specification 2025-06-18 — Tools](https://modelcontextprotocol.io/specification/2025-06-18/server/tools) (protocol error for unknown tool; access-control obligations)
- Proposal 200 (§1 non-goals, §4.3 boundary, §5 risks) · Proposal 143 (Service Exchange buyer path) · Proposal 225 (gateway prefix-validation fix, delivered)
