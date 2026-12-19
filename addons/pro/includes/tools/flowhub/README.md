# FlowHub Toolkit

> FlowHub POS Inventory Sync toolkit for cannabis dispensary inventory management.

## Purpose

Tools for synchronizing FlowHub dispensary inventory with WooCommerce via a JetEngine CCT cache layer. Enables AI assistants to query inventory, products, and locations instantly from local data, with background sync keeping the cache fresh.

## Tool Inventory

| Tool | Slug | Description |
|------|------|-------------|
| FlowHub Inventory | `flowhub_inventory` | Search, filter, and retrieve inventory levels |
| FlowHub Products | `flowhub_products` | Browse product catalog and list categories |
| FlowHub Locations | `flowhub_locations` | List dispensary locations with stock counts |
| FlowHub Sync | `flowhub_sync` | Trigger sync operations and check status |
| FlowHub Settings | `flowhub_settings` | Manage toolkit configuration and test connection |

## Architecture

```
FlowHub API ──(Action Scheduler)──▶ JetEngine CCT (local cache)
                                           │
                    ┌──────────────────────┼──────────────────────┐
                    ▼                      ▼                      ▼
            flowhub_inventory      flowhub_products       flowhub_locations
            (reads CCT)            (reads CCT)            (reads CCT)
```

All read tools query the CCT cache directly — no API calls per query. Background sync via Action Scheduler keeps data fresh on configurable intervals (1–60 minutes).

## Dependencies

- WordPress 6.0+
- WooCommerce (required for activation)
- JetEngine (optional — needed for CCT storage; toolkit will surface a clear error if missing)
- FlowHub API credentials (client ID + API key)
- NV oOS Pro v1.2.0+

## Registration

Tools are registered in `wp_mcp_ai_pro_register_tools()` in `addons/pro/mcp-ai-wpoos-pro.php`, gated on:
- `wp_mcp_ai_settings['enable_flowhub_toolkit']` toggle
- WooCommerce active
- Not base version

## Key Files

| File | Role |
|------|------|
| `class-wp-mcp-ai-flowhub-client.php` | FlowHub REST API client (HTTP, auth, rate limiting) |
| `class-wp-mcp-ai-flowhub-cct-manager.php` | JetEngine CCT cache management (read/write/sync) |
| `class-wp-mcp-ai-flowhub-sync-engine.php` | Action Scheduler background sync orchestration |
| `class-wp-mcp-ai-flowhub-migration.php` | Migration from standalone flowhub-inventory-sync plugin |
| `trait-wp-mcp-ai-flowhub-connection-resolver.php` | Shared connection/dependency checks for tools |

## Admin Page

Located at **FlowHub Toolkit** (top-level admin menu, position 57). Extends `WP_MCP_AI_Toolkit_Settings_Base`.

Tabs:
- **Overview** — Connection status, sync stats, quick sync button
- **Configuration** — API credentials, sync interval, WC sync toggle, CCT slug
- **Tools Management** — Enable/disable individual tools

## See Also

- [FlowHub Integration Proposal](../../../../docs/project/proposals/FLOWHUB-INVENTORY-SYNC-INTEGRATION-PROPOSAL.md)
- [FlowHub Implementation Plan](../../../../docs/project/proposals/FLOWHUB-INVENTORY-SYNC-IMPLEMENTATION-PLAN.md)
- [FlowHub API Documentation](https://www.flowhub.com/)
- [JetEngine CCT Documentation](https://crocoblock.com/knowledge-base/features/custom-content-type/)

## Order Ahead Tools (Proposal 211)

Order Ahead submits pickup/delivery orders to Flowhub via the **Order Ahead Ingest API** (`POST /order-ahead/v0/create`, OAuth2/Auth0 client credentials). Flowhub MCP cannot create orders, so the REST API is the order path; legacy `clientId` + `key` remains supported only for Inventory v0 and Orders API v1 reads.

| Tool | Slug | Description |
|------|------|-------------|
| FlowHub Orders | `flowhub_orders` | `list`/`get`/`reconcile` local outbox rows and audit events |
| FlowHub Order Status | `flowhub_order_status` | Local status + events; `live=true` refreshes from Flowhub |
| FlowHub Order Create | `flowhub_order_create` | Validates payload; dry-run by default; `confirm=true` enqueues |
| FlowHub Customer Lookup | `flowhub_customer_lookup` | Orders v1 lookup by phone (JM E.164), ID or email |
| FlowHub Customer Sync | `flowhub_customer_sync` | Orders v1 customer create/update; dry-run + confirm |

### Settings

Order Ahead configuration lives in the dedicated non-autoloaded option `wp_mcp_ai_flowhub_order_settings` (secrets encrypted via the Remote Sites encryption helper). Configure it under **FlowHub Toolkit → Configuration → Order Ahead (Flowhub POS)** — fields: enable flags, OAuth client ID/secret/token URL/audience/auth style, product ID field, location/import ID, store ID, postback verification (hmac/token) + secret, poll/reconcile intervals, batch size, max attempts, retention months.

The Console manifest (`toolkits/manifests/flowhub.json`) intentionally does not list Order Ahead keys yet because they save to a separate option; the wp-admin section is the source of truth.

### Runtime notes

- `WP_MCP_AI_FlowHub_Order_Settings` — option accessor/whitelist updater (`get`, `update`, `get_secret`).
- `WP_MCP_AI_FlowHub_OAuth` — encrypted transient token cache, single-flight lock, 401 refresh, negative cache, per-request proxy.
- `WP_MCP_AI_FlowHub_Order_Payload` — pure payload builder/validator (`from_input`, `build`, `validate`, `normalize_phone_jm`, `split_name`, `map_status`, `canonical_hash`).
- `WP_MCP_AI_FlowHub_Orders_Store` — `wp_mcp_ai_flowhub_orders` + `wp_mcp_ai_flowhub_order_events` tables, claim/lease, hash-chained ledger (`verify_chain`), non-regressing status updates.
- `WP_MCP_AI_FlowHub_Order_Service` — `enqueue`, `process`, `refresh_status`, `poll_open_orders`, `handle_postback_pull`, `reconcile`, `retry_now`; ambiguous create outcomes (timeout/5xx) become `needs_review` and are never auto-retried.
- `WP_MCP_AI_FlowHub_Order_Scheduler` — Action Scheduler hooks (`wp-mcp-ai-flowhub` group) with WP-Cron fallback.
- `WP_MCP_AI_FlowHub_Order_Transport` — collision-proof Order Ahead/Orders v1 transport used when the legacy FlowHub client class name is already taken; `WP_MCP_AI_FlowHub_Client` carries the same methods when it loads first.
- `WP_MCP_AI_FlowHub_Order_Postback_Controller` — `POST /wp-json/mcp-ai-pro/v1/flowhub/order-postback` (HMAC Standard Webhooks or URL token, rate-limited, deduped, verify-then-pull; never trusts the body status).
- Settings UI test button calls `check_connection()` which probes only verified endpoints: legacy `v0/locations/{id}/inventoryNonZero?limit=1`, `v1/customers?limit=1` and — when OAuth is configured — the token endpoint.

### WP-CLI

```
wp mcp-ai flowhub auth test [--format=json]
wp mcp-ai flowhub order create --file=<json> [--dry-run] [--confirm]
wp mcp-ai flowhub order status <id|ref> [--live] [--format=json]
wp mcp-ai flowhub order list [--status=] [--sync-status=] [--format=json]
wp mcp-ai flowhub order sync <id>
wp mcp-ai flowhub order reconcile [--location=<id>] [--since=<date>] [--dry-run] [--confirm]
wp mcp-ai flowhub order retry <id> --confirm
```

Writes default to preview/dry-run; `--confirm` is required to enqueue, reconcile live, or retry a `needs_review` order.

### Feature flags / gates

- `order_ahead_enabled` defaults to `false`.
- Tests live in `tests/test-flowhub-order-payload.php`, `tests/test-flowhub-oauth.php`, `tests/test-flowhub-order-ahead-client.php`, `tests/test-flowhub-orders-store.php`, `tests/test-flowhub-order-service.php`, `tests/test-flowhub-postback-controller.php`; fixtures are synthetic (`tests/fixtures/flowhub/`).
- Live verification (Gate G1b) requires Flowhub OAuth2/Auth0 credentials in the settings; no live calls are made by the test suite (`pre_http_request` mocks only).
