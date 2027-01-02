=== NV oOS Content Graph ===

Contributors: vsamtani
Tags: knowledge graph, content visualization, cytoscape, content strategy, semantic web
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Map your WordPress content into an interactive knowledge graph. See relationships between posts, terms, and authors. No API keys required.

== Description ==

NV oOS Content Graph turns your WordPress content into a visual, searchable knowledge graph. Every post, page, category, tag, and author becomes a node; every relationship becomes an edge.

**No API keys. No AI required.** The core engine runs entirely on your server using existing content. Optional remote sources (e.g. Wikidata) are opt-in — see External services.

### What You Get

= One-Click Graph Builder =
Click "Build Graph" and in ~10-30 seconds your site becomes a visual graph. Supports incremental rebuilds and scheduled cron updates.

= Interactive Graph Explorer =
Explore with Cytoscape.js — search by label, click for details, zoom and pan. Colour-coded by content type. Labels level-of-detail automatically: only labels that fit the view without overlapping stay on screen, selected nodes always keep theirs, and they hide below the label-zoom threshold.

= Focused Exploration (1.0.14) =
A full-bleed **Lens mode** hides admin chrome (F toggles; Esc exits) with a floating pill. **Depth-field focus** keeps a selected node's neighbourhood bright and fades the rest. **View presets** (Explore / Communities / Density) switch layout and encoding in one click. **Basis chips** re-colour by Type, Community or Degree. **Cluster level-of-detail** dims community members when zoomed out. An optional **auto-pilot tour** (reduced-motion-gated) walks the top-degree nodes.

= Visual Theming =
Style the graph from the Appearance tab: dark/light/auto/admin themes; per-type colours and icons (WCAG 2.2 contrast-safe); legend, edge and layout presets; minimap; keyboard navigation; tooltips; edge-flow animation; PNG export. See `docs/visual-theming.md`.

= Content Gap Analysis =
Find orphan content, thin clusters and missing link opportunities, with content-strategy recommendations.

= Six Export Formats =
JSON (NetworkX), GraphML (Gephi/yEd), CSV, Neo4j Cypher, Obsidian vault, and standalone HTML.

= Schema.org JSON-LD =
Structured data for SEO — terms as `about`, internal links as `relatedLink`.

= Related Content Widget =
Appends graph-neighbour posts by knowledge-graph proximity.

= REST API =
19 endpoints. Read routes require the `read` capability, an assistant credential (`Authorization: Bearer cred_XXXXX.SECRET`, from the NV oOS base plugin), or a guest token; write routes require `manage_options`.

= Extensible Tool System =
14 built-in tools for query, search, traverse, analyse and export. Addons can register more.

### Addon Ecosystem (all optional)

- **nvoos-content-graph-ai** — AI chat assistant, AI tools, embeddings, RAG and agent memory
- **nvoos-content-graph-ai-platform** — agents, skills, slash-commands, A2A, ACP and federation

== Installation ==

1. Upload the `nvoos-content-graph` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu
3. Go to **Knowledge Graph → Settings**
4. Click "Build Graph"

That's it. Your content is now a knowledge graph.

== Frequently Asked Questions ==

= Do I need an API key? =

No. The core graph engine works with zero external dependencies. AI features require their respective addon plugins and API keys.

= How long does a build take? =

~10-30 seconds for a typical WordPress site (100-500 posts). Large sites (10,000+ posts) may take 1-2 minutes.

= Can I build incrementally? =

Yes. Enable "Incremental Builds" in settings to only process content changed since the last build.

= Is this compatible with my theme? =

Yes. The graph explorer, shortcode, related content widget, and schema.org injection work with any theme. The shortcode `[nvoos_graph]` embeds wherever you place it.

= Does it work with custom post types? =

Yes. Any public post type (including JetEngine CPTs) is automatically detected. You can configure which post types to index in Settings.

= Does it work with JetEngine Custom Content Types (CCTs)? =

Yes. JetEngine CCTs are detected and indexed by default, and the Settings → Sources tab lists every registered CCT with include/exclude checkboxes (including CCTs registered by the NV oOS base+Pro plugin). Uncheck a CCT to exclude it from the next graph build.

= Does the plugin connect to external services? =

The core graph engine runs entirely on your server. The optional "Resolve External Entity" tool queries Wikidata (wikidata.org) when you explicitly ask it to look up a QID. Remote source drivers connect to user-configured endpoints (REST APIs, RSS feeds, SPARQL, etc.) only when you set them up in Settings. See the External services section below for full details.

= Do I have to pay for the NV oOS Complete bundle? =

No. This plugin is complete and fully functional for free. The NV oOS Complete bundle (the full NV oOS plugin, base + Pro) is an optional, separately installed paid product, sold off-directory by NV Digital Unlocked LLC under license from NV Digital Solutions. Purchases are covered by a 30-day money-back guarantee; see the vendor's Terms of Service and Refund Policy linked in the checkout. Prefer the free route? The checkout modal also links to a free download of the latest NV oOS base release.

= Does it work on multisite? =

Yes. The plugin supports WordPress multisite with per-site configuration.

= What happens if I deactivate? =

Cron schedules are cleared. Your data stays intact — reactivate at any time.

= What happens if I uninstall? =

All custom tables and options are removed (see `uninstall.php`). Export your graph first if you want to keep it.

== Privacy Notice ==

This plugin does not collect, store, or transmit any personal data by default. The core graph engine runs entirely on your WordPress server using your existing content.

**Remote Sources (opt-in only):** When you explicitly configure a remote source driver (e.g. Wikidata, REST API, RSS feed), the plugin sends HTTP requests to the URLs you provide. No data is sent off-site without your explicit setup. Remote source credentials (API keys, tokens, passwords) are stored in the database encrypted with AES-256-GCM via the OpenSSL PHP extension, falling back to base64 encoding with an admin warning when OpenSSL is unavailable.

**Optional AI Addons:** The companion plugin `nvoos-content-graph-ai` (not included in this plugin) sends content to third-party AI providers (OpenAI, Google Gemini, etc.) when configured. Refer to that addon's documentation for its privacy policies.

== External services ==

This plugin requires no external service for its core functionality. All graph data lives on your own WordPress server.

**Wikidata (wikidata.org)**

The optional "Resolve External Entity" tool and the Wikidata remote-source driver query `https://www.wikidata.org/w/api.php` — only on an explicit QID lookup (e.g. Q42) or a configured Wikidata source.

- **What is sent:** the QID you provide, plus standard HTTP metadata (server IP, user agent).
- **When:** only on explicit request; never automatic or in the background.
- **Used for:** fetching the entity's label, description and sitelinks as a node.
- **Service provider:** Wikimedia Foundation — Terms: https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use — Privacy: https://foundation.wikimedia.org/wiki/Policy:Privacy_policy

**User-configured remote sources (opt-in only)**

When you configure a remote source driver (REST API, RSS/Sitemap feed, SPARQL endpoint, webhook receiver, etc.) the plugin sends HTTP requests to the URLs you provide. What is sent depends on the endpoint; requests happen only on a manual sync, scheduled sync, or received webhook. Credentials are encrypted (AES-256-GCM via OpenSSL).

**Stripe payments (opt-in only)**

The "Get NV oOS Complete" buttons open an optional checkout for the NV oOS Complete bundle — the full NV oOS plugin (base + Pro), installed as a separate plugin. Card details go directly to Stripe (`js.stripe.com` iframe); the plugin never stores or transmits card data. Stripe.js loads only when the purchase modal opens; visiting the settings page contacts no third party. The checkout is created and verified by the vendor's server (NV Digital Solutions for NV Digital Unlocked LLC, seller of record). The plugin sends the product name, site URL, Stripe payment ID, admin email, buyer's country, an optional EU billing address for VAT, and a consent timestamp. A local purchase record is stored after payment. Payment is optional — the core plugin works without it.

- **Service provider:** Stripe, Inc. — Privacy: https://stripe.com/privacy

**NV oOS Complete download**

After purchase the Complete ZIP is offered for manual install via **Plugins → Add New Plugin → Upload Plugin**; an optional auto-installer is also offered. The ZIP comes from a signed, short-lived URL served by the vendor (backed by the GitHub release page, `github.com`). No data is sent to GitHub. A "Get the free NV oOS base version" link opens that release page; the plugin sends nothing to GitHub.

== Third-Party Libraries ==

This plugin bundles the following open-source libraries:

* **Cytoscape.js** v3.28.1 — MIT License — https://github.com/cytoscape/cytoscape.js
* **cytoscape-fcose** v2.2.0 — MIT License — https://github.com/iVis-at-Bilkent/cytoscape.js-fcose
* **layout-base** v2.0.1 — MIT License — https://github.com/iVis-at-Bilkent/layout-base
* **cose-base** v2.2.0 — MIT License — https://github.com/iVis-at-Bilkent/cose-base

All libraries are served locally from `assets/vendor/` and never loaded from third-party CDNs. Each library's license text ships alongside it (`assets/vendor/<name>/LICENSE`).

== Screenshots ==

1. Knowledge Graph — main explorer view
2. Settings — build schedule, auto-rebuild, and display options
3. Remote Sources — connect external data (Wikidata, REST APIs, RSS)
4. Sources — choose which post types and content types are indexed
5. Frontend embed — the [nvoos_graph] shortcode on any page
6. Graph Explorer — interactive Cytoscape.js visualization with search and node details
7. Lens mode — a full-bleed stage with the admin chrome hidden and a floating Fit/Exit pill
8. View presets and basis chips — switch layout and encoding, re-colour by Type, Community or Degree
9. Auto-pilot tour — focuses top-degree nodes in turn with the neighbourhood brightened and a depth-field focus

== Changelog ==

= 1.2.0 — 2027-01-02 =
* Added: zoom-aware label level-of-detail in the admin explorer and the front-end embed — a throttled screen-space pass keeps only labels that are inside the viewport and do not overlap (selected, highlighted and hovered nodes always keep theirs; hubs win collisions by degree; ordinary labels are capped per viewport area)
* Fixed: labels now hide and return as soon as you zoom across the label-zoom threshold — the threshold is applied by the same pass instead of waiting for the next style re-evaluation
* No new outbound call, no new CDN, no new bundled dependency (wp.org compliant)

= 1.1.0 — 2026-12-25 =
* New: standalone MCP endpoint (`/mcp`) exposing the 10 read-only graph tools (graph_stats, query_graph, get_node, get_neighbors, get_community, god_nodes, shortest_path, content_gaps, retrieve_context, list_remote_sources), plus `/.well-known/mcp` discovery documents. Toggle on the General settings tab (default on)

= 1.0.14 — 2026-12-24 =
* Added: "continuous lens" exploration — full-bleed Lens mode (F toggles, Esc exits) with a floating Fit/Exit pill, depth-field focus that keeps a selected node's neighbourhood bright and fades the rest, view presets (Explore / Communities / Density), basis chips (Type / Community / Degree), cluster level-of-detail on zoom, and an optional reduced-motion-gated auto-pilot tour
* Added: new visual_* settings (lens_enabled, depth_focus, cluster_mode, cluster_collapse_below, cluster_expand_above, tour_enabled, tour_interval_ms) with defaults and sanitization; the GET /graph/visual-config route now returns these keys plus `views`
* Added: shortcode/block attributes `lens` and `depth_focus`
* Added: `nvoos_content_graph/views` filter for addons to register custom view presets
* No new outbound call, no new CDN, no new bundled dependency (wp.org compliant)

Older changelog entries: see changelog.txt.
