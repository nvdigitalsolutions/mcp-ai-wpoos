# Embedded checkout (Proposal 110, shipped 2026-11-04)

- **The app no longer links out for the common path.** In woo/both modes the
  cart syncs (108) and continues to `/checkout/` — the embedded checkout.
  The bridge (`REST/CheckoutController.php`) proxies the Store API with a
  bridge-minted `wc_store_api` nonce + the session Cart-Token:
  `GET /checkout` (merged draft-order + cart doc), `POST /checkout/customer`
  (Woo-side address validation + totals/rates), `POST /checkout/shipping-rate`,
  `POST /checkout/coupon`, `POST /checkout` (place order — `expected_total`
  passthrough, 409 drift preserves the refreshed cart, per-session AND per-IP
  rate limits). All routes fail-closed (501/400 typed) and pin
  `private, no-store`; the B1 public-cache filter EXCLUDES `/checkout`
  (per-session draft orders must never be edge-cached).
- **Payment boundary (INV-1 refined):** no RAW card inputs in the app;
  gateway-hosted fields are sanctioned. Card collection = Stripe Payment
  Element (`@stripe/*` v10, `src/islands/CheckoutView.tsx` → StripeSection),
  token relayed via the Woo-documented `payment_data` keys
  (`lib/commerce/checkout-api.ts` → `buildStripePaymentData()`). PCI: SAQ A
  (redirect methods) / SAQ A-EP (embedded Elements). **Apple/Google Pay is
  DEFERRED** — Stripe.js v10 removed the token-yielding legacy Payment
  Request Button; ExpressCheckoutElement needs client-secret confirmPayment
  and can't feed the Store API flow (live-verified follow-up + Apple Pay
  domain registration).
- **CSP:** the checkout page opts into the payment scope via the
  `x-nvoos-csp-payment` response header (stripped before shipping) —
  `scripts/lib/security-headers.mjs` adds Stripe script/frame/connect/img
  directives for THAT document only.
- **Shop globals additions:** read-only `stripePublishableKey` (empty when
  Stripe inactive — the hermetic fixture ships NO key, so e2e never loads
  Stripe.js) + `guestCheckout` (Woo switch; the submit button disables when
  accounts are required).
- **Thanks page:** `src/pages/checkout/thanks.astro` (the 108 route) reads
  VALIDATED `order_id`/`order_key` params only (`parseThanksParams`).
- **CartView:** woo/both success → `window.location.assign('/checkout/')`,
  handoff event mode `embedded` (was `server-cart`); hosted URL = fail-open
  fallback on sync error; native mode unchanged.
- **Fixture:** stateful per-session checkout twin in `fixture-server.mjs`
  (cart/sync seeds lines; checkout routes mutate; 409 drift simulation;
  default flat_rate so totals include shipping).
- **T1 (085/090):** the app binds ONLY the `nvoos-commerce/v1` checkout
  envelope — Laravel re-implements the five routes and the app survives
  unchanged.
- **Tests:** bridge `tests/phpunit/REST/TestCheckoutController.php` (12
  tests; the header filters are asserted via DIRECT invocation —
  `rest_post_dispatch` does not run inside `rest_get_server()->dispatch()`,
  the shop-globals test pattern). App: vitest
  `tests/unit/checkout-api.test.ts`, e2e `checkout-embedded.spec.ts` +
  reworked `checkout-woo.spec.ts` on the woo pair (one-shot seedCart via a
  sessionStorage flag — `addInitScript` re-runs on every navigation and
  would resurrect the cleared cart; `click()` not `check()` on CONTROLLED
  radios — the selected state returns from the round-trip).
- Full doc: `docs/project/proposals/110-embedded-checkout-store-api-proposal.md`.
- **Version discipline (2026-11-04, owner rule):** `src/lib/version.ts`
  `APP_VERSION` is the single source of truth — the footer, the MCP
  handshake (`SERVER_VERSION = APP_VERSION` in `mcp/server.ts`) and the
  manifests all derive from it. Bump INCREMENTALLY (0.4.0 → 0.4.1, not
  0.5.0) in version.ts + package.json + package-lock.json (the two ROOT
  entries only — dependency versions must not move) + the
  `tests/e2e/home.spec.ts` footer pin (`NV Store v0.x.y`) in one commit.
  The BRIDGE has its OWN version (plugin header `nvoos-astro-bridge.php`
  + `CHANGELOG.md`; 1.1.0 → 1.1.1 for 110) — bump it whenever the bridge
  gains routes so the wp-admin Plugins screen proves the deploy landed.
- **The merge-deploys-app-not-bridge gap (2026-11-04 outage):** the sync
  workflow redeploys the APP on alpha-working merge, but the bridge plugin
  on nvoos.pro is a MANUAL deploy. A cluster that changes both sides leaves
  the live storefront broken the moment the app ships: the checkout page
  shows "The checkout could not be loaded — No route was found matching the
  URL and request method" (`rest_no_route` — the stale bridge has no
  `/checkout` routes) and the console shows a 404 (the `/api/checkout`
  fetch). Fix = build the bridge zip and upload ("Replace current with
  uploaded"): python zipfile (forward slashes, single top-level
  `nvoos-astro-bridge/` folder), include-set = the main file,
  `uninstall.php`, `LICENSE`, `README.md`, `CHANGELOG.md`,
  `THIRD_PARTY_NOTICES.md`, `includes/`, `build/` (the standalone SPA
  bundle is REQUIRED — wp-admin enqueues it); exclude `src/`, `tests/`,
  `node_modules/`. Verify the version on the Plugins screen, then retest
  `/checkout/`. The cart page got the checkout's `no-store` treatment in
  the same pass (`src/pages/cart/index.astro`).

### 110 hardening — the live 502 / HTML-leak / CSP triad (2026-11-04)

- **`CheckoutController` fataled on ANY bootstrap failure.** Every route did
  `list( $token, $nonce ) = $this->resolve_token( $session )` BEFORE the
  `is_wp_error` check — destructuring a `WP_Error` throws
  `Cannot use object of type WP_Error as array` (line 180), the REST layer
  500s, and raw "critical error" HTML leaks through the BFF. Discipline:
  capture first (`$resolved = …; if ( is_wp_error( $resolved ) ) return
  $resolved; list( … ) = $resolved;`). Pinned by
  `test_bootstrap_failure_surfaces_clean_502` — a canned 200 bootstrap
  WITHOUT the `Cart-Token` header (the exact WAF shape), asserted as a typed
  502. A `list()` on a maybe-`WP_Error` value is the recurring bug class;
  grep new code for it.
- **The Store API client looped back over public HTTPS**
  (`wp_remote_request( home_url('/wp-json/wc/store/v1/…') )`). Cloudways'
  WAF (Imunify360 / anti-bot) intercepts the server-side POST and answers
  without the `Cart-Token` header → `astro_cart_token_missing` 502 on every
  cart bootstrap. The client now dispatches **in-process** via
  `rest_do_request( new WP_REST_Request( $method, '/wc/store/v1' . $path ) )`
  — the pattern Woo's Store API docs use for server-side cart work — with
  the `funiq_bridge_store_api_pre_response` seam still first (zero-HTTP
  tests unchanged; the seam's `$args` keep `method`/`headers`/`body`).
  Response headers are lowercased before returning (the `cart-token` key).
  Nested-dispatch safety was verified: the bridge's `rest_post_dispatch`
  filters (B1 + no-store) and the `determine_current_user` shim are all
  route/namespace-scoped, so inner Store API responses pass through
  untouched. Never reintroduce a loopback `wp_remote_request` to the site's
  own origin for the Store API.
- **Stripe.js inline scripts were CSP-blocked.** Hashing can't cover them
  (content varies per load); Stripe's documented mechanism is a
  `<meta property="csp-nonce" nonce="…">` tag — Stripe.js reads it and
  applies the nonce to everything it injects. The checkout page mints a
  per-render nonce (`randomBytes(16)` from `node:crypto`, gated on
  `embedded`), emits the meta via the BaseLayout head slot as a
  `<Fragment slot="head" set:html=…>` (Astro's `MetaHTMLAttributes` has no
  `nonce` key — a typed `<meta nonce>` fails `astro check`), and
  `buildCsp()` mirrors it into the payment-scoped `script-src` as
  `'nonce-…'` (honored ONLY under `x-nvoos-csp-payment`). Also added
  `https://m.stripe.com` to the payment `connect-src`. No `unsafe-inline`.
  Pinned in `tests/unit/security-headers.test.ts`.
- **Cloudways fatal triage without SSH:** the `monitoring` toolset's
  `get_app_logs` MCP tool (type=error, resource=apache; poll
  `operation_status`) returns the platform error log — grep it for
  `PHP Fatal error`. SSH from the dev box stays publickey-denied, so this
  is the only self-serve path; the 2026-11-04 fatal was found in seconds
  this way.
- **Vendor-volume trap (one-off PHPUnit):** `docker volume ls` proves
  nothing — `alpha-working-vendor` was EMPTY on 2026-11-04 despite the
  ledger. Probe before mounting (`docker run --rm -v <vol>:/v … ls
  /v/bin/phpunit`); `astro-105106-vendor` was complete (934 PHPUnit
  classmap entries) and ran the bridge suites green against the isolated
  `wordpress_test_astro` DB.
