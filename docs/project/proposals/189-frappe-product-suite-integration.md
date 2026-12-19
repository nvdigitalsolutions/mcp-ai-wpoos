# Proposal 189 — Frappe Product Suite Integration

**Date:** 2026-12-05
**Status:** 🚧 In implementation — P0, P1, **P2** (reads and the two ERP transaction drafts) and P5 (Flow, via Proposal 190) shipped; **P3 shipped (Wiki, Gameplan, Raven and Suite reads)**; **P4 started (Builder and Education reads)**.
**Target:** NV oOS Base + Pro toolkits (`includes/tools/`, `addons/pro/includes/tools/`) and the Frappe bridge (Proposal 187).
**Companions:** [Proposal 187 — Frappe bridge](./187-frappe-bridge-proposal.md) · [Bridge validation plan](./187-frappe-bridge-bench-validation-plan.md) · [ERPNext MCP runbook](../../../examples/nvoos-frappe-bridge/docs/erpnext-mcp.md) · [Proposal 188 — Complete console](./188-complete-console-parity-plan.md) · skills `mcp-ai-wpoos-toolkit-creation`, `mcp-ai-sdk-v2-server-ops`, `design-elementor-mcp-connection`.

---

## 0. Executive summary

Frappe is no longer "an ERP with a website builder". It is a **suite of 20+ apps on one
metadata framework**, and the Framework 16 line (verified on the `develop` branch)
ships a **built-in MCP server** at `/api/v2/mcp`. That changes the integration calculus:

- We do **not** need one connector per product. One MCP connection per Frappe site
  exposes every installed app, because every app's data is DocTypes and every
  operation is either a document CRUD call or a whitelisted method call.
- The Product toolkits we build on top are **curation, not plumbing**: schemas,
  prompts, presenters, safe write flows and cross-product workflows.
- The Frappe bridge (Proposal 187) remains the **native surface**; the toolkits make
  the same estate usable from any NV oOS assistant, including WordPress and Laravel
  estates that will never host a Frappe UI.

The recommended shape is three layers:

| Layer | What it is | Where it lives | Effort |
|---|---|---|---|
| **Spine** | One Remote MCP App per Frappe site, using Framework's built-in MCP server. Read-only by default, per-assistant tool curation, OAuth scope `mcp`. | NV oOS Remote Sites + MCP Apps metabox | P0, 2–3 days |
| **Toolkits** | A `frappe` toolkit family with per-product domain tools (CRM, Helpdesk, HR, ERP, Insights, Learning, Lending, Raven, Suite, Wiki, Gameplan, Books, Builder, Education). | `addons/pro/includes/tools/frappe/<product>/` | P1–P3, 2–5 days each |
| **Surfaces** | Frappe-native chat/admin (bridge), Builder-embedded chat, Raven/Gameplan notifications, console pages. | Bridge (187/188), Builder, Remote Sites | P1+, per surface |

The first deliverable is deliberately small: **a read-only Frappe site connection that
can answer "what is in my estate?" for any installed app**, with no Frappe-side code
and no new credentials beyond a dedicated integration user.

---

## 1. What Frappe ships (verified 2026-12-05)

Source: <https://frappe.io/products>, <https://frappe.io/all-products>, the
`frappe` GitHub organisation, and each product page linked below.

### 1.1 Business apps

| Product | What it does | Licence | Primary integration surface |
|---|---|---|---|
| **ERPNext** | Accounting, procurement, sales, CRM, stock, manufacturing, projects, assets, POS, quality, support | GPL-3.0 | DocTypes + whitelisted reports/methods |
| **Frappe HR** | Recruitment, employee lifecycle, shifts/attendance, leave, expenses, performance, payroll, income tax | GPL-3.0 | DocTypes + payroll/attendance methods |
| **Frappe CRM** | Leads, deals, organizations, contacts, email/WhatsApp/call logging, follow-ups, forecasting | AGPL-3.0 | DocTypes + lead/deal methods |
| **Frappe Helpdesk** | Tickets, SLAs, assignment rules, KB, customer portal, telephony, feedback | AGPL-3.0 | DocTypes + ticket/SLA methods |
| **Frappe Learning** | Courses, batches, live classes, quizzes, assignments, certificates, payments, job board | AGPL-3.0 | DocTypes + enrolment/progress methods |
| **Frappe Insights** | BI: data sources, tables, queries, charts, dashboards, alerts | AGPL-3.0 | DocTypes + query execution methods |
| **Frappe Lending** | Loan products, operations, collateral, accounting, billing/tax, risk, co-lending | GPL-3.0 | DocTypes + loan/DPD methods |
| **Raven** | Workspaces, channels, threads, DMs, search, files, polls, workflow actions, APIs/webhooks | AGPL-3.0 | DocTypes + `raven.api.*` methods |
| **Frappe Books** | Small-business accounting: sales/purchases, inventory, POS, double-entry reports | AGPL-3.0 | DocTypes (standalone app, not ERPNext) |
| **Frappe Education** | Schools: students, programs, courses, schedules, assessments, fees, guardians | Other (verify per release) | DocTypes + assessment methods |

### 1.2 Productivity suite

**Frappe Suite** is one app containing seven products (<https://github.com/frappe/suite>):

| Module | What it does | High-value data |
|---|---|---|
| **Drive** | Files, folders, sharing, previews | File/Folder, share records |
| **Writer** | Collaborative documents (Yjs) | Writer Document |
| **Sheets** | Collaborative spreadsheets | Spreadsheet, cells |
| **Slides** | Presentations | Presentation, slides |
| **Meet** | Video meetings (mediasoup SFU) | Meeting, participants |
| **Mail** | JMAP mail client; Mailroom manages servers | Mail Account, Mailbox, Message |
| **Calendar** | Events and schedules | Calendar Event |

Suite replaces the standalone Drive/Writer/Sheets/Slides/Meet/Mail/Calendar apps; a
site cannot install both. **Wiki** (<https://frappe.io/wiki>, MIT) and **Gameplan**
(<https://frappe.io/gameplan>, AGPL-3.0) sit alongside Suite as separate collaboration
apps.

### 1.3 Developer tools and platform

| Product | What it does | Licence | Why it matters here |
|---|---|---|---|
| **Framework** | DocTypes, Desk, permissions, REST/RPC, OAuth, **built-in MCP server** | MIT | The integration spine; every app inherits its API and permission model |
| **Builder** | Visual website builder wired to Frappe data; "Bob" AI assistant; static HTML output | MIT | Customer-facing pages and embeds; a possible chat surface |
| **Frappe UI** | Vue/React component toolkit | MIT | Bridge and console UI consistency, not an integration target |

### 1.4 Infrastructure and libraries

| Product | What it does | Integration posture |
|---|---|---|
| **Frappe Cloud** | Managed hosting, installs, upgrades, backups, monitoring | Operational API/dashboard; **not** an assistant tool surface in Phase 1 |
| **Press** | Self-hosted multi-tenant control plane (sites, benches, servers, billing, marketplace) | Operational integration; evaluate API per contract |
| **Bench** | CLI for multi-tenant Frappe deployments | Used by the bridge harness; not a runtime tool |
| **Datatable / Charts / Gantt** | UI libraries | Embed in bridge/console when a native table/chart/timeline is needed |

> **Version note.** Framework 16 and ERPNext 16 are current on the public sites; the
> repository's bridge bench pins Framework 15 for validation. The built-in MCP server is
> verified on the `develop` branch (the Framework 16 line). A Framework 15 site has no
> built-in MCP server; use REST/RPC there, or the deprecated `frappe_mcp` app only for a
> spike, never for a product dependency.

---

## 2. Integration standards and constraints

### 2.1 The Frappe built-in MCP server (the spine)

Verified from `frappe/frappe` `develop`, directory `frappe/mcp/` on 2026-12-05:

| Property | Value |
|---|---|
| Endpoint | `/api/v2/mcp` (`frappe/mcp/access.py`) |
| OAuth scope | `mcp` |
| Protocol | Streamable HTTP; **dual-era** — legacy `initialize` for 2025-era clients and `server/discover` for modern clients (`server.py`) |
| Tools | 13 built-ins (`tools/__init__.py`): `search_doctypes`, `get_doctype_schema`, `search_methods`, `get_method_schema`, `list_document_methods`, `list_documents`, `get_document`, `count_documents`, `create_document`, `update_document`, `delete_document`, `call_method`, `call_document_method` |
| Permission model | Every tool runs as the authenticated Frappe user; DocType reads/writes obey standard DocPerms and user permissions |
| Method tools | `search_methods`, `get_method_schema`, `list_document_methods`, `call_method`, `call_document_method` are **only registered for users with the `System User` role** |
| Site policy | MCP access requires `System User` **or** a role listed in the System Settings `additional_mcp_roles` field (`access.py`) |
| Input validation | Strict Pydantic models (`extra="forbid"`, no coercion); compact JSON Schema |

**Consequences for the design:**

1. **Schema discovery is mandatory.** The toolkits must call `search_doctypes` /
   `get_doctype_schema` and cache a fingerprint instead of hard-coding field names.
   This survives Frappe version drift and custom fields.
2. **Roles, not credentials, are the boundary.** A dedicated integration user with the
   smallest role set is the correct identity. Never Administrator.
3. **Method tools are broad.** `call_method` can reach any whitelisted method the user
   may execute. Treat it as an opt-in capability for trusted assistants; read-only
   document tools are the default.
4. **Website users need `additional_mcp_roles`.** A portal user with only, say,
   "Customer" is denied MCP unless that role is added to the site setting. This is the
   lever for customer-scoped assistants.

### 2.2 REST/RPC fallback

For Framework 15 sites, or where OAuth is not available, Frappe's REST surface is the
fallback: `/api/resource/<DocType>` (CRUD), `/api/method/<dotted.method>` (RPC), token
auth as `Authorization: token <key>:<secret>`. It is the same permission model and the
same data; only the transport differs. The repo already documents the auth mapping in
[`examples/nvoos-frappe-bridge/docs/erpnext-mcp.md`](../../../examples/nvoos-frappe-bridge/docs/erpnext-mcp.md).

That runbook also evaluates third-party ERPNext MCP servers. They remain valid for
Framework 15 sites, but a Framework 16 site should use the built-in server instead:
one less service to run, patched with Frappe, and the same permission model. Update the
runbook as part of P0 so operators are not offered two competing paths.

### 2.3 NV oOS surfaces this integrates with

| Surface | Role in this proposal |
|---|---|
| **Remote Sites → `mcp_server`** | One connection per Frappe site; the built-in MCP endpoint |
| **MCP Apps metabox** (`includes/assistants/metaboxes/class-wp-mcp-ai-metabox-mcp-apps.php`) | Per-assistant tool curation; auth types `none`, `bearer`, `basic`, `header`, `oauth` with an OAuth web login flow |
| **Assistant credentials + roles** | Who the assistant is; combined with Frappe roles for least privilege |
| **Pro toolkits** | Domain tools, prompts, presenters, write flows (`addons/pro/includes/tools/frappe/…`) |
| **Workflows / Pro Schedules** | Polling, digests, cross-product orchestration |
| **Frappe bridge** (Proposal 187) | Native chat/admin surface inside Frappe; no credential in the browser |
| **SSRF guard, audit, cost tracker, concurrency guard** | Apply unchanged to every Frappe call |

### 2.4 Licence boundary (non-negotiable)

Frappe's business apps are GPL-3.0 or AGPL-3.0; Framework, Builder, Wiki and Frappe UI
are MIT. NV oOS's plugin and the Frappe bridge are separate programs:

- **Integrate over the network.** No Frappe source is copied into the plugin, the Pro
  addon or the proprietary bridge.
- **AGPL is a network-use licence.** If we modify an AGPL app and make it available to
  users over a network, those modifications must be offered under AGPL. A proprietary
  Frappe app that *calls* an AGPL app's API is not a derivative work; one that imports
  its Python modules is.
- **Toolkits are clean-room wrappers.** They speak MCP/REST and contain only NV oOS
  code. Contract fixtures replay Frappe responses; they do not embed Frappe code.
- **The bridge stays proprietary** (Proposal 187). It never links Frappe app modules;
  it calls the NV oOS REST contract, and Frappe apps are separate installs.

### 2.5 Data minimisation and read-first

The bridge doctrine carries over:

1. **Read-only by default.** Writes require an explicit toolkit capability, a role, and
   an approval flow.
2. **Project, don't forward.** Presenters return named fields, never a raw upstream
   document. PII and payroll/health fields are redacted by default.
3. **No mirroring.** NV oOS stores no Frappe DocType copy; the site remains the source
   of truth.
4. **Bounded responses.** Pagination, field projection, and row caps belong in the tool,
   not in the prompt.

---

## 3. Reference architecture

```mermaid
flowchart LR
    subgraph NV["NV oOS"]
        A[Assistant] --> T[Frappe toolkit tools]
        T --> M[MCP client / Remote Site]
        T --> W[Workflows and schedules]
        B[Bridge chat UI] --> API[Bridge Python client]
        R[Presenters and redaction]
    end

    subgraph F["Frappe site"]
        S[built-in MCP server /api/v2/mcp]
        P[DocPerm + roles + user permissions]
        D[(DocTypes of every installed app)]
        X[Whitelisted methods and reports]
        S --> P --> D
        S --> X
    end

    M -->|OAuth scope mcp| S
    API -->|NV oOS REST contract| N[NV oOS WordPress or Laravel]
    W --> M
    R --- T
```

### 3.1 Tiers

| Tier | Scope | Frappe-side code | NV oOS-side code | When |
|---|---|---|---|---|
| **T0 — Spine** | Any installed app, generic document reads | None | Remote Site + MCP App + prompts | P0 |
| **T1 — Domain toolkits** | Named reads/writes per product with safe defaults | None (uses document tools + whitelisted methods) | Toolkit classes, presenters, schemas | P1–P3 |
| **T2 — Native surfaces** | Chat/admin inside Frappe; Builder embeds; Raven notifications | Bridge app (187) + optional small app | Bridge client, embeds | P1+ |
| **T3 — Orchestration** | Digests, approvals, cross-product automations | Optional webhooks/scheduled jobs | Workflows, schedules, email/social tools | P2+ |

### 3.2 Identity and tenancy

| Model | Frappe identity | When to use |
|---|---|---|
| **Service assistant** | One integration user per assistant or per tenant, roles = exactly what the toolkit needs | Default; simplest audit story |
| **Per-user delegation** | Each NV oOS user maps to a Frappe user via OAuth | When Frappe permissions must follow the human (e.g. HR self-service) |
| **Customer-scoped portal** | Website user + `additional_mcp_roles` containing a scoped role | Customer portals, LMS learners, Helpdesk requesters |

Multi-site Frappe estates (one site per tenant) are the recommended tenancy boundary:
one Remote Site connection per site, one credential per site, no cross-site cache keys.

---

## 4. Per-product integration design

Each section follows the same shape: what the product holds, what an assistant should
do with it, how the integration works, and the proposed tools. Tool slugs are
**proposed**; they follow the repo's `snake_case` convention and the `frappe_` prefix to
avoid collisions with the existing 56 Pro toolkits.

> **DocType names are examples, not a contract.** Every toolkit must discover the
> installed schema at connection time (`search_doctypes` → `get_doctype_schema`) and
> degrade gracefully when a product is absent or a field was renamed.

### 4.1 ERPNext

**Holds:** Item, Bin, Stock Ledger Entry, Warehouse, Sales Order/Invoice, Purchase
Order/Invoice, Payment Entry, Journal Entry, Account, Cost Center, Work Order, BOM, Job
Card, Project, Task, Timesheet, Asset, Quality Inspection, Customer, Supplier, Company,
POS Invoice.

**High-value assistant use cases**

- "What is my stock position for SKU X across warehouses, and what is committed?"
- "Which sales invoices are overdue, by customer and ageing bucket?"
- "Draft a purchase order for the reorder list, with the last supplier price."
- "Explain the variance between the production plan and actual work-order output."
- "Which projects are over budget, and what is the unbilled Timesheet value?"
- "Summarise this month's P&L and flag accounts moving more than 20%."
- "Which assets are due for maintenance or depreciation this quarter?"

**Integration:** document tools for reads; `call_method` for reports and aggregates
(`frappe.client.get_count`, report methods, `erpnext.*` whitelisted helpers). Writes
(PO, invoice, payment) are **two-step**: draft → approval → submit, never a blind
`create_document` into a submitted state.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_erp_lookup_item` | read | Item + price + stock summary; schema-discovered fields |
| `frappe_erp_stock_position` | read | Bin/SLE aggregate; warehouse filter |
| `frappe_erp_ar_ageing` | read | Sales Invoice ageing by customer/company |
| `frappe_erp_ap_ageing` | read | Purchase Invoice ageing |
| `frappe_erp_project_health` | read | Budget vs actual, timesheet value |
| `frappe_erp_financial_summary` | read | P&L / balance sheet snapshot via report method |
| `frappe_erp_draft_purchase_order` | write-draft | Creates a draft only; approval before submit |
| `frappe_erp_create_quotation` | write-draft | From a CRM deal or a free-form request |
| `frappe_erp_reorder_suggestions` | read | Reorder level vs projected stock |

Shipped from this table: `frappe_erp_lookup_item`, `frappe_erp_stock_position`,
`frappe_erp_ar_ageing`, `frappe_erp_ap_ageing`, `frappe_erp_project_health`,
`frappe_erp_financial_summary`, `frappe_erp_reorder_suggestions`,
`frappe_erp_draft_purchase_order` and `frappe_erp_create_quotation`. P2 is
complete.

**Risks:** currency and company context; ERPNext's accounting invariants (never create
a ledger entry directly); report method drift between v15/v16.

### 4.2 Frappe HR

**Holds:** Employee, Attendance, Employee Checkin, Leave Application/Allocation,
Holiday List, Salary Slip, Salary Structure, Payroll Entry, Expense Claim, Employee
Advance, Job Opening/Applicant/Interview, Appraisal, Goal, Shift Assignment.

**High-value use cases**

- "Who is on leave next week, and which teams are short-staffed?"
- "Summarise attendance exceptions for the month by department."
- "How many leave applications are pending my approval, and what is the policy balance?"
- "Draft an expense-claim reminder to everyone with unsubmitted claims."
- "What is the payroll cost variance versus last month, by department?"
- "Which roles have open job openings, and where are candidates in the pipeline?"

**Integration:** reads are document queries; approvals use `call_document_method` on
the Leave Application / Expense Claim workflow, or `call_method` for the standard
workflow action. Payroll and salary data are **sensitive**: redact amounts unless the
assistant is explicitly granted the payroll capability; never expose bank accounts.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_hr_who_is_away` | read | Leave + holiday overlap; department filter |
| `frappe_hr_attendance_exceptions` | read | Late/absent/checkin gaps |
| `frappe_hr_pending_approvals` | read | Leave/expense claims assigned to the user |
| `frappe_hr_approve_leave` | write | Approval gate + role check; audited |
| `frappe_hr_payroll_summary` | read-sensitive | Department totals; explicit capability |
| `frappe_hr_recruitment_pipeline` | read | Openings → applicants → interviews |

**Risks:** GDPR/PII; payroll data residency; approval authority must map to the Frappe
user, not the NV oOS user, unless per-user delegation is used.

### 4.3 Frappe CRM

**Holds:** Lead, Deal, Organization, Contact, CRM Note, CRM Task, CRM Call Log; email,
WhatsApp, telephony and Facebook lead sources; deal stages and forecasting.

**High-value use cases**

- "What changed in the pipeline since Monday, and which deals slipped?"
- "Which leads have no follow-up in 7 days? Draft a nudge."
- "Summarise the last email/WhatsApp thread on this deal."
- "Log this call note on the deal and schedule the next task."
- "Forecast this quarter from open deals, weighted by stage probability."
- "Enrich this lead from its website and propose a qualification."

**Integration:** document reads; `call_method` for pipeline aggregates; writes are
draft notes/tasks/follow-ups. Converting a lead to a deal or creating a quotation should
call the CRM/ERPNext methods rather than hand-building linked documents.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_crm_pipeline_digest` | read | Stage deltas, slipped deals, forecast |
| `frappe_crm_stale_leads` | read | No activity in N days |
| `frappe_crm_log_activity` | write | Note/task/call log; idempotency key |
| `frappe_crm_deal_thread` | read | Email/WhatsApp/call history projection |
| `frappe_crm_create_quotation` | write-draft | Requires ERPNext; links the deal |
| `frappe_crm_convert_lead` | write | Two-step; confirms organization/contact |

**Overlap:** the existing Pro `crm` toolkit is a WordPress-native CRM. Do **not** merge
the two data models. The Frappe toolkit must state clearly that it operates on the
Frappe site; a future "CRM sync" is a separate, explicit integration with consent.

### 4.4 Frappe Helpdesk

**Holds:** HD Ticket, HD Agent, HD Team, HD Service Level Agreement, HD Ticket
Priority/Status, HD Article (KB), HD Article Category, HD Customer.

**High-value use cases**

- "Summarise open tickets by SLA risk and team; who is overloaded?"
- "Find similar resolved tickets and propose a reply from the KB."
- "Draft a status update for a customer with three open tickets."
- "Merge duplicates and reassign this ticket with a note."
- "Which KB articles are missing for this month's top ticket themes?"

**Integration:** reads via document tools; reply/assignment/merge via ticket methods;
KB search via `HD Article` full-text fields or the site's search method. Customer-facing
replies require an approval gate and a tone/policy check.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_helpdesk_sla_risk` | read | Breach/near-breach, team load |
| `frappe_helpdesk_ticket_digest` | read | Per customer/status/priority |
| `frappe_helpdesk_suggest_reply` | read | KB + similar-ticket retrieval; no send |
| `frappe_helpdesk_reply` | write | Approval + policy gate; audited |
| `frappe_helpdesk_merge_tickets` | write | Destructive; two-step confirm |
| `frappe_helpdesk_kb_gap_report` | read | Theme clustering from tickets |

**Overlap:** the Pro `project-management` toolkit has incident/task tools but not a
Helpdesk model. Keep the Frappe ticket as the source of truth.

### 4.5 Frappe Learning

**Holds:** LMS Course, Chapter, Lesson, Batch, Enrollment, Quiz, Question, Assignment,
Certificate, Job, Payment.

**High-value use cases**

- "Which learners are at risk of not finishing this batch, and why?"
- "Summarise quiz question difficulty and the lessons where people get stuck."
- "Draft a nudge to learners who have not started; schedule it."
- "Generate a course outline from our internal documentation (Wiki/Drive)."
- "Which certificates are ready to issue, and who is open to work?"
- "Compare cohort completion and revenue for this quarter."

**Integration:** document reads; progress/assessment methods; writes limited to
announcements and draft course content. Issuing certificates and payments must go
through the app's own methods, not direct document inserts.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_learning_batch_health` | read | Completion, at-risk learners, quiz stats |
| `frappe_learning_draft_course` | write-draft | Creates draft course/chapters/lessons |
| `frappe_learning_announce` | write | Batch announcement; approval for paid cohorts |
| `frappe_learning_certificate_status` | read | Issued/pending; eligibility |
| `frappe_learning_revenue_summary` | read | Paid cohorts, coupons, refunds |

### 4.6 Frappe Insights

**Holds:** Data Source, Table, Query/Workbook, Chart, Dashboard; SQL over connected
databases and Frappe site data.

**High-value use cases**

- "Run the 'Monthly revenue by channel' query and explain the trend."
- "Which dashboard alerts fired this week, and what changed?"
- "Create a chart for support volume by team from this query."
- "Compare this month's KPIs to the dashboard's targets."
- "Turn this analysis into a narrative for the board deck."

**Integration:** reads via query/chart/dashboard documents and the query execution
method. Running arbitrary SQL is a **privileged** capability: require an explicit
toolkit capability, a read-only data source, a row cap, and an audit entry. Never let a
prompt supply a raw SQL string to production without review.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_insights_run_query` | read-privileged | Query reference, not raw SQL; row cap |
| `frappe_insights_dashboard_snapshot` | read | Values + deltas for named charts |
| `frappe_insights_list_alerts` | read | Triggered alerts and recipients |
| `frappe_insights_create_chart` | write-draft | Draft chart; human publishes |

### 4.7 Frappe Lending

**Holds:** Loan Product, Loan Application, Loan, Loan Disbursement, Loan Repayment,
Interest Accrual, Loan Security/Pledge, Loan Demand, Restructuring; DPD/NPA.

**High-value use cases**

- "Summarise the loan book by product, DPD bucket and collateral coverage."
- "Which repayments are overdue, and what is the collection priority?"
- "Draft a restructuring proposal for this account with the policy checks."
- "Explain the interest accrual for this loan this month."
- "Which loans are approaching maturity or a rate reset?"

**Integration:** reads are document queries and report methods; writes (disbursement,
restructuring, write-off) are **high-risk** and must go through the app's workflow with
dual approval. Treat any lending write as a destructive operation gate.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_lending_book_summary` | read | Product/DPD/collateral |
| `frappe_lending_overdue_queue` | read | Priority by DPD and exposure |
| `frappe_lending_loan_explain` | read | Accrual/repayment schedule projection |
| `frappe_lending_draft_restructure` | write-draft | Policy checks; approval required |

### 4.8 Raven

**Holds:** workspaces, channels, threads, DMs, messages, files, polls, workflow actions;
APIs and webhooks; Frappe HR sync.

**High-value use cases**

- "Post the daily Helpdesk/ERP digest to #ops."
- "Turn this discussion into a task or a document."
- "Approve this workflow action from the channel thread."
- "Summarise what was decided in #project-x this week."
- "DM the on-call engineer with the incident summary."

**Integration:** Raven is a **delivery channel** first: outbound notifications via its
API/webhook. Reading messages requires explicit consent and retention rules; do not
index private channels by default. Workflow actions map to the underlying document
method, with the Raven user's permissions.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_raven_send_message` | write | Channel/DM; rate-limited; audited |
| `frappe_raven_channel_digest` | read-consented | Opt-in channel only |
| `frappe_raven_workflow_action` | write | Wraps the underlying document action |

### 4.9 Frappe Suite

One app, seven modules. Integrate per module, not as a monolith.

| Module | Use cases | Integration | Posture |
|---|---|---|---|
| **Drive** | Find a file, summarise a document, attach a generated report, share a folder | File/Folder reads; upload via file API | Read + share; uploads draft |
| **Writer** | Draft a memo/report into a Writer document; comment on a paragraph | Document create/update; comments | Draft writes |
| **Sheets** | Read a sheet range, append rows, explain a formula | Spreadsheet read/append; formula-aware projection | Read + append |
| **Slides** | Generate a deck outline; fill slides from a report | Presentation/slide writes | Draft writes |
| **Meet** | Create a meeting link, summarise attendance (not recordings by default) | Meeting create; participant reads | Write (meeting), read (attendance) |
| **Mail** | Triage the inbox, draft replies, file messages, summarise a thread | JMAP client / Mail DocTypes; **never store credentials** | Read + draft; send approval |
| **Calendar** | Find a slot, create an event, reschedule with consent | Calendar Event CRUD | Write with approval |

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_suite_find_file` | read | Drive search; permission-aware |
| `frappe_suite_draft_writer_doc` | write-draft | Creates a Writer document |
| `frappe_suite_read_sheet` | read | Range projection, row cap |
| `frappe_suite_append_sheet_rows` | write | Idempotency key |
| `frappe_suite_draft_deck` | write-draft | Slide outline + content |
| `frappe_suite_create_meeting` | write | Returns join link; no recordings |
| `frappe_suite_mail_triage` | read | Thread summary; no attachment exfiltration |
| `frappe_suite_mail_draft_reply` | write-draft | Send requires approval |
| `frappe_suite_schedule_event` | write | Conflict check; approval optional |

**Risks:** Suite's Mail uses JMAP and Mailroom; a site without Suite Cloud is still
usable for mail/calendar if `server_url` is set. Never take cluster admin credentials.
Drive/Writer/Sheets are collaborative; writes need conflict awareness (Yjs), so prefer
append/comment over blind overwrite.

### 4.10 Frappe Wiki

**Holds:** Wiki Page, Wiki Space, revisions, page patches/approval, feedback.

**High-value use cases**

- "Answer from our internal wiki, with citations to the page and revision."
- "Draft a new runbook from this incident's tickets and chat."
- "Propose an edit to the onboarding page; route it for approval."
- "Which pages are stale or contradicted by newer docs?"

**Integration:** reads via page search/space queries; writes create a **patch** that
requires approval, never a direct publish. This maps cleanly to the repo's knowledge
tooling (OKF/Content Graph) as a source connector, not a mirror.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_wiki_search` | read | Space/path filter; revision id |
| `frappe_wiki_read_page` | read | Markdown projection |
| `frappe_wiki_propose_edit` | write-patch | Approval flow; diff returned |
| `frappe_wiki_stale_pages` | read | Age vs linked-doc activity |

### 4.11 Gameplan

**Holds:** teams, projects, discussions, tasks, comments, pages; RediSearch.

**High-value use cases**

- "What decisions were made in the platform project this month?"
- "Create a task from this discussion and assign it."
- "Summarise open discussions with no reply."
- "Post the weekly project digest."

**Integration:** reads via discussion/task queries and search; writes create
discussions/tasks/comments. It is a **conversation source**: useful for RAG, but only
for projects the integration user can see.

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_gameplan_project_digest` | read | Decisions/open threads |
| `frappe_gameplan_create_task` | write | Discussion link required |
| `frappe_gameplan_post_update` | write | Approval optional |

### 4.12 Frappe Books

**Holds:** sales/purchases, invoices, payments, items, stock, POS, journal entries,
chart of accounts, P&L/balance sheet/trial balance.

**When to use:** small businesses that do not run ERPNext. The assistant use cases are a
subset of ERPNext's accounting ones, with a simpler schema.

**Integration:** same spine; a separate connection per Books site. Do not attempt to
run ERPNext and Books accounting against the same company.

| Proposed tool | Posture |
|---|---|
| `frappe_books_financial_summary` | read |
| `frappe_books_overdue_invoices` | read |
| `frappe_books_draft_invoice` | write-draft |

### 4.13 Frappe Builder

**Holds:** pages, components, templates, assets, published static HTML; "Bob" AI;
Figma plugin; scripts.

**High-value use cases**

- "Generate a landing page from this campaign brief, using our brand tokens."
- "Turn this product list into a page with one block per record."
- "Audit published pages for missing meta descriptions or slow images."
- "Embed the NV oOS chat widget on the customer portal page."

**Integration:** two directions:

1. **Builder as a surface:** Builder pages can host the NV oOS chat embed (a script
   tag + a public guest token), giving customer-facing assistants without a WordPress
   theme.
2. **Builder as a target:** the assistant drafts page content/blocks via the Builder
   API or a whitelisted method. Publishing is a human action.

Note that Builder already ships "Bob"; position NV oOS as the **estate-aware** assistant
(ERP/CRM/Helpdesk data), not a replacement for Bob's page editing.

| Proposed tool | Posture |
|---|---|
| `frappe_builder_page_audit` | read |
| `frappe_builder_draft_page` | write-draft |
| `frappe_builder_publish_page` | write-publish (approval) |

### 4.14 Frappe Education

**Holds:** Student, Applicant, Program, Course, Course Schedule, Assessment Plan/Result,
Fees, Guardian, Instructor.

**High-value use cases:** admissions pipeline summaries, timetable queries, assessment
completion, fee follow-ups, guardian communication drafts.

**Integration:** the same spine; because Education is a separate app, the toolkit is
thin — schema discovery plus a handful of named reports. Prioritise only if a customer
runs Education.

### 4.15 Frappe Framework (platform)

Framework is both the transport and a product surface:

- **Custom apps:** every customer app is DocTypes + methods, so the spine covers it with
  zero bespoke work. The toolkit should expose `frappe_search_doctypes` and
  `frappe_describe_doctype` so an assistant can explore an unknown app.
- **Reports and print formats:** read report definitions and generated output.
- **Workflows:** approve/reject via `call_document_method`.
- **Webhooks/notifications:** outbound events into NV oOS schedules (poll) or Raven.
- **Files:** attach generated documents to a DocType (respect private/public rules).

| Proposed tool | Posture | Notes |
|---|---|---|
| `frappe_search_doctypes` | read | Natural-language → DocType candidates |
| `frappe_describe_doctype` | read | Fields, links, permissions summary |
| `frappe_list_reports` | read | Standard/query reports |
| `frappe_run_report` | read | Named report + filters; row cap |
| `frappe_workflow_action` | write | Underlying document method |

### 4.16 Frappe Cloud and Press

These are **operational**, not conversational:

- **Frappe Cloud:** site inventory, plan/usage, backups, upgrade status. Useful for an
  ops assistant ("which sites are on an unsupported release?"), but access is
  account-level and should be a separate, tightly scoped credential.
- **Press:** multi-tenant control plane. Evaluate its API for provisioning and
  monitoring; do not expose billing or credential operations to assistants.

Recommendation: **out of scope for the product toolkits**; handle as an infrastructure
integration in the ops runbook (Proposal 187's deployment track), not as chat tools.

### 4.17 Libraries (Bench, Datatable, Charts, Gantt)

Not integration targets; **embedding decisions**:

- **Datatable/Charts/Gantt** in the bridge or console when a Frappe-native table, chart
  or timeline is better than a custom component.
- **Bench** stays in the deployment harness; never call it from a tool.

---

## 5. Toolkit catalogue and conventions

### 5.1 Folder layout

```text
addons/pro/includes/tools/frappe/
├── class-wp-mcp-ai-frappe-capabilities.php      # capability flags + role mapping
├── class-wp-mcp-ai-frappe-codes.php             # stable error codes
├── class-wp-mcp-ai-frappe-client.php            # MCP/REST transport, schema cache
├── class-wp-mcp-ai-frappe-presenter.php         # projection + redaction
├── core/                                         # spine tools
├── erp/ crm/ hr/ helpdesk/ learning/ insights/
├── lending/ raven/ suite/ wiki/ gameplan/
└── books/ builder/ education/
```

Follow the eleven registration surfaces and the canonical envelope from
`mcp-ai-wpoos-toolkit-creation`: tool class, toolkit toggle, preset, admin menu, REST
capability, MCP exposure, schedule compatibility, fixtures, tests, docs, translation.

### 5.2 Naming and schemas

| Concern | Rule |
|---|---|
| Slug | `frappe_<product>_<verb>_<noun>`; read tools use `list/get/summarise/find`, writes use `create/draft/update/approve/send` |
| Input schema | Strict JSON Schema; no free-form SQL; enums for status/stage; ISO dates |
| Output | Canonical envelope; presenter-projected named fields; `meta: {doctype, name, modified, site}` |
| Pagination | Cursor or `limit_start/limit_page_length`, hard cap (e.g. 200) |
| Errors | Stable codes: `frappe_not_configured`, `frappe_auth_failed`, `frappe_forbidden`, `frappe_not_found`, `frappe_validation`, `frappe_rate_limited`, `frappe_upstream_error` |
| Idempotency | Writes accept an idempotency key; replay returns the original result |
| Freshness | Schema fingerprint cached with the connection; invalidate on `modified` drift or TTL |

### 5.3 Two implementation modes

| Mode | Transport | Use when |
|---|---|---|
| **A — MCP (preferred)** | The site's `/api/v2/mcp` through the existing MCP client | Framework 16+, OAuth available, tool curation wanted |
| **B — REST fallback** | `/api/resource` + `/api/method` with token auth | Framework 15, no OAuth, or the MCP endpoint is blocked |

Both modes share the client, presenters, capabilities and tests. The transport is a
constructor choice, not a second toolkit.

> **Method tools caveat.** `call_method` and `call_document_method` are only registered
> for Frappe users with the `System User` role. If the integration user must not have
> that role, the toolkit's fallback is REST `/api/method` (permission-checked by the
> method itself). Document reads continue to work through MCP.

---

## 6. Write safety and approvals

Every write tool must pass four gates:

1. **Capability gate** — a per-assistant/toolkit flag (e.g. `frappe_crm_write`), off by
   default.
2. **Role gate** — the Frappe user must have the DocType/method permission; the tool
   never uses `ignore_permissions`.
3. **Approval gate** — draft → human approval → submit; destructive actions (delete,
   merge, cancel, disbursement, payroll) require a second confirmation with the exact
   document name and a summary of effects.
4. **Audit gate** — one row per write: site, doctype, name, action, user, duration,
   idempotency key, outcome. No document content in the audit by default.

This mirrors the bridge's audit and the Pro toolkit audit conventions. The
`wp-security-audit` / `wp-security-deep` skills apply to the PHP side; the Frappe side
uses its own `Access Log`/`Activity Log` where available.

---

## 7. Cross-product orchestration

The highest-value integrations are not single-product reads; they are scheduled or
event-driven combinations:

| Play | Products | Mechanism |
|---|---|---|
| Morning ops digest | Helpdesk + ERPNext + HR | Pro Schedule → tools → email/Raven |
| Pipeline + forecast review | CRM + ERPNext quotations | Weekly schedule → deal/quotation join |
| Onboarding runbook | HR + Wiki + Suite + Learning | New Employee event/poll → tasks, wiki page, course enrolment |
| Invoice chase | ERPNext + Mail/Suite | Overdue AR query → draft emails → approval |
| Incident retrospective | Helpdesk + Gameplan/Wiki | Ticket cluster → discussion → wiki patch |
| Course launch | Learning + CRM + Mail | Cohort + campaign + enrolment follow-up |
| Lending collections | Lending + Raven + Mail | DPD queue → owner notification → call task |
| Board pack | Insights + Slides | Dashboard snapshot → deck draft |

Workflows use the existing Pro Workflow Builder (DAG) and Schedule Manager; no new
orchestration engine is required.

---

## 8. Packaging, tests and documentation

### 8.1 Tests

| Layer | What |
|---|---|
| Contract fixtures | Record real `/api/v2/mcp` responses (tools/list, list_documents, get_document, count) for each product; replay in unit tests |
| Schema drift | Fixture with renamed/missing fields; toolkit degrades with a stable code |
| Permission matrix | Read allowed / forbidden per role; write denied without the capability |
| Redaction | Payroll, bank, health, and mail bodies never appear in presenter output |
| Idempotency | Replayed write returns the same document, no duplicate |
| Rate limit / size | Row caps, response byte caps, timeout mapping |
| SSRF | Private-range target rejected unless allowlisted |
| Licence | No Frappe source imported; `scripts/check-licence.sh` stays green |

The bridge's `feat`-style contract fixture pattern (Proposal 187) is the model: a
zero-dependency replay server with scenario headers.

### 8.2 Documentation

- `docs/tool-reference.md` entries per tool (generated from definitions where possible).
- A per-product page under `docs/integrations/frappe/<product>.md` with: required roles,
  DocTypes read, writes and approvals, sample prompts, and failure modes.
- The bridge's `docs/erpnext-mcp.md` becomes the "attach a Frappe site" runbook; extend
  it for OAuth and `additional_mcp_roles`.

---

## 9. Phased roadmap

| Phase | Scope | Deliverables | Estimate |
|---|---|---|---|
| **P0 — Spine** | Remote MCP connection, OAuth/token, schema discovery, generic read tools, presenters, audit, fixtures | `frappe_search_doctypes`, `frappe_describe_doctype`, `frappe_list_documents`, `frappe_get_document`, `frappe_count_documents`; connection runbook | 2–3 days |
| **P1 — Demand products** | CRM, Helpdesk, HR reads; write drafts for notes/replies/approvals | CRM/Helpdesk/HR toolkits; 3 fixtures; approval flow | 6–8 days |
| **P2 — Operations products** | ERPNext, Insights, Learning, Lending reads + safe drafts | Four toolkits; report runner; row caps; sensitive-data redaction | 8–10 days |
| **P3 — Collaboration** | Suite, Wiki, Gameplan, Raven; notification and RAG sources | Suite/Wiki/Gameplan/Raven toolkits; outbound channel tools | 6–8 days |
| **P4 — Long tail** | Books, Builder, Education, Cloud/Press ops | Thin toolkits; Builder embed; ops runbook | 4–6 days |

P0 closes the "can I ask my Frappe estate anything?" question. P1 proves write safety on
the products with the clearest approval semantics (CRM notes, Helpdesk replies, HR
leave). P2 is where ERPNext's accounting invariants need the most care.

---

## 10. Acceptance criteria

A product integration is "done" when:

1. The site connects read-only with a dedicated user and the documented roles.
2. `search_doctypes` / `get_doctype_schema` work for the product's DocTypes on both a
   stock and a customised site.
3. The product's read tools return projected, paginated, redacted data.
4. The permission matrix passes: an unauthorised role gets `frappe_forbidden`, not an
   empty success.
5. Write tools are disabled by default; enabling them requires the capability and a
   role, and every write is draft-first and audited.
6. Idempotent replay does not duplicate documents.
7. No credential, URL, or document body appears in logs, audit, or error text.
8. The contract fixtures replay in CI, and a live smoke is recorded per release.
9. Documentation states required roles, DocTypes, writes, and failure modes.
10. The licence gate is green and no Frappe source is vendored.

---

## 11. Risks and open decisions

| Risk | Likelihood | Mitigation |
|---|---|---|
| Framework 15 vs 16 drift (MCP server only on 16) | High | Transport abstraction; REST fallback; pin per-tenant version in docs |
| Method tools require `System User` | High | Keep method tools opt-in; use REST `/api/method` where the role must stay narrow |
| AGPL contamination | Medium | Network-only integration; no imports; legal review of any Frappe-side patch |
| PII/payroll leakage | Medium | Capability-gated redaction; presenters by default; fixtures assert absence |
| Report/method drift between app versions | Medium | Schema fingerprints; named-report registry; contract fixtures per version |
| `additional_mcp_roles` misconfiguration | Medium | Connection doctor checks the setting and the user's roles before enabling tools |
| Duplicate surfaces (MCP vs REST vs bridge) | Medium | One client, one presenter, one capability model; transport is a constructor choice |
| Custom apps with unusual permissions | Medium | Discover at runtime; never assume DocPerms; surface `frappe_forbidden` clearly |

### Open decisions

1. **Integration user model:** one service user per assistant, per tenant, or per site?
   Recommendation: per site, one per assistant family, audited by name.
2. **Per-user delegation:** needed first for HR self-service and Helpdesk customer
   portals. Recommendation: design the OAuth path in P0, ship it in P1 for HR only.
3. **Method tools:** allow them for trusted internal assistants? Recommendation: yes,
   but only after the REST fallback exists, so a narrow role is always possible.
4. **Suite priority:** Drive + Writer first (knowledge), Mail later (highest risk).
5. **Cloud/Press:** in scope at all? Recommendation: ops runbook only, not tools.

---

## 12. Sources (accessed 2026-12-05)

- Frappe products: <https://frappe.io/products>, <https://frappe.io/all-products>
- ERPNext modules: <https://frappe.io/erpnext/modules>
- Frappe HR: <https://frappe.io/hr>
- Frappe CRM: <https://frappe.io/crm>
- Frappe Helpdesk: <https://frappe.io/helpdesk>
- Frappe Learning: <https://frappe.io/learning>
- Frappe Insights: <https://frappe.io/insights>
- Frappe Lending: <https://frappe.io/lending>
- Raven: <https://frappe.io/product/raven/features>
- Frappe Books: <https://frappe.io/books>
- Frappe Wiki: <https://frappe.io/wiki>
- Gameplan: <https://frappe.io/gameplan>
- Frappe Builder: <https://frappe.io/builder>
- Frappe Framework API: <https://frappe.io/framework/api-and-integrations>
- Frappe Cloud: <https://frappe.io/cloud/features>; Press: <https://frappe.io/press>
- Frappe Suite: <https://github.com/frappe/suite>
- Framework built-in MCP server: <https://github.com/frappe/frappe/tree/develop/frappe/mcp> (`server.py`, `tools/__init__.py`, `access.py`)
- Deprecated `frappe/mcp` app (archived 2026-10-27): <https://github.com/frappe/mcp>
- NV oOS bridge and ERPNext MCP runbook: [`examples/nvoos-frappe-bridge/docs/erpnext-mcp.md`](../../../examples/nvoos-frappe-bridge/docs/erpnext-mcp.md)
- MCP Apps metabox: `includes/assistants/metaboxes/class-wp-mcp-ai-metabox-mcp-apps.php`
