---
type: Skill
name: flowhub-order-ahead
description: "Flowhub Order Ahead REST API: OAuth2/Auth0 order create, status, postback, Orders v1, MCP limits, proxy. Use when wiring Flowhub orders."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
  last-updated: "2026-12-16"
---

# Flowhub Order Ahead & Orders API

Vendor contract and integration traps for writing orders into Flowhub POS from a
WordPress / NV oOS integration. Verified 2026-12-16 against Flowhub's public
developer portal and the machine-readable docs mirror.

## What exists

- **Public developer portal:** `https://flowhub.stoplight.io/docs/public-developer-portal`
  (client-based credentials: API Key + Client ID + Location ID; request them at
  `api@flowhub.com` / `https://flowhub.com/api-integration-request`).
- **Machine-readable mirror:** `https://github.com/yerba-buena/flowhub-api-docs`
  (`specs/order-ahead.yaml`, `specs/orders-api.yaml`, `specs/inventory-api.yaml`,
  `pages/`). Stoplight pages render client-side; read the mirror instead.
- **Flowhub MCP** (`https://mcp.flowhub.com/mcp`): read + approval-gated writes
  for products, deals, pricing/fees, inventory, customer segments and Metrc
  imports. It explicitly **cannot** ring up sales/run checkout, manage cash
  drawers, check in customers, or create users — **order submission must use the
  REST Order Ahead API, not MCP.** `flowhub_mode=mcp` in NV oOS stays for
  read/admin tasks only.
- **Flowhub Ecomm API** (`https://api.flowhub.com/ecommapi`): full storefront,
  carts, accounts, promotions, orders flowing into POS. Only for building a
  complete custom storefront; docs are 403 to unauthenticated requests.

## Order Ahead Ingest (OAuth2/Auth0)

Base URL is the **root** `https://api.flowhub.co/` — not `/v0/`.

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/order-ahead/v0/create` | Create order (`newOrder`) |
| `GET` | `/order-ahead/v0/orderStatus/{orderId}` | Current status |
| `POST` | `/orderPostback/{orderId}` | Trigger Flowhub to send a status update to the order's `postbackUrl` |
| `PATCH` | `/orders/{orderId}` | Update an order ahead |
| `GET` | `/authTest`, `/health`, `/version` | Auth/health checks as documented — but on `api.flowhub.co` root all three returned `404 default backend - 404` in a live probe (2026-12-16). Use a cheap read-only resource GET as a health check instead (e.g. `GET /v1/customers?limit=1` with `clientId` + `key`). |

**Order body** (JSON; `externalCreatedAt`, `customer`, `orderItems` required):

- `externalCreatedAt` — ISO-8601 date-time (send with offset)
- `orderType` — `delivery` | `pickup` | `kiosk`
- `orderItems[]` — `productId` (required), `quantityPurchased` ≥ 1 (required), `discountNote`
- `customer` — `firstName`, `lastName`, `birthDate` (date), `externalId`, `email`,
  `phone` (E.164 e.g. `+13035553718`), `medRecOrBoth` (`med|rec|both`),
  `medId` (required when medical), `medExp` (required when `medId` is present)
- `address` — required for delivery: `street1`, `city`, `state`, `zip` (all
  required), `street2` optional
- `requestedFulfillmentTimeStart` / `End` — date-time
- `postbackUrl`, `customerNote`, `cartDiscountNote`
- `fees[]` — `{ name, amount }`, amount documented **in pennies**
- `loyaltyPointsInPennies`, `customerId` — only for loyalty redemption

**Response:** `{ customerExternalId, orderId, status }`.

**Status enum:** `new`, `started`, `ready`, `inQueue`, `inTransit`, `delivered`,
`unableToComplete`, `unableToVerify`, `deleted`, `sold`.

## Orders API v1 (reconciliation + customers)

Auth: OAuth2 **or** API key header `key` **plus** `clientId`.

Live probe (2026-12-16, real account, direct US egress):

- `GET /v1/orders/findByLocationId/{locationId}` with `clientId` + `key` → `200` (`{total, orders:[…]}`). The account's `location_id` UUID worked directly as the path parameter.
- `GET /v1/customers?limit=1` with `clientId` + `key` → `200`.
- `GET /v1/customers?limit=1` with `key` only → `401 Unauthorized` — send the `clientId` header too.
- `GET /orders` and `GET /customers` at the root → `404 default backend - 404` (these are not real routes; some codebases POST/PUT there by mistake).

- `GET /v1/orders/findByLocationId/{importId}` — `importId` comes from
  `/v0/clientsLocations` (LocationId = ImportId)
- `GET /v1/orders/findByCustomerId/{customerId}`
- `GET /v1/customers/`, `GET /v1/customers/findByPhoneNumber`,
  `GET /v1/customers/{customerId}`
- `POST /v1/customer?store_id={store_id}`,
  `PUT /v1/customer/{customerId}?store_id={store_id}`

Customer fields: `name`, `birthDate` (`yyyy-mm-dd`), `phone`, `email`, address
(`streetAddress1/2`, `city`, `state` 2-letter, `zip`), `stateId` /
`stateIdExpiration`, `medId` / `medIdExpiration`, `isLoyal`, `loyaltyPoints`,
consents, `type`. These are US-shaped — non-US IDs/addresses may need mapping
or a local-only verification record.

## Integration traps

1. **OAuth2 is mandatory for Order Ahead.** The legacy `clientId` + `key`
   headers used by the v0 inventory endpoints are not accepted. Live probe
   (2026-12-16): `GET /order-ahead/v0/orderStatus/{id}` with `clientId` + `key`
   → `401 {"code":401,"message":"Jwt is missing"}`; the same call with
   `Authorization: Bearer <legacy-key>` → `401 "Jwt is not in the form of
   Header.Payload.Signature with two dots and 3 sections"`; `GET
   /order-ahead/v0/create` → `405` (route exists, POST only). Token via
   `https://flowhub.auth0.com/oauth/token` (confirm tenant/audience),
   `grant_type=client_credentials`. Cache the token with expiry skew, refresh
   once on 401, never log it.
2. **Base URL split.** Legacy v0 is `https://api.flowhub.co/v0/`; Order Ahead
   and Orders v1 are at the root `https://api.flowhub.co/`. Derive the root from
   the configured base; do not hard-code two URLs.
3. **Geo/IP restriction and proxy.** Flowhub may geo-block or IP-allowlist;
   deployments outside an accepted egress need a US/allowlisted proxy. Verify
   the origin's outbound IP/region (`curl -s https://ipinfo.io/json`) — public
   DNS/Cloudflare answers only show edge IPs, not the origin. Apply the proxy
   per request (`http_api_curl` → `CURLOPT_PROXY` / `CURLOPT_PROXYUSERPWD`),
   `remove_action` after the call, and apply it to the Auth0 token call too.
   Make proxy use a per-environment setting; a US-hosted origin may not need it.
4. **`productId` identifier ambiguity.** The spec types `productId` as
   `number`, but real inventory payloads in the wild have carried UUIDs for
   `productId`/`variantId`. Confirm with Flowhub before launch and make the
   chosen id field configurable (`product_id` UUID vs `variant_id` vs numeric).
5. **Idempotency.** Use a stable `customer.externalId` and
   `externalCreatedAt`; store a local outbox row keyed by a unique external ref;
   retry with exponential backoff. Never blindly retry a create that may have
   succeeded — check `orderStatus` / reconcile first.
6. **Treat postbacks as hints.** The spec does not guarantee signed postbacks.
   Put an unguessable token in `postbackUrl` and/or verify HMAC if provided;
   dedupe events, then re-read `GET /order-ahead/v0/orderStatus/{orderId}` and
   commit the API result, not the postback body. Add polling for open orders and
   a nightly `findByLocationId` reconciliation.
7. **Money units.** `fees[].amount` and `loyaltyPointsInPennies` are documented
   in pennies, while some accounts store whole-currency amounts in inventory
   fields. Do not send `fees`/loyalty until confirmed; compute totals
   server-side.
8. **Rate limit** ~5 req/s (throttle ≈200 ms) with 3 retries and backoff; cap
   response size.
9. **Keep the audit trail.** Persist a local order row plus an append-only,
   hash-chained event ledger (actor, source, timestamp, payload hash). The POS
   is the operational system of record; the integration events must survive
   independently.
10. **The `key` header is secret — log redaction may miss it.** Flowhub sends
    the legacy credential in a custom `key` header (not `Authorization`). NV
    oOS's `WP_MCP_AI_HTTP` debug log mirrors request headers and its
    `WP_MCP_AI_Logger::is_sensitive_context_key()` exact-match list redacts
    `authorization`, `api_key`, etc. but has **no `key` entry**, so the raw key
    can appear in `http_response_inbound` / `http_request_outbound` log entries.
    Add it to the redaction list before enabling HTTP logging; treat any log or
    transcript containing Flowhub request headers as secret-bearing and rotate
    the key if exposed.
11. **Surface split, not MCP.** Order Ahead REST is the write path; Orders v1
    REST (OAuth2 **or** `clientId` + `key`) is the read/reconcile and
    customer path; Inventory v0 is key-only; Flowhub MCP is an optional
    assistant/admin channel (no sales/checkout/check-in). Reuse one OAuth token
    for Order Ahead and Orders v1 when issued; keep the legacy key as the
    fallback for endpoints that accept it.

## Hardening, test and operations pointers

- **Postback receiver:** verify the raw-body HMAC/token before any work; Standard
  Webhooks signatures require the `v1,<sig>` prefix; rate-limit **failures only**
  per IP (valid callbacks are exempt so a shared proxy/CDN cannot throttle the
  provider); derive replay-dedupe TTL from the timestamp tolerance; never trust
  the body status (verify-then-pull); a `_flowhub_replay` body marker must not
  bypass verification.
- **Secrets and HTTP guards:** scrub configured OAuth/client/proxy secrets from
  error messages; set `reject_unsafe_urls => true` on outbound `wp_remote_*`
  calls; trim-only secret saves (never `sanitize_text_field` a secret);
  scalar-guard settings updates so array input cannot become `"Array"`.
- **Order-store crypto and evidence:** AES-256-GCM (`k2:` payload) with legacy
  CBC `k1:` read compatibility; private streaming headers include nosniff,
  `X-Frame-Options: DENY`, a sandbox CSP for HTML and a header-safe filename;
  always re-encode images before storing.
- **Tests:** `tests/test-flowhub-order-tools.php`,
  `-scheduler.php`, `-cli.php` (isolated `WP_CLI` stub in
  `tests/fixtures/flowhub/wp-cli-stub.php`), `-settings.php`; run on MySQL
  (`SELECT … FOR UPDATE` is unsupported by the SQLite drop-in); mock HTTP via
  `pre_http_request` and assert `reject_unsafe_urls` + secret redaction.
- **Integration verification:** run the self-cleaning `tools/verify-orders.php
  -- --run` harness (35 checks; refuses production unless local/test); find
  companion submission, operations and discovery docs with the project's
  proposal docs.
- **PDF reports + privacy gate:** on NV oOS Pro sites `Dompdf\Dompdf` loads
  lazily through the Pro vendor autoloader (`Dompdf\` prefix); render with
  remote access, PHP and JavaScript disabled, verify the `%PDF` magic, and fall
  back to HTML when unavailable. Inline JPEG data URIs embed without GD. Budget
  memory before rendering (roughly 1.3 MB/order peak plus WordPress overhead;
  ~84 MB for 50 orders, ~254 MB for 200) and fall back to HTML when the PHP
  limit is too low instead of risking a fatal OOM. When
  enabling order persistence, update the published privacy notice (stored
  fields, legal retention period, exporter/eraser limits) before launch.

## Orders v1 live contract notes (verified 2026-12-16, read-only)

- `GET /v1/orders/findByLocationId/{importId}` (path = location UUID) returns
  `{total, orders}` (no `meta` wrapper). Query is snake_case: `page`,
  `page_size` (tested up to 200; spec max 10000), `order_by=asc|desc`; date
  filters `created_after`/`created_before` accept `Y-m-d` only (a full ISO
  datetime returned `404`).
- Order rows expose `id`, `createdAt`, `completedOn`, `orderStatus` (observed
  `sold`), `orderType` (observed `walk-in`), `customerId`, `fullName`,
  `itemsInCart` (productId/variantId/sku/productName/quantity/unitPrice/
  totalPrice…), `payments`, `totals`, `receiptId`, `voided`. There is **no
  external-ref field**: `orderId`, `originalSaleId` and `integratorId` were null
  across 200 recent orders — reconcile must match by stored `flowhub_order_id`
  or fall back to manual / time-window + customer + items.
- Inventory `/v0/locations/{id}/inventoryNonZero` returns `{status: 200, data:
  [...]}` (page of ~200 items). Identifiers `productId`, `variantId`,
  `parentProductId`, `categoryId`, `locationId`, `clientId` are UUID strings;
  `sku` is a string; `priceInMinorUnits`/`preTaxPriceInPennies` are whole JMD
  in this deployment despite the `currencyCode: USD` field (confirm per
  account). No numeric product id is exposed.
- `GET /v1/customers` returns `{status: 200, data: [...]}`;
  `GET /v1/customers/findByPhoneNumber` requires `phone_number` — `phone` and
  `phoneNumber` are ignored and return the unfiltered first 100 customers.
  `/v1/customers` has no server-side email filter (`email`/`limit` ignored):
  fetch bounded `page`/`page_size` pages and filter locally.

## NV oOS Flowhub toolkit pointers

- Client: `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php` (GET-only
  `request()`, `clientId`/`key` headers, proxy via `http_api_curl`).
- Tools: `addons/pro/includes/tools/flowhub/` (inventory, products, locations,
  sync, settings, analytics).
- Settings: `wp_mcp_ai_flowhub_toolkit_settings` option — existing
  `proxy_enabled`, `proxy_url`, `proxy_username`, `proxy_password`,
  `flowhub_client_id`, `flowhub_key`, `base_url`, `location_id`. Remote Sites
  Flowhub connections also carry `proxy_url`/`proxy_auth` and `flowhub_mode`
  (`api` | `mcp`).
- When adding Order Ahead methods/tools: OAuth2 token cache must be a
  non-autoloaded transient; the proxy hook must be scoped per request; new tools
  follow the canonical envelope and two-gate sanitisation rules, and belong in
  the same `tools/flowhub/` folder with `init.php` registration.
