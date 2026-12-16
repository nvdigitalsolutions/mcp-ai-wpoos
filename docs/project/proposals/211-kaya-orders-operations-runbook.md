# Kaya Orders — Operations Runbook (Proposal 211, K4.5)

**Status:** Draft ready for staging/ops review — 2026-12-16
**Companion to:** [Implementation plan](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md) · [CLA submission pack](./211-kaya-cla-offsite-delivery-submission-pack.md) · [Research](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md)
**Applies to:** Kaya Herb House WordPress site + `kaya-theme` Orders module and the NV oOS Pro Flowhub Order Ahead toolkit.

> **Placeholders in [brackets]** must be completed before go-live (contacts, licence numbers, staging/production URLs, backup destination).

---

## 1. System quick reference

| Item | Where / value |
|---|---|
| Admin workspace | WordPress Admin → **Kaya Orders** (Orders, Drivers, Reports, Settings) |
| Driver POD page | `/delivery/?kaya_delivery=<token>` (token minted by manager, 48 h expiry, noindex/no-store) |
| Private evidence/report storage | `wp-content/kaya-orders-private/` (outside Media Library; `.htaccess` deny + `index.php`) |
| Theme flags (options) | `kaya_orders_enabled`, `kaya_orders_shadow_mode` (default `1`), `kaya_orders_flowhub_enabled`, `kaya_order_delivery_houses` |
| Toolkit flags | Order Ahead settings (`order_ahead_enabled`, `oauth_enabled`, `location_import_id`, `postback_*`) + Flowhub toolkit toggle |
| WP-CLI wrapper (local Docker) | `MSYS_NO_PATHCONV=1 docker compose -f F:/DOCKER/design-stack/projects/kaya/local/docker-compose.yml --project-directory F:/DOCKER/design-stack/projects/kaya/local run --rm -T cli wp --skip-plugins=woocommerce eval-file /var/www/html/wp-content/themes/kaya/tools/<script>.php -- <args>` |
| Production WP-CLI | `wp --skip-plugins=woocommerce eval-file wp-content/themes/kaya/tools/<script>.php -- <args>` (run from site root; confirm with hosting) |
| Verification harness | `tools/verify-orders.php -- --run` (35 checks, self-cleaning) |
| Full SOP smoke test | `tools/smoke-test-orders.php -- --run` (18 checks; creates a test order — clean up after use) |
| Retention purge | `tools/purge-expired-orders.php -- --dry-run` (default) / `-- --apply` |
| Driver seed helper | `tools/seed-drivers.php` (prints usage without data) |
| Escalation contacts | Ops manager: [name/phone] · Site admin: [name/phone] · Flowhub contact: [name/email] · CLA contact: [name/email] · Hosting support: [ticket/phone] |

---

## 2. Daily checks (open and close)

### Morning (10 minutes)
- [ ] **Orders needing action** — Admin → Kaya Orders filter by status:
  - `received` not verified within [same-day] SLA → call customer/verify.
  - `verified` not prepared → prep queue.
  - `ready` not dispatched → assign driver/dispatch.
  - `dispatched` with no POD by expected delivery time → contact driver.
  - `delivered` not closed → reconcile payment/close.
- [ ] **Sync health** — filter by `flowhub_sync` = `failed` / `needs_review` (or toolkit orders tool/CLI). Check `flowhub_last_error`; follow §3.
- [ ] **Scheduled jobs** — confirm WP-Cron/Action Scheduler is running (poll/reconcile events present; no stalled queue). Check scheduled report time (`kaya_cla_report_time`, default `23:45` site time).
- [ ] **Driver expiry** — Admin → Kaya Orders → Drivers: any active driver expiring within 30 days → request renewed PSRA licence.
- [ ] **Integrity** — Admin → Kaya Orders → Reports health shows last integrity run OK (weekly job). If failed/missing, run an on-demand check (§4).

### Close of day (10 minutes)
- [ ] All today's deliveries are `delivered` with POD or moved to an exception status with a reason.
- [ ] All delivered orders are closed with payment + POS sale reference (or `pending_sold` recorded for Flowhub reconciliation).
- [ ] Daily report generated and sent (or dry-run if recipient not configured); verify report file and `sha256` exist. If sending failed, follow §5.
- [ ] Any open incidents/legal holds recorded in the ops log.
- [ ] Backups running (weekly check per §7).

---

## 3. Order sync failure triage

| Sync status | Meaning | Action |
|---|---|---|
| `queued` | Not yet attempted / retry scheduled | Check `flowhub_next_attempt_at`; if past due, check scheduler/cron health. Do not manually duplicate the order. |
| `submitting` | Worker holds a lease | If stuck > 15 minutes, stale-lease takeover on next run should recover it; confirm scheduler runs. Do not create a second order. |
| `failed` | Terminal after max attempts (default 5) | Open the order/row detail, read `flowhub_last_error`, check Flowhub dashboard for the external reference (`KP-…`). If the order exists in Flowhub, reconcile/link it; if not, use retry only after confirming the cause is resolved (tool `flowhub_orders` action `reconcile` dry-run or CLI `order reconcile --dry-run`). |
| `needs_review` | Contract/response mismatch (e.g., validation, duplicate/ambiguous state) | Preserve the row; capture payload hash/error; compare against Flowhub; update integration mapping only with change control; resolve manually or re-run confirmed retry with a clear audit note. |
| Flowhub auth errors (`401`) | OAuth token/client credentials or proxy problem | Verify proxy/US egress, check `auth test --oauth --format=json`; follow §6 credential rotation if secret expired/rotated. |

**Rules**
- Never blindly retry a create that may have reached Flowhub: check by external reference/idempotency key first.
- Never paste secrets, OAuth tokens or full customer payloads into tickets, chat or logs.
- Record each manual reconciliation in the ops log with order ref, action, operator, time and outcome.

---

## 4. Evidence integrity alert procedure

1. **What the alert means:** weekly/on-demand integrity check (`kaya_order_integrity_check()`) recomputes each order event chain, evidence file SHA-256 and report file SHA-256. Any mismatch is a potential tampering/corruption/data-loss event.
2. **Immediate actions:**
   - Do **not** delete or edit the affected order/evidence/event rows.
   - Place the order on **legal hold** if there is any investigation/complaint (Admin order detail → Legal hold, or `kaya_order_set_legal_hold($id, true)`).
   - Record the failure detail (order ref, failure type, timestamp, detected by) in the incident log.
3. **Diagnose:**
   - Run on-demand check: `wp eval 'echo wp_json_encode(kaya_order_integrity_check(), JSON_PRETTY_PRINT);'` (add `--skip-plugins=woocommerce` if needed).
   - Confirm whether the private file exists, its size/mtime and whether a restore/migration/backup process ran recently.
   - Compare against backup copy (see §7) using SHA-256 hashes from the evidence/report row.
4. **Remediate:**
   - Missing/corrupted file with a matching hash in backup: restore **only** the matching file from the verified backup; re-run integrity check and record the restore.
   - Hash mismatch with no trusted matching source: preserve the current file, escalate to [site admin/security contact], and do not alter hashes or events. Treat as a security incident.
   - Chain mismatch: stop workflow changes on that order, preserve DB state, export affected rows for review before any recovery.
5. **Post-incident:** root-cause note, client/CLA notification decision (with counsel), add preventive action, confirm backup/restore procedure still valid.

---

## 5. Daily report resend / failure procedure

1. **Check report status** — Admin → Kaya Orders → Reports: confirm report for date exists, has SHA-256 and file.
2. **Check recipient configuration** — Admin → Kaya Orders → Settings → CLA report email (`kaya_cla_report_email`). If empty, sending is dry-run by design.
3. **Retry send** — use Reports screen **Resend** action; or WP-CLI:
   ```bash
   wp --skip-plugins=woocommerce eval '$id = 123; echo wp_json_encode( kaya_order_report_send( $id ), JSON_PRETTY_PRINT );'
   ```
   Replace ID with the report row ID. Confirm result: `sent: true` + message id, or `dry_run: true` if no recipient.
4. **If mail fails** — check WP Mail SMTP logs/SPF/DKIM status, attachment size limits (photo thumbnails can make reports large), and hosting mail queue. Retry once resolved; attempts and `last_error` are recorded on the report row.
5. **If a new report must be generated** — Reports screen "Generate today" or:
   ```bash
   wp --skip-plugins=woocommerce eval '$r = kaya_order_report_generate( wp_date( "Y-m-d" ) ); echo wp_json_encode( $r );'
   ```
   Use with care: generating a new report creates a new stored file/row (old rows remain for audit). Note the new report ID in the ops log.
6. **Never** email evidence directly outside the report process or share private links.

---

## 6. Credential rotation

**Credentials in scope:** Flowhub OAuth2 client secret (toolkit Order Ahead settings / theme direct settings), Flowhub legacy client ID + API key (inventory sync toolkit), proxy password (US proxy), postback secret (HMAC/token), WP admin accounts, SMTP credentials.

**Procedure (low-traffic window; two-person check recommended):**
1. Confirm a fresh backup/snapshot exists (§7) and note current `auth test` status.
2. Create the new credential at the provider (Flowhub/Auth0/proxy) with least privilege; do not revoke the old one yet.
3. Enter the new value only in the admin settings (secrets are encrypted at rest; blank keeps the existing value). Do not commit secrets to code/docs/tickets.
4. Run verification:
   - `wp mcp-ai flowhub auth test --oauth --format=json` (toolkit) or admin **Test Flowhub connection**.
   - If postback secret rotated, update Flowhub webhook configuration to match and verify a test callback signature/token.
   - Run one supervised/reconcile dry-run and confirm error logs show no secret leakage.
5. Revoke the old credential at the provider after the new one passes.
6. Record rotation date, owner, credential name (never the value), verification result in the ops log. Rotate immediately if exposure is suspected (OWASP Secrets Management).

**Theme direct-path note:** `kaya_orders_flowhub_settings_from_post()` validates HTTPS token URL, trims-only secrets, and preserves existing secrets when the field is left blank. Use **Clear** checkboxes only when intentionally removing a secret.

---

## 7. Backup and restore — `kaya-orders-private` + database (K4.5)

**What must be backed up together:**
- Database tables: `wp_kaya_orders`, `wp_kaya_order_events`, `wp_kaya_order_evidence`, `wp_kaya_order_drivers`, `wp_kaya_order_reports` (plus `wp_options` settings, including encrypted secrets).
- Files: `wp-content/kaya-orders-private/` (evidence photos/signatures, daily report files, `.htaccess`/`index.php`).

**Monthly backup verification (complete before go-live and monthly):**
- [ ] Confirm SiteGround backups include both the database **and** `wp-content/kaya-orders-private/` (the private directory is outside Media Library/uploads; verify it is not excluded). If excluded, configure an encrypted off-site export (e.g., host cron + encrypted archive) and document location/retention below.
- [ ] Record backup destination, frequency, retention and encryption/access owner: [fill in].
- [ ] Restore drill (at least quarterly; first one before go-live, on staging):
   1. Restore DB snapshot and `kaya-orders-private` to staging with matching relative paths and file permissions; restore `.htaccess` deny + `index.php`.
   2. Confirm sample evidence/report files resolve via private path and `kaya_order_integrity_check()` returns `ok: true`.
   3. Confirm an order history/event chain and report hash match pre-backup values.
   4. Confirm private files return 403/404 over HTTP (no public access) and admin-evidence download still requires capability + nonce.
   5. Record restore date, backup timestamp used, operator, result and duration in ops log.
- [ ] Target RPO/RTO: [fill in, e.g., RPO ≤ 24 h, RTO ≤ 4 h]; alert owner [name].

**Restore rules:** restore DB + private directory as a matched pair; never restore only one side without reconciling hashes; never purge/apply retention during a restore drill; preserve existing backups until verification passes.

---

## 8. Retention, legal hold and purge

- **Clock:** 7 years from terminal status (site date + 7 years). Open orders have no retention date and are never purged.
- **Legal hold:** set `legal_hold = 1` on any order under complaint, investigation, audit or litigation; purge skips held rows unconditionally.
- **Monthly dry-run (default):**
  ```bash
  wp --skip-plugins=woocommerce eval-file wp-content/themes/kaya/tools/purge-expired-orders.php -- --dry-run
  ```
  Review `orders`, `reports`, file/byte counts and refs. Confirm no legal holds/open items.
- **Apply (only with written approval + fresh backup):**
  ```bash
  wp --skip-plugins=woocommerce eval-file wp-content/themes/kaya/tools/purge-expired-orders.php -- --apply
  ```
  Record date, operator, summary JSON and backup reference in the ops log. Never run `--apply` without checking the dry-run first.
- **Reports retention:** report purge uses the same 7-year cutoff; stored report files are deleted with their rows only when expired.
- **No delete UI** exists for orders/evidence; do not delete rows/files directly in the database or via file manager.

---

## 9. Privacy / data subject requests (Jamaica DPA 2020)

1. Direct requests to [privacy contact / process]; verify identity before action; log the request and response dates.
2. Use WordPress **Tools → Export Personal Data** / **Erase Personal Data** (Kaya Orders registers exporter/eraser):
   - **Export:** returns order records and evidence metadata (hashes/storage note); private evidence files are intentionally not downloadable through the export.
   - **Erase:** anonymises customer identity fields (name/email/phone/address/notes) and appends `privacy_erased`; the order, event ledger and evidence hashes are retained to satisfy the 7-year CLA record-keeping obligation.
3. Do **not** hard-delete compliance records before retention expiry. If a request conflicts with retention obligations, document the lawful basis and consult counsel before responding.
4. Confirm the public privacy policy describes the delivery-record collection, retention period and rights (launch gate). The draft (`PRIVACY-POLICY.md`, `tools/seed-privacy-policy.php`, local page 5108) was updated on 2026-12-16 to cover stored orders, delivery verification, proof-of-delivery photos, the 7-year CLA retention period, Flowhub/driver/Authority sharing and export/erase behaviour; publish only after client sign-off.
5. Daily reports render as PDF via Dompdf because NV oOS Complete (Pro) is active on the production host (confirmed 2026-12-16), and fall back to HTML only if rendering fails, Pro's vendor tree is incomplete, or the PHP memory limit is below the conservative budget (48 MB + 1.6 MB per order — e.g. ~256 orders needs ~458 MB; 50 orders needs ~128 MB). On the first live report, confirm the reports screen shows a `.pdf` file and report meta records `format=pdf`; if it records `html`, check the NV oOS Pro vendor integrity notice and the host `memory_limit`/`WP_MAX_MEMORY_LIMIT` before proceeding. Spike data: 50 orders + 40 photos ≈ 84 MB / 3.8 s; 100 ≈ 140 MB / 9.5 s; 200 ≈ 254 MB / 30 s.

---

## 10. Rollback and incident flags

| Symptom / risk | Immediate control | Follow-up |
|---|---|---|
| Flowhub errors / duplicate risk | Set `kaya_orders_shadow_mode = 1` (records intent only, no live POS submission) or `kaya_orders_flowhub_enabled = 0`. Keep intake running if safe; or set `kaya_orders_enabled = 0` to fall back to email-only pickup request. | Check rows in `needs_review`/`failed`; reconcile before re-enabling; record incident. |
| Bad theme/plugin deploy | Use existing rollback process (previous theme/plugin package or git revert per deployment runbook); keep DB intact (tables are additive). | Re-run `tools/verify-orders.php -- --run` and a supervised intake/POD check on staging. |
| Report mis-sent / wrong recipient | Correct `kaya_cla_report_email` immediately; notify recipient/CLA contact; record incident; resend corrected report with reference to earlier message. | Verify recipient list and dry-run flag in staging before changes. |
| Driver token/link leak | Reassign order (revokes token) or mark order exception; token expires in 48 h; review access logs/evidence submissions. | Rotate/reissue token only to approved driver; incident note. |
| Credential exposure | Rotate immediately (§6), review logs for misuse, revoke old credential. | Post-incident review; confirm redaction in logs. |

---

## 11. Verification before and after changes

Run on local/staging (never production unless approved; harness refuses production non-local hosts):
- `wp --skip-plugins=woocommerce eval-file wp-content/themes/kaya/tools/verify-orders.php -- --run` → expect `passed: 32, failed: 0`; cleans up its test rows/files/options.
- `wp --skip-plugins=woocommerce eval-file wp-content/themes/kaya/tools/smoke-test-orders.php -- --run` → full SOP smoke (18 checks; creates a `KP-TEST-…` order; remove test artifacts after review using the cleanup procedure).
- Confirm DB tables return to 0 rows and flags restored (`enabled=0, shadow=1, flowhub=0` on local) after tests.
- Toolkit PHPUnit (CI/local MySQL): FlowHub suite + tools/scheduler/CLI/settings/postback tests.

---

## 12. Monthly ops sign-off

| Month | Backup verified | Restore drill | Purge dry-run reviewed | Integrity check OK | Driver licences reviewed | Notes / incidents |
|---|---|---|---|---|---|---|
| [YYYY-MM] | [ ] | [ ] | [ ] | [ ] | [ ] | |
