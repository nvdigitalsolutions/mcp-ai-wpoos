# Changelog — NV oOS Astro Bridge (nvoos-astro-bridge)

## 1.3.2 — 2026-12-07

### Added

- Checkout items now carry the selected variation as `variant` (a display
  string, e.g. `Ink / L`) and `attributes` (`{ name, value }[]`). The Store
  API's `variation` was previously dropped, so two variants of one product
  rendered as two identical review lines. Both fields are optional — a
  storefront built against 1.3.1 keeps working and simply omits the label.

## 1.3.1 — 2026-12-07

### Fixed

- **WooCommerce 11.x Store API compatibility** for the embedded cart/checkout path. The client requests `/wc/store/v1` (not the `/wp-json`-prefixed form), bootstraps the cart with `GET /cart` (Woo 11 no longer accepts the old POST), and sends the Cart-Token and Store API nonce. `rest_do_request()` does not populate `$_SERVER['HTTP_CART_TOKEN']`, so the request layer sets and restores the server values around the internal dispatch.
- **Money is converted from minor units.** Store API price fields are minor-unit strings; the cart and checkout mappers now divide by `10^currency_minor_unit`, so a `2250` item renders as `22.50` rather than `2250.00`.
- **`totalItems` counts quantity**, not the subtotal.
- **Variation resolution prefers `variantId`** over display-label attributes, with a `wc_get_product()` + `WC_Product_Variation` fallback for a stale id.

### Changed

- Cart mutations accept and forward the Store API nonce, minted once per sync.

## 1.3.0 — 2026-11-29

### Security

- **Forwarding headers are no longer trusted blindly** (Proposal 171, finding F-1). The per-IP rate limit could be defeated by rotating `X-Nvoos-Client-IP` or `X-Forwarded-For` on every request, and the same headers could pin the limit onto a third party's address — so the limiter was advisory whenever Cloudflare Turnstile was disabled. Forwarding headers are now honoured **only** when the direct peer (`REMOTE_ADDR`) is a configured trusted proxy.
- The trusted list is the new **Trusted proxies** setting (one IP or CIDR range per line) plus the additive `nvoos_astro_bridge_trusted_proxies` filter. Invalid entries are reported and rejected, never stored or matched.
- Multiple `X-Forwarded-For` headers are read as one ordered list (per the header's parsing rules), the chain is walked right-to-left skipping trusted proxies, and a malformed hop falls back to the peer rather than trusting an earlier value.
- **Cross-site initiators are rejected** (finding F-6): a `Sec-Fetch-Site: cross-site` request fails the origin gate. Fetch Metadata is browser-set and page script cannot forge it; a missing value is not a pass, because the Origin/Referer allowlist still runs.

### Added

- **Retry signalling** (finding F-5): a `429` now carries `Retry-After` (delay-seconds) plus the IETF `RateLimit` / `RateLimit-Policy` fields, so a client can pace itself instead of guessing. The stored rate state gains a reset timestamp; a bare integer written by 1.2.x is still understood, so an upgrade mid-window does not disable the control.
- **Unified audit hook** (finding F-4): `nvoos_bridge_form_submission` fires with `( status, form, origin, ip, context )`, where `context` names the product, the submission id, the captcha state and whether the call is an idempotent replay. The existing `nvoos_astro_bridge_form_submission` keeps its original signature (its fourth argument is still the submission id) and still fires.

### Upgrade note

Sites behind a reverse proxy (including the managed storefront) **must** list the proxy address or range under **Astro Bridge → Settings → Trusted proxies**. With an empty list every request keys on the proxy's own address, so all visitors share one bucket (5 submissions per 10 minutes) — the safe failure mode, but not the intended one for a proxied site. Unproxied sites need no change.

## 1.2.0 — 2026-11-29

### Added

- **Form submissions in the WordPress CMS** (Proposal 138 bridge mode): the storefront can hand public form delivery to the bridge instead of the provider API. One public route — `POST /nvoos-commerce/v1/forms/submit` (plus the `funiq/v1` alias) — runs the origin allowlist, per-IP rate limit, honeypot + timestamp ladder, optional Cloudflare Turnstile (action `nvoos_astro_form` + hostname pinned to the submitting origin), and server-side sanitization, then stores one private `nvoos_submission` entry. The entry is readable under **Astro CMS → Form Submissions** with list columns (form, email, source page) and a read-only details meta box; it is never exposed through wp/v2. The optional notification email uses `wp_mail` with a visitor `Reply-To`, and `nvoos_astro_bridge_form_submission` is the audit seam.
- **Idempotent retries**: a provided `idempotency_key` resolves to the existing submission, so a double-click or a retried proxy request cannot duplicate the record.
- **Settings** (Astro Bridge → Settings): enable/disable submissions, origin allowlist (empty falls back to the public site origin), notification email, and the optional Turnstile provider/site key/secret.
- **No-JS floor**: a form-encoded POST redirects (302) back to the allowlisted `_redirect` with `?sent=1` / `?error=1`; an open-redirect guard rejects off-allowlist targets.

### Security

- The endpoint is public by design (anonymous visitors submit forms); the origin allowlist is a CSRF gate, never authorization. Stored submissions are private, and the client IP is stored only as a salted hash. A submitted field can never re-target storage: reserved routing/spam keys are stripped from the fields.

## 1.1.3 — 2026-11-04

### Added

- **Native→Woo catalog migration** (Proposal 112, owner direction: the Woo-owned catalog): `NativeCatalogMigrator` migrates every `funiq_product` into a WooCommerce product via WC CRUD — SKU-keyed (`NV-<id>`) idempotent upserts, price/oldPrice mapping, dimensions, featured, shared-media image/gallery ids, native Category→`product_cat` (Brand/Color follow the `WooTaxonomy` mapping, terms created on demand), draft fidelity, and the promotion linkage carried as `_nvoos_bridge_promotion_id` meta. Batches wrap `wp_defer_term_counting` + `wp_suspend_cache_invalidation` (Woo bulk-save practice); an Action Scheduler cursor sweep records counters/status in `nvoos_bridge_migration_state`.
- **WP-CLI surface** (`wp nvoos-astro-bridge migrate-native`, `migration-status`): dry-run by default (VIP/WP-CLI best practice), `--run` executes with a confirm for large catalogs, `--limit`/`--offset` for cursor runs.
- **Settings page controls**: a Catalog migration panel with dry-run (report rendered inline, no writes) and background-run buttons, plus native/migrated counts and sweep status in the System status panel.
- **Woo write-path parity**: `promotionId`/`promotion` write-through on the woo source and the transformer reads the carried promotion back into the contract doc (shared `PromotionRef` helper).

## 1.1.2 — 2026-11-04

### Fixed

- **Embedded checkout fatal on a failed cart bootstrap**: `CheckoutController` destructured `resolve_token()` into `list()` before checking for a `WP_Error`, so a failed Store API cart bootstrap crashed with `Cannot use object of type WP_Error as array` (production incident 2026-11-04) and the raw "critical error" HTML leaked through the BFF. All five checkout routes now capture-and-check first and return a clean typed 502.
- **Cart bootstrap 502 on Cloudways**: the Store API client looped back to the site's public URL over HTTPS; the platform WAF (Imunify360 / anti-bot) intercepted the server-side POST and answered without the `Cart-Token` header, so guest carts could never bootstrap. The client now dispatches the Store API in-process through Woo's REST server (`rest_do_request`) — no network hop, nothing to intercept.

## 1.1.1 — 2026-11-04

### Added

- **Embedded checkout proxy** (Proposal 110 Phase A): five `nvoos-commerce/v1` routes — `GET /checkout` (merged draft-order + cart doc), `POST /checkout/customer`, `POST /checkout/shipping-rate`, `POST /checkout/coupon`, `POST /checkout` (order + payment through the configured gateway) — all over the WooCommerce Store API with a bridge-minted `wc_store_api` nonce and the session `Cart-Token`. Per-session/IP rate limits, `expected_total` passthrough (409 drift preserves the refreshed cart), fail-closed gates (501/400) and `private, no-store` headers; the `/checkout` routes are excluded from the public B1 cache headers.
- **Shop globals extensions**: read-only `stripePublishableKey` (public key; empty when Stripe is inactive) and `guestCheckout` (Woo's guest-checkout switch).

## 1.1.0 — 2026-11-03

### Added

- **Pages & Posts in the Astro CMS `/manage` surface** (Proposal 107 Phase 2 — the editor experience). The content workbench lands in the admin SPA: a **Content** sidebar section (Pages, Posts) over the governed `content/pages` + `content/posts` collections; list views with the status-workflow filter (all/published/draft/pending/scheduled — the bridge's manager-only `?status=` listing); edit forms for title, excerpt, content, SEO title/description, scheduled publish, and the approval status select (draft/pending/publish/scheduled) — publishing stays gated by the bridge's `publish_posts` state machine, the SPA just surfaces it. Config-driven like every other collection: a new `select` field type (options + zod enum from one config) and a `statusFilter` collection flag power both lists.

### Fixed

- **Astro CMS admin page rendered a broken products table in wp-admin** (`admin.php?page=astro-cms`): body rows were text-only (`<tr>1846</tr>`, zero `<td>` elements) while the identical SPA on the storefront `/manage` surface rendered correctly. Root cause: the wp-admin build target rendered through an externals + JSX-shim pipeline (`jsx`/`jsxs` → `window.React.createElement` captured from the wp-admin script chain), which commits an inconsistent tree under WP 7.1.4 (the same surface that broke before — React error #31, 2026-10-29). The admin page now enqueues the **standalone bundle** (`build/standalone/astro-admin.{js,css}`), which bundles React and the `@wordpress/*` packages and is the same artifact `/manage` ships — verified live against the production backend.
- **wp-admin stylesheet was never enqueued**: `AdminPage` referenced a `build/index.css` that does not exist, so the SPA rendered unstyled inside wp-admin. The standalone enqueue now also ships the real stylesheet.

### Changed

- **Full-bleed admin shell**: the Astro CMS page overrides WP's `#wpcontent { padding-left: 20px }` (scoped to `body.toplevel_page_astro-cms`) so the app shell sits edge-to-edge, matching the `/manage` surface.

## 1.0.1 — 2026-10-30

- Rename funiq-bridge → nvoos-astro-bridge (Astro CMS rebrand; data-layer identifiers deliberately unchanged).
- Restore REST cookie auth on single-site HTTPS (AuthSupport session re-resolution) and mint `/auth/nonce` for the restored session.
