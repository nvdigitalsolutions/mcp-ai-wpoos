# Kaya Herb House — CLA Off-Site Delivery Submission Pack (Proposal 211 companion)

**Status:** Draft for discussion with the Cannabis Licensing Authority (CLA) — 2026-12-16
**Companion to:** [Proposal 211](./211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md) · [Research](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md) · [Implementation plan](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md)
**Scope:** Kaya Herb House off-site delivery workflow (website/e-commerce → retail POS → approved driver → proof of delivery → transaction close → daily report → 7-year retention).

> **Use note:** this pack is written to be shown or adapted for the Authority. Placeholders in square brackets must be completed by Kaya before submission. Confirm the current licence conditions and any CLA transport-licence / escort requirements with the Authority before live delivery operations.

---

## 1. Proposed procedure (7 steps)

| # | Step | What happens | System / record |
|---|---|---|---|
| 1 | **Order received** | Website/e-commerce order is received into the retail POS system (Flowhub Order Ahead) with a unique Kaya reference (`KP-…`). | Kaya Orders row (`received`) + Flowhub Order Ahead submission; event `created` in the order ledger. |
| 2 | **Customer verified** | Staff review the order, call the customer, confirm the delivery address and proof of address, and store the verification details in the POS/order record. | Verification fields (call confirmed, address confirmed, proof type/ref, ID checked, 18+ confirmed, recommendation/medical card type/ref/expiry), staff name and timestamp. |
| 3 | **Order prepared** | Products are prepared, exit labels are printed where applicable, and the exit bag is packed and sealed. | Preparation fields (pick list checked, exit labels printed + reference, seal/bag reference) and exit label record. |
| 4 | **Driver assigned** | Manager marks the order **Ready**, assigns an approved driver (PSRA-registered security officer from an approved provider) and confirms the order is ready for delivery. | Driver roster (name, phone, PSRA licence no., licence expiry, status); order dispatch record; single-use driver link (48 h, hashed token). |
| 5 | **Delivery completed** | Driver delivers to the confirmed address and submits proof of delivery (checklist + at least one delivery photo). | Tokenised driver POD page → private evidence store (re-encoded JPEG/PNG/WebP, SHA-256, size, MIME, optional GPS in metadata; EXIF stripped); order moves to `delivered`. |
| 6 | **Transaction closed** | Manager completes the transaction on the driver's return, reconciles payment, records the POS sale reference (where applicable) and emails the customer receipt. | Close fields (payment method/amount/reference, Flowhub sale reference), receipt email record, `closed` event + retention date (7 years). |
| 7 | **Daily reporting & storage** | At the end of each day a PDF summary of deliveries plus related delivery receipts is generated, stored and emailed to the Authority; all records are retained internally for 7 years. | Daily report record + stored report file (SHA-256) + email log; weekly integrity check; retention/legal hold controls. |

---

## 2. CLA legal requirement ↔ Kaya system / procedure mapping

| CLA requirement | Kaya system / procedure | Evidence the Authority can review |
|---|---|---|
| Order must be traceable and linked to the licensed retail system. | Website order enters Flowhub Order Ahead with a unique external reference; local order row and Flowhub order ID are linked; submission uses an idempotent outbox (no duplicate order on retry). | Kaya order reference, Flowhub order/sale IDs, event ledger (append-only hash chain), daily report row. |
| Customer identity and delivery address must be verified before delivery. | Staff call before dispatch; ID/age/recommendation check recorded; address confirmed and proof-of-address type/reference stored; the system blocks dispatch unless verification fields are complete. | Verification timestamp, staff actor, ID/18+ flags, proof type/reference, confirmed address, event ledger. |
| Order must be properly prepared, packaged and labelled where applicable. | Pick list checked; exit labels rendered with order/reference/product/quantity fields; bag seal reference recorded; dispatch guard requires preparation completion. | Preparation timestamp/actor, exit label reference, seal reference, label record. |
| Delivery must be controlled and assigned through an approved process. | Manager-controlled **Ready** step requires an active driver with a valid PSRA licence; driver token is bound to the order, expires in 48 h and is revoked on reassignment; tokenised POD page is noindex/no-store. | Driver roster + PSRA licence expiry, assignment/reassignment events, token minted/revoked events. |
| Completed delivery must have proof of delivery. | Driver submits checklist (ID verified, recipient 18+, address match, delivery confirmed) and 1–5 photos; image is validated, GPS read (if present), re-encoded to strip EXIF, stored privately with SHA-256; delivery only records `delivered` after evidence is stored. | Private evidence rows (file, MIME, bytes, SHA-256, captured time/actor), POD checklist summary, `pod_submitted` event. |
| Final transaction and receipt records must be maintained. | Manager records payment method/amount/reference and closes the order; receipt is emailed to the customer; closed order is immutable and receives a retention date. | Closed order fields, receipt message/time, `closed` event, daily report receipt pages. |
| Daily delivery records must be available for review and retained for 7 years. | Daily report package is generated per report date, stored with SHA-256, emailed to configured Authority recipients (dry-run until recipient confirmed); orders/reports/evidence retained 7 years with legal hold; purge is CLI-only, dry-run by default. | Report file + SHA-256 + send log, retention-until dates, integrity check results, backup/restore record. |

---

## 3. Driver / approved personnel controls

- **Approved drivers:** PSRA-registered security officers, selected and approved by Kaya (currently proposed providers include [Loren Hardware & Blaine Rose — confirm company names, contacts and PSRA registration evidence before submission]). Each driver record stores name, phone, PSRA licence number, licence expiry and status.
- **Validity gate:** a driver is assignable only when `status = active` and `licence_expiry >= today`. Expired, suspended or inactive drivers are blocked automatically and should be reviewed weekly.
- **Manager-controlled dispatch:** only a user with the dispatch capability can mark Ready and assign/reassign a driver. Reassignment revokes the previous driver token.
- **Driver link:** single-use bearer link with 64-hex token, stored hashed, 48 h expiry, submission cap, rate limit, no-store/noindex headers, and no login requirement for the driver.
- **Training (before go-live):** identity/age/medical recommendation checks; address/proof-of-address verification; package seal and exit label handling; chain of custody; POD photo capture and checklist; escalation for refused/incomplete deliveries; privacy and no-photo-retention-on-personal-devices rule if applicable.
- **Open compliance question for CLA:** confirm whether off-site delivery by approved PSRA-registered security officers requires a separate CLA transport licence, authorised escort, vehicle/seal requirements or route documentation under the current licence (CLA publishes general transportation requirements, including post-licence transport controls). The proposed process does not assume an answer; Kaya should confirm in writing before launch.

---

## 4. Records, retention and privacy

| Record | Where held | Retention |
|---|---|---|
| Order rows (identity, address, items, status history, payment, Flowhub references) | Kaya Orders database table (`wp_kaya_orders`) | 7 years from terminal status (`retention_until`); open orders never purged. |
| Event ledger (hash-chained, append-only) | `wp_kaya_order_events` | 7 years; verified weekly by integrity check. |
| POD photos / signatures | Private directory `wp-content/kaya-orders-private/` (deny rules, authenticated streaming) | 7 years; hashes in evidence table; files purged only via expired-retention process. |
| Driver roster & PSRA licence records | `wp_kaya_order_drivers` | Retained while active + audit period; licence expiry reviewed monthly. |
| Daily reports | `wp_kaya_order_reports` + private report file | 7 years. |
| Email/receipt/report send logs | Order/report metadata (`message_id`, attempts, last error) | 7 years with the record. |
| Backups | [SiteGround/off-site backup location — confirm] | Cover DB + `kaya-orders-private`; monthly restore verification. |

- **Legal hold:** setting `legal_hold = 1` on an order blocks purge unconditionally.
- **Purge:** CLI-only, dry-run by default, selects only expired terminal rows with no legal hold; never runs automatically on open orders.
- **Privacy (Jamaica Data Protection Act, 2020):** collect only fields required for the delivery/CLA record; restrict access by capability; hash IPs; log only redacted metadata; WordPress export returns order/evidence metadata (private files not downloadable through the export); erasure anonymises customer identity fields but retains the compliance record and evidence hashes for the 7-year period. Privacy policy must state the delivery-record retention period.
- **Tamper evidence:** each order's events are hash-chained; evidence files and report files are SHA-256 hashed; a weekly integrity job checks chains and hashes and alerts on mismatch.

---

## 5. Daily report package — proposed contents

The system generates one report per report date (site time, Jamaica) containing:

1. **Cover / summary** — date, house, licence reference [insert], generated timestamp, report file hash, total deliveries, closed count, exceptions/cancellations.
2. **Delivery register** — reference, order type, timestamps (received → verified → prepared → ready → dispatched → delivered → closed), order status.
3. **Per-delivery receipt pages** — customer name/contact (as required by the Authority), delivery address, verification checks (ID/18+, recommendation/medical card reference only — no unnecessary medical detail), items/SKU/quantity/exit label reference, driver name + PSRA licence number, payment method/amount, Flowhub sale reference (if linked), POD checklist result and delivery photo thumbnail(s) or hash list.
4. **Exception list** — cancellations, unable-to-verify/unable-to-complete, retained records, legal holds.
5. **Retention statement** — "Retained internally for seven years; report SHA-256 recorded; stored in private directory with authenticated access."

**Format note:** the module renders the report as PDF via Dompdf (`Dompdf\Dompdf`, loaded through the NV oOS Complete/Pro vendor autoloader; Complete is active on the production host, confirmed 2026-12-16) using the `kaya_order_report_pdf_bytes` filter, and falls back automatically to HTML when no renderer is available or rendering fails. Rendering runs with remote access, PHP and JavaScript disabled; proof-of-delivery thumbnails are re-encoded JPEG data URIs (inline JPEG embedding does not require the GD extension). Before rendering, the report raises the admin memory limit when available and compares the PHP limit with a conservative budget (48 MB + 1.6 MB per order); if the limit is lower it keeps the HTML report instead of risking an out-of-memory fatal. Each stored report file (PDF or HTML) is SHA-256 hashed. The Authority's preferred format (PDF page size/layout, whether photo thumbnails are required, recipient address, submission time) is an open question listed below.

---

## 6. Roles and operating controls

| Role | Responsibilities |
|---|---|
| Manager / licence holder | Assigns drivers, approves readiness, closes transactions, reconciles payment, reviews reports, manages legal holds, approves credential changes. |
| Retail staff / verifier | Confirms customer identity, recommendation/medical card, address/proof of address; records verification; prepares order, labels and seal. |
| Approved driver (PSRA-registered security officer) | Collects sealed order, confirms departure, delivers to confirmed address, completes POD checklist/photo, reports exceptions. |
| System administrator | Maintains flags, backups, integrity checks, credential rotation and access control; does not alter order/evidence records outside the audited workflow. |

---

## 7. Questions to confirm with the Authority

1. Preferred daily report format, file naming, delivery time and recipient email(s); whether individual delivery receipts should be separate PDFs or combined pages.
2. Whether transport must be performed under a separate CLA transport licence/escort arrangement and what vehicle/seal/route documentation must accompany each run.
3. Whether delivery photo thumbnails or only hashes should be included in the daily report (privacy vs evidence needs).
4. Required exit-label fields / template for off-site delivery bags.
5. Any additional fields for driver/vehicle identity or approved security company details.
6. Acceptable retention/backup evidence and whether the Authority wants periodic integrity/backup attestations.

---

## 8. Implementation status and validation (for internal reference)

- Kaya Orders module built end-to-end in the `kaya-theme`: five tables, guarded state machine, append-only hash-chained events, pickup/delivery intake, verification/preparation/ready gates, PSRA driver roster, tokenised POD page with private evidence store, exit labels, receipts, daily reports, retention/legal hold/purge, privacy exporter/eraser, admin workspace, settings, abilities, caching/noindex guards.
- Flowhub Order Ahead toolkit built behind flags: idempotent outbox, OAuth2/Auth0 client credentials, proxy-aware transport, Orders v1 reads/customer sync, postback receiver, tools, WP-CLI, scheduler, admin settings; live submission remains gated on Flowhub OAuth2/Auth0 credentials (G1b). Shadow mode is the default.
- Daily report rendering: Dompdf PDF generation is wired through `kaya_order_report_pdf_bytes` with a memory guard and safe HTML fallback; standalone render tests produced a valid `%PDF` with an inline JPEG data URI on PHP 8.3 without GD. Scale spike (PHP 8.3, no GD): 50 orders + 40 photos = 84 MB / 3.8 s / 150 KB PDF; 100 orders = 140 MB / 9.5 s / 264 KB; 200 orders = 254 MB / 30 s / 492 KB (200 orders OOM at 128 MB). The guard falls back to HTML when the PHP limit is below the estimate (verified at 64 MB/50 orders; `%PDF` at 512 MB/1 order). The local theme container (no Pro plugin) exercises the fallback path (format recorded as `html`). On production, NV oOS Complete is active (confirmed 2026-12-16), so the PDF path is expected; confirm the first generated report records `format=pdf`, produces a `.pdf` file, and check the host memory limit if it falls back.
- Privacy policy: `PRIVACY-POLICY.md`, `tools/seed-privacy-policy.php` and local draft page 5108 updated on 2026-12-16 to describe stored order/delivery records, verification and proof-of-delivery data, the 7-year CLA retention period, Flowhub/driver/Authority sharing, and export/erase behaviour.
- Repeatable local verification harness: `tools/verify-orders.php -- --run` (35 checks covering settings sanitisation, encryption, driver licence validity, delivery intake validation + persistence, evidence/stream headers, daily report generation/dry-run send, PDF renderer registration, stored-format consistency and memory estimate scaling, retention purge, privacy export/erase, admin screen rendering; self-cleaning) — local run passed 35/35. Existing full SOP smoke test: `tools/smoke-test-orders.php -- --run` (18 checks).
- Credential-gated remaining items: live Flowhub Order Ahead order creation/status/reconcile; final CLA report/exit-label format; legacy Flowhub key rotation; MCP read-only discovery (see [MCP discovery prep](./211-flowhub-mcp-discovery-prep.md)).

---

## 9. Sources

- Cannabis Licensing Authority (Jamaica) — *Post Licence – General Transportation Requirements*: https://www.cla.org.jm/post-licence-general-transportation-requirements/ (and *Licence Information*: https://www.cla.org.jm/licence-information/).
- Private Security Regulation Authority (Jamaica) — *Requirements for Registration/Licences of Security Officers*: https://www.psra.gov.jm/home/Reqguard (requirements include Form 2, ID, photo, fingerprint/criminal records check, references and PSRA interview).
- Jamaica Data Protection Act, 2020 — https://www.mset.gov.jm/wp-content/uploads/2022/04/The-Data-Protection-Act-2020-No.-7.pdf
- JIS — *Qualified Customers Can Purchase Medical Marijuana Online* (19 May 2020): https://jis.gov.jm/qualified-customers-can-purchase-medical-marijuana-online/
- Flowhub developer portal — https://flowhub.stoplight.io/docs/public-developer-portal (Order Ahead / Orders v1 contracts).
- OWASP File Upload / SSRF / Secrets Management cheat sheets — https://cheatsheetseries.owasp.org/
- Additional record-keeping and data-integrity references are listed in [Proposal 211 research §6](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md#6-sources).
