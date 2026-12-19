# Proposal 211 — Flowhub Order Ahead Integration & Kaya Off-Site Delivery Compliance

**Status:** 📋 PROPOSAL — ready for Phase 0 discovery (Flowhub credentials, CLA report format, client sign-off)
**Date:** 2026-12-16
**Companions:** [210 research — industry standards](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md) · [210 implementation plan](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md)
**Estimated effort:** 33–40 dev-days across six phases (Phases 0–5). Phase 0 is gated on Flowhub (OAuth2/Auth0 credentials via `api@flowhub.com` + API integration request form) and on the Cannabis Licensing Authority (daily-report format).
**Priority:** HIGH — required for the Kaya Herb House CLA off-site delivery submission; replaces the email-only pickup request with a traceable, POS-linked order record.
**Repos:**
- `nvdigitalsolutions/mcp-ai-wpoos` — NV oOS Pro **Flowhub toolkit** (`addons/pro/includes/tools/flowhub/`, `addons/pro/includes/class-wp-mcp-ai-flowhub-*.php`)
- `nvdigitalsolutions/kaya-theme` (private, current `0.8.23`) — Kaya child theme (`inc/`, `template-parts/`, `assets/`)
**Skills:** `kaya-ops` · `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-test-suite` · `mcp-ai-wpoos-git-ops`
**Prior documents:** [`FLOWHUB-TOOLKIT-ENHANCEMENT-PLAN.md`](./FLOWHUB-TOOLKIT-ENHANCEMENT-PLAN.md) · [`FLOWHUB-INVENTORY-SYNC-INTEGRATION-PROPOSAL.md`](./FLOWHUB-INVENTORY-SYNC-INTEGRATION-PROPOSAL.md) · [`FLOWHUB-INVENTORY-SYNC-IMPLEMENTATION-PLAN.md`](./FLOWHUB-INVENTORY-SYNC-IMPLEMENTATION-PLAN.md) · Kaya ops record: `F:/DOCKER/design-stack/projects/kaya/THEME-BUILD.md` (§ "Flowhub Order Ahead: still blocked" and § "Identifiers for Flowhub Order Ahead") · `F:/DOCKER/design-stack/projects/kaya/connections/CONNECTIONS.md`

---

## Table of contents

1. [Executive summary](#1-executive-summary)
2. [Verified research (2026-12-16)](#2-verified-research-2026-12-16)
3. [Current state and gap analysis](#3-current-state-and-gap-analysis)
4. [Target architecture](#4-target-architecture)
5. [Flowhub toolkit enhancements (NV oOS Pro)](#5-flowhub-toolkit-enhancements-nv-oos-pro)
6. [kaya-theme enhancements](#6-kaya-theme-enhancements)
7. [CLA compliance control matrix](#7-cla-compliance-control-matrix)
8. [Implementation plan](#8-implementation-plan)
9. [Risks and mitigations](#9-risks-and-mitigations)
10. [Open questions](#10-open-questions)
11. [Operations, rollout and rollback](#11-operations-rollout-and-rollback)
12. [Sources](#12-sources)
- [Appendix A — Flowhub Order Ahead payload examples](#appendix-a--flowhub-order-ahead-payload-examples)

---

## 1. Executive summary

### The problem

Kaya Herb House needs to run **off-site deliveries** under the Cannabis Licensing Authority (CLA) requirements, and wants website pickup lists to become **real orders in the Flowhub POS** instead of only an email to the house. Today:

- A pickup request is validated, turned into a `KP-YYMMDD-XXXX` reference, emailed to the house and the customer, and then **not stored** (the privacy draft says so explicitly). There is no order entity, no verification record, no driver assignment, no proof of delivery, no daily report and no retention.
- The Kaya Flowhub integration is **read-only inventory sync** (`GET /v0/inventoryNonZero`, `/v0/products`, `/v0/locations`). It cannot create orders or customers.
- The Kaya SOP and CLA mapping require seven auditable controls: traceability to the licensed retail system, customer + address verification before dispatch, preparation/packaging/labelling, manager-controlled driver assignment, proof of delivery, final transaction + receipt records, and daily delivery records retained for seven years.

### The decision

1. **Order submission uses the Flowhub REST Order Ahead Ingest API** (`POST https://api.flowhub.co/order-ahead/v0/create`, OAuth2/Auth0). It is the only Flowhub surface that accepts new orders: the Flowhub MCP connector explicitly **cannot ring up sales or run checkout, check in customers, or manage cash drawers** (read on `flowhub.com/tools/mcp`, 2026-12-16). The Flowhub Ecomm API (full storefront/cart/accounts) was evaluated and rejected for now — it is a much larger product surface than Kaya's pickup-list model needs, and its docs are not publicly readable (HTTP 403).
2. **Add an "Order Ahead" capability to the NV oOS Pro Flowhub toolkit** — OAuth2/Auth0 client credentials, proxy-aware transport, order/customer API methods, an idempotent order service with an outbox, an append-only order event ledger, a status-postback REST receiver, new AI tools/abilities and WP-CLI commands. This makes the capability reusable by any NV oOS site, not just Kaya.
3. **Add a "Delivery & Pickup Orders" compliance module to the kaya-theme** — persistent order records with a hash-chained event log, the seven-step SOP as a guarded state machine, verification and preparation checklists, PSRA-approved driver roster and assignment, a tokenised mobile proof-of-delivery page with private photo evidence, exit labels, close + receipt email, daily PDF report to the Authority, and seven-year retention with integrity checks.
4. **The runtime is already US-hosted; the proxy is optional there.** On 2026-12-16 the Kaya runtime was located on **NV Digital US2** (Cloudways server `1686836`, app `mmbwdwkwgu`, master `master_kjywnqtnzj@64.23.142.226`); its outbound IP (`64.23.142.226`) geolocates to **Santa Clara, California, US**. Read-only probes from that host reached `api.flowhub.co` directly (both `proxy_enabled` flags are `false` on the runtime): legacy inventory and Orders API v1 reads return `200`, while Order Ahead returns `401 {"code":401,"message":"Jwt is missing"}`. The existing `clientId` + `key` pair (a 36-char legacy key, identical in toolkit settings and the `conn_zcexb9ae2qeg` connection after decryption) is therefore **not** accepted by Order Ahead, and no OAuth2/Auth0 credentials exist on the site (`client_secret` / `refresh_token` empty; no `*auth0*` / `*oauth*` options). The new client must still work with and without the Webshare proxy (SiteGround origin egress not yet probed) and report which path it used.

### Deliverables at a glance

| Deliverable | Repo | Phase |
|---|---|---|
| OAuth2/Auth0 + proxy-aware Flowhub client, order/customer methods, validators | `mcp-ai-wpoos` | 1 |
| Order Ahead service: outbox, idempotency, retries, status sync, reconciliation | `mcp-ai-wpoos` | 1 |
| Orders/events tables, postback REST receiver (verify-then-pull), tools, WP-CLI, settings, tests | `mcp-ai-wpoos` | 1 |
| Persistent order + event ledger + evidence store in the theme | `kaya-theme` | 2 |
| Intake → Flowhub submit, manager order workspace, verification, preparation, ready + driver assignment | `kaya-theme` | 2 |
| Driver POD page, exit labels, close + receipt email, PSRA driver roster | `kaya-theme` | 3 |
| Daily PDF report to the Authority, 7-year retention, integrity checks, privacy update | `kaya-theme` | 4 |
| Pilot house, reconciliation, training, CLA submission pack | both | 5 |

### Non-goals

- No online payment. Checkout stays off (`/checkout/` 302 → `/cart/?pickup=checkout-off`), and the pickup list UI stays unchanged.
- No change to the Nugl Shopify catalogue, 7Krave pizza links, cafe menu or stock sync semantics.
- No consumer-facing delivery tracking page in v1 (the driver page is tokenised and internal; the customer gets email updates only).
- No replacement of the existing inventory sync (the standalone "Flowhub Inventory Sync v1.5" plugin on Kaya and the toolkit's CCT sync are untouched).

---

## 2. Verified research (2026-12-16)

### 2.1 Flowhub API surface

Flowhub's public developer portal (`https://flowhub.stoplight.io/docs/public-developer-portal`) documents four service areas. A machine-readable Markdown mirror exists at `github.com/yerba-buena/flowhub-api-docs` (orders, inventory, customers, Order Ahead specs), which is what the contract tables below were read from.

| API | Base | Auth | What it does | Covered by current toolkit? |
|---|---|---|---|---|
| Inventory API (Legacy) | `https://api.flowhub.co/v0/` | `clientId` + `key` headers | Inventory, products, locations | ✅ Yes (`get_inventory`, `get_product`, `get_locations`) |
| Orders API (v1) | `https://api.flowhub.co/` | OAuth2 (Auth0) **or** API key header `key` | Read orders by location/customer; customers create/update/find | ❌ No |
| **Order Ahead Ingest** | `https://api.flowhub.co/` | **OAuth2 (Auth0) only** | Create/update orders, status, postback | ❌ No |
| Flowhub MCP | `https://mcp.flowhub.com/mcp` | OAuth (user) | Read + approved writes for products, deals, pricing/fees, inventory, customer segments, Metrc imports | MCP-mode connection only (read tools) |
| Flowhub Ecomm API | `https://api.flowhub.com/ecommapi` | (docs 403, separate onboarding) | Full hosted storefront, carts, accounts, promotions; orders flow into POS | ❌ No — evaluated and rejected for v1 |

Credentials are obtained by contacting `api@flowhub.com` and submitting the form at `https://flowhub.com/api-integration-request`; the developer portal home page states the partner APIs are client-based (API Key, Client ID, Location ID per client) and that partners working with multiple dispensaries maintain separate credentials per client.

**Live confirmation (2026-12-16, read-only probe from the Kaya runtime).** With the existing legacy `clientId` + `key`: `GET /v0/locations/{location_id}/inventoryNonZero` → `200`; `GET /v1/customers` → `200`; `GET /v1/orders/findByLocationId/{location_id}` → `200`; `GET /order-ahead/v0/orderStatus/{uuid}` → **`401 {"code":401,"message":"Jwt is missing"}`**; `Authorization: Bearer <legacy key>` → `401` ("Jwt is not in the form of Header.Payload.Signature…"). `GET /order-ahead/v0/create` → `405` (route exists, POST only). `GET /orders`, `/customers`, `/health`, `/version`, `/authTest` at the root → `404 default backend - 404`; `/v1/authTest` → `405`. See [§2.4.1](#241-read-only-credential-and-reachability-probe-2026-12-16).

### 2.2 Order Ahead Ingest contract (the order path)

From `specs/order-ahead.yaml` in the public mirror (last scraped 2026-05-07):

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/order-ahead/v0/create` | Create a new order ahead (`newOrder`) |
| `GET` | `/order-ahead/v0/orderStatus/{orderId}` | Current status of an order |
| `POST` | `/orderPostback/{orderId}` | Ask Flowhub to send an outgoing status update to the order's `postbackUrl` |
| `PATCH` | `/orders/{orderId}` | Update an existing order ahead |
| `GET` | `/authTest`, `/health`, `/version` | Connection/auth checks |

**Order body** (application/json; `externalCreatedAt`, `customer`, `orderItems` are required):

| Field | Type | Notes |
|---|---|---|
| `externalCreatedAt` | date-time | Required |
| `customer` | object | Required — see below |
| `orderItems[]` | array (min 1) | `productId` (required), `quantityPurchased` ≥ 1 (required), `discountNote` |
| `orderType` | enum | `delivery` · `pickup` · `kiosk` |
| `address` | object | Required for delivery: `street1`, `city`, `state`, `zip` required; `street2` optional |
| `requestedFulfillmentTimeStart` / `End` | date-time | Window requested by the customer |
| `postbackUrl` | string | URL Flowhub posts status updates to |
| `customerNote` | string | Customer-supplied note |
| `cartDiscountNote` | string | Discount description |
| `fees[]` | array | `{ name, amount }`, **amount in pennies** |
| `loyaltyPointsInPennies` | integer | Requires `customerId` |
| `customerId` | string | Required to redeem loyalty points |

**Customer object:** `firstName`, `lastName`, `birthDate` (date), `externalId`, `email`, `phone` (E.164, e.g. `+13035553718`), `medRecOrBoth` (`med` | `rec` | `both`), `medId` (required when the customer is medical), `medExp` (required when `medId` is present).

**Response:** `{ customerExternalId, orderId, status }`.

**Status enum:** `new` · `started` · `ready` · `inQueue` · `inTransit` · `delivered` · `unableToComplete` · `unableToVerify` · `deleted` · `sold`.

This maps cleanly onto the Kaya SOP: `new` (order received) → `ready` (manager marks ready) → `inTransit` (driver has the order) → `delivered` → `sold` (transaction closed in POS); with `unableToVerify` / `unableToComplete` / `deleted` as the exception lanes.

**Orders API v1 (read/reconcile):**

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/v1/orders/findByLocationId/{importId}` | Orders by location (note: `LocationId = ImportId` from `/v0/clientsLocations`) |
| `GET` | `/v1/orders/findByCustomerId/{customerId}` | Orders by customer |
| `GET` | `/v1/customers/?…` | List/search customers |
| `GET` | `/v1/customers/findByPhoneNumber` | Customer by phone |
| `GET` | `/v1/customers/{customerId}` | Customer by id |
| `POST` | `/v1/customer?store_id={store_id}` | Create customer (name, birthDate, phone, email, address, `medId`, `medIdExpiration`, `stateId`, state, type, consents, loyalty…) |
| `PUT` | `/v1/customer/{customerId}?store_id={store_id}` | Update customer |

### 2.3 What the Flowhub MCP can and cannot do

Read from `https://www.flowhub.com/tools/mcp` on 2026-12-16. Flowhub MCP = read + approval-gated writes for products, deals, pricing/fees, inventory (batches, room moves), customer segments and Metrc imports. It explicitly **cannot**: ring up sales or run checkout, manage cash drawers, check in customers, create users or change permissions. Therefore MCP is **not** a viable order-submission path; the REST Order Ahead API is. (NV oOS's `flowhub_mode = mcp` setting remains useful for assistant-driven read/admin tasks, not for order writes.)

**Surface selection (what we build against each Flowhub surface):**

| Need | Surface | Auth | Available on Kaya today (2026-12-16) |
|---|---|---|---|
| Submit pickup/delivery order to the POS | Order Ahead Ingest (`POST /order-ahead/v0/create`) | OAuth2/Auth0 JWT | ❌ `401 Jwt is missing` — needs OAuth credentials (P0.1) |
| Order status, postback, patch | Order Ahead Ingest (`orderStatus`, `orderPostback`, `PATCH /orders/{id}`) | OAuth2/Auth0 JWT | ❌ same |
| Orders by location/customer (reconciliation) | Orders API v1 (`/v1/orders/...`) | OAuth2 **or** `clientId` + `key` | ✅ `200` with legacy key |
| Customer lookup/create/update | Orders API v1 (`/v1/customers…`) | OAuth2 **or** `clientId` + `key` | ✅ reads `200`; writes not probed |
| Inventory/products/locations (sync) | Inventory API v0 | `clientId` + `key` | ✅ `200` |
| Catalogue/admin tasks for assistants | Flowhub MCP (`mcp.flowhub.com/mcp`) | OAuth (user) | Optional — **not an order path** (no sales/checkout/check-in/cash drawers) |

**Implementation consequence:** build one auth/transport layer with two REST auth modes (`key` + `oauth`, preferring `oauth` when configured), not a dependency on MCP for ordering. When Flowhub issues OAuth2 credentials, reuse the same token for Order Ahead **and** Orders API v1 reads; keep legacy `clientId` + `key` as the fallback for endpoints that accept it (Orders v1, Inventory v0). MCP stays an optional, separate assistant-facing channel for catalogue/inventory admin — adding or losing MCP access must not change the order path.

### 2.4 Egress constraint: US proxy (Webshare) and the existing Kaya Flowhub connection

Flowhub's API is IP-restricted/geo-blocked; Kaya already solves this with a Webshare US proxy. Observed on the runtime `https://kaya.nvdigital.solutions` (NV oOS Complete 1.2.26, read-only WP-CLI inspection on 2026-12-16; initial export `projects/kaya/connections/CONNECTIONS.md` / `connections-export.json`, 2026-12-06):

| Field | Value |
|---|---|
| Connection | `conn_zcexb9ae2qeg` — **Kaya Flowhub**, type `flowhub`, `auth_type: custom_header`, `flowhub_mode: mcp` (`flowhub_mcp_url` empty), `sandbox_mode: false`, enabled |
| URL | `https://api.flowhub.co/` |
| Credentials | `client_id = bb0f2159-245b-4aa9-8c82-44eb4858b10a`; `api_key` stored encrypted at rest and resolves to the same 36-char legacy key as the toolkit setting; `location_id = 84933d85-4a2b-4074-9333-41dd8a25582a`; `client_secret`, `refresh_token`, `token` all empty |
| Proxy | `proxy_enabled: false` (2026-12-16; kept as fallback), `proxy_url: p.webshare.io`, `proxy_username: xouiarzm-1`, `proxy_password` stored (encrypted) |
| Toolkit settings | `client_id`, `api_key` (36 chars), `api_base_url = https://api.flowhub.co/v0/`, sync 60 min, `flowhub_to_woo`, `enable_wc_sync: false`, `proxy_enabled: false`, no `location_id` |
| Hosting | **NV Digital US2** — Cloudways server `1686836`, app `mmbwdwkwgu`, master `master_kjywnqtnzj@64.23.142.226`, docroot `/home/1686836.cloudwaysapps.com/mmbwdwkwgu/public_html`; egress IP `64.23.142.226` → Santa Clara, CA, US (DigitalOcean AS14061) |
| OAuth state | No `*auth0*` / `*oauth*` options exist in `wp_options`; `client_secret` and `refresh_token` are empty — only legacy key auth is configured |

The existing `WP_MCP_AI_FlowHub_Client` already supports a proxy (`proxy_enabled`, `proxy_url`, `proxy_username`, `proxy_password`) and attaches it with `http_api_curl` + `CURLOPT_PROXY` for GET requests, both from toolkit settings and from a Remote Sites Flowhub connection's `proxy_url`/`proxy_auth`. **Implications for this proposal:**

- New POST/PATCH order calls and the **Auth0 token request** must use the same proxy hook (the current `request()` helper is GET-only).
- The proxy hook is added with `add_action( 'http_api_curl', … )` and currently never removed — new request methods must add it immediately before the call and `remove_action()` it after (or scope it by URL), otherwise it leaks onto unrelated HTTP calls in the same PHP process.
- `check_connection()` / `authTest` / token acquisition must be proxy-aware and surface a clear error when the proxy is unreachable ("Flowhub requires US egress via the configured proxy").
- Kaya's live site has legacy `client_id` + `key` only (confirmed 2026-12-16); the Order Ahead path needs **OAuth2/Auth0 client credentials** in addition, and they must be requested from Flowhub (P0.1).

**Where the calls actually originate (partly verified 2026-12-16).** Public DNS resolves `kaya.nvdigital.solutions`, `kayaherbhouse.com` and `staging3.kayaherbhouse.com` to Cloudflare anycast edge IPs (US), so DNS tells us nothing about the origin region. SSH inspection resolved the runtime: the Flowhub connection `conn_zcexb9ae2qeg` runs on **`kaya.nvdigital.solutions`**, hosted on **NV Digital US2** (Cloudways server `1686836`, app `mmbwdwkwgu`, master `master_kjywnqtnzj@64.23.142.226`), egress `64.23.142.226` → Santa Clara, California, US (DigitalOcean AS14061). The storefront theme runs on **`kayaherbhouse.com`** (SiteGround, SSH `gcam1014.siteground.biz`), whose origin egress is still unprobed.

- The runtime is US-hosted and the legacy/v1 endpoints answered `200` **directly** with the proxy disabled — the proxy is **optional** on the toolkit path (kept configured as a fallback; re-enable per environment if Flowhub ever blocks).
- SiteGround origins are still unverified: if either egresses from outside the US, or if Flowhub's restriction is an **IP allowlist**, the Webshare proxy (or registering the origin IP with Flowhub) is required there.
- `/health`, `/version` and `/authTest` are **not** served at `https://api.flowhub.co/` root (`404 default backend - 404`); use a cheap read-only endpoint instead (e.g. `GET /v0/locations/{id}/inventoryNonZero?limit=1` or `GET /v1/customers?limit=1` with `clientId` + `key`) for connectivity checks.

#### 2.4.1 Read-only credential and reachability probe (2026-12-16)

Run over SSH from the Kaya runtime host via `wp eval` (GET only, response size capped, credentials resolved in-process and never printed; no order creation, no option writes):

| Probe (from `kaya.nvdigital.solutions` / US2, no proxy) | Result |
|---|---|
| `GET https://ipinfo.io/json` | `200` — Santa Clara, California, US; AS14061 DigitalOcean (`64.23.142.226`) |
| `GET /v0/locations/{location_id}/inventoryNonZero?limit=1` with `clientId` + `key` | `200` — inventory data (legacy auth works, direct) |
| `GET /v1/customers?limit=1` with `clientId` + `key` | `200` — customer records |
| `GET /v1/customers?limit=1` with `key` only | `401 Unauthorized` — the `clientId` header is required alongside `key` |
| `GET /v1/orders/findByLocationId/{location_id}` with `clientId` + `key` | `200` — orders list (`total: 5564`) — usable for close/reconcile today |
| `GET /order-ahead/v0/orderStatus/{uuid}` with `clientId` + `key` | **`401 {"code":401,"message":"Jwt is missing"}`** |
| same, `Authorization: Bearer <legacy key>` | `401` — "Jwt is not in the form of Header.Payload.Signature with two dots and 3 sections" |
| `GET /order-ahead/v0/create` with `clientId` + `key` | `405` — route exists, POST only |
| `GET /orders`, `GET /customers` (paths the base-plugin order/customer tools call) | `404 default backend - 404` |
| `GET /health`, `/version`, `/authTest` at root | `404 default backend - 404`; `GET /v1/authTest` → `405` |

**Conclusion:** the keys on the runtime can **read** inventory, orders and customers, but **cannot submit Order Ahead orders**. Order Ahead is JWT-only; the OAuth2/Auth0 client credentials Flowhub must issue (P0.1) are not present on the site, and NV oOS Complete 1.2.26 has no Order Ahead client methods (the base-plugin `flowhub_create_order` / `flowhub_get_orders` / `flowhub_get_customers` / `flowhub_manage_customer` tools target `/orders` and `/customers` at the API root — `404` — and `flowhub_create_order` POSTs there). A `POST` to Order Ahead was deliberately not attempted.

**Operational note (logging):** the `http_response_inbound` / `http_request_outbound` debug log mirrors request headers. `authorization` is redacted, but Flowhub's legacy `key` header is **not** (the logger's exact-match sensitive-key list has no `key` entry). Add `key` handling to `WP_MCP_AI_Logger::is_sensitive_context_key()` before enabling HTTP logging in production, and treat any debug log containing Flowhub headers as secret-bearing.

### 2.5 Kaya-specific identifiers and prior findings

Recorded in `THEME-BUILD.md`:

- The Flowhub `item_data` exposes `productId`, `parentProductId` and `variantId` as **UUIDs**; `weedmapsId` is empty; there is no numeric product ID in the payload.
- The CCT (`wp_jet_cct_flowhub`) already stores `product_id`, `variant_id`, `sku`; `kaya_flowhub_items()` and every pickup-list line expose them (`inc/flowhub.php`, `inc/flowhub-list.php`).
- **The Order Ahead spec types `productId` as `number`** — this contradicts the observed UUIDs. Resolving which identifier Flowhub's Order Ahead endpoint accepts for Kaya's account is the single most important Phase 0 discovery item.
- Pricing: `price_in_minor_units` is **whole Jamaican dollars** despite the name (`2600` = J$2,600); the field names say USD but the client confirmed it is JMD. The toolkit/theme must never divide by 100. `fees[].amount` is documented "in pennies" — we should not send fees until confirmed.
- Pickup request today: `kaya_pickup_submit()` validates name/email/phone/house/date/window/consent, checks `kaya_pickup_unavailable_lines()` (single-house rule in `inc/pickup-house.php`), rate-limits 1/min per list+IP, mints `KP-YYMMDD-XXXX`, emails the house and customer via `wp_mail()`, and fires `do_action( 'kaya_pickup_request_sent', $reference, $payload, $sent )`. Nothing is persisted except a rate-limit transient.
- Flowhub-native pickup list is a token engine (`inc/flowhub-list.php`: 24 random bytes → 48 hex, stored as `sha256(token)` in a 30-day transient, `kaya_list_token` HttpOnly cookie or `X-Kaya-List-Token`); 8 per line, 40 lines; abilities under `kaya/*` (`inc/pickup-abilities.php`).
- Legal: age **18+** (Dangerous Drugs (Amendment) Act 2015); a medical recommendation is required for every cannabis purchase. ⚠️ `config/checkout-rules.json` currently lists age 21 for cannabis profiles — this inconsistency must be resolved before a delivery verification UI ships.

### 2.6 Jamaica CLA requirements

- The CLA's interim guidelines (JIS, 19 May 2020; Ministry of Agriculture/Industry releases) permit licensed herb houses to **sell medicinal cannabis online to qualified patients**, with pickup at licensed retail facilities, provided patients **previously visited and registered** with the herb house, and licencees provide **government-issued photo ID and a valid prescription/recommendation** to the CLA at stipulated intervals, and **submit reports and inventory** to the CLA in accordance with required standards and timelines.
- The client's CLA submission describes the proposed off-site delivery system and states these commitments: order traceability through the website/e-commerce platform and retail POS; customer verification before dispatch (customer, delivery address, proof of address); order preparation controls (product prep, exit labels where applicable, exit bag packing); manager-controlled dispatch (marks ready, assigns driver, confirms ready for delivery); driver delivery confirmation (deliver to confirmed address, photo proof back to manager); transaction completion (payment reconciled on driver's return, emailed receipt); daily reporting (PDF delivery summary + delivery receipts emailed to the Authority); seven-year internal record retention. Drivers are **approved PSRA-registered security officers** (Loren Hardware & Blaine Rose).

The seven legal requirements are mapped to controls in [§7](#7-cla-compliance-control-matrix).

### 2.7 Industry standards

**Delivery compliance (cannabis-specific).** Licensed cannabis delivery operations document, per trip: driver and vehicle details; route start/end and stop timestamps; an inventory list with unique identifiers matching the manifest; chain of custody at every handoff (who signed, when); customer name/address plus photo-ID verification and signature; and real-time log updates at each handoff (Cova, "Mastering Cannabis Delivery Driver Logs", Apr 2026). California's DCC requires a **delivery inventory ledger per delivery trip** and reconciliation with track-and-trace; Metrc manifests record estimated vs actual departure/arrival and route (Flowhub's own Metrc manifest explainer). Standard controls derived from these:

1. Every order carries an immutable event timeline (attributable, timestamped, UTC).
2. Proof of delivery = photo + timestamp + (when permitted) geolocation + recipient identity check, stored privately and hashed.
3. A manager-controlled dispatch gate: no driver leaves without a verified customer, a packed/labelled order, and an assigned approved driver.
4. Daily reconciliation between the order record and the POS transaction.

**Data integrity / records (ALCOA+).** Electronic records for regulated activity should be **attributable, legible, contemporaneous, original, accurate, complete, consistent, enduring and available**. Practically: append-only event tables with actor and source, hash chaining for tamper evidence, no in-place edits of closed records, and retention longer than the regulator's lookback (7 years here).

**Integration security and reliability.**

- Treat inbound status postbacks as **untrusted hints**: verify a signature/timestamp where available, dedupe, then **re-read the authoritative status from the Flowhub API** before committing a state change. Polling (`orderStatus`) plus a nightly `findByLocationId` reconciliation guarantees correctness even if postbacks are delayed, unsigned or lost.
- Idempotent create: send a stable external identity (`customer.externalId` = Kaya order ref) and `externalCreatedAt`; guard local duplicates with a row lock/unique constraint; never auto-retry a create that may have succeeded without first checking status/reconciliation.
- Outbox pattern with exponential backoff, capped attempts, and a visible "POS sync pending/failed" state in the manager UI.
- OAuth2 client-credentials tokens cached with expiry minus skew, single-flight lock to avoid stampedes, refresh-on-401; secrets encrypted at rest; never logged.
- Postback endpoint: HMAC signature and timestamp tolerance (~5 minutes), replay protection by unique event key, rate limiting, constant-time comparison, and fail-closed logging.
- Least privilege: order creation requires `manage_options` on the toolkit side and dedicated capabilities on the theme side; evidence files are never publicly reachable.

**Jamaica Data Protection Act 2020.** The DPA 2020 (fully enforceable 1 December 2023) sets eight data-processing standards, data-subject rights, breach notification and retention limits. Seven-year retention is not "longer than necessary" fishing — it is a **legal obligation** under the CLA record-keeping requirement, so it becomes the documented lawful basis and retention schedule for these records. Controls: collect only what the delivery record needs, restrict PII to authorised roles, hash IPs in audit logs, private evidence storage, a privacy notice that states the retention period and purpose, and privacy-export/erase hooks that redact but do not destroy compliance records before their retention date.

---

## 3. Current state and gap analysis

### 3.1 kaya-theme today (0.8.23)

| Area | Current behaviour | File(s) |
|---|---|---|
| Pickup list | Flowhub items, token engine, 8/line, 40 lines, single-house binding, 30-day transient | `inc/flowhub-list.php`, `inc/pickup-house.php` |
| Woo pickup list | Cart as list; `simple` products only; session 30 days | `inc/pickup-request.php`, `inc/woocommerce.php` |
| Submit | Validates, checks availability, rate limit, mints `KP-YYMMDD-XXXX`, emails house + customer, fires action; **no storage** | `inc/pickup-request.php` (`kaya_pickup_submit`), `template-parts/pickup-request.php` |
| Abilities | `kaya/get-pickup-list`, `add`, `remove`, `clear`, `submit-pickup-request` | `inc/pickup-abilities.php` |
| Flowhub inventory | Raw CCT read, transient `kaya_flowhub_items_v5` (10 min), JMD whole units, house mapping | `inc/flowhub.php` |
| Emails | Branded via NDS wrapper (`inc/email.php`, `inc/email-nds.php`) | `inc/email*.php` |
| CAPTCHA | Turnstile on pickup form and comments (inert until keys set) | `inc/turnstile.php` |
| Caching | Anonymous listing pages cached 5–10 min; bypass on cart/pickup/fh args | `inc/cache.php` |
| Privacy | Draft policy page 5108 states pickup requests are emailed and not stored | `projects/kaya/PRIVACY-POLICY.md`, `tools/seed-privacy-policy.php` |

### 3.2 Flowhub toolkit today

| Area | Current behaviour | File(s) |
|---|---|---|
| Client | `https://api.flowhub.co/v0/`, `clientId` + `key` headers, 5 req/s throttle, 3 retries, GET-only `request()`, proxy via `http_api_curl` | `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php` |
| Methods | `check_connection`, `get_inventory`, `get_all_inventory`, `get_product`, `get_locations` | same |
| Tools | `flowhub_inventory`, `flowhub_products`, `flowhub_locations`, `flowhub_sync`, `flowhub_settings`, `flowhub_analytics` | `addons/pro/includes/tools/flowhub/` |
| Storage | JetEngine CCT `wp_jet_cct_flowhub` + raw sync table; CCT manager, migration, sync engine, alert manager | `class-wp-mcp-ai-flowhub-{cct-manager,sync-engine,migration,alert-manager,cli}.php` |
| Settings | `wp_mcp_ai_flowhub_toolkit_settings` option (client_id, key, base URL, location, proxy fields, sync interval, WC toggle) | settings tool + CCT manager |
| Connection modes | Remote Sites Flowhub connection; `flowhub_mode` `api`/`mcp`; proxy fields | connection resolver trait, remote sites |
| Tests | PHPUnit + WP-CLI + admin tabs exist for inventory; none for orders/customers | repo `tests/` |

### 3.3 Gaps

| # | Gap | Consequence | Addressed in |
|---|---|---|---|
| G1 | Pickup requests are not stored | No traceability, no audit trail, no reporting | §6.1–6.2 |
| G2 | No Flowhub order creation (client is GET-only; no OAuth2/Auth0) | Orders never reach the POS | §5.1–5.3 |
| G3 | No Flowhub status ingestion (postback/status/reconcile) | Status unknown between Kaya and POS | §5.3, §5.5, §5.8 |
| G4 | No customer verification record or gate | CLA requirement "verified before delivery" unmet | §6.4 |
| G5 | No preparation/exit-label/exit-bag record | CLA requirement "prepared, packaged, labelled" unmet | §6.5 |
| G6 | No driver roster, PSRA expiry, or assignment gate | CLA requirement "controlled and assigned through an approved process" unmet | §6.6 |
| G7 | No proof-of-delivery capture or private evidence store | CLA requirement "proof of delivery" unmet | §6.7 |
| G8 | No transaction close/receipt linkage | CLA requirement "final transaction and receipt records" unmet | §6.8 |
| G9 | No daily PDF report or Authority delivery | CLA requirement "daily delivery records available for review" unmet | §6.9 |
| G10 | No retention policy, integrity checks, or legal hold | CLA requirement "retained for 7 years" unmet | §6.10 |
| G11 | Privacy notice says "not stored" | Misleading notice once persistence lands | §6.11 |
| G12 | Flowhub proxy hook leaks onto other HTTP calls; no proxy on token/POST | Reliability and security | §5.1 |
| G13 | Order Ahead `productId` type ambiguity (uuid vs number) | Submission could fail | Phase 0, §5.2 |
| G14 | Age-rule inconsistency (18+ legal vs 21 in checkout-rules) | Compliance risk in verification UI | §6.4, Q12 |

---

## 4. Target architecture

### 4.1 Component map

```mermaid
flowchart TD
    subgraph Visitor[Customer on kayaherbhouse.com]
        PL[Pickup list / cart]
        PF[Pickup or delivery request form]
    end

    subgraph Theme[kaya-theme]
        INT[Intake: kaya_order_create_from_pickup]
        REPO[Order repository + event ledger]
        SM[Guarded state machine]
        MGR[Manager workspace]
        DRV[Driver POD page - tokenised]
        LBL[Exit labels]
        RCV[Close + receipt email]
        RPT[Daily report builder + PDF]
        RET[Retention + integrity jobs]
        EVID[Private evidence store]
        ADP[Flowhub transport adapter]
    end

    subgraph Toolkit[NV oOS Pro - Flowhub toolkit]
        OA[Order Ahead service + outbox]
        ORDCL[(mcp_ai_flowhub_orders)]
        ORDEV[(mcp_ai_flowhub_order_events)]
        PB[REST postback: verify then pull]
        POLL[Status poll + nightly reconcile]
        TOOLS[Tools / abilities / WP-CLI]
    end

    subgraph Flowhub[Flowhub cloud]
        API[api.flowhub.co - Order Ahead + Orders v1]
        AUTH[flowhub.auth0.com - OAuth2 token]
        POS[Flowhub POS]
    end

    PROXY[[Webshare US proxy p.webshare.io]]

    subgraph Authority[CLA Authority]
        EMAIL[Daily report email]
    end

    PL --> PF --> INT
    INT --> REPO --> SM
    MGR --> SM
    DRV --> EVID --> SM
    SM --> LBL
    SM --> RCV
    SM --> RPT --> EMAIL
    RPT --> RET
    REPO --> ADP --> OA
    OA --> ORDCL
    OA --> ORDEV
    PB --> ORDEV
    POLL --> ORDEV
    OA --> PROXY --> API
    OA --> PROXY --> AUTH
    PB -. status hint .- API
    TOOLS --> OA
    TOOLS --> ORDCL
    API --> POS
```

### 4.2 Lifecycle sequence (delivery)

```mermaid
sequenceDiagram
    autonumber
    actor C as Customer
    participant W as kaya-theme
    participant T as Flowhub toolkit
    participant F as Flowhub Order Ahead API
    actor M as Manager
    actor D as Driver
    participant A as CLA Authority

    C->>W: Submit pickup/delivery request
    W->>W: Validate, persist order (received) + event
    W->>T: Submit order (outbox, idempotent)
    T->>F: POST /order-ahead/v0/create (OAuth2, via proxy)
    F-->>T: orderId + status "new"
    T-->>W: Link flowhub_order_id
    W-->>C: Confirmation email with KP reference
    M->>W: Verification call: address + proof confirmed
    W->>W: Status verified + event
    M->>W: Prepare + print exit labels + pack
    W->>W: Status prepared + event
    M->>W: Mark Ready, assign PSRA-approved driver
    W->>T: Optional status update
    W->>W: Status ready + event
    D->>W: Open tokenised delivery page
    D->>W: Delivery complete: checklist + photo(s)
    W->>W: Store private evidence + hash, status delivered + event
    F-->>T: Postback/status "delivered" then "sold"
    T-->>W: Status sync + event
    M->>W: Reconcile payment, close order, send receipt
    W-->>C: Receipt email (branded)
    W->>W: Status closed + event
    W->>A: Daily end-of-day PDF summary + receipts
    W->>W: Store report PDF + sha256 (7-year retention)
```

### 4.3 State machine and Flowhub status mapping

| Kaya status | Entered by | Guards (must all be true) | Flowhub status expected | Notes |
|---|---|---|---|---|
| `received` | Intake (customer form, phone, walk-in) | Validated form; items exist and in stock at the house | `new` | POS sync may be `pending`/`failed`; order still exists in Kaya |
| `verified` | Staff (`kaya_manage_orders`) | Call recorded, address confirmed, proof-of-address type + reference recorded, ID/recommendation noted | `new` / `started` | Delivery orders cannot skip this |
| `prepared` | Staff | Pick list checked, exit labels printed (where applicable), exit bag sealed (seal/ref optional) | `new` / `started` | Pickup orders may go verified → ready directly (pack optional) |
| `ready` | Manager (`kaya_manage_orders`) | Verified + prepared; for delivery, a PSRA-approved, unexpired driver assigned | `ready` | Manager action mirrors "marks the order Ready" |
| `dispatched` | Manager or driver page (`kaya_deliver_order`) | Ready + driver assigned + driver acknowledged pickup | `inQueue` / `inTransit` | Delivery only |
| `delivered` | Driver POD page | POD photo(s) stored, recipient ID checked, delivery checklist submitted | `delivered` | Then manager completes the sale in POS → `sold` |
| `closed` | Manager (`kaya_close_orders`) | Payment reconciled (method, amount, ref), receipt emailed, POS transaction ref recorded | `sold` | Immutable afterwards; corrections become new events/notes |
| `unable_to_verify` | Manager | Reason recorded | `unableToVerify` | Terminal unless re-opened with note |
| `unable_to_complete` | Driver/Manager | Reason + optional return note recorded | `unableToComplete` | Order returns to stock in POS per Flowhub procedure |
| `cancelled` | Manager/Staff | Reason recorded; before `dispatched` | `deleted` (if POS deleted) | Customer notified |
| `rejected` | System | Stock unavailable at submit | — | Retry or contact customer |

Pickup orders follow `received → verified → prepared (optional) → ready → closed`, with Flowhub `new → ready → sold`.

> **Reconciliation rule:** whenever the Flowhub status arrives by postback or polling and disagrees with the Kaya status, the event ledger records both and the manager workspace flags the order for review; we never silently rewrite a human-entered Kaya state.

### 4.4 Responsibility split

| Concern | Owner | Rationale |
|---|---|---|
| Flowhub auth (OAuth2 + API key), proxy, retries, rate limit | Toolkit | Single implementation; reusable on any site |
| Order Ahead create/status/patch, customer lookup/upsert, Orders v1 read | Toolkit | Matches toolkit's purpose; exposed as tools + CLI |
| Flowhub order cache + append-only event log + postback REST | Toolkit | Generic, no Kaya business rules |
| Storefront pickup list UX, pickup form | Theme | Existing |
| Order record, verification, preparation, driver, POD, receipts, labels, reports, retention | Theme | Kaya/CLA-specific workflow and legal records |
| Decision: when to submit, what counts as verified/ready | Theme | Business policy |

**Transport adapter:** the theme calls a small interface (`kaya_order_flowhub_submit`, `kaya_order_flowhub_status`, `kaya_order_flowhub_customer`) that uses `WP_MCP_AI_FlowHub_Client` / order service when the NV oOS Pro toolkit is active on the site, and otherwise falls back to a direct HTTPS implementation in the theme using the same option keys and proxy settings (because Kaya production currently runs the standalone "Flowhub Inventory Sync v1.5" plugin rather than the Pro toolkit). Phase 0 confirms which path production will use; the adapter keeps the theme shippable either way.

---

## 5. Flowhub toolkit enhancements (NV oOS Pro)

### 5.1 OAuth2/Auth0 and proxy-aware transport

In `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php`:

- New settings keys in `wp_mcp_ai_flowhub_toolkit_settings` (secrets encrypted with the toolkit's existing encryption-at-rest helper used for `flowhub_key`):
  - `oauth_enabled` (bool)
  - `oauth_client_id`, `oauth_client_secret`
  - `oauth_token_url` — default `https://flowhub.auth0.com/oauth/token` (confirm exact audience/tenant in Phase 0)
  - `oauth_audience`
  - `store_id` (Orders API `store_id` query parameter)
  - `location_import_id` (Orders v1 `importId`; the Order Ahead location identifier where applicable)
  - `postback_secret`
  - `order_sync_interval` (default 5 min)
- New `api_root_url()` helper: derive `https://api.flowhub.co/` from `base_url` (`https://api.flowhub.co/v0/`) because Order Ahead and Orders v1 live at the root, not under `/v0/`. Do not hard-code a second base URL.
- New `oauth_token()`: `wp_remote_post()` to the token URL with `grant_type=client_credentials`, client id/secret and audience; cache the token in a non-autoloaded transient (`mcp_ai_flowhub_oauth_token`) for `expires_in − 60s`; use a short lock transient (`mcp_ai_flowhub_oauth_lock`) to prevent concurrent token requests; refresh once on HTTP 401; never log the token.
- New request helper `request_json( $method, $path, $body = null, $auth = 'key' )`:
  - supports `GET`, `POST`, `PATCH`, `PUT`;
  - `auth = 'key'` sends `clientId` + `key` headers (legacy v0 endpoints);
  - `auth = 'oauth'` sends `Authorization: Bearer <token>`;
  - applies the proxy **per request**: register the `http_api_curl` callback immediately before the call and `remove_action()` it in a `finally` block (fixes the existing global-hook leak); proxy-aware for both `api.flowhub.co` and the Auth0 token endpoint;
  - keeps the 5 req/s throttle, 3 retries with backoff on network/5xx, response size cap, and `last_error`/`last_response_code` accessors.
- `check_connection()` extended to return a structured status: legacy read (`GET /v0/locations/{locationId}/inventoryNonZero?limit=1`) and OAuth read (`GET /v1/customers?limit=1` with the bearer token), plus whether the proxy is in use / reachable (error text must say when egress appears blocked and whether a proxy is configured). Note: root `/health`, `/version` and `/authTest` return `404 default backend - 404` on `api.flowhub.co` (probed 2026-12-16) — do not use them as health checks. The proxy stays optional per environment: direct egress when the caller host is already US-accepted, Webshare proxy otherwise.

### 5.2 Client methods

| Method | Endpoint | Auth | Used by |
|---|---|---|---|
| `create_order_ahead( array $order )` | `POST /order-ahead/v0/create` | oauth | Order service, `flowhub_order_create` tool |
| `get_order_status( string $order_id )` | `GET /order-ahead/v0/orderStatus/{orderId}` | oauth | Status poll, postback verify-then-pull, tools |
| `patch_order( string $order_id, array $order )` | `PATCH /orders/{orderId}` | oauth | Order service (window/note updates; ability to cancel TBD) |
| `trigger_order_postback( string $order_id )` | `POST /orderPostback/{orderId}` | oauth | Diagnostics / status refresh |
| `get_orders_by_location( string $import_id, array $args )` | `GET /v1/orders/findByLocationId/{importId}` | oauth/key | Nightly reconciliation |
| `get_orders_by_customer( string $customer_id )` | `GET /v1/orders/findByCustomerId/{customerId}` | oauth/key | Reconciliation, support |
| `find_customer_by_phone( string $phone )` | `GET /v1/customers/findByPhoneNumber` | oauth/key | Customer dedupe before create |
| `get_customer( string $customer_id )` | `GET /v1/customers/{customerId}` | oauth/key | Verification record lookup |
| `create_customer( array $data, string $store_id = '' )` | `POST /v1/customer?store_id=` | oauth/key | Verification write (medical ID, address) |
| `update_customer( string $customer_id, array $data, string $store_id = '' )` | `PUT /v1/customer/{customerId}?store_id=` | oauth/key | Verification write |
| `auth_test()` | cheap read-only GET: `/v1/customers?limit=1` (or `/v0/locations/{id}/inventoryNonZero?limit=1`) | oauth / key | Settings "Test connection" (root `/authTest`, `/health`, `/version` return `404`) |

**Payload validator** (`validate_order_ahead_payload()`), reused by the tool and the service:

- required: `externalCreatedAt` (ISO-8601 with offset), `customer` (at least one identifying field), `orderItems` ≥ 1;
- `orderType` ∈ `delivery|pickup|kiosk`; `address` required when `delivery` (`street1`, `city`, `state`, `zip` per spec — see Q4/Q5 for Jamaican addresses);
- `quantityPurchased ≥ 1`; `productId` present;
- `customer.phone` normalised to E.164 (Jamaican `876`/`658` numbers → `+1876…`); `medRecOrBoth` ∈ `med|rec|both`; `medId` required when medical; `medExp` required when `medId` is set;
- reject unknown keys (fail closed) and never send `fees`/`loyaltyPointsInPennies` until confirmed;
- `productId` resolution strategy: configurable `flowhub_product_id_field` (`product_id` UUID default | `variant_id` | numeric id if Flowhub supplies one); log and surface the resolved value.

### 5.3 Order service, outbox and idempotency

New class `WP_MCP_AI_FlowHub_Order_Service` (`addons/pro/includes/class-wp-mcp-ai-flowhub-order-service.php`):

1. `enqueue( array $order, array $meta )` — writes a row to `wp_mcp_ai_flowhub_orders` with `sync_status = queued`, unique `external_ref` (the Kaya `KP-…` reference), payload hash, and an `wp_mcp_ai_flowhub_order_events` row `queued`.
2. `flush( $id )` — Action Scheduler single action (retry on `as_schedule_single_action`), row-level lock via `GET_LOCK`/`UPDATE … WHERE sync_status = 'queued'`; calls `create_order_ahead()`; on success stores `flowhub_order_id` + `status` + event `created`; on deterministic 4xx stores `failed` with message (no blind retry); on network/5xx re-queues with exponential backoff (1 min, 5 min, 15 min, hourly; max attempts configurable, alert after 5).
3. Idempotency: before a retry, if a previous attempt may have reached Flowhub, call `get_order_status` only if an `orderId` exists; otherwise rely on `externalId` + `externalCreatedAt` and Flowhub's dedupe behaviour (confirm in Phase 0). Never create a second order if a Flowhub order exists for the same `external_ref` in the nightly reconciliation.
4. `refresh_status( $flowhub_order_id )` — reads `get_order_status`, appends an event, updates the row, fires `do_action( 'wp_mcp_ai_flowhub_order_status_changed', $order, $old, $new, 'poll' )`.
5. `handle_postback( WP_REST_Request $request )` — see §5.5.
6. `reconcile( $import_id, $since )` — pulls `get_orders_by_location`, upserts rows, flags mismatches; run nightly and on demand (`wp mcp-ai flowhub order reconcile`).
7. `poll_open_orders()` — Action Scheduler recurring (`order_sync_interval`) over rows in non-terminal statuses (`new`, `started`, `ready`, `inQueue`, `inTransit`), capped per run.

### 5.4 Storage

New tables created by `dbDelta` on upgrade (schema version option `wp_mcp_ai_flowhub_orders_db_version`):

```sql
CREATE TABLE {$wpdb->prefix}mcp_ai_flowhub_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  external_ref VARCHAR(64) NOT NULL,           -- Kaya reference / customer.externalId
  connection_id VARCHAR(64) NULL,              -- Remote Sites connection scope
  flowhub_order_id VARCHAR(64) NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'queued',-- queued|created|new|started|ready|inQueue|inTransit|delivered|sold|unableToComplete|unableToVerify|deleted|failed
  sync_status VARCHAR(16) NOT NULL DEFAULT 'queued',
  order_type VARCHAR(12) NOT NULL DEFAULT 'pickup',
  customer_external_id VARCHAR(64) NULL,
  location_ref VARCHAR(64) NULL,
  total_minor_units BIGINT NULL,               -- Flowhub JMD whole units quirk documented
  currency CHAR(3) NOT NULL DEFAULT 'JMD',
  payload_hash CHAR(64) NOT NULL,
  payload LONGTEXT NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_error TEXT NULL,
  next_attempt_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  synced_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY connection_external_ref (connection_id, external_ref),
  KEY external_ref (external_ref),
  KEY flowhub_order_id (flowhub_order_id),
  KEY status_sync (status, sync_status),
  KEY next_attempt_at (next_attempt_at)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}mcp_ai_flowhub_order_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_row_id BIGINT UNSIGNED NOT NULL,
  flowhub_order_id VARCHAR(64) NULL,
  event_name VARCHAR(48) NOT NULL,             -- queued|created|status|postback|reconcile|error|patch
  status VARCHAR(24) NULL,
  source VARCHAR(16) NOT NULL,                 -- api|postback|poll|reconcile|cli|tool
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  data LONGTEXT NULL,                          -- exact canonical JSON string, PII minimised
  data_hash CHAR(64) NOT NULL,                 -- sha256 of the exact data string
  prev_hash CHAR(64) NULL,
  hash CHAR(64) NOT NULL,
  occurred_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY order_row_id (order_row_id),
  UNIQUE KEY dedupe (order_row_id, event_name, status, hash),
  KEY occurred_at (occurred_at)
) {$charset_collate};
```

`data_hash = hash('sha256', data)` and `hash = hash('sha256', prev_hash . '|' . occurred_at . '|' . event_name . '|' . status . '|' . data_hash)` — same chain concept as the theme ledger (implementation-plan §3.3). Retention of toolkit rows is deployment-configurable (default 24 months, terminal rows only) since the legal record lives in the theme; no auto-purge until Phase 4 confirms.

### 5.5 Postback REST receiver

Route: `POST /wp-json/mcp-ai-pro/v1/flowhub/order-postback` (namespace follows existing Pro REST routes; verify pattern in `addons/pro/includes/rest/`), public route (`permission_callback` performs verification, never `__return_true`).

Handling order (defence in depth):

1. Rate limit by remote IP hash (e.g., 60/min) with a transient.
2. If Flowhub signs postbacks: verify `X-Flowhub-Signature` = HMAC-SHA256(raw body, `postback_secret`) with `hash_equals`, require timestamp header within `postback_tolerance_seconds` (default 300). If the contract turns out unsigned: require an unguessable token in the `postbackUrl` path/query (`?token=<32 random bytes>`), compare with `hash_equals`, and optionally an IP allowlist — but still never trust the body.
3. Parse JSON minimally to extract `orderId` (and status). Store an event `postback_received` with verification flag.
4. **Verify-then-pull:** call `get_order_status( orderId )` against Flowhub with OAuth2; commit the status returned by Flowhub (not the postback body). If the call fails, respond 200 (so Flowhub does not hammer) and leave the row for the poll job; log the failure event.
5. Dedupe by unique key; fire `wp_mcp_ai_flowhub_order_status_changed`.
6. Always return 200 with `{ received: true }` for valid requests; 401/403 for failed verification; 400 for malformed JSON.

Inbound payloads are logged with PII minimised (order id, status, hashes), never the full body.

### 5.6 Tools, abilities, REST and WP-CLI

New tools under `addons/pro/includes/tools/flowhub/` (follow `mcp-ai-wpoos-toolkit-creation` conventions: canonical envelope — success array or `WP_Error`, never `array( 'success' => false )`; two-gate sanitisation; `get_slug()`, `get_definition()`, capability):

| Tool slug | Actions | Capability | Notes |
|---|---|---|---|
| `flowhub_orders` | `list`, `get`, `reconcile` | `manage_options` (list: `edit_posts`? keep `manage_options`) | Reads local cache; pagination; filters status/date/location/ref |
| `flowhub_order_status` | `get` | `manage_options` | Local + optional live refresh; returns status + recent events |
| `flowhub_order_create` | `create` | `manage_options`; requires `confirm=true` after a `dry_run=true` preview | Validates payload; queues via the order service; refuses duplicate `external_ref` |
| `flowhub_customer_lookup` | `by_phone`, `by_id`, `by_email` | `manage_options` | Uses Orders v1 customer endpoints |
| `flowhub_customer_sync` | `create`, `update` | `manage_options`; `dry_run` default true, `confirm=true` to write | Optional verification write (medical ID, address) |

Existing `flowhub_settings` gains a "Test connection" result covering OAuth + proxy, and new fields. Mirror the new tools as WP Abilities (the NV oOS ability layer derives from the tool registry; confirm naming conventions with the existing toolkit) and expose via the existing toolkit MCP server and REST `POST /tools`.

WP-CLI (`class-wp-mcp-ai-flowhub-cli.php`): `wp mcp-ai flowhub order create --file=<json> [--dry-run]`, `order status <id>`, `order list [--status=]`, `order sync <id>`, `order reconcile --location=<importId> --since=<date>`, `auth test`.

### 5.7 Settings and admin

- **Configuration tab** additions: OAuth2 section (enable, client ID, client secret, token URL, audience), store ID, location import ID, postback secret (generate button), order sync interval, proxy section (already exists; add "Test proxy" and show it applies to OAuth + orders).
- **Overview tab**: pending/failed order sync counts, last reconcile, last successful Order Ahead call, proxy status.
- Secrets are masked on display; saving without changing a secret leaves it untouched; all fields whitelisted on save and ability-gated.

### 5.8 Reconciliation

Nightly Action Scheduler job + manual `reconcile`:
- pulls `get_orders_by_location( location_import_id, since = last_reconcile − 1 day )`;
- matches by `flowhub_order_id` or `externalId`/`external_ref`;
- reports: in Flowhub not in toolkit (imports as event `reconcile_external`), in toolkit not in Flowhub (flagged `sync_status = missing_in_pos`), status drift (append event `reconcile_drift`);
- exposes results to the theme through the order event stream so the Kaya manager workspace can flag mismatches.

### 5.9 Tests

- Unit (PHPUnit, `pre_http_request` mocks): OAuth token acquisition/caching/401-refresh, proxy hook add/remove isolation, payload validation matrix (missing fields, bad enum, E.164, medId/medExp rules, delivery address requirement, product id field selection), order service transitions (queued → created → status), retry/backoff and max attempts, postback verification (good signature, bad signature, stale timestamp, replay dedupe, unsigned fallback token), reconcile drift detection, tools' canonical envelope and sanitisation (the two custom PHPCS sniffs must pass).
- Static: `composer run lint` (WPCS + the two WPAI sniffs) and `composer run lint:compat` (PHP 8.1–8.4).
- Integration (staging/Flowhub test credentials if Flowhub provides one): create → status → postback → reconcile; otherwise documented manual checklist with `wp mcp-ai flowhub ...` commands and captured responses.

### 5.10 Files

| File | Change |
|---|---|
| `addons/pro/includes/class-wp-mcp-ai-flowhub-client.php` | OAuth2, proxy-per-request, `request_json()`, new methods, `api_root_url()`, validator |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-order-service.php` | **New** — outbox, create/status/patch, retries, poll, reconcile |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-orders-store.php` | **New** — schema + repository + event ledger |
| `addons/pro/includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php` | **New** — REST route, verification, verify-then-pull |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-orders.php` | **New** |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-status.php` | **New** |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-create.php` | **New** |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-customer-lookup.php` / `-customer-sync.php` | **New** |
| `addons/pro/includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-settings.php` | New fields + test connection |
| `addons/pro/includes/tools/flowhub/init.php` | Register new tools |
| `addons/pro/includes/class-wp-mcp-ai-flowhub-cli.php` | New subcommands |
| `addons/pro/includes/tools/flowhub/README.md` | Document new tools |
| `tests/` (Flowhub order tests) | **New** test files per repo conventions |

---

## 6. kaya-theme enhancements

> All theme work lands in the `nvdigitalsolutions/kaya-theme` repo on a feature branch → PR into `main`, deployed to staging3 from the branch tip, then production after sign-off (per `kaya-ops`). Do not commit to `main` directly; never edit theme files over SSH on production. Version bump once per merged PR (current `0.8.23`).

### 6.1 Order records and event ledger

New shared schema (installed with `dbDelta` on `after_setup_theme` when option `kaya_orders_db_version` is behind; theme has no activation hook):

- `{$wpdb->prefix}kaya_orders`: `id`, `ref` (unique, `KP-YYMMDD-XXXX` preserved), `type` (`pickup|delivery`), `status`, `house`, customer fields (`name`, `email`, `phone_e164`, `phone_raw`, `external_id`), `flowhub_order_id`, `flowhub_status`, `flowhub_sync` (`pending|synced|failed|manual`), `flowhub_last_error`, `requested_date`, `requested_window`, `fulfillment_start`, `fulfillment_end`, `notes`, `total_jmd`, `currency` (`JMD`), `verified_at/by`, verification fields (`call_done`, `address_confirmed`, `proof_type`, `proof_ref`, `id_checked`, `recommendation_type`, `recommendation_ref`, `verification_notes`), `packed_at/by`, `exit_labels_printed`, `exit_label_ref`, `seal_ref`, `ready_at/by`, `driver_id`, `dispatched_at`, `delivered_at`, `pod_summary`, `payment_method`, `payment_amount_jmd`, `payment_ref`, `receipt_sent_at`, `receipt_message_id`, `closed_at/by`, `flowhub_sale_ref`, `retention_until` (DATE), `legal_hold` (TINYINT), `created_at`, `updated_at`, `created_ip_hash`, `version` (optimistic lock).
- `{$wpdb->prefix}kaya_order_events`: `id`, `order_id`, `seq`, `event`, `status_from`, `status_to`, `actor_id`, `actor_role`, `source` (`web|admin|driver|flowhub|system`), `occurred_at` (UTC), `data` (JSON, PII-minimised), `prev_hash`, `hash`, unique `(order_id, seq)`.
- `{$wpdb->prefix}kaya_order_evidence`: `id`, `order_id`, `kind` (`pod_photo|proof_of_address|exit_label|receipt_pdf|delivery_note|signature`), `file_path` (relative to private dir), `original_name`, `mime`, `bytes`, `sha256`, `captured_at`, `captured_by`, `meta` (JSON: GPS if captured, device UA hash), `expires_at` (NULL until retention passes), `deleted_at` (only via purge).
- `{$wpdb->prefix}kaya_drivers`: `id`, `user_id` (NULL), `name`, `phone`, `psra_licence_no`, `licence_expiry`, `status` (`active|suspended|inactive`), `approved_by`, `approved_at`, `notes`.
- `{$wpdb->prefix}kaya_reports`: `id`, `report_date`, `report_type` (`daily_delivery`), `house`, `file_path`, `sha256`, `generated_at`, `generated_by`, `emailed_at`, `recipients`, `message_id`, `attempts`, `last_error`, `meta`.

**Event ledger functions** (in `inc/orders.php`): `kaya_order_add_event( $order_id, $event, $args )` computes `seq = max + 1`, `data_hash = sha256( data )`, `prev_hash`, `hash = sha256( prev_hash | occurred_at | event | status_from | status_to | data_hash )`; append-only (no update/delete function exposed); `kaya_order_verify_chain( $order_id )` for the integrity job.

**Guarded transitions:** `kaya_order_transition( $order_id, $new_status, $context )` checks allowed transitions, capabilities, prerequisite fields, and optimistic `version`; writes the order row and the event in one transaction where supported, or with a compensating event on failure. Every path into a status goes through it (intake, admin actions, driver page, Flowhub sync).

**Reference:** keep `KP-YYMMDD-XXXX`; it becomes `customer.externalId` and `external_ref`. If the same visitor submits twice, both are stored as separate orders (dedupe only on rate limit).

### 6.2 Intake → Flowhub submission

- Extend `template-parts/pickup-request.php` with a **fulfilment choice** (Pickup at house / Delivery) — delivery reveals address fields (street1, street2, city/parish, postcode if any) and shows delivery-area rules once confirmed; non-deliverable houses do not offer it. All existing Turnstile/honeypot/nonce handling stays.
- `kaya_pickup_submit()` gains, after validation and before the emails:
  1. `kaya_order_create_from_pickup( $payload, $lines, $fulfillment )` — inserts the `kaya_orders` row (`status = received`), emits `created` event, stores `house`, requested window (parsed to `fulfillment_start`/`end` with America/Jamaica timezone), totals in whole JMD computed server-side from the catalogue (never from the client), and customer phone normalised to E.164 (keep raw too).
  2. `kaya_order_flowhub_submit( $order_id )` — builds the Order Ahead payload:
     - `externalCreatedAt` = order `created_at` in ISO-8601 with offset;
     - `customer.externalId` = `KP-…` ref; `firstName`/`lastName` split from the single name field (first token / remainder); `phone` E.164; `email`; `birthDate` only if collected (not in the current form — confirm whether Order Ahead requires it for pickup; Q2);
     - `orderType` = `pickup` or `delivery`; `address` for delivery;
     - `orderItems[]`: resolve each line to `productId` using `product_id` (UUID) — configurable field per §5.2; `quantityPurchased` = line quantity; note Flowhub stock re-check: item must still be in stock at that house at submit time (reuse `kaya_pickup_unavailable_lines()` logic);
     - `requestedFulfillmentTimeStart`/`End` from the chosen date + window;
     - `postbackUrl` = toolkit REST postback URL (or theme fallback endpoint) with token query;
     - `customerNote` = customer notes (sanitised); no `fees`, no loyalty points.
  3. If the toolkit/transport returns an order id synchronously (short timeout, e.g. 8 s), store `flowhub_order_id`, `flowhub_status`, `flowhub_sync = synced`, event `flowhub_linked`. Otherwise leave `flowhub_sync = pending` and schedule an Action Scheduler single action (`kaya_order_flowhub_retry`, 1 minute, backoff) — **the order and the customer confirmation email never depend on Flowhub being up**.
  4. Emails: keep both existing emails (house + customer) with the same reference; the house email adds a line "POS sync: pending/synced (Flowhub order …)". Trigger the existing `do_action( 'kaya_pickup_request_sent', $reference, $payload, $sent )` after the order exists so integrations/analytics don't break.
- Abilities `kaya/submit-pickup-request` continue to work unchanged; add `fulfillment` passthrough in its input schema.
- Phone submission / walk-in: manager "New order" form in the workspace creates the same record (`source = admin`) and submits.

**Flowhub transport adapter (`inc/orders-flowhub.php`):**

- `kaya_flowhub_transport()` returns `toolkit` when `class_exists( 'WP_MCP_AI_FlowHub_Client' )` (and the order service class exists) or `direct` otherwise.
- `toolkit`: construct client from `wp_mcp_ai_flowhub_toolkit_settings` or the active Remote Sites Flowhub connection (including proxy fields); call the toolkit order service so the outbox/event ledger is shared.
- `direct`: `wp_remote_post()` with `Authorization: Bearer` (OAuth2 token cached in a theme transient) or `clientId`/`key` headers for legacy calls, with the same `http_api_curl` proxy closure scoped per request, reading the same proxy option names (`proxy_enabled`, `proxy_url`, `proxy_username`, `proxy_password`) plus theme options for credentials (`kaya_flowhub_oauth_*`, `kaya_flowhub_client_id`, `kaya_flowhub_key`, `kaya_flowhub_store_id`, `kaya_flowhub_location_import_id`) — never hard-coded, never in the repo.
- Both paths write the same events so the workflow code is transport-agnostic.
- `kaya_order_flowhub_status( $order_id )`, `kaya_order_flowhub_patch()` (window/note), `kaya_order_flowhub_customer()` (verification write when supported).

### 6.3 Manager order workspace

- Admin menu **Kaya Orders** (top-level, cap `kaya_view_orders`), screens:
  - **Orders** list: filters (status, house, type, date range, sync state, search ref/name/phone), columns (ref, type, house, customer, requested time, total JMD, status, Flowhub status/sync, driver, age), bulk-free (no destructive actions), CSV export.
  - **Order detail**: header (ref, status pill, Flowhub link/id), workflow stepper (received → verified → prepared → ready → dispatched → delivered → closed), action forms per step, event timeline, evidence gallery (private, authenticated `admin-post.php?action=kaya_order_evidence&id=…` with nonce + capability), sync panel (submit/retry/pull status, last error), notes.
  - **Drivers**: roster CRUD (PSRA licence no, expiry, status, approved by/at), expiry warnings.
  - **Reports**: daily report list, resend, download, "Generate & send today's report".
  - **Settings**: CLA Authority email(s), report time, retention years (fixed 7, read-only), house delivery toggles, Flowhub connection test.
- Every action: capability check (`kaya_manage_orders`, `kaya_assign_drivers`, `kaya_close_orders`, `kaya_manage_drivers`, `kaya_send_reports`, `kaya_view_orders`), nonce, `sanitize_*`/`esc_*`, event recorded with actor.
- Capabilities mapped to administrator + `shop_manager` on install; custom capability for drivers only if driver logins are adopted (v1 driver page is tokenised, no account needed).

### 6.4 Customer verification gate

- Form fields (all recorded in `kaya_orders` and as a `verified` event): "Customer called" (checkbox + timestamp), call outcome, address confirmed (bool), proof-of-address type (`utility_bill|bank_statement|government_letter|lease|other|not_applicable`) + reference/notes (a scan can be uploaded to evidence kind `proof_of_address`), government photo ID checked (bool), recommendation/medical card checked (`rec|med|both` + reference), age 18+ confirmed (bool), verified-by user.
- Gate: `verified` requires call + address confirmed + ID checked + age 18+ + (delivery) proof type; cannot reach `ready` for delivery until verified.
- Optional Flowhub customer write (`create_customer`/`update_customer`) to "store it in the POS system": maps name, phone, email, DOB if known, `medId`/`medIdExpiration` (recommendation reference + expiry), `stateId`/`stateIdExpiration` (ID reference — note the API is US-shaped: `state` is a 2-letter abbreviation; use `JA` for Jamaica if accepted, otherwise store the verification only in Kaya and record the Flowhub limitation — Q5). If the write fails, keep the Kaya record and flag "POS customer not updated".
- Age rule: use **18+** everywhere in the verification UI (Dangerous Drugs (Amendment) Act 2015) and fix `config/checkout-rules.json` profiles from 21 to 18 in the same PR after client confirmation (Q12).

### 6.5 Preparation, exit labels, exit bag

- Checklist form: each line ticked as picked, exit label printed (per line or per package "where applicable"), bag sealed (seal/ref optional), prepared-by user, timestamp; `prepared` event.
- **Exit label** (`inc/order-labels.php`): generate a printable label (PDF or print-ready HTML with a "Print labels" button; PDF if the PDF pipeline from §6.9 is available) per order/line with: "KAYA HERB HOUSE — EXIT LABEL", order ref, house, date/time, customer name, product name, SKU/variant, quantity, total, licence text as required by the client/CLA, and a QR code encoding the order ref (no PII beyond ref). Confirm the exact CLA label spec in Phase 0 (Q7).
- Template override for the confirmation email remains optional; change only what is required.

### 6.6 Ready, driver roster and assignment

- **Driver roster**: record name, phone, PSRA licence number, licence expiry, status, approved by/at, notes. Roster is admin-only. Assignment UI offers only `status = active` and `licence_expiry >= today`; an expired/unapproved driver is blocked with a clear message. Initial roster seeded with the two officers the client named (Loren Hardware & Blaine Rose) — **only** after the client supplies licence numbers/expiry (Q10).
- **Ready action**: manager presses "Mark ready" → checks verified + prepared (delivery: driver assigned and valid) → `ready` event → optional `PATCH` of the Flowhub order (if supported) and fires status sync.
- **Dispatch**: on "Driver left" (or driver acknowledging pickup on the driver page), set `dispatched` and event; sync Flowhub lifecycle where the API allows status changes (the Order Ahead status is mostly driven by POS; confirm whether `PATCH /orders/{orderId}` or POS actions drive `ready`/`inTransit` — Q3). If Flowhub statuses are only driven by the POS, the Kaya `ready`/`dispatched` remain the operational truth and the reconciliation records the difference rather than blocking the workflow.

### 6.7 Driver proof-of-delivery page

- **Tokenised link** minted when the order becomes `ready` (and re-minted on reassignment): `random_bytes(32)` token stored hashed with `(order_id, driver_id, expires_at = now + 48h, single_use=false, max_submissions=5)`; link is `/delivery/?kaya_delivery=<token>` (rewrite or query var handled in `inc/orders-templates.php`), sent to the driver by the manager (copy/WhatsApp/SMS via existing channels) — no driver account.
- **Mobile-first page** (`page-driver-delivery.php`, noindex): shows order ref, customer name, delivery address, items + quantities (no prices unless needed for payment collection — show total and payment method), house contact, and a checklist:
  - ID verified against the order name;
  - customer/recipient present and 18+ confirmed;
  - address matches the confirmed delivery address;
  - payment collected (if cash on delivery: amount + method; if prepaid: "paid");
  - delivery photo(s): `<input type="file" accept="image/*" capture="environment" multiple>` (camera-first on mobile); 1–5 photos, max 8 MB each, JPEG/PNG/WebP.
  - optional signature (canvas → PNG) — confirm whether CLA wants it; store as evidence kind `signature` if enabled.
- **Server-side handling** (`inc/order-pod.php`, `admin-post.php` action `kaya_driver_pod`):
  - validate token (hash lookup, expiry, order status `dispatched` or `ready`), rate limit per token;
  - validate file type with `wp_check_filetype_and_ext` + `getimagesize`; re-encode via `wp_get_image_editor()` (strips EXIF metadata after reading GPS; resize longest edge to 1600 px, JPEG 80) — store the processed image; keep original hash before re-encode? Simpler: store the processed image and record its sha256; optional GPS from EXIF stored in `meta`;
  - move to private directory `WP_CONTENT_DIR . '/kaya-orders-private/<YYYY>/<MM>/<ref>/'` (deny direct access via `.htaccess` `Require all denied` + `index.php`, plus a web config note for nginx if ever moved); generate opaque filenames; record `kaya_order_evidence` row;
  - transition order to `delivered` (only if all required checklist items pass) with event; notify manager (email + admin notice); show a thank-you page.
- **Manager review**: POD panel in order detail shows photos (authenticated handler streams the file with correct MIME), checklist answers, GPS if present; manager can accept or raise an exception (`unable_to_complete`) with a reason.

### 6.8 Close, payment reconciliation and receipt

- **Close form** (cap `kaya_close_orders`): payment method (`cash|carte|bank_transfer|paid_online|comp`), amount collected (whole JMD), payment reference, driver return confirmed, POS transaction/sale reference (`flowhub_sale_ref`), notes. Gate: requires `delivered` (or `ready` for pickup collected at counter); requires a receipt email to have been sent or scheduled; sets `closed` + event + `retention_until = closed_at + 7 years`.
- **Receipt email**: branded template (reuse the NDS email wrapper used by Woo emails; `kaya_receipt_email_html()`), includes order ref, items, quantities, total JMD, payment method/amount, Flowhub receipt/sale reference (if available), house contact; sent via `wp_mail()` (WP Mail SMTP already active on the site); log `receipt_message_id` and `receipt_sent_at`; "Resend receipt" action allowed (each resend is an event).
- Flowhub completion: the POS sale is performed by the manager in Flowhub (Order Ahead orders remain in the Flowhub queue until completed at the POS); status `sold` arrives by postback/poll. If Flowhub is still not `sold` when the manager closes, mark `closed` with `flowhub_status = pending_sold` and let reconciliation update; never block the close on Flowhub.
- Pickup closure: for pickup orders the counter collects payment and completes the POS sale; the same close form applies with `delivered_at`/`dispatched_at` optional.

### 6.9 Daily report to the Authority

- **Report contents** (one combined PDF per day per house, or one combined across houses — confirm with the Authority, Q6):
  1. Summary table: date, house, order ref, type, Flowhub order/sale ref, customer name, delivery address (for delivery), requested/actual times, driver name + PSRA licence, item count, total JMD, payment method, status (closed/delivered/exception).
  2. Per-delivery receipt page: order details, items, quantities, totals, verification timestamp/staff, exit label/ref, packing/seal ref, POD timestamp + thumbnail(s) + sha256 reference, receipt sent timestamp, manager close timestamp.
  3. Exceptions section: unable to verify / unable to complete / cancelled orders with reasons.
- **Generation** (`inc/order-reports.php`): build HTML and convert to PDF. Phase 0 spike decides the PDF engine: (a) bundle a Composer dependency in the kaya-theme repo (e.g., `dompdf/dompdf`) — self-contained, works on SiteGround PHP 8.2; (b) reuse an existing NV oOS Pro PDF service if one is callable outside a tool context; (c) print-optimised HTML fallback (not sufficient for unattended email). Recommendation: (a) unless (b) proves clean.
- **Scheduling**: Action Scheduler recurring action `kaya_daily_delivery_report` at 23:45 America/Jamaica (Action Scheduler ships with WooCommerce; WP-Cron fallback if absent) plus a "Send today's report" button. Only includes orders whose `closed_at` (or `delivered_at` for exceptions) falls on the report date.
- **Delivery**: recipients from `kaya_cla_report_email` (comma-separated, filterable `kaya_cla_report_recipients`); until set, the report is generated, stored and marked "dry-run" (no email) with an admin notice. Attach the summary PDF (and receipts inside it to stay under mail size limits; if photos make it too large, include photos at reduced resolution and link to the full evidence inside the stored report). Send via `wp_mail()` (SMTP), record `message_id`, `emailed_at`, attempts; on failure retry with backoff and alert the admin; manual resend keeps the original file/hash.
- **Storage**: report PDF + sha256 in `kaya_reports` + private directory; retention for 7 years alongside the orders.

### 6.10 Seven-year retention and integrity

- `retention_until` = `closed_at + 7 years` (use `strtotime( '+7 years', … )` in UTC; display date). Legal hold (`legal_hold = 1`) blocks purge regardless.
- **No delete UI** anywhere for orders/events/evidence/reports. Order "cancel" is a status, not a deletion. Closed orders are immutable except for appended events (notes, corrections).
- **Purge CLI only**: `wp eval-file tools/purge-expired-orders.php -- --dry-run` (default dry-run) deletes rows + files only when `retention_until < today` and `legal_hold = 0`; logs a purge event/report. Because SiteGround's shell caps file writes, run purge/report scripts through PHP streaming or WP-CLI with stdout, not huge server-side files (see `kaya-ops`).
- **Integrity job** (weekly, Action Scheduler): recompute sha256 of every evidence file, verify each order's event hash chain, verify report hashes; any mismatch raises an admin notice + email alert and logs a `integrity_failed` system event. Results shown in Reports → Health.
- **Backups**: SiteGround backups cover the DB and `wp-content`; the private directory must be included (confirm with SiteGround) or exported monthly to a client-controlled archive. Document the restore procedure in the runbook.
- Retention schedule documented in the privacy policy (purpose: CLA compliance; period: 7 years; categories: customer identity/contact, address, verification references, delivery evidence, receipts, reports).

### 6.11 Privacy, data protection and compliance

- Update the privacy-policy draft (`projects/kaya/PRIVACY-POLICY.md`, page 5108 via `tools/seed-privacy-policy.php`/`tools/publish-privacy-policy.php`) to state that pickup and delivery orders are **stored** in the site database and private storage for 7 years to meet CLA record-keeping requirements, what categories of data are stored (including delivery photos and verification references), who can access them, and how data-subject requests are handled (subject to the legal retention obligation).
- Remove the "not stored in the DB (only a rate-limit transient)" wording.
- WordPress privacy hooks: export includes the customer's order records; erase requests anonymise PII where legally permitted but **retain** the compliance record until retention expiry (document this in the privacy policy).
- Data minimisation: event `data` and logs never include full card numbers, tokens, or photos; IP addresses stored hashed; evidence access logged.
- Jamaica DPA 2020: confirm the registered data controller details are on the site and that the security measures (access control, hashing, private storage, breach notification contact) are described in the policy.

### 6.12 Agent abilities

Add to `inc/pickup-abilities.php` (or a new `inc/orders-abilities.php`), category `kaya_orders`, all requiring login + capability (not just `read`):

| Ability | Capability | Notes |
|---|---|---|
| `kaya/list-orders` | `kaya_view_orders` | Filters: status, house, type, date range |
| `kaya/get-order` | `kaya_view_orders` | Order + events + evidence metadata (no binary) |
| `kaya/verify-order` | `kaya_manage_orders` | Mirrors verification form fields |
| `kaya/mark-order-prepared` | `kaya_manage_orders` | Checklist fields |
| `kaya/mark-order-ready` | `kaya_manage_orders` | Optional driver id; enforces gate |
| `kaya/assign-driver` | `kaya_assign_drivers` | Validates roster status/expiry |
| `kaya/close-order` | `kaya_close_orders` | Payment + receipt |
| `kaya/send-daily-report` | `kaya_send_reports` | Dry-run flag; resend |
| `kaya/order-flowhub-retry` | `kaya_manage_orders` | Re-queue POS submission |

All abilities return canonical envelopes (WP_Error on failure) and record the acting user from the execution context.

### 6.13 Files, options and hooks (planned)

| File | Purpose |
|---|---|
| `inc/orders.php` | Schema, repository, state machine, event ledger, hash chain |
| `inc/orders-flowhub.php` | Transport adapter (toolkit/direct), payload builder, OAuth token cache, retry scheduling |
| `inc/orders-admin.php` | Admin menus, list/detail screen renderers, action handlers |
| `inc/orders-verification.php` / `inc/orders-preparation.php` | Step forms + gates |
| `inc/order-drivers.php` | Driver roster + assignment rules |
| `inc/order-pod.php` | Driver token page handler, upload pipeline, evidence store |
| `inc/order-labels.php` | Exit label HTML/PDF |
| `inc/order-receipt.php` | Receipt email template + send/resend |
| `inc/order-reports.php` | Daily report builder, PDF, email, archive |
| `inc/order-retention.php` | Retention, legal hold, purge CLI hook, integrity jobs |
| `inc/orders-abilities.php` | WP Abilities |
| `inc/orders-templates.php` | `template_include` for `/delivery/` page |
| `inc/orders-settings.php` | Options screen (CLA email, delivery toggles, Flowhub test) |
| `page-driver-delivery.php` | Mobile POD template |
| `template-parts/pickup-request.php` | Fulfilment choice + address fields (edit) |
| `inc/pickup-request.php` | Persist order + submit + events (edit) |
| `inc/pickup-abilities.php` | `fulfillment` passthrough (edit) |
| `config/checkout-rules.json` | Age 18 fix after confirmation (edit) |
| `assets/css/orders-admin.css`, `assets/js/driver-pod.js` | UI |
| `tools/purge-expired-orders.php`, `tools/seed-drivers.php` | CLI utilities |

**Options:** `kaya_orders_db_version`, `kaya_orders_enabled` (feature flag), `kaya_orders_shadow_mode`, `kaya_orders_flowhub_enabled`, `kaya_order_retention_years` (7), `kaya_cla_report_email`, `kaya_cla_report_time`, `kaya_order_delivery_houses`, `kaya_flowhub_oauth_client_id/client_secret/token_url/audience`, `kaya_flowhub_store_id`, `kaya_flowhub_location_import_id`, `kaya_flowhub_product_id_field` — credentials can live in wp-config constants or a small options array; never commit them.

**Hooks:** `kaya_order_created`, `kaya_order_status_changed( $order, $from, $to, $context )`, `kaya_order_verified`, `kaya_order_ready`, `kaya_order_pod_submitted`, `kaya_order_closed`, `kaya_order_report_sent`, `kaya_order_report_failed`, plus existing `kaya_pickup_request_sent`.

**Caching:** admin pages and driver page are uncached; existing public listing cache rules (`inc/cache.php`) must bypass requests carrying `kaya_delivery` / `fh` arguments; the order admin lives in wp-admin so page caching does not apply.

### 6.14 Repository and deployment workflow

1. Branch from `main` in `kaya-theme`: `feat/orders-<phase>`; commit per logical change; open PR into `main`; deploy staging3 from the branch tip using `tools/deploy-staging.sh`; production after sign-off (kaya-ops deploy rules).
2. Toolkit changes go through the main `mcp-ai-wpoos` repo (PR against `alpha-working` per `mcp-ai-wpoos-git-ops`), with PHPUnit + phpcs green.
3. Local testing: local Docker stack (localhost:8091). **Local outbound HTTP is blocked** by `mu-plugins/_kaya-local-http.php` (only `shop.nugl.com` allowed) — add `api.flowhub.co` and `flowhub.auth0.com` to the allowlist for local tests, or run Flowhub tests on staging3. Mail is captured to `uploads/_mail-log.txt` by `_kaya-mail-capture.php`.
4. After deploy: clear relevant transients if any order-related cache is added; verify `/kaya-flowhub-inventory/`, `/cart/`, pickup submit, admin workspace, driver page.

---

## 7. CLA compliance control matrix

Maps the client's CLA requirements and Kaya SOP to concrete system controls and evidence.

| # | CLA legal requirement | Kaya system / procedure (from client brief) | System control in this proposal | Evidence produced | Phase |
|---|---|---|---|---|---|
| 1 | Order must be traceable and linked to the licensed retail system | Order received from website/e-commerce platform directly into the retail POS system | `kaya_orders` row with `KP-…` ref → Order Ahead `externalId` → `flowhub_order_id` (and `flowhub_sale_ref` on close); event ledger with hash chain; nightly reconciliation vs Flowhub `findByLocationId`; mismatch flagging | Order record + event timeline; Flowhub order id; reconcile reports | 2, 1 |
| 2 | Customer identity and delivery address must be verified before delivery | Staff reviews order, calls customer, confirms delivery address and proof of address, stores verification in POS system | Verification step with mandatory fields (call, address confirmed, ID checked, age 18+, proof-of-address type/ref, recommendation type/ref); `verified` gate blocks `ready`; optional Flowhub customer create/update (`medId`, `medExp`, `stateId`, address) | Verification event with staff user + timestamp; proof-of-address evidence (optional); Flowhub customer update status | 2 |
| 3 | Order must be properly prepared, packaged, and labelled where applicable | Staff prepares order, prints exit labels where applicable, packs exit bag | Preparation checklist per line; exit-label generator (order ref, product, qty, date, QR); bag seal reference; `prepared` gate | `prepared` event; exit label PDF/print record; seal ref | 2, 3 |
| 4 | Delivery must be controlled and assigned through an approved process | Manager marks order ready, assigns driver, order moves to Ready for Delivery before being put in the vehicle | PSRA-approved driver roster (licence no + expiry); `ready` requires verified + prepared + valid driver; `dispatched` event when the driver leaves; tokenised driver link only for the assigned order | Driver assignment + `ready` + `dispatched` events; driver roster record; Flowhub status `ready`/`inQueue`/`inTransit` | 2, 3 |
| 5 | Completed delivery must have proof of delivery | Driver completes delivery, takes a photo, sends to manager | Driver POD page: checklist (ID verified, address matched, 18+, payment), 1–5 photos, optional GPS from EXIF; photos re-encoded, hashed, stored privately; manager review; `delivered` event | Private evidence files + sha256; POD checklist answers; `delivered` event with actor/time | 3 |
| 6 | Final transaction and receipt records must be maintained | Manager completes transaction, receipt emailed to patient | Close form (payment method, amount, ref, POS sale ref) gated by delivered; branded receipt email; `closed` event; Flowhub `sold` status synced; reconciliation | Receipt email (message id + timestamp); payment fields; `flowhub_sale_ref`; `closed` event | 3 |
| 7 | Daily delivery records must be available for review and retained for 7 years | End of day, PDF summary + delivery receipts emailed to the Authority and stored for 7 years | Daily report builder (summary + per-delivery receipts + exceptions) → PDF → email to `kaya_cla_report_email` (dry-run until set) → stored with sha256; retention `closed_at + 7 years`; no delete; legal hold; weekly integrity check; purge CLI | `kaya_reports` row + PDF; email log; retention deadline; integrity check log | 4 |
| — | (Operational support) Driver approval | Approved PSRA-registered security officers (Loren Hardware & Blaine Rose) | Driver roster with PSRA licence + expiry + status; assignment blocked when expired/unapproved; expiry alerts | Driver record; assignment guard log | 3 |
| — | (Operational support) Record integrity | — | Append-only event ledger with hash chain; evidence sha256; weekly verification; backup inclusion | Chain verification result | 4 |

---

## 8. Implementation plan

Estimates are dev-days for one engineer including tests and documentation. Calendar time depends on Flowhub/CLA responses (Phase 0).

### Phase 0 — Discovery and prerequisites (2–3 d)

| ID | Task | Output |
|---|---|---|
| P0.1 | Request Flowhub **OAuth2/Auth0** credentials for Order Ahead (contact `api@flowhub.com`; submit `flowhub.com/api-integration-request`); confirm token URL, client id/secret, audience, and whether Order Ahead is enabled per location/licence. **Existing runtime credentials are legacy `clientId` + `key` only and get `401 Jwt is missing` on Order Ahead (verified 2026-12-16, §2.4.1).** | Credentials in the password manager; settings test values |
| P0.2 | Confirm the **product identifier** Order Ahead accepts for Kaya's account (spec says `productId: number`; observed `productId`/`variantId` are UUIDs) and the location identifier per house | Contract note + mapping field decision |
| P0.3 | Confirm **postback** contract (headers, signature, body, retries) and whether `PATCH /orders/{orderId}` can change fulfilment window or cancel | Contract note |
| P0.4 | Confirm **Orders API v1** access for customer create/update and orders-by-location (store_id, importId) | Contract note |
| P0.5 | Confirm Jamaica address fields (`state`, `zip` required by spec), `customer` requirements for pickup vs delivery (e.g., `birthDate`), `orderType=delivery` availability, and fee/tax handling | Contract note |
| P0.6 | Confirm **CLA daily report format**, recipient address, required fields, delivery receipt expectations, exit-label spec | Written confirmation from client/Authority |
| P0.7 | Spike: PDF engine choice (dompdf vs existing PDF service) on SiteGround PHP 8.2 with a sample report | Decision note |
| P0.8 | Privacy-policy wording update plan; confirm 18+ vs 21 checkout-rules; confirm which Flowhub connection path (Pro toolkit vs direct) production will use | Signed checklist |
| P0.9 | **Egress matrix (partly done 2026-12-16):** runtime is on NV Digital US2 (`1686836` / `mmbwdwkwgu`), egress Santa Clara CA (US), and legacy + Orders v1 reads return `200` direct with `proxy_enabled: false`. Remaining: capture outbound IP/region from `kayaherbhouse.com` and `staging3.kayaherbhouse.com` SiteGround shells and local Docker; confirm whether Flowhub restricts by country or by IP allowlist; verify whether the Order Ahead token endpoint requires different egress; decide `proxy_enabled` per environment | Egress matrix + `proxy_enabled` decision per environment |
| P0.10 | Redact the Flowhub legacy `key` request header in `WP_MCP_AI_HTTP` / `WP_MCP_AI_Logger` logs (`is_sensitive_context_key()` has no `key` entry) before enabling HTTP logging in production | Logger test covering the `key` header; no Flowhub key in logs |

**Exit criteria:** credentials available, contract notes signed off, egress matrix recorded with proxy decision per host, PDF decision made, privacy wording approved.

### Phase 1 — Flowhub toolkit Order Ahead foundation (8–10 d)

| ID | Task | Acceptance |
|---|---|---|
| T1.1 | OAuth2 token acquisition/cache/401 refresh with proxy on token endpoint; proxy hook scoped per request; `api_root_url()` | Unit tests with mocked HTTP; no proxy leak across calls; token never logged |
| T1.2 | Client methods for Order Ahead create/status/patch/postback, Orders v1 reads, customer find/create/update; payload validator; identifier resolution field. Auth rule: OAuth bearer preferred when configured (reused for Order Ahead **and** Orders v1), legacy `clientId` + `key` fallback for endpoints that accept it. MCP is not part of the order path | Unit tests cover every method and validator rule; error messages actionable (proxy blocked, auth failed, validation) |
| T1.3 | Orders store + event ledger (`mcp_ai_flowhub_orders`, `mcp_ai_flowhub_order_events`) with hash chain and dedupe | Schema created/upgraded via dbDelta; repository tests |
| T1.4 | Order service: enqueue, flush with Action Scheduler retries/backoff, idempotency guards, refresh status, poll open orders | State transition tests; retry/backoff tests; duplicate create prevented |
| T1.5 | REST postback controller: rate limit, signature/timestamp or token verification, verify-then-pull, dedupe, action hook | Tests: valid, invalid signature, stale timestamp, replay, upstream failure |
| T1.6 | Tools `flowhub_orders`, `flowhub_order_status`, `flowhub_order_create` (dry-run + confirm), `flowhub_customer_lookup`/`sync`; WP-CLI; registration; canonical envelope + two-gate sanitisation | PHPUnit + phpcs (including the two WPAI tool sniffs); `composer run lint` clean |
| T1.7 | Settings UI additions (OAuth2, store id, location import id, postback secret, sync interval, proxy test, connection test) | Admin save round-trip; secrets encrypted/masked |
| T1.8 | Reconciliation job (`findByLocationId`) + drift events | Unit test + manual CLI run |
| T1.9 | Nightly reconcile + poll scheduled via Action Scheduler; alert manager integration | Schedule registered; alert on repeated failures |

**Exit criteria:** `wp mcp-ai flowhub order create --file=… --dry-run` and live submission against a Flowhub test location succeed via the US proxy; status is retrievable; postback simulation updates the ledger; all tests and linters green; documentation updated (`addons/pro/includes/tools/flowhub/README.md`, tool reference).

### Phase 2 — Kaya order intake and workflow (7–8 d)

| ID | Task | Acceptance |
|---|---|---|
| K2.1 | Schema installer for orders/events/evidence/drivers/reports; repository; hash-chained events | dbDelta upgrade path tested on local stack; no errors on existing sites |
| K2.2 | Pickup form fulfilment choice (pickup/delivery + address); `kaya_pickup_submit()` persists order before email; reference preserved; totals server-side in whole JMD; phone E.164 | Local: submit creates order + events + emails; existing tests/flows unaffected |
| K2.3 | Transport adapter (toolkit + direct) + payload builder with configurable product id field; sync status; Action Scheduler retry; admin "Submit to POS" / "Retry" | Mocked Flowhub: synced and failed paths both visible in UI; manual retry works |
| K2.4 | Manager workspace: list, detail, stepper, timeline, sync panel; capabilities + nonces | Actions enforce capability/nonce; audit actor recorded |
| K2.5 | Verification form + gate; preparation checklist + gate; ready action + driver assignment; `ready` blocks invalid driver | Attempts to skip gates are rejected with clear messages |
| K2.6 | Status sync: toolkit action hook / theme poll; map Flowhub statuses to events; mismatch flagging | Simulated postback/poll updates order; mismatch flagged not overwritten |
| K2.7 | Flowhub customer verification write (optional, best-effort) with failure flag | Failure leaves Kaya record intact and flags "POS customer not updated" |

**Exit criteria:** on staging3, a pickup request creates a persisted order, reaches Flowhub (test credentials), and can complete verification → prepared → ready with a full event timeline.

### Phase 3 — POD, labels, receipts (6–7 d)

| ID | Task | Acceptance |
|---|---|---|
| K3.1 | Driver roster (PSRA fields, expiry, status) + assignment validation + optional seed script (after client provides licence data) | Expired/unapproved driver blocked; expiry notice |
| K3.2 | Tokenised driver page: mint/revoke links on ready/reassign; mobile UI; checklist; camera capture; upload validation + re-encode + GPS extraction + private storage + sha256; `delivered` transition; manager notification | End-to-end on local/staging: upload produces private evidence, hash recorded, order delivered, manager notified |
| K3.3 | Evidence serving (authenticated admin handler) + POD review panel; exception path (`unable_to_complete`) | Unauthenticated request gets 403; manager can review photos |
| K3.4 | Exit label generator (print/PDF) + preparation integration | Sample label shows required fields; print works on A4/4×6 |
| K3.5 | Close form + payment fields + receipt email template + resend + `closed` event + `retention_until` | Receipt captured in mail log locally; resend logged; close gated correctly |
| K3.6 | Flowhub `sold` sync + `flowhub_sale_ref` linking; pending-sold handling | Close does not block when Flowhub lags; reconcile later links the sale |

**Exit criteria:** staging delivery completed end-to-end with POD photo, labels printed, receipt emailed, order closed, and Flowhub status reflected (`delivered`/`sold` or pending-sold flagged).

### Phase 4 — Daily reporting and 7-year retention (6–7 d)

| ID | Task | Acceptance |
|---|---|---|
| K4.1 | PDF generation service (chosen engine) — HTML template → PDF; sample renders correctly with photos and tables | Sample PDF opens, fonts fine, photos included, size reasonable |
| K4.2 | Daily report builder + Action Scheduler schedule (23:45 America/Jamaica) + manual send + recipient option + dry-run default + retry/alert + resend | Test email received with attached PDF; stored `kaya_reports` row + sha256 |
| K4.3 | Retention rules (`retention_until`, legal hold), purge CLI (dry-run default), weekly integrity job (evidence hashes + event chains + report hashes), admin health panel | Integrity job detects a tampered file/event; purge refuses before expiry; hold blocks purge |
| K4.4 | Privacy policy update (draft → publish via existing tools) + WP privacy export/erase hooks respecting legal retention | Policy text matches implementation; export works; erase documented |
| K4.5 | Operations runbook (daily checks, resend report, driver link handling, restore/backup verification, incident steps) | Runbook in project docs |

**Exit criteria:** a full day's closed deliveries generate a report emailed to a test recipient, stored with hash, verified by the integrity job; retention deadline shown on every closed order; privacy policy updated and ready for client sign-off.

### Phase 5 — Hardening, pilot and launch (4–5 d)

| ID | Task | Acceptance |
|---|---|---|
| K5.1 | Security review: capabilities/nonces across admin, driver token handling, upload pipeline, evidence serving, postback security, PII logs; `kaya-ops` hard rules respected | Checklist signed off; no critical findings |
| K5.2 | Performance/caching check: listing pages cache headers unchanged, admin/driver pages uncached, no autoload bloat from new options | Lighthouse/GTmetrix unaffected on public pages; no new autoloaded rows |
| K5.3 | Pilot one house for 2 weeks: shadow → live submission; daily reconcile vs Flowhub POS; manager feedback | Pilot sign-off; discrepancy report clean or explained |
| K5.4 | Training: one-page SOP-to-system guide for staff and drivers; CLA submission pack (screenshots + report sample) | Materials delivered |
| K5.5 | Rollout: enable all delivery houses; monitor reports/POD/sync; rollback drill | Production live; rollback verified |

**Total:** 33–40 dev-days.

---

## 9. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Flowhub OAuth2/Auth0 credentials or Order Ahead enablement delayed | High | Blocks Phase 1 go-live | Start Phase 0 immediately; build/test against mocked contract; ship Kaya persistence + workflow with `kaya_orders_shadow_mode` so the SOP works while POS sync is pending |
| `productId` identifier mismatch (UUID vs `number`) | Medium | Submission rejected | Discovery test in Phase 0; configurable `kaya_flowhub_product_id_field`; map by SKU/variant; fail visibly |
| Postback contract unsigned/unknown | Medium | Status drift or spoofing | Verify-then-pull pattern; token in postback URL; polling + nightly reconcile; never trust body |
| Duplicate orders on retry | Medium | Double order / stock confusion | Stable `externalId` (ref) + `externalCreatedAt`; local unique constraint; check status before retry; reconciliation |
| Flowhub IP restriction / proxy failure | Medium | No sync | Verify egress per host in Phase 0 (P0.9); reuse existing Webshare proxy where needed; proxy health in `check_connection`; retries + alert; manager sees pending state |
| Flowhub legacy `key` header captured in debug logs | Medium | Credential exposure via logs | Redact `key` in `WP_MCP_AI_Logger::is_sensitive_context_key()` (P0.10); restrict/rotate the legacy key; never enable HTTP logging without redaction |
| Wrong egress assumption (origin is already US-based, or is not) | Medium | Proxy unnecessary and adds a failure point, or calls are blocked without it | P0.9 measures origin IP from each host; proxy is a per-environment setting; `check_connection` states which path was used; test both paths on staging before go-live |
| SiteGround `File size limit exceeded` on WP-CLI/server writes | Medium | Scripts/reports fail | Stream writes in PHP; avoid server-side WP-CLI file writes; use stdout (`kaya-ops` workarounds); test report generation on staging |
| Email deliverability to the Authority | Medium | Report not received | WP Mail SMTP (already active) with SPF/DKIM; test recipient first; store report + admin resend; failure alert |
| PII exposure via photos/evidence | Medium | Compliance/DPA breach | Private directory + authenticated serving; no Media Library; hashed IPs; minimised logs; retention; access audited |
| Privacy policy still saying "not stored" at launch | Medium | Misleading notice | Phase 4 gate: policy published before enabling persistence; client sign-off |
| Age rule inconsistency (18+ vs 21) | Medium | Wrong verification gate | Fix `checkout-rules.json` to 18 after client confirmation; verification UI hard-codes 18+ |
| Flowhub stock changes between request and POS accept | Medium | Order cannot be fulfilled | Re-check stock at submit and at verification/preparation; POS completes/declines; manager handles exception; customer contacted |
| JMD whole-unit quirk vs pennies fields | Low–Medium | Wrong amounts | Server-side totals from catalogue; never send `fees`/loyalty; document quirk in code comments and tests |
| PDF library/dependency risk on shared hosting | Low–Medium | Report generation fails | Phase 0 spike; fallback print-HTML path; keep dependency minimal; test on SiteGround staging |
| Driver phone camera/browser incompatibility | Low | POD failure | Plain HTML file input with `capture`; server re-encode; allow multiple photos; manager can upload on driver's behalf if needed (audited) |
| Theme/toolkit cross-repo coordination | Low | Version mismatch | Toolkit first with backward-compatible interface; theme adapter detects toolkit presence; feature flag; staged deploy |
| Chargeback/return handling after close | Low | Record gap | Corrections are appended events; legal hold; POS return handled in Flowhub with reference recorded |

---

## 10. Open questions

**Flowhub (via `api@flowhub.com` / integration request):**

1. Can we have **OAuth2/Auth0 client credentials** for Order Ahead on Kaya's account? Exact token URL/tenant, audience, and whether the client secret rotates. Does the token request also need the US proxy?
2. What identifier does `orderItems[].productId` accept for Kaya — the UUID we see in inventory (`productId`/`variantId`) or a numeric id? The spec says `number` while the payload we have carries UUIDs. Which one is `variantId` vs `productId`?
3. Is Order Ahead enabled for Kaya's locations/licence, and which location identifier should each house use (`location_id` / `importId` / `store_id`)? Is `orderType: delivery` supported for all houses or only some?
4. What does the **postback** request look like (method, headers, signature/HMAC, body schema, retries/timeouts)? Are postbacks signed?
5. For a Jamaican address, what should `address.state` and `address.zip` be (required by the schema)? Are they optional in practice if `orderType` is `pickup`?
6. Which customer fields are required for Order Ahead create (e.g., `birthDate`)? Does `medRecOrBoth` accept `rec` for a Jamaican medical recommendation, and what format should `medId`/`medExp` take? Are `customer` fields for pickup different from delivery?
7. Does `PATCH /orders/{orderId}` change fulfilment window/cancel, or only notes? Which statuses can we set from outside the POS, and which are POS-driven?
8. Are `fees[].amount` truly pennies, and is tax handled by the POS or should we send fees? (Kaya's inventory amounts are whole JMD.)
9. Is there a sandbox/test location or test credentials for integration testing? Does Order Ahead reserve stock on create or only enqueue it in the POS queue?
10. What does `findByLocationId` return and what is the max date range per call? Rate limits for Order Ahead endpoints?

**CLA / Authority:**

11. Exact **daily report format** and required fields; recipient email address; whether one report per house or one per day; whether delivery receipts must be separate attachments or may be pages in the summary PDF; whether photos must be embedded at full resolution.
12. **Exit label** specification ("where applicable"): required fields/dimensions, whether it applies to all products or only flower/edibles/etc.
13. Any delivery **manifest/vehicle/driver record** beyond the daily report (driver licence type, vehicle registration, departure/return times); whether a transport permit is required.
14. Is a **signature** required at handoff, or is a photo + ID check sufficient?

**Client (Kaya):**

15. Driver roster: PSRA licence numbers, expiry dates, contact details for the approved officers (Loren Hardware & Blaine Rose) and who maintains the roster; are other drivers allowed?
16. Does delivery apply to all four houses or specific ones? Delivery areas/fees; are there cut-off times?
17. Payment on delivery: cash only or card on delivery too? Per the SOP text, payment is reconciled when the driver returns — confirm the exact steps and who marks it.
18. Proof of address: which documents are accepted, and must a scan be stored, or is a reference note enough?
19. Is `birthDate` collected on the website form, or should the manager enter it during verification (it may be required by Order Ahead)?
20. Confirm fixing the checkout age rules from 21 to **18** to match the Dangerous Drugs (Amendment) Act 2015 and the FAQ/prescription copy.

**Internal:**

21. Production Flowhub connection path: keep the standalone sync plugin and use the theme's direct adapter, or install/configure the NV oOS Pro Flowhub toolkit with a Remote Sites connection replicating `conn_zcexb9ae2qeg` (proxy settings included)? (Recommendation: toolkit on production for the order path while leaving the inventory sync plugin as-is until its rewrite is planned.)
22. PDF engine: bundle `dompdf/dompdf` in `kaya-theme` vs reuse an NV oOS Pro PDF service.
23. Does production have Action Scheduler working reliably (WooCommerce active — yes, but confirm no cron blocking on SiteGround)?
24. Is the private evidence directory included in SiteGround backups, or do we add a monthly export?
25. Hosting region for the runtime is resolved (NV Digital US2 server `1686836`, app `mmbwdwkwgu`; egress Santa Clara, CA, US; proxy not needed there for legacy/v1 reads). Open: what region do the SiteGround origins (`gcam1014.siteground.biz`) egress from for production and staging3? Does Flowhub block by country or by IP allowlist? Which OAuth2/Auth0 client credentials will Flowhub issue for Order Ahead (none exist on the site today)?

---

## 11. Operations, rollout and rollback

### Feature flags

| Option | Default | Effect |
|---|---|---|
| `kaya_orders_enabled` | `0` | Master switch: shows the workspace for admins only when on; intake continues email-only when off |
| `kaya_orders_shadow_mode` | `1` | Store orders + events locally, do **not** submit to Flowhub, do **not** email reports |
| `kaya_orders_flowhub_enabled` | `0` | Enables Order Ahead submission via the adapter |
| `kaya_cla_report_email` | empty | Empty = reports generated in dry-run only |

Rollout: Phase 2 ship with `kaya_orders_enabled=1`, `shadow_mode=1` on staging → production shadow for a week (compare shadow orders against emails) → enable Flowhub on one house → enable reports to a test address → pilot → enable all houses and Authority address.

### Runbook highlights

- **Daily check**: Orders → Sync panel for failed submissions; Reports → confirm the report was emailed; Drivers → licence expiry.
- **POS sync failed**: open order → "Retry POS sync" (idempotent; checks existing Flowhub order first) → check proxy/credentials in Settings → inspect recent Flowhub events.
- **POD not received**: resend/re-mint the driver link from order detail (revokes previous token).
- **Report failed**: Reports → resend (uses stored PDF/hash); if mail is down, download PDF and send manually; the file stays stored.
- **Integrity alert**: run integrity job output, export the affected record, do not purge; restore from backup only with client approval.
- **Rollback**: set `kaya_orders_flowhub_enabled=0` and `kaya_orders_shadow_mode=1` (keeps records, stops POS writes/reports); revert the theme to the previous tag (0.8.23) and the toolkit to the previous release; tables remain (additive) and are harmless; never drop tables in production without a backup and explicit decision.

### Deployment order

1. Toolkit PR merged → release → install on staging (if used) → configure OAuth/proxy → test `authTest` and a test order.
2. Theme feature branch → staging3 → verify all flows → merge → production deploy (rsync/plink per `kaya-ops`), clear transients, purge SiteGround cache.
3. Enable flags stepwise as above.

---

## 12. Sources

| Source | URL | Used for |
|---|---|---|
| Flowhub Public Developer Portal — Welcome / Authentication | `https://flowhub.stoplight.io/docs/public-developer-portal/4b402d5ab3edd-welcome` | Client-based API credentials; `api@flowhub.com`; API integration request form |
| Flowhub Public Developer Portal — Orders API | `https://flowhub.stoplight.io/docs/public-developer-portal/9f60686bf4ee2-orders-api` | Customers/orders v1 endpoints and schemas |
| Flowhub Public Developer Portal — Order Ahead Ingest | `https://flowhub.stoplight.io/docs/public-developer-portal/81cdc909886fc-order-ahead-ingest` | Order Ahead endpoints, Order/Customer schemas, status enum |
| Machine-readable Flowhub API docs mirror | `https://github.com/yerba-buena/flowhub-api-docs` (`specs/order-ahead.yaml`, `specs/orders-api.yaml`, `pages/…`) | Exact field requirements, enums, endpoints (scraped 2026-05-07) |
| Flowhub MCP product page | `https://www.flowhub.com/tools/mcp` | Capabilities and explicit non-goals (no sales/checkout/check-in) |
| Flowhub Ecomm API docs | `https://api.flowhub.com/ecommapi/docs/index.html` | Evaluated; 403 to unauthenticated requests; full storefront API |
| Kaya connections record | `F:/DOCKER/design-stack/projects/kaya/connections/CONNECTIONS.md`, `connections-export.json` | `conn_zcexb9ae2qeg` Flowhub connection + Webshare US proxy; toolkit settings |
| Kaya theme build record | `F:/DOCKER/design-stack/projects/kaya/THEME-BUILD.md` | UUID identifiers; pickup request implementation; currency quirk; blockers |
| JIS — Qualified Customers Can Purchase Medical Marijuana Online (19 May 2020) | `https://jis.gov.jm/qualified-customers-can-purchase-medical-marijuana-online/` | CLA online-sale guidelines: registered patients, ID + recommendation, reporting obligations |
| Ministry of Agriculture & Fisheries release | `https://www.moa.gov.jm/content/qualified-customers-can-purchase-medical-marijuana-online` | Same CLA guidance |
| Cannabis Licensing Authority | `https://cla.gov.jm/` | Regulator context |
| Cova — Mastering Cannabis Delivery Driver Logs: Routes & Compliance (10 Apr 2026) | `https://www.covasoftware.com/cova-insights/mastering-cannabis-delivery-driver-logs-routes-compliance` | Driver log fields, chain of custody, ID checks, real-time log updates |
| California DCC — Record-keeping/track-and-trace requirements for deliveries | `https://www.cannabis.ca.gov/licensees/cannaconnect-compliance-hub/new-record-keeping-track-and-trace-requirements-for-deliveries/` | Per-trip delivery inventory ledger and reconciliation |
| Flowhub — What is a Metrc Manifest for Cannabis Delivery? | `https://www.flowhub.com/learn/what-is-a-metrc-manifest` | Manifest timing/route record-keeping standard |
| Flowhub — MCP Getting Started (training page) | `https://servd.flowhub.com/learn/mcp-getting-started-training` | Flowhub MCP OAuth login / server URL |
| Jamaica Data Protection Act, 2020 (No. 7 of 2020) | `https://www.mset.gov.jm/wp-content/uploads/2022/04/The-Data-Protection-Act-2020-No.-7.pdf` | Processing standards, retention, rights |
| Jamaica Privacy Hub — data retention guidance | `https://app.jamaicaprivacyhub.com/learn/data-retention-jamaica` | Retention schedule practice under the DPA |
| Read-only credential/reachability probe of `kaya.nvdigital.solutions` runtime | NV Digital US2 (Cloudways `1686836` / `mmbwdwkwgu`), WP-CLI `wp eval` GET probes, 2026-12-16 | Confirmed legacy `clientId` + `key` works for inventory/Orders v1; Order Ahead returns `401 Jwt is missing`; egress Santa Clara CA; hosting/egress facts (§2.4.1) |

---

## Appendix A — Flowhub Order Ahead payload examples

> Examples only; exact identifiers, address fields and whether `birthDate` is accepted are subject to Phase 0 confirmation. Phone numbers and names are fictional.

### Pickup order (`orderType: pickup`)

```json
{
  "externalCreatedAt": "2026-12-16T15:04:05+05:00",
  "orderType": "pickup",
  "customer": {
    "externalId": "KP-261216-AB12",
    "firstName": "Jane",
    "lastName": "Smith",
    "email": "jane@example.com",
    "phone": "+18765551234",
    "medRecOrBoth": "rec"
  },
  "orderItems": [
    { "productId": "6f1c2d0e-0000-0000-0000-000000000001", "quantityPurchased": 1 },
    { "productId": "6f1c2d0e-0000-0000-0000-000000000002", "quantityPurchased": 2 }
  ],
  "requestedFulfillmentTimeStart": "2026-12-17T10:00:00+05:00",
  "requestedFulfillmentTimeEnd": "2026-12-17T12:00:00+05:00",
  "customerNote": "Please call on arrival",
  "postbackUrl": "https://kayaherbhouse.com/wp-json/mcp-ai-pro/v1/flowhub/order-postback?token=…"
}
```

### Delivery order (`orderType: delivery`)

```json
{
  "externalCreatedAt": "2026-12-16T15:04:05+05:00",
  "orderType": "delivery",
  "address": {
    "street1": "1 Example Avenue",
    "city": "Kingston",
    "state": "JA",
    "zip": "00000"
  },
  "customer": {
    "externalId": "KP-261216-XY99",
    "firstName": "Mark",
    "lastName": "Brown",
    "email": "mark@example.com",
    "phone": "+18765559876",
    "medRecOrBoth": "both",
    "medId": "KAYA-REC-2026-00123",
    "medExp": "2027-06-30"
  },
  "orderItems": [
    { "productId": "6f1c2d0e-0000-0000-0000-000000000003", "quantityPurchased": 3 }
  ],
  "postbackUrl": "https://kayaherbhouse.com/wp-json/mcp-ai-pro/v1/flowhub/order-postback?token=…"
}
```

### Flowhub order status → Kaya status

| Flowhub status | Kaya status (interpretation) |
|---|---|
| `new` | `received` (verification pending) |
| `started` | in progress in POS (Kaya `verified`/`prepared` may be ahead or behind — flagged if inconsistent) |
| `ready` | `ready` |
| `inQueue` / `inTransit` | `dispatched` |
| `delivered` | `delivered` (pending payment close) |
| `sold` | `closed` (when payment + receipt recorded) |
| `unableToVerify` | `unable_to_verify` |
| `unableToComplete` | `unable_to_complete` |
| `deleted` | `cancelled` |

---

*This proposal is self-contained; Phase 0 deliverables will be appended as contract notes and may amend the payload, endpoints and reporting format without changing the architecture.*
