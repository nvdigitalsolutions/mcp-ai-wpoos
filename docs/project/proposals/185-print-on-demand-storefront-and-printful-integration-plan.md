# Proposal 185 — Print-on-demand storefronts and the Printful integration plan

- **Status:** Accepted in part. Phase 1 (client hardening + verification script) and Phase 3
  (webhook receiver) shipped 2026-12-04. Phase 0 remains blocked on an owner action
  (token reissue); Phase 2 has tooling shipped and live steps pending.
- **Scope:** Dapper Jamaican (`dapperjamaican.com`, Cloudways app `3853318`), with the
  reusable parts targeted at the NV oOS Astro Velocity storefront
  (`examples/nvoos-astro-velocity`) and Astro Forge.
- **Depends on:** Proposal 181 (Astro components and dependency vetting, §6.9 ecommerce
  commitments), Proposal 164 (Printful client defects), Proposal 092/104/106 (commerce
  contract, SSR PDP, variants).
- **Supersedes:** the "shipping-rates only" reading of the Dapper audit — see §2.1.

---

## 1. Goal

Sell print-on-demand apparel and accessories on WordPress/WooCommerce without building
a second fulfilment engine, and make the NV oOS Astro storefront good at POD **before**
the catalog needs it (Dapper Jamaican now, ecommerce generally next).

Two systems, one writer each:

| Concern | System of record | Who writes |
|---|---|---|
| Product/variant catalog, price, copy | WooCommerce | Store owner / import |
| Payment, tax, order status shown to the shopper | WooCommerce | WooCommerce + payment gateway |
| Production, fulfilment, shipping label, tracking | Printful | The Printful WooCommerce plugin |
| AI-assisted catalog/mockup/statistics work | Printful REST API (via NV oOS) | NV oOS Pro tool — **read/automation only** |
| Storefront rendering | Astro (Velocity) | Read-only against `nvoos-commerce/v1` |

**Invariant:** exactly one process creates a Printful order for a WooCommerce order.
That process is the official plugin. The NV oOS tool never auto-creates an order for a
product the plugin already syncs.

---

## 2. Findings that drive the plan

### 2.1 The installed plugin is the official full integration

Dapper Jamaican runs `printful-shipping-for-woocommerce` **2.2.12**. Checked against the
WordPress.org API on 2026-12-04: that slug is **"Printful Integration for WooCommerce"**
by *printful*, 2.2.12 is the current release (2026-01-14), and the plugin's own
description states that WooCommerce orders are automatically imported to Printful and
fulfilled under the merchant's brand.

So the earlier audit framing ("shipping rates only, no order sync") was wrong about the
plugin. The observed facts are still correct and are explained by two other causes:

- **0 orders exist** (0 legacy, 0 HPOS), so no order could ever have been imported.
- **The stored private token is dead** — `GET https://api.printful.com/stores` with the
  saved `printful_oauth_key` returned **HTTP 401**.

**Consequence:** do not install a second Printful plugin and do not replace this one. Fix
the token, define shipping zones, and let the existing integration do fulfilment.

### 2.2 The catalog is POD-shaped already

| Item | Value |
|---|---|
| Published products | 21, **all variable** |
| Variations | **1,019**, every one with a `_sku` |
| Variation meta | Social Rabbit keys (`fb_product_item_id`, `fb_color`, `fb_size`) |
| Printful meta | **none** (`%printful%` matches 0 rows) |
| Currency | USD |
| Shipping zones | **none defined** |
| Stack | WP 7.1.5, WooCommerce 11.3.1, HPOS **off**, Stripe 11.2.0 |
| Theme | `dapper_jamaican` (Elementor 4.4.2 + Pro, Kadence Woo suite bits) |

The variation count is why this proposal spends as much space on structured data and
image payload as on API plumbing: a 1,019-variation catalog is where a storefront
either earns variant-level search eligibility or ships a megabyte of JSON.

### 2.3 The token is an owner action, not an automation

Printful private tokens cannot be refreshed programmatically. The token must be reissued
in the Printful Developer Portal and pasted back into the plugin (and into the NV oOS
Remote Sites connection if that is used).

> **BLOCKER (Phase 0):** until this is done, every live Printful call from the site or
> from NV oOS returns 401. Nothing in Phases 2–4 can be verified against the live store
> before it.

---

## 3. Industry standards applied

Each item below changed a decision in this plan, not just a document.

### 3.1 Variant structured data — `ProductGroup`, not `Product.offers[]`

Google's documented shape for a single-page variant selector is a `ProductGroup` with
`productGroupID`, `variesBy` and `hasVariant` (nested variant `Product`s with their own
`Offer`), plus one canonical URL for the group. The docs also require each variant to be
preselectable by a distinct URL and recommend `Product` markup in the initial HTML.

Applied: `jsonLdFor()` now routes variable products to `productGroupJsonLd()`. It emits:

- `ProductGroup` with `productGroupID` = the Woo product id, `variesBy` limited to the
  six terms Google accepts (`color`, `size`, `suggestedGender`, `suggestedAge`,
  `material`, `pattern`), and one nested `Product` per variation.
- Variant `Product`s carrying `sku`, the identifying `color`/`size`/… property, an
  `additionalProperty` for anything Google has no term for (e.g. `Fit`), and a single
  `Offer` with `price`, `priceCurrency`, availability and `?variant=<id>`.
- A payload cap of 512 variants per product as a hardening guard.

Source: <https://developers.google.com/search/docs/appearance/structured-data/product-variants>
(last updated 2026-09-08).

### 3.2 Availability — `stock: null` is "in stock", not "sold out"

`WooProductSource::transform_variants()` emits `stock: null` when WooCommerce is not
managing stock for a variation. That is the normal POD case. The previous
`( stock ?? 0 ) > 0` test therefore marked **every untracked POD variant `OutOfStock`**
in structured data. Fixed to treat `null` as `InStock`; `0` remains `OutOfStock`.

### 3.3 Responsive product imagery — `srcset`/`sizes`, not a second gallery block

POD catalogs are image-heavy and often render 3–8 mockups per PDP. The server-rendered
`gallery` block now accepts optional per-item `srcset`/`sizes`:

- every candidate URL is re-validated with the same root-relative/https rule as `src`
  (one unsafe candidate is dropped, not the whole set);
- descriptors must be `NNw` or `N.Nx`;
- `sizes` is refused if it contains markup delimiters or quotes;
- when a `srcset` is present without a `sizes` hint, the block derives one from the
  column count so the browser does not assume `100vw`.

No second gallery component was added (Proposal 181 §6.9 commitment).

### 3.4 Size guides — a real table, always visible

Apparel PDPs need measurements with explicit units. A unit toggle needs script, and this
storefront is zero-JS by default; a `<details>` disclosure would hide the table from
print and deprioritise it for search. The new `sizeGuide` block therefore renders an
always-visible `<table>` with scoped headers, a screen-reader `<caption>`, and row labels
that carry the unit (`Chest (cm)`).

The spec normalizer forces the table rectangular (short rows are padded, long rows
truncated) because a ragged table silently associates a cell with the wrong size.

### 3.5 POD fulfilment contract (verified against Printful docs, 2026-12-04)

| Rule | Consequence in this plan |
|---|---|
| 120 req/min per account; 30/min unauthenticated catalog; 2–10/min mockup tasks; 10/min sync-product writes | Client limiter is now per **connection** at 120/min, not per user at 30/min |
| Private tokens expire and cannot be refreshed | Token reissue is a documented owner runbook, not a retry |
| `external_id` makes order creation idempotent (≤ 32 chars) | Any NV oOS-created order uses an `nvoos-` prefixed id |
| Order lifecycle `draft → inreview → pending → … → fulfilled` | Status mapping is defined before the webhook receiver is written |
| Ecommerce Sync API cannot create WooCommerce products (import only) | Catalog creation stays in Printful/Design Maker; Woo holds the catalog |
| Mockup URLs expire in 72 h | Mockups must be downloaded server-side and re-hosted |
| Tax-rate endpoint removed Sept 2025 | Never ask Printful for tax; Woo tax tables only |
| One webhook URL per store; retries at 1/4/16/64/256/1024 min; must answer 2xx | Receiver must be idempotent and fast; register it once per store |
| `Retry-After` / `X-RateLimit-*` are authoritative | Client surfaces `retry_after` on 429 |

---

## 4. Phase 0 — unblock (owner)

1. Reissue the Printful private token in the Developer Portal and paste it into
   **WooCommerce → Printful → Settings** on Dapper Jamaican.
2. Verify: `GET /stores` returns 200 and the expected store id.
3. Create WooCommerce **shipping zones** (none exist). A POD store with no zones cannot
   quote shipping, even with live rates enabled.
4. Decide the fulfilment switch: once the token is valid, the official plugin imports
   orders automatically. Confirm that is wanted before the first real order.

Definition of done: `bin/printful-verify.php` (Phase 1) prints a green summary.

---

## 5. Phase 1 — client hardening (shipped)

Four defects from Proposal 164 are fixed in
`includes/class-wp-mcp-ai-printful-client.php` and the Pro tool:

| Defect | Fix |
|---|---|
| GET cache key `md5( url )` ignored token and store — one connection could read another's cached payload | Key now `md5( url \| store_id \| sha256(token)[0:16] )` under a `v2` namespace |
| Paging branch was unreachable and would `TypeError` on an object | `json_decode(…, true)` guarantees arrays; the dead branch is gone |
| `$arguments['product_id']` / `variant_id` unguarded | `?? 0` |
| Rate limiter keyed per WordPress **user** at 30/min | Keyed per **connection** at `RATE_LIMIT_PER_MINUTE = 120`; the legacy `wp_mcp_ai_pro_printful_rate_limit` filter still applies, and `wp_mcp_ai_printful_rate_limit` tunes per connection |

Also added: `Retry-After` surfaced on 429 as `retry_after`, and a `CACHE_TTL` constant.

Tests: `tests/test-printful-client.php` (5 tests, 19 assertions) — credential-scoped
cache keys, no cross-connection cache bleed, paging wrapping, per-connection limit, and
the filter opt-out.

Still to do in this phase: `bin/printful-verify.php` is now **shipped**. It is a
read-only WP-CLI script (`wp eval-file bin/printful-verify.php [-- --connection=<id>]`)
that checks, in order: the client class loads; the official Printful plugin is active;
a Printful Remote Sites connection exists; the token is present (redacted);
`GET /stores` answers and the configured store id appears in it; `GET /webhooks` is
configured; `GET /orders` proves the order scope; `GET /sync/products` proves the
catalog link; WooCommerce has at least one shipping zone; published SKUs are unique;
and every variation has a SKU. It exits `1` on any FAIL and never writes.

The script also corrected a real endpoint defect: `get_sync_products()` used
`store/products`, which belongs to the Products API for native/manual stores. A
WooCommerce-connected store is served by the Ecommerce Sync API at `sync/products`, so
the client now takes `platform => 'ecommerce'` and both `get_sync_products()` and
`get_sync_product()` switch endpoints explicitly (the tool exposes this as
`sync_source`).

---

## 6. Phase 2 — catalog integrity

1. **Variant ↔ Printful mapping.** The sync API matches on SKU. All 1,019 variations
   have one, which is the prerequisite. The duplicate-SKU and missing-SKU checks now run
   in `bin/printful-verify.php`, so the audit is one command rather than an ad-hoc SQL
   session.
2. **Mockup pipeline.** Shipped as the `download_mockups` action — see §7a. Operators
   no longer have to race the 72-hour URL expiry by hand.
3. **Size guides per product type.** `get_size_guide` (new action) returns Printful's
   `measure_yourself` / `product_measure` / `international` tables, which map directly
   onto the `sizeGuide` block shipped in the Astro storefront (§8).
4. **Shipping zones + live rates.** Zones first, then enable Printful live rates for the
   zones they cover, then confirm the cart quotes before Stripe is reachable — a POD
   store that cannot quote shipping loses the sale at checkout. The verify script fails
   when no zone exists.

---

## 7. Phase 3 — events (shipped, pending a live delivery)

`includes/class-wp-mcp-ai-printful-webhook.php` registers
`POST /wp-json/mcp-ai/v1/printful/webhook`.

- **Auth:** Printful webhooks are not signed and a store may register only one URL, so
  the URL carries a 48-character random secret stored in the
  `wp_mcp_ai_printful_webhook_secret` option (created lazily), compared with
  `hash_equals()`. A wrong or missing token is `403`.
- **Abuse limits:** 120 deliveries per IP per minute (filterable), a 256 KB body cap, and
  a 400 for a payload without a `type`.
- **Idempotency:** the key is `type | created | store | object id` and is held in a
  day-long transient. `retries` is deliberately excluded — Printful increments it on
  every redelivery, so including it would defeat deduplication. A duplicate is answered
  `200 {duplicate:true}` without re-applying.
- **Fast 2xx:** the event is queued (Action Scheduler when present, WP-Cron otherwise)
  and the handler returns immediately. Printful retries at 1, 4, 16, 64, 256 and 1024
  minutes, so this only has to survive one request.
- **Applied events:** `package_shipped` writes `_printful_shipments` (keyed by shipment
  id), `_printful_tracking_number`, `_printful_tracking_url`, `_printful_carrier` and an
  order note; it does **not** complete the order by default, because one order can ship
  in several packages (`wp_mcp_ai_printful_auto_complete` opts in). `package_returned`,
  `order_failed`, `order_canceled`, `order_refunded`, `order_put_hold(_approval)` and
  `order_remove_hold` add a reason-bearing order note. `stock_updated` invalidates the
  matching Woo product caches (matched on `_printful_product_id`) and is otherwise
  forwarded.
- **Order resolution:** `external_id` as the Woo order id first, then the
  `_printful_order_id` meta. An event that resolves to no order is a no-op, never a fatal.
- **Forwarding:** every verified event fires `wp_mcp_ai_printful_webhook( $type, $data )`
  so site code can extend behaviour without patching the receiver.
- **Registration:** the `printful` tool's `register_webhook` action defaults to this
  receiver's URL (with its secret) and only forwards the documented event types;
  `get_webhooks` reads the current configuration and `unregister_webhook` removes it.

Not yet verified against a live delivery: Printful's Webhook Simulator is the next step
once the token exists. The receiver's own contract is covered by
`tests/test-printful-webhook.php` (8 tests).

## 7a. Phase 3a — mockup durability (shipped)

`create_mockup_task` / `get_mockup_task` return URLs that expire after 72 hours. The
`download_mockups` action now copies a completed task's images into the media library:
it refuses an unfinished task with `409 task_status`, accepts at most 20 images, allows
only Printful-hosted `https` URLs (exact hosts plus `*.printful.com` / `*.printful.dev`),
names the file from the URL (or a hash), attaches it to an optional product, tags it with
`_printful_mockup` / `_printful_mockup_task`, and only sets the product image when the
product has none and `set_featured` is true. Skipped URLs are returned, not silently
dropped. Covered by `tests/test-printful-tool-helpers.php`.

---

## 8. Phase 4 — storefront surfaces

### Shipped

- `gallery` — optional `srcset`/`sizes` per item (§3.3).
- `sizeGuide` — new Portable Text block, `data-section="size-guide"`, projected to a
  table in the PDF report (§3.4).
- `ProductGroup` JSON-LD for variable products (§3.1).
- `stock: null` availability fix (§3.2).
- Component gallery page and e2e vocabulary updated; axe-clean.

### Remaining

1. **Variant-level images in `hasVariant`.** The contract exposes one image per variant;
   emit it when present (already done) and add `image` to the group for the shared set.
2. **`ProductGroup` performance check** on the real Dapper payload: measure the head size
   for the largest product (≈ 48 variants) before enabling the cap in production.
3. **A shipping-estimate surface** on the PDP is *not* planned: Printful rates need a
   destination and a cart, so the honest place is the cart/checkout, not the PDP.
4. **Forge parity.** `size-guide` is intentionally velocity-only until the forge can
   rebuild a size-chart band from a source design; the parity gate now encodes that.

---

## 9. Ecommerce readiness for the next sites

Dapper Jamaican is the first of three forged sites; ecommerce is the next major track.
The reusable checklist:

- [ ] Commerce contract namespace and pagination envelope (`nvoos-commerce/v1`).
- [ ] Money as minor units at the edge, formatted once (`lib/commerce/money.ts`).
- [ ] Variant JSON-LD (`ProductGroup`) before launch — retrofitting SEO after indexing
      is a re-crawl, not a deploy.
- [ ] Gallery images carry `srcset`/`sizes`; mockups are re-hosted, never hot-linked.
- [ ] Size guide authored per product type, not built into the theme.
- [ ] One fulfilment writer per order, with an idempotency key.
- [ ] Webhook receiver before the first campaign, not after the first chargeback.

For Dapper Jamaican specifically, the remaining WordPress-side checklist is Phase 0 +
Phase 2; the Astro side is already ahead of the WordPress side.

---

## 10. Security and operational invariants

1. Printful tokens are stored encrypted (Remote Sites) and never rendered back to a form.
2. A cached GET response is scoped to the credentials that produced it.
3. A webhook URL carries a secret and is compared in constant time.
4. Mockup URLs are treated as expiring data, not assets.
5. The storefront never writes to Printful. The plugin is the only fulfilment writer.
6. Application-level rate limiting never exceeds the provider's documented budget.

---

## 11. Validation (this session)

| Gate | Result |
|---|---|
| `astro check` | 0 errors, 266 files |
| `vitest run tests/unit` | 52 files, **516 tests** passed |
| `playwright test component-library` | **10 passed** (axe gate incl. the new block) |
| `node bin/check-astro-app-parity.mjs` | clean |
| `npm run build:fixtures` | built |
| ESLint (changed files) | clean |
| `php -l`, phpcs (changed PHP) | clean |
| PHPUnit `tests/test-printful-client.php` | 5 passed, 19 assertions |
| PHPUnit `tests/test-printful-webhook.php` | 8 passed (secret, idempotency, tracking, forwarding) |
| PHPUnit `tests/test-printful-tool-helpers.php` | 9 passed (allowlist, payloads, preconditions) |
| `bin/printful-verify.php` | `php -l` + phpcs clean (read-only; live run blocked on Phase 0) |
| Astro unit suite | 52 files, 518 tests (incl. the 48 KB ProductGroup budget gate and the 512-variant cap) |

---

## 12. Open decisions for the owner

1. **Token reissue** (Phase 0) — required before anything live.
2. **Fulfilment writer.** Confirm the official plugin owns order import, and NV oOS is
   read/automation only. (Recommended.)
3. **Mockup storage.** Woo media library vs the Astro media proxy. Recommendation: Woo
   media library, because it survives a storefront change.
4. **Shipping zones.** Who defines them (Dapper's zones are unknown to us) and whether
   live Printful rates or flat rates are the default.
5. **Webhook hosting.** Resolved for NV oOS sites: the plugin ships its own receiver.
   A site without NV oOS must point Printful at an external endpoint instead.

---

## 13. References

- Proposal 181 — Astro components and dependency vetting research (§6.9 ecommerce).
- Proposal 164 — Printful client defect register.
- Proposal 092 / 104 / 106 — commerce contract, SSR PDP, variant contract.
- Google Search Central — *Product variant structured data* (2026-09-08).
- Printful Developer Docs — rate limiting, orders, mockups, webhooks, ecommerce sync.
- WordPress.org plugin API — `printful-shipping-for-woocommerce` 2.2.12 (2026-12-04).
