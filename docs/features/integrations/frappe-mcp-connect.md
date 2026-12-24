# Frappe / ERPNext MCP Connection

Connect NV oOS assistants to a Frappe site with **one shared client** that
speaks the built-in **MCP server** on Frappe Framework v16 and falls back to
**Frappe REST** on v15 (or for users whose role cannot use MCP). The same
read-only toolkit is registered on the WordPress plugin and the Laravel runtime.

| Tool | What it does |
|---|---|
| `frappe_search_doctypes` | Find DocType names, optionally by text query. The discovery entry point. |
| `frappe_describe_doctype` | Read a DocType schema: fields, options, and the connected user's permission booleans. |
| `frappe_list_documents` | `frappe.get_list` semantics: flat equality filters, field projection, ordering, paging. |
| `frappe_get_document` | Read one document by DocType and name. |
| `frappe_count_documents` | Count documents matching the same flat filters. |
| `frappe_aggregate` | One `count`, `sum`, `avg`, `min` or `max` over a DocType (§13). |
| `frappe_erp_ar_ageing` | Receivable ageing: Sales Invoices bucketed by days past due, totalled by customer (§14). |
| `frappe_erp_ap_ageing` | Payable ageing: Purchase Invoices bucketed by days past due, totalled by supplier (§14). |
| `frappe_lending_book_summary` | Lending loan book: value-weighted DPD bands, product totals, NPA and overdue exposure (§14). |
| `frappe_erp_lookup_item` | Find Items by code or name; single matches get Bin quantity and value (§15). |
| `frappe_erp_stock_position` | Bin totals by warehouse plus the largest negative balances (§15). |
| `frappe_erp_project_health` | Active portfolio totals, or one project with its task breakdown (§15). |
| `frappe_erp_financial_summary` | Profit and Loss, Balance Sheet or Trial Balance for one company (§15). |
| `frappe_erp_reorder_suggestions` | Item/warehouse pairs below their reorder level, ranked by shortfall (§15). |
| `frappe_erp_draft_purchase_order` | Draft Purchase Order with line items (§11). |
| `frappe_erp_create_quotation` | Draft Quotation with item-coded or free-text lines (§11). |
| `frappe_wiki_search` | Wiki pages matching a title or route, or one route prefix (§16). |
| `frappe_wiki_read_page` | One Wiki page as Markdown, by name or route (§16). |
| `frappe_wiki_stale_pages` | Wiki pages untouched for a number of days, oldest first (§16). |
| `frappe_gameplan_project_digest` | Project header, task counts and recent discussions, or a project list (§17). |
| `frappe_gameplan_create_task` | Create a Gameplan task with optional assignee and dates (§17). |
| `frappe_gameplan_post_update` | Post a project update as a new discussion (§17). |
| `frappe_raven_channel_digest` | Raven channels by last activity, or one channel's recent messages (§18). |
| `frappe_raven_send_message` | Send a message to a Raven channel, optionally a reply or with a document link (§18). |
| `frappe_suite_find_file` | Search Suite Drive for files and folders by title or kind (§19). |
| `frappe_suite_read_sheet` | Read a Suite spreadsheet's cells and tab names, bounded (§19). |
| `frappe_suite_read_writer_doc` | Read a Suite Writer document's rendered HTML, never its Yjs state (§19). |
| `frappe_suite_read_presentation` | Read a Suite Slides deck's header and ordered slide metadata (§19). |
| `frappe_suite_meet_room_digest` | Summarise Meet rooms or one room's participants, recordings and transcriptions (§19). |
| `frappe_suite_mail_search` | Search Suite Mail headers or read one message's plain-text body (§19). |
| `frappe_suite_calendar_agenda` | List Calendar events in a window or read one event (§19). |
| `frappe_builder_page_audit` | Audit Builder pages for missing meta, staging and indexing flags (§20). |
| `frappe_education_admissions_summary` | Education applicant counts by status, plus the newest applications (§21). |

Read halves added after P0: `frappe_list_comments` (§11),
`frappe_list_reports` and `frappe_run_report` (§12).

Every read tool requires the WordPress capability `manage_options` and is
flagged `external-api`, `network-dependent`, `read-only`,
`requires-credentials`. P1 adds **draft-creating** tools (Note, ToDo, Comment,
Helpdesk ticket, CRM lead, leave application) that never submit, cancel or
delete anything; see §11.

---

## 1. Which transport?

| Frappe version | Transport | Why |
|---|---|---|
| **v16 and later** | `mcp` (default) | `POST /api/v2/mcp` exposes 13 document tools. The client uses the legacy `initialize` handshake (protocol `2025-11-25`) and falls back to `server/discover` when the site rejects it. |
| **v15 and earlier** | `rest` | v15 has no `frappe/mcp`; the client uses `/api/resource/*` and `frappe.client.get_count` instead. |

The client tries MCP first and surfaces `frappe_protocol` if the endpoint is
missing — that is expected on v15. Set `frappe_transport` to `rest` there.

## 2. Prepare the Frappe site

1. **Use a dedicated user, not Administrator.** The tools can never see more
   than that user's DocPerms, so a read-only role is the safest ceiling.
2. **Grant MCP access on v16.** A `System User` can use the MCP endpoint. A
   website user needs a role listed in **System Settings → additional_mcp_roles**.
   The method tools (`search_methods`, `call_method`, and friends) are
   `System User`-only; the document tools used here are not.
3. **Generate API keys.** In the Desk, open the user and click **API Access →
   Generate Keys**. From a bench:

   ```bash
   bench --site erp.example.com execute \
     frappe.core.doctype.user.user.generate_keys \
     --args '["assistant@example.com"]'
   ```

   Copy `api_key` and `api_secret`; the secret is shown once.
4. **Verify reachability** from the machine that will make the calls:

   ```bash
   curl -s -H 'Authorization: token KEY:SECRET' \
     https://erp.example.com/api/method/frappe.auth.get_logged_user
   ```

   A `{"message":"assistant@example.com"}` response means the credential and
   DocPerms are live. A `403` means the user exists but lacks permission; a
   `401` means the key format is wrong.

## 3. Configuration keys

The keys are identical on both hosts. Non-secret values are read from the
host settings store; the credential is read through `getApiKey('frappe')`.

| Key | Default | Notes |
|---|---|---|
| `frappe_enabled` | `false` | Master switch. Tools return `frappe_not_configured` while off. |
| `frappe_base_url` | — | Absolute `http(s)` origin, optionally with a sub-path. No credentials, query, or fragment. |
| `frappe_transport` | `mcp` | `mcp` or `rest`. |
| `frappe_auth_mode` | `token` | `token`, `bearer`, `basic`, `header`, or `none`. |
| `frappe_api_key` | — | The credential in the shape the auth mode expects (see below). |
| `frappe_header_name` | `Authorization` | Header used by `header` auth. |
| `frappe_timeout` | `20` | Seconds, clamped to 3–120. |
| `frappe_max_rows` | `100` | Hard cap on list limits, clamped to 1–500. |
| `frappe_max_response_bytes` | `1048576` | Response body cap, clamped to 64 KiB–8 MiB. |
| `frappe_site_label` | — | Cosmetic site name echoed in tool output. |

### Credential formats

| `frappe_auth_mode` | Header sent | `frappe_api_key` value |
|---|---|---|
| `token` | `Authorization: token <value>` | `api_key:api_secret` from the Frappe user |
| `bearer` | `Authorization: Bearer <value>` | A bearer token, e.g. an OAuth access token with the `mcp` scope |
| `basic` | `Authorization: Basic base64(<value>)` | `user:password` |
| `header` | `<frappe_header_name>: <value>` | The raw header value |
| `none` | — | Empty; only for a local bench behind another gate |

The credential is never echoed in tool output, error envelopes, or logs.

## 4. WordPress

The keys live in the `wp_mcp_ai_settings` option. There is **no admin screen
for them yet** (a follow-up slice); configure them with WP-CLI. Unknown keys
survive a settings-page save because the dashboard merges existing settings.

```bash
# Master switch and site.
wp option patch insert wp_mcp_ai_settings frappe_enabled true
wp option patch insert wp_mcp_ai_settings frappe_base_url https://erp.example.com
wp option patch insert wp_mcp_ai_settings frappe_site_label "ERP"

# Transport: mcp on v16+, rest on v15.
wp option patch insert wp_mcp_ai_settings frappe_transport mcp

# Credential: token mode wants api_key:api_secret.
wp option patch insert wp_mcp_ai_settings frappe_api_key 'KEY:SECRET'

# Optional bounds.
wp option patch insert wp_mcp_ai_settings frappe_timeout 20
wp option patch insert wp_mcp_ai_settings frappe_max_rows 100

wp option get wp_mcp_ai_settings --format=json
```

Use `wp option patch update` instead of `insert` when the key already exists.
The tools are registered in the full build only (the shared `lib/` tree must be
present) and require `manage_options`.

## 5. Laravel

Resolution order for every key: `nvoos_settings` rows → `config/oos.php` →
package defaults. The credential resolves through
`services.frappe.key` → `oos.api_keys.frappe` → `nvoos_settings.frappe_api_key`.

```dotenv
FRAPPE_ENABLED=true
FRAPPE_BASE_URL=https://erp.example.com
FRAPPE_TRANSPORT=mcp
FRAPPE_API_KEY=KEY:SECRET
```

```php
// config/services.php — the preferred home for the secret.
'frappe' => array(
    'key' => env( 'FRAPPE_API_KEY' ),
),
```

```php
// config/oos.php — merged under the `oos` key by the package provider.
'frappe_enabled'            => (bool) env( 'FRAPPE_ENABLED', false ),
'frappe_base_url'           => env( 'FRAPPE_BASE_URL' ),
'frappe_transport'          => env( 'FRAPPE_TRANSPORT', 'mcp' ),
'frappe_auth_mode'          => env( 'FRAPPE_AUTH_MODE', 'token' ),
'frappe_timeout'            => (int) env( 'FRAPPE_TIMEOUT', 20 ),
'frappe_max_rows'           => (int) env( 'FRAPPE_MAX_ROWS', 100 ),
'frappe_max_response_bytes' => (int) env( 'FRAPPE_MAX_RESPONSE_BYTES', 1048576 ),
'frappe_site_label'         => env( 'FRAPPE_SITE_LABEL' ),
```

Rows written to `nvoos_settings` win over the config file, so an estate can
override the deployment default without a redeploy.

## 6. Verify the connection

Ask an assistant, in order:

1. *"Search Frappe DocTypes for Sales."* → `frappe_search_doctypes`
2. *"Describe the Sales Invoice DocType."* → `frappe_describe_doctype`
3. *"List five Sales Invoices with name and grand_total."* → `frappe_list_documents`
4. *"How many Sales Invoices are there?"* → `frappe_count_documents`

The REST path is the same check without an assistant:

```bash
# List endpoint the client uses on the rest transport.
curl -s -G -H 'Authorization: token KEY:SECRET' \
  --data-urlencode 'fields=["name","grand_total"]' \
  --data-urlencode 'limit_page_length=5' \
  https://erp.example.com/api/resource/Sales%20Invoice
```

The readiness manifest records every Frappe tool as `ready` with
`parity => 'port'`. `php bin/audit-tool-readiness.php` reports zero violations
when the rows match the classes.

## 7. What the tools call

| Tool | MCP (v16) | REST fallback |
|---|---|---|
| `frappe_search_doctypes` | `search_doctypes` | `GET /api/resource/DocType` |
| `frappe_describe_doctype` | `get_doctype_schema` | `GET /api/resource/DocType/{name}` |
| `frappe_list_documents` | `list_documents` | `GET /api/resource/{doctype}` with `fields`, `filters`, `order_by`, `limit_start`, `limit_page_length` |
| `frappe_get_document` | `get_document` | `GET /api/resource/{doctype}/{name}` |
| `frappe_count_documents` | `count_documents` | `GET /api/method/frappe.client.get_count` |
| `frappe_aggregate` | — | `GET /api/method/frappe.client.get_value` with `fieldname=count(name)` or `function(field)` |
| `frappe_erp_ar_ageing` | `list_documents` + `count_documents` | `GET /api/resource/Sales Invoice` + `frappe.client.get_count` |
| `frappe_erp_ap_ageing` | `list_documents` + `count_documents` | `GET /api/resource/Purchase Invoice` + `frappe.client.get_count` |
| `frappe_lending_book_summary` | `list_documents` + `count_documents` | `GET /api/resource/Loan` + `frappe.client.get_count` |
| `frappe_erp_lookup_item` | `list_documents` ×2 + `aggregate` ×2 + `count_documents` | `GET /api/resource/Item` with `like` filters, `frappe.client.get_value`, `frappe.client.get_count` |
| `frappe_erp_stock_position` | `list_documents` ×2 + `count_documents` | `GET /api/resource/Bin` + `frappe.client.get_count` |
| `frappe_erp_project_health` | `get_document`, `list_documents`, `count_documents` | `GET /api/resource/Project`, `GET /api/resource/Task`, `frappe.client.get_count` |
| `frappe_erp_financial_summary` | — | `POST /api/method/frappe.desk.query_report.run` |
| `frappe_erp_reorder_suggestions` | `list_documents` ×2 + `count_documents` ×2 | `GET /api/resource/Item Reorder`, `GET /api/resource/Bin`, `frappe.client.get_count` |
| `frappe_erp_draft_purchase_order` | — | `POST /api/resource/Purchase Order` |
| `frappe_erp_create_quotation` | — | `POST /api/resource/Quotation` |
| `frappe_wiki_search` | `list_documents` ×2 | `GET /api/resource/Wiki Page` with `like` filters on `title` and `route` |
| `frappe_wiki_read_page` | `list_documents` + `get_document` | `GET /api/resource/Wiki Page`, `GET /api/resource/Wiki Page/{name}` |
| `frappe_wiki_stale_pages` | `list_documents` + `count_documents` | `GET /api/resource/Wiki Document`, `frappe.client.get_count` |
| `frappe_gameplan_project_digest` | `get_document`, `list_documents` ×2, `count_documents` ×3 | `GET /api/resource/GP Project`, `GET /api/resource/GP Task`, `GET /api/resource/GP Discussion`, `frappe.client.get_count` |
| `frappe_gameplan_create_task` | — | `POST /api/resource/GP Task` |
| `frappe_gameplan_post_update` | — | `POST /api/resource/GP Discussion` |
| `frappe_raven_channel_digest` | `get_document`, `list_documents` ×2, `count_documents` | `GET /api/resource/Raven Channel`, `GET /api/resource/Raven Message`, `frappe.client.get_count` |
| `frappe_raven_send_message` | — | `POST /api/resource/Raven Message` |
| `frappe_suite_find_file` | `list_documents` | `GET /api/resource/Drive Node` with `like` and equality filters |
| `frappe_suite_read_sheet` | `get_document`, `list_documents`, `count_documents` | `GET /api/resource/Sheet`, `GET /api/resource/Sheet Cell`, `frappe.client.get_count` |
| `frappe_suite_read_writer_doc` | `list_documents` ×2 | `GET /api/resource/Writer Document` with a `name` filter, then a `node` filter |
| `frappe_suite_read_presentation` | `get_document`, `list_documents` ×2 | `GET /api/resource/Presentation`, `GET /api/resource/Presentation/{name}`, `GET /api/resource/Drive Node` |
| `frappe_suite_meet_room_digest` | `get_document`, `list_documents` ×2, `count_documents` ×2 | `GET /api/resource/Meet Room/{name}`, `GET /api/resource/Meet Recording`, `GET /api/resource/Meet Transcription Job`, `frappe.client.get_count` |
| `frappe_suite_mail_search` | `list_documents` ×2, `count_documents`, `get_document` | `GET /api/resource/Mail Message` (virtual), `GET /api/resource/JMAP Account`, `frappe.client.get_count` |
| `frappe_suite_calendar_agenda` | `list_documents` ×2, `count_documents`, `get_document` | `GET /api/resource/Calendar Event` (virtual), `GET /api/resource/JMAP Account`, `frappe.client.get_count` |
| `frappe_builder_page_audit` | `list_documents` | `GET /api/resource/Builder Page` |
| `frappe_education_admissions_summary` | `count_documents` ×5 + `list_documents` | `frappe.client.get_count`, `GET /api/resource/Student Applicant` |

Arguments are validated before any request: DocType names match
`^[A-Za-z][A-Za-z0-9 _-]{0,99}$`, fields are identifiers, model-supplied
filters must be a flat equality map, and `order_by` is `field asc|desc`. The
ERP tools build richer `[field, operator, value]` scans internally (§15).

## 8. Error codes

| Code | Meaning | First thing to check |
|---|---|---|
| `frappe_not_configured` | Disabled, missing URL, or missing credential | `frappe_enabled`, `frappe_base_url`, `frappe_api_key` |
| `frappe_auth_failed` | HTTP 401 | Token mode needs `api_key:api_secret`, not just the key |
| `frappe_forbidden` | HTTP 403 or MCP permission denial | The user's DocPerms; on v16, MCP access (System User or `additional_mcp_roles`) |
| `frappe_not_found` | HTTP 404 or unknown DocType/name | DocType spelling; on v15 a 404 on `/api/v2/mcp` means "set `rest`" |
| `frappe_rate_limited` | HTTP 429 | Respect `retry_after`; lower `frappe_max_rows` or concurrency |
| `frappe_validation` | HTTP 4xx other than the above, or a rejected argument | The argument shape; filters must be flat equality |
| `frappe_protocol` | MCP JSON-RPC error | The MCP endpoint and handshake; v15 always reports this on `mcp` |
| `frappe_tool_error` | MCP result with `isError: true` | The message in the tool result; usually a Frappe validation error |
| `frappe_upstream_error` | HTTP 5xx | The Frappe site and its worker logs |
| `frappe_bad_response` | Non-JSON body | A proxy or login page intercepting the request |
| `frappe_unreachable` | Transport failure | DNS, TLS, firewall, or a timeout below the real latency |
| `frappe_response_too_large` | Body exceeded `frappe_max_response_bytes` | Project fewer fields or raise the cap (max 8 MiB) |

## 9. Bounds, redaction, and permissions

- **Permissions are the ceiling.** The client calls Frappe as the configured
  user; it cannot read a DocType that user cannot read. Do not use an
  Administrator account to "make it work" — grant the specific DocPerms.
- **Redaction.** Secret-like keys are removed recursively before the envelope:
  `password`, `passwd`, `secret`, `token`, `api_key`, `api_secret`,
  `access_token`, `refresh_token`, `private_key`, `client_secret`, and keys
  ending in `_password`, `_secret`, `_token`, `_private_key`, `_api_key`.
- **Business-sensitive fields.** On top of the secret keys, the shipping list
  `frappe_sensitive_fields` removes payroll, bank and tax columns:
  `salary`, `gross_pay`, `net_pay`, `bank_account`, `bank_account_no`, `iban`,
  `swift`, `tax_id`, `national_id`, `ssn`. Matching is **token-based**, so
  `ssn` does not redact `class_name` while `bank_account` redacts
  `bank_account_no`. Override the list with a comma-separated setting;
  `frappe_sensitive_fields=none` disables the business list (the secret keys
  above are always removed). `frappe_aggregate` refuses a function over any
  configured sensitive column: a salary total is still payroll data.
- **Output cap.** Every tool envelope is capped at 1 MiB after redaction.
- **HTTPS.** The base URL validator accepts `http` and `https`; use `https` for
  anything reachable over a network.

## 10. Limitations

- **v15 has no MCP.** Set `frappe_transport` to `rest`.
- **`fields` is ignored on REST `get_document`.** Frappe's single-document
  endpoint returns the whole document; use `frappe_list_documents` with
  `fields` when you need a projection, or use MCP on v16.
- **Drafts only.** The write tools create Note, ToDo and Comment records with
  `docstatus` 0. There is no `update_document`, `delete_document`, submit,
  cancel or `call_method` tool.
- **One site per install.** The configuration is a single site; multi-site
  routing is not part of this release.
- **No admin screen yet.** WordPress configuration is WP-CLI; Laravel is
  `config/*` or `nvoos_settings`.
- **Lending is schema-verified, not bench-exercised.** The two invoice ageing
  tools run against ERPNext; `frappe_lending_book_summary` is built from the
  `frappe/lending` `Loan` schema and has no local bench to run against.
- **ERP reads are empty-path-verified.** The validation benches carry master
  data but no Items, Bins, Projects, Tasks or GL Entries, so the ERP tools are
  verified against the ERPNext 15/16 schemas and empty responses, not live
  rows.

## 11. Writes (P1)

Three tools create drafts. They share one contract:

- **REST on both versions.** Writes use `POST /api/resource/{doctype}`; the
  read path still prefers MCP.
- **Draft only.** The client forces `docstatus` to 0 after validating the
  payload, so a caller cannot submit, cancel or delete.
- **Fixed field allowlists.** Each tool names its DocType and a small argument
  set. There is no generic "create any document" tool, so a model cannot
  invent a field, a child table or a target DocType.
- **Preview and confirmation.** `dry_run` returns the exact payload without a
  request. Both tools declare `write` and `state-changing`, so a read-only
  profile refuses them and WordPress requires `confirm_destructive` before the
  call proceeds.

| Tool | DocType | Required | Optional |
|---|---|---|---|
| `frappe_create_note` | Note | `title` | `content`, `public`, `notify_on_login` |
| `frappe_create_todo` | ToDo | `description` | `status`, `priority`, `date`, `allocated_to`, `reference_type` + `reference_name` |
| `frappe_create_helpdesk_ticket` | HD Ticket | `subject` | `description`, `priority`, `ticket_type`, `raised_by`, `agent_group` |
| `frappe_create_lead` | CRM Lead | `first_name` | `last_name`, `email`, `mobile_no`, `organization`, `job_title`, `website`, `source` |
| `frappe_create_leave_application` | Leave Application | `employee`, `leave_type`, `from_date`, `to_date` | `description`, `half_day`, `half_day_date` |
| `frappe_add_comment` | Comment | `reference_doctype`, `reference_name`, `content` | — |
| `frappe_erp_draft_purchase_order` | Purchase Order | `supplier`, `company`, `items` | `schedule_date`, `transaction_date`, `warehouse`, `buying_price_list`, `tc_name`, `terms`, `currency`, `conversion_rate` |
| `frappe_erp_create_quotation` | Quotation | `party_name`, `company`, `items` | `quotation_to`, `order_type`, `transaction_date`, `valid_till`, `warehouse`, `selling_price_list`, `tc_name`, `terms`, `currency`, `conversion_rate` |

`Note` and `ToDo` ship with Frappe itself, so they work without an extra app.
`frappe_create_helpdesk_ticket` requires the Helpdesk app; it always creates the
ticket with status Open, so a model cannot file an already-resolved ticket, and
it validates priority and type against the vocabularies the site ships.
`frappe_create_lead` requires the Frappe CRM app; it always creates the lead
with status New, validates email and phone, and takes `source` as an existing
site record rather than a hard-coded list. Owner assignment is not exposed:
CRM v1's assignment path is incompatible with this Frappe build, so assign the
lead in the CRM instead.
`frappe_create_leave_application` requires Frappe HR; it creates an Open draft
(docstatus 0), orders the date range, and leaves the balance check to HRMS
(`Leave Without Pay` needs no allocation).
`frappe_add_comment` is the reply primitive for every app: a Helpdesk ticket, a
CRM record, an ERPNext document. It creates a normal `Comment`
(`comment_type` Comment), never an Info or workflow entry.

The read half is `frappe_list_comments`: it returns the thread on an explicit
DocType/name pair, oldest first, with `limit` and `start` for paging. An
assistant that can read the thread before replying does not answer a question
that was already resolved two comments earlier.

The tools still run as the configured Frappe user: `create` permission on the
DocType is required, and Frappe validates required fields. A rejected write
returns `frappe_forbidden` or `frappe_validation` with no partial record.

### ERP transaction drafts (P2)

Two tools create ERPNext transaction drafts. They share the write contract
above — draft only, fixed allowlists, `dry_run`, and `confirm_destructive` on
WordPress — and add the one thing the P1 tools did not need: a child table.

| Tool | DocType | Required | Optional |
|---|---|---|---|
| `frappe_erp_draft_purchase_order` | Purchase Order | `supplier`, `company`, `items` | `schedule_date`, `transaction_date`, `warehouse`, `buying_price_list`, `tc_name`, `terms`, `currency`, `conversion_rate` |
| `frappe_erp_create_quotation` | Quotation | `party_name`, `company`, `items` | `quotation_to`, `order_type`, `transaction_date`, `valid_till`, `warehouse`, `selling_price_list`, `tc_name`, `terms`, `currency`, `conversion_rate` |

- **Purchase lines** need `item_code` and `qty`. `schedule_date` is required on
  every row by the site, so a header value (default today) fills lines that
  omit it. `rate`, `warehouse`, `uom`, `conversion_factor` and `description`
  are optional.
- **Quotation lines** need `qty` and either `item_code` or a free-text
  `item_name`. A free-text line also needs `uom`; `conversion_factor` defaults
  to 1 because there is no Item to copy it from. `quotation_to` is Customer
  (default), Lead or Prospect, and `party_name` must match it.
- **ERPNext fills the rest.** Item name, UOM, conversion factor, rates and
  taxes come from the Item; currency and conversion rate come from the
  company. The site validates that the supplier/party, items and warehouse
  exist.
- **Child rows are flat.** The client carries a child table as a non-empty list
  of scalar objects, depth one, capped at 100 rows per table and 200 per call,
  so a line cannot smuggle a nested document.

## 12. Reports (P2)

Two read-only tools cover every report type Frappe ships (Report Builder, Query
Report, Script Report):

| Tool | What it does |
|---|---|
| `frappe_list_reports` | Lists `Report` records, optionally narrowed by `doctype`; disabled reports are hidden unless `include_disabled` is true. |
| `frappe_run_report` | Runs a report through `POST /api/method/frappe.desk.query_report.run` and returns `columns`, `result`, `execution_time` and `report_summary`. |

The list tool exists so an assistant does not invent a report name. The run
tool accepts **flat scalar filters** (dates as strings) and a `limit` (default
100, maximum 500); the response sets `truncated` when more rows existed. The
report executes as the configured Frappe user, so its DocPerms are the ceiling.

Frappe's method layer reports a bad report name or filter as an HTTP 500 whose
body still names `ValidationError`; the client classifies that as
`frappe_validation`, not an upstream outage.

## 13. Aggregates (P2)

`frappe_aggregate` answers "how many", "total", "average", "smallest" and
"latest" without pulling rows into the prompt:

| Argument | Notes |
|---|---|
| `doctype` | Required; the same name rule as every other tool. |
| `function` | `count`, `sum`, `avg`, `min` or `max`. |
| `field` | Required except for `count`; a plain column name. |
| `filters` | Flat equality map, up to 20 entries. |

The call is `GET /api/method/frappe.client.get_value` with a computed
`fieldname` (`count(name)` or `sum(annual_revenue)`). Frappe 15 accepts that
string; Frappe 16 rejects SQL functions written as strings and asks for a
function dictionary. The client therefore tries the string first and, when the
site answers with a validation error, retries once with
`[{"AVG": "progress", "as": "value"}]`. The envelope returns the scalar plus
`doctype`, `site`, `function`, `field` and `filters`. An empty aggregate is
`null`, not an error, so a model can say "no data" instead of retrying. A
sensitive column is refused before a request is made.

## 14. Ageing and lending (P2)

Three read tools turn invoice and loan rows into exposure answers. They scan a
bounded window, then bucket and group in the bridge, so the model receives a
summary rather than the ledger.

| Tool | DocType | Groups by |
|---|---|---|
| `frappe_erp_ar_ageing` | `Sales Invoice` | `customer` / `customer_name` |
| `frappe_erp_ap_ageing` | `Purchase Invoice` | `supplier` / `supplier_name` |
| `frappe_lending_book_summary` | `Loan` | `loan_product`, `classification_name` |

**Shared DPD bands.** `current`, `1-30`, `31-60`, `61-90`, `91-180`, `181+`.
`current` means not yet due. The ageing and lending tools read the same
`FrappeDpdBuckets` definition, so they cannot disagree about which band a
45-day exposure belongs to.

**Ageing arguments.** `company`, the party field (`customer` or `supplier`),
`as_of` (strict `YYYY-MM-DD`, default today), `top` (parties to list, default
10, max 50) and `limit` (invoices to scan, default 500, max 2000). Filters are
always `docstatus = 1`, so a draft never counts. Only invoices with a positive
`outstanding_amount` enter the buckets; an unreadable `due_date` is treated as
not yet due and counted in `totals.undated`, so a data-quality gap cannot
silently inflate the overdue bands.

**Value, not row, coverage.** The scan is ordered by `outstanding_amount desc`,
so when `truncated` is true the invoices outside the window are the smallest
exposures. `matching` comes from a count of the same filters, which makes
`truncated` a fact rather than a guess.

**Lending has no outstanding column.** The summary derives it as
`total_payment - total_amount_paid`, the same arithmetic the Lending app uses.
`status` defaults to `Active` and is checked against the statuses the app ships
before a request is made. The response adds per-product totals, classification
totals, `npa_loans`, `npa_outstanding` (`is_npa` or `manual_npa`) and
`max_days_past_due`. The scan is ordered by `loan_amount desc`.

The Lending app is not installed on the validation benches, so
`frappe_lending_book_summary` is schema-verified against `frappe/lending`
rather than bench-exercised. Ageing is verified against the ERPNext 15/16
`Sales Invoice` and `Purchase Invoice` schemas.

## 15. ERP reads (P2)

Four read tools answer the everyday ERPNext questions without exporting the
ledger or the item master.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_erp_lookup_item` | `Item` + `Bin` | Item master fields, plus total quantity and value for a single match |
| `frappe_erp_stock_position` | `Bin` | Quantity and value totals, per-warehouse breakdown, largest negatives |
| `frappe_erp_project_health` | `Project` + `Task` | Portfolio totals, or one project with its task breakdown |
| `frappe_erp_financial_summary` | Script Reports | Profit and Loss, Balance Sheet or Trial Balance |

**Item search uses `like`.** `frappe_erp_lookup_item` scans `item_code` and
`item_name` with `like` filters, merges the result sets and deduplicates by
item code. The shared client encodes an explicit `[operator, value]` pair as
`[field, operator, value]`; model-supplied filters are still validated as flat
scalars, so an assistant cannot inject an operator. LIKE wildcards in the
query are escaped, so `%` and `_` match literally.

**Two scans, two truths.** Stock position orders the value scan by
`stock_value desc` and takes negatives from a separate `actual_qty asc` scan,
so a truncated window cannot hide a negative balance. Item lookup caps each
scan at `limit + 1`, so `truncated` is a fact about the merged set. Both tools
report `matching` from `frappe.client.get_count` over the same filters.

**Project health.** Without `project`, the tool summarises active projects
(`is_active = Yes`): counts by status, at-risk projects (expected end date
passed and still Open or On hold), average percent complete, and estimated,
costing, billable, billed, purchase, sales and margin totals. With `project`,
it adds a bounded task scan: counts by status, overdue tasks (`exp_end_date`
before today and not Completed/Cancelled/Template), average progress and the
next five deadlines.

**Financial reports.** The tool runs the shipped Script Reports through
`frappe.desk.query_report.run`: `Profit and Loss Statement`, `Balance Sheet`
and `Trial Balance`. Profit and Loss and Balance Sheet accept
`filter_based_on: Date Range` plus `periodicity`; Trial Balance requires an
existing `fiscal_year`, derived from `to_date` when omitted. Positional
`result` rows are mapped to fieldname keys using `columns`, and the headline
figures come from `report_summary`. ERPNext raises a `ValidationError` for a
missing fiscal year; the client classifies that as `frappe_validation`.

**Reorder suggestions.** `frappe_erp_reorder_suggestions` joins the `Item
Reorder` child table to Bin. Only explicit-warehouse levels are evaluated;
group-level rows need the Warehouse tree. The comparison is against
`projected_qty`, and the suggested order fills up to `warehouse_reorder_qty`
when that is set, otherwise up to the level. When the Bin scan is capped,
pairs without a retrieved Bin row are counted in `totals.unverified` instead
of being treated as zero, so truncation cannot invent a shortage.

**Verification.** The ERP benches carry master data (accounts, warehouses, one
company) but no Items, Bins, Projects, Tasks or GL Entries, so these tools are
schema- and empty-path-verified rather than data-exercised. The two P2
write-draft tools remain.

## 16. Wiki reads (P3)

Three read tools cover the Wiki app. They are pinned to `frappe/wiki`
**v3.6.0**, where the current page model is **`Wiki Document`**. The older
`Wiki Page` doctype still exists for legacy rows but is deprecated and refuses
new inserts, so it is not a target.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_wiki_search` | `Wiki Document` | Pages matching `title` or `route`, or one route prefix |
| `frappe_wiki_read_page` | `Wiki Document` | One page as Markdown, by `page` or by `route` |
| `frappe_wiki_stale_pages` | `Wiki Document` | Pages untouched for `days`, oldest first, with `days_stale` |

**Names are hashes.** A `Wiki Document` name is a hash, so an assistant
cannot guess one. Discovery scans `title` and `route` with `like` filters,
merges the scans and deduplicates by name, then sorts by title. Groups (tree
scaffolding) are excluded. LIKE wildcards in the query are escaped, so `%` and
`_` match literally.

**A space is a route tree.** Wiki v3 has a separate Space DocType, but a page's
public location is its `route`; `route_prefix` therefore doubles as the space or
path filter. With only a prefix, search browses that path instead of matching
text.

**One page, two selectors.** `frappe_wiki_read_page` takes exactly one of
`page` (the document name) or `route`. A route is resolved with a bounded
`list_documents` call before `get_document`. The Markdown `content` is cut at
`max_chars` (default 20,000, hard cap 100,000) and `truncated_content` says when
it was cut.

**Truncation is measured.** Search scans are capped at `limit + 1`, and the
stale-page tool asks `frappe.client.get_count` for the real remainder, so
`truncated` never guesses.

**No proposal write.** The v3.6 model replaced page patches with
`Wiki Change Request` documents backed by `Wiki Revision` and `Wiki Content
Blob` records. A change request needs a valid base revision and a head revision
built by the app's own revision machinery, so creating one by hand would risk
corrupting a space. A proposal tool is deferred until it can call that service
safely.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/wiki` v3.6.0:
search returned the seeded pages under `erp/`, the route read returned the
Markdown body, and the stale report returned the back-dated page.

## 17. Gameplan (P3)

Three tools cover Gameplan, pinned to `frappe/gameplan` **v0.1.52**. The
DocTypes are `GP Project`, `GP Task`, `GP Discussion` and `GP Comment`.

| Tool | Writes? | What it does |
|---|---|---|
| `frappe_gameplan_project_digest` | no | Lists projects, or summarises one project's tasks and discussions |
| `frappe_gameplan_create_task` | yes | Creates a `GP Task` with dates, priority and assignee |
| `frappe_gameplan_post_update` | yes | Creates a `GP Discussion` as an open project update |

**Names are autoincrement ids.** A project, task or discussion is named `1`,
`2`, … so a title means nothing to the API. The digest accepts a `query` that
matches the project title and returns the names, which is how an assistant
resolves "the platform project" to an id before the two writes.

**Counts are exact, scans are bounded.** The digest reads task and discussion
totals (and the overdue task count) from `frappe.client.get_count`, then fills a
bounded row window. `truncated` says the window is short; the totals never are.
A task is overdue when `due_date` is before today and `is_completed` is 0 —
Gameplan's own completion flag, not the free-text status. Because Frappe's `<`
comparison also counts rows with a NULL due date, the tool subtracts a
`due_date is not set` count so the overdue figure is real.

**A discussion is open when `closed_at` is empty.** The digest reports
`open_in_window` from the rows it saw, because "is not set" is not part of the
filter vocabulary the client supports.

**Writes never close or archive.** `frappe_gameplan_create_task` inserts one
`GP Task` from a typed field allowlist and refuses a start date after the due
date. `frappe_gameplan_post_update` inserts one open `GP Discussion`; project
members are notified the way a normal post notifies them. Both offer `dry_run`.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/gameplan`
v0.1.52: the digest listed the seeded projects and summarised one (3 tasks,
1 overdue after the NULL fix, 1 discussion), and the task and discussion writes
created real records.

## 18. Raven (P3)

Two tools cover Raven, pinned to `frappe/raven` **v3.2.0**. The DocTypes are
`Raven Channel` and `Raven Message`.

| Tool | Writes? | What it does |
|---|---|---|
| `frappe_raven_channel_digest` | no | Lists channels by last activity, or reads one channel's recent messages |
| `frappe_raven_send_message` | yes | Sends a `Raven Message` of type Text, optionally a reply or with a document link |

**Channel names are slugs.** A non-DM channel is named
`workspace-channel-name` (`raven-engineering`), built by the controller, so the
digest's `query` matches `channel_name` to resolve a title to a name.

**Two bodies per message.** Raven stores the HTML in `text` and derives a
plain-text `content` on save. The digest projects `content`, because a reader
wants the text and the HTML is large. `frappe_raven_send_message` accepts HTML
or plain text and lets Raven derive the rest.

**Replies and links are pairs.** `reply_to` sets `is_reply` and
`linked_message`; `link_doctype` and `link_document` must both be present or
both absent. Both are validated before the call.

**Membership is the ceiling.** Sending requires the configured Frappe user to be
a channel member with create permission on `Raven Message`; the tools cannot
widen that.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/raven` v3.2.0:
the digest listed the seeded channel and its messages, and the send tool created
a real `Raven Message` with Raven deriving the plain-text `content`.
`frappe_raven_workflow_action` (message actions) is not shipped; it needs the
`Raven Message Action` DocType and a button-payload contract that the reference
UI owns.

## 19. Suite reads (P3–P4)

Seven read tools cover the Suite knowledge apps, pinned to `frappe/suite`
**v0.1.0**: Drive search, spreadsheet reads, Writer document reads,
presentation reads, Meet room digests, Mail search and calendar agendas.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_suite_find_file` | `Drive Node` | Files and folders by title, kind and trash state |
| `frappe_suite_read_sheet` | `Sheet` + `Sheet Cell` | Header, cells, tab names and the exact cell count |
| `frappe_suite_read_writer_doc` | `Writer Document` | The rendered HTML body, or a not-ready status, plus document metadata |
| `frappe_suite_read_presentation` | `Presentation` + `Slide` | Deck header, ordered slide metadata and the exact slide total |
| `frappe_suite_meet_room_digest` | `Meet Room`, `Meet Recording`, `Meet Transcription Job` | Room header, participant counts, recordings and transcription jobs |
| `frappe_suite_mail_search` | `Mail Message` + `JMAP Account` | Message headers, or one message's To/Cc, attachment metadata and text body |
| `frappe_suite_calendar_agenda` | `Calendar Event` + `JMAP Account` | Events in a window, with calendar/location names and participant counts |

**A Drive node is a file, a folder or a document link.** `kind` is one of
`root`, `folder`, `file`, `link` or `document`. Writer, Sheets and Slides files
appear as `document` nodes whose `content_doctype`/`content_docname` point at
the real document, so the search returns those two fields and the spreadsheet
tool consumes the name. Trashed nodes (`state = Trashed`) are hidden by
default.

**Sheet data lives one row per cell.** `Sheet.sheets_data` is an encoded JSON
blob and is never returned; the tool reads `Sheet Cell` rows instead. Each row
carries a `sheet_name` (the tab) and an A1 `cell_id`. The read is therefore a
bounded window ordered by tab and cell id — lexicographic, not row-major — and
`tabs_seen` describes the window. `raw_value` is capped at 2,000 characters
with `values_truncated` counting the cuts, and `total_cells` is exact.

**A Writer body is a Yjs state, not text.** `Writer Document` is named by a
hash and linked to a `Drive Node`. A collaborative document keeps its body as a
base64 Yjs state in `content`; `html` is the readable copy the server renders
from it. The tool reads `html` only — the state blob never crosses the wire —
and resolves the document by its hash name or by its Drive node. When the copy
has not been rendered yet (`html` empty while `collab` is set) the result
carries `body_ready: false`, `reason: collab_body_not_rendered` and a null
`body`; a non-collaborative document with an empty `html` is simply empty.
`max_chars` (default 20,000) caps the body and `truncated_content` reports a
cut.

**A Slide is a child table with no DocPerm.** Frappe resolves child-table
permission through the parent and refuses a bare list query on `Slide`, so the
presentation read goes through `get_document` once and projects the rows in
PHP. Three fields are dropped before the payload: the deck's collaborative
`content` Yjs state, each slide's `elements` layout JSON and its `thumbnail`
image. The header's title and lifecycle come from the linked `Drive Node`. A
converted deck hides its rows in `apply_fieldlevel_read_permissions`, so an
empty list is reported as `slides_available: false`, not an error.

**Meet keeps participants in child tables without DocPerms.** The room digest
reads the room once through `get_document` to count `members`, `co_hosts`,
`waiting_room` and `banned_users`, and never returns the addresses. Recordings
and transcription jobs are standalone doctypes with their own read permission,
so they are projected with explicit field lists: status, timestamps, artifact
node/size/duration, end reason and failure code. Upload ids, grants, keys,
transcription manifests and segment blobs are never selected.

**Mail is virtual and JMAP-backed.** `Mail Message.get_list` accepts only an
app-specific equality set — `account`, `subject`, `from`, `in_mailbox`,
`not_keyword`, `has_attachment`, `after`, `before` — and strips bodies,
recipients, attachments and keywords from every list row. The search projects
headers; the read fetches one document and returns To/Cc only, counts Bcc,
projects attachment names/types/sizes, and returns the `text_body` capped at
`max_chars`. The HTML body, blob ids and file URLs are never returned. The
window is bounded, so `total` is exact only when it holds every match:
`Mail Message` has no count endpoint. When `account` is omitted the tool
resolves it from `JMAP Account`, and asks for one if the user has several.

**Calendar is virtual and JMAP-backed too.** `Calendar Event.get_list` accepts
an equality set — `account` (required), `title`, `calendar`, `after`, `before`
— and returns fully formatted events whose participant rows carry every
attendee address. The agenda projects calendar and location names, a recurrence
flag and participant counts by response status. Attendee addresses, links,
alerts and the recurrence-rule JSON are never returned; when an event sets
`hide_attendees`, its counts are withheld too. `after` defaults to now, so a
bare call is the upcoming agenda. Suite v0.1.0's `get_list` raises a
`TypeError` on the REST GET list path because `page_length` is not cast; the
filter dialect is accepted, but row replay needs an upstream fix or the MCP
transport.

**Verification.** Suite v0.1.0 cannot install on a stable Frappe v16 bench: its
Python imports `frappe.storage.*`, a module that exists only on Frappe
`develop`. A **Frappe develop** bench was therefore built for this suite
(`bench init --frappe-branch develop --skip-assets`, `bench get-app` at the
`v0.1.0` tag with the pnpm workspace installed by hand, `bench install-app`),
and the five non-JMAP tools were exercised against seeded rows: Drive search
returned five nodes, the sheet read returned three cells across two tabs and
cut a 2,500-character value at 2,000, Writer returned a legacy HTML copy and
reported a collaborative body as not rendered, Slides returned a two-slide
deck, and Meet returned a room's participant counts, recording and
transcription job.

That run found two v0.1.0 defects. `Mail Message` has no count endpoint, so
`frappe.client.get_count` raises `ValueError`; the Mail tool now reports an
exact total only when its bounded window holds every match. `Calendar
Event.get_list` raises `TypeError` on the REST GET list path because
`page_length` arrives as a string; a JSON-body call reaches the account check,
so the filter dialect is accepted but row replay needs an upstream fix. Mail
and Calendar also need a JMAP server (Mailroom/Stalwart), which this bench
does not provide. Suite also ships as a pnpm project with no lockfile, which
the bench's yarn-only installer cannot build. Suite's Draw tools are not
shipped yet.

## 20. Builder reads (P4)

One read tool covers Frappe Builder, pinned to `frappe/builder` **v1.40.1**.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_builder_page_audit` | `Builder Page` | Publication/staging state, meta fields and audit flags per page |

**The blocks blob is never read.** A Builder page stores its layout as JSON in
`blocks`; the payload can be large and is irrelevant to a hygiene audit. The
tool projects the metadata surface only: title, route, publication and staging
state, `meta_description`, `meta_image`, `disable_indexing`, language and the
modified timestamp.

**Four flags per page.** A published page missing a meta description, one
missing a meta image, one published while `staging` is set, and one with
indexing disabled. The response carries per-page `flags` plus `by_issue`
counts, so an assistant can answer "what needs fixing before launch?" without
reasoning over raw rows.

**Builder as a chat surface.** A published Builder page can host the NV oOS chat
embed: add a script tag pointing at the companion app and issue a public guest
token for that assistant. Keep the token scoped to the assistant and the guest
profile; do not reuse an administrator credential. Builder's own "Bob"
assistant stays in place — NV oOS is the estate-aware assistant, not a page
editor.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/builder`
v1.40.1 against four seeded pages (clean, missing meta, draft,
indexing-disabled): the audit returned 3 published pages and exactly the
expected flags.

## 21. Education reads (P4)

One read tool covers Frappe Education, pinned to `frappe/education` **v16.1.0**.
Education requires ERPNext, so the site must have both.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_education_admissions_summary` | `Student Applicant` | Exact counts per `application_status`, plus the newest applications |

**Counts are exact.** The pipeline is `Applied`, `Approved`, `Rejected`,
`Admitted`. The tool asks `frappe.client.get_count` for the total and for each
state, then fills a bounded newest-first list; a long list cannot change the
pipeline figures. Optional `program` and `academic_year` filters narrow every
count and the list together.

**Fee follow-ups are deferred.** `Fees` links to a Company and a Program
Enrollment, so a meaningful fee report needs a full accounting and enrolment
fixture. Shipping an unexercised fee tool would repeat the mistake the live
bench caught in P3; the follow-up is queued rather than guessed.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/education`
v16.1.0 and ERPNext 16.62.0 against a seeded program, academic year and four
applicants: 2 Applied, 1 Approved, 1 Rejected, 0 Admitted.

## 22. Cloud and Press (P4, ops-only)

Frappe Cloud and Press are operational control planes, not conversational
data. They stay **out of the toolkits**: no chat tool can read sites, plans,
backups or billing. The integration is an operator runbook:
[Frappe Cloud and Press runbook](../../operations/deployment/frappe-cloud-press-runbook.md).

Books is **declined**: `frappe/books` is archived upstream, and it is a desktop
application rather than a bench-installable HTTP site, so the proposed
`frappe_books_*` tools have no supported target.

## 23. Insights reads (P4 follow-on)

Two read tools cover Frappe Insights, installed from `frappe/insights`
**main** (its `pyproject` declares `frappe >=15.0.0,<18.0.0`, so it runs on
the v16 bench).

| Tool | Source | What it returns |
|---|---|---|
| `frappe_insights_query_list` | `Insights Query` + `Insights Query Result` | Saved queries with status, timing, cached row count, owner and kind |
| `frappe_insights_query_result` | `Insights Query` + `Insights Query Result` | One query's metadata and cached row count, plus a bounded row window on request |

**The SQL never leaves the site.** An `Insights Query` row carries `sql`,
`script`, `filters` and `json`; the list selects none of them and the detail
read projects an explicit metadata field list. `Insights Query Result.results`
is a code field holding the cached result JSON; it is read only when
`include_rows` is true, and the raw blob is never returned.

**The cached result shape is a header row plus data rows.** Insights stores
`results` as `[header, row, row, ...]`, where the header is a list of column
objects and each data row is a positional list. The tool maps each data row to
an object keyed by column label, serialises nested values, caps every cell at
`max_cell_chars` (default 300), and passes each row through the shared
sensitive-key redaction, so a column named `password` disappears before the
envelope. `results_row_count` is the exact cached row total; `truncated`
reports that the window is smaller.

**Row counts are joined in PHP.** `Insights Query.results_row_count` is a
Python property, not a database column, so it cannot be selected by
`get_list`. The list reads the cached counts from `Insights Query Result` in
one `in` lookup and maps them onto the page; a query that has never run has a
null `row_count`, and the detail tool reports `has_result: false`.

**Verification.** Bench-exercised on Frappe 16.62.2 with `frappe/insights`
installed from `main` against a seeded query and a three-row cached result:
the list returned the query with `row_count: 3`, the detail returned the
metadata and count, and the row window returned two rows with their labels,
redacted the `password` column and reported `truncated: true`.

## 24. Learning reads (P4 follow-on)

Two read tools cover Frappe LMS, pinned to `frappe/lms` **v16.6.0** (the
`develop` branch needs Frappe 17; the tag declares `frappe >=16.0.0,<17.0.0`).
The app requires the `payments` app, so both must be installed.

| Tool | Source | What it returns |
|---|---|---|
| `frappe_lms_batch_summary` | `LMS Batch`, `LMS Batch Enrollment` | Batches, or one batch with its exact enrolment, remaining seats and member list |
| `frappe_lms_course_progress_summary` | `LMS Course`, `LMS Enrollment` | Exact cohort split, completion rate and average progress, plus a top-progress member window |

**There is no enrolment status column.** `LMS Batch Enrollment` has `batch`,
`member`, `source` and `payment` but no status, so "how full is this batch?"
is an exact `count_documents` on the batch link, not a status breakdown. The
list reports seats and publication state only; a single-batch read adds the
count, the remaining seats when the batch is capped, and a bounded member
list. `LMS Enrollment` carries a float `progress`, which is what the course
tool splits: completed at `>= 100`, not started at `<= 0`, the remainder in
progress. Each count is asked of Frappe directly, so the figures are exact
rather than sampled.

**Member addresses stay on the site.** Both tools project `member_name` and
drop the `member` user link; the batch tool also reports whether a payment is
attached rather than the payment id. The `batch_details` rich-text blob is
never selected.

**Verification.** Bench-exercised on Frappe 16.62 with `frappe/lms` v16.6.0 and
`frappe/payments` v16 against a seeded course, two enrolments (100% and 0%), a
capped batch and one batch enrolment: the batch list returned the batch with
its seats, the detail returned `enrolled: 1` and 1 of 2 seats remaining, and
the course summary returned 2 enrolments, 1 completed, 1 not started, a 50%
completion rate and a 50% average. That run found a Frappe 16 defect in the
shared aggregate path — `get_value` now rejects `avg(progress)` as a string —
which the client now retries with the function-dictionary syntax.

## 25. Related

- [Proposal 189 — Frappe Product Suite Integration](../../project/proposals/189-frappe-product-suite-integration.md)
- [Proposal 189 — Implementation plan](../../project/proposals/189-frappe-product-suite-integration-plan.md)
- [Proposal 190 — Frappe Flow provider](../../project/proposals/190-frappe-flow-provider-proposal.md) — NV oOS as an OpenAI-compatible provider for Flow
- [Remote Sites MCP connections](quickbooks-mcp-connect.md) — the MCP Apps path for per-assistant connections
