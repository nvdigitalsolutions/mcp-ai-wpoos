# Proposal 211 — Research: Industry Standards for the Flowhub Order Ahead & Kaya Delivery Compliance Implementation

**Companion to:** [211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md](./211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md) · [211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md)
**Date:** 2026-12-16
**Method:** desk research on primary standards, vendor engineering guidance, WordPress/PHP documentation and domain compliance guidance, triangulated with the read-only live probe recorded in Proposal 211 §2.4.1. No order was created and no option was written during research.

---

## 1. Research question

What standards and engineering practices should govern the implementation so that:

1. a pickup/delivery order created on the Kaya website reaches the Flowhub POS **once** (never duplicated, never silently lost), with a visible recovery path for every failure mode;
2. OAuth2/Auth0 credentials, the legacy Flowhub API key, customer PII and delivery evidence are handled safely in a WordPress codebase on shared Cloudways/SiteGround hosting;
3. the off-site delivery record is **complete, attributable, tamper-evident and retained for seven years** in a form the Cannabis Licensing Authority (CLA) can review; and
4. the work is testable, reviewable and operable by a small team without bespoke infrastructure?

---

## 2. Source hierarchy

| Tier | Sources used | What they anchor |
|---|---|---|
| Normative standards | RFC 6749 §4.4 (OAuth 2.0 client credentials), RFC 9700 (OAuth 2.0 Security BCP), RFC 9110 §9.2.2 (idempotent methods), Standard Webhooks 1.0.0, Jamaica Data Protection Act 2020, CLA/JIS interim guidelines | Grant type, HTTP retry semantics, webhook verification, privacy/retention |
| Engineering guidance | AWS Builders' Library (idempotent APIs; retries/backoff/jitter), Stripe idempotent-request documentation, microservices.io transactional outbox, OWASP File Upload & SSRF cheat sheets, Action Scheduler documentation, WordPress REST/Plugin/HTTP handbooks | Retry safety, outbox design, queue behaviour, upload and REST hygiene |
| Domain compliance guidance | FDA data-integrity guidance / ALCOA+ principles, 21 CFR Part 11 (electronic records concepts), California DCC delivery record-keeping, Cova driver-log guidance, Flowhub Metrc manifest explainer | Audit-trail, POD and per-trip ledger controls |
| Vendor contract | Flowhub Stoplight portal + machine-readable docs mirror, live read-only probe (Proposal 211 §2.4.1) | Exact Flowhub endpoints, auth modes and verified status codes |

---

## 3. Findings and the rules adopted by the implementation plan

Each finding ends with the **Rule** the implementation plan enforces. Rules are numbered `R#` and referenced by task IDs in the implementation plan.

### 3.1 Delivery guarantees, the outbox, and idempotency

**Finding — transactional outbox.** A service that must both update its database and call an external system should write the business row **and** an outbox row in the same database transaction; a separate relay sends the message/request. The pattern guarantees "sent if and only if the transaction committed" and preserves order per aggregate, at the cost of at-least-once delivery — so the receiver must be idempotent (microservices.io, *Transactional outbox*).

**Finding — caller-provided idempotency keys.** AWS's Builders' Library recommends an explicit caller-provided client request identifier (ClientToken) over inferring duplicates from payload equality, because two identical requests can be legitimately distinct. The service must record the token **atomically** with its effects (ACID), return a semantically equivalent response on retry, store the original parameters and reject a reuse of the same key with different parameters, and retain idempotency records for at least the lifetime of the resource plus a late-arrival window. Stripe's API does the same with an `Idempotency-Key` header, recommending v4 UUIDs or another high-entropy value (never PII), comparing parameters on reuse, and retaining keys for a bounded window (24 h for its v1 API).

**Finding — HTTP method semantics.** RFC 9110 §9.2.2 defines `GET`, `HEAD`, `OPTIONS`, `TRACE` and `PUT`/`DELETE` as idempotent; `POST` is not. A retried `POST` can create two resources unless the server supports idempotency keys or the client can reconcile state.

**Flowhub constraint (verified 2026-12-16).** The Order Ahead `newOrder` schema documents no idempotency-key header and no "lookup by externalId" endpoint; the only status endpoint is `GET /order-ahead/v0/orderStatus/{orderId}`, which requires the `orderId` returned by `POST /order-ahead/v0/create`. Orders API v1 (`/v1/orders/findByLocationId/{locationId}`) is readable today with `clientId` + `key` and returns order records (probe: `200`, `total: 5564`), but whether those records expose `customer.externalId` / a matching external reference is a Phase 0 question (P0.11).

**Rules adopted:**

- **R1 — Outbox in the same transaction.** Creating an order (theme) or a toolkit order row must insert the business row and its `queued` outbox state/event in one DB transaction. No HTTP call happens inside that transaction.
- **R2 — Stable external identity.** `customer.externalId` = the Kaya `KP-YYMMDD-XXXX` reference and `external_ref` is UNIQUE in the toolkit table. Re-submitting the same ref with a different payload hash is rejected as a conflict (never silently overwritten).
- **R3 — No blind retry of create.** After an ambiguous outcome (timeout, connection reset, 5xx, 502/504 from a proxy) on `POST /order-ahead/v0/create`, the row moves to `needs_review` (theme `flowhub_sync` and toolkit `sync_status`); it is **not** automatically re-POSTed. Recovery is: (a) reconcile against Orders API v1 to find an order matching the external ref/created time once P0.11 confirms the match fields, otherwise (b) operator review in the workspace with an explicit "re-submit as new" action that records the decision. A 429 response is safe to retry after `Retry-After`; a 401 is safe to retry once after token refresh; a 4xx validation error is terminal (`failed`) with the Flowhub message stored.
- **R4 — Retry only what is safe.** `GET` (status, orders, customers) and `PATCH` may be retried on network errors and 429/502/503/504 with backoff. `POST /order-ahead/v0/create` follows R3. If P0.3 finds Flowhub supports an idempotency header, store the generated UUID key with the outbox row and retry with the same key; never put PII in the key.
- **R5 — Bounded exponential backoff with jitter.** Retry delays: 1 min, 5 min, 15 min, 1 h, 6 h (base × 5, capped, ±20 % full jitter). Default max attempts 5, configurable; after the cap the row is `failed`/`needs_review`, an admin alert fires, and the nightly reconcile still runs.
- **R6 — Correlate everything.** Every outbox attempt stores an attempt number, request hash, HTTP status class and a correlation id derived from the order ref; logs never include the full customer payload.

### 3.2 OAuth2 client credentials and secret handling

**Finding.** RFC 6749 §4.4 defines the client-credentials grant for machine-to-machine access: the client authenticates to the token endpoint with `grant_type=client_credentials` (client credentials via HTTP Basic or request body) and receives a bearer token with an expiry. RFC 9700 (OAuth 2.0 Security BCP) reinforces TLS-only communication, short-lived tokens, avoiding token leakage in logs/URLs, and rotating credentials. OAuth.com's client-credentials page documents the same request shape.

**Rules adopted:**

- **R7 — Token lifecycle.** `POST` the token endpoint with `grant_type=client_credentials`, client authentication per Flowhub's contract (P0.1), TLS verification on, `redirection => 0`. Cache the token **encrypted** (existing encryption helper) in a non-autoloaded transient keyed by a hash of `(token_url, client_id, audience)` for `expires_in − 60 s` — the transient lives in `wp_options` when there is no persistent object cache, so plaintext storage would be a secret leak. Use an atomic single-flight lock (an `add_option()`-backed lock row, deleted in `finally`) so concurrent requests do not stampede the token endpoint. On a resource `401`, force-refresh once and retry the resource call once; if it still fails, surface `auth_failed`.
- **R8 — Token secrecy.** Never log `Authorization`, the token, `client_secret`, or the legacy `key` header. Never put secrets in URLs, CLI arguments, error messages or tool responses. Secrets are encrypted at rest with the plugin's existing encryption helper (`WP_MCP_AI_Pro_Remote_Site_Manager::encrypt_value()` / `decrypt_value()`), masked on display, and left unchanged when a settings form submits an empty secret field. **JSON preview leak:** the plugin's HTTP debug logger (`WP_MCP_AI_HTTP`) records a 300-character preview of response bodies; `WP_MCP_AI_Logger::redact_sensitive_string_patterns()` only masks `Bearer …` strings, `sk-…`/`AIza…` keys and query parameters, so an Auth0 token response (`{"access_token":"…"}`) would be logged in plaintext. Either suppress `http_api_debug` logging for token requests or scrub sensitive JSON keys (`access_token`, `refresh_token`, `id_token`, `client_secret`, `api_key`, `password`, `secret`, `key`, `token`) in string previews before logging (OWASP Secrets Management Cheat Sheet: secrets must never be logged; mask, encrypt, rotate on exposure).
- **R9 — Separate, non-autoloaded order settings.** The existing `wp_mcp_ai_flowhub_toolkit_settings` option carries inventory-sync settings (autoloaded). New Order Ahead settings (OAuth fields, store id, location import id, postback secret, sync intervals) live in a new non-autoloaded option so the autoloaded option does not grow with secrets and rarely-used keys. Secrets inside it are encrypted individually.
- **R10 — Proxy is per request and per environment.** The existing client adds `http_api_curl` and never removes it — leaking the proxy onto unrelated HTTP calls in the same process. New code adds the proxy closure immediately before each request and removes it in a `finally` block. Both the token endpoint and resource calls honour it. `proxy_enabled` stays a per-environment setting: the Kaya runtime is US-hosted (egress `64.23.142.226`, Santa Clara) and legacy/v1 calls returned `200` with the proxy off; SiteGround origin egress is still unmeasured (P0.9).


### 3.3 Webhook / postback verification

**Finding — Standard Webhooks 1.0.0.** The specification's secure scheme:

- headers `webhook-id` (unique per event), `webhook-timestamp` (Unix seconds of the attempt), `webhook-signature` (space-delimited list of signatures so secrets can rotate without downtime);
- symmetric signature = base64(`HMAC-SHA256(secret, msg_id.timestamp.payload_raw)`); asymmetric variant available;
- verify with a **constant-time comparison**; reject stale timestamps (tolerance window) to defeat replay; use `webhook-id` as an idempotency key to avoid processing duplicates; sign/verify the **raw body** — never re-serialise JSON after parsing;
- acknowledge with 2xx quickly (15–30 s timeout guidance), retry failures with exponential backoff over days; HTTPS only; treat endpoint URLs as an SSRF surface when you are the sender.

**Finding — WordPress REST security.** Route handlers must validate authorization in `permission_callback` (never `__return_true` on a write route), validate/sanitise arguments through the route `args` schema, and return `WP_REST_Response`/`WP_Error` (WordPress REST API handbook; Plugin Handbook security chapter).

**Flowhub postback contract is unknown (P0.3).** The Order Ahead spec lists `postbackUrl` but not the signature scheme. The implementation therefore supports two verification modes behind one adapter: (a) HMAC signature over the raw body + timestamp if Flowhub signs, or (b) an unguessable token embedded in the `postbackUrl` query string, compared with `hash_equals()` against a stored hash, if it does not.

**Rules adopted:**

- **R11 — Verify in `permission_callback`, fail closed.** 401/403 on bad token/signature/stale timestamp; 400 on malformed JSON; 200 only after verification and dedupe. Body size capped (e.g. 64 KB). Rate limit per hashed IP (e.g. 60/min transient).
- **R12 — Verify-then-pull; never trust the body.** The postback is a hint. Extract only the order identifier, dedupe by `webhook-id`/hash, schedule an async job, and read the authoritative status from `GET /order-ahead/v0/orderStatus/{orderId}`. If that read fails, still return 2xx (so Flowhub does not hammer) and leave the row to the poll job. Record `postback_received` with a verification flag and payload hash, never the raw body with PII.
- **R13 — Replay protection.** Store `(order_row_id, event_name, status, hash)` with a UNIQUE key (as in Proposal 211 §5.4); stale timestamps beyond the tolerance (default 300 s) are rejected; token/HMAC comparison uses `hash_equals()`.

### 3.4 Timeouts, retries and rate limiting

**Finding.** AWS's retry guidance: bound every call with a timeout, retry only transient failures, use exponential backoff with jitter to avoid synchronised retry storms, cap attempts, and make operations safe before retrying them. RFC 9110 supplies the method-idempotency rule (see §3.1).

**Rules adopted:**

- **R14 — Explicit budgets.** Token request: connect 5 s / total 10 s. Order create/status: connect 5 s / total 20 s. Inventory sync: existing defaults. `sslverify => true`, `redirection => 0`, `limit_response_size` set. No unbounded `wp_remote_*` call.
- **R15 — Respect Flowhub limits.** Keep the existing 200 ms throttle (~5 req/s) on all Flowhub calls including token and postback-pull; honour `Retry-After` on 429/503; classify failures as transport vs HTTP 4xx vs 5xx vs auth and only retry per R4.
- **R16 — No retry storms.** Action Scheduler retries are single actions with explicit `next_attempt_at`; claims prevent two workers processing the same order; reconcile/poll jobs have their own lock option and per-run caps.

### 3.5 Background processing on WordPress

**Finding — Action Scheduler.** Action Scheduler is designed as a background job queue for WordPress plugins: it stores hook + args + schedule and runs due actions via WP-Cron and an async loopback on admin shutdown. It batches ~25 actions, keeps a process running until 90 % memory or 30 s, marks actions failed after a 5-minute timeout, logs create/start/complete/fail events to `actionscheduler_logs`, and is the queue WooCommerce relies on (Action Scheduler documentation). WP-Cron is a pseudo-cron driven by site traffic/loopback requests.

**Rules adopted:**

- **R17 — Nothing network-bound runs on the customer request.** The pickup form persists the order and returns; Flowhub submission/retry is an Action Scheduler single action (`wp_mcp_ai_flowhub_process_order` / theme `kaya_order_flowhub_submit`) enqueued immediately. The confirmation email never depends on Flowhub being reachable.
- **R18 — Unique, claimed actions.** Before scheduling, check `as_has_scheduled_action()` with the same hook + order id; group `wp-mcp-ai-flowhub` / `kaya-orders`. Claim an order with a conditional UPDATE (`WHERE sync_status = 'queued'` or a `lock_token`/`locked_until` lease) before calling Flowhub, so a duplicate action cannot send a second order.
- **R19 — Keep jobs short.** Polls and reconciles process bounded batches per run and reschedule; PDF/report generation chunks orders and images so a job stays under Action Scheduler's 30 s process budget and never approaches the 5-minute timeout.
- **R20 — Schedules are idempotent and observable.** Recurring actions (poll, nightly reconcile, daily report, weekly integrity) are registered on `init` when absent, using `as_next_scheduled_action()`; every failure path writes an audit event and is visible in the admin health panel.
- **R21 — Verify the runner on each host.** The Kaya runtime carries a `zz-nvoos-schedule-queue-only` mu-plugin; SiteGround has its own cron configuration. Phase 0 (P0.13) must prove an Action Scheduler test action runs on US2 and on SiteGround staging before async flows are relied on; WP-CLI/system cron is the fallback runner.

### 3.6 Audit trails, data integrity and retention

**Finding — ALCOA+ and electronic-records expectations.** Regulated electronic records are expected to be attributable, legible, contemporaneous, original, accurate, complete, consistent, enduring and available (ALCOA+), with secure access, time-stamped audit trails that cannot be edited or deleted by users, and record retention controls (FDA data-integrity guidance; 21 CFR Part 11 concepts for electronic records and audit trails).

**Finding — hash chains are tamper-evident, not tamper-proof.** A SHA-256 chain over each order's events makes silent edits detectable **if** someone recomputes and compares; a database administrator can still rewrite the whole chain. An independent anchor is required: emailed daily PDFs (with recorded hash), off-site backups, and access controls.

**Rules adopted:**

- **R22 — Append-only events.** Toolkit and theme event ledgers expose insert + read only. Corrections are new events with a reason; closed orders are immutable. Every event carries `actor_id` (or a token/driver/service marker), `actor_role`, `source` (`web|admin|driver|flowhub|system|api|poll|reconcile|cli|tool`), `occurred_at` UTC and a `data` JSON payload with PII minimised.
- **R23 — Canonical hash with stored `data_hash`.** Store the event `data` as the exact canonical JSON string written and store `data_hash = sha256(data)`; `hash = sha256(prev_hash | occurred_at | event | status_from | status_to | data_hash)`. Verification re-hashes the stored data bytes, compares `data_hash`, then recomputes the chain — it never re-serialises parsed JSON (which could reorder keys or change escaping). Hash recomputation is covered by unit tests with known vectors so future changes cannot silently break verification.
- **R24 — Integrity job.** Weekly (and on-demand CLI): recompute evidence file SHA-256s, each order's event chain, and report PDF hashes; any mismatch raises an admin notice + email alert and records an `integrity_failed` event. Results appear in the Reports → Health screen.
- **R25 — Retention and legal hold.** Set `retention_until` when an order reaches any terminal state (`closed`, `cancelled`, `unable_to_verify`, `unable_to_complete`, `rejected`) = terminal timestamp's date + 7 years (UTC date); open orders keep `NULL` and are never purged. `legal_hold = 1` blocks purge unconditionally. No delete UI exists. Purge is CLI-only, dry-run by default, requires an explicit confirm flag, selects only `retention_until IS NOT NULL AND retention_until < today AND legal_hold = 0`, logs what it deleted, and never runs before expiry. Toolkit cache rows default to 24 months retention for terminal rows only (the legal record lives in the theme) and no auto-purge ships until Phase 4 confirms it.
- **R26 — Privacy alignment (Jamaica DPA 2020).** Document lawful basis (CLA record-keeping obligation), collect only fields needed for the delivery record, state the 7-year retention period in the privacy policy, redact non-essential data in logs/events, hash IPs, restrict access by capability, and implement WordPress privacy exporter/eraser hooks that anonymise where permitted but preserve compliance records until retention expiry. Replacing the current "pickup requests are not stored" wording is a launch gate.
- **R27 — Evidence encryption at rest.** Store delivery evidence in a private directory with direct-access deny rules (`.htaccess` + web-server note) and authenticated streaming; when libsodium is available (bundled with PHP 7.2+), encrypt stored evidence with `sodium_crypto_secretbox` using a key derived via `hash_hkdf('sha256', wp_salt('auth'), …)` and record the stored ciphertext's SHA-256. Document the fallback if the extension is unavailable.

### 3.7 Off-site delivery compliance and proof of delivery

**Finding — per-trip ledger and chain of custody.** Cannabis delivery guidance converges on a per-trip record: driver/vehicle details, route start/end and stop timestamps, an inventory list with unique identifiers matching the manifest, chain-of-custody at each handoff, customer name/address plus ID verification, and real-time logging at each handoff (Cova; California DCC delivery record-keeping; Flowhub's Metrc manifest explainer). Jamaica's CLA interim guidelines (JIS, 19 May 2020) require registered patients, government ID + recommendation checks, and periodic reporting/inventory submissions.

**Rules adopted:**

- **R28 — Driver assignment is a controlled gate.** `ready` (delivery) requires verified + prepared + an assigned driver whose PSRA licence is recorded, `status = active`, and `licence_expiry >= today`. Reassignment revokes the previous driver token and appends an event. Only the assigned driver's token can submit POD for that order.
- **R29 — Proof of delivery is evidence, not a checkbox.** POD requires: recipient present, identity checked, address matches the confirmed delivery address, 18+ confirmed, payment state recorded, at least one photo (1–5; camera-first), optional GPS extracted from EXIF and stored in `meta` with the stored image **re-encoded so EXIF is stripped**, plus a checklist submission tied to the driver token. Delivery records `delivered` only after the evidence rows are stored; manager review can raise `unable_to_complete`.
- **R30 — Daily report and reconciliation.** The daily PDF (summary + per-delivery receipt pages + exception list) is generated per report date (America/Jamaica), stored with SHA-256 and a `kaya_reports` row, emailed to configured recipients (dry-run until `kaya_cla_report_email` is set), retried with alerts on failure, and retained 7 years. Nightly Orders API v1 reconciliation compares Flowhub orders/sales with Kaya closed orders (`flowhub_sale_ref`) and flags mismatches; a mismatch never silently rewrites a human-entered Kaya status.

### 3.8 Secure file uploads and evidence handling

**Finding — OWASP File Upload Cheat Sheet.** Generate random filenames, validate extension + MIME + content (magic bytes / `getimagesize`), never trust the client `Content-Type`, enforce size limits, store files outside the web root or in a protected directory with deny rules, serve through an authorised handler, and re-encode images where possible to remove payloads/metadata.

**Rules adopted:**

- **R31 — Upload pipeline.** Allow only JPEG/PNG/WebP; max 8 MB per file; max 5 photos per POD; verify with `wp_check_filetype_and_ext()` + `getimagesize()`/`finfo`; re-encode via `wp_get_image_editor()` (longest edge 1600 px, JPEG 82) after reading GPS; store with an opaque filename (`bin2hex(random_bytes(16))`) under `wp-content/kaya-orders-private/<YYYY>/<MM>/<ref>/`; write `.htaccess` (`Require all denied`) + `index.php`; never insert into the Media Library; record `sha256`, bytes, mime, captured_at, uploader.
- **R32 — Authenticated evidence serving.** Admin downloads stream via `admin-post.php?action=kaya_order_evidence&id=…` with nonce + `kaya_view_orders` capability, `Content-Type` from stored allowlist, `X-Content-Type-Options: nosniff`, no public URL. Access is logged.
- **R33 — Driver tokens are bearer credentials.** `random_bytes(32)` → store SHA-256 hash only, bound to `(order_id, driver_id)`, 48 h expiry, revoked on reassignment, capped submissions (5), rate-limited per token, `noindex`, cache bypass (`kaya_delivery` parameter added to `inc/cache.php` exclusions), and compared with `hash_equals()`.

### 3.9 PDF reports, email and storage

**Rules adopted:**

- **R34 — Reproducible report artefacts.** Build HTML with escaped values and local-only images; render one PDF per report date/house; store path + SHA-256 + bytes in `kaya_reports`; manual resend reuses the stored file and hash; every send records `message_id`, recipients, attempt count and `last_error`; failure alerts the admin.
- **R35 — Mail hygiene.** Use the existing WP Mail SMTP configuration (SPF/DKIM already on SiteGround staging per the Kaya ops record), comma-separated recipients with a filter (`kaya_cla_report_recipients`), dry-run default until the Authority address is confirmed, and an attachment size budget (reduce photo quality/size if the PDF approaches mail limits; never link to public evidence).

### 3.10 Observability, testing and operations

**Rules adopted:**

- **R36 — Structured, redacted logs and correlation.** Use the order `ref` as the correlation id in logs/events; log state transitions, attempts, HTTP status class, durations and error codes — never tokens, `key`/`Authorization` headers, full payload bodies or evidence bytes. Fix `WP_MCP_AI_Logger::is_sensitive_context_key()` to redact `key` and extend string-preview redaction to sensitive JSON keys (or suppress `http_api_debug` for the OAuth token endpoint) before HTTP logging is enabled anywhere. Tests cover both the `key` header and a token-response preview.
- **R37 — Tests precede live writes.** PHPUnit unit tests mock all HTTP via `pre_http_request` (no live Flowhub calls in CI); fixtures captured from the read-only probe live in `tests/fixtures/flowhub/` with PII stripped; staging uses test credentials; a production smoke test is read-only (`GET /v1/customers?limit=1`) plus one supervised test order per house.
- **R38 — Operators have a runbook.** Document daily checks, retry/reconcile commands, report resend, evidence integrity alerts, credential rotation, backup/restore of the private directory and rollback flags before go-live (Phase 5).

### 3.11 WordPress / PHP implementation conformance

**Rules adopted:**

- **R39 — Coding standards.** Follow `CLAUDE.md` / `.github/copilot-instructions.md`: `WP_MCP_AI_` / `wp_mcp_ai_` / `kaya_` prefixes, PHPDoc on all classes/methods, escaping at output and sanitisation at input, `$wpdb->prepare()` for every variable query, no direct superglobal reads without `wp_unslash()` + sanitise, i18n with the plugin/theme text domain, one class per file, folder `README.md` updates, and the two custom PHPCS sniffs for tool envelopes and entry sanitisation.
- **R40 — Tools and abilities.** New tools return the canonical envelope (success array or `WP_Error`, never `array( 'success' => false, ... )`), declare capabilities and safety flags, accept `dry_run`/`confirm` for writes, and are mirrored as WP Abilities with the same capability checks.
- **R41 — Database changes.** Use `dbDelta` with its formatting rules (two spaces after `PRIMARY KEY`, one `KEY` per line, lowercase field names); version the schema with a single option; run `maybe_upgrade()` on `init` (theme has no activation hook); indexes for every query path (status, ref, next_attempt_at, retention_until); never drop tables on deactivate; treat UNIQUE constraints as the final race guard.
- **R42 — Concurrency.** Wrap event-sequence assignment (theme `seq = max + 1`, toolkit chain append) in a DB transaction with a row lock (`SELECT … FOR UPDATE` on the order row, MariaDB 10.11 InnoDB on Cloudways) or an optimistic `version` check; retry a deadlock once; keep transactions short (no HTTP inside).
- **R43 — Time and money.** Store timestamps in UTC (`gmdate`/`DateTimeImmutable` with `UTC`), display with `wp_date()`/`wp_timezone()`, derive report dates in America/Jamaica; all money is integer whole JMD (Flowhub's `price_in_minor_units` is whole JMD — never divide by 100, never use floats), column names end in `_jmd`, and `fees`/loyalty are not sent until P0.5 confirms.

---

## 4. Contract unknowns that gate implementation

These are the Phase 0 questions that change code, with the safe default shipped if Flowhub/CLA do not answer in time:

| # | Unknown | Why it blocks | Safe default until answered |
|---|---|---|---|
| 1 | OAuth2/Auth0 client credentials, token URL, audience, client-auth method (P0.1) | No Order Ahead call can succeed without a JWT (probe: `401 Jwt is missing`) | Ship and test against mocked contract; keep `kaya_orders_flowhub_enabled = 0` and shadow mode on |
| 2 | `productId` accepted type: UUID vs numeric (P0.2) | Payload validation and mapping break if wrong | Configurable `flowhub_product_id_field` defaulting to `product_id` UUID; fail visibly |
| 3 | Postback signature/HMAC contract (P0.3) | Verification mode and secret handling | Token-in-URL verification (`hash_equals` on stored hash) + verify-then-pull; HMAC optional |
| 4 | Whether Flowhub supports an idempotency header; whether Orders v1 orders expose an external ref (P0.11) | Retry/reconcile strategy | R2 + R3 (outbox + `needs_review`, manual resolution; reconcile matches by order id first, then ref if present) |
| 5 | `location_id` vs `importId` vs `store_id` semantics (P0.4) | Orders v1 path parameter and customer writes | Probe showed `location_id` UUID worked in `findByLocationId`; store `location_import_id` as optional override |
| 6 | Jamaican address fields (`state`, `zip`), `birthDate`, medical fields for pickup vs delivery (P0.5) | Payload validity and verification form | `state = 'JA'`, zip optional/placeholder only after confirmation; collect only what the contract requires |
| 7 | `PATCH /orders/{orderId}` semantics (P0.3) | Whether Kaya can push window/note/cancel | Feature-detect via a dry-run/config flag; local state remains operational truth when POS doesn't accept the change |
| 8 | CLA daily-report format, recipient, exit-label spec, signature requirement (P0.6) | Report template and label fields | Combined per-house PDF in the Proposal 211 §6.9 layout; dry-run with no recipient; labels print-ready HTML/PDF with configurable fields |
| 9 | PDF engine on SiteGround PHP 8.2 (P0.7) | Report/label generation | Spike `dompdf` with bundled dependency; keep print-HTML fallback |
| 10 | SiteGround origin egress; token endpoint egress needs (P0.9) | Proxy settings per environment | Keep `proxy_enabled` false on US2 (verified); measure SiteGround before enabling any direct Flowhub call there |
| 11 | Action Scheduler runner on US2/SiteGround and effect of `zz-nvoos-schedule-queue-only` (P0.13) | Retries/polls/reports rely on background jobs | Build a test action check into Phase 0; WP-CLI/system cron fallback |
| 12 | Toolkit vs direct transport on production (P0.8) | Which code calls Flowhub from SiteGround | Adapter boundary in the theme; both implementations written; decision recorded before Phase 2 exit |
| 13 | Flowhub MCP (user OAuth) access for discovery — not an order path (P0.14) | Product/variant/location verification; admin reads; cannot submit orders | Connect read-only via MCP Apps OAuth with the admin account when convenient; never treat MCP as order submission; no MCP token in the order path |

---

## 5. Anti-patterns explicitly banned by this research

1. Retrying `POST /order-ahead/v0/create` blindly after a timeout or 5xx (duplicate order risk).
2. Relying on Flowhub-side dedupe by `externalId` without a Phase 0 confirmation.
3. Treating the postback body as authoritative or verifying it after parsing/re-serialising JSON.
4. Writing an order only after a successful HTTP call (loses orders and audit trail on outage).
5. Sending Flowhub calls inside the checkout/pickup request or inside a DB transaction.
6. Storing OAuth tokens/secrets in autoloaded options, logs, URLs, CLI argv or source.
7. A global `http_api_curl` hook that is never removed (proxy leaks to unrelated requests).
8. Calling `/authTest`, `/health`, `/version`, `/orders` or `/customers` at `api.flowhub.co` root (verified `404`).
9. Sending `fees` or loyalty points before the pennies/whole-JMD contract is confirmed (currency is whole JMD).
10. Editing or deleting closed orders/events; exposing evidence via the Media Library or a public URL.
11. Storing raw uploads without re-encoding/metadata stripping; trusting client MIME; long random filenames in a web-readable folder.
12. Using floats for money; converting JMD through `÷100`.
13. Letting reconciliation overwrite a human-entered status; auto-unassigning drivers on licence expiry without a human decision.
14. Shipping with the old "pickup requests are not stored" privacy wording, or with the age-21 checkout profile.
15. Logging the Flowhub `key` header (currently not redacted) or enabling HTTP debug logging before P0.10.
16. Treating a Flowhub MCP user OAuth session (admin login) as the Order Ahead credential — MCP OAuth is user-delegated and cannot create orders; Order Ahead needs OAuth2/Auth0 client credentials (machine-to-machine).
17. Caching OAuth tokens in plaintext transients/options, or letting the HTTP debug logger preview a token response (`access_token` JSON) or the Flowhub `key` header.

---

## 6. Sources

| Source | URL / reference | Used for |
|---|---|---|
| RFC 6749 §4.4 — Client Credentials Grant | `https://www.rfc-editor.org/rfc/rfc6749#section-4.4` | Token request shape, client authentication |
| RFC 9700 — Best Current Practice for OAuth 2.0 Security | `https://www.rfc-editor.org/rfc/rfc9700.html` | Token leakage avoidance, TLS, short-lived tokens, rotation |
| OAuth.com — Client Credentials | `https://www.oauth.com/oauth2-servers/access-tokens/client-credentials/` | `grant_type=client_credentials`, client auth options |
| RFC 9110 §9.2.2 — Idempotent Methods | `https://www.rfc-editor.org/rfc/rfc9110#name-idempotent-methods` | Which HTTP methods can be retried safely |
| AWS Builders' Library — Making retries safe with idempotent APIs (Malcolm Featonby) | `https://aws.amazon.com/builders-library/making-retries-safe-with-idempotent-APIs/` | Caller-provided request ids, atomic idempotency records, parameter-mismatch rejection, retention window |
| AWS Builders' Library — Timeouts, retries, and backoff with jitter (Marc Brooker) | `https://aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/` | Bounded timeouts, jittered backoff, capped retries |
| Stripe — Idempotent requests | `https://docs.stripe.com/api/idempotent_requests` | Idempotency-key practice: UUID keys, parameter comparison, 24 h retention, no PII in keys |
| microservices.io — Pattern: Transactional outbox (Chris Richardson) | `https://microservices.io/patterns/data/transactional-outbox.html` | Same-transaction outbox, relay ordering, at-least-once → idempotent consumer |
| Standard Webhooks v1.0.0 | `https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md` | Signed metadata + raw-body HMAC, constant-time compare, timestamp tolerance, replay dedupe, retry schedule, 15–30 s ack |
| Action Scheduler documentation | `https://actionscheduler.org/` | Background processing model, batching, timeouts, logs, WP-Cron/loopback |
| WordPress REST API Handbook — Routes and Endpoints | `https://developer.wordpress.org/rest-api/extending-the-rest-api/routes-and-endpoints/` | `permission_callback`, args validation/sanitisation |
| WordPress Plugin Handbook — Security | `https://developer.wordpress.org/plugins/security/` | Capabilities, nonces, sanitisation, escaping |
| WordPress HTTP API | `https://developer.wordpress.org/plugins/http-api/` | `wp_remote_*` arguments, timeouts, SSL verification |
| OWASP File Upload Cheat Sheet | `https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html` | Upload validation, storage, serving |
| OWASP SSRF Prevention Cheat Sheet | `https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html` | URL-fetch surface rules (webhook endpoints as URLs) |
| PHP `hash_equals()` / `random_bytes()` | `https://www.php.net/manual/en/function.hash-equals.php` · `https://www.php.net/manual/en/function.random-bytes.php` | Constant-time comparison, token generation |
| MySQL/MariaDB InnoDB locking reads | `https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html` | `SELECT … FOR UPDATE` for event sequence assignment |
| FDA — Data Integrity and Compliance With Drug CGMP: Questions and Answers (Dec 2018) | `https://www.fda.gov/regulatory-information/search-fda-guidance-documents/data-integrity-and-compliance-drug-cgmp-questions-and-answers-guidance-industry` | ALCOA+ data-integrity expectations |
| 21 CFR Part 11 — Electronic Records; Electronic Signatures | `https://www.ecfr.gov/current/title-21/chapter-I/subchapter-A/part-11` | Audit-trail, access-control and record-retention concepts |
| Jamaica Data Protection Act, 2020 | `https://www.mset.gov.jm/wp-content/uploads/2022/04/The-Data-Protection-Act-2020-No.-7.pdf` (also Proposal 211 §12) | Lawful basis, minimisation, retention, data-subject rights |
| JIS — Qualified Customers Can Purchase Medical Marijuana Online (19 May 2020) | `https://jis.gov.jm/qualified-customers-can-purchase-medical-marijuana-online/` | CLA online-sale guidelines, ID/recommendation checks, reporting |
| Cova — Mastering Cannabis Delivery Driver Logs | `https://www.covasoftware.com/cova-insights/mastering-cannabis-delivery-driver-logs-routes-compliance` | Per-trip driver log, chain of custody, ID verification, real-time logging |
| California DCC — Record-keeping/track-and-trace requirements for deliveries | `https://www.cannabis.ca.gov/licensees/caconnect-compliance-hub/new-record-keeping-track-and-trace-requirements-for-deliveries/` | Per-trip delivery inventory ledger and reconciliation |
| Flowhub — What is a Metrc Manifest for Cannabis Delivery? | `https://www.flowhub.com/learn/what-is-a-metrc-manifest` | Manifest timing/route record-keeping |
| Flowhub developer portal + docs mirror | `https://flowhub.stoplight.io/docs/public-developer-portal` · `https://github.com/yerba-buena/flowhub-api-docs` | Order Ahead / Orders v1 / Inventory contract (Proposal 211 §2) |
| Flowhub MCP product page | `https://www.flowhub.com/tools/mcp` | MCP capabilities and explicit non-goals (no sales/checkout/check-in) |
| OWASP Secrets Management Cheat Sheet | `https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html` | Secrets never logged, encrypted at rest, least privilege, rotation/revocation, TLS, incident handling |
| Live read-only probe (2026-12-16) | Proposal 211 §2.4.1 | Verified auth modes and status codes for each endpoint |

---

*This research governs the accompanying implementation plan. Where a rule (`R#`) conflicts with an existing code pattern, the rule wins and the code is fixed in the phase that touches it.*
