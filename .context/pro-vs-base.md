# NV oOS Pro vs Base Version Guide

> **GSD Context File** — Load this when making decisions about Base vs Pro feature placement.
> Last reviewed: January 2, 2027 (v1.2.45 — no count move; zero diff in `includes/` and `addons/`).
> **New in v1.2.45:** the split does **not** move — the window has **zero diff in `includes/` and `addons/`**. All changes are in sub-projects and examples: `plugins/nvoos-content-graph` 1.1.0 → 1.3.1 (Proposal 238 3D lens + label LOD + PCP cleanup, sub-project track), `plugins/nvoos-forge-bridge` 0.9.0 → 0.9.1 (PCP cleanup, WordPress floor 6.2), `examples/nvoos-profile-graph` (MIT example) 3D view + focal navigation, and 21 npm packages to `0.1.0-alpha.6`. Counts: **~413 base + ~1,486 Pro (~1,899 total)**; addons 37; packages 30; coding-time skills 103; security classes 13; base REST controllers 37.
> **New in v1.2.44:** the split does **not** move. The two meta-sanitization fixes are Pro-side (`addons/pro/includes/class-wp-mcp-ai-jetengine-meta-helper.php`, `addons/pro/includes/rest/class-wp-mcp-ai-pro-records-rest-controller.php` — #9207/#9211); the OKF index-regeneration fix is base (`includes/okf/` — #9214). The new `examples/nvoos-profile-graph` (MIT) is an example, not an addon or Pro toolkit. Counts: **~413 base + ~1,486 Pro (~1,899 total)**; addons 37; packages 30; coding-time skills 103; security classes 13; base REST controllers 37.
> **New in v1.2.43:** the split does **not** move. The Pro addon's PHP floor rises **8.1 → 8.2** (#9176; base stays 8.1); the CRM DnD/association classes and workspace REST controller become conditional on `Nvoos\Core` contracts so base+Pro installs without `lib/core` degrade instead of fataling (#9182/#9183). Counts: **~413 base + ~1,486 Pro (~1,899 total)**; addons 37; packages 30; coding-time skills 103; security classes 13; base REST controllers 37.
> **New in v1.2.42:** the split moves **+15 Pro** — 8 `arch_*` (`addons/pro/includes/tools/architectural-design/bim-3d/`, gated by `enable_architectural_design_toolkit`) + 7 `video_*` (`addons/pro/includes/tools/video-production/`, gated by `enable_video_production_toolkit`), Proposal 233. Counts: **~413 base + ~1,486 Pro (~1,899 total)**; addons 37 (new `blender-worker` 0.1.0 sidecar); skills 103; security classes 13; base REST controllers 37.
> **New in v1.2.41:** the split does **not** move. `addons/shed-client` 0.1.0-alpha.1 is a **separate MIT addon** (an MCP client), not a Pro toolkit; the MCP Gateway Proposal 225 fix is gateway-server code. `research_product` (#9102) is a base + Pro behaviour fix (the shared research-completion trait lives in `addons/pro/includes/tools/research/`, the OpenAI client self-heal is base `includes/class-wp-mcp-ai-openai-client.php`). Counts: **~413 base + ~1,471 Pro (~1,884 total)**; addons 36 (new shed-client); packages 30; coding-time skills 103; security classes 13; base REST controllers 37.
> **New in v1.2.40:** the Robotics Mathematics toolkit (18 `robo_math_*` tools, Proposal 220) is **Pro** (`addons/pro/includes/tools/robotics-math/`, gated by `enable_robotics_math_toolkit`); the base registry is unchanged. The Python media-worker sidecar is a **separate addon** (`addons/media-worker-py/`), not a Pro toolkit. `addons/media-worker-py` also joins the addon count (35). Counts: **~413 base + ~1,471 Pro (~1,884 total)**.
> **New in v1.2.39:** the split does **not** move. The model-catalog `modality` field and the `get_models_by_provider()` chat-only default are base; MCP Gateway 0.6.0 (route ladder, breaker) is the addon; Docs Hub 0.17.1 and the dictation app are addon/sub-project. Counts: **~413 base + ~1,453 Pro (~1,866 total)**.
> **New in v1.2.38:** the split does **not** move. Unsloth's client, provider adapter, router/model-config/admin surfaces are base GPL in `includes/`; `lib/core` `UnslothClient` is MIT; the `SettingsStore` maps live in the three adapters (`lib/laravel-adapter` Proprietary, `lib/wordpress-adapter` and `lib/craft-adapter`); the embedded addon backend (`NV_oOS_Embedded_Unsloth_Backend`) and Pro inference-backend selector live in `addons/embedded` and `addons/pro`. The `add_logo` placement engine is base (`includes/tools/`). Docs Hub moves 0.5.3 → 0.13.0 in `addons/docs-hub` (GPL). Counts: **~413 base + ~1,453 Pro (~1,866 total)**.
> **New in v1.2.37:** the split moves by **29 Pro** — the Robotics Training toolkit (24 `robotics_*` tools plus its CPTs, services and parsers) and Flowhub Order Ahead (5 `flowhub_*` tools, `WP_MCP_AI_FlowHub_OAuth`/transport/order service/store/settings/scheduler, and the `mcp-ai-pro/v1` postback controller) all live in `addons/pro/` under `LicenseRef-Proprietary`. The base side is unchanged in count: `graphic_editor_plus` (`includes/tools/`, GPL) gains `add_logo` parameters/vision-aware placement only. Proposal 209's `lib/core` ACP projection contracts (`AcpProjectionStateInterface`, `AcpSessionProjectorInterface`, `ProjectingAcpSessionStore`, `AcpSessionProjectorReconciler`) are MIT `lib/core`; the WordPress durable store/projector are base GPL in `includes/acp/`, and the Laravel `DatabaseAcpSessionStore`/`TranscriptAcpSessionProjector` are Proprietary in `lib/laravel-adapter`. Counts: **~413 base + ~1,453 Pro (~1,866 total)**.
> **New in v1.2.36:** the split does **not** move. The ACP v1 core is MIT `lib/core`, the WordPress bridge is base GPL in `includes/acp/`, and the Laravel parity is Proprietary in `lib/laravel-adapter`/`docker/laravel` — none registers a plugin tool. The bootstrap loader optimization is base; the lazy Pro vendor shim is Pro infrastructure. The local adapter `@nvdigitalsolutions/nvoos-acp` is a standalone MIT npm package. Counts: **~413 base + ~1,424 Pro (~1,837 total)**.
> **New in v1.2.35:** the split does **not** move. The window adds no tool on either side: `WP_MCP_AI_AI_Safety_Guard` is base GPL in `includes/security/`, and the client-IP resolver is an existing base helper now called by the two rate limiters. Counts: **~413 base + ~1,424 Pro (~1,837 total)**.
> **New in v1.2.34:** the split moves by **4 Pro**. The new CRM tools and the workspace snapshot store live in `addons/pro/`; the Proposal 194 `lib/core` primitives and the `lib/laravel-adapter` stores are dual-layer and described, not counted. Proposal 198 (#8933) moves no count: its confidence/calibration, drift/degradation, quarantine/trust, router-weight and concept-ruler classes are `lib/core` MIT plus Pro Proprietary infrastructure and are described, not counted. Counts: **~413 base + ~1,424 Pro (~1,837 total)**.
> **New in v1.2.31:** the split moves by **2 Pro**. `get_business_profile` / `update_business_profile` and the profile/lineage/import-gate classes are Proprietary in `addons/pro/includes/tools/crm/profile/`; the seeder guard and registry are base GPL. Counts: **~406 base + ~1,413 Pro (~1,819 total)**.
> **New in v1.2.30:** the split moves by **46 base + 2 Pro**. The Frappe client and the OpenAI facade are MIT `lib/core`; the WordPress tool shells are base GPL in `includes/tools/` and register only when `lib/core` exists, so a wp.org base build without `lib/` advertises none. The reservation engine (`Reservation_DB`, `Reservation_Service`, `Reservation_REST`) and its two tools (`create_reservation`, `get_table_availability`) are Pro; the public `nvoos-booking/v1` routes live with them. Counts: **~406 base + ~1,411 Pro (~1,817 total)**.
> **New in v1.2.29:** the split moves by **one Pro tool** — `place_providers` — because the WordPress storage, capability checks and partner credentials stay in `addons/pro`, while the Places model, `PlacesService`, the landing policy and the link rules are MIT in `lib/core`. Counts: **~360 base + ~1,409 Pro (~1,769 total)**. The same rule governs the rest of the window: the Proposal 177 policy/eval/audit cores are MIT `lib/core` services with no WordPress adapter yet (described, not counted), the Laravel Places binding is Proprietary `lib/laravel-adapter`, and Kitesurf is a media-worker/rendering surface, not a plugin tool.
> **Post-window (#8644–#8675):** counts are **unchanged** (~360 base + ~1,409 Pro / ~1,769). The new surfaces split by ownership: the REST policy gate, the DB policy guard, the audit chain/retention/export and the eval import/review/matrix/smoke classes are **base** (`includes/`), while the database kernel they can call remains **Pro** (`addons/pro/lib/database`); the MIT `lib/core` additions (`ClaimNormalizer`, `WilsonInterval`) are described, not counted. The Cognition Builder Profile and the MongoDB PD-11 fixture are sub-project/app surfaces, not addons.
> **New in v1.2.28:** the split moves by **five Pro tools** — `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models` and `ml_job_status` — all gated by the Advanced Analytics toolkit, `wp_mcp_ai_ml_enabled` and **PHP 8.2+**. Counts: **~360 base + ~1,408 Pro (~1,768 total)**. The engine is a **shared package surface, not a registry**: eight estimators plus calibration, explainability and drift live in `lib/core` and are described, not counted; the WordPress adapters (`MlModelStore`, `MlPayloadStore`, `MlArtifactCache`, `MlMetricSink`, `MlJobDispatcher`) and the Laravel store/jobs/policy are infrastructure. Base is untouched (zero registry diff).
> **New in v1.2.27:** the split moves by **one Pro tool** — `get_gmail_threads` (batch Gmail thread read, Pro because it uses the Pro Gmail client) — while base `search_gmail` only gains parameters. Counts: **~360 base + ~1,403 Pro (~1,763 total)**. Two placement rules are reinforced: **a wire-side artefact is not a registry tool** (the three new `packages/*` and `addons/nvoos-mcp-tool-pack` author/consume tools over MCP — described, not counted), and **a shared package's licence does not change the split** (`lib/core` stays the MIT kernel while `addons/pro` stays proprietary).
> **New in v1.2.26:** the base/Pro split is **untouched** — `includes/class-wp-mcp-ai-tool-registry.php`, `addons/pro/mcp-ai-wpoos-pro.php` and the whole of `includes/` have **zero diff**, so the count stays **~360 base + ~1,402 Pro (~1,762 total)**. The window's only registrations question was the shared form-ingress core, and `lib/forms-core` is a **package**, not a registry: both bridges call it in-process, no tool is registered, and it is described, not counted. The placement rule the window reinforced is the **licence** half of the same split: the free Forge Bridge (GPLv3, wp.org) and the commercial Astro Bridge (proprietary) share `lib/forms-core` (MIT) but never each other's code — security is never the paid difference (Proposal 171 D-7).
> **New in v1.2.23:** the window's **62 new `lib/core` Tool classes** (image pipeline, video, document, completion seam, assistant portability, discovery) are **core-package** tools served from the package's own registry — the plugin registry has zero diff, so base/Pro totals stay ~360 + ~1,388 (~1,747). The media worker's image/document/video **routes** are worker surfaces, not plugin tools; `publish_to_social` is human-gated (`dry_run` default, `schedule` refused). Per-tool daily quotas (`nvoos_tool_quotas*`) apply per estate and tool. The Pro addon tracks the release (`WP_MCP_AI_PRO_VERSION` 1.2.23) and no `addons/**` header moved.
> **New in v1.2.21:** the 090-K harness, the 090-M readiness manifest, the 27-signal posture catalogue and the 090-D/E classroom ports all land in **`lib/core`** (core registry only) — base/Pro totals stay **~360 base + ~1,388 Pro (~1,747 total)** with **zero plugin-registry registrations**. The Laravel runtime work (workflows, remote sites, MCP Apps, token manager, slash commands, skills catalogue, OKF drawer, media ops) is runtime/adapter code, not tool placement. The QuickBooks Online MCP connection type is a Pro Remote Sites feature; its shared OAuth/handshake policy lives in `lib/core`.
> **New in v1.2.20:** `media_model_capabilities` and `enhance_media_prompt` are **base** tools (+2 base → ~360 base + ~1,388 Pro, ~1,747 total). The **toolkit manifest engine** (`addons/pro/includes/toolkits/`, the `mcp-ai-pro/v1/toolkit-manifests` controller and the console screens) is **Pro**; its validator, records contract and research service live in `lib/core` so the Laravel host shares them. **Commercial entitlement** (`ProPlanCatalog` + `LicensedProEntitlement`) and `ReadOnlyToolGuard` are runtime-wide concerns, not tool-placement decisions. The `lib/core` ports keep their own registry (dual-layer rule) and are never counted in base/Pro totals.

---

## Overview

NV oOS has two distribution modes:

| Mode | Constant | Tools | Description |
|------|---------|-------|-------------|
| **Base** | `WP_MCP_AI_BASE_VERSION = true` | ~358 core tools | Open-source, WordPress.org compatible |
| **Full (Pro)** | `WP_MCP_AI_BASE_VERSION = false` | ~1,747 tools (~360 base + ~1,388 Pro; live registry authoritative) | Premium addon with third-party integrations |

---

## Decision Framework: Base or Pro?

### → Put in BASE if:
- Core WordPress functionality (posts, pages, users, media, options, taxonomies)
- No third-party API dependencies
- No paid service integrations
- No proprietary data formats
- Useful to any WordPress site owner

### → Put in PRO if:
- Requires paid third-party API (OpenAI Pro tiers, Shopify, Upwork, etc.)
- Requires optional plugins (JetEngine, WooCommerce, Elementor, Rank Math)
- Advanced orchestration or multi-agent features
- Healthcare/medical tools (HIPAA-sensitive)
- Enterprise features (DICOM imaging, custom workflows)
- CRM integrations (Upwork, Bitwarden, Firefly)
- Cannabis dispensary management (FlowHub API integration)
- Shopify e-commerce sync (Shopify Admin API integration)
- Chat channels (Slack, Teams, Discord, WhatsApp, Telegram)
- Server management (DietPi, SSH proxy, provisioning)
- AI safety features (Layer I guardrails, jailbreak detection)
- SaaS platforms (Schedule Anything with Stripe)
- Advanced AI features (code interpreter, speech services via LibreChat)
- Meta-Harness auto-optimization (trace capture, search engine, proposer, auto-deploy)
- Agent delegation (inline execution, REST dispatch, cron resilience)
- Tool presets system (essentials layers, auto-upgrade, deduplication)

---

## Code Guard Patterns

### Checking for Pro Addon
```php
// Check if Pro addon is active:
if ( class_exists( 'WP_MCP_AI_Pro' ) ) {
    // Pro-only code
}
```

### Checking Base Version Flag
```php
// In base plugin code:
if ( ! defined( 'WP_MCP_AI_BASE_VERSION' ) || ! WP_MCP_AI_BASE_VERSION ) {
    // Only runs in full (non-base) mode
}
```

### Checking Optional Dependencies
```php
// JetEngine:
if ( function_exists( 'jet_engine' ) ) {
    // JetEngine-specific code
}

// WooCommerce:
if ( class_exists( 'WooCommerce' ) ) {
    // WooCommerce-specific code
}

// Elementor:
if ( did_action( 'elementor/loaded' ) ) {
    // Elementor-specific code
}

// Rank Math:
if ( class_exists( 'RankMath' ) ) {
    // Rank Math-specific code
}
```

---

## File Structure by Version

### Base Version Files
```
mcp-ai-wpoos.php                    # Main plugin file
mcp-ai-wpoos-base.php               # Base-only entry point
includes/
├── tools/class-wp-mcp-ai-tool-*.php    # ~358 core tools
├── class-wp-mcp-ai-transcript-retention.php  # Transcript retention (base)
├── class-wp-mcp-ai-rest.php            # Core REST API
├── class-wp-mcp-ai-admin.php           # Core admin
└── ...
```

### Pro Version Files
```
addons/pro/
├── mcp-ai-wpoos-pro.php                # Pro addon main file
├── includes/
│   ├── tools/                          # Pro tools
│   ├── tools/{category}/               # Categorized pro tools
│   ├── admin/                          # Pro admin sections
│   ├── rest/                           # Pro REST controllers
│   └── class-wp-mcp-ai-*.php           # Pro classes
```

---

## Optional Dependency Tools

| Dependency | Tools Added | Toolkit Flag |
|-----------|-------------|-------------|
| JetEngine | 5 additional CCT tools | `enable_jetengine_toolkit` |
| WooCommerce | 3 e-commerce tools | `enable_woocommerce_toolkit` |
| Elementor | 1 widget tool | (auto-detected) |
| Rank Math | 1 SEO analysis tool | `enable_seo_toolkit` |
| WPCode | 1 code snippet tool | `enable_wpcode_toolkit` |

---

## Toolkit Enable Flags

Pro tools can be conditionally enabled via admin settings:

```php
// In Pro tool registration:
if ( $this->is_toolkit_enabled( 'enable_crm_toolkit' ) ) {
    $this->register_tool( 'WP_MCP_AI_Tool_Search_Upwork_Jobs' );
    $this->register_tool( 'WP_MCP_AI_Tool_Score_Upwork_Job' );
    $this->register_tool( 'WP_MCP_AI_Tool_Draft_Upwork_Proposal' );
}
```

Available toolkit flags:
- `enable_crm_toolkit`
- `enable_health_toolkit`
- `enable_woocommerce_toolkit`
- `enable_jetengine_toolkit`
- `enable_seo_toolkit`
- `enable_wpcode_toolkit`
- `enable_media_toolkit`
- `enable_workflow_toolkit`
- `enable_dietpi_toolkit`
- `enable_librechat_toolkit`
- `enable_schedule_anything_toolkit`

---

## Testing Both Versions

When a story touches code that runs in both modes, test with:

```php
// Test in Base mode:
define( 'WP_MCP_AI_BASE_VERSION', true );
// ... test that pro features are NOT available

// Test in Full mode:
define( 'WP_MCP_AI_BASE_VERSION', false );
// ... test that pro features ARE available
```

In CI, the phpunit.xml.dist runs in standard mode. To test base mode:
```bash
WP_MCP_AI_BASE_VERSION=1 vendor/bin/phpunit
```

---

## WordPress.org Compliance (Base Version Only)

When modifying base plugin code, verify:
- No output escaping violations
- ABSPATH guards on all non-root files
- No hardcoded admin menu positions
- All strings translated via `__()` / `_e()`
- No direct database schema modifications without upgrade hooks
- `plugin_action_links` for settings link (not hardcoded menu URL)
