# Proposal 189 — Frappe Integration Implementation Plan

**Date:** 2026-12-05
**Status:** ✅ **P4 complete** (2026-12-06) — the plan's P0–P5 delivery is done,
including the two P2 follow-ons. Shipped: the client and reads
(P0–P2, including the ERP drafts), Wiki/Gameplan/Raven and the seven Suite reads
(P3), Builder, Education, the Cloud/Press runbook, Books declined and the Suite
develop-bench verification (P4), the Insights and Learning reads (P4
follow-ons), and the Flow provider (P5). Remaining: Education fee follow-ups
pending a fixture.
**Implements:** [Proposal 189 — Frappe Product Suite Integration](./189-frappe-product-suite-integration.md)
**Targets:** `lib/core` (shared engine), `lib/laravel-adapter`, `lib/wordpress-adapter`, `includes/` (WordPress plugin).
**Companions:** Proposal 187 (bridge), skills `mcp-ai-sdk-v2-server-ops`, `mcp-ai-wpoos-toolkit-creation`, `wp-plugin-architecture`.

---

## 0. Scope

This plan covers the **Spine (P0)** in full and sequences the product toolkits (P1–P4)
from Proposal 189. It is written to be executable in reviewable slices, each with a
green CI run and a merge.

**P0 goal:** an assistant can answer "what is in my Frappe estate?" for any installed
app on **both host runtimes** — WordPress and Laravel — over one read-only integration.

**P0 shipped (#8718):** the shared `lib/core` client (MCP + REST), five read-only tools,
the WordPress shells and the Laravel binding. The operator runbook is
[`docs/features/integrations/frappe-mcp-connect.md`](../../features/integrations/frappe-mcp-connect.md).

**Shipped so far (all on `alpha-working`):**

- **P0 (#8718):** the client and five read tools; the runbook in #8721.
- **P1 (#8722, #8724, #8725, #8727, #8729, #8733):** draft creates for Note,
  ToDo and Leave Application; a comment reply and thread reader; a Helpdesk
  ticket; a CRM lead. The shared write base forces `docstatus` 0, declares
  `write`/`state-changing`, and offers `dry_run` (plus `confirm_destructive`
  on WordPress).
- **P2 (#8732, #8735):** `frappe_list_reports` and `frappe_run_report` over
  `frappe.desk.query_report.run`, plus `frappe_aggregate` and the configured
  business-sensitive field list (`frappe_sensitive_fields`). Reports, totals
  and redaction share one read tool base.
- **P2 (ERP ageing + Lending):** `frappe_erp_ar_ageing` and
  `frappe_erp_ap_ageing` bucket Sales and Purchase Invoices into the shared DPD
  bands and total exposure by customer/supplier; `frappe_lending_book_summary` reports the Lending book
  as value-weighted DPD bands, product totals and NPA/overdue exposure.
  Outstanding is derived as `total_payment - total_amount_paid` because `Loan`
  has no outstanding column. Ageing is verified against the ERPNext 15/16
  invoice schemas; Lending is schema-verified against `frappe/lending`, since
  the app is not installed on the validation benches.
- **P2 (ERP reads):** `frappe_erp_lookup_item` finds Items by code or name
  with `like` filters on both transports and, for a single match, adds Bin
  quantity and value; `frappe_erp_stock_position` totals Bin by warehouse and
  scans negatives separately; `frappe_erp_project_health` reports the active
  portfolio or one project with its task breakdown; and
  `frappe_erp_financial_summary` runs Profit and Loss, Balance Sheet or Trial
  Balance through `frappe.desk.query_report.run`. The client now encodes
  explicit `[operator, value]` filter pairs (still not exposed to model
  arguments) for `like` and range scans. The ERP benches carry master data
  but no transactions, so these tools are schema- and empty-path-verified,
  not data-exercised. `frappe_erp_reorder_suggestions` joins the Item Reorder
  child table to Bin, compares `projected_qty` with the reorder level, and
  reports unverified pairs rather than inventing a shortage when the Bin scan
  is capped.
- **P2 (ERP transaction drafts):** `frappe_erp_draft_purchase_order` and
  `frappe_erp_create_quotation` create draft Purchase Orders and Quotations
  with line items. A shared line base enforces the child-table shape, a
  per-tool field allowlist and header defaults (`schedule_date`, `warehouse`).
  A purchase line needs `item_code`, `qty` and a schedule date; a quotation
  line may be free text, which requires `item_name` and `uom`. The client now
  carries child rows as a non-empty list of flat scalar objects (depth one,
  100 rows per table and 200 per call). Both tools stay draft-only and offer
  `dry_run`.
- **P4 follow-on (Insights):** `frappe_insights_query_list` and
  `frappe_insights_query_result` cover saved Insights queries. The list joins
  cached row counts from `Insights Query Result` in PHP because the count is a
  controller property, not a column. The detail read returns the query
  metadata and, on request, a bounded window of the cached rows: header labels
  become object keys, cells are capped and each row passes the shared
  sensitive-key redaction. The SQL, script and raw result blob are never
  returned. Bench-exercised on a Frappe 16.62 bench with `frappe/insights`
  installed from `main`, against a seeded query and a three-row cached result.
- **P4 follow-on (Learning):** `frappe_lms_batch_summary` and
  `frappe_lms_course_progress_summary` cover Frappe LMS v16.6.0 (the tag that
  supports Frappe 16; `develop` needs 17) and its required `payments` app.
  `LMS Batch Enrollment` has no status column, so batch fill is an exact count
  on the batch link; `LMS Enrollment.progress` is a float and the course
  summary asks Frappe for each cohort count. Both tools drop the member
  address. Bench-exercised on Frappe 16.62 against a seeded course, two
  enrolments, a capped batch and one batch enrolment. The run found a Frappe
  16 defect in the shared aggregate path — `get_value` rejects `avg(progress)`
  as a string — which the client now retries with a function dictionary.

**Next:** **P3** (Suite, Wiki, Gameplan, Raven). Wiki reads are shipped:
`frappe_wiki_search`, `frappe_wiki_read_page` and `frappe_wiki_stale_pages`
cover discovery, reading and staleness against `frappe/wiki` v3.6.0 on the live
bench (see below). The Wiki edit proposal was withdrawn: v3.6 replaced page
patches with `Wiki Change Request` documents backed by revisions, and creating
one safely needs the app's revision service. Gameplan
is shipped as a project digest plus a task write and a discussion write
(`frappe_gameplan_project_digest`, `frappe_gameplan_create_task`,
`frappe_gameplan_post_update`) against `frappe/gameplan` v0.1.52. Raven is
shipped as a channel digest and a message write
(`frappe_raven_channel_digest`, `frappe_raven_send_message`) against
`frappe/raven` v3.2.0. Suite reads are shipped as Drive search, spreadsheet
reads, Writer document reads, presentation reads, Meet room digests, Mail
search and calendar agendas (`frappe_suite_find_file`,
`frappe_suite_read_sheet`, `frappe_suite_read_writer_doc`,
`frappe_suite_read_presentation`, `frappe_suite_meet_room_digest`,
`frappe_suite_mail_search`, `frappe_suite_calendar_agenda`) against
`frappe/suite` v0.1.0. **P4 is started:** `frappe_builder_page_audit` (Builder
v1.40.1) and `frappe_education_admissions_summary` (Education v16.1.0, which
requires ERPNext) are bench-exercised, and the ops-only
[Cloud/Press runbook](../../operations/deployment/frappe-cloud-press-runbook.md) is written. Books is
declined: `frappe/books` is archived upstream and is a desktop app, not an HTTP
site. Education fee follow-ups are deferred until an accounting and enrolment
fixture exists. The Suite read surface now covers Drive, Sheets, Writer,
Slides, Meet, Mail and Calendar; Draw has no read tool. P2 is complete: every
read and both
transaction drafts are shipped. Insights shipped as a P4 follow-on once an
Insights-enabled bench existed; Learning remains deferred because the LMS app
is not installed on the validation benches, so its batches and enrolments
cannot be joined.
**P5 (Flow) is shipped** through Proposal 190 (F0–F5): an OpenAI-compatible
facade on both hosts with raw, assistant and embedding modes.

**Verified against a live bench:** the bench now runs Frappe 15.130 with
Helpdesk, CRM v1, ERPNext and Frappe HR installed, so those tools were built
from the site's real schemas rather than from memory.

**Non-goals in P0:**

- No writes. Every P0 tool is read-only and annotated `readOnlyHint: true`.
- No product-specific toolkits (CRM, Helpdesk, HR…). They are P1+.
- No Frappe-side app or code. The integration speaks the site's existing MCP endpoint
  or REST API.
- No new settings UI. Configuration is read through the existing settings stores; a
  UI can follow once the keys are stable.
- No per-user OAuth delegation. P0 uses one service identity per site (the bridge's
  credential model); delegation is a P1 decision (Proposal 189 §11).

---

## 1. Decisions

| # | Decision | Rationale |
|---|---|---|
| **D1** | Implement the client and tools in **`lib/core`**, not in the WordPress Pro addon. | Core is the only layer both hosts share. A Pro-only implementation cannot satisfy the WordPress + Laravel requirement. |
| **D2** | One client with **two transports**: built-in MCP (`/api/v2/mcp`) primary, Frappe REST/RPC fallback. | Framework 16 sites use MCP; v15 sites and restricted roles use REST. The tools never know which. |
| **D3** | Configuration uses **`SettingsStoreInterface` keys** and **`getApiKey('frappe')`**. | Zero changes to either adapter; WP reads `wp_mcp_ai_settings` + `frappe_api_key`, Laravel reads `config/oos` + `nvoos_settings` + `services.frappe.key`. |
| **D4** | **Read-only, schema-first.** No hard-coded DocType fields. | Custom fields and version drift are normal in Frappe. `search_doctypes`/`get_doctype_schema` are the discovery contract. |
| **D5** | Capability defaults to **`manage_options`** on WordPress. | Business data is not editorial content. The assistant's own gating is secondary; the capability is the hard gate. |
| **D6** | **Redact by default** and cap every response. | A generic document reader can otherwise return payroll, bank or secret fields. Caps bound prompt cost and memory. |
| **D7** | Register through the **readiness manifest** (both hosts) and the **WordPress default-tools filter** + **OOS engine list**. | The manifest is the Laravel registration policy; WordPress has two engines and needs both paths. |
| **D8** | No `ignore_permissions`, no Administrator, no credential in logs. | The Frappe user's DocPerms are the real authorization boundary. |

---

## 2. Dual-backend architecture

```mermaid
flowchart TB
    subgraph Core["lib/core (shared)"]
        T[Frappe tools: search / describe / list / get / count]
        C[FrappeClient: MCP + REST]
        V[FrappeSiteConfig from SettingsStore]
        T --> C --> V
    end

    subgraph Laravel["Laravel host"]
        LP[NvoosServiceProvider: binds FrappeClientInterface]
        LR[ManifestToolRegistrar: readiness manifest]
        LS[SettingsStore: config/oos + nvoos_settings]
        LH[HttpClient: Http facade]
    end

    subgraph WP["WordPress host"]
        WP1[Default engine: wp_mcp_ai_default_tools filter]
        WP2[OOS engine: oos-bridge registration]
        WS[SettingsStore: wp_mcp_ai_settings]
        WH[HttpClient: wp_remote_request]
    end

    LP --> C
    LR --> T
    LS --> V
    LH --> C
    WP1 --> T
    WP2 --> T
    WS --> V
    WH --> C
```

### 2.1 One implementation, two wirings

| Concern | Core | Laravel | WordPress |
|---|---|---|---|
| Client + tools | ✅ | Reuses | Reuses |
| Config | `FrappeSiteConfig::fromSettings()` | `SettingsStore` (existing) | `SettingsStore` (existing) |
| Secret | `getApiKey('frappe')` | `services.frappe.key` → `oos.api_keys.frappe` → `frappe_api_key` | `frappe_api_key` in `wp_mcp_ai_settings` |
| HTTP | `HttpClientInterface` | `HttpClient` adapter | `HttpClient` adapter |
| Registration | Readiness manifest | `ManifestToolRegistrar` (automatic) | Default-tools filter + OOS engine list |
| Capability | `manage_options` | Host authorization reads it | `manage_options` |

### 2.2 Configuration keys (identical on both hosts)

| Key | Default | Notes |
|---|---|---|
| `frappe_enabled` | `false` | Master switch; tools return `frappe_not_configured` when off |
| `frappe_transport` | `mcp` | `mcp` or `rest` |
| `frappe_base_url` | `''` | Absolute `http(s)` origin, no trailing slash, no userinfo/fragment |
| `frappe_auth_mode` | `token` | `token`, `bearer`, `basic`, `header`, `none` |
| `frappe_api_key` | `''` | Read via `getApiKey('frappe')`: `key:secret` for token, raw token for bearer, `user:pass` for basic, header value for header |
| `frappe_header_name` | `Authorization` | Used only by `header` mode |
| `frappe_timeout` | `20` | Clamped 3–120 seconds |
| `frappe_max_rows` | `100` | Clamped 1–500; caps `limit` |
| `frappe_max_response_bytes` | `1048576` | Clamped 64 KiB–8 MiB |
| `frappe_site_label` | `''` | Cosmetic name in tool output (`site` field) |

**WordPress example (wp-config.php or the settings option):**

```php
define( 'WP_MCP_AI_FRAPPE_BASE_URL', 'https://erp.example.com' ); // optional convenience
// Stored option keys: frappe_enabled, frappe_transport, frappe_base_url,
// frappe_auth_mode, frappe_header_name, frappe_timeout, frappe_max_rows,
// frappe_max_response_bytes, frappe_site_label, frappe_api_key.
```

**Laravel example (config/oos.php or nvoos_settings):**

```php
'frappe_enabled'   => env('FRAPPE_ENABLED', false),
'frappe_transport' => env('FRAPPE_TRANSPORT', 'mcp'),
'frappe_base_url'  => env('FRAPPE_BASE_URL'),
'frappe_auth_mode' => env('FRAPPE_AUTH_MODE', 'token'),
'frappe_timeout'   => 20,
'services'         => array( 'frappe' => array( 'key' => env('FRAPPE_API_KEY') ) ),
```

---

## 3. P0 work breakdown

### 3.1 Core: configuration and errors

| File | Responsibility |
|---|---|
| `lib/core/src/Domain/ValueObject/FrappeSiteConfig.php` | Immutable config; `fromSettings()`; `problems()`; `isConfigured()`; normalises the URL and auth mode; clamps limits |
| `lib/core/src/Domain/Error/FrappeApiException.php` | `errorCode`, `statusCode`, `apiCode`, `retryAfter`, `payload` — mirrors `GtmetrixApiException` |
| `lib/core/src/Domain/Contract/FrappeClientInterface.php` | `isConfigured()`, `configurationError()`, `searchDoctypes()`, `describeDoctype()`, `listDocuments()`, `getDocument()`, `countDocuments()` |

Error codes (stable vocabulary):

| Code | Meaning |
|---|---|
| `frappe_not_configured` | Disabled, missing URL, or missing credential |
| `frappe_auth_failed` | 401 from the site |
| `frappe_forbidden` | 403 (role/DocPerm) |
| `frappe_not_found` | 404 or unknown DocType/document |
| `frappe_validation` | 4xx validation (bad filters, bad field) |
| `frappe_rate_limited` | 429, carries `retry_after` |
| `frappe_upstream_error` | 5xx |
| `frappe_bad_response` | Non-JSON or unexpected shape |
| `frappe_response_too_large` | Byte cap exceeded |
| `frappe_unreachable` | Transport-level failure |
| `frappe_protocol` | JSON-RPC error or unsupported MCP method |
| `frappe_tool_error` | MCP `isError: true` from a Frappe tool |

### 3.2 Core: client and transports

`lib/core/src/Infrastructure/Frappe/FrappeClient.php`

- Resolves `FrappeSiteConfig` on **every request** (settings can change without a reboot).
- Public methods map 1:1 to the five tools.
- **MCP transport**
  1. `POST {base}/api/v2/mcp` with JSON-RPC `initialize`
     (`protocolVersion: 2025-06-18`, `capabilities: {}`, `clientInfo`).
  2. Cache the returned protocol version on the client instance; fall back to
     `server/discover` if `initialize` is rejected.
  3. `tools/call` with `{name, arguments}`; unwrap
     `structuredContent` (Frappe wraps non-object results as `{"result": …}`).
  4. Parse `content[0].text` as JSON when `structuredContent` is absent.
  5. Parse SSE (`data:` frames) when the response is `text/event-stream`.
- **REST transport**
  | Operation | Endpoint |
  |---|---|
  | list | `GET /api/resource/{doctype}?fields=[…]&filters=[…]&order_by=…&limit_start=…&limit_page_length=…` |
  | get | `GET /api/resource/{doctype}/{name}` |
  | count | `GET /api/method/frappe.client.get_count?doctype=…&filters=…` |
  | schema | `GET /api/resource/DocType/{doctype}` (requires DocType read permission) |
  | search | `GET /api/resource/DocType?filters=[["istable","=",0],[…]]&fields=["name","module"]` |
- Auth header per `auth_mode`; never log it; error text never includes it.
- Body cap checked before decoding; JSON errors mapped to `frappe_bad_response`.

### 3.3 Core: tools

`lib/core/src/Tool/Frappe/`

| Slug | Args | Output | Notes |
|---|---|---|---|
| `frappe_search_doctypes` | `query?`, `limit?` (1–200, default 50) | `items`, `count`, `site` | Discovery entry point |
| `frappe_describe_doctype` | `doctype` | `doctype`, `module`, flags, `fields[]`, `permissions{}`, `site` | Projected; no executable code |
| `frappe_list_documents` | `doctype`, `fields?`, `filters?`, `order_by?`, `limit?`, `start?` | `items`, `count`, `has_next_page`, `doctype`, `site` | Equality filters only in P0; strict field/order validation |
| `frappe_get_document` | `doctype`, `name`, `fields?` | `document`, `doctype`, `site` | Recursive redaction of secret-like keys |
| `frappe_count_documents` | `doctype`, `filters?` | `count`, `doctype`, `site` | Cheap totals |

Shared base `FrappeTool`:

- `getRequiredCapability()` → `manage_options`.
- `guard()` → `frappe_not_configured` with the first configuration problem.
- `failure(FrappeApiException)` → canonical envelope with `status`, `api_code`,
  `retry_after`.
- Validators: `doctypeName()`, `fieldList()`, `filterMap()`, `orderBy()`, `limit()`,
  `start()`.
- Redaction: drop keys matching `password|secret|token|private_key|api_key`
  (case-insensitive, including suffixes) from documents; keep `name`, `modified`.

### 3.4 Runtime wiring

**Laravel** (`lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php`):

```php
$this->app->bind(
    FrappeClientInterface::class,
    static fn ( $app ) => new FrappeClient(
        $app->make( SettingsStoreInterface::class ),
        $app->make( HttpClientInterface::class ),
    )
);
```

The existing `ManifestToolRegistrar` resolves the five tool constructors from the
container; no other Laravel change is needed.

**WordPress — default engine:**

- `includes/tools/class-wp-mcp-ai-tool-frappe-base.php` — shared WP shell: metadata,
  capability, lazy core-client construction with the WP adapters.
- Five small classes: `...-search-doctypes.php`, `...-describe-doctype.php`,
  `...-list-documents.php`, `...-get-document.php`, `...-count-documents.php`.
- `includes/tools-init.php` — add the five classes to the `wp_mcp_ai_default_tools`
  map (only when `lib/core` is present; the base class guards with `class_exists`).

**WordPress — OOS engine:**

- `includes/bootstrap/oos-bridge.php` — register the five core tools next to the
  existing core registrations, using the in-scope `$settings`, `$http_client`, and
  `$error_factory`.

### 3.5 Readiness and parity

Add five rows to `lib/core/resources/tool-readiness.php`:

```php
'frappe_list_documents' => array(
    'class' => 'Nvoos\\Core\\Tool\\Frappe\\FrappeListDocumentsTool',
    'readiness' => 'ready',
    'probe' => 'call',
    'reason' => 'P0 of Proposal 189 …',
    'evidence' => 'lib/core/tests/Unit/Tool/Frappe/FrappeToolsTest.php',
    'annotations' => array( 'readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true ),
    'since' => '3.1.0',
),
```

No `parity` key: these are new core slugs, not ports of a WordPress tool, and the
audit only requires parity for a shadowed slug.

### 3.6 Tests

| Layer | Test |
|---|---|
| Config | defaults, clamping, auth mode normalisation, bad URL/credential problems |
| MCP client | initialize → tools/call happy path; `structuredContent` unwrap; `content` fallback; `isError`; JSON-RPC error; 401/403/429/5xx mapping; SSE frame |
| REST client | list/get/count/search/schema mapping; token header; filters encoding |
| Tools | each slug's schema; happy path; unknown DocType; oversized row set; redaction; missing config |
| WordPress | `php -l`; the five classes appear when the core autoloader is present; no fatal when `lib/` is absent |
| Laravel | container builds `FrappeClientInterface`; readiness manifest serves the five slugs |

Run: `cd lib/core && composer test`, then `php -l` on the WordPress files, then the
repository's PHPCS on the changed PHP (WordPress files only).

---

## 4. Merge loop

Each slice is one PR against `alpha-working`:

1. Implement + run the narrow tests.
2. Push, open the PR, wait for CI.
3. If a check fails, fix on the same branch and push.
4. Merge when the full check set is green and has held for ~5 minutes.
5. Rebase the next slice on the new `alpha-working` tip.

Slices:

| Slice | Content |
|---|---|
| **S1** | Config, exception, client interface, MCP + REST client, unit tests |
| **S2** | Five core tools + readiness rows + tool tests |
| **S3** | Laravel binding + Laravel registration test |
| **S4** | WordPress shells + default-tools filter + OOS engine registration + lint |
| **S5** | Docs (configuration + runbook) and Proposal 189 status update |

S1 and S2 can land together if the client tests are green; S4 is the only slice that
touches the WordPress plugin's registration surface.

---

## 5. P1–P5 roadmap (after P0)

| Phase | Scope | Adds |
|---|---|---|
| **P1** | CRM, Helpdesk, HR | Domain tools over the same client; drafts only (note/task/reply/leave draft); capability `frappe_write_*`; approval flow |
| **P2** | ERPNext, Insights, Learning, Lending | Report runner, aggregate reads, sensitive-data redaction (payroll, salary, bank), DPD summaries |
| **P3** | Suite, Wiki, Gameplan, Raven | File/Doc reads, wiki search + patch proposals, discussion digests, outbound Raven messages |
| **P4** | Books, Builder, Education, Cloud/Press | Thin domain tools; Builder embed; ops-only Cloud/Press runbook (no chat tools) |
| **P5** | Flow (`frappe/flow_client`) | OpenAI-compatible facade on WordPress + Laravel; `nvoos_flow` app registers a LiteLLM `nvoos` provider and seeds Flow Docs; **raw mode first** (Flow keeps its tools), assistant mode next ([Proposal 190](./190-frappe-flow-provider-proposal.md)) |

Each phase reuses S1's client and S2's conventions. No phase adds a second client or
a second registration mechanism.

**Status:** P1 and **P2 are shipped in full**: reports and aggregates, ERP
ageing and Lending, the ERP item/stock/project/financial/reorder reads, and
the Purchase Order and Quotation drafts (#8732, #8735, and the P2 tool
slices). Insights and Learning shipped as P4 follow-ons once
Insights- and LMS-enabled benches existed. **P5 (Flow) is shipped** through
[Proposal 190](./190-frappe-flow-provider-proposal.md) (`#8739`–`#8750`): raw,
assistant and embedding modes on both hosts, plus the
[operator runbook](../../features/integrations/frappe-flow-provider.md). **P3 is complete**: the Wiki
reads (`frappe_wiki_search`, `frappe_wiki_read_page`,
`frappe_wiki_stale_pages`) are shipped against `frappe/wiki` v3.6.0, and the
Gameplan tools (`frappe_gameplan_project_digest`,
`frappe_gameplan_create_task`, `frappe_gameplan_post_update`) are shipped
against `frappe/gameplan` v0.1.52, and the Raven tools
(`frappe_raven_channel_digest`, `frappe_raven_send_message`) are shipped against
`frappe/raven` v3.2.0, and the Suite reads (`frappe_suite_find_file`,
`frappe_suite_read_sheet`, `frappe_suite_read_writer_doc`,
`frappe_suite_read_presentation`, `frappe_suite_meet_room_digest`,
`frappe_suite_mail_search`, `frappe_suite_calendar_agenda`) are shipped against
`frappe/suite` v0.1.0. **Bench
verification:** a local Frappe 16.62.2 site (`apps.localhost`, Python 3.14)
carries wiki v3.6.0, gameplan v0.1.52, raven v3.2.0, builder v1.40.1 and
education v16.1.0 (with ERPNext), and every tool in those apps was exercised
over REST against real seeded records. That run found and fixed two defects:
the Wiki reads targeted the deprecated `Wiki Page` model (v3.6 uses
`Wiki Document`), and the Gameplan overdue count included tasks with no due
date. Suite could not be installed on the v16 bench: v0.1.0 imports
`frappe.storage`, which exists only on Frappe `develop`. A second, Frappe
**develop** bench was built for suite v0.1.0: the five non-JMAP tools were
exercised against seeded rows (Drive, Sheet, Writer, Slides, Meet), and the run
found two v0.1.0 defects — Mail Message has no count endpoint, and Calendar
Event.get_list raises `TypeError` on the REST GET list path because
`page_length` is not cast. Mail and Calendar remain dialect-exercised pending a
JMAP server. **P4 is complete:** `frappe_builder_page_audit`
and `frappe_education_admissions_summary` are shipped and bench-exercised, the
[Cloud/Press runbook](../../operations/deployment/frappe-cloud-press-runbook.md) is written, and Books
is declined (archived upstream, desktop-only). The Suite reads cover Drive,
Sheets, Writer, Slides, Meet, Mail and Calendar; Draw has no read tool. Education
fee follow-ups are deferred pending an accounting fixture. **Insights is shipped**
as a P4 follow-on: `frappe_insights_query_list` and
`frappe_insights_query_result` were bench-exercised on Frappe 16.62 with
`frappe/insights` from `main` against a seeded query and a three-row cached
result. **Learning is shipped too** as a P4 follow-on:
`frappe_lms_batch_summary` and `frappe_lms_course_progress_summary` were
bench-exercised on the same bench with lms v16.6.0 and payments v16. The plan
is complete; the only open follow-ups are the Education fee items, deferred
pending an accounting fixture.

---

## 6. Acceptance gates

P0 is done when, **on both hosts**:

1. `frappe_search_doctypes` returns DocTypes from a live site.
2. `frappe_describe_doctype` returns fields and permission booleans.
3. `frappe_list_documents` / `count_documents` / `get_document` work with a
   role-scoped user and return projected, capped, redacted data.
4. A wrong role returns `frappe_forbidden`; a bad URL returns `frappe_not_configured`;
   a 429 returns `frappe_rate_limited` with `retry_after`.
5. The credential never appears in output, errors, or logs.
6. The same five slugs are registered on WordPress and Laravel.
7. `lib/core` tests, PHPCS on the new WordPress files, and the readiness audit are
   green.

---

## 7. Risks

| Risk | Mitigation |
|---|---|
| v15 has no MCP endpoint | `frappe_transport=rest`; the runbook documents it |
| Method/document tool availability differs by role | P0 uses document tools only; method tools are P2+ and opt-in |
| Large documents blow prompt budgets | Row/byte caps + `fields` guidance in the tool description |
| Secret-like fields slip through | Recursive redaction + tests; Frappe hides Password fields already |
| Two registration paths drift on WordPress | One manifest row per slug; a PHPUnit test asserts the WP map and the manifest agree |
| `manage_options` blocks legitimate editors | Document the capability; P1 adds a per-tool capability map if needed |
| Settings keys diverge between hosts | One table (§2.2) and one settings test per host |

---

## 8. Definition of done

- P0 code merged on `alpha-working`.
- A WordPress admin can enable the integration with the documented keys and see the
  five tools; a Laravel estate does the same through `config/oos.php` or the settings
  table.
- A live smoke against a Frappe v16 site and a v15 site (REST) is recorded in the PR.
- Proposal 189's status points at this plan and records the delivered slice.

### P4 exit (2026-12-06)

- [x] Builder page audit shipped and bench-exercised
  (`frappe_builder_page_audit`, builder v1.40.1).
- [x] Education admissions summary shipped and bench-exercised
  (`frappe_education_admissions_summary`, education v16.1.0 + ERPNext).
- [x] Cloud/Press ops runbook written
  ([`docs/operations/deployment/frappe-cloud-press-runbook.md`](../../operations/deployment/frappe-cloud-press-runbook.md)).
- [x] Books assessed and declined (archived upstream, desktop-only).
- [x] All seven Suite reads shipped: Drive, Sheets, Writer, Slides, Meet, Mail and
  Calendar.
- [x] Suite v0.1.0 verified on a dedicated Frappe **develop** bench: five tools
  bench-exercised against seeded rows, two dialect-exercised, and the two upstream
  defects recorded (Mail has no count endpoint; Calendar's REST list raises a
  `page_length` TypeError).
- [x] Readiness manifest distinguishes bench-exercised from dialect-exercised
  tools, with the evidence named in each reason.
- [x] Education fee follow-ups deferred with the missing fixture named.
- [x] Insights reads shipped and bench-exercised on an Insights-enabled bench:
  `frappe_insights_query_list` and `frappe_insights_query_result`.
- [x] Learning reads shipped and bench-exercised on an LMS-enabled bench:
  `frappe_lms_batch_summary` and `frappe_lms_course_progress_summary`.
