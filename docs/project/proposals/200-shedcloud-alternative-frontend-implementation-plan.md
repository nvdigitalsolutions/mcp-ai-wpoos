# Implementation Plan — ShedCloud Client-Facing App Surface (Proposal 200)

**Companion to:** [`200-shedcloud-alternative-frontend-proposal.md`](./200-shedcloud-alternative-frontend-proposal.md)
**Date:** 2026-12-22
**Research basis:** proposal §2 (Shed docs + `src/mcp.js`/`src/client.js`, MCP spec 2025-06-18 / 2026-07-28, repo proposals 143/174/055/092)
**Status:** ✅ **PHASE 2 PILOT DEPLOYED — live intake form verified end-to-end (2026-12-22).** `examples/nvoos-shed-pilot` deployed to `https://client-intake-rs5w.shedcloud.app/` (owner-only); `author` rule active; `shed_data` round-trip proven. Next/gate: owner go/no-go on productising (Phase 3).

| Phase | State | Gate to exit |
|---|---|---|
| 0 — Licence boundary + spike | 🟡 boundary recorded (§1.1); **live spike done 2026-12-22** — `npx shedcloud@0.10.0 mcp` → 12 tools, protocol `2025-06-18`, zero drift vs mirror (`scratch/spike-live.mjs`) | Owner signs §1 decision |
| 1 — `addons/shed-client` MCP bridge | ✅ built & tested (14/14: unit + shim + gateway-binding + negative auth/privacy tests); env template `env.example`; gateway README pointer | Gateway binding + a run key (owner) |
| 2 — One pilot client app | ✅ **deployed** — `examples/nvoos-shed-pilot` → `https://client-intake-rs5w.shedcloud.app/` (owner-only, Free 1/3 apps); `author` rule active; `shed_data` round-trip proven (add → read → remove); static-audit 4/4; **one-command loop** `scripts/deploy-verify.mjs` (stage→deploy→share→read-back) | A real client can open + submit; NV oOS reads it back |
| Gate — go/no-go on productising | ⬜ **draft ADR ready** — [`decisions/200-PD-1-adopt-client-app-tier.md`](decisions/200-PD-1-adopt-client-app-tier.md) (`proposed`); owner decision after a real client uses the pilot | Owner decision |

---

## 0. Shape of the work

Four phases. **Only Phase 1 touches the repo**, and it is additive and reversible. Phases 2–3 are gated on evidence from the previous phase — the ordering is deliberate and follows the repo's licence-first pattern (as in Proposal 174's "make the licence and metadata claims true before building anything").

| Phase | Deliverable | Risk | Blocks |
|---|---|---|---|
| 0 | Licence/AGPL boundary recorded + MCP spike | low | 1 |
| 1 | `addons/shed-client` thin stdio→HTTP MCP bridge, gateway-exposed | medium | 2 |
| 2 | One pilot Shed app wired to NV oOS guest-token REST | medium | gate |
| 3 | Decision record + optional Forge static-slice target | low | — |

**Non-negotiable constraints (from proposal §4.3 / §5):**

- **No Shed server code is vendored, submoduled, or shipped in this repo** (AGPL-3.0). The MIT SDK may be mirrored only if a test needs it, with a licence header.
- **No NV oOS secret ever enters a Shed deploy.** Shed apps are static; everything deployed is downloadable by anyone with the link.
- **Shed's MCP is stdio-only** (`npx shedcloud mcp`, protocol `2025-06-18`). It must be bridged, not assumed to be HTTP.
- **Writes are fail-closed** — deploy/share/delete need explicit owner confirmation, matching the repo's existing write-auth pattern (`addons/mcp-gateway/src/middleware/auth.js`, proposal 174 D-7).

---

## 1. Phase 0 — Licence boundary and spike

### 1.1 Record the AGPL boundary (owner decision, blocking)

Shed's server is **AGPL-3.0-only** (verified in `package.json`), SDK MIT, fonts OFL-1.1. Under Proposal 174's three-tier doctrine, Shed is **not** a shared kernel and **not** a distribution channel — it is an **external service we integrate as a client over the MCP wire**. The decision to record:

| Question | Recommended answer | Why |
|---|---|---|
| Is Shed ever vendored / forked / submoduled into this repo? | **No** | AGPL-3.0 would infect the tree; the MIT kernel must stay MIT |
| Does any Shed code enter `includes/`, `addons/pro`, or `lib/core`? | **No** | Same reason; `lib/core` is MIT and zero-dependency |
| Where does the integration live? | `addons/shed-client` (new, **MIT**, client-side only) | Matches "non-PHP joins as a client over the MCP wire" (174 §2.1) |
| What if a client needs data residency / self-host? | **Defer to a follow-up**; self-hosting the AGPL server stays an operator-run external service, never in-tree | Escalation path only |

**Deliverable:** a short decision block appended to `docs/project/proposals/200-shedcloud-alternative-frontend-proposal.md` §5 (or a `docs/developer/licence-transitions.md` entry if the owner wants it tracked), stating the row above. **This is the only thing that must happen before Phase 1.**

### 1.2 The MCP spike (verify, don't assume)

Shed's MCP server is documented in `start.md`, `/docs/agents.md`, and `src/mcp.js`. The exact tool set (2026-12-22, version `0.10.0`) is:

| Tool | Writes? | Purpose |
|---|---|---|
| `shed_login` | no | email → sign-in link; next call completes the sign-in |
| `shed_whoami` | no | who is signed in, plan/usage |
| `shed_list` | no | apps the user can open |
| `shed_info` | no | an app's URL, sharing, versions, record count |
| `shed_deploy` | **yes** | deploy a folder with `index.html`; returns URL |
| `shed_share` | **yes** | change who can open an app (add/remove/roles/org/signed-in/public) |
| `shed_data` | no | read what people entered (collections + records) |
| `shed_add_entries` | **yes** | add entries (JSON list or `.json`/`.jsonl`/`.csv`) |
| `shed_update_entry` | **yes** | change some fields of one entry |
| `shed_remove_entries` | **yes** | remove entries (owners) |
| `shed_delete` | **yes** | delete app + versions + data, needs `confirm == app` |

**Spike steps (≈1 hour):**

1. From Zed's terminal, run `npx -y shedcloud@latest mcp` and confirm it starts (it waits silently on stdio; Ctrl+C to stop).
2. Confirm the signed-in state: `npx -y shedcloud@latest whoami` (`~/.shed/config.json`; Free tier is enough: 3 apps, 5 MB/deploy, 10,000 records, 10 MB data).
3. Send `initialize`, `tools/list`, and one read-only `tools/call` (`shed_whoami`) as JSON-RPC over stdio; capture the exact request/response shapes into a fixture for Phase 1.
4. Confirm whether the MCP tools expose `shed_rollback` (the ML tool list does **not** — rollback is CLI/dashboard only; record this gap).

**Exit criteria:** the fixture round-trips locally; the licence decision (§1.1) is signed; the tool risk table is filed.

---

## 2. Phase 1 — `addons/shed-client` (the thin MCP bridge)

### 2.1 What it is

A new **MIT** addon that wraps Shed's stdio MCP server and re-exposes it through NV oOS's existing gateway, so an NV oOS assistant can deploy and share a client app as a normal tool call. It holds **no Shed credentials**.

**Reuse the existing bridge pattern — do not invent one:**

- `bin/mcp-bridge.js` + `packages/nvoos-mcp-bridge` (the npx relay, proposal 054) — the stdio↔network shim already exists.
- `addons/mcp-gateway` — the HTTP aggregator (proposal 055). It speaks streamable HTTP (MCP 2026-07-28), authenticates callers with a public API key, forwards `initialize`/`tools/list`/`tools/call` to bound upstreams, and prefixes tool names per site. Shed would be **one more upstream** whose transport is stdio rather than HTTP.
- `packages/nvoos-mcp-client` — the first-party TypeScript MCP client (proposal 174, MIT). The Shed client is a consumer of it over the stdio transport.

### 2.2 File layout (concrete)

```
addons/shed-client/
├── package.json            # name @nvdigitalsolutions/nvoos-shed-client, MIT, engines node >=22.13
├── README.md               # skill-style ops guide
├── LICENSE                 # MIT (addon code only; Shed itself is NOT shipped)
├── src/
│   ├── stdio-transport.js  # spawn `npx -y shedcloud@latest mcp`, newline-delimited JSON-RPC
│   ├── shed-tools.js       # tool metadata mirror of src/mcp.js (names, schemas, write flags)
│   ├── policy.js           # write-gate: map Shed tools to fail-closed owner-confirm (reuse gateway policy)
│   └── index.js            # export the registry entry the gateway binds
├── tests/
│   ├── tools.fixture.json  # Phase-0 captured initialize/tools/list/tools/call
│   └── shed-tools.test.js  # schema drift, write-flag assertions, stdio mock round-trip
└── server.json             # only if the addon itself is published to the MCP registry (061 pattern)
```

### 2.3 The bridge contract (industry standards)

- **MCP protocol version:** speak the version Shed advertises. `src/mcp.js` defaults `protocolVersion` to `2025-06-18` and returns `serverInfo: { name: 'shed', version: '0.10.0' }`. The bridge must pass through whatever the server negotiates and **not pin a newer version** (the spec requires the client to handle version mismatch; capability negotiation is per-connection — MCP spec §Base Protocol, 2025-06-18 / 2026-07-28 architecture).
- **Capability negotiation:** do not assume `tools` is the only capability; `tools/list` is the discovery method. Treat the returned schemas as the source of truth (the repo's D-5: "types are generated from `tools/list`, never hand-written" — reuse the drift-gate pattern from `packages/nvoos-tool-types`).
- **Consent first (MCP security principles):** the spec's "Key Principles" require explicit user consent before invoking a tool and clear review of what a tool does. This maps directly to the repo's fail-closed write gate: `shed_deploy`, `shed_share`, `shed_add_entries`, `shed_update_entry`, `shed_remove_entries`, `shed_delete` are **write tools** and require an explicit confirmation step before forwarding. `shed_delete` additionally requires `confirm == app` (already enforced server-side).
- **No credential storage in the addon:** sign-in stays in `~/.shed/config.json` (or `SHED_TOKEN` env for CI — `src/client.js` reads both). The addon never reads or forwards the token; it spawns the CLI, which owns auth.
- **Unstable-surface discipline:** Shed is `0.x` (package.json version `0.10.0`) and its docs say "the SDK and CLI may still change." Pin `shedcloud@0.10.x` in the spawn command and fail loudly on a version bump, rather than silently floating `@latest`.

### 2.4 Gateway exposure

- Bind the addon as an upstream in `addons/mcp-gateway` (reusing `src/routing/` and `src/policy/evaluator.js`). Namespace its tools (the gateway already prefixes `〈site-slug〉_<tool>`); pick a prefix such as `shed_` so they do not collide with the ~1,745 existing tools.
- The gateway's existing auth middleware (`src/middleware/auth.js`), rate-limit, and write policy apply unchanged. The addon adds **no new auth path**.
- **Do not** add Shed to `mcp.nvoos.pro`'s public demo key — it is a write-capable surface and stays behind an authenticated key.

### 2.5 Exit criteria

- `shed_whoami` and `shed_list` round-trip through the gateway from a test harness.
- Write tools are blocked without explicit confirmation (negative test).
- A schema-drift test fails if `src/mcp.js`'s tool set diverges from `shed-tools.js`.
- Licence header + `package.json` MIT recorded; no Shed server file in the tree.

---

## 3. Phase 2 — One pilot client app

### 3.1 Goal

Prove the **data boundary** end to end with a real, small client app: an **intake form** (the canonical Shed use case). No new product code — assemble existing pieces.

### 3.2 The app (static, no secrets)

1. An `index.html` using `/_shed/sdk.js` (`shed.me()`, `shed.db('requests')`, `.add()`, `.subscribe()`, `shed.files.upload()`), with `shed.json` `rules: { "requests": "author" }` so editors change only their own records.
2. Where the app needs NV oOS data, it calls a **guest-token** REST surface (the plugin already issues guest tokens, `X-WP-MCP-AI-Guest`) scoped to the minimum tool set — never an API key in the page.
3. Deploy via `shed_deploy` (through the Phase-1 bridge) and share via `shed_share` (`--add email:editor` or `--org`), never `--public editor`.

### 3.3 The verification loop

| Step | Check | Evidence |
|---|---|---|
| Deploy | `shed_deploy` returns a URL, access = owner-only | bridge output |
| Share | invited user can open and edit | `shed_info` + a second sign-in |
| Read back | `shed_data` returns the entries through the gateway | tool output |
| Data boundary | no secret in the deployed folder (grep for keys, `.env`, tokens) | manual + CI check |
| Failure path | a viewer's write fails with 403 | Shed server-side check (SDK error table) |

### 3.4 Exit criteria

A real client can open the app, submit data, and the NV oOS side can read it back; the deploy contains no secrets; the write-gate holds. **This is the go/no-go gate for Phase 3.**

---

## 4. Phase 3 — Decision record (and optional Forge target)

- Write a short decision record after the pilot: **adopt as a client-app tier**, **self-host (Option B)** only if a client needs data residency and the AGPL decision permits operator-run external hosting, or **stop**.
- **Drafted:** [`decisions/200-PD-1-adopt-client-app-tier.md`](decisions/200-PD-1-adopt-client-app-tier.md) (MADR 4.0, `status: proposed`) — fill in the evidence and flip to `accepted` after a real client uses the pilot.
- Optional, flagged off: a Forge static-slice deploy target (a small, non-SEO, non-commerce Astro build deployed with `shed_deploy`). Keep it behind a flag; it is convenience, not strategy.
- Update `docs/project/proposals/200-shedcloud-alternative-frontend-proposal.md` status and add the pilot findings.

---

## 5. Risks & mitigations (implementation view)

| Risk | Phase | Mitigation |
|---|---|---|
| AGPL-3.0 server contaminates a tree | 0 | §1.1 boundary; CI check that no Shed file is vendored; addon is MIT client-only |
| Shed `0.x` API/tool churn | 1 | Pin `0.10.x`; drift-gate test; fail on version bump |
| Write tools act as the user | 1 | Fail-closed confirm before forwarding; reuse gateway policy; `shed_delete` needs `confirm == app` |
| Secrets leak into a deploy | 2 | Static-audit the folder before deploy; no `.env`; guest-token REST only |
| MCP stdio-only, no HTTP transport | 1 | Reuse `bin/mcp-bridge.js` stdio↔HTTP shim; do not assume a remote endpoint |
| Scope creep into "replace the frontend" | all | Proposal §1 non-goals are binding; Shed is a tier, not a replacement |
| **Gateway single-site routing gap (pre-existing, found 2026-12-22)** | 1 | **FIXED 2026-12-22 — Proposal 225 delivered.** A key bound to site `other` calling a `shed_shed_*` name was forwarded to its own bound site; now rejected with `-32602` (foreign prefix validated against the caller's bound sites). Gateway mcp 21/21. |

---

## 6. References

- Shed docs: `https://shedcloud.dev/docs/*` (sdk, cli, limits, security, self-host, deploys, sharing, agents, integrations) · agent guide `https://shedcloud.dev/start.md` · index `https://shedcloud.dev/docs/llms.txt`
- Shed source: `https://github.com/emergentai/shed` — `src/mcp.js`, `src/client.js`, `package.json` (`0.10.0`, AGPL-3.0-only server, MIT SDK, OFL fonts)
- MCP spec: `https://modelcontextprotocol.io/specification/2025-06-18` (consent/security principles) · architecture overview `https://modelcontextprotocol.io/docs/learn/architecture` (stdio vs streamable HTTP, discovery, capability negotiation)
- Repo: Proposal 200 (this plan's proposal) · 174 (polyglot boundary / licence tiers / `nvoos-mcp-client`) · 055 (gateway) · 054 (npx bridge) · 143 (Service Exchange) · 092 (Astro storefront — not replaced) · 096 (Astro Forge) · `bin/mcp-bridge.js`, `packages/nvoos-mcp-bridge`, `addons/mcp-gateway/src/{routing,policy,middleware}`
