# 173 — Use Cases & Quickstarts Rev 4.0: the database toolkit and the post-1.1.81 window

**Status:** Proposal — 2026-11-30. **Scope: documentation only.** No code, no behaviour change.
**Target document:** [`docs/getting-started/USE_CASES_AND_QUICKSTARTS.md`](../../getting-started/USE_CASES_AND_QUICKSTARTS.md) (currently Rev 3.2)
**Companion record:** [`docs/getting-started/_USE_CASES_FACT_SHEET.md`](../../getting-started/_USE_CASES_FACT_SHEET.md) (currently Rev 3.0, last refreshed for 1.1.81)
**Dependencies:** [167 database toolkit proposal](./167-database-toolkit-scoped-access-proposal.md) · [167 implementation plan](./167-database-toolkit-scoped-access-implementation-plan.md) · `CHANGELOG.md` `[1.2.25]` and `[1.2.26]`
**Numbering note:** 173 is the next free proposal number (168–172 are in use).

---

## 173.1 Executive summary

The guide is a full release window behind the product. Rev 3.2 was published against plugin **1.1.81**; HEAD is **1.2.26**. Inside that window the plugin gained its first general-purpose relational data capability: **scoped database access (Proposal 167, shipped in 1.2.25)** — thirteen `db_*` tools, a grant model, a five-layer enforcement stack, a per-call audit trail, an async export path, a console, and six schedule/workflow presets.

That capability changes what the guide is *for*. Until 1.2.25, every "data" use case in the document ended at a file upload, a spreadsheet, or a REST endpoint the operator had already built. From 1.2.25, an assistant can answer a question from the system of record. For a fleet client with a live relational database — the `ideabits` deployment is the named case in this proposal — that is the difference between a writing assistant and an operations assistant.

It is also the highest-risk capability in the window, so the documentation must not lead with SQL. Three independent 2025–2026 findings say why (§173.4): a single `COMMIT` escaped the official Postgres MCP server's read-only transaction; read-only was bypassed across fourteen SQL MCP servers through denylist gaps, statement stacking and string concatenation; and the MCP security guidance that followed converges on one rule — authorization lives in trusted code, not in the prompt. A use-case doc that headlines `db_query` would be documenting the known-broken shape and underselling the strongest feature the toolkit actually has.

**Thesis, in one line:**

> Document the toolkit as a **governed data-access product** — connections, scopes, tiers, refusals and audit — and let `ideabits` be the worked example that proves an operator can go from "a database exists" to "an assistant answered a real question with an audit row" in under an hour.

**Nine deliverables:**

| # | Deliverable | Where |
|---|---|---|
| D-1 | Refresh `What's New` for the 1.1.82 → 1.2.26 window | `USE_CASES` overview |
| D-2 | Refresh every hard count, catalog version and sub-project version | Overview, costs, Pro features, Document History |
| D-3 | New use case **§5.6 Scoped Database Analysis and Reporting** (~200 lines) | §5 Research & Data Analysis |
| D-4 | New operator runbook **§6.6 Database Toolkit Operations** (~120 lines) | §6 Developer & Technical Integration |
| D-5 | The `ideabits` worked example, worksheet-gated so no schema is invented | §5.6.10 + appendices C–E |
| D-6 | Refusal-code troubleshooting and an anti-pattern library | §5.6.7, §5.6.8, Troubleshooting |
| D-7 | Cost, compliance and best-practice updates for data access | Costs, Compliance, Best Practices |
| D-8 | Fact sheet Rev 4.0 with recomputation commands and a claims ledger | `_USE_CASES_FACT_SHEET.md` |
| D-9 | Per-client onboarding runbook (role SQL, TLS, scope JSON, register) | `docs/toolkits/database-toolkit-client-onboarding.md` |

**Non-goals:** new features, marketing copy, screenshots (requires a capture session), Laravel-facing docs, and any end-to-end write recipe (§173.14 D-5).

---

## 173.2 Current-state audit

Measured against the file as it stands, not against memory.

### 173.2.1 Factual drift

| Claim in the guide | Where | Current truth | Evidence |
|---|---|---|---|
| Rev **3.2**, tested against **1.1.81** | Document History, Overview | HEAD is **1.2.26** | `CHANGELOG.md` `[1.2.26]` |
| **~1,585 tools (~306 base + ~1,279 Pro)** | Overview | **~1,762 (~360 base + ~1,402 Pro)** | `CHANGELOG.md` `[1.2.26]` → Versioning |
| Model catalog **`2026.09.05`**, 228 models, 15 shipping providers | Overview, Costs | **`2026.11.03`**, **251 models, 18 providers** | `CHANGELOG.md` `[1.2.26]` → Versioning |
| No database capability anywhere | Whole document | 13 tools, 5 schedule presets, 1 workflow, 1 console family | `addons/pro/includes/tools/database/README.md`; `CHANGELOG.md` `[1.2.25]` |
| Pro addon **31 toolkits**, 33 toolkit MCP servers, 74+41 bundled skills | Pro Features, fact sheet | Addons **33**; coding-time skills **95**; security classes **12** | `CHANGELOG.md` `[1.2.26]` → Versioning |
| PHP floor "8.1+" | Prerequisites | Plugin floor still **8.1**; `lib/*` and the database toolkit require **8.2** | `CHANGELOG.md` `[1.2.26]` → Two PHP floors; `[1.2.25]` |

### 173.2.2 Structural gaps

| # | Gap | Severity | Why it matters |
|---|---|---|---|
| G1 | No database use case at all | **Critical** | The document's only "data" path is file upload; an operator with a warehouse has no page to read |
| G2 | No connection + scope quickstart | **Critical** | The product's core object (the grant) is undocumented outside a proposal |
| G3 | No tier/grant reference table | High | An operator cannot answer "what can this assistant do?" without reading PHP |
| G4 | No refusal-code troubleshooting | High | Refusals are the product's primary safety output; today they read as errors |
| G5 | No client-specific worked example | High | The `ideabits` deployment has no documented recipe |
| G6 | Quick Reference has no database row | Medium | The first table a new operator reads omits the capability entirely |
| G7 | `What's New` stops in September 2026 | **Critical** | The section that proves currency is itself stale |
| G8 | Counts and catalog version stale | **Critical** | Factual, checkable, and the fastest way to lose reader trust |
| G9 | No token/row-cap cost guidance | Medium | An unbounded read is a context-window denial of service before it is a bill |
| G10 | Compliance posture has no data-access mapping | Medium | Least privilege, minimisation and audit are the three things a reviewer asks about |
| G11 | Best Practices has no data-access item | Medium | "Separate read and write flows" exists for tools, not for grants |
| G12 | No anti-pattern library | High | Without one, operators reproduce the exact shapes the research rejected |
| G13 | Document History not extended | Low | Breaks the refresh ritual the fact sheet defines |
| G14 | No cross-links to 167, the folder README, the tool index or the changelog | Medium | The guide is the front door; it currently has no corridor |

### 173.2.3 What the document currently implies

Read end-to-end, Rev 3.2 teaches three data patterns: upload a file, call a REST endpoint, or ask a research tool. It does not teach *query a database*. That absence is not neutral — it pushes an operator toward the workaround the toolkit exists to replace: a custom snippet and a shared superuser credential pasted into an option. Proposal 167 §167.2.1 names that failure mode explicitly. The documentation gap is therefore a security gap with a delay.

---

## 173.3 What shipped in the window

### 173.3.1 Database toolkit — the headline

Shipped **1.2.25**, PR #8431. Verified surfaces:

| Concern | Where it lives | Note for the doc |
|---|---|---|
| Portable kernel (grammar, admission, shaping, refusals) | `addons/pro/lib/database/` (60 files, namespace `Nvoos\Database\`) | Ships **inside the Pro add-on** (D15), because a base+pro install has no `lib/` |
| Gate + adapters, registries, executor, writer, probe, audit | `includes/database/` | **"Base files, Pro runtime"** — the classes are in the core plugin tree but load only when the Pro kernel is present |
| Connection provider + resolver | `includes/connections/` (`rs:`, `db:`, `app:` namespaces) | One id space across Remote Sites and native records |
| The 13 tools | `addons/pro/includes/tools/database/` | Prefixed `db_` |
| Console + scope editor + live preview | `addons/pro/includes/rest/class-wp-mcp-ai-pro-database-console-rest-controller.php`, namespace `mcp-ai-pro/v1/database` | Four tabs: overview, audit, health, connection test; plus `POST /scopes`, `DELETE /scopes/{id}`, `POST /preview` |
| Schedule + workflow presets | `class-wp-mcp-ai-database-presets.php` | Five schedules, one workflow with `edges` |
| Settings page | `addons/pro/includes/admin/class-wp-mcp-ai-database-settings-page.php` | **NV oOS Pro → Database** |

**The "in the core" clarification.** The adapter layer genuinely lives in the core plugin tree (`includes/database/`, `includes/connections/`), which is why the toolkit is described internally as base files with a Pro runtime. It is **not** available in the free base build: availability requires the Pro kernel, the `enable_database_toolkit` toggle, at least one connection, and **PHP 8.2**. The guide must say this in one sentence, because "it's in core now" is exactly the sentence a customer will misread into a support ticket.

**The thirteen tools** (tier required, per the folder README):

| Slug | Tier | Purpose |
|---|---|---|
| `db_list_connections` | — | Scope-derived, redacted catalogue |
| `db_describe` | `metadata` | Scope-filtered schema; excluded columns absent |
| `db_profile_table` | `read` | ≤8 columns; sensitive columns skipped, not profiled |
| `db_explain` | `metadata` + `read` (`explain_analyze` for `analyze`) | Plan for a `db_select`-shaped request |
| `db_select` | `read` | Projection, filters, order, limit, keyset cursor |
| `db_aggregate` | `read` | Closed metric enum; no SQL |
| `db_search` | `read` | Declared searchable columns; wildcards escaped |
| `db_query` | `raw_sql` | One admitted `SELECT` / `WITH … SELECT`, prepared only |
| `db_export` | `export` | CSV/JSON to the host file store; checksum returned; async capable |
| `db_test_connection` | admin (`manage_options`) | Privilege introspection, `can_write`, `bypasses_rls` |
| `db_audit_tail` | admin (`manage_options`) | Templates and refusals, never bound values |
| `db_propose_write` | `propose_write` | Default off; counts affected rows, changes nothing |
| `db_apply_write` | `apply_write` | Default off; human approval, scope-version and row-count drift checks |

**What makes it documentable as a product rather than a script:**

- **Scope is data, not a parameter.** The model picks a connection id from a catalogue; the kernel applies tenant, schema, table, column, filter and caps. There is no `tenant_id` argument to widen.
- **Five enforcement layers.** Database role (L1) → admission (L2) → scope (L3) → shaping/caps (L4) → audit (L5). Layer 1 is the only one that fails safe; the doc must say so.
- **Refusals are typed.** 27 codes in `RefusalCode`, each with a stable string and an `isRetryable()` verdict — only lock, connection-limit, connection-unavailable and export-limit are retryable.
- **Audit is literal-free by default.** SQL templates, hashes, row counts, bytes, latency; refusal rows included; bounded ring of 500 on WordPress, append-only ledger on Laravel.
- **Writes are two-phase and absent unless opted in.** `enable_database_writes` is the first gate; the scope's tiers and a non-zero `max_affected_rows` are the second and third.
- **The site's own database is refused.** A connection resolving to `DB_NAME`/`DB_HOST` is rejected unless an administrator sets a warning-bearing override.

### 173.3.2 Other window items — the inclusion test

The window is large (1.1.82 → 1.2.26). A use-case guide should absorb only what changes a reader's decision. Applying that test:

| Item | User-visible? | Treatment in Rev 4.0 |
|---|---|---|
| Database toolkit (167) | Yes — new capability | Full use case + runbook (§173.7, §173.9) |
| Forms ingress core, Astro Bridge 1.3.0, Forge Bridge 0.4.0 (171) | Yes for site builders | One paragraph under §11 Site Building; no new section |
| Forge brand & composition, ECA Directory (172) | Yes for site builders | One row of evidence in §11; link to the forge skill |
| PHP floor split (8.1 plugin / 8.2 `lib/*` and DB toolkit) | Yes — a prerequisite | Prerequisites table + DB prerequisites |
| Laravel adapter relicensed proprietary | No for this guide's audience | Omit |
| Mirrors, commit identity, docs CI | No | Omit |
| Model catalog `2026.11.03` | Yes — costs | Full cost-table refresh |
| Content Graph 1.0.12, astro-velocity 0.4.2, astro-forge 0.3.0 | Yes — version table | Version table only |

Rule for the author: **if an item does not change what a reader does, it belongs in the changelog, not the guide.**

### 173.3.3 Corrections found while writing the guide (2026-11-30)

Three claims in this proposal and in 167 did not survive contact with the shipped 1.2.26 code. They are corrected in the guide and in the new runbook:

| # | Claim | Reality | Consequence |
|---|---|---|---|
| C1 | The admin page has four screens | It has **five tabs**: Connections, Scopes, **Write proposals**, **Audit**, Health | The guide must name `Audit`, not "Activity", and document the proposals tab |
| C2 | The Connections screen ships a role-SQL generator (167 §167.6.12) | **No generator exists** in 1.2.26 (no `CREATE ROLE` emitter in the admin page or the toolkit) | The guide carries the SQL templates itself; the runbook is the source of truth |
| C3 | `verify-ca` / `verify-full` are selectable | `ConnectionDescriptor` requires `sslrootcert` for those modes, and the 1.2.26 form **does not expose it** | Document `require` plus network controls, and record the CA requirement as a follow-up rather than promising the mode |

These are documentation defects, not code defects: the shipped behaviour is defensible (fail-closed validation, no half-tested generator), but a guide that describes an absent button wastes an operator's afternoon.

---

## 173.4 Industry standards applied

Each row is a requirement that changes a sentence in the guide, not background reading.

| # | Standard / source | Requirement it imposes | Consequence in Rev 4.0 |
|---|---|---|---|
| S1 | **OWASP Top 10 for LLM Applications 2025** — LLM02 Sensitive Information Disclosure, LLM06 Excessive Agency, LLM10 Unbounded Consumption | Minimise data exposure; constrain agency; bound consumption | Lead with masking, row filters and caps. Never present `db_query` as the default path. Document `max_rows`/`max_bytes` as a feature, not a limit |
| S2 | **OWASP MCP Security Cheat Sheet** | Enforce authorization and validate tool calls in trusted application code, independently of the model; least privilege; human approval for sensitive actions | State plainly: "the role, not the prompt, is what cannot write." Document approval as a control the operator owns |
| S3 | **NSA MCP Security CSI (May 2026)** | Least privilege for agent processes; deny unneeded access paths at runtime | Document the site-database refusal and the probe's `can_write`/`bypasses_rls` assertions as the runtime denial |
| S4 | **Cloud Security Alliance — Agentic MCP Security Best Practices v1** | Separate, hardened authorization service with its own access controls and audit | Explain the layering (kernel vs host vs database role) and why the audit trail is separate from the tool response |
| S5 | **MCP specification — Security Best Practices** | Scope-based least privilege; request scopes deliberately | Map tiers to per-tool capability; show which tool needs which grant |
| S6 | **Datadog Security Labs — Postgres MCP server case study** | A single `COMMIT` ended the read-only transaction; the remainder ran at full privilege | Include a one-paragraph "why not just `run_sql`" explanation; place raw SQL behind its own tier, default off |
| S7 | **Google MCP Toolbox for Databases** (predefined, parameterised tools) | "The model fills in the blanks of a query the operator wrote" beats "the model writes SQL" on correctness and safety | Make the structured grammar the documented path; present `db_query` as an exception with an owner |
| S8 | **NIST AI 600-1 (Generative AI Profile)** | Human oversight roles; data privacy; provenance and inventory | Document the approver role, the audit review cadence and the connection inventory as governance artefacts |
| S9 | **Diátaxis** (tutorial / how-to / reference / explanation) | Each page serves one need; do not blend a tutorial with a reference table | Split: §5.6 is tutorial + how-to; §6.6 is reference + explanation; the refusal table is reference and lives once |
| S10 | **Docs-as-code practice** (Vale-compatible rules, link checks in CI) | Style and links are testable, not aspirational | Add a link check and an optional Vale/Diátaxis pass to the validation plan (§173.11) |
| S11 | **ISO/IEC/IEEE 26511–26515 family** (user documentation management and design) | Instructions state prerequisites, steps, expected result and recovery | Every quickstart in Rev 4.0 ends with an expected result and a recovery line |

**What the standards do not license.** They do not license a compliance percentage, a "HIPAA certified" badge, or a guarantee that no bypass exists. The guide keeps its existing no-percentage stance and describes controls, not assurances.

---

## 173.5 Gap register → fix map

| Gap | Fix | Section | Effort |
|---|---|---|---|
| G1, G5 | New §5.6 including the ideabits worked example | §5 | 1.5 d |
| G2, G3 | Quickstart + tier table inside §5.6 | §5.6.2–5.6.4 | (included) |
| G4, G12 | Refusal reference + anti-pattern library | §5.6.7–5.6.8 | (included) |
| G6 | Quick Reference row | Overview | 10 min |
| G7 | Rewritten `What's New` (Appendix A) | Overview | 0.5 d |
| G8, G13 | Counts, catalog, versions, history row | Overview, Costs, Pro Features, History | 0.5 d |
| G9 | Cost subsection: tokens per 500-row page | Costs | 30 min |
| G10 | Compliance row: least privilege, minimisation, audit | Compliance Posture | 20 min |
| G11 | Two new best practices | Best Practices | 20 min |
| G14 | Cross-links + Next Steps | Whole doc | 30 min |
| — | Operator runbook | New §6.6 | 1 d |
| — | Fact sheet Rev 4.0 + claims ledger | Fact sheet | 0.5 d |

Total editorial effort: **~4.5–5 days**, detailed in §173.12.

---

## 173.6 Proposed structure

Insertion, not renumbering. The guide's numbering is already non-linear (`2.5`, `3.5`, `4.5`, `4.6`, `5.5`, `6.0`–`6.5`, `7.4`, `13.5`), so `5.6` and `6.6` fit the existing convention and avoid a 1,300-line renumber.

| Action | Location | Anchored to |
|---|---|---|
| Replace the `What's New` section and its heading date range | Overview | L48–63 |
| Add a `Database Analysis` row | Quick Reference table | after L88 |
| Insert **§5.6 Scoped Database Analysis and Reporting** | after §5.5 (L422) | new |
| Insert **§6.6 Database Toolkit Operations** | after §6.5 (L697) | new |
| Add three troubleshooting entries | Troubleshooting | L1215–1256 |
| Add two best practices | Best Practices | L1256–1304 |
| Add `Database Reads` cost subsection | Costs | before Cost Control Guidance |
| Add one compliance row | Compliance Posture | L1193–1215 |
| Add `Database Toolkit` to the non-SPA toolkit prose | Pro Features | L1069 |
| Add Rev 4.0 row | Document History | L1333 |
| Add links to 167, folder README, tool index, changelog | Next Steps | L1304 |

**TOC:** regenerate, do not hand-edit. The existing TOC is derived; a hand-edit will drift the anchor set.

**Pro Features precision:** the database toolkit has a **console manifest** (`addons/pro/includes/toolkits/manifests/database.json`), not an **SPA manifest** (`addons/pro/config/spa-manifests/`). It must be listed under "additional settings-page modules", not among the ten GA SPA-manifested toolkits. Getting this wrong inflates a count the fact sheet exists to protect.

---

## 173.7 Draft — §5.6 Scoped Database Analysis and Reporting

> This is lift-ready prose. Tables are deliberately compact so the section stays scannable.

### 5.6 Scoped Database Analysis and Reporting

**Required Tools:** Pro database toolkit (`enable_database_toolkit`), PHP 8.2+, `pdo_pgsql` / `pdo_mysql` / `pdo_sqlite`, at least one connection, a scope granting the assistant.

**What this lets an assistant do:** answer a question from a live PostgreSQL, MySQL, MariaDB or SQLite database — filter, aggregate, search, profile, explain and export — without ever being handed a write-capable credential and without the model authoring SQL.

**What it deliberately does not do:** it is not a SQL console, it does not target the WordPress site's own database, and it does not write unless an administrator enables a second, human-approved path.

#### 5.6.1 Prerequisites

| Requirement | Check | Failure symptom |
|---|---|---|
| Pro add-on active | Plugins screen | Toolkit absent from **NV oOS Pro → Database** |
| PHP **8.2+** | Site Health → Info → Server | Toolkit reports `unavailable` on an 8.1 site |
| `enable_database_toolkit` on | Settings → NV oOS → Pro | Tools absent from `db_list_connections` |
| A PDO driver for the engine | `php -m` | `db_extension_missing` on the first call |
| At least one connection | Database → Connections | `db_not_configured` |
| A scope naming this principal | Database → Scopes | `db_scope_not_allowed` |

#### 5.6.2 Quickstart (20 minutes)

1. **Create the database role first.** Use the role template in §6.6.5 on the target server as an administrator — the toolkit does not generate it. The role must not write, must not bypass RLS and must time itself out. *Do not skip this and reuse an application user.*
2. **Add the connection.** Engine, host, port, database, role, SSL mode. The password is stored as an encrypted blob or a `vault:`/`remote:` handle; a plaintext password is refused at save time.
3. **Test the connection.** Expect `reachable: true`, `can_write: false`, `bypasses_rls: false`. If `can_write` is true, stop — the role is wrong, not the toolkit.
4. **Create a scope.** Pick schemas and tables, deselect sensitive columns, set the mandatory row filter (for example `tenant_id = :tenant`), choose tiers, and set `max_rows`, `max_bytes`, `timeout_ms` and `max_affected_rows`.
5. **Preview the scope.** The Scopes screen runs the real kernel against the draft grant and shows the resolved statement template, masked columns and sample row count. This is the single highest-value check in the product — use it before an assistant ever calls.
6. **Bind the assistant.** On the assistant, enable the connection in the Remote Connections metabox, then attach only the read tools: `db_list_connections`, `db_describe`, `db_profile_table`, `db_select`, `db_aggregate`, `db_search`.
7. **Ask a question you already know the answer to.** Verify the answer, then open **Activity** and confirm one audit row with a template, a row count and a latency.
8. **Add a schedule.** From the presets, start with **Weekly Database Refusal Review** and **Daily Connection Health Sweep**. Both are read-only by construction.
9. **Write down the owner.** Name the person who reviews Activity weekly and the person who approves writes. If there is no second person, do not enable `enable_database_writes`.

**Expected result:** an assistant that answers a scoped question, one audit row per call, and a health sweep that would notice a widened grant the next morning.
**If it fails:** read the refusal code (§5.6.7) before changing anything. A refusal is a property of the request or the grant; retrying the same call is the wrong response.

#### 5.6.3 The five layers, and which one is the guarantee

```mermaid
flowchart TD
    A[Assistant or MCP client] --> B[db_* tool]
    B --> C[Tool base: principal from session context]
    C --> D[Connection resolver: rs: / db: / app:]
    D --> E[Scope: schemas, tables, columns, row filter, tiers, caps]
    E --> F[Grammar and admission: structured only, or an admitted SELECT]
    F --> G[Executor: BEGIN READ ONLY, prepared, deadline, byte cap]
    G --> H[(External database)]
    B --> I[Audit: literal-free template, hashes, counts]
    I --> J[Console: Activity and Health]
    H --> K[Database role: cannot write, cannot bypass RLS]
    K --> G
```

| Layer | Enforces | Fails safe? |
|---|---|---|
| L1 database role | No write grant exists | **Yes — this is the guarantee** |
| L2 admission | Structured grammar, or one admitted `SELECT` | No — courtesy refusal |
| L3 scope | Tables, columns, tenant filter, tiers | No — policy |
| L4 shaping | Row, byte, cell and deadline caps | No — budget |
| L5 audit | One row per call, including refusals | No — evidence |

The sentence the guide must contain verbatim: **"The database role is the control. Everything above it turns a hostile request into a clean refusal; none of it is what makes writing impossible."**

#### 5.6.4 Tiers

| Tier | Grants | Typical holder |
|---|---|---|
| `metadata` | `db_describe` | Every analyst assistant |
| `read` | `db_select`, `db_aggregate`, `db_search`, `db_profile_table` | Analyst assistant |
| `read_unmasked` | Unmasked sensitive columns | Named principal only |
| `explain_analyze` | `db_explain(analyze: true)` | Performance work only |
| `raw_sql` | `db_query` | A single named engineer, never a general assistant |
| `export` | `db_export` | Reporting assistant |
| `propose_write` | `db_propose_write` | Ops assistant, default off |
| `apply_write` | `db_apply_write` | Ops assistant, default off, human approval |
| `admin` | `db_test_connection`, `db_audit_tail` | Operator only (`manage_options`) |

#### 5.6.5 Worked examples

Each example shows the call and the operator check. Tool arguments are the canonical shapes from `TOOL_INDEX.md`.

**A. "What changed last month?"** — describe, then select.

```json
{ "tool": "db_describe", "arguments": { "connection": "warehouse" } }
```
```json
{
  "tool": "db_select",
  "arguments": {
    "connection": "warehouse",
    "relation": "reporting.orders",
    "columns": ["order_id", "placed_at", "total_minor"],
    "filters": [
      { "column": "placed_at", "op": "gte", "value": "2026-11-01" },
      { "column": "placed_at", "op": "lt",  "value": "2026-12-01" }
    ],
    "order": [{ "column": "placed_at", "direction": "desc" }],
    "limit": 100
  }
}
```
Expected envelope: `columns`, `rows`, `row_count`, `truncated`, `next_cursor`, `masked`, `elapsed_ms`, `audit_id`.
Operator check: `masked` names the columns the scope hid; `next_cursor` is present only when a single sort direction was supplied.

**B. "Revenue by region."** — aggregate, not select.

```json
{
  "tool": "db_aggregate",
  "arguments": {
    "connection": "warehouse",
    "relation": "reporting.orders",
    "group_by": ["region"],
    "metrics": [
      { "metric": "sum", "column": "total_minor", "alias": "revenue_minor" },
      { "metric": "count", "alias": "orders" }
    ],
    "filters": [{ "column": "placed_at", "op": "gte", "value": "2026-11-01" }],
    "limit": 20
  }
}
```
Why aggregate first: the model receives twenty rows, not twenty thousand, and the arithmetic happens where the data lives.
Note: `numeric`/`decimal` values return as strings, so currency never loses precision to a float.

**C. "Find the customer."** — search, not `LIKE` injection.

```json
{ "tool": "db_search", "arguments": { "connection": "warehouse", "relation": "public.customers", "term": "hansen", "limit": 20 } }
```
Only the scope's declared searchable columns are searched; `%` and `_` in the term are escaped as literals.

**D. "Why is this report slow?"** — explain without executing.

```json
{ "tool": "db_explain", "arguments": { "connection": "warehouse", "request": { "relation": "reporting.orders", "filters": [{ "column": "placed_at", "op": "gte", "value": "2026-01-01" }] }, "analyze": false } }
```
Start with `analyze: false`. `analyze: true` needs the `explain_analyze` tier because it executes the plan.

**E. "Send me the file."** — export with a checksum.

```json
{ "tool": "db_export", "arguments": { "connection": "warehouse", "relation": "reporting.monthly_kpi", "format": "csv", "async": true } }
```
The envelope returns `file`, `bytes`, `checksum` (`sha256:…`), `rows`, `truncated`, `masked`, `audit_id`. On a large relation, `async: true` hands off to the queue and the same tool reads the result back by `job_id`. **The assistant never emails or publishes the file** — that remains a separate, reviewed step.

**F. "Fix the wrong address."** — proposal, approval, apply.

```json
{ "tool": "db_propose_write", "arguments": { "operation": "update", "relation": "public.customers", "set": { "postcode": "10405" }, "filters": [{ "column": "customer_id", "op": "eq", "value": 4812 }], "rationale": "Customer reported a transposed digit; ticket 88213." } }
```
The response is a proposal id, a statement template and an affected-row count measured by the database. Nothing changed. A human then approves in the console; `db_apply_write` refuses if the scope version moved or the row count no longer matches.
**Do not publish a full end-to-end write recipe** (D-5). Document that the path exists, that it is off by default, and that it needs an approver.

#### 5.6.6 Result shaping

| Control | Default behaviour | Why it matters |
|---|---|---|
| `max_rows` | Scope cap wins over the call's `limit` | Bounds tokens and latency |
| `max_bytes` | Enforced during shaping, not after serialisation | Prevents a huge payload being built to be discarded |
| Cell cap | 16 KiB per value, explicit marker | A 4 MiB document column does not erase the result |
| Cursor | Keyset, not `OFFSET` | `OFFSET 10000` is a scan and a latency cliff |
| Numeric fidelity | Decimals return as strings | No float rounding in money columns |
| Timestamps | ISO-8601 with offset plus session timezone | No ambiguous local times |
| Truncation | `truncated` + `truncated_reason` (`max_rows`, `max_bytes`, `cell_cap`) | The answer says it is partial |

#### 5.6.7 Refusals

A refusal is a typed outcome, not an error to retry. The full table is Appendix B. Categories:

| Category | Examples | Operator action |
|---|---|---|
| Scope | `db_scope_not_allowed`, `db_scope_table_not_allowed`, `db_scope_column_not_allowed`, `db_scope_filter_unmappable` | Fix the grant, not the prompt |
| Tier | `db_tier_required` | Grant the tier deliberately, or change the question |
| Budget | `db_limit_exceeded`, `db_result_too_large`, `db_timeout` | Narrow the request or page with the cursor |
| Admission | `db_statement_not_admitted` | The request is not a read; do not rephrase it |
| Engine | `db_unsupported_metric`, `db_relation_not_found`, `db_column_not_found` | Model the question to what the engine can express |
| Operational | `db_connection_unavailable`, `db_connection_limit`, `db_lock_timeout` | **Retryable** — the only four |
| Integrity | `db_site_database_refused`, `db_read_only_violation` | Configuration or bug; escalate |

#### 5.6.8 Anti-patterns

1. **Sharing the application's database user.** The toolkit cannot enforce what the database has already granted. This is the whole design.
2. **Turning on `raw_sql` "just in case".** It converts a governed product into the shape the 2026 research broke. Grant it to one named engineer, or not at all.
3. **A scope with `tables: "*"`.** It defeats the allowlist and makes the audit unreadable.
4. **Retrying refusals with reworded arguments.** The code is stable; the grant is the variable.
5. **Letting the assistant choose the connection.** The catalogue exists so the model picks an id, never an endpoint.
6. **Exporting and emailing in one step.** Export produces a checksummed artefact; distribution is a separate reviewed action.
7. **Profiling a table with PII to "see what's there".** `db_profile_table` skips sensitive columns on purpose. Use `db_describe` for shape.

#### 5.6.9 Cost

A 500-row page at ~40 tokens per row is ~20k tokens before the model reasons about it. Three habits keep this linear:

- Aggregate before selecting. `db_aggregate` returns 20 rows where `db_select` returns 20,000.
- Page with `next_cursor`; never raise `max_rows` to "get it all".
- Profile with `db_profile_table` (null %, distinct, top-5) instead of sampling raw rows.

Cost rows belong in the Costs section as a short subsection referencing these three, not as a duplicate table.

---

## 173.8 The ideabits worked example

> In the guide this becomes **§5.6.10 Ideabits: a worked rollout**, placed after the cost note because it is a case study rather than a step. Appendices C–E stay in the proposal until the worksheet is complete, then move beside the case study or into `docs/operations/`.

### 173.8.1 Why this client

`ideabits` is a named site in the fleet gateway (alongside `sascha` and `demo`), with its own upstream credential and its own namespaced tool surface. That makes it the right first worked example for three reasons: it is real, its access path is already scoped per site, and a database read is the capability that turns its assistant from a content helper into an operations helper.

### 173.8.2 The rule that makes this honest

**No schema, column, row count or table name may be invented.** The example is written against a claimed worksheet (Appendix D), and every cell in that worksheet is filled by running a tool, not by inference. Until the worksheet is filled, the prose uses bracketed placeholders: `[ideabits_relation_orders]`, `[tenant_key]`, `[reporting_schema]`.

This is not pedantry. A use-case doc with a plausible-looking but wrong table name is worse than one with a placeholder, because the reader will paste it.

### 173.8.3 Verified discovery (2026-11-30)

The deployment was inspected read-only over WP-CLI. Two assumptions were wrong, and the corrections change the section:

| Fact | Verified value | How it was checked |
|---|---|---|
| Plugin | **1.2.22** — before the 1.2.25 toolkit release | `wp plugin list` |
| Toolkit | absent — no `includes/database`, no `wp_mcp_ai_database_*` options | filesystem check; option inventory |
| PHP | 8.2.36 | `php -r` |
| `pdo_pgsql` | loaded | `php -r` |
| Site database | MariaDB 10.11.20 | `SELECT VERSION()` |
| Connections / scopes | none | option inventory |
| Client data | per-client **PostgreSQL**, external | operator statement |
| Store plugin | WooCommerce not installed | `wp plugin list` |

**Correction 1 — the engine question is answered: PostgreSQL.** The site's MariaDB is not the target and cannot be — the toolkit refuses the application database. The guide therefore documents the Postgres bootstrap (`FORCE ROW LEVEL SECURITY`, a non-`BYPASSRLS` role, pinned `search_path`), not the MySQL one. The MariaDB notes remain only as the reason the site database is excluded.

**Correction 2 — this is a readiness case, not a live case.** The only blocker is version: at 1.2.22 the kernel and the thirteen tools do not exist. PHP 8.2, `pdo_pgsql`, and a per-client Postgres target already satisfy everything else. The case study is therefore written as "what is verified, what is missing, and the exact upgrade path" — which is more useful to an operator than a fabricated live run, and it validates the site-database refusal against a real deployment.

**Correction 3 — WooCommerce is irrelevant to this client.** The app was provisioned as a WooCommerce type, but the plugin is not installed. No job in the example may assume order or product tables.

### 173.8.4 Target design: one connection per client

| Object | Unit | Why |
|---|---|---|
| Connection | One per client PostgreSQL database | Isolation by credential, not by predicate |
| Scope | One per client, keyed to its connection | The grant is the reviewable object |
| Assistant | One analyst, one client for the first rollout | A multi-client catalogue makes `connection` mandatory on every call — correct, but harder to review on day one |
| Role | One read-only role per client database | Compromising one client does not reach another |

The propose-only write scope from the earlier draft is retained as an optional second phase; it is **not** part of the first rollout. The first rollout is read-only, full stop.

### 173.8.5 Assistant configuration

| Setting | Value | Reason |
|---|---|---|
| Name | `ideabits Data Analyst` | One job, one assistant |
| Tools | `db_list_connections`, `db_describe`, `db_profile_table`, `db_select`, `db_aggregate`, `db_search`, `db_export` | Seven tools; no `db_query`, no writes |
| Connections | One client connection (`ideabits_<client>`); a second client only after the first passes acceptance | A multi-client catalogue is supported, but review is per client |
| System prompt | Appendix C | Encodes "aggregate first", "cite the audit id", "a refusal is not a prompt to rephrase" |
| Model | A mid-tier reasoning model | Aggregation is cheap; the expensive part is the narrative |

### 173.8.6 Six jobs, each with an acceptance check

| # | Job | Tool chain | Acceptance check |
|---|---|---|---|
| 1 | Monthly client performance pack | `db_aggregate` → `db_export(format: csv)` | File checksum recorded; `masked` names the hidden columns; no email step |
| 2 | Content inventory audit | `db_describe` → `db_profile_table` | Every relation has a primary key, or is reported as missing one |
| 3 | Pipeline hygiene | `db_aggregate` (by stage, by owner) → `db_select` (stale rows, cursor) | Row count matches a manual count on the same filter |
| 4 | Support backlog triage | `db_select` with `order` + `next_cursor` | Two pages fetched without duplicates; `truncated_reason` correct |
| 5 | Slow-report diagnosis | `db_explain` (`analyze: false`) | Plan returned; no `explain_analyze` tier requested |
| 6 | Data-quality watch | `Monthly Data-Quality Profile` preset | Null-heavy columns named; sensitive columns listed as skipped |

### 173.8.7 Governance and cadence

| Ritual | Owner | Cadence | Evidence |
|---|---|---|---|
| Health sweep | Operator | Daily (preset) | `db_test_connection` output; flags `can_write`/`bypasses_rls` |
| Refusal review | Operator | Weekly (preset) | `db_audit_tail` grouped by code |
| Scope census | Operator | Weekly (preset) | Relations without a primary key |
| Write approval | Named human | Per proposal | Proposal id + approval + affected rows |
| Access review | Account owner | Quarterly | Who holds `raw_sql` and `read_unmasked` (expected: nobody) |

### 173.8.8 Exit criteria for the rollout

- One scoped question answered end-to-end with an audit row.
- Zero refusals caused by a missing grant after week one (refusals after that indicate scope drift, not user error).
- `can_write: false` and `bypasses_rls: false` on every probe, for four consecutive weeks.
- A two-client probe returns zero cross-client rows.
- The reporting pack produced twice from the schedule without a manual query.

---

## 173.9 Draft — §6.6 Database Toolkit Operations

An operator-facing runbook, distinct from the use case. Outline:

1. **Availability.** Three conditions plus PHP 8.2. `enable_oos_engine` is never one of them — that flag routes chat, it does not load classes. One sentence each; this is the most-asked support question.
2. **Distribution.** Kernel in the Pro add-on; adapters in `includes/database/`; provider contract in `includes/connections/`. State the base+pro consequence: the base build has no toolkit, correctly.
3. **Console.** Four tabs, what each answers, and the one warning: the scope editor stores a **version**, and a version bump appears in the audit tail. Edits are auditable.
4. **REST.** `mcp-ai-pro/v1/database` — `overview`, `audit`, `health`, `connections/{id}/test`, `POST /scopes`, `DELETE /scopes/{id}`, `POST /preview`. Confirm the list against the controller before publishing; do not document from this proposal.
5. **Role bootstrap.** Show the SQL template for both engines, with the three non-negotiables: no `SUPERUSER`, no `BYPASSRLS`, `default_transaction_read_only = on`. State plainly that the toolkit does not generate the role in 1.2.26.
6. **Probe expectations.** `can_write: false`, `bypasses_rls: false`, `server_version`, latency. A probe that reports otherwise is an incident, not a warning.
7. **Audit review.** What to look for: refusal spikes by principal, `raw_sql` calls, exports without a matching download, `db_read_only_violation` (never expected — it means L1 and L2 both failed).
8. **Remote Sites vs native.** One id space; a Remote Sites `database` record and a native record behave identically. No migration between providers.
9. **External clients.** Proposal 167 D13 keeps publishing scopes to `mcp.nvoos.pro` out of v1. Do **not** document a gateway path until that decision is revisited; mark the site-side assistant as the supported surface.
10. **Troubleshooting.** The three entries required by §173.10.

---

## 173.10 Cross-cutting edits

### Troubleshooting (three entries)

| Symptom | Cause | Fix |
|---|---|---|
| `db_extension_missing` on the first call | The server has no `pdo_pgsql` / `pdo_mysql` for that engine | Install the extension; the toolkit reports this rather than fataling |
| Assistant says "I can't access that table" | `db_scope_table_not_allowed` or `db_scope_column_not_allowed` | Edit the scope; do **not** ask the assistant to rephrase |
| Toolkit missing from **NV oOS Pro → Database** | PHP 8.1, toggle off, or no connection | Check the three availability conditions in order |

### Best Practices (two additions)

- **12. Grant by task, not by person.** A scope should answer "what does this assistant need to do its job", not "what is this person allowed to see". The narrower object is the one that can be reviewed.
- **13. Read the refusals weekly.** A refusal spike is the earliest signal that a scope is wrong, a prompt has drifted, or a credential has changed. It is also the signal the 2026 bypass research used to find vulnerable servers.

### Compliance Posture (one row)

| Control | Implementation | Evidence |
|---|---|---|
| Least privilege | Database role cannot write; scope narrows to tables/columns/rows; tier per tool | `db_test_connection` probe; scope record |
| Data minimisation | Column masking, row filter, row/byte/cell caps, aggregate-first guidance | `masked` in the response envelope |
| Auditability | One append-only record per call, including refusals; literal-free templates | `db_audit_tail`; console Activity |

### Quick Reference (one row)

| Use Case | Time | Cost | Difficulty | Templates / Surfaces |
|---|---:|---:|---|---|
| Database Analysis | 20–30 min | Varies (see §5.6.9) | Advanced | Database Toolkit (13 tools), console, 5 presets |

---

## 173.11 Fact sheet Rev 4.0

Update the fact sheet **first**, per its own §12 ritual. Values below are verified at 1.2.26.

| Measure | Rev 3.x | Rev 4.0 | How to recompute |
|---|---:|---:|---|
| Plugin / Pro version | 1.1.72 / 1.1.81 | **1.2.26** | `includes/bootstrap/constants.php`; `addons/pro/mcp-ai-wpoos-pro.php`; plugin header |
| Base tools | ~306 | **~360** | `CHANGELOG.md` `[1.2.26]` → Versioning |
| Pro tools | ~1,279 | **~1,402** | same |
| Total tools | ~1,585 | **~1,762** | same |
| Model catalog | `2026.09.05` | **`2026.11.03`** | `includes/data/model-catalog.json` → `version` |
| Catalog models / providers | 228 / 15 | **251 / 18** | parse the catalog |
| Addons | 27 / 31 / 33 (three different claims in the doc) | **33** | `ls addons/*/ -d \| wc -l` |
| Coding-time skills | 58 / 95 (two claims) | **95** | `ls .agents/skills -d \| wc -l` |
| Security classes | 12 | **12** | `includes/security/` |
| PHP floors | 8.1 | **8.1 plugin / 8.2 `lib/*` and DB toolkit** | `CHANGELOG.md` `[1.2.26]` |
| Database tools | — | **13** | `addons/pro/includes/tools/database/TOOLS_LIST.txt` |
| Database presets | — | **5 schedules + 1 workflow** | `class-wp-mcp-ai-database-presets.php` |
| Refusal codes | — | **27 (4 retryable)** | `RefusalCode.php` |
| GA SPA-manifested toolkits | 10 | **10** (verify; DB is a console manifest) | `ls addons/pro/config/spa-manifests/*.json` |
| Toolkit console manifests | — | count at merge | `ls addons/pro/includes/toolkits/manifests/*.json` |

**Stale-value sweep.** Extend the fact sheet's §12 search list with: `1.1.81`, `1.1.72`, `2026.09.05`, `228 models`, `15 shipping providers`, `~1,585`, `~1,279`, `~306`, `31 toolkits`, `58 coding-time skills`.

---

## 173.12 Validation plan

1. **Claim-by-claim evidence.** Every number and tool name in the new sections cites a file, a command, or a changelog entry (Appendix E). Prose without evidence does not ship.
2. **No invented client facts.** The ideabits section ships only with a completed Appendix D worksheet. Placeholders are explicit and bracketed.
3. **Link check.** All new links resolve: 167 proposal and implementation plan, `addons/pro/includes/tools/database/README.md`, `TOOL_INDEX.md`, `includes/database/README.md`, `docs/features/toolkit-mcp-servers.md`.
4. **TOC regeneration.** Regenerate; do not hand-edit. Verify heading levels are consistent with the existing H2/H3 pattern.
5. **Docs gates.** `composer run docs:check-folder-readmes` stays green. If a markdown linter is wired, run it on the changed file only.
6. **Security read-through.** The new section must not contain a bypass payload, a credential, a real hostname, or a full end-to-end write recipe. Describe classes of failure, not exploits.
7. **Client confidentiality.** No real table name, column name, customer row or screenshot from `ideabits` without written approval. Mask or rename in every example.
8. **Style.** Vale-compatible pass if available; otherwise the existing house rules (no percentage claims, no unqualified "secure", active voice, second person).
9. **Diátaxis check.** §5.6 reads as tutorial/how-to; §6.6 as reference/explanation. If a table appears in both, keep one and link.
10. **Peer review.** One engineer for accuracy, one operator who has actually authored a scope for usability. The second reviewer is mandatory — this is the only section written for a non-developer.

**Acceptance criteria (all must hold):**

- [ ] `What's New` names the 1.1.82 → 1.2.26 window and the database toolkit.
- [ ] No stale count remains anywhere in the file.
- [ ] §5.6 quickstart can be followed by an operator who has never seen the product.
- [ ] Every refusal code in Appendix B appears with an operator action.
- [ ] The five-layer statement ("the role is the control") appears verbatim.
- [ ] The ideabits section contains no unverified schema claim.
- [ ] The write path is described, gated and **not** given a step-by-step recipe.
- [ ] Cross-links resolve; TOC regenerated; Document History has a 4.0 row.
- [ ] Fact sheet Rev 4.0 committed before the guide.
- [ ] One operator has completed the quickstart and signed off.

---

## 173.13 Effort and sequencing

| Phase | Work | Effort | Blocks |
|---|---|---|---|
| D0 | Fact sheet Rev 4.0: versions, counts, catalog, new DB measures | 0.5 d | D1–D6 |
| D1 | `What's New`, Quick Reference row, version/cost/Pro-feature edits | 0.5 d | — |
| D2 | §5.6 use case (draft prose is in §173.7; needs editorial fit + examples) | 1.5 d | D4 |
| D3 | §6.6 operator runbook (verify routes and CLI against source first) | 1.0 d | — |
| D4 | ideabits worksheet, scope design, assistant config, six jobs | 0.5 d + client time | — |
| D5 | Troubleshooting, best practices, compliance, cross-links, TOC | 0.5 d | — |
| D6 | Validation and dual review | 0.5 d | — |
| **Total** | | **~5 days** | |

Sequencing note: D0 before everything, because writing prose against stale counts guarantees a second pass. D2 before D4, because the worksheet asks the client questions the use case already frames.

---

## 173.14 Risks and decisions

### Risks

| # | Risk | Mitigation |
|---|---|---|
| R1 | Inventing ideabits facts | Worksheet gate; bracketed placeholders; client sign-off on the worksheet |
| R2 | Over-promising safety | Describe controls, never guarantees; link the tests; keep the no-percentage stance |
| R3 | Publishing an exploit recipe | No payloads, no full bootstrap script inline, no end-to-end write walkthrough |
| R4 | Count drift during review | Freeze counts at D0; recompute at merge; single source is the changelog |
| R5 | Duplicating proposal 167 | Procedure in 5.6/6.6; contract and threat model stay in 167; link, do not copy |
| R6 | Client confidentiality | No real identifiers without approval; mask every example |
| R7 | Documenting an unshipped gateway path | Mark external access as out of v1 until D13 is revisited |
| R8 | A "reference" table drifting from code | Appendix B is generated from `RefusalCode.php` at review time, not hand-typed |

### Decision log

| # | Decision | Resolution |
|---|---|---|
| D-1 | Full refresh or database-only? | **Full Rev 4.0.** The counts and catalog are stale regardless; a partial update would leave two truths in one file |
| D-2 | New top-level section or subsections? | **§5.6 + §6.6.** Fits the existing non-linear numbering and avoids a 1,300-line renumber |
| D-3 | What leads the use case? | **Structured reads.** `db_query` appears as a gated exception |
| D-4 | How concrete is ideabits? | **Worksheet-gated.** No schema is asserted until verified by a tool run |
| D-5 | Publish a write recipe? | **No.** Document existence, gates and approval; stop before the step list |
| D-6 | Publish the refusal table? | **Yes, all 27**, with operator action and retryability |
| D-7 | Revision number | **4.0** — structural and factual refresh, not a count patch |
| D-8 | Gateway exposure | **Not documented** until 167 D13 is revisited |

---

## 173.15 Out of scope

- Any code change, including adding tool descriptions or docblocks.
- Laravel-facing documentation (the port exists; its audience is different).
- Screenshots and recordings (need a capture session on a live site with a masked dataset).
- Translation and the `.pot` pipeline.
- Marketing pages, wp.org listing copy, and pricing.
- The 2026 model-catalog editorial pass beyond the cost tables this guide owns.

---

## Appendix A — ready-to-paste `What's New` bullets

Replace the heading with **"What's New Since the Previous Doc Revision (September 2026 → November 2026)"** and use:

- **Scoped database access (Pro, 1.2.25)** — thirteen `db_*` tools for PostgreSQL, MySQL, MariaDB and SQLite. Structured queries by default; raw SQL behind its own grant; table, column and row-level scope; column masking; row/byte/cell caps; keyset pagination; a per-call audit trail; async CSV/JSON export with a checksum; two-phase writes off by default; five schedule presets and one workflow. Kernel in the Pro add-on, adapters in the core plugin tree, PHP 8.2+.
- **Tool count** — ~360 base + ~1,402 Pro (~1,762 total).
- **Model catalog `2026.11.03`** — 251 models across 18 providers; cost tables refreshed from the catalog.
- **Two PHP floors** — plugin 8.1, `lib/*` and the database toolkit 8.2.
- **Forms ingress** — shared gate ladder behind Forge Bridge 0.4.0 and Astro Bridge 1.3.0 (idempotency, bounded reads, proxy trust, rate-limit signalling).
- **Forged sites** — brand and composition gates, the ECA Directory as a managed reference site.
- **Content Graph / Astro** — content-graph 1.0.12, astro-velocity 0.4.2, astro-forge 0.3.0.

## Appendix B — refusal reference

Generated from `addons/pro/lib/database/src/Domain/Service/Database/RefusalCode.php` (27 cases). Publish as a table of `code | meaning | operator action | retryable`.

| Code | Retryable | Operator action |
|---|---|---|
| `db_not_configured` | No | Author a connection |
| `db_unknown_connection` | No | Check the id against `db_list_connections` |
| `db_connection_unavailable` | **Yes** | Probe; check network and credentials |
| `db_connection_not_a_database` | No | A scope cannot attach to an HTTP connection |
| `db_scope_not_allowed` | No | Grant a scope to this principal |
| `db_scope_table_not_allowed` | No | Add the relation to the allowlist |
| `db_scope_column_not_allowed` | No | Add the column, or drop it from the question |
| `db_scope_filter_unmappable` | No | The row filter cannot apply; fix the grant rather than widening |
| `db_tier_required` | No | Grant the tier deliberately |
| `db_statement_not_admitted` | No | The input is outside the read grammar |
| `db_unsupported_metric` | No | The engine cannot express the metric; change the question |
| `db_limit_exceeded` | No | Narrow the request; page with the cursor |
| `db_export_limit` | **Yes** | Wait for queued exports |
| `db_timeout` | No | Narrow the filter or add an index |
| `db_result_too_large` | No | Reduce columns or rows |
| `db_approval_required` | No | A human must approve the proposal |
| `db_write_affected_mismatch` | No | Re-propose; the data moved |
| `db_site_database_refused` | No | The site's own database is not a legal target |
| `db_extension_missing` | No | Install the PDO driver |
| `db_privilege_denied` | No | Fix the role's grants |
| `db_relation_not_found` | No | Check the relation name |
| `db_column_not_found` | No | Check the column name |
| `db_auth_failed` | No | Rotate the stored credential |
| `db_unknown_database` | No | Check the database name |
| `db_connection_limit` | **Yes** | Raise the limit or reduce concurrency |
| `db_lock_timeout` | **Yes** | Retry; investigate the competing transaction |
| `db_read_only_violation` | No | **Incident** — L1 and L2 both failed; escalate |

## Appendix C — ideabits analyst system prompt (draft)

```text
You are the ideabits data analyst. You answer business questions from the
scoped reporting database.

Rules, in order of precedence:
1. Aggregate before you select. Prefer db_aggregate over db_select. If you
   need rows, request the smallest projection that answers the question.
2. Never guess a table or column. Call db_describe first when the schema is
   not already in this conversation.
3. Treat a refusal as final. Do not rephrase the same request with different
   arguments. Report the refusal code and what it means for the user.
4. Page, do not expand. Use next_cursor. Never ask for a higher limit.
5. Cite the audit id for every query you run.
6. Never propose a write unless the user has explicitly asked for a data
   change, and never claim a change was applied. You may only propose.
7. If the answer is partial, say so and name the reason (max_rows,
   max_bytes, cell_cap).
8. Do not restate masked values, and do not infer them from other columns.
```

## Appendix D — ideabits discovery worksheet

| # | Fact to establish | How to establish it | Value |
|---|---|---|---|
| 1 | Engine and version | `db_test_connection` → `server_version` | |
| 2 | Role name and privileges | same → `role`, `can_write`, `bypasses_rls` | |
| 3 | Reporting schema(s) | `db_describe` | |
| 4 | Relations in scope | `db_describe` → `relation`, `is_view`, `primary_key` | |
| 5 | Tenant/owner key column | `db_describe` + one known query | |
| 6 | Sensitive columns | `db_describe` + policy owner | |
| 7 | Volumes | `db_profile_table` → `row_count` | |
| 8 | Reporting cadence | Account owner | |
| 9 | Approver for writes | Account owner | |
| 10 | Expected question set (top 10) | Account owner | |

## Appendix E — claims ledger

| Claim in the new section | Evidence |
|---|---|
| 13 tools and their tiers | `addons/pro/includes/tools/database/README.md`; `TOOL_INDEX.md` |
| Scope fields, masking, row filter, caps | `167-…-proposal.md` §167.6.3–6.7 |
| Five layers, role as the control | `167-…-proposal.md` §167.6.5; `includes/database/README.md` |
| Audit fields and literal-free templates | `167-…-proposal.md` §167.6.8; `[1.2.25]` |
| 28 refusal codes, 4 retryable | `RefusalCode.php` |
| Presets (5 schedules, 1 workflow) | `class-wp-mcp-ai-database-presets.php` |
| Console tabs, scope editor, preview | `167-…-implementation-plan.md` §0.2 |
| Async export + checksum | `TOOL_INDEX.md` → `db_export`; `[1.2.25]` |
| Availability rules, PHP 8.2 | `addons/pro/includes/tools/database/init.php`; `WP_MCP_AI_Db_Runtime`; `[1.2.25]` |
| Counts, catalog, versions | `CHANGELOG.md` `[1.2.26]` → Versioning |
| Standards citations | §173.4 sources |
