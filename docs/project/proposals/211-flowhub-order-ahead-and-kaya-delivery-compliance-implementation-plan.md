# Proposal 211 — Implementation Plan: Flowhub Order Ahead & Kaya Off-Site Delivery Compliance

**Companion to:** [211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md](./211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md) · [211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md)
**Status:** 📋 Ready to start — the build proceeds **credential-independently** now (see §18): everything is built and tested against mocks + shadow mode; live Order Ahead submission switches on when Flowhub OAuth2/Auth0 credentials arrive (G1b), and the Authority report is sendable after CLA format/recipient sign-off (P0.6).
**Date:** 2026-12-16
**Estimated effort:** 33–40 dev-days across Phases 0–5
**Repositories:**
- `nvdigitalsolutions/mcp-ai-wpoos` — NV oOS Pro Flowhub toolkit (PRs against `alpha-working`, per `mcp-ai-wpoos-git-ops`)
- `nvdigitalsolutions/kaya-theme` — Kaya child theme (PRs against `main`; deploy staging3 with `tools/deploy-staging.sh`)

**How to read this plan.** Task IDs match Proposal 211 §8 (`P0.x`, `T1.x`, `K2.x`, `K3.x`, `K4.x`, `K5.x`) with a few additive tasks marked **new**. Rules `R#` come from the research companion. Every task has a deliverable, concrete steps, tests and an acceptance check; a phase cannot exit until its gate passes. Contract answers from Phase 0 are recorded in §13 before dependent tickets are closed.

**MCP clarification (2026-12-16).** Flowhub MCP (`https://mcp.flowhub.com` / `/mcp`) is a **user-OAuth admin/read connector**, not an order path: it cannot ring up sales, run checkout, check in customers or manage cash drawers. Connecting it with the Flowhub admin login is useful for Phase 0 discovery and catalogue/admin reads (task P0.14) but does **not** replace the OAuth2/Auth0 **client-credentials** needed by the REST Order Ahead API. See research §3.3 / §4 row 13.

---

## 1. Non-negotiable invariants

These are release blockers, not aspirations. Reviewers reject a PR that violates them; tests enforce them where possible.

| # | Invariant | Source rule | Enforced by |
|---|---|---|---|
| I1 | An order is persisted locally (and its outbox state/event written in the same DB transaction) **before** any Flowhub HTTP call. | R1 | Service tests; code review |
| I2 | No network call runs inside a DB transaction or on the customer's form submission. | R1, R17 | Service/action tests; code review |
| I3 | `external_ref` is unique; the same ref with a different payload hash is rejected, never overwritten. | R2 | UNIQUE index; unit test |
| I4 | `POST /order-ahead/v0/create` is never retried after an ambiguous failure (timeout/reset/5xx); the row enters `needs_review` and is reconciled or resolved by an operator. | R3, R4 | Service tests for every error class |
| I5 | Tokens, `client_secret`, Flowhub `key`, `Authorization`, and OAuth token-response bodies never appear in logs, errors, tool responses or URLs (including 300-char HTTP response previews). | R8, R36 | Redaction tests (header + JSON preview); grep gate in review |
| I6 | New order settings live in a **non-autoloaded** option; secrets are encrypted at rest and masked on display. | R9, R8 | Settings tests; option autoload assertion |
| I7 | The proxy `http_api_curl` hook is added immediately before a request and removed in `finally`. | R10 | Unit test asserting `has_action()` is false after a call and after an exception |
| I8 | Postback route verifies in `permission_callback`, fails closed, and never treats the body as authoritative status. | R11, R12 | REST tests (valid/invalid/stale/replay/upstream-down) |
| I9 | Every order status change goes through the guarded transition function and appends an event with actor, source, UTC time and hash. | R22, R23 | State-machine matrix tests; direct `UPDATE` not exposed |
| I10 | Closed orders, events, evidence and reports are never edited or deleted in place; corrections are appended events. | R22 | Code review; no update/delete functions exist |
| I11 | Evidence files are private, re-encoded (EXIF stripped after GPS extraction), hashed, served only through an authenticated handler. | R27, R31, R32 | Upload tests; direct-URL 403 check |
| I12 | Driver links are hashed at rest, bound to order + driver, expiring, revocable and rate-limited. | R33 | Token tests |
| I13 | Currency is integer whole JMD everywhere; no float arithmetic; `fees`/loyalty are not sent before P0.5. | R43 | Payload tests; schema column naming |
| I14 | All new features default off; shadow mode is the default on first deploy; rollback is a flag change. | R17, Proposal §11 | Settings defaults; rollout checklist |

---

## 2. Architecture and boundaries

### 2.1 Component map

```text
Customer (pickup form / phone)
        │
        ▼
kaya-theme: intake ──► kaya_orders + kaya_order_events (DB transaction)
        │                    │
        │                    └─► kaya_order_flowhub_retry (Action Scheduler, async)
        │                                    │
        │                                    ▼
        │                    kaya_flowhub_transport()
        │                      ├─ toolkit: WP_MCP_AI_FlowHub_Order_Service
        │                      └─ direct : theme HTTPS client (same contract)
        │                                    │
        │                                    ▼
        │                    Flowhub Order Ahead REST (OAuth2/Auth0 JWT)
        │                      POST /order-ahead/v0/create
        │                      GET  /order-ahead/v0/orderStatus/{id}
        │                      PATCH /orders/{id}         (if P0.3 confirms)
        │                                    │
        │             postback ──► toolkit REST receiver (verify → async pull)
        │                          or theme fallback endpoint
        ▼
Manager workspace: verify → prepare → ready + assign driver
        │
        ├─► driver token page (mobile) ─► POD photos → kaya_order_evidence (private)
        │                                        └─► delivered
        ├─► close + receipt email ─► closed, retention_until = closed_at + 7 years
        └─► daily report → PDF + sha256 → email to Authority → kaya_reports
                               └─► weekly integrity job + retention purge CLI
```

Orders API v1 (`GET /v1/orders/findByLocationId/{locationId}`, `/v1/customers…`) is used for reconciliation, customer lookup/sync and close linkage, with OAuth2 when available and legacy `clientId` + `key` as fallback (verified working 2026-12-16). Flowhub MCP is **not** in the order path (see header clarification).

### 2.2 Ownership

| Concern | Repo | Notes |
|---|---|---|
| OAuth2 token lifecycle, proxy-aware transport, retry/backoff, rate limit | `mcp-ai-wpoos` | one implementation reused by tools/CLI/theme adapter |
| Order Ahead create/status/patch/postback, Orders v1 orders/customers | `mcp-ai-wpoos` | client + payload builder + validator |
| Flowhub order cache, outbox, append-only event ledger, postback REST | `mcp-ai-wpoos` | generic, no Kaya business rules |
| Pickup form, `kaya_orders` records, verification, preparation, drivers, POD, receipts, labels, reports, retention | `kaya-theme` | Kaya/CLA workflow and legal record |
| Transport adapter and policy (when to submit, gates, status mapping) | `kaya-theme` | calls toolkit when active, otherwise direct HTTPS with the same contract |

### 2.3 Adapter contract (frozen before Phase 2)

```php
// kaya-theme/inc/orders-flowhub.php
function kaya_flowhub_transport(): string; // 'toolkit' | 'direct'
function kaya_order_flowhub_submit( int $order_id ): array|WP_Error;
//   success: array{ flowhub_order_id: ?string, status: string, sync: 'synced'|'pending'|'needs_review' }
function kaya_order_flowhub_status( int $order_id, bool $live = false ): array|WP_Error;
//   array{ flowhub_order_id: ?string, flowhub_status: ?string, local_status: string, drift: bool }
function kaya_order_flowhub_patch( int $order_id, array $changes ): array|WP_Error;
function kaya_order_flowhub_customer( int $order_id, bool $dry_run = true ): array|WP_Error;
```

- **Toolkit path** calls `WP_MCP_AI_FlowHub_Order_Service` (shared outbox/ledger) and listens to `do_action( 'wp_mcp_ai_flowhub_order_status_changed', $row, $old, $new, $source )` to append theme events.
- **Direct path** (production SiteGround if the Pro toolkit is not installed there — P0.8) implements the same request semantics in the theme with its own non-autoloaded options and OAuth token cache; **both paths must pass the same contract test suite** (mocked HTTP).
- Errors are always `WP_Error` with codes: `kaya_flowhub_not_configured`, `kaya_flowhub_auth_failed`, `kaya_flowhub_validation`, `kaya_flowhub_rate_limited`, `kaya_flowhub_unavailable`, `kaya_flowhub_ambiguous`, `kaya_flowhub_disabled`.

---

## 3. Data model and migration

### 3.1 Toolkit tables (Proposal 211 §5.4 + additive columns before first release)

Apply these additions to the DDL in Proposal 211 §5.4 in the first migration (no upgrade cost since the tables do not exist yet):

| Table | Additions |
|---|---|
| `wp_mcp_ai_flowhub_orders` | `connection_id VARCHAR(64) NULL`, `lock_token CHAR(36) NULL`, `locked_until DATETIME NULL`, `request_hash CHAR(64) NULL`, `flowhub_customer_id VARCHAR(64) NULL`, `reconcile_state VARCHAR(24) NULL`, `last_reconciled_at DATETIME NULL`; index `claim_idx (sync_status, next_attempt_at, locked_until)`; replace Proposal 211's `UNIQUE KEY external_ref` with `UNIQUE KEY connection_external_ref (connection_id, external_ref)` and a plain `KEY external_ref` (a multi-site toolkit may reuse a ref across connections) |
| `wp_mcp_ai_flowhub_order_events` | add `data_hash CHAR(64) NOT NULL`; `data` stores the exact canonical JSON string written; hash chain uses `data_hash` (see §3.3); keep Proposal 211's `prev_hash`, `hash`, `source`, `actor_id`, `occurred_at`, unique dedupe |

- `sync_status` enum: `queued`, `submitting`, `created`, `failed`, `needs_review`, `reconciled`.
- `status` enum: Flowhub statuses (`new`, `started`, `ready`, `inQueue`, `inTransit`, `delivered`, `sold`, `unableToComplete`, `unableToVerify`, `deleted`) plus `queued`, `failed`.
- Schema version option: `wp_mcp_ai_flowhub_orders_db_version`; `WP_MCP_AI_FlowHub_Orders_Store::maybe_upgrade()` hooked on `init` (cheap option compare, runs `dbDelta` only when behind).
- No rows are purged automatically in Phases 1–3; retention default 24 months is documented and only enforced by an opt-in CLI in Phase 4+.

### 3.2 Theme tables (Proposal 211 §6.1)

Implement the five tables as specified in Proposal 211 §6.1 with these concrete additions:

| Table | Additions / indexes |
|---|---|
| `wp_kaya_orders` | `flowhub_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0`, `flowhub_next_attempt_at DATETIME NULL`, `flowhub_last_attempt_at DATETIME NULL`; `flowhub_sync` accepts `pending`, `submitting`, `synced`, `failed`, `needs_review`, `manual`; UNIQUE `ref`; KEY `status_house_type (status, house, type)`, KEY `flowhub_order_id`, KEY `retention (retention_until, legal_hold)`, KEY `created_at` |
| `wp_kaya_order_events` | add `data_hash CHAR(64) NOT NULL`; `data` stores the exact canonical JSON string written; UNIQUE `(order_id, seq)`; KEY `event`, KEY `occurred_at` |
| `wp_kaya_order_evidence` | KEY `order_kind (order_id, kind)`; KEY `sha256` |
| `wp_kaya_drivers` | KEY `status_expiry (status, licence_expiry)` |
| `wp_kaya_reports` | KEY `report_lookup (report_date, report_type, house)` (not UNIQUE: an amended report is a new row referencing the prior one via `meta`) |

- Installer: `kaya_orders_maybe_upgrade()` on `after_setup_theme` (option `kaya_orders_db_version` compare), `dbDelta` with WordPress formatting rules, capabilities added on upgrade only (never removed), never drop tables on theme switch.
- Capabilities (granted to `administrator` and `shop_manager` on upgrade): `kaya_view_orders`, `kaya_manage_orders`, `kaya_assign_drivers`, `kaya_manage_drivers`, `kaya_close_orders`, `kaya_send_reports`.
- Schema version option: `kaya_orders_db_version`.

### 3.3 Concurrency protocol

**Toolkit outbox claim (per order row):**

1. `UPDATE {orders} SET sync_status = 'submitting', lock_token = %s, locked_until = %s, flowhub_last_attempt_at = %s, attempts = attempts + 1 WHERE id = %d AND sync_status IN ('queued','failed') AND (locked_until IS NULL OR locked_until < %s)`.
2. If `$wpdb->rows_affected !== 1`, another worker owns it — return without calling Flowhub.
3. Call Flowhub outside any transaction; then a single conditional `UPDATE` writes the outcome (`created`/`failed`/`needs_review`), clears the lock, and appends the event (`INSERT`). Wrap the outcome row update + event insert in a transaction; append event under `SELECT … FOR UPDATE` on the order row to serialise the hash chain.
4. Stale lease (5 min) may be reclaimed only when `locked_until < now` — never while a request is in flight.

**Theme event sequence:** inside a transaction, `SELECT ... FOR UPDATE` the order row (or rely on the optimistic `version` check), compute `seq = max(seq) + 1` and `prev_hash` from the last event, insert the event, update the order row (`version = version + 1`). Retry once on deadlock (MySQL error 1213). No HTTP inside the transaction.

**Hash scheme (both ledgers):** store `data` as the exact canonical JSON string written (fixed field order, `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`, UTC `Y-m-d H:i:s`, integer money) and store `data_hash = sha256( $data_bytes )`; chain hash = `sha256( prev_hash . '|' . occurred_at . '|' . event_name . '|' . status_from . '|' . status_to . '|' . data_hash )`. Verification re-hashes the stored `data` bytes, compares `data_hash`, then recomputes the chain — never re-serialise parsed JSON to verify. Include known test vectors in unit tests.

### 3.4 Time and money

- Store all timestamps in UTC `DATETIME` via `gmdate( 'Y-m-d H:i:s' )` or `DateTimeImmutable::setTimezone( new DateTimeZone( 'UTC' ) )`.
- Display via `wp_date()` using `wp_timezone()`; derive `report_date` and "today" in **America/Jamaica**.
- Flowhub `externalCreatedAt` / `requestedFulfillmentTime*` serialised as ISO-8601 with offset (`wp_date( 'c', $utc_ts )`).
- Money columns end in `_jmd` and hold integers (whole JMD). Totals computed server-side from the catalogue, never from the request. No `fees`, no loyalty points until P0.5 confirms units.

---

## 4. State machines

### 4.1 Kaya order status (theme) — guarded transitions

Implement `kaya_order_allowed_transitions()` returning `from => [ to => guard_callable ]`, used only by `kaya_order_transition( $order_id, $new_status, $context )`. The guard table is Proposal 211 §4.3 verbatim, encoded as data:

| From | To | Guard |
|---|---|---|
| `received` | `verified` | call recorded + ID checked + age 18+ + recommendation checked; **delivery only:** address confirmed + proof-of-address type recorded |
| `received` | `cancelled` | reason recorded, before dispatch |
| `verified` | `prepared` | pick list checked + exit labels recorded (where applicable) + bag sealed |
| `verified` | `ready` | **pickup only**, verified + (pack optional) |
| `prepared` | `ready` | verified; **delivery:** driver assigned, active, licence not expired |
| `ready` | `dispatched` | delivery only + driver assigned + driver acknowledged pickup/manager confirms departure |
| `ready` | `closed` | **pickup only** collected at counter, payment + receipt |
| `dispatched` | `delivered` | POD required fields + ≥1 evidence photo stored |
| `dispatched` | `unable_to_complete` | reason recorded |
| `delivered` | `closed` | payment method/amount/ref + receipt sent/scheduled + POS sale ref recorded or `pending_sold` |
| `verified`/`prepared`/`ready` | `unable_to_verify` / `cancelled` | reason recorded; not after `dispatched` for cancel |
| `ready`/`dispatched` | `ready` | reassignment path: revoke previous driver token, append event; allowed only via explicit reassign action |

- Any transition not in the table returns `WP_Error( 'kaya_invalid_transition' )`.
- Every successful transition appends `kaya_order_events` (`event = 'status'` or a semantic name such as `verified`, `prepared`, `ready`, `dispatched`, `delivered`, `closed`) with `status_from`, `status_to`, actor, source, data.
- Every **terminal** state (`closed`, `cancelled`, `unable_to_verify`, `unable_to_complete`, `rejected`) sets `retention_until` = that terminal transition's UTC date + 7 years; open orders keep `retention_until = NULL` and are never purged. (`closed` uses `closed_at`; the other terminals use their transition timestamp.)

**Pickup path (v1).** `type = pickup` never enters driver, dispatch or POD states: `received → verified` (ID / age 18+ / recommendation checked; call optional; delivery address and proof-of-address fields skipped) → `prepared` **optional** (only if the house prints exit labels or packs) → `ready` (manager; no driver required) → `closed` at the counter (payment collected, POS sale completed, receipt emailed, sale ref recorded). Expected Flowhub statuses for pickup: `new → ready → sold`. If Flowhub reports `inTransit`/`delivered` for a pickup order, that is recorded as a drift flag, not an automatic transition. Pickup orders are **excluded from the CLA off-site delivery daily report** by default (confirm with client/Authority in P0.6); they still live in the workspace and audit trail under the same retention policy.

### 4.2 Sync status (theme ↔ toolkit)

| Local situation | Theme `flowhub_sync` | Toolkit `sync_status` | Visible UI |
|---|---|---|---|
| Order just created; job queued | `pending` | `queued` | "POS sync pending" |
| Worker in flight | `submitting` | `submitting` | "Submitting…" |
| Flowhub returned `orderId` | `synced` | `created` (then Flowhub `status`) | "Sent to POS — Flowhub #…" |
| Validation 4xx (terminal) | `failed` | `failed` | Error message + "Fix & retry" (creates a new payload version; operator confirm) |
| Ambiguous failure (timeout/5xx) | `needs_review` | `needs_review` | "Check POS before retrying" + reconcile button |
| Operator resolved without POS order | `manual` | `failed` (recorded) | "Not in POS — manual" |
| Reconciled match found | `synced` | `reconciled` | "Matched in POS" |

- Flowhub statuses map to expected Kaya states per Proposal 211 §4.3 and Appendix A. A disagreement appends both facts and sets a `drift` flag; **never** overwrite a human-entered Kaya status automatically.

### 4.3 Toolkit `needs_review` resolution flow

1. `reconcile` (nightly or button) calls `get_orders_by_location( location_import_id, since )`; matches by `flowhub_order_id` first, then by `external_ref`/`externalId` **only if P0.11 confirms the field exists**.
2. Match found → update `flowhub_order_id`, status, `sync_status = 'reconciled'`, append `reconcile_match` event.
3. No match found and the row is older than the ambiguity window (e.g. 30 min) → leave `needs_review` and show an operator action:
   - **"Mark as not created & re-submit"** — writes event `operator_resubmit_confirmed` with actor, resets to `queued` with a new `request_hash` version, requires `manage_options` and explicit confirm.
   - **"Mark as manually created in POS"** — records a POS sale/order ref, sets `reconciled`/`synced`.
4. Every operator action is an event; no silent state changes.

---

## 5. Phase 0 — Discovery and safety prerequisites (2–3 dev-days)

Do not write any code that submits to Order Ahead until G0 passes. All probes are read-only; no `POST` to Flowhub, no option writes without a recorded decision.

| ID | Task | Steps | Output / acceptance |
|---|---|---|---|
| P0.1 | OAuth2/Auth0 credentials and token contract | Email `api@flowhub.com` + submit `flowhub.com/api-integration-request` using the question list in §13. Confirm: token URL/tenant, audience, client-auth method (Basic vs body), grant type, token TTL, refresh policy, whether Order Ahead is enabled for Kaya's locations/licence. Test token acquisition from the US2 runtime **read-only** (token request only) with proxy on and off. | Credentials in the password manager; contract note; token TTL recorded; no secrets in repo/docs |
| P0.2 | Product identifier | Compare 5 SKUs from `wp_jet_cct_flowhub` (`product_id`, `variant_id`, `sku`) against Flowhub Order Ahead guidance. Ask Flowhub which field `orderItems[].productId` accepts (spec says number; observed UUIDs). Optionally use P0.14 MCP reads to sample catalogue product/variant IDs. **Evidence gathered 2026-12-16:** local `wp_jet_cct_flowhub` 860 rows — sampled 500 all have UUID `product_id` and UUID `variant_id`, non-empty `sku`; live inventory `/v0/locations/{id}/inventoryNonZero` 201 items all UUID `productId`/`variantId`/`parentProductId`, no numeric ID; live Orders v1 line items also UUID `productId`/`variantId`. **Still needs Flowhub confirmation** whether Order Ahead accepts a UUID string for `productId` despite the spec typing it as `number`; default stays `flowhub_product_id_field = product_id` (alternative `variant_id`). | Decision recorded: `product_id` UUID default pending Flowhub confirmation |
| P0.3 | Postback contract and `PATCH` semantics | Ask Flowhub: method, headers, signature/HMAC (algorithm, header names, signed content), retries, timeout, expected 2xx body; whether `PATCH /orders/{orderId}` changes window/notes/cancel and which statuses are POS-driven. If possible capture one real postback to a staging endpoint that logs headers only. | Verification mode chosen (HMAC vs token-in-URL); `PATCH` capability flag; sample headers recorded (secret redacted) |
| P0.4 | Orders API v1 access | Record which identifier `/v1/orders/findByLocationId/{id}` expects (`location_id` UUID worked in the probe); confirm pagination, date filters, max range, `store_id` requirements for customer create/update; confirm rate limits. **Verified 2026-12-16:** path `importId` = location UUID; orders `page`/`page_size` (tested 200)/`order_by` + date-only `created_after`/`created_before`; customers `page`/`page_size` (tested 200, page 2 differs) with `{status:200,data:[...]}` envelope; unknown customer ID returns `{status:200,data:[]}`. `store_id`/customer write permissions and rate limits still unprobed (no writes). | Contract note; `location_import_id` default decision |
| P0.5 | Jamaica customer/address fields | Confirm `address.state`/`zip` handling for Jamaica, `birthDate` requirement, `medRecOrBoth`/`medId`/`medExp`, `orderType=delivery` availability, fees/tax handling; whether `fees[].amount` is pennies and whether we should send fees at all. | Contract note; payload builder rules frozen |
| P0.6 | CLA daily report, labels, signature | Confirm report format/recipient(s), per-house vs combined, receipts as pages vs attachments, photo resolution, exit-label fields/dimensions, whether a signature is required. | Written confirmation; template spec |
| P0.7 | PDF engine spike | Trial `dompdf/dompdf` bundled in `kaya-theme` on PHP 8.2 (SiteGround staging) with a synthetic 200-order report + 40 reduced photos: measure peak memory, time, output size; evaluate NV oOS Pro PDF service; keep print-HTML fallback. **Done locally 2026-12-16 (PHP 8.3, no GD, NV oOS Complete vendor Dompdf 3.1.6):** 50 orders + 40 photos = 84 MB / 3.8 s / 150 KB PDF; 100 orders = 140 MB / 9.5 s / 264 KB; 200 orders = 254 MB / 30 s / 492 KB; 200 orders OOM at 128 MB. Decision: use Complete's vendor Dompdf via the report filter with a pre-flight memory budget (`48 MB + 1.6 MB/order`, after `wp_raise_memory_limit( 'admin' )`) and HTML fallback when the limit is lower. Confirm production `memory_limit`/`WP_MAX_MEMORY_LIMIT` on first live report. | Decision recorded; engine = NV oOS Complete Dompdf with HTML fallback |
| P0.8 | Privacy, age, flags, transport decision | Privacy policy draft updated (remove "not stored"; see §18.6); `config/checkout-rules.json` confirmed all cannabis profiles already use `age_gate: 18` (2026-12-16); NV oOS Complete (Pro) confirmed active on the production host (2026-12-16), so the toolkit transport is available — record the final toolkit vs direct transport choice; confirm feature flags defaults. Transport decision recorded (2026-12-16): Pro Flowhub toolkit `WP_MCP_AI_FlowHub_Order_Transport` is the primary order path on production (NV oOS Complete active); the direct theme `kaya_orders_flowhub_*` path stays as the contract-tested fallback. Feature flag defaults confirmed: `kaya_orders_enabled=0`, `kaya_orders_shadow_mode=1`, `kaya_orders_flowhub_enabled=0`. | Signed checklist; transport decision recorded |
| P0.9 | Egress matrix (remaining) | From SiteGround staging3 and production shells, and the local Docker stack (`mu-plugins/_kaya-local-http.php` allowlist), capture `curl -s https://ipinfo.io/json`; test `GET /v1/customers?limit=1` with `clientId` + `key` with and without the Webshare proxy; test the OAuth token endpoint reachability once credentials exist. **Captured 2026-12-16:** US2 `64.23.142.226` → Santa Clara CA, US, direct; SiteGround production and staging both `35.215.68.39` → Los Angeles CA, US (Google Cloud), direct `api.flowhub.co` reachable (`401` in ~0.15 s without auth); local Docker outbound blocked by `mu-plugins/_kaya-local-http.php`. No proxy needed on US2/SiteGround for network reachability; credentialed call + OAuth token endpoint still to run. | Egress table per environment; `proxy_enabled` decision per host |
| P0.10 | **Do first:** redact the Flowhub `key` header + token-response previews + rotate the legacy key | (a) Patch `WP_MCP_AI_Logger::is_sensitive_context_key()` to treat `key` as sensitive (exact match; be mindful of false positives in generic contexts — scope if needed) and add a test asserting `request_headers['key'] === '[redacted]'`. (b) Close the JSON-preview leak: `WP_MCP_AI_HTTP` logs a 300-char response preview and the current string redaction misses `{"access_token":"…"}`. Either suppress `http_api_debug` logging for OAuth token requests or scrub sensitive JSON keys (`access_token`, `refresh_token`, `id_token`, `client_secret`, `api_key`, `password`, `secret`, `key`, `token`) in string previews; add a test with a token-response fixture asserting no token appears in the sanitised context. (c) Rotate the legacy Flowhub API key; update toolkit settings + `conn_zcexb9ae2qeg`; verify inventory sync still returns `200`. | Redaction tests (header + token preview) green; rotated key verified; rotation recorded in ops notes (no key in docs) |
| P0.11 | Reconciliation identifiers | Inspect one `/v1/orders/findByLocationId/{location_id}` response (read-only) for fields that map a POS order back to `external_ref` (customer externalId/email/createdAt/order id). Record pagination limits. If no external ref exists, record the fallback: match by time window + customer + items, else manual. **Done 2026-12-16 (read-only, US2, latest 200 orders):** response is `{total, orders}` (no `meta`); query uses `page`, `page_size` (tested 200; spec max 10000), `order_by`, and date-only `created_after`/`created_before` (`Y-m-d`; full ISO datetime returned `404`). **No external-ref field exists** — `orderId`, `originalSaleId`, `integratorId` were null across all 200; keys are `id`, `createdAt`, `completedOn`, `orderStatus` (`sold`), `orderType` (`walk-in`), `customerId`, `fullName`, `itemsInCart`, `payments`, `receiptId`, `totals`, `voided`. Matching algorithm: primary by stored `flowhub_order_id`; fallback manual link or time-window + customer + items match (no automated heuristic by default). Fixed reconcile parser/pagination to the real envelope. | Matching algorithm documented; fixture saved (see P0.12) |
| P0.12 | Sanitised fixtures | Capture redacted JSON fixtures for: inventory page (small), customer list page, orders-by-location page (2 records), Order Ahead status 401 body, v1 200 envelopes. Place in `tests/fixtures/flowhub/*.json` (no PII, no tokens, no real customer names — synthesise). **Updated 2026-12-16:** `orders-by-location.json` now mirrors the real `{total, orders}` 2-record shape with all observed keys; `customers-list.json` mirrors `{status: 200, data: [...]}` with the observed customer keys; added `order-status-401.json` (`{"code":401,"message":"Jwt is missing"}`). All values synthetic. Added `inventory-page.json` from the live `{status: 200, data: [...]}` shape (201 items observed, all UUID product/variant/parent IDs; whole-JMD `priceInMinorUnits`). Also caught live: customer phone lookup requires `phone_number` (`phone` is ignored and returns 100 unfiltered customers); email is not a server-side filter — client/transport now filter bounded pages locally. | Fixtures reviewed and committed with the first test PR |
| P0.13 | **new** — Action Scheduler/cron runner check | On US2 and SiteGround staging, schedule a test async action and confirm it runs (check `actionscheduler_actions`/logs); confirm the effect of `zz-nvoos-schedule-queue-only` on US2; confirm `wp action-scheduler run` works over WP-CLI; confirm a recurring action fires. **Verified 2026-12-16:** US2 has `DISABLE_WP_CRON=true` and `zz-nvoos-schedule-queue-only.php` (disables Action Scheduler async runner and Pro Schedule async runner; system cron runs `wp cron event run --due-now`). Queue is active: 2,686 complete / 2,016 failed, recent attempts at 07:55, 08:10 and 08:25 UTC; recurring `wp_mcp_ai_flowhub_full_sync` scheduled. SiteGround staging: `wp action-scheduler run --hooks=<hook>` works over WP-CLI — probe action ran, completed and wrote its option, then the probe mu-plugin/option/action+log rows were removed. Staging recurring `action_scheduler_run_queue` is due (`woocommerce_cancel_unpaid_orders` completed historically); maintenance-mode 503 could delay loopback cron, use WP-CLI/system cron for staging checks. | Evidence recorded; queue-only runner confirmed on US2; WP-CLI runner confirmed on staging |
| P0.14 | **new** — Connect Flowhub MCP (user OAuth) as a read-only discovery aid — **not an order path** | Flowhub MCP connector: `https://mcp.flowhub.com` (or `https://mcp.flowhub.com/mcp` depending on client). In NV oOS: connection `conn_zcexb9ae2qeg` is already `flowhub_mode: mcp` with `flowhub_mcp_url` empty → default `https://mcp.flowhub.com`; complete the MCP Apps OAuth connect (`build_flowhub_mcp_app_config`, auth_type `oauth`, token stored encrypted in `mcp_oauth`) with the Flowhub admin login via the assistant MCP Apps metabox — or connect in the external AI client. Record `tools/list`; sample product/variant UUIDs, locations, pricing/fees/catalogue fields to cross-check P0.2/P0.4/P0.5. Confirm the tools list contains **no** order/checkout/check-in creation tool and do not perform MCP writes. OAuth inherits the Flowhub user's role permissions (admin); keep the token secret. | Tools list recorded; product/variant/location samples saved; written confirmation MCP cannot create orders; `mcp_oauth` populated only on the runtime connection; no MCP token used in the order path |

**Gate G0 (exit criteria):** P0.1–P0.14 answered or explicitly deferred with a safe default from research §4; P0.10 merged and key rotated; fixtures committed; `kaya_orders_flowhub_enabled` remains `0`; a written "contract notes" appendix exists (recorded in §13).

---

## 6. Phase 1 — Flowhub toolkit Order Ahead foundation (8–10 dev-days)

Repository: `mcp-ai-wpoos`. Branch `feat/flowhub-order-ahead-phase-1` from `alpha-working`. Stage explicit paths only; do not `git add -A`.

### T1.1 — OAuth2 token lifecycle and proxy-aware transport

**Files:** `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php` (extend), new option `wp_mcp_ai_flowhub_order_settings` (non-autoloaded), helper `addons/pro/includes/class-wp-mcp-ai-flowhub-oauth.php` **new** (token cache/lock, keeps the client focused).

**Steps:**

1. Add option schema (created via `add_option( 'wp_mcp_ai_flowhub_order_settings', array(), '', 'no' )` on upgrade; read with defaults):
   `order_ahead_enabled` (bool, false), `oauth_enabled` (bool), `oauth_client_id`, `oauth_client_secret` (encrypted), `oauth_token_url` (default `https://flowhub.auth0.com/oauth/token`, confirmed in P0.1), `oauth_audience`, `store_id`, `location_import_id`, `postback_secret` (encrypted), `postback_verification` (`hmac|token`), `order_sync_interval` (default 300 s), `order_poll_batch` (default 25), `order_max_attempts` (default 5), `reconcile_interval` (default 86400 s), `order_retention_months` (default 24). Provide `get_order_settings()` / `update_order_settings()` helpers; secrets encrypted via `WP_MCP_AI_Pro_Remote_Site_Manager::encrypt_value()`; mask on read for display; keep existing value when a form submits an empty secret.
2. `WP_MCP_AI_FlowHub_Client::api_root_url()` derives `https://api.flowhub.co/` from `base_url` (`https://api.flowhub.co/v0/`); `business_base_url()` returns the `/v1/` base for Orders API v1.
3. `WP_MCP_AI_FlowHub_OAuth::get_token( $force = false )`:
   - cache key: `mcp_ai_flowhub_token_` + `substr( hash( 'sha256', $token_url . '|' . $client_id . '|' . $audience ), 0, 32 )` transient; store the token **encrypted** with `WP_MCP_AI_Pro_Remote_Site_Manager::encrypt_value()` (transients fall back to `wp_options` when no persistent object cache); decrypt on read; expiry `expires_in - 60`, min 60 s; delete on `invalidate()`;
   - single-flight lock: `add_option( 'mcp_ai_flowhub_oauth_lock_' . $slot, time(), '', 'no' )` (atomic unique key) with 30 s stale takeover; `delete_option()` in `finally`;
   - `wp_remote_post()` with `grant_type=client_credentials` and client auth per P0.1 (Basic header or body), `timeout => 10`, `sslverify => true`, `redirection => 0`, proxy applied per request;
   - on HTTP error: brief negative cache (e.g. 30 s transient) to avoid hammering; return `WP_Error( 'wp_mcp_ai_flowhub_auth_failed' )` with sanitised message (never echo the secret or full body);
   - `invalidate()` clears the token transient.
4. Proxy per request: add `apply_proxy_to_request( $callback )` helper; inside `request_json()` register `add_action( 'http_api_curl', $proxy_cb, 10, 1 )` immediately before `wp_remote_request()` and `remove_action()` in `finally`. Never leave a hook registered.
5. `request_json( string $method, string $path, ?array $body = null, string $auth = 'oauth', array $options = array() ): array|WP_Error`:
   - `auth = 'key'` sends `clientId` + `key`; `auth = 'oauth'` sends `Authorization: Bearer <token>`; `auth = 'auto'` prefers `oauth` when configured and falls back to `key` only for endpoints documented to accept it (Orders v1);
   - URL = `api_root_url()` + ltrim($path, '/'); for legacy v0 paths callers pass `v0/...`;
   - supports `GET/POST/PATCH/PUT`; body JSON-encoded; `limit_response_size => 5242880`; `redirection => 0`; `sslverify => true`; default timeout 20 s;
   - throttles 200 ms; on 401 with `auth=oauth` force-refresh once and retry once; returns decoded array or `WP_Error` with `status` and sanitised Flowhub message;
   - never logs request headers or tokens.
6. `check_connection()` returns a structured array: `legacy` (GET `/v0/locations/{location_id}/inventoryNonZero?limit=1` with key), `orders_v1` (GET `/v1/customers?limit=1` with `auto`), `oauth` (token acquisition + one v1 read when enabled), `proxy` (configured/used), and message. **Do not call root `/health`, `/version`, `/authTest`** (verified `404`).

**Tests (`tests/test-flowhub-oauth.php`, `tests/test-flowhub-client-order-ahead.php`):**

- valid token response → cached transient set, second call hits cache (assert request count via `pre_http_request` mock);
- `expires_in` ≤ 60 s clamps expiry to ≥ 60 s; expired transient triggers refresh;
- concurrent-token single-flight: second caller blocks/returns cached token (lock option present → wait loop up to 2 s in test; use filter to shorten);
- 401 on resource → one refresh + one retry; second 401 → `auth_failed`;
- proxy hook: present only during request; absent after success and after `WP_Error` (assert `has_action( 'http_api_curl' )` false);
- redaction: no token/secret in `WP_Error` message or logged context;
- `api_root_url()` derivation from custom base URL;
- `check_connection()` returns expected structure and calls only the two verified endpoints.

**Acceptance:** tests green; `composer run lint` clean on touched files; no `Authorization`/`key`/secret in any log fixture.

### T1.2 — Client methods, payload builder and validator

**Files:** add methods to `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php`; new `addons/pro/includes/class-wp-mcp-ai-flowhub-order-payload.php` (pure builder/validator/status map/E.164).

**Methods (per Proposal 211 §5.2, corrected):**

| Method | Request | Auth | Notes |
|---|---|---|---|
| `create_order_ahead( array $payload )` | `POST order-ahead/v0/create` | oauth | never auto-retried (service handles R3) |
| `get_order_status( string $order_id )` | `GET order-ahead/v0/orderStatus/{orderId}` | oauth | URL-encode id |
| `patch_order( string $order_id, array $payload )` | `PATCH orders/{orderId}` | oauth | only if P0.3 allows |
| `trigger_order_postback( string $order_id )` | `POST orderPostback/{orderId}` | oauth | diagnostics |
| `get_orders_by_location( string $location_ref, array $query = array() )` | `GET v1/orders/findByLocationId/{location_ref}` | oauth/key | `location_ref` = `location_import_id` ?: `location_id` (P0.4) |
| `get_orders_by_customer( string $customer_id )` | `GET v1/orders/findByCustomerId/{customerId}` | oauth/key | reconcile/support |
| `find_customer_by_phone( string $phone )` | `GET v1/customers/findByPhoneNumber` + query | oauth/key | confirm exact query param in P0.4 |
| `get_customer( string $customer_id )` | `GET v1/customers/{customerId}` | oauth/key | |
| `create_customer( array $data, string $store_id = '' )` | `POST v1/customer?store_id=` | oauth/key | store_id required per spec if confirmed |
| `update_customer( string $customer_id, array $data, string $store_id = '' )` | `PUT v1/customer/{customerId}?store_id=` | oauth/key | |

**`WP_MCP_AI_FlowHub_Order_Payload` (pure, unit-testable):**

- `build( array $order ): array` — deterministic field order; required `externalCreatedAt` (ISO-8601 with offset from UTC timestamp), `customer`, `orderItems`; optional `orderType` (`delivery|pickup`), `address` (delivery), `requestedFulfillmentTimeStart/End`, `postbackUrl`, `customerNote`, `cartDiscountNote`, `customerId`, `loyaltyPointsInPennies`; **never** `fees`/loyalty until P0.5.
- `validate( array $payload ): true|WP_Error` — required fields; enum checks; `orderItems` ≥ 1, `quantityPurchased ≥ 1` integer; `productId` non-empty (type per P0.2 configurable `flowhub_product_id_field`); `customer.phone` E.164; `medRecOrBoth ∈ med|rec|both`; `medId`/`medExp` pairing; `address` required when delivery with `street1`, `city`, `state`, `zip`; unknown keys rejected (fail closed); `externalCreatedAt` valid ISO-8601 with timezone.
- `normalize_phone_jm( string $raw ): string|WP_Error` — strip non-digits; accept `+1876…`, `1876…`, `876…`, `658…`; return `+1` + 10 digits; reject lengths other than 7/10/11 with JM prefixes.
- `split_name( string $name ): array{first,last}` — first token / remainder (single word → first only, last empty string; confirm Flowhub acceptance if last empty).
- `map_status( string $flowhub_status ): string` — Flowhub status → expected Kaya status (Proposal 211 Appendix A); unknown status returns `unknown` and is stored verbatim, never guessed.
- `canonical_hash( array $data ): string` — canonical JSON + sha256 (shared by payload hash / event hash).

**Tests (`tests/test-flowhub-order-payload.php`, extend `tests/test-flowhub-client-order-ahead.php`):**

- valid pickup and delivery payloads; missing/extra/typed-wrong fields matrix;
- E.164 cases: `876-555-1234`, `1 876 555 1234`, `+1 (876) 555-1234`, `658-555-1234`, invalid lengths, letters;
- medId without medExp → error; medExp without medId → error; `medRecOrBoth=rec` accepts absent medId (confirm with P0.5; encode as rule);
- delivery without address → error; address missing each required field → error;
- product id field selection (`product_id` vs `variant_id`) produces the configured value;
- no `fees`/loyalty keys ever present;
- status map round-trip for all 10 Flowhub statuses plus unknown;
- `externalCreatedAt` has offset; `requestedFulfillmentTimeStart` parsed correctly across UTC/JM boundary (a 23:30 UTC order is 18:30 JM same day);
- method endpoint/auth tests with `pre_http_request` mock: paths, method, headers, body, query args; all error classifications (`validation`, `rate_limited`, `auth_failed`, `unavailable`, `ambiguous`).

### T1.3 — Orders store and event ledger

**Files:** new `addons/pro/includes/class-wp-mcp-ai-flowhub-orders-store.php`.

**Steps:**

1. `install()` / `maybe_upgrade()` using `dbDelta` with the DDL from Proposal 211 §5.4 **plus** the addenda in §3.1; option `wp_mcp_ai_flowhub_orders_db_version`.
2. Repository methods: `create_or_get( string $external_ref, array $row ): array{created:bool, id:int}` — `INSERT` with UNIQUE `external_ref`; on duplicate fetch existing and compare `payload_hash` (mismatch → `WP_Error( 'wp_mcp_ai_flowhub_ref_conflict' )`); `get( int $id )`, `get_by_ref( string $ref )`, `get_by_flowhub_id( string $id )`, `list( array $args )` (filters: status, sync_status, location, date, ref; pagination), `claim_for_submission( int $id, string $token ): bool`, `release_claim`, `record_attempt_result( int $id, array $result )` (transactional row update + event append), `append_event( int $order_row_id, string $event_name, array $fields )` (hash chain under row lock), `verify_chain( int $order_row_id ): true|WP_Error`, `update_status_from_flowhub( int $id, string $flowhub_status, string $source )` (conditional, non-regressing for terminal statuses, returns `old/new/changed`), `summary_counts()`.
3. Event hash per Proposal 211 §5.4 (`prev_hash|occurred_at|event_name|status|data_hash`), canonical JSON for `data_hash`.
4. `record_attempt_result` must be atomic: `START TRANSACTION` → `SELECT id FROM orders WHERE id=%d FOR UPDATE` → `UPDATE` row → `INSERT` event → `COMMIT`; rollback on error; no HTTP inside.
5. Never expose an update/delete method for events.

**Tests (`tests/test-flowhub-orders-store.php`):**

- schema creation (upgrade from no option; idempotent re-run);
- create/get duplicate ref with same hash returns existing, different hash returns conflict;
- claim: only one of two concurrent-style claims wins; stale lease reclaim after `locked_until` passes; release clears;
- event chain: hashes match known vector; `verify_chain` true; tamper one row → false;
- status updater never regresses `sold`/`deleted` and reports `old/new/changed`;
- `list()` filters + pagination; `summary_counts()`.

### T1.4 — Order service, outbox worker, retry policy

**Files:** new `addons/pro/includes/class-wp-mcp-ai-flowhub-order-service.php`.

**Methods and behaviour:**

1. `enqueue( array $row, array $meta = array() ): int|WP_Error` — creates/gets the local row (`sync_status = queued`), appends `queued` event, schedules `wp_mcp_ai_flowhub_process_order` single action at `time() + 5` (args `[order_row_id]`; skip scheduling if `as_has_scheduled_action` finds one; group `wp-mcp-ai-flowhub`), returns row id. Derives `external_ref` from `$row['external_ref']`; payload hash via `WP_MCP_AI_FlowHub_Order_Payload::canonical_hash`.
2. `process( int $order_row_id ): void` — handler for the Action Scheduler hook:
   - load row; only `sync_status ∈ queued|failed` (with `next_attempt_at` due) proceed; `needs_review` is never auto-processed;
   - `claim_for_submission()`; if false return;
   - build/validate payload; validation failure → `failed` + terminal error (no retry);
   - call `create_order_ahead()`:
     - success: `record_attempt_result()` → `sync_status=created`, `status` = response status (or `new`), `flowhub_order_id`, `synced_at`; event `created`; schedule poll.
     - HTTP 429: release claim, set `sync_status=queued`, `next_attempt_at = now + Retry-After` (capped 15 min), event `rate_limited`; reschedule single action; attempts still counted; if attempts ≥ max → `failed` + alert.
     - HTTP 401 after one refresh: `failed` + `auth_failed` event (token problem is not the order's fault; alert admin; allow manual retry without terminal business failure — document: 401 sets `failed` with operator retry only; no auto-loop to avoid token stampede).
     - HTTP 5xx / timeout / connection reset / proxy error: **do not retry** — `needs_review`, event `ambiguous_failure`, alert admin; schedule reconcile job near-term (e.g. +10 min) to check.
     - HTTP 4xx (other than 401/429): `failed` + stored sanitised Flowhub message; event `validation_failed`.
   - Always clear the lock (`release_claim`) in `finally`; wrap the handler in `try/catch ( Throwable )` so an unexpected error is logged and the row left in a recoverable state instead of failing the Action Scheduler action silently; cast the action's order id argument to `int` before lookup.
3. `refresh_status( int $id, string $source = 'poll' ): array|WP_Error` — `get_order_status`; conditional status update; append `status` event only on change; fire `wp_mcp_ai_flowhub_order_status_changed`. If `flowhub_order_id` empty, resolve via reconcile or return `WP_Error( 'wp_mcp_ai_flowhub_no_order_id' )`.
4. `poll_open_orders(): array` — lock option `mcp_ai_flowhub_poll_lock` (short lease); select rows with `flowhub_order_id` non-null and status in non-terminal set (`new`, `started`, `ready`, `inQueue`, `inTransit`), ordered by `updated_at` asc, limit `order_poll_batch`; refresh each; schedule next run via recurring action (T1.9) not per-run self-scheduling.
5. `handle_postback_pull( string $flowhub_order_id ): void` — async job scheduled by the REST controller; resolves row by `flowhub_order_id`, calls `refresh_status(..., 'postback')`; if row unknown, appends nothing and logs (unknown order ids are ignored; optional reconcile trigger).
6. `reconcile( string $location_ref, string $since = '', bool $dry_run = false ): array` — calls `get_orders_by_location`, paginates per P0.4, matches by `flowhub_order_id` then (if P0.11 confirms) external ref; updates matched rows; imports external orders as event `reconcile_external` (no local business record); flags rows in local non-terminal states missing from POS as `reconcile_state = missing_in_pos` + event; returns counts; never overwrites terminal local status without an event.
7. `retry_now( int $id, string $actor_source = 'cli' )` — operator-only: clears `needs_review` only with explicit `--confirm`/tool `confirm` and writes `operator_resubmit_confirmed` event before resetting to `queued`.

**Tests (`tests/test-flowhub-order-service.php`):**

- enqueue writes row + queued event + schedules action (wrap AS calls in a small injectable adapter for testability);
- success path: create called once; row `created`; event chain valid; no retry scheduled;
- 429 path: backoff scheduled with Retry-After; after max attempts `failed` + alert hook fired;
- 401 path: token refreshed once; second 401 → `failed` + no loop;
- timeout/5xx path: **single** create call, row `needs_review`, reconcile scheduled, no automatic second POST (assert request mock count);
- 4xx validation: `failed`, sanitised message stored, no retry;
- claim race: second `process()` returns early while lock active;
- `refresh_status` change/no-change behaviour; terminal non-regression;
- `reconcile` match by id; match by ref when enabled; missing_in_pos flag; dry-run makes no writes;
- operator `retry_now` requires confirm and records event.

### T1.5 — Postback REST receiver

**Files:** new `addons/pro/includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php`; registration near existing Pro REST bootstrap (confirm namespace pattern in `addons/pro/includes/rest/`, expected `mcp-ai-pro/v1`).

**Steps:**

1. Route `POST /wp-json/mcp-ai-pro/v1/flowhub/order-postback` with `permission_callback = array( $this, 'verify_request' )`, `methods => POST`, no `__return_true`.
2. `verify_request( WP_REST_Request $request ): true|WP_Error`:
   - rate limit by `hash( 'sha256', $_SERVER['REMOTE_ADDR'] . wp_salt( 'auth' ) )` transient 60/min → `WP_Error( 'rate_limited', ..., 429 )` (do not trust `X-Forwarded-For` from the request);
   - if `postback_verification === 'hmac'`: header names/scheme per P0.3; support Standard Webhooks shape (`webhook-id`, `webhook-timestamp`, `webhook-signature` over `id.timestamp.raw_body`) or Flowhub's documented header; verify with `hash_equals()`; timestamp tolerance `300 s` default; if multiple signatures, accept if any valid (rotation); reject on failure (`401`/`403`);
   - else (token mode): query param `token` present, compare hash with stored hash via `hash_equals()`; missing/mismatch → `403`;
   - body size ≤ 64 KB (`$request->get_body()` length check); malformed JSON → `400` in handler;
   - store `webhook-id` (or hash of body) dedupe transient/DB unique event to reject replays early.
3. `handle( WP_REST_Request $request ): WP_REST_Response`:
   - parse JSON only after verification; extract `orderId` (and optional `status`); invalid/missing orderId → `400`;
   - append event `postback_received` with verification flags, order id and payload hash only (never the raw body);
   - schedule async `wp_mcp_ai_flowhub_pull_order_status` (or same hook with source postback) for `orderId`; respond `200 { received: true }` immediately;
   - unknown order id → still 200, log event-less (or a lightweight log) to avoid information leakage; never echo internals.
4. Rate-limit and error responses never reveal whether an order id exists.
5. Register hook in the plugin's REST wiring; add a route self-test via `rest_do_request()` in tests.

**Tests (`tests/test-flowhub-postback-controller.php`):**

- valid HMAC (Standard Webhooks vector + custom header per P0.3), valid token mode, wrong signature, stale timestamp (> 300 s), replay same id deduped, malformed JSON (400), oversized body, missing orderId, rate limit (429), body `status` differs from Flowhub status → the API value wins and a `status` event is appended by the async pull (assert mock GET called);
- assert the route is not accessible without verification (no `__return_true`); assert no `status` change when verification fails;
- assert PII not stored in event data (only ids/hashes).

### T1.6 — Tools, abilities and WP-CLI

**Files:** new tool classes in `addons/pro/includes/tools/flowhub/`:
`class-wp-mcp-ai-pro-tool-flowhub-orders.php`, `-order-status.php`, `-order-create.php`, `-customer-lookup.php`, `-customer-sync.php`; edit `init.php` to register; edit `addons/pro/includes/class-wp-mcp-ai-flowhub-cli.php`; update `addons/pro/includes/tools/flowhub/README.md`; update tool registry docs (`docs/tool-reference.md` if toolkit tools are listed there — check convention).

**Tools (capability `manage_options`; canonical envelope; two-gate sanitisation; safety flags `write`, `external-api`, `requires-credentials` for writes):**

| Tool | Params | Behaviour |
|---|---|---|
| `flowhub_orders` | `action` (`list|get|reconcile`), filters (`status`, `sync_status`, `location`, `since`, `limit`, `offset`), `reconcile` requires `dry_run` default true | reads local store; `reconcile` calls service (dry-run default) |
| `flowhub_order_status` | `order_id` or `external_ref`, `live` (bool, default false) | local + optional live refresh |
| `flowhub_order_create` | payload fields (`external_ref`, `order_type`, `customer`, `items`, `address`, times, note), `dry_run` default true, `confirm` required for write | validates via payload builder; `dry_run` returns the exact outbound JSON (secrets/PII masked in logs); `confirm=true` enqueues; refuses duplicate ref |
| `flowhub_customer_lookup` | `by` (`phone|id|email`), `value` | Orders v1 read via client |
| `flowhub_customer_sync` | customer fields, `dry_run` default true, `confirm` required | create/update via Orders v1; returns mapped fields |

**WP-CLI** (under `wp mcp-ai flowhub`; capability `manage_options`; dry-run default on destructive/write commands; output JSON/text):

```text
wp mcp-ai flowhub auth test [--oauth] [--proxy] [--format=json]
wp mcp-ai flowhub order create --file=<json> [--dry-run] [--confirm]
wp mcp-ai flowhub order status <id|ref> [--live] [--format=json]
wp mcp-ai flowhub order list [--status=] [--sync-status=] [--format=json]
wp mcp-ai flowhub order sync <id>
wp mcp-ai flowhub order reconcile --location=<id> [--since=<date>] [--dry-run] [--confirm]
wp mcp-ai flowhub order retry <id> --confirm
```

**Tests:** extend `tests/test-flowhub-tools.php` and add `tests/test-flowhub-cli.php`: schemas, capability checks, canonical envelopes (success / `WP_Error`), dry-run produces no writes, confirm path enqueues exactly once, two-gate sanitisation sniffs pass (`composer run lint`), CLI argument validation.

### T1.7 — Settings and admin

**Files:** `addons/pro/includes/toolkits/manifests/flowhub.json`, `addons/pro/includes/admin/class-wp-mcp-ai-flowhub-toolkit-settings-page.php`, `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-flowhub-toolkit.php`, `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-settings.php`.

- Add a new settings section/tab **Order Ahead** with the fields from T1.1 (secret fields: password inputs, blank = keep existing, show "Configured" badge not the value).
- Save handler: whitelist keys, sanitise, encrypt secrets with existing helper, `add_option(..., '', 'no')` on first save and `update_option( ..., false )` to keep non-autoloaded; never display secrets.
- Test buttons: `Test OAuth` (token acquisition + one v1 read), `Test proxy` (informational request through the proxy), `Test legacy` (inventory read). Results rendered as structured statuses; no secrets in responses.
- Overview/dashboard widget: pending/failed/needs_review counts, last reconcile, last successful Order Ahead call, proxy status (from the store summary).
- Tests: save round-trip (secrets encrypted at rest, empty leaves unchanged), autoload assertion (`wp_options` autoload flag is `no`), masking, capability check, test connection mocked.

### T1.8 — Reconciliation job

Covered by `Order_Service::reconcile()` (T1.4) plus: a `wp mcp-ai flowhub order reconcile` command (T1.6) and a nightly recurring Action Scheduler action `wp_mcp_ai_flowhub_reconcile` registered in T1.9. Acceptance: dry-run default; matches by id (and ref only if P0.11); drift events; never overwrites terminal local state; results in summary counts.

### T1.9 — Scheduling and background wiring

**Files:** new `addons/pro/includes/class-wp-mcp-ai-flowhub-order-scheduler.php` or add to the service; hook registration in the Pro add-on bootstrap (find where `WP_MCP_AI_FlowHub_CLI` and Flowhub hooks are wired).

- Single action hook: `wp_mcp_ai_flowhub_process_order` → `Order_Service::process( (int) $order_row_id )`; group `wp-mcp-ai-flowhub`.
- Single action hook: `wp_mcp_ai_flowhub_pull_order_status` → `Order_Service::handle_postback_pull( $flowhub_order_id )`.
- Recurring actions (registered on `init` if `as_next_scheduled_action()` returns false; re-check when interval changes):
  - `wp_mcp_ai_flowhub_poll_orders` every `order_sync_interval` (default 300 s);
  - `wp_mcp_ai_flowhub_reconcile` every `reconcile_interval` (default 86400 s; include a lookback `since = last_reconcile - 1 day`).
- Guard all `as_*` calls with `function_exists( 'as_schedule_single_action' )`; if Action Scheduler is unavailable, register a WP-Cron fallback (`wp_schedule_single_event`) and surface a warning in settings; WP-CLI commands still work.
- Respect P0.13 findings (test runner verified).

**Tests:** scheduling registration idempotent (second call does not duplicate); handler wiring; no scheduling when disabled.

### T1.10 — Documentation and gates

- Add `addons/pro/includes/tools/flowhub/README.md` section for Order Ahead tools/CLI/settings; update `docs/tool-reference.md` if toolkit tools are indexed there; update folder READMEs for new subfolders; ensure every new PHP folder has a README per repo convention (`composer run docs:check-folder-readmes`).
- Run: `composer run lint`, `composer run lint:compat`, targeted PHPUnit files then the Flowhub tests; fix all findings.
- PR description: rules R1–R43 mapping, test evidence, migrations, flags, rollback.

**Gate G1a (build-complete — no Flowhub credentials needed):** unit tests (+ PHPCS/PHPCompatibility) green; mocked-contract suite covers every Order Ahead/Orders v1 method and error class; dry-run CLI produces the exact payload; direct-path contract tests green; no secrets in logs.

**Gate G1b (live verification — on credential arrival, see §18.4):** with P0.1 credentials a **supervised** live order against a Flowhub test location succeeds, status is retrievable, postback simulation updates the ledger, reconcile matches it; no secrets in logs. G1b unlocks live submission for the theme (G2b).

---

## 7. Phase 2 — Kaya-theme intake and workflow (7–8 dev-days)

Repository: `kaya-theme` (see Proposal 211 §6 for field-level detail). Work only after the adapter contract (§2.3) is agreed.

### K2.1 — Schema, repository, event ledger, transitions

**Files:** `inc/orders.php`.

- Implement the installer (`kaya_orders_maybe_upgrade()` on `after_setup_theme`, option `kaya_orders_db_version`, dbDelta tables from §3.2), capabilities grant-on-upgrade.
- Functions: `kaya_order_create( array $data ): int|WP_Error` (inside transaction: insert order, `created` event, `version = 1`); `kaya_order_get( int|string $id_or_ref )`, `kaya_order_query( array $args )`, `kaya_order_update_fields( int $id, array $fields, array $event_args )` (optimistic `version`), `kaya_order_add_event( int $order_id, string $event, array $args )` (seq + hash under row lock), `kaya_order_verify_chain( int $order_id )`, `kaya_order_transition( int $order_id, string $status, array $context )` (guard table + event + version bump + hook), `kaya_order_allowed_transitions()`.
- Hooks fired after commit: `kaya_order_created`, `kaya_order_status_changed( $order, $from, $to, $context )`, plus semantic hooks from Proposal 211 §6.13.
- Tests (theme test harness if present; otherwise a PHPUnit suite bootstrapped with the WP test library or WP-CLI integration script): transition matrix allows/denies per table; invalid transition returns `WP_Error`; guard failures have distinct codes; chain hash vector; optimistic lock conflict; caps added once.

### K2.2 — Intake and persistence

**Files:** `template-parts/pickup-request.php`, `inc/pickup-request.php`, `inc/pickup-abilities.php`.

- Fulfilment choice (pickup/delivery) + delivery address fields only for delivery-enabled houses (`kaya_order_delivery_houses` option). Keep Turnstile/honeypot/nonce and existing rate limits.
- `kaya_pickup_submit()`: validate → **persist** via `kaya_order_create_from_pickup( $payload, $lines, $fulfillment )` (totals server-side in whole JMD from `kaya_flowhub_items()`; phone normalised; requested window parsed in `wp_timezone()` to UTC start/end; `ref` = existing `KP-YYMMDD-XXXX`; unique-retry on collision up to 3 times) → enqueue `kaya_order_flowhub_retry` via Action Scheduler (if enabled and not shadow mode; in shadow mode just record) → send the two existing emails (house email includes POS sync status line) → fire existing `kaya_pickup_request_sent` after the order exists.
- Order persistence must never be rolled back because Flowhub is down or email fails; email failure is logged/flag but order survives.
- Abilities `kaya/submit-pickup-request` accepts `fulfillment`, `address`; returns `ref` as before.
- Tests: form submit creates order + events + emails; duplicate submit creates distinct refs; delivery without address rejected; totals cannot be overridden by client; shadow mode does not call transport.

### K2.3 — Transport adapter and retry scheduling

**Files:** `inc/orders-flowhub.php`.

- `kaya_flowhub_transport()`, contract functions (§2.3), `kaya_order_flowhub_enqueue( int $order_id, int $delay = 0 )` scheduling `kaya_order_flowhub_retry` single action (group `kaya-orders`; `as_has_scheduled_action()` guard; fallback WP-Cron), handler `kaya_order_flowhub_process( int $order_id )`:
  - if `kaya_orders_flowhub_enabled` false or shadow mode: append `flowhub_shadow` event, return;
  - claim via `UPDATE … SET flowhub_sync = 'submitting', flowhub_attempts = flowhub_attempts + 1 … WHERE id = %d AND flowhub_sync IN ('pending','failed')` and `flowhub_next_attempt_at <= now`; if 0 rows, return;
  - build payload from the persisted order + line snapshot (product ids/config per P0.2; address; customer); call transport submit with 20 s timeout;
  - success → store `flowhub_order_id`, `flowhub_status`, `flowhub_sync = synced`, event `flowhub_linked`;
  - ambiguous (timeout/5xx) → `flowhub_sync = needs_review`, event `flowhub_ambiguous`; notify manager;
  - 429 → `pending`, `flowhub_next_attempt_at = now + Retry-After`, reschedule; cap attempts (5) → `failed` + alert;
  - 4xx validation → `failed` + sanitised message, event; no auto-retry;
  - 401 after refresh → `failed` + `flowhub_auth_failed` event + alert (no auto-loop).
- Direct-path client (when toolkit absent): non-autoloaded option `kaya_flowhub_direct_settings` (or the option names from Proposal 211 §6.13, encrypted secrets via libsodium/wp-salt helper in theme), OAuth token cache (non-autoloaded transient keyed like toolkit, atomic `add_option` lock), proxy closure per request + `finally` removal, `wp_remote_post` token request, `request_json` equivalents, error classification identical to T1.1/T1.2. Share the payload builder rules (duplicate minimal pure functions or a small class in the theme; keep the same validation matrix tests).
- Local dev note: add `api.flowhub.co` and `flowhub.auth0.com` to the local mu-plugin allowlist for local tests (Proposal 211 §6.14) or test on staging3.
- Tests: mocked HTTP for toolkit path and direct path; claim race; 429/ambiguous/validation paths; shadow mode; transport selection when classes exist/absent.

### K2.4 — Manager order workspace

**Files:** `inc/orders-admin.php`, `assets/css/orders-admin.css` (+ JS if needed).

- Top-level menu **Kaya Orders** (`kaya_view_orders`), screens: Orders list (filters status/house/type/date/sync state/search ref/name/phone; columns; CSV export with nonce+cap), Order detail (stepper, action forms per step, event timeline, evidence gallery, sync panel with submit/retry/pull/reconcile, notes), Drivers, Reports, Settings. All actions: capability + nonce (`check_admin_referer`), `sanitize_*`/`esc_*`, `wp_safe_redirect` with notices; no destructive delete.
- Evidence downloads via `admin-post.php?action=kaya_order_evidence&id=…` (nonce + `kaya_view_orders`), streaming with `X-Content-Type-Options: nosniff`, allowlisted MIME, logged.
- Tests/manual checklist: capability denial matrix (each role sees only allowed actions), nonce failure, XSS payloads escaped, CSV formula-injection guard (prefix leading `= + - @` with `'`), pagination, filter correctness.

### K2.5 — Verification, preparation, ready gates

**Files:** `inc/orders-verification.php`, `inc/orders-preparation.php`, `inc/order-labels.php`.

- Verification form fields per Proposal 211 §6.4; server-side validation; `kaya_order_transition( ..., 'verified', ... )` only when guard passes; optional proof-of-address upload to evidence (`proof_of_address`, private, same upload pipeline).
- Age gate hard-coded **18+**; `config/checkout-rules.json` confirmed all cannabis profiles already use `age_gate: 18` on 2026-12-16 (Q20 closed in-file).
- Preparation checklist per line (picked, label printed, quantity), bag sealed/seal ref, prepared-by; `prepared` event; exit label rendering (`inc/order-labels.php`) with print-ready HTML (and PDF via chosen engine), fields per P0.6, QR containing only the order ref.
- Ready action: guard verified + prepared + (delivery) valid driver; `ready` event; optional Flowhub PATCH if P0.3 permits (best-effort, failures logged, never block).
- Tests: guard matrix (cannot skip verification/prep for delivery; pickup can skip prep; ready requires active unexpired driver), label output escaping, JSON rule fix test.

### K2.6 — Status sync from Flowhub

- Toolkit path: hook `wp_mcp_ai_flowhub_order_status_changed` → find local order by `flowhub_order_id` → append theme event `flowhub_status` with source `flowhub`; if mapped status disagrees with human status, set `metadata['flowhub_drift'] = 1` and flag in admin; never transition automatically except the safe mapping. **Decision:** keep automatic sync informational (flag only) in v1; manager confirms any status change; document in code comments. This avoids overriding human gate rules.
- Direct path: poll `kaya_order_flowhub_status` via the existing poll action (recurring `kaya_order_flowhub_poll`, e.g. every 5 min, batch 25) and map the same way.
- Tests: event appended once per status change; duplicate poll no event; drift flags; terminal status ignored.

### K2.7 — Optional Flowhub customer write

- On verification submit (button "Sync customer to POS", dry-run preview first), call transport customer method mapping name, phone, email, DOB if known, medId/medExp (recommendation), stateId if applicable; handle US-shaped API limits (`state` short code, `zip`); on failure keep Kaya record and set flag `flowhub_customer_sync_failed` with note; log event `flowhub_customer_synced` / `_failed`.
- Tests: mapping, dry-run, failure leaves order intact, no PII in logs.

### K2.8 — Abilities, settings, hooks

**Files:** `inc/orders-abilities.php`, `inc/orders-settings.php`.

- Implement the ability table from Proposal 211 §6.12 with capability checks via the execution context, canonical envelopes, no binary in responses.
- Settings: `kaya_cla_report_email`, `kaya_cla_report_time` (default 23:45), `kaya_order_delivery_houses`, `kaya_order_retention_years` (read-only 7), Flowhub connection test (uses adapter), transport indicator (`toolkit`/`direct`), flags `kaya_orders_enabled`, `kaya_orders_shadow_mode`, `kaya_orders_flowhub_enabled`.
- Hooks from Proposal 211 §6.13 all fired at the right points (after DB commit).
- Tests: capability enforcement, settings sanitisation, flags default values.

### K2.9 — Caching, noindex and performance guards

- Add `kaya_delivery` to `inc/cache.php` bypass args; driver page sends `nocache_headers()`, `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, and a frame-ancestors/X-Frame-Options deny; evidence handler sends `Cache-Control: private, no-store`; admin pages are wp-admin (uncached).
- Verify listing pages' cache behaviour unchanged (no new cookies/queries on public pages); run GTmetrix/Lighthouse spot check on staging (Proposal 211 K5.2).
- Tests: cache bypass unit test; header assertions on driver page.

**Gate G2a (shadow — no Flowhub credentials needed):** on staging3 with shadow mode, a pickup or delivery request creates a persisted order + events + emails; verification → preparation → ready works with gates and driver validation; event chains verify; no PHP notices/errors in debug log; no outbound Flowhub call is attempted.

**Gate G2b (live link — after G1b):** with Flowhub credentials the order reaches Flowhub, is linked and status is visible without drift overwriting human state; reconcile matches it.

---

## 8. Phase 3 — Proof of delivery, labels, receipts (6–7 dev-days)

### K3.1 — Driver roster and assignment

**Files:** `inc/order-drivers.php`.

- CRUD pages (cap `kaya_manage_drivers`), fields: name, phone, PSRA licence no, expiry date, status (`active|suspended|inactive`), approved_by, approved_at, notes. Seed script `tools/seed-drivers.php` only after client supplies licence data (Q15); never hard-code licence numbers in repo.
- Validation helper `kaya_driver_is_assignable( int $driver_id ): true|WP_Error` used by ready/assign actions; expiry warnings in admin list (30 days) + dashboard notice; expired drivers are blocked, not auto-removed.
- Tests: assignable matrix; licence expiry boundary (today passes, yesterday fails); capability checks.

### K3.2 — Tokenised driver POD page and upload pipeline

**Files:** `inc/order-pod.php`, `inc/orders-templates.php`, `page-driver-delivery.php`, `assets/js/driver-pod.js`, `assets/css/driver-pod.css`.

- Mint token on `ready`/reassignment: `random_bytes(32)` → hex in URL, store `hash( 'sha256', $token )` with `order_id`, `driver_id`, `expires_at = now + 48h`, `revoked_at = null`, `submissions = 0`; single active token per order (revoke others). Route `/delivery/?kaya_delivery=<token>` handled by `template_include`; validate by hash lookup + expiry + order status `ready|dispatched` + driver still valid.
- Page: mobile-first, no storefront header/footer noise, shows ref, customer name, delivery address, items/qty, total and payment method (for collection), house contact, checklist, file input `accept="image/*" capture="environment" multiple`, submit to `admin-post.php` action `kaya_driver_pod` with token + nonce.
- Upload handling (`kaya_driver_pod` handler):
  - verify token (hash_equals on lookup), rate limit per token (e.g. 10 attempts/10 min transient), `POST` size check;
  - for each file (max 5, max 8 MB): `wp_check_filetype_and_ext()` with allowed `image/jpeg|png|webp`, `getimagesize()`/`finfo` validation; read EXIF GPS with `exif_read_data()` when available (JPEG); re-encode using `wp_get_image_editor()` (resize longest edge 1600, quality 82), which strips EXIF; store to `WP_CONTENT_DIR . '/kaya-orders-private/<YYYY>/<MM>/<ref>/' . bin2hex( random_bytes(16) ) . '.jpg'` (or encrypted blob per R27 when sodium available); create dir with `0755` + `.htaccess` deny + `index.php`; `chmod 0640` file;
  - insert `kaya_order_evidence` rows (kind `pod_photo`), sha256 of stored bytes, mime, bytes, captured_at UTC, `meta` JSON with GPS + UA hash (no raw UA);
  - require all checklist booleans + ≥1 photo → `kaya_order_transition( ..., 'delivered', ['source' => 'driver', 'actor_role' => 'driver', 'token_id' => ...] )`; event `pod_submitted` with evidence ids/hashes; notify manager (email + admin notice);
  - on any failure: no partial transition; return error message, log event `pod_rejected` with reason code.
- Security tests: invalid/expired/revoked token 403; >5 files rejected; spoofed MIME rejected; oversized rejected; stored file has no EXIF (assert `exif_read_data` empty after re-encode); path traversal filename ignored; direct URL to private file denied (manual staging check with `.htaccess`/nginx note); double submit idempotent (already delivered → thank-you, no duplicate transition); rate-limit.

### K3.3 — Evidence serving, manager review, exceptions

- Authenticated streaming handler (already referenced in K2.4); manager POD panel lists photos (stream through the handler), checklist answers, GPS, timestamps, uploader (driver name/token id), hashes; "Accept delivery" / "Raise exception (`unable_to_complete`)" with reason; exception appends event and notifies; audit access logs.
- Tests: unauthorised 403; capability required; MIME allowlist; path traversal blocked; content-disposition inline for `image/*` only.

### K3.4 — Exit labels

- Generate print-ready label(s) from the order snapshot (items, qty, ref, house, date/time JM, customer name, SKU/variant, licence text configurable via option/filter per P0.6, QR = order ref only). HTML print view + optional PDF via chosen engine. `exit_labels_printed` and `exit_label_ref` stored at preparation; printing is recorded as an event when the manager confirms.
- Tests: escaping, sample snapshot rendered in staging, QR content contains only ref, label count matches lines.

### K3.5 — Close, payment reconciliation, receipt

- Close form (cap `kaya_close_orders`): payment method, amount JMD (integer, validated against order total with mismatch warning requiring note), payment ref, driver-return confirmed, POS sale ref/`flowhub_sale_ref`, notes; guard requires delivered (or pickup ready), payment fields, and receipt sent or explicitly scheduled.
- Receipt email: branded wrapper (reuse NDS email helper), order ref, items, qty, totals JMD (formatted `number_format_i18n`), payment method/amount, Flowhub sale ref if present, house contact; `wp_mail()` via SMTP; store `receipt_message_id` (best-effort capture via `wp_mail_succeeded`/`wp_mail_failed` and PHPMailer hook), `receipt_sent_at`; resend action appends event and updates timestamps without deleting the original.
- On close: transaction sets `status = closed`, `closed_at/by`, `retention_until`, `flowhub_status = pending_sold` if not `sold`, appends `closed` event; fires `kaya_order_closed`.
- Tests: close guard failures; amount validation; receipt rendered with sample data (HTML escaping); resend appends event; retention date = close date + 7 years; no double close (idempotent with notice).

### K3.6 — Flowhub `sold` sync and sale linking

- Reconciliation/poll maps Flowhub `sold` to `flowhub_status = sold`; if local is `closed` and `flowhub_sale_ref` empty, try to link sale from Orders v1 record (if available; P0.11) or via manager entry; status transitions remain guarded.
- Tests: mock poll with sold status → flags updated, no status overwrite; `pending_sold` cleared when linked; drift logged.

**Gate G3:** staging end-to-end delivery with POD photos (private, hashed, EXIF stripped), labels printed, receipt captured in mail log, order closed with `retention_until`, Flowhub status reflected; security tests green.

---

## 9. Phase 4 — Daily reporting and 7-year retention (6–7 dev-days)

### K4.1 — PDF rendering service

- Bundle the chosen engine (`dompdf/dompdf` per P0.7) in the theme with Composer autoload guarded (fallback print-HTML if unavailable). Service function `kaya_pdf_render( string $html, array $options ): string|WP_Error` with temp dir inside `kaya-orders-private/tmp`, memory/time limits set conservatively, local images only (no remote fetch), output validated (`%PDF` header, size).
- Tests: synthetic HTML with table + 3 images renders; missing engine returns WP_Error; output starts with `%PDF`; peak memory under budget (record in staging).

### K4.2 — Daily report builder, schedule and delivery

**Files:** `inc/order-reports.php`.

- `kaya_daily_report_generate( string $report_date, string $house = '', bool $send = true, array $args = array() ): array|WP_Error`:
  - select orders: delivery orders with `delivered_at` or `closed_at` on that Jamaica date, plus exceptions (`unable_to_verify|unable_to_complete|cancelled`) with date; per house; include summary table + per-delivery receipt pages + exceptions section per Proposal 211 §6.9;
  - images at reduced resolution embedded; content escaped; totals formatted JMD;
  - store PDF in private directory `kaya-orders-private/reports/<YYYY>/<MM>/daily-<date>-<house>.pdf` + `kaya_reports` row with sha256, bytes, generated_by, recipients; idempotent per date/house unless `force` (new row, `meta.previous_report_id`).
- Recipients: `kaya_cla_report_email` (comma-separated) filtered by `kaya_cla_report_recipients`; empty = dry-run (generate + store + mark `dry_run`, admin notice; no email).
- Send: `wp_mail()` with PDF attachment, capture `message_id`/`emailed_at`/attempts/last_error; on failure retry with backoff (Action Scheduler) and alert admin; resend reuses stored file/hash.
- Schedule: recurring action `kaya_daily_delivery_report` daily at `kaya_cla_report_time` (default 23:45 `wp_timezone()`); first occurrence computed at next local time; idempotent registration. Catch-up: at each run, if yesterday's report is missing, generate/send it first (missed-run protection). Manual "Generate & send today's report" button + CLI.
- Tests (mock mail + WP timezone): report includes closed + exception orders for date; excludes other dates; dry-run makes no email; retry on mail failure; resend uses stored hash; catch-up generates missing prior date; duplicate schedule prevented.

### K4.3 — Retention, legal hold, purge CLI, integrity job

**Files:** `inc/order-retention.php`, `tools/purge-expired-orders.php`.

- `kaya_order_retention_until( int $order_id )` / set on close; legal hold toggle (cap `kaya_close_orders` + nonce, event `legal_hold_set/cleared` with reason).
- Purge CLI only (dry-run default, `--confirm` required): deletes rows + files (orders and child events/evidence/reports) only where `retention_until IS NOT NULL AND retention_until < today AND legal_hold = 0`; open orders (`retention_until IS NULL`) are never purged; writes a purge log entry (option/file). Never exposed in admin UI.
- Weekly integrity job (`kaya_order_integrity_check`, recurring; also on-demand CLI): for every non-purged order verify event chain; for every evidence row recompute sha256 of stored file (decrypt first if encrypted); for every report verify file hash; on mismatch: create `integrity_failed` system event, set option flag for admin notice, email alert, write report integrity row. Results screen under Reports → Health.
- Tests: purge refuses legal hold / not expired / no confirm; purges only expired; integrity detects tampered event, evidence, report; job result reflected in health option.

### K4.4 — Privacy policy and WP privacy hooks

- Update privacy draft (`projects/kaya/PRIVACY-POLICY.md`, page 5108 via `tools/seed-privacy-policy.php`/`tools/publish-privacy-policy.php`) removing "not stored"; describe stored categories, purpose (CLA compliance), 7-year retention, access, evidence photos, data-subject handling subject to legal retention. Publish only after client sign-off. *(Draft updated 2026-12-16; still unpublished pending sign-off.)*
- Register `wp_privacy_personal_data_exporters` (order records for a given email) and `wp_privacy_personal_data_erasers` (anonymise name/email/phone/address/notes where permitted; keep compliance fields and evidence until expiry; return retained-items message). Tests: exporter returns order data; eraser anonymises whitelisted fields and preserves status/retention/hash chain validity (chain events note the redaction).
- DPA 2020 checklist: controller details, breach contact, access control summary, hash IPs.

### K4.5 — Runbook and backup verification

- Update Kaya ops runbook (project docs + `kaya-ops` global skill where appropriate — keep client specifics out of shared repo skills): daily checks (failed syncs, report emailed, driver expiry), resend report, evidence integrity alert procedure, credential rotation, backup/restore of `kaya-orders-private` (confirm SiteGround backups include it; add monthly export if not), purge procedure, rollback steps.
- Backup/restore drill on staging: restore DB + private dir into a scratch environment, verify integrity job passes.

### K4.6 — **new** — Existing pickup-request data check

- Confirm no historical pickup-request data exists (previous flow did not store orders) and state this in the release note. If the client has an external list (emails/sheets), record the decision to not import it (recommended) rather than fabricating compliance records.

**Gate G4:** a full day's closed deliveries generate a report (dry-run then test recipient), stored with hash, verified by the integrity job; retention deadline visible; privacy policy updated and ready for sign-off; backup/restore drill recorded.

---

## 10. Phase 5 — Hardening, pilot, launch (4–5 dev-days)

### K5.1 — Security review

Checklist to sign off before pilot:
- Capability + nonce matrix for every admin action, ability, REST route and CLI command; no `__return_true` anywhere new.
- `$wpdb->prepare()` coverage (`grep` for interpolated queries); escaping review on all templates; CSV injection; JSON output.
- Secrets: no secret in code/logs/docs/transcripts; encrypted at rest; autoload false; logger redaction test; token lock; `hash_equals` everywhere; random token entropy.
- Upload pipeline: private dir deny rules, auth streaming, EXIF strip, MIME sniff, size limits, rate limits, path handling, token expiry/revoke.
- Postback: verification, replay, rate limit, body size, fail closed, no PII in events.
- SSRF: no user-supplied URLs fetched; postback URL only built from our own config.
- Logs: correlation id, PII minimisation, no full payloads; log retention.
- Third-party code: DOM PDF dependency pinned, licence, no remote includes.
- Run `composer run lint` (toolkit) + theme lint/PHP syntax; review against `wp-security-audit`/`wp-security-deep` style checks.

### K5.2 — Performance and caching

- Public listing pages unaffected (Lighthouse/GTmetrix before/after on staging); no new autoloaded options; admin pages query counts reasonable (EXPLAIN on filtered list queries); batch sizes for poll/reconcile; PDF job memory/time measured; no synchronous external calls on storefront requests (verify via query monitor/log).
- Action Scheduler queue health after a day of normal traffic; cron runner confirmed on production host.

### K5.3 — Pilot (one house, 2 weeks)

- Week 1 shadow: orders persisted, no POS submission (flag off) or manual first; compare with current email flow daily.
- Week 2 live submission to Flowhub for the pilot house; daily reconciliation between Kaya closed orders and Flowhub reports; collect manager/driver feedback; log issues.
- Success criteria: no lost/duplicate orders, ≥99 % successful submissions (or explained), POD captured for every delivery, daily report sent on time every day, no integrity failures, incident log clean.

### K5.4 — Training and CLA submission pack

- One-page SOP-to-system guide for staff and drivers (screenshots: workspace stepper, verification, preparation/labels, ready+driver, driver POD link, close/receipt, daily report).
- CLA pack: flow diagrams, sample daily PDF, sample exit label, retention statement, privacy policy reference, evidence of audit trail/integrity checks.

### K5.5 — Rollout and rollback drill

- Rollout order: staging3 fully verified → production flags: `kaya_orders_enabled=1`, `kaya_orders_shadow_mode=1` (1 week) → enable Flowhub on pilot house → reports to test address → enable all delivery houses + Authority address.
- Rollback: set `kaya_orders_flowhub_enabled=0` and `kaya_orders_shadow_mode=1` (records kept; POS writes/reports stop); revert theme to previous tag and plugin to previous release; tables remain (additive); never drop tables without backup + decision. Run the rollback once on staging as a drill and record time-to-recover.
- Backup before launch; store checksums; record restore procedure verified.

### K5.6 — Post-launch monitoring window

- First 14 days: daily check of sync failures, Action Scheduler failures, integrity job, report delivery, driver token expiry, disk usage of private dir; weekly review of logs/alerts; close-out report appended to the proposal/implementation record.

**Gate G5 (launch complete):** pilot signed off; all flags on as planned; rollback drill passed; training delivered; CLA pack submitted; post-launch checklist running.

---

## 11. File-by-file change map

### 11.1 Toolkit (`mcp-ai-wpoos`)

| File | Change | Task |
|---|---|---|
| `includes/class-wp-mcp-ai-logger.php` | Treat Flowhub `key` header as sensitive in `is_sensitive_context_key()` | P0.10 |
| `tests/test-http-logging.php` (extend) | Assert `key` header redacted in HTTP debug context | P0.10 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php` | `api_root_url()`, `business_base_url()`, `request_json()`, Order Ahead/Orders v1 methods, `check_connection()` rewrite, proxy-per-request helper | T1.1, T1.2 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-oauth.php` | **New** — token acquire/cache/single-flight lock/refresh/invalidate | T1.1 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-order-payload.php` | **New** — payload builder/validator, E.164, status map, canonical hash | T1.2 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-orders-store.php` | **New** — schema, repository, claim, ledger/hash chain, verify | T1.3 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-order-service.php` | **New** — enqueue/process/refresh/poll/reconcile/operator retry | T1.4 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-order-scheduler.php` | **New** — Action Scheduler hooks/registration/fallbacks | T1.9 |
| `addons/pro/includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php` | **New** — REST route + verification + async pull | T1.5 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-orders.php` | **New** | T1.6 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-status.php` | **New** | T1.6 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-create.php` | **New** | T1.6 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-customer-lookup.php` | **New** | T1.6 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-customer-sync.php` | **New** | T1.6 |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-settings.php` | Order Ahead fields + test connection | T1.7 |
| `addons/pro/includes/tools/flowhub/init.php` | Register new tools | T1.6 |
| `addons/pro/includes/tools/flowhub/README.md` | Document new tools/CLI/settings | T1.10 |
| `addons/pro/includes/toolkits/manifests/flowhub.json` | Settings manifest for Order Ahead section | T1.7 |
| `addons/pro/includes/admin/class-wp-mcp-ai-flowhub-toolkit-settings-page.php` | Render/save new section (masked secrets) | T1.7 |
| `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-flowhub-toolkit.php` | Register section/fields | T1.7 |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-cli.php` | `auth test`, `order create/status/list/sync/reconcile/retry` | T1.6 |
| `addons/pro/...` bootstrap (where Flowhub CLI/REST/hooks are registered) | Register postback controller, scheduler hooks, upgrade check | T1.5, T1.9 |
| `tests/fixtures/flowhub/*.json` | Sanitised contract fixtures | P0.12 |
| `tests/test-flowhub-oauth.php`, `test-flowhub-client-order-ahead.php`, `test-flowhub-order-payload.php`, `test-flowhub-orders-store.php`, `test-flowhub-order-service.php`, `test-flowhub-postback-controller.php`, `test-flowhub-cli.php` (extend `test-flowhub-tools.php`) | **New/extended tests** | T1.x |

### 11.2 Theme (`kaya-theme`)

| File | Change | Task |
|---|---|---|
| `inc/orders.php` | Schema, repository, event ledger/hash chain, guarded transitions | K2.1 |
| `inc/orders-flowhub.php` | Transport adapter (toolkit/direct), payload builder, retry scheduler, OAuth cache (direct) | K2.3 |
| `inc/orders-admin.php` | Admin menus/screens/actions, evidence streaming handler | K2.4 |
| `inc/orders-verification.php`, `inc/orders-preparation.php` | Step forms + gates | K2.5 |
| `inc/order-drivers.php` | Driver roster + assignment validation | K3.1 |
| `inc/order-pod.php` | Driver token page handler, upload pipeline, evidence store | K3.2 |
| `inc/order-labels.php` | Exit labels | K3.4 |
| `inc/order-receipt.php` | Receipt email + resend | K3.5 |
| `inc/order-reports.php` | Daily report builder, PDF, email, archive | K4.1, K4.2 |
| `inc/order-retention.php` | Retention, legal hold, purge CLI hook, integrity job | K4.3 |
| `inc/orders-abilities.php` | WP Abilities `kaya/*` | K2.8 |
| `inc/orders-templates.php` | `template_include` for `/delivery/` | K3.2 |
| `inc/orders-settings.php` | Options screen (CLA email, houses, flags, Flowhub test) | K2.8 |
| `inc/orders-privacy.php` | WP privacy exporter/eraser | K4.4 |
| `page-driver-delivery.php` | Mobile POD template | K3.2 |
| `template-parts/pickup-request.php` | Fulfilment choice + address fields | K2.2 |
| `inc/pickup-request.php` | Persist order + submit + events | K2.2 |
| `inc/pickup-abilities.php` | `fulfillment` passthrough | K2.2 |
| `inc/cache.php` | Bypass for `kaya_delivery` | K2.9 |
| `config/checkout-rules.json` | Age 18 confirmed in-file 2026-12-16 (all cannabis profiles `age_gate: 18`) | K2.5 |
| `assets/css/orders-admin.css`, `assets/css/driver-pod.css`, `assets/js/driver-pod.js` | UI | K2.4, K3.2 |
| `tools/purge-expired-orders.php`, `tools/seed-drivers.php` | CLI utilities | K3.1, K4.3 |
| Theme tests (whatever harness exists; add PHPUnit/WP-CLI checks as needed) | Per task | each Kx |

---

## 12. Test and QA strategy

### 12.1 Automated gates

| Layer | What | Command / location |
|---|---|---|
| Toolkit unit tests | Mocked HTTP via `pre_http_request`; OAuth, payload, store, service, postback, tools, CLI | `vendor/bin/phpunit tests/test-flowhub-*.php` (Docker test env per `mcp-ai-wpoos-test-suite`) |
| Full toolkit suite | Regression check | `composer run test` (or CI PHPUnit workflow expectations) |
| PHPCS | WPCS + `WPMCPAI.Tools.CanonicalReturnEnvelope`, `WPMCPAI.Tools.SanitizeAtEntry` | `composer run lint` |
| PHP compatibility | PHP 8.1–8.4 | `composer run lint:compat` |
| Folder README gate | New PHP folders have README | `composer run docs:check-folder-readmes` / `:lib` (as applicable) |
| Theme tests | State machine, guards, payload, upload pipeline, reports (mock mail/HTTP), privacy | Theme test harness / WP-CLI integration scripts on local stack 8091 or staging3 |
| Manual staging checklist | Per phase, recorded in PR/issue with command outputs | `tests/` docs or project ops notes |

### 12.2 Required test matrix (minimum)

- **Payload validation:** every required field, enum, E.164, med pairing, delivery address, product id mode, unknown field rejection, no fees/loyalty.
- **OAuth:** token cached, expiry skew, single-flight, 401 refresh once, negative cache, proxy cleanup, redaction.
- **Outbox/service:** enqueue atomic; claim exclusivity; success; 429 backoff; 5xx/timeout → `needs_review` no retry; 4xx terminal; attempts cap; operator retry confirm; reconcile match/drift/dry-run.
- **Postback:** HMAC valid/invalid/stale/replay, token mode valid/invalid, malformed JSON, oversized, rate limit, verify-then-pull, unknown id.
- **State machine (theme):** full allowed/denied matrix, guard failure codes, terminal immutability, retention date, chain verification/tamper.
- **Uploads:** type/size/count validation, re-encode strips EXIF, GPS captured, private path, direct access denied (manual), authenticated serving 403/200, token expiry/revoke/rate limit.
- **Reports/retention:** date selection (America/Jamaica), dry-run, resend, idempotency, catch-up, legal hold, purge safety, integrity detection, privacy export/erase.
- **Security:** capability matrix per action/ability/route/CLI, nonce failure, SQL injection strings through filters, XSS payloads in notes/names, CSV injection.

### 12.3 Test data rules

- Never use real customer data in fixtures; synthesise names/phones, strip tokens/secrets, use the fixtures from P0.12.
- Staging tests use Flowhub test credentials/location if provided; otherwise mocked and read-only production queries only.
- Clean up test orders in staging via a documented reset script (not the production purge CLI).

---

## 13. Contract notes to complete in Phase 0

Record answers here (or link an issue) as they arrive; dependent tasks do not close without them:

1. Token URL / tenant / audience / client-auth method / token TTL: ______
2. Order Ahead enabled for location(s): ______
3. `productId` accepted type and field: live inventory/v1/Orders v1 line items expose UUID strings for `productId`/`variantId`/`parentProductId` (local CCT 860 rows likewise UUID, no numeric ID); Order Ahead spec says `number` — **pending Flowhub confirmation**; default `flowhub_product_id_field = product_id`, fallback `variant_id`.
4. Postback signature scheme (headers, signed content, algorithm) or token-only: ______
5. `PATCH /orders/{orderId}` capabilities: ______
6. Orders v1 `findByLocationId` parameter (`location_id` vs `importId`), pagination/date filters, fields exposing external ref: path `importId` = location UUID (verified 200); response `{total, orders}`; query `page`/`page_size` (tested 200; spec max 10000), `order_by`, date-only `created_after`/`created_before` (`Y-m-d`; ISO datetime 404); **no external-ref field** (`orderId`/`originalSaleId`/`integratorId` null across latest 200; observed `orderStatus=sold`, `orderType=walk-in`; keys include `id`, `createdAt`, `completedOn`, `customerId`, `fullName`, `itemsInCart`, `payments`, `receiptId`, `totals`, `voided`).
7. `store_id` requirement for customer create/update; customer field mapping for Jamaica (`state`, `zip`, `birthDate`, `medId`, `medExp`): `/v1/customers` returns `{status: 200, data: [...]}` and honors `page`/`page_size` (200 tested, page 2 differs); `findByPhoneNumber` requires `phone_number` (`phone`/`phoneNumber` ignored → unfiltered 100 customers); email filter unsupported (email/limit ignored) → bounded client-side exact filter implemented (page_size 200, max 10 pages) in client + direct transport; unknown customer path returns `{status:200,data:[]}`; observed customer keys include id, createdAt, updatedAt, name, type, birthDate, phone, email, streetAddress1/2, city, state, zip, isLoyal, loyaltyPoints, consents, groups. Customer create/update (`store_id`, extra permissions) not probed (write path).
8. `orderType=delivery` availability; `fees` unit/policy: ______
9. CLA report format/recipient(s)/per-house; exit-label spec; signature requirement: ______
10. PDF engine decision and measurements: NV oOS Complete vendor Dompdf 3.1.6 via `kaya_order_report_pdf_bytes`, A4 portrait, remote/PHP/JS off, `%PDF` check, HTML fallback + memory guard (48 MB + 1.6 MB/order). Spike PHP 8.3/no GD: 50 orders+40 photos 84 MB/3.8 s/150 KB; 100 140 MB/9.5 s/264 KB; 200 254 MB/30 s/492 KB (128 MB OOM).
11. Production transport path (toolkit vs direct) and whether NV oOS Pro is installed on SiteGround: NV oOS Complete confirmed active on the production host (2026-12-16); toolkit transport available; final toolkit-vs-direct choice still to record.
12. Egress per host (SiteGround staging/production, Docker): US2 `64.23.142.226` Santa Clara CA US direct; SiteGround production + staging `35.215.68.39` Los Angeles CA US direct (`api.flowhub.co` reachable, 401 in ~0.15 s); local Docker outbound blocked by mu-plugin allowlist. Webshare proxy not needed for reachability; keep as fallback.
13. Action Scheduler runner verified on US2 and SiteGround; `zz-nvoos-schedule-queue-only` effect: US2 `DISABLE_WP_CRON=true` + `zz-nvoos-schedule-queue-only.php` disables async runner; system cron runs due actions (recent 07:55/08:10/08:25 UTC, 2,686 complete). Staging WP-CLI `wp action-scheduler run --hooks=` completed a probe action and callback; probe rows removed. Staging maintenance 503 can delay loopback cron.
14. Redaction patch merged; legacy key rotated and verified: ______
15. Flowhub MCP (user OAuth) connected read-only for discovery; tools list recorded; confirmed no order creation tools: ______

---

## 14. Schedule, sequencing and dependencies

```text
Phase 0 (2–3 d)  ──► G0 ──► Phase 1 toolkit (8–10 d) ──► G1
                                     │
                                     └────────────► Phase 2 theme intake/workflow (7–8 d) ──► G2
                                                                  │
                                                       Phase 3 POD/labels/receipts (6–7 d) ──► G3
                                                                  │
                                                       Phase 4 reporting/retention (6–7 d) ──► G4
                                                                  │
                                                       Phase 5 hardening/pilot/launch (4–5 d) ──► G5
```

- **Critical path:** P0.1 (OAuth credentials) and P0.6 (CLA format) are external dependencies. Start P0.1 immediately; build Phase 1 against mocks so the toolkit is ready the day credentials arrive. Phase 2 schema/workspace/POD can proceed in shadow mode without Flowhub credentials; the live-submit acceptance waits at G2/G5 as needed.
- **Parallel work:** while waiting for Flowhub, run P0.7 (PDF spike), P0.10 (redaction/rotation), P0.14 (MCP read-only discovery), Phase 2 K2.1–K2.2 and Phase 3 UI work in shadow mode.
- **Calendar estimate:** ~8–10 working weeks with prompt external responses; add buffer for Flowhub/CLA turnaround.
- **Team assumption:** one senior WordPress/PHP engineer full-time; UX/copy for the driver page and training materials can be shared part-time.

---

## 15. Risk register (implementation-specific)

| Risk | Trigger | Mitigation | Owner task |
|---|---|---|---|
| Duplicate order in POS | Timeout after Flowhub accepted create | R3: no auto-retry; `needs_review`; reconcile before any operator resubmit; unique external ref | T1.4 |
| Lost order | Customer form success but DB insert failed / email failed | Order insert precedes email and submission; failures logged; house email includes sync state; health panel | K2.2 |
| Token secret leak | Debug logging or error message includes token/`key` | P0.10 redaction + rotation; tests; no secrets in errors; log review | P0.10, T1.1 |
| Proxy hook leaks | Client adds `http_api_curl` globally | Per-request add/remove in `finally`; unit test | T1.1 |
| Action Scheduler not running | WP-Cron/loopback blocked, queue-only mu-plugin effect | P0.13 verification; fallback WP-Cron/WP-CLI runner; daily health check of pending actions | P0.13, T1.9 |
| Overriding human workflow | Postback/poll status disagrees | Sync is informational/drift flag only in v1; manager decides; no silent overwrite | K2.6 |
| Evidence leak | Public uploads path, wrong MIME, direct URL | Private dir + deny rules + re-encode + auth streaming + tests + staging check | K3.2, K3.3 |
| PDF memory/time failure | Large day with many photos | Reduced images, chunked generation, dompdf spike measurements, size cap, catch-up/retry | K4.1, K4.2 |
| Retention/purge mistake | Running purge early or on legal hold | CLI-only, dry-run default, confirm flag, legal hold check, tests, backup before purge | K4.3 |
| SiteGround `File size limit exceeded` | WP-CLI/server-side writes large files | Stream writes in PHP; avoid large server-side CLI writes; use stdout (kaya-ops workarounds) | K4.2, K4.3 |
| Age-rule conflict | Verification UI vs checkout-rules | Resolved: `config/checkout-rules.json` cannabis profiles `age_gate: 18` (confirmed 2026-12-16); UI hard-codes 18+ | K2.5 |
| Timezone/date error | Report date or retention date off by one | UTC storage + America/Jamaica derivation + boundary tests | §3.4, K4.2 |
| Scope creep (fees, loyalty, online payment) | Stakeholder asks mid-build | Non-goals in proposal; fees/loyalty blocked on P0.5; no online payment | — |
| MCP mistaken for order path | Steps from Flowhub MCP connect guide applied to ordering | P0.14 and header clarification: MCP is read/admin only; order path stays REST Order Ahead with client credentials | P0.14 |
| Contract mismatch found on credential arrival | Mocked contract differs from live Order Ahead/Orders v1 behaviour | All contract unknowns sit in one config block/settings (`flowhub_product_id_field`, postback mode, location ref); dry-run first; supervised test order; error taxonomy (`needs_review`/`failed` + alerts) never silently retries; fixtures + adapter updated before pilot | §18.4, P0.1–P0.5 |

---

## 16. Definition of Done (per PR and per phase)

**Per PR:** code adheres to invariants §1; unit tests for changed behaviour and negative cases; PHPCS/PHPCompat clean (toolkit); escaping/sanitisation/capability/nonce reviewed; no secrets/PII in logs/fixtures; folder README/doc updates; migration safe and idempotent; PR description links rules/tasks and states rollback; explicit staged files (no `git add -A`).

**Per phase:** all tasks' acceptance criteria met; gate evidence recorded in the PR/issue (test output, staging screenshots, command logs); no regressions in existing Flowhub inventory sync or pickup flow; feature flags remain safe defaults; open questions updated in §13 and Proposal 211 §10.

**Launch DoD:** pilot success metrics met; CLA pack submitted; privacy policy published; rollback drill recorded; runbook published; post-launch 14-day monitoring completed without unresolved integrity or sync alerts.

---

---

## 17. Plan review-loop log (2026-12-16)

The plan was reviewed in a closed loop — standards research → audit → patch → re-audit — before hand-off.

| Loop | Input | What was checked | Findings / changes |
|---|---|---|---|
| 1 — Standards sweep | RFC 6749/9700/9110, Standard Webhooks 1.0.0, AWS Builders' Library (idempotency; retry/backoff), Stripe idempotency, microservices.io outbox, Action Scheduler, OWASP File Upload/SSRF/Secrets Management, FDA data integrity + 21 CFR Part 11, WordPress handbooks, Flowhub docs + live probe | Rules R1–R43 against primary sources | Added OWASP Secrets Management source; added JSON-preview token leak rule (R8), encrypted token cache (R7), stored `data_hash` chain rule (R23), terminal-state retention rule (R25), extended log-redaction rule (R36) |
| 2 — Plan audit | Implementation plan §1–§16 against R1–R43 and the code map | Every rule mapped to a task; concurrency, retries, secrets, evidence, retention, tests | Patched: I5 scope; toolkit `connection_id` + unique `(connection_id, external_ref)`; `data_hash` on both event tables + hash scheme; pickup path + terminal retention; P0.10 logger JSON-preview redaction; T1.1 encrypted transient; T1.4 try/catch + arg normalisation; T1.5 `REMOTE_ADDR` only; K2.9 no-store/frame headers; K4.3 purge selection |
| 3 — Re-audit | Patched docs + relative links + task/rule cross-references | Cross-references consistent; phase gates consistent; links resolve; no malformed markdown rows | Pass — §13 blanks are intentional Phase 0 placeholders; no unresolved contradictions |

Standing loop: when a Phase 0 answer changes a rule, update the research rule, the implementation task, and §13 together in one commit; re-run the audit table above before each phase gate.

---

## 18. Credential-independent execution (build now, connect later)

**Decision (2026-12-16):** the build proceeds **now** without Flowhub OAuth2/Auth0 client credentials. The credentials are a late-binding configuration + verification input, not a prerequisite for writing the code. Nothing that submits to Order Ahead runs until G1b passes; everything else ships behind flags (shadow mode by default). This keeps the schedule moving while P0.1 is with Flowhub.

### 18.1 What is blocked without credentials — and what is not

| Area | Without OAuth2/Auth0 credentials | Plan |
|---|---|---|
| Order Ahead create/status/patch/postback (live calls) | **Blocked** — JWT required (`401 Jwt is missing` verified) | Build + test against `pre_http_request` mocks and sanitised fixtures (P0.12); keep `order_ahead_enabled=0` and `kaya_orders_flowhub_enabled=0` |
| Orders API v1 reads (orders by location, customers) | **Works now** with the existing legacy `clientId` + `key` on the US2 runtime (verified `200`) | Use read-only for reconcile dry-runs and fixtures (P0.11); rate-limit/throttle unchanged |
| Inventory / products / locations sync | **Works now** (unchanged) | No change |
| Order Ahead contract answers (productId type, postback signature, PATCH, customer fields) | Partly obtainable via docs/MCP reads; official confirmation still pending | Isolate each in config (`flowhub_product_id_field`, `postback_verification`, `location_import_id`, …) with safe defaults; record in §13 |
| Theme intake, workspace, verification, preparation, labels, drivers, POD, evidence, receipts, retention, integrity, privacy | **No Flowhub dependency** — fully buildable and testable | Ship in shadow mode (G2a) |
| Daily PDF report | Generation/storage/dry-run fully buildable; **emailing to Authority** waits on CLA format/recipient sign-off (P0.6), not on Flowhub keys | Build with dry-run default + resend |
| P0.10 logger redaction + legacy key rotation | **Do now** — needs no new credentials | First code PR |

### 18.2 Configurable adapters so credential day is configuration, not a rewrite

- `flowhub_product_id_field` — `product_id` (default) | `variant_id` | numeric.
- `postback_verification` — `token` (default) | `hmac` (+ `postback_secret`, tolerance).
- `location_import_id` — optional override; falls back to `location_id` (verified working path param).
- `oauth_*` — empty until supplied; `order_ahead_enabled` turns on only after G1b.
- Customer mapping switches (address/state/zip/birthDate/medical fields) driven by P0.5 answers.
- Theme house delivery toggles and feature flags stay per-environment; no code change to connect.

### 18.3 Gate split

- **G0a (now):** P0.10, P0.12, P0.13, P0.14 and the non-Flowhub Phase 0 work done; P0.1–P0.5 recorded in §13 as pending Flowhub with the research §4 safe defaults.
- **G1a (now):** Phase 1 mocked-contract tests + PHPCS/PHPCompat + dry-run CLI + direct-path contract tests green.
- **G2a–G4a (now):** theme phases work end-to-end in shadow mode on local/staging3; report generated/stored in dry-run; retention, legal hold, integrity, privacy hooks green.
- **G1b (credential arrival):** live verification per §18.4 — unlocks G2b.
- **G2b:** live POS link + pilot enablement.
- **G5 launch:** unchanged (requires G1b/G2b, CLA sign-off, pilot).

### 18.4 Credential-arrival checklist (fast path)

1. Receive OAuth2/Auth0 credentials (P0.1); enter them in the toolkit order settings (or theme direct-path settings) — encrypted at rest, masked display, never committed or logged.
2. `wp mcp-ai flowhub auth test --oauth --format=json` — token acquisition + one read-only Orders v1 check; record proxy/egress result; fix `proxy_enabled` if needed.
3. Close P0.2–P0.5 with Flowhub (productId, postback/PATCH, location/store IDs, Jamaica customer/address fields); update the settings above; add HMAC secret if required.
4. If live response shapes differ from the fixtures, update `tests/fixtures/flowhub/` and the adapter/validator; rerun the contract tests.
5. Dry-run: `wp mcp-ai flowhub order create --file=<test.json> --dry-run` — inspect exact JSON (no network write).
6. Supervised live test: `--confirm` against Flowhub's test location (or one internal test order); verify returned `orderId`/status, `order status --live`, postback simulation → verify-then-pull, reconcile match.
7. Verify customer lookup (read) and, only if licensed/allowed, customer sync dry-run then confirm (customer writes remain best-effort with failure flag).
8. Enable on staging: `kaya_orders_flowhub_enabled=1` for one house → place a supervised test order through the theme → confirm order row, events, `flowhub_order_id`, receipt, close, `sold` linkage → then pilot per Phase 5.
9. Update §13 contract notes, §17 loop log, and the fixtures in the same PR; rotation runbook updated if credentials use overlapping secrets.

### 18.5 Rules that make "add the key later" safe

- No live Flowhub call in unit tests/CI; mocks + fixtures only.
- Every contract unknown lives in one config block with a safe default; no code paths hard-code an unconfirmed assumption.
- The error taxonomy handles a mismatch safely (`needs_review` / `failed` + alerts; never silent auto-retry of create).
- Credential addition or rotation never requires code edits: settings change → `auth test` → supervised test order.
- Shadow-mode production rollout is allowed before credentials (orders stored, workspace live, reports dry-run); POS submission and Authority emailing wait for G1b/G2b/P0.6.

### 18.6 Build status (2026-12-16)

Built and statically validated (credential-independent scope):

- **Toolkit (Phase 1):** `WP_MCP_AI_FlowHub_Order_Settings`, `_OAuth`, `_Order_Payload`, `_Orders_Store`, `_Order_Service`, `_Order_Transport`, `_Order_Scheduler`, REST postback controller, five `flowhub_*` order tools (`orders`, `order_status`, `order_create`, `customer_lookup`, `customer_sync`), WP-CLI `auth test` + `order create/status/list/sync/reconcile/retry`, admin order-ahead settings section, logger redaction of `'key'` + token previews, PHPUnit suites and JSON fixtures.
- **Theme (Phases 2–4):** `inc/orders.php` (five tables, event hash chain, guarded transitions), `inc/order-drivers.php`, `inc/orders-flowhub.php` (toolkit/direct adapter per §2.3, payload builder, retry scheduler, direct OAuth cache), `inc/orders-verification.php`, `inc/orders-preparation.php`, `inc/order-pod.php` (private evidence store, POD handler, authenticated streaming), `inc/order-labels.php`, `inc/order-receipt.php`, `inc/order-reports.php` (daily CLA report, dry-run when no recipient, scheduling + catch-up), `inc/order-retention.php` (legal hold, purge, weekly integrity), `inc/orders-admin.php`, `inc/orders-settings.php`, `inc/orders-templates.php`, `page-driver-delivery.php`, `inc/orders-privacy.php`, `inc/orders-abilities.php` (9 abilities), `assets/css/orders-admin.css`, `assets/js/driver-pod.js`, `tools/purge-expired-orders.php`, `tools/seed-drivers.php`; pickup intake (`kaya_pickup_submit`) now persists orders and records/enqueues Flowhub submission per shadow/live flags.
- **Validation (static):** `php -l` clean on all theme files; `phpcs -n` 0 errors on all 19 toolkit files and 7 new test files; `bin/check-folder-readmes.php --scope=all` compliant. The repo's Composer autoload metadata omits dev packages (`vendor/phpunit` present but not registered), so PHPUnit runs here via a temporary local dev autoloader in `.codex-wordpress` (no vendor edits); the theme has no PHPCS config, so it was validated with `php -l` plus static reference/duplicate scans.
- **Validation (PHPUnit, 2026-12-16):** All 7 FlowHub suites pass against MySQL 8.0 (`54 tests, 341 assertions, 0 failures/errors`, PHPUnit deprecation notices only) using the `.codex-wordpress` WordPress core + a temporary MySQL container. Running the suite surfaced and fixed one real store bug: `release_claim()` left `sync_status='submitting'` and `claim_for_submission()` refused stale `submitting` leases, so a released or expired claim could never be re-claimed (now release returns `submitting` → `queued`, and claim takes over expired `submitting` leases). Test-side fixes: use `token_transient_key()` in the single-flight fixture, count `http_api_curl` callbacks against a baseline (the base plugin registers persistent network/interface hooks), use `DESCRIBE` instead of `SHOW TABLES` (the WP test harness rewrites `CREATE TABLE` to `CREATE TEMPORARY TABLE`), and pass legacy credentials in the proxy-hook transport test. On SQLite test installs `SELECT … FOR UPDATE` (claim/append_event) is unsupported, so the suite is validated on MySQL, matching CI.
- **Regression + PHP compatibility (2026-12-16):** pre-existing Flowhub suites (8 files, 76 tests, 172 assertions) and logger suites (7 files, 81 tests, 329 assertions) pass on MySQL 8.0 with the new code (`157 tests, 501 assertions, 0 failures`), confirming the shared client/logger/bootstrap changes cause no regressions. `PHPCompatibilityWP` (`testVersion 8.1-8.4`) reports 0 errors/warnings across 42 toolkit/test files and 24 theme files.
- **Validation (live local stack, 2026-12-16):** `tools/smoke-test-orders.php --run` against the Docker Kaya WP (port 8091, `--skip-plugins=woocommerce`, shadow mode, mocked mail) passed 18/18 checks across the full SOP (create → guard → shadow sync → verify → prepare → ready + driver token → dispatch → POD photo → delivered → close + receipt → closed, hash chain, exit label, daily report, report dry-run, integrity check, ability registration). Two bugs were found and fixed: `kaya_order_store_image_evidence()` needed a real file extension for Imagick (temp files are now copied to a suffixed temp name before `wp_get_image_editor()`), and the smoke-test production guard now recognises local hosts while still refusing production. `tools/purge-expired-orders.php --dry-run` returns the expected empty JSON envelope and `tools/seed-drivers.php` prints its usage when no data is passed. Admin screens (`kaya_orders_render_list`, `_detail`, `_drivers`, `_reports`, `_settings`) render without notices/warnings; the driver POD page served over HTTP returns 200 with `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`, enqueues `driver-pod.js` and posts to `admin-post.php` (invalid/missing token → 403/404; lookup rejects orders outside `ready`/`dispatched`).
- **Security + i18n self-audit (Step 3, 2026-12-16):** no HIGH findings; MEDIUM/LOW findings fixed. Toolkit: postback rate limit moved from pre-auth per-IP to failures-only (prevents throttling valid callbacks behind a shared proxy); token mode accepts `X-Flowhub-Token` with param fallback; Standard Webhooks signatures must carry the `v1` prefix; removed the `_flowhub_replay` verification bypass; replay dedupe TTL now derives from the timestamp tolerance; configured API/OAuth/proxy secrets are scrubbed from transport/OAuth/client error messages; `reject_unsafe_urls` added to client, transport and OAuth token requests; order-settings updates guard non-scalar input and admin saves trim control characters from secrets without `sanitize_text_field`. Theme: secrets now encrypted with AES-256-GCM (`k2:` payload) with backward-compatible `k1:` CBC decryption; save handler trims-only secrets and requires HTTPS for `oauth_token_url`; direct-path error sanitisation redacts configured secrets and both direct HTTP paths set `reject_unsafe_urls`; private evidence/report streaming adds `X-Frame-Options: DENY`, a sandbox CSP for HTML and header-safe filenames; missing translator comments added on two strings. Also found and fixed a tool bug surfaced by the new tests: `flowhub_customer_sync` accepted a supplied invalid email (sanitised to `''`, treated as omitted) instead of returning `wp_mcp_ai_flowhub_invalid_email`.
- **Tests added (Step 4, 2026-12-16):** `tests/test-flowhub-order-tools.php` (14 tests: slug/capability/schema contracts, non-admin denial across all five tools, orders list/get/errors, status tool, create dry-run/confirm/duplicate/validation, customer lookup validation + mocked phone/email/id, customer sync validation/dry-run/confirm/create/update); `tests/test-flowhub-order-scheduler.php` (5 tests: hook registration, cron intervals, disabled no-op, recurring schedule/reschedule, clear); `tests/test-flowhub-order-cli.php` (1 isolated test covering 6 CLI scenarios: capability gate, create dry-run/confirm/duplicate/file errors, status/list JSON, empty list, retry validation) with a fixture `WP_CLI` stub. `tests/test-flowhub-postback-controller.php` updated for the failures-only rate limit and valid-token bypass.
- **Validation results (Step 4, 2026-12-16):** on MySQL 8.0, FlowHub run (17 files including the new tool/scheduler tests) = 149 tests, 688 assertions; CLI test = 1 test, 23 assertions; logger suites (7 files) = 81 tests, 329 assertions — all pass (deprecation notices only). `php -l` clean; `phpcs --standard=phpcs.xml.dist -n` 0 errors on all touched toolkit/admin/tool/test files; `PHPCompatibilityWP` 8.1–8.4 0 errors on touched toolkit and theme files; theme `WordPress.WP.I18n` sniff clean on touched theme files (the theme still has unrelated pre-existing WPCS errors and no repo PHPCS config). Live local-stack checks: delivery intake via temporary WP-CLI script passed 10/10 (non-delivery house, missing address, invalid phone rejected; valid delivery creates `delivery`/`received` order with address, phone, items and valid event chain); POD HTTP POST test passed 9/9 (invalid missing-confirmation POST rejected with no state change; valid multipart 64×64 PNG upload transitioned `dispatched → delivered`, stored a re-encoded JPEG evidence row + private file, recorded `pod_submitted`, chain valid); encryption checks passed (k2 round-trip, tamper rejected, legacy k1 decrypt). Existing `tools/smoke-test-orders.php --run` passed 18/18 after the theme changes; all temporary scripts, orders, events, evidence files, reports and drivers were removed and local options restored (`enabled=0, shadow=1, flowhub=0`).
- **Credential-independent follow-up loop (2026-12-16):** added companion docs [CLA submission pack](./211-kaya-cla-offsite-delivery-submission-pack.md), [operations runbook](./211-kaya-orders-operations-runbook.md) (K4.5/K5.4, including backup/restore drill, integrity-alert, credential-rotation, report-resend, purge and privacy procedures) and [Flowhub MCP discovery prep](./211-flowhub-mcp-discovery-prep.md) (P0.14 worksheet/checklist; OAuth login still needed). Theme testability/extraction: added `kaya_orders_flowhub_settings_from_post()` in `inc/orders-settings.php` and `kaya_order_stream_headers()` in `inc/order-pod.php`, plus repeatable self-cleaning harness `tools/verify-orders.php -- --run` covering 32 checks (settings sanitisation, GCM/legacy crypto, driver licence expiry, delivery intake validation + persistence, image evidence + streaming headers, report generation/dry-run send, retention purge dry-run/safe apply, privacy export/erase, admin screens) — local run passed 32/32 and left tables/options clean. Toolkit tests added/extended: `tests/test-flowhub-order-settings.php` (scalar guards, HTTPS token URL, enum/range validation, secret mask/rotation), `test-flowhub-order-tools.php` (outbound `reject_unsafe_urls`, error-message secret redaction), `test-flowhub-postback-controller.php` (missing `v1,` prefix rejected, `_flowhub_replay` cannot bypass verification, `X-Flowhub-Token` header accepted). Final validation: FlowHub regression (18 files) **154 tests / 753 assertions pass**, CLI **1 test / 23 assertions pass**, logger suites unchanged **81 / 329 pass**; WPCS `-n` 0 errors on touched tests; `PHPCompatibilityWP` 8.1–8.4 and theme `WordPress.WP.I18n` clean on touched theme files; `npm run validate:skills` OK (117 skills, description payload 45,957/46,000). Skill `.agents/skills/flowhub-order-ahead/SKILL.md` updated with hardening/test/operations pointers (body only; description unchanged). Remaining ops-gated: SiteGround backup inclusion confirmation/restore drill in runbook; Flowhub MCP admin OAuth capture; live Flowhub Order Ahead/OAuth verification.
- **Phase 0 live contract capture + fixes (2026-12-16):** read-only Orders v1 probes from US2 (`{total, orders}` envelope, real field/type schema, pagination/date-filter behaviour, no external-ref field; customer list `{status: 200, data}`), plus egress and Action Scheduler checks. Fixed real contract mismatches in `WP_MCP_AI_FlowHub_Order_Service::reconcile()` (top-level `total`, `page`/`page_size` default 200 + `created_after` date-only from `$since`, default pagination with `wp_mcp_ai_flowhub_reconcile_max_pages` 100, ID dedupe across pages); `WP_MCP_AI_FlowHub_Client` and `_Order_Transport` now send `phone_number` (live `phone` param was ignored and returned 100 unfiltered customers) and filter email lookups client-side over bounded paged `/v1/customers` results (page_size 200, max 10 pages). Fixtures refreshed to real shapes (synthetic values) + `order-status-401.json`. Added regression tests for reconcile real envelope/pagination and customer phone/email lookup; FlowHub suites **157 tests / 794 assertions pass** (all green), php lint/WPCS/PHPCompat clean. Staging probe mu-plugin/option/actions/logs removed; local test MySQL container removed and SQLite drop-in restored. Inventory fixture `inventory-page.json` added from the live `{status: 200, data}` shape; P0.2 evidence recorded (all product/variant IDs UUIDs, no numeric ID — still pending Flowhub confirmation for Order Ahead). SiteGround prod+staging egress = Los Angeles US (35.215.68.39) direct; US2 egress = Santa Clara US direct. P0.13 US2 queue-only runner active via system cron; staging WP-CLI runner verified. Remaining P0 items: OAuth credentials, MCP admin OAuth, CLA format/sign-off, legacy key rotation, customer write-path probes.
- **Final polish (2026-12-16):** daily reports now render as PDF via Dompdf 3.1.6 from the NV oOS Pro vendor autoloader (`Dompdf\` is in Pro's lazy autoload prefix list, so `class_exists('Dompdf\Dompdf')` loads it on demand); the `kaya_order_report_pdf_bytes` filter disables remote access, PHP and JavaScript, uses A4 portrait, sets Title/Author metadata, validates the `%PDF` magic and falls back to HTML on any `Throwable` or missing renderer. Standalone render test on PHP 8.3 without GD produced a valid PDF with an inline JPEG data URI; the local stack (no Pro) exercises the HTML fallback. P0.7 scale spike (PHP 8.3, no GD): 50 orders + 40 photos = 84 MB / 3.8 s / 150 KB PDF; 100 orders = 140 MB / 9.5 s / 264 KB; 200 orders = 254 MB / 30 s / 492 KB; 200 orders OOM at 128 MB even with 0 photos. Added a pre-flight guard (`kaya_order_report_pdf_memory_bytes_needed()`: 48 MB + 1.6 MB/order, after `wp_raise_memory_limit( 'admin' )`) that returns the HTML fallback instead of risking a fatal OOM; verified 64 MB/50 orders falls back and 512 MB/1 order renders `%PDF`. NV oOS Complete (Pro) is active on the production host (confirmed 2026-12-16), so production reports will take the Dompdf PDF path; the first staging-clone or live report should confirm `format=pdf`, a `.pdf` file and the host `memory_limit`/`WP_MAX_MEMORY_LIMIT` (if it records `html`, check the Pro vendor integrity notice and memory limit). Privacy policy draft, seed script and local draft page 5108 updated for stored order/delivery records, verification and proof-of-delivery data, 7-year CLA retention, Flowhub/driver/Authority sharing, and export/erase behaviour; `tools/verify-orders.php` extended to 35 checks (PDF filter, stored format, memory estimate) and passes 35/35 locally with tables empty and options restored (`enabled=0, shadow=1, flowhub=0`). `config/checkout-rules.json` confirmed all cannabis profiles already use `age_gate: 18` (P0.8 age item closed in-file). `php -l`, theme `WordPress.WP.I18n` and `PHPCompatibilityWP` (8.1–8.4) clean on the changed files.
- **Still credential- or client-gated:** P0.1 OAuth2/Auth0 credentials; P0.3 postback signature contract / PATCH payload (ready-time PATCH is filter-driven, empty by default); P0.6 CLA report and exit-label spec (labels render all fields with an optional `kaya_order_label_qr_svg` filter pending the label spec); P0.10 legacy key rotation; P0.11 external-ref field confirmation; live gates G1b/G2b (§18.4).

---

*This plan is the execution companion to Proposal 211 and the research document. Amend it in place as Phase 0 answers arrive; do not silently diverge — a changed invariant requires a corresponding update to the research rules and a note in the PR.*
