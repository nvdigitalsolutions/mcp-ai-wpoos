# NV oOS Content Graph

[![Demo Content Graph](https://img.shields.io/badge/Demo_Content_Graph-Playground-blueviolet?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/nvdigitalsolutions/mcp-ai-wpoos/alpha-working/plugins/nvoos-content-graph/blueprints/demo.json)

![NV oOS Content Graph](.wordpress-org/assets/banner-1544x500.png)

## Screenshots

**Graph Explorer** — view presets, colour-by-community, degree and edge filters.

![Graph Explorer with view presets](.wordpress-org/assets/screenshot-8.png)

**Lens mode** — full-bleed stage with the admin chrome hidden and a floating Fit/Exit pill.

![Lens mode](.wordpress-org/assets/screenshot-7.png)

**Auto-pilot tour** — focuses top-degree nodes in turn and opens the node-details panel.

![Auto-pilot tour with node details](.wordpress-org/assets/screenshot-9.png)

**3D lens** — opt-in WebGL view of the same graph with Iso / Top / Side camera presets and depth-shaded nodes.

![3D lens](.wordpress-org/assets/screenshot-10.png)

**Node list** — keyboard-operable table of the graph's nodes (Node, Type, Connections, Community).

![Node list](.wordpress-org/assets/screenshot-11.png)

## Purpose

Visual knowledge graph for WordPress — maps your content into an interactive, navigable graph using Cytoscape.js, with an opt-in WebGL 3D lens and a keyboard-operable node list, without requiring any API keys.

## Tier

| | |
|---|---|
| **Distribution** | Core plugin — no NV oOS dependency |
| **PHP target** | 8.1+ |
| **License** | GPL-3.0-or-later |
| **Loaded by** | `nvoos-content-graph.php` → `plugins_loaded` priority 10 |
| **Optional dependencies** | None (core graph; AI features require `nvoos-content-graph-ai`) |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `nvoos_content_graph_get_tool_registry()` | `nvoos-content-graph.php` | Addon plugins |
| `nvoos_content_graph_get_setting()` | `nvoos-content-graph.php` | Addon plugins |
| `nvoos_content_graph_is_enabled()` | `nvoos-content-graph.php` | Addon plugins |
| `NvoosContentGraph\Plugin` | `src/Plugin.php` | Bootstrap (only) |
| `NvoosContentGraph\Schema` | `src/Schema.php` | All subsystems |
| `NvoosContentGraph\Settings` | `src/Settings.php` | All subsystems |
| `NvoosContentGraph\ToolRegistry` | `src/ToolRegistry.php` | Addon plugins, REST, Chat |
| `NvoosContentGraph\Contracts\Tool` | `src/Contracts/Tool.php` | All tool implementations |
| `NvoosContentGraph\Contracts\RemoteSource` | `src/Contracts/RemoteSource.php` | Remote driver implementations |

## Inputs / Outputs / Neighbors

- **Reads from:** WordPress posts/terms/users/media, the `nvoos_content_graph_settings` option, custom tables (`nvoos_content_graph_nodes`, `_edges`, `_meta`, `_remote_sources`, `_embeddings`)
- **Writes to:** Custom DB tables (graph data), the `nvoos_content_graph_settings` option, transients
- **Upstream callers:** WordPress core (activation, cron, save_post, shortcodes, REST)
- **Downstream collaborators:** `src/Graph/` (db, builder, analyzer), `src/Tools/` (tool layer), `src/Remote/` (external sources)
- **Events fired:** `nvoos_content_graph/register_tools`, `nvoos_content_graph/register_remote_sources`, `nvoos_content_graph/before_build`, `nvoos_content_graph/after_build`, `nvoos_content_graph/after_settings_saved`, `nvoos_content_graph/memory_stored`
- **Events listened to:** `plugins_loaded`, `rest_api_init`, `save_post`, `nvoos_content_graph/cron_build`, `nvoos_content_graph/cron_enrich`, `nvoos_content_graph/initial_build`

## Conventions

- Namespace: `NvoosContentGraph\` — PSR-4 mapped to `src/`.
- Hook names use `nvoos_content_graph/` prefix (actions) and `nvoos_content_graph/` prefix (filters).
- All constants live in `NvoosContentGraph\Schema` — no magic strings in other classes.
- Tools implement `NvoosContentGraph\Contracts\Tool`; remote drivers implement `NvoosContentGraph\Contracts\RemoteSource`.
- The `nvoos_content_graph_settings` option is a single grouped option — no per-setting rows in wp_options.

## Commerce (NV oOS Complete purchase flow)

- `src/Commerce/` — vendor checkout client, payments config, license record, installer (targets the NV oOS Complete bundle; refuses when another copy of the NV oOS base plugin already exists)
- `src/Rest/CommerceController.php` — `POST /payments/session`, `POST /payments/verify`, and `GET /payments/health` (admin-only)
- `assets/js/content-graph-commerce.js` — Stripe Payment Element modal wired to the upsell buttons; requires Terms-of-Service consent and a buyer email before payment (the email is attached to the Stripe intent as `receipt_email` for the receipt and refund matching)
- **No Stripe keys live in this plugin.** The vendor checkout API (hosted by NV Digital Solutions) creates and verifies payments and issues signed download URLs — see [`docs/commerce-vendor-api.md`](docs/commerce-vendor-api.md)
- **Manual install is the primary documented path.** After purchase, download the NV oOS Complete ZIP and upload it via Plugins → Add New Plugin → Upload Plugin; the one-click automatic installer is offered as a convenience. The purchase modal always surfaces the manual download link.
- Payment is entirely optional — the core plugin is fully functional without it.
- Filters: `nvoos_content_graph/payments/vendor_api_url`, `nvoos_content_graph/payments/price_cents`, `nvoos_content_graph/payments/addon_version`, `nvoos_content_graph/payments/addon_zip_url`, `nvoos_content_graph/payments/fallback_url`, `nvoos_content_graph/payments/terms_url`, `nvoos_content_graph/payments/refund_policy_url`
- Reviewer-facing notes for the wp.org plugin team: [`WPORG-REVIEW-COMMERCE-NOTES.md`](WPORG-REVIEW-COMMERCE-NOTES.md)

## Tests

```bash
vendor/bin/phpunit tests/
```

## Also Load

- [`readme.txt`](readme.txt) — WordPress.org plugin readme
- [`docs/commerce-vendor-api.md`](docs/commerce-vendor-api.md) — vendor checkout API contract

## See Also

- [`nvoos-content-graph-ai/`](../nvoos-content-graph-ai/) — AI addon (chat, providers, AI tools)
- [`src/`](src/) — source code root
