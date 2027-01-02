# NV oOS Tool Registry Context

> **GSD Context File** — Load this when working on tool implementations, toolkits, MCP servers, or OKF tools.
> Last reviewed: January 2, 2027 (v1.2.45 — no count change: ~413 base + ~1,486 Pro, ~1,899 total).
> **New in v1.2.45 (no count change — ~413 base + ~1,486 Pro, ~1,899 total):** `includes/` and `addons/` have **zero diff** — the window registers no tool on either side and the plugin registry is untouched. All work is in sub-projects, examples and packages: `examples/nvoos-profile-graph` explorer 3D view + focal navigation (#9225–#9241), `plugins/nvoos-content-graph` 1.1.0 → 1.3.1 (3D lens + node list + PCP cleanup, sub-project), `plugins/nvoos-forge-bridge` 0.9.0 → 0.9.1 (PCP cleanup), 21 npm packages → `0.1.0-alpha.6` (#9239). The 10 read-only content-graph MCP tools and their registration are unchanged.
> **New in v1.2.44 (no count change — ~413 base + ~1,486 Pro, ~1,899 total):** `includes/class-wp-mcp-ai-tool-registry.php` and the Pro tool registration have **no diff**; the window registers no tool on either side (the only `addons/pro/includes/tools` touch is a `phpcs:ignore` comment in `class-wp-mcp-ai-database-tool-base.php`, #9209; the five new `get_slug()` definitions are `examples/nvoos-profile-graph` test fixtures). The JetEngine meta helper (#9207) and records REST controller (#9211) fixes are meta sanitization, not tool registration; the OKF reader/writer fix (#9214) is docs scanning. `examples/nvoos-profile-graph` (Proposal 236) is a standalone example.
> **New in v1.2.43 (no count change — ~413 base + ~1,486 Pro, ~1,899 total):** `includes/class-wp-mcp-ai-tool-registry.php` and the Pro tool registration have **no diff**; the window registers no tool on either side. The base+Pro CRM guards (#9182/#9183) load the DnD/association classes and workspace REST controller only when the `Nvoos\Core` contracts exist; `addons/pro/composer.json` raises the Pro PHP floor to 8.2 (#9176) and the Pro tool bundle (`generate-excel.bundle.js`) is rebuilt for minimatch 11.0.31 (#9193).
> **New in v1.2.42 (+15 Pro — ~413 base + ~1,486 Pro, ~1,899 total):** Pro gains **8 `arch_*` tools** (`addons/pro/includes/tools/architectural-design/bim-3d/`, gated by `enable_architectural_design_toolkit`) and **7 `video_*` tools** (`addons/pro/includes/tools/video-production/`, gated by `enable_video_production_toolkit`) per Proposal 233 (#9138). A default-OFF `blender_3d` MCP tool group and a generic `tool_groups` config key are added to `WP_MCP_AI_Toolkit_Server_Base`. Addons 36 → 37 (new `blender-worker` 0.1.0 sidecar); base registry (`includes/class-wp-mcp-ai-tool-registry.php`) unchanged.
> **New in v1.2.41 (no count change — ~413 base + ~1,471 Pro, ~1,884 total):** `includes/class-wp-mcp-ai-tool-registry.php` and `addons/pro/mcp-ai-wpoos-pro.php` have **no diff**; the window registers no tool on either side. `addons/shed-client` 0.1.0-alpha.1 is an MCP **client** (stdio→HTTP shim) — it does not register in the plugin registry. `research_product` (#9102) is a behaviour fix (the shared research-completion trait matches `/^gpt-[5-9](?:\.|$)/` + o-series for the `max_completion_tokens` rename). Content Graph 1.0.14 (#9108/#9111) is the sub-project; MCP Gateway 0.6.0 gains the Proposal 225 tool-prefix validation (3 tests) without a version bump. Addons 35 → 36 (new `shed-client`); packages 28 → 30 (`nvoos-graph-theme`, `nvoos-content-graph-client` 1.1.0).
> **New in v1.2.40 (+18 Pro — ~413 base + ~1,471 Pro, ~1,884 total):** Pro gains **18 `robo_math_*` tools** (`addons/pro/includes/tools/robotics-math/`, Proposal 220, gated by `enable_robotics_math_toolkit`): `robo_math_rotation`, `robo_math_transform`, `robo_math_forward_kinematics`, `robo_math_inverse_kinematics`, `robo_math_jacobian`, `robo_math_workspace`, `robo_math_triangulate`, `robo_math_lidar_to_points`, `robo_math_sensor_fusion`, `robo_math_kalman_filter`, `robo_math_plan_path`, `robo_math_avoid_obstacles`, `robo_math_trajectory`, `robo_math_pid_step`, `robo_math_simulate_step_response`, `robo_math_evaluate_policy`, `robo_math_reward_aggregate`, `robo_math_plot`. Deterministic pure-PHP computation (never a model), advisory and off-robot, REP 103 conventions, per-result `diagnostics`, 20-fixture oracle catalog. The Pro coverage manifest gains 28 new basenames (18 tool classes + 10 service/settings classes). Base registry unchanged.
> **New in v1.2.39 (no count change — ~413 base + ~1,453 Pro, ~1,866 total):** `includes/class-wp-mcp-ai-tool-registry.php` and `addons/pro/mcp-ai-wpoos-pro.php` have **no diff** in the #9042–#9077 window; no `get_slug()` additions or new tool files. Only `get_gdacs_events` changes its default model (`gpt-5` → `gpt-6.2-sol`) with the 2026.12.20 catalog refresh (#9054). Docs Hub 0.17.1 and MCP Gateway 0.6.0 live in the addons, not the plugin registry; the dictation app Stage-2 chain and Astro Forge operator controls are sub-project work.
> **New in v1.2.38 (no count change — ~413 base + ~1,453 Pro, ~1,866 total):** `includes/class-wp-mcp-ai-tool-registry.php` and `addons/pro/mcp-ai-wpoos-pro.php` have **no diff**; the window registers no tool on either side. `graphic_editor_plus` (#9029/#9031/#9032/#9033/#9035) only gains `add_logo` parameters and placement-engine result fields. Unsloth (#9037) is a provider client (`includes/class-wp-mcp-ai-unsloth-client.php`, `includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php`), not a tool; its `lib/core` counterpart (`Nvoos\Core\Infrastructure\Provider\UnslothClient`) is dual-layer and not counted. Docs Hub 0.13.0 (#9039) adds REST/MCP/CLI surfaces in the addon, not plugin tools.
> **New in v1.2.37 (~413 base + ~1,453 Pro, ~1,866 total):** Pro gains **29** — **24 `robotics_*` tools** (`addons/pro/includes/tools/robotics-training/`, Proposal 210, gated by `enable_robotics_training_toolkit`; the off-robot read-only Robot Companion subset also gated by `enable_robot_companion`) and **5 Flowhub Order Ahead tools** (`flowhub_orders`, `flowhub_order_status`, `flowhub_order_create`, `flowhub_customer_lookup`, `flowhub_customer_sync`, in `addons/pro/includes/tools/flowhub/`, Proposal 211). The base registry is **unchanged**: `includes/tools/class-wp-mcp-ai-tool-graphic-editor-plus.php` (#9027) only gains `add_logo` parameters and vision-aware placement. The new Pro REST controller `addons/pro/includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php` is not a tool. The capability-flags catalogue and Pro coverage manifest were regenerated in-window (#9022/#9025).
> **New in v1.2.36 (no count change — ~413 base + ~1,424 Pro, ~1,837 total):** zero `get_slug()` additions and zero new tool files. `includes/class-wp-mcp-ai-tool-registry.php` has no diff; `addons/pro/mcp-ai-wpoos-pro.php` changes only for the lazy Pro vendor autoloader (`wp_mcp_ai_pro_register_tools()` forces `wp_mcp_ai_pro_load_vendor_autoloader()` before requiring tool files) — no registration change. The ACP bridge core (`lib/core/src/Application/Acp/`) and host adapters (`includes/acp/`, Laravel) are dual-layer/infrastructure, described not counted.
> **New in v1.2.35 (no count change — ~413 base + ~1,424 Pro, ~1,837 total):** `includes/class-wp-mcp-ai-tool-registry.php` and `addons/pro/mcp-ai-wpoos-pro.php` have **no diff**; the window registers no tool on either side, so the tool presets, the capability-flag catalogue and the readiness manifest stay closed. The AI-safety guard (`includes/security/class-wp-mcp-ai-ai-safety-guard.php`) and the client-IP rate-limit path are enforcement seams, not tools — described, not counted.
> **New in v1.2.34 (~413 base + ~1,424 Pro, ~1,837 total):** Pro gains **4** — `manage_crm_dnd` (DND get/set/clear), `manage_crm_association` (typed link/unlink) and the workspace snapshot pair `export_workspace_snapshot`/`import_workspace_snapshot` (registered through the CRM toolkit map). The base registry is unchanged. Proposal 194's tag, sending-identity/reputation, workflow wait/re-entry, lost-reason/speed-to-lead and bot-persona/NPS primitives are `lib/core` classes with host stores and are described, not counted. The CRM send gate now treats an absent DND row as clear and an unreadable stored record as `unknown`. Proposal 198 (#8933) adds **no tools**; it hardens `wake_up_context` behind the shared-state guard and extends `ml_train` with `metric_baseline`/`degradation`, while its confidence, drift, quarantine, router-weight and concept-ruler classes are infrastructure and described, not counted.
> **New in v1.2.31 (~406 base + ~1,413 Pro, ~1,819 total):** Pro gains `get_business_profile` and `update_business_profile` (`addons/pro/includes/tools/crm/profile/`), gated by the CRM toolkit. The base registry is unchanged; the seed registry (`includes/knowledge-base/seed-registry.json`) is data, not a tool surface.
> **New in v1.2.30 (~406 base + ~1,411 Pro, ~1,817 total):** base gains **46 Frappe tools** (`includes/tools/class-wp-mcp-ai-tool-frappe-*.php`), registered through `wp_mcp_ai_default_tools` only when `lib/core/src` exists so a wp.org base build without `lib/` never advertises them. The set covers discovery (`frappe_search_doctypes`, `frappe_describe_doctype`), reads/counts (`frappe_list_documents`, `frappe_get_document`, `frappe_count_documents`), draft-only creates (`frappe_create_note`, `frappe_create_todo`, plus lead/helpdesk/leave), comments, `frappe_aggregate`/reports, ERP ageing/stock/project/finance and reorder/quotation/PO drafts, Lending, Wiki/Gameplan/Raven, Suite, Insights, LMS, Builder and Education. Pro gains **2** — `create_reservation` and `get_table_availability` (`addons/pro/includes/tools/calendar-booking/`) — added to `ToolCapabilityFlagCatalogue` (1,486 → 1,488). The `lib/core` Frappe client, OpenAI facade and Pro reservation service are dual-layer/infrastructure and described, not counted. The 15 `@since 1.2.29` tags on the new OpenAI REST controller are corrected to 1.2.30; the Frappe tools' `@since 1.2.0` and the reservation module's `1.0.0` are recorded module families (OI-1).
> **New in v1.2.29 (~360 base + ~1,409 Pro, ~1,769 total):** `includes/class-wp-mcp-ai-tool-registry.php` has **no diff**. The Pro Places toolkit gains **one** tool — **`place_providers`** (`addons/pro/includes/tools/places/class-wp-mcp-ai-tool-place-providers.php`: `links` returns grouped outbound descriptors, `sync` runs through `PlacesService::syncProvider()` with a dry run, `lookup` is an admin-only Tripadvisor preview) — registered with the Places module and added to the `location_services` tool preset and the capability-flag catalogue. The Places domain/application/contracts live in `lib/core` (MIT) and are **not counted** (dual-layer rule), as are the Proposal 177 policy/eval/audit services. The toolkit's 13 slugs are frozen by `PlaceToolCatalog` and `tests/test-places-tool-catalog-parity.php` (both directions). The regenerated capability-flag catalogue reports **1,486** tools.
> **Post-window (#8644–#8675):** the registry file changes, but **no tool is registered** — `WP_MCP_AI_Tool_Registry::execute_tool()` gains a pre-execution `WP_MCP_AI_Db_Policy_Guard::maybe_enforce()` call after the capability check (non-`db_` slugs untouched). Counts hold at **~360 base + ~1,409 Pro (~1,769 total)** and the capability-flag catalogue stays **1,486**. The new audit/eval/policy classes in `includes/` are infrastructure (CLI and gates), not tools.
> **New in v1.2.28 (~360 base + ~1,408 Pro, ~1,768 total):** `includes/class-wp-mcp-ai-tool-registry.php` has **no diff**. The Pro registry gains **five** ML tools — `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models` (`addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-ml-*.php`) and the new **`ml_job_status`** — loaded with the ML service and trait, and added to `ToolCapabilityFlagCatalogue` so the readiness gate stays closed. The engine itself lives in `lib/core` (`Domain/Ml`, `Infrastructure/Ml`, `Application/Ml`) and is **not counted** (dual-layer rule, described not counted). The Pro analytics tools that were rewritten to call it (`churn_prediction`, `customer_segmentation`, `revenue_forecast`, `inventory_forecast`) keep their existing slugs. The regenerated Pro coverage manifest reports **1,432** Pro / **331** base tool classes, matching the +5 delta.
> **New in v1.2.27 (~360 base + ~1,403 Pro, ~1,763 total):** `includes/class-wp-mcp-ai-tool-registry.php` has **no diff**. The Pro registry (`addons/pro/mcp-ai-wpoos-pro.php`) gains **one** tool — **`get_gmail_threads`** (`addons/pro/includes/tools/google-workspace/class-wp-mcp-ai-pro-tool-get-gmail-threads.php`), the batch read path (1–25 thread IDs, `read_mode=metadata` default at 40 quota units/thread vs 120, per-thread `errors[]`, `max_total_chars`) — and the `tool-presets` Google group gains the slug. The base `search_gmail` tool only gains parameters (`noise_filter`, date bounds, `exclude_domains`, `has_attachment`), so base stays ~360. The three new `packages/*` (`nvoos-mcp-client`, `nvoos-mcp-client-py`, `nvoos-tool-types`) and `addons/nvoos-mcp-tool-pack` are **wire-side artefacts** — they author or consume tools over MCP and register nothing in the plugin registry (dual-layer rule, described not counted).
> **New in v1.2.26 (no count change — ~360 base + ~1,402 Pro, ~1,762 total):** `includes/class-wp-mcp-ai-tool-registry.php`, `addons/pro/mcp-ai-wpoos-pro.php` and the whole `includes/` tree have **no diff** in this window. The new `lib/forms-core` package is consumed **in-process** by the two WordPress bridges — it registers no tool, so the dual-layer described-not-counted rule does not even apply; it is simply infrastructure. `lib/core` gained documentation only.
> **New in v1.2.23 (zero tool-count change — ~360 base + ~1,388 Pro, ~1,747 total):** `includes/class-wp-mcp-ai-tool-registry.php` has **no diff**. `lib/core/src/Tool/` gains **62 classes** (59 concrete + 3 abstract bases) — the image pipeline, video, document and completion-seam families plus assistant portability and discovery — which the package serves from its own registry (dual-layer rule). **Capability flags get one canonical vocabulary** plus a CI gate; **addition-only** tool flag overrides ship (`nvoos_tool_flag_overrides`); **per-tool daily quotas** land (`nvoos_tool_quotas*`); the **necessity gate is switched on** with approval tickets and a pre-approved media policy; readiness triage attaches evidence to 66 rows and serves the HuggingFace dataset tools **on evidence** (per-tool tests + a documented token path) instead of 1.2.22's `unavailable` classification. `publish_to_social` is human-gated (`dry_run` default, `schedule` refused, ticket spent once).
> **New in v1.2.21 (zero tool-count change — ~360 base + ~1,388 Pro, ~1,747 total):** **no plugin-registry registrations in-window** — `includes/class-wp-mcp-ai-tool-registry.php` has no diff. Every port is `lib/core` (`GenerateEmailTemplateTool`, `EnableReasoningModeTool`, 13 `Tool/Classroom/*`, the harness and readiness services) and keeps its own core registry (dual-layer rule). Tool registration on the Laravel runtime now derives from `lib/core/resources/tool-readiness.php` (223 classes, closed vocabulary) via `ManifestToolRegistrar`, audited by `bin/audit-tool-readiness.php` in the `Tool Readiness` CI job — nineteen prompt-builder stand-ins were excluded because they shared a real tool's slug. Coding-time skills stay **85** (in-place updates only).
> **New in v1.2.20 (+2 base — ~360 base + ~1,388 Pro, ~1,747 total):** #7598 registers **`media_model_capabilities`** and **`enhance_media_prompt`** in `includes/class-wp-mcp-ai-tool-registry.php`; the five media-generation tools (`generate_sora_video`, `generate_veo_video`, `generate_omni_video`, `generate_higgsfield_image`, `generate_higgsfield_video`) derive their schema enums from the new **`includes/data/media-model-catalog.json`** (v1.1.0, 12 models) instead of literals. The media-model catalog is a **generative-media** registry and is **not** counted in the 18 chat providers. The `lib/core` ports (`verify_information`, `validate_tool_schema`, `create/update/delete project/task`) keep their own core registry and are never counted in base/Pro totals (dual-layer rule). The Pro toolkit engine is **manifest data + REST**, not tool registrations. Coding-time skills: **85** (`mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-service-exchange` added in-window; count surfaces already correct).
> **New in v1.2.19 (zero tool-count change — ~358 base + ~1,388 Pro, ~1,745 total unchanged):** **no registrations in-window** — `includes/class-wp-mcp-ai-tool-registry.php` changed only for the SPDX header insert (#7545), so the registry and the Pro tool map are byte-equivalent apart from licence lines. The window's tool-adjacent work is behavioural, not catalog: `ezuite_inventory` now emits `printing_name`/`group_name`/`remark` (#7575, an existing tool's response shape), and the auto-select index cache is keyed by the normalised requested tool set (#7534) so a narrow caller can no longer hide tools from a wider one. `lib/core`'s `@package Nvoos\Core @since 1.0.0 / 2.0.0 @license MIT` SPDX tags are the MIT package's own version convention, **not** plugin release tags and **not** an OI-1 group. Skills: **82 → 83** (+`nvoos-forge-deploy`).
> **New in v1.2.18 (+10 Pro — ~358 base + ~1,388 Pro, ~1,745 total):** Proposal 129 (#7513) registers ten CRM admissibility tools — `verify_lead_email`, `check_sending_domain`, `get_sending_readiness`, `manage_sending_warmup`, `collect_prospect_signals`, `explain_prospect_fit`, `query_signal_cohort`, `export_outreach_csv`, `preview_pre_send_gate`, `review_held_send` (all in the `addons/pro/mcp-ai-wpoos-pro.php` CRM map; 3 schedule presets + 2 workflow presets + the `sales_crm` tool preset also updated). Zero base registrations. The forge/storefront/bridge/QB-MCP surfaces are app-side or sub-project-owned (described, not counted); #7529's registry work is a **schema-contract audit** (`audit_registry_contract()`, 446 tools), not a registration, and #7490 changes tool *selection*, not the catalog. Skills: **81 → 82** (new `mcp-ai-wpoos-qb-desktop`).
> **New in v1.2.17 (zero tool-count change — ~358 base + ~1,378 Pro, ~1,735 total unchanged):** no plugin-registry or Pro-map registrations in-window. #7412's `GET /mcp-ai-pro/v1/schedules/fleet-stats` is a REST route, not a tool; the bridge checkout/catalog surfaces (`/checkout*`, `cart/sync`, `woo-login/{token}`, the Proposal 112 `migrate-native` WP-CLI) are addon-side (`addons/nvoos-astro-bridge` — described, not counted); the storefront `content_*` + `shop_get`/`shop_update` tools are app-side `/mcp` surfaces (#7408/#7414); #7416/#7417/#7440 touch model-catalog data + mirrors, not tool registrations. Skills: no new skill folders in-window (81 unchanged — in-place updates only).
> **New in v1.2.15 (zero tool-count change — ~355 base + ~1,378 Pro, ~1,732 total):** no plugin-registry or Pro-map registrations in-window. The Astro Forge (Proposal 096) 29 + 3 meta tools live in `examples/nvoos-astro-forge` (app-side MCP surface — described, not counted), the nvoos-astro-mcp 20 tools are addon/app-side (#7320), the standalone `plugins/nvoos-forge-bridge` (0.1.0) is a sub-project with its own track, and #7321/#7326/#7327/#7330/#7328 are SPA/bridge/session surfaces. Skills: two new coding-time skills (`astro-forge` #7336, `gateway-ops` #7350 — 79 → 81).gistrations in-window. The Astro Bridge addon (renamed `nvoos-astro-bridge` 1.0.1, sub-project — described, not counted) and the MCP gateway policy layer (#7269, addon-side Node) touch no tool slugs; the F&B multi-connection work (#7263/#7266/#7268) extends existing `fnb_*` tools' parameters (`connection_id` overrides) without new registrations. Skills: three new coding-time skills (`astro-storefront`, `git-ops`, `sdk-v2-server-ops` — 76 → 79).
> **New in v1.2.13 (+1 Pro — ~355 base + ~1,378 Pro, ~1,732 total):** #7247 (Proposal 091 Track E) registers **`export_annotation_dataset`** in the Pro tools map (+ `addons/pro/includes/tools/class-wp-mcp-ai-tool-export-annotation-dataset.php`); #7256 folds it into the `assistant_management` preset + both coverage manifests. `lib/core/src/Tool/` gained zero tools (dual-layer rule — the ProviderRouter fallback chains are framework-internal). The CG-AI `searchHybrid` tool (#7247 Track C) is sub-project-owned (described, not counted). #7239's pagination, #7257's `session/me`, and #7240/#7242/#7244/#7258's OAuth/scoping work are REST/SPA/connection-seam surfaces — no new slugs.
> **New in v1.2.11 (zero tool-count change — ~355 base + ~1,377 Pro, ~1,731 total unchanged):** no registry registrations in-window. #7199's `WP_MCP_AI_Chat_Stream_Offload_Worker` is a service (`includes/services/`) + job-type (`chat_stream_continuation`); #7197's `WP_MCP_AI_REST_Cache_Control` is a REST helper; #7193's `effective_flag_key()` is a dashboard-gating seam; #7191's repository/seeder fixes change reseeding behavior, not slugs. #7189 adds no tools — it fixes how REST-bridge provider classes load. No new slugs.
> **New in v1.2.10 (zero tool-count change — ~355 base + ~1,377 Pro, ~1,731 total unchanged):** no registry registrations in-window. #7180's `WP_MCP_AI_REST_Cost_Manager` + `WP_MCP_AI_REST_Analytics_Manager` are REST controllers (Proposal 084 Phase 5b — the orphaned-registration fix, not tools); #7185's `WP_MCP_AI_Transcript_Repository::get_storage_bytes()` is a repository seam on the existing transcript store; #7184's blueprints class-load fix + settings/chat-dock work are admin/SPA surfaces. #7186 is lockfile/override-only; #7182 is a tracked-bundle rebuild. No new slugs.
> **New in v1.2.9 (zero tool-count change — ~355 base + ~1,377 Pro, ~1,731 total unchanged):** no registry registrations in-window. #7147's `GET /mcp-ai-pro/v1/sa-tools` is a REST projection of the live registry (slug/name/description/group/group_label, no inputSchema — not a tool); #7157/#7164/#7166's settings/features/teams/ops/records/dashboards/media-cc routes are REST surfaces, not tools; #7161's `enable_debug_logging` is a setting; #7145 adds filter seams (`wp_mcp_ai_memory_provenance_graph_bridge`, `wp_mcp_ai_memory_rrf_graph_bridge`) to the existing `trace_memory_provenance`/RRF tools without new slugs; #7176's feature map + dashboard gating are registry-adjacent flags, not registrations.
> **New in v1.2.8 (zero tool-count change — ~355 base + ~1,377 Pro, ~1,731 total unchanged):** no registry registrations in-window. #7135's five new WP-CLI commands (`foundry`/`para`/`qms`/`mcp-app`/`fnb`) are command-surface, not tools; #7124's four `mcp-ai-pro/v1` routes (`rest_schedule_anything`) are REST, not tools (the same not-a-tool discipline as the chat-profile endpoint); #7114's `WP_MCP_AI_Fnb_Worker_Client` is a service client on the existing F&B tools. #7110 enhances `get_gmail_message`/`get_gmail_thread` (body hydration + attachment text) without new slugs. The F&B fixes (#7108–#7112), OAuth hardening (#7133), composer/toolbar work (Proposal 080), and dictate/build PRs add no registry surface.
> **New in v1.2.7 (counts +1 base +1 Pro — ~355 base + ~1,377 Pro, ~1,731 total):** #7099 registers **`generate_sinhala_speech`** (+1 base) in the registry (Sinhala-native TTS); #7094 registers **`fnb_export_report`** (+1 Pro) in the F&B toolkit (CSV/PDF report export). Five schema-hardening PRs touch tools without new slugs: #7087 hoists per-property boolean `required` to the top-level array (ChatOrchestrator + REST), #7100/#7104 emit empty `properties` as `{}` (seven no-arg tools + the central `Tool_Schema_Auditor::normalize_for_mcp()` + the CG-AI mirror). The F&B reliability fixes (#7091/#7092/#7102/#7103), Google Workspace unification (#7105/#7101/#7097), team-member slug resolution (#7088), and Pro SPA/credential work (#7075–#7080/#7085) add no new slugs.
> **New in v1.2.5 (counts move +34 Pro — ~354 base + ~1,376 Pro, ~1,730 total):** #7026 registers **24 new Pro tools — the GTmetrix toolkit** (23 `gtmetrix_*` tools in `addons/pro/includes/tools/gtmetrix/` behind `enable_gtmetrix_toolkit`, plus the read-only `list_wpcode_snippets` in `addons/pro/includes/tools/developer/` backing a shared `WP_MCP_AI_Pro_WPCode_Snippet_Repository` extracted from `create_wpcode_snippet`). #7032 registers **10 new Pro tools — the F&B Phase 9 wave** (`fnb_import_table` + nine `fnb_pr_*` purchase-request tools in `addons/pro/includes/tools/food-beverage/{,pr/}` behind `enable_fnb_native_storage`/the appended A5 preconditions). #7029 (F&B admin-menu + module-registry wiring) and #7033 (assistant-pack seeder service) add **no new slugs** — the seeder is a service, not a tool. #7035 (model-foundry `produces` → null) + #7036 (coverage manifest regen) are contract/manifest-level. #7024/#7016 are skills; #7014 (content-graph 1.0.11) is sub-project; the dictation/SPA/proposal PRs (#7017–#7040) live in `examples/nvoos-dictate` + `examples/nvoos-pro-spa-vite` + `docs/` (no plugin registry surface). Every count surface moves to ~1,730.
> **New in v1.2.4 (counts move +1 base +3 Pro — ~354 base + ~1,342 Pro, ~1,696 total):** #7005 registers **1 new base tool — `create_chart_fence`** (the `nvoos-chart` server-side validator mirror — normalised fence + plain-text fallback table; `includes/tools/class-wp-mcp-ai-tool-create-chart-fence.php`; registered in the registry, group map, coverage manifest, and the default-assistant/onboarding/preset/recommendation tool lists). #7008 registers **3 new Pro tools — the model-foundry exporters** (`export_trajectory_corpus`/`export_preference_pairs`/`export_plugin_docs_corpus` in `addons/pro/includes/model-foundry/`, added via the `wp_mcp_ai_pro_tools` filter in `model-foundry-init.php` behind the deactivatable `model_foundry` Pro module) + 3 slugs in the `ai_ml` preset (`includes/helpers/class-wp-mcp-ai-tool-presets-helper.php`). #7007 is MCP-surface hardening (schema auditor, `listChanged` signal, ttlMs caps — no new slugs); #6998's CG `visual-config` route + credential auth are sub-project-owned (no plugin registry surface); #7010 fixes the F&B toggle's admin-field wiring (the 21 `fnb_*` slugs already registered — no count change). Every count surface moves to ~1,696.
> **New in v1.2.3 (zero tool-count change — ~353 base + ~1,339 Pro, ~1,692 total unchanged):** no registry diffs in-window. #6986's CORS guard is a security class (no tools), #6990/#6993 are REST/auth-level, #6991 extends existing tool args (`notify_email` multi-recipient — no new slugs), and #6984/#6994/#6996 are npm/SPA-example surfaces.
> **New in v1.2.2 (zero tool-count change — ~353 base + ~1,339 Pro, ~1,692 total unchanged):** no registry diffs in-window. #6977's chat-profile REST endpoint (`GET/POST /mcp-ai/v1/chat-profile`) is deliberately **not a tool** (the agent can't self-elevate mid-run); #6982's F&B assistant packs are importable `nvoos-assistant` bundles (no tool slugs); #6974/#6976/#6979/#6981 are SPA/JS/OAuth/security changes with no registry surface; #6966–#6968/#6973 are docs-hub/content-graph sub-project changes.
> **New in v1.2.1 (counts move +1 base +26 Pro — ~353 base + ~1,339 Pro, ~1,692 total):** #6956 registers **1 new base tool — `mcp_server_info`** (server identity — name, plugin version, mode, Pro-active flag, site name/URL, MCP endpoint, optional bridge name; `includes/tools/class-wp-mcp-ai-tool-mcp-server-info.php`; non-sensitive payload by design — the `wp_mcp_ai_mcp_server_identity` filter docblock forbids secrets; `read` capability, `read-only`/`local-only`/`cacheable` flags) and extends `list_mcp_tools` with the shared `_meta` identity block (both response paths, opt-out `include_meta=false`). #6962 registers **21 new Pro tools — the F&B set** (`fnb_read_table` … `fnb_audit_log` in `addons/pro/includes/tools/food-beverage/`, the `$fnb_toolkit_tools` map in `addons/pro/mcp-ai-wpoos-pro.php`, **gated behind `enable_fnb_toolkit`** default off — the v1.1.89 ECA precedent counts gated tools). #6964 registers **5 new Pro tools — the docs-hub set** (`docs_hub_write_doc`/`read_doc`/`list_docs`/`delete_doc`/`rebuild` in `addons/pro/includes/tools/document-generation/`, the main `$pro_tools` map). #6954 is a skill-catalogue service fix (sidecars + GitHub token — no new slugs); #6961 is an Elementor registration-loop fix (no registry surface); #6963/#6957/#6958/#6959 are docs-hub-addon/content-graph-sub-project/build-script changes. Every count surface moves to ~1,692.
> **New in v1.1.99 (counts unchanged — ~352 base + ~1,313 Pro, ~1,665 total):** zero registry-map diff in-window — #6938 is a skill-catalogue service change (the figma default source + name-dedupe — no tool slugs), #6939 is a Gmail client-level fix (extraction + reporting fields), #6940/#6936 are build-script/workflow exclusions + an admin empty-state, #6950 is an admin-page display change (Fleet Operators token masking), and #6952's SPA addons (toolkit-shell/schedule-anything-spa) register **no WP plugin tools** (standalone React apps). #6941/#6942/#6943/#6945 are gateway/media-worker addon-owned (synthetic external targets, icon, Claude Code plugin, OAuth resource server). #6944/#6946–#6949 are docs-hub addon blueprints/docs. #6951 is a build-script fix. Every count surface stays ~1,665.
> **New in v1.1.98 (counts unchanged — ~352 base + ~1,313 Pro, ~1,665 total):** zero registry-map diff in-window — #6933 is a Pro admin-page fix (the Unified Blueprints toolkit-enablement gating), #6934/#6929/#6932 are docs/skills, #6931 is lockfile-only (the 14-package dependabot sweep), and #6927 is gateway-addon-owned (the sync workflow + addon changelog). Every count surface stays ~1,665.
> **New in v1.1.97 (counts move +2 base +1 Pro — ~352 base + ~1,313 Pro, ~1,665 total):** #6912 registers **2 new base tools — `run_assistant_eval`** (three trajectory judges — tool selection / tool use / response quality — deterministic checks + the `wp_mcp_ai_eval_judge` seam; `includes/tools/class-wp-mcp-ai-tool-run-assistant-eval.php`) **and `scan_assistant_security`** (OWASP-informed assistant-config audit, masked secret evidence, posture score; `includes/tools/class-wp-mcp-ai-tool-scan-assistant-security.php`) in the base registry map, plus **1 new Pro tool — `suggest_workflows_from_history`** (mines the harness trace store for recurring tool chains, scored frequency × recency × success; `addons/pro/includes/harness/`, registered via `harness-init.php`) in the Pro map. The P1 `lib/core` `CascadeRouter` is **dual-layer infrastructure** — framework-registry-owned, never counted in the base/Pro totals (the v1.1.86 Higgsfield precedent). #6913 is a chat-surface parity fix (no registrations); #6914 is gateway-addon-owned (no WP registry surface).
>
> **New in v1.1.95 (counts unchanged — ~350 base + ~1,312 Pro, ~1,662 total):** no tools added or removed. #6874 adds **`WP_MCP_AI_Tool_Registry::get_tool_toolkit()`** — the `toolkit` resolver for `list_mcp_tools` (declared `get_definition()['toolkit']` wins; otherwise the declaring folder directly under a `tools/` directory is derived — `tools/document-generation/` → `document_generation`, hyphens normalised; wrapped legacy tools resolve through the inner class; the `wp_mcp_ai_tool_toolkit` filter lets addons override; flat `tools/` declarations still resolve to `''`). #6874 also moves the CRM `create_company` capability flags to the canonical `write`/`state-changing` (no registrations). The nine-toolkit hardening wave (#6875/#6876/#6882/#6883/#6885/#6886/#6887/#6889/#6892/#6893) is **tool-level fixes on existing slugs** (flattening, envelope conversions, guards — zero registry-map diff); #6881 rewrites the four placeholder image tools on their existing slugs; #6879 (SSE keepalives) and #6880 (whitespace) are stream/formatting-level. Every count surface stays ~1,662. `wp_mcp_ai_is_plugin_runtime_context` filter lets hosts force eager loading), and `ensure_default_tools_loaded()` loads them on first tool access — with the `wp_mcp_ai_register_tools`/`wp_mcp_ai_tools_init` hooks fired **before** the deferred defaults, third-party tools **win slug conflicts** over defaults. The same PR removes 9 dead registry entries pointing at FF/Yahoo tool files that never existed in `includes/tools/` (they ship in the fantasy-football addon — never loaded, no count change). #6897's bridge/gateway tools live outside the WP plugin registry (an npm package + a standalone Express service; the fleet-operator generators are config emitters, not tools) — described, not counted. #6895 is a media-worker version-string fix (no registry surface). Every count surface stays ~1,662. #6874 adds **`WP_MCP_AI_Tool_Registry::get_tool_toolkit()`** — the `toolkit` resolver for `list_mcp_tools` (declared `get_definition()['toolkit']` wins; otherwise the declaring folder directly under a `tools/` directory is derived — `tools/document-generation/` → `document_generation`, hyphens normalised; wrapped legacy tools resolve through the inner class; the `wp_mcp_ai_tool_toolkit` filter lets addons override; flat `tools/` declarations still resolve to `''`). #6874 also moves the CRM `create_company` capability flags to the canonical `write`/`state-changing` (no registrations). The nine-toolkit hardening wave (#6875/#6876/#6882/#6883/#6885/#6886/#6887/#6889/#6892/#6893) is **tool-level fixes on existing slugs** (flattening, envelope conversions, guards — zero registry-map diff); #6881 rewrites the four placeholder image tools on their existing slugs; #6879 (SSE keepalives) and #6880 (whitespace) are stream/formatting-level. Every count surface stays ~1,662.
>
> **New in v1.1.94 (counts move +1 base — ~350 base + ~1,312 Pro, ~1,662 total):** #6871 registers **1 new base tool — `nvoos_get_profile`** (the ChatGPT-plugin profile tool — `includes/tools/class-wp-mcp-ai-tool-nvoos-get-profile.php`, registered in `includes/class-wp-mcp-ai-tool-registry.php`; stable opaque HMAC id + `_meta["openai/profile"]` + `outputSchema`; part of the base RFC 9728 resource-server contract in `includes/mcp/`). #6872's toolkit-grant exposure bridge is **deliberately not counted** — `wp_mcp_ai_toolkit_servers_expose_tools()` appends the granted **and enabled** toolkit MCP servers' `effective_tool_slugs()` on the existing `wp_mcp_ai_chat_effective_tools` seam (dynamic chat-time exposure, the MCP Apps bridge pattern; per-tool capability checks still apply downstream; the Context Window Estimator counts the same slugs via the new base `wp_mcp_ai_prompt_window_toolkit_tool_slugs` filter). **OOS path parity (#6872):** `handle_chat_request_oos()` now applies the same `wp_mcp_ai_attention_tool_slugs` → `wp_mcp_ai_chat_effective_tools` pipeline before the orchestrator resolves definitions, so dynamic tools reach both chat paths; the WordPress `EventDispatcher` translates the four mapped domain events into the documented legacy `wp_mcp_ai_*` argument tuples (the `$request` slot is null on the OOS path — subscribers stay null-safe). #6866 (decision-scope guard — service-level, no new slugs), #6867 (FlowHub MCP OAuth login proxy), #6869 (safe-mode REST error masking), #6870 (site-health fatal/false positives), #6865 (test drift), #6868 (markdown-it floor) are **non-registration changes**. Every count surface moves to ~1,662.
>
> **New in v1.1.93 (counts move +2 base +3 Pro — ~349 base + ~1,312 Pro, ~1,661 total):** #6849 registers **2 new base tools — the fleet-status pair** (`get_fleet_status`, `get_site_uptime` — `includes/tools/class-wp-mcp-ai-tool-get-{fleet-status,site-uptime}.php`, registered in `includes/class-wp-mcp-ai-tool-registry.php`; the surrounding `WP_MCP_AI_Status_Heartbeat`/`Status_Alert_Poller`/`remote_monitor`/`GET /mcp-ai/v1/status/sites` surface is infra-level). #6857 registers **3 new Pro tools — the financial trio** (`watchlist_sync`, `market_overview_widget` — new classes in `addons/pro/includes/tools/financial-planning/`, plus the **previously orphaned** `import_financial_planning_blueprint` whose class file existed pre-window with zero registry entries) in `addons/pro/mcp-ai-wpoos-pro.php`'s main map. #6851 wires the fleet pair into the `site_management` preset + base coverage manifest (no registrations). #6852 (WP-CLI), #6853 (registry validation status 400 + credential-resolver fallback in `validate_dependencies()`), #6855/#6856 (schedule fixes), #6859 (validated-tool `Choice` parity), #6861 (FlowHub MCP Apps proxy), #6863 (model catalog — no tool slugs) are **non-registration changes**. Every count surface moves to ~1,661.
> **New in v1.1.92 (counts move +8 Pro — ~347 base + ~1,309 Pro, ~1,656 total):** #6844 registers **8 new Pro tools — the fashion set** (`fashion_onmodel_generate`, `fashion_model_swap`, `fashion_background_generate`, `fashion_recolor`, `fashion_packshot`, `fashion_virtual_tryon`, `fashion_batch_job`, `fashion_identity_manage` — `addons/pro/includes/tools/fashion/`, registered in `addons/pro/mcp-ai-wpoos-pro.php`'s main `$pro_tools` map, **self-gated via `is_available()`** on the Media Studio AI service; the `fashion_studio` Pro module gates the supporting CPT/REST infra, not the registrations). The 9th fashion class (`class-wp-mcp-ai-fashion-transform-tool.php`) is a **shared transform, not a registered tool** — it appears in the coverage manifest but adds no slug. #6839/#6844's Media Studio REST `/ai/*` + fashion surfaces are **addon-owned routes** (not `mcp-ai/v1/`). #6845 (research content normalization trait, DeepSeek array flattening, create_post tag matching, vision-tool credential resolution) and #6846 (inline data URLs + payload optimization in the OpenAI/DeepSeek clients) are **tool-level fixes/params on existing tools — no new slugs**. #6847 is manifest-level (Pro coverage manifest +9 fashion classes). Every count surface moves to ~1,656.
> **New in v1.1.91 (counts unchanged — ~347 base + ~1,301 Pro, ~1,648 total):** no tools added or removed. #6836 (FlowHub Connection MCP mode) is a **connection-binding seam** — the new `flowhub_mode` selector + `get_mcp_connection_id()` resolve the MCP-designated connection and the toolkit MCP REST controller injects its `connection_id` into the existing FlowHub toolkit tools' arguments (no new slugs); the generic seam `WP_MCP_AI_Toolkit_Server_Base::get_mcp_connection_id()` lets any toolkit MCP server declare a binding. #6827 wraps the central dispatch (`WP_MCP_AI_Tool_Registry::execute_tool()` + both REST tool handlers) in the new `WP_MCP_AI_Db_Output_Guard` — **execution-level, no slug changes** (the registry diff is the guard wrap + phpcbf alignment only). #6835 (MCP App OAuth discovery chain) is client/discovery-level; #6828 wires the existing RF-DETR pair into the `ecommerce` preset + Pro coverage manifest (no new slugs); #6831/#6832/#6829/#6830 are admin/allowlist/display-level. #6825 ports the RF-DETR cluster into `nvoos-content-graph-pro` (sub-project tools, never counted). Every count surface stays ~1,648.
>
> **New in v1.1.90 (counts move +2 Pro — ~347 base + ~1,301 Pro, ~1,648 total):** #6824 registers **2 new Pro tools — the RF-DETR pair** (`rfdetr_detect` in `vision-analysis/`, `rfdetr_catalog_search` in `ecommerce/`, both registered from `addons/pro/mcp-ai-wpoos-pro.php`). The `roboflow` provider joins the existing `analyze_image_objects` (`provider=roboflow` param) — **no new slug**, detector-owns-the-count invariant preserved. `identify_image` rung 3c is an **additive base change** (an `rfdetr_detections` source, class-guarded — no new base tool). #6823 (Upwork MCP → MCP Apps references) is **reference/registry-resolution-level** — no new slugs (`resolve_connection_ref()` gains Upwork refs). #6819 (strict MCP assistant-scope toggle) is **gate-level** — no new slugs. #6815 (memory identity/scope) is **tool-param/enforcement-level** on the 8 existing memory tools — no new slugs. #6816 (letterhead/registry) and #6817 (dependency floors) are addon/build-level. Every count surface moves to ~1,648.
>
> **New in v1.1.89 (counts move +12 Pro — ~347 base + ~1,299 Pro, ~1,646 total):** #6809 registers **12 new Pro tools — the ECA classroom set** (`list_classroom_courses` through `manage_classroom_push_watch`, `addons/pro/includes/tools/eca-management/`, registered from `addons/pro/mcp-ai-wpoos-pro.php` behind `enable_eca_classroom_integration`, default off). #6810 ships **8 addon-provided tools — the `nds_*` email set** (`nds_generate_email_template`, list/preview/audit/set-active/test-send/export/import) registered via the `wp_mcp_ai_register_tools` hook when the `nvoos-design-system` addon loads — **addon-provided, not counted** in the base/Pro totals (same convention as algorave/embedded/graphify/page-agent). #6804's `WP_MCP_AI_Upwork_MCP_Bridge` is a **helper class** (coverage-manifest entry, no new slug — `search_upwork_jobs`/`import_upwork_project` branch to it in MCP mode). #6805 is tool-level fixes/params on existing tools (vision segment routing, deepseek vision lane, remote slug mapping, EZuite item-code enforcement). #6802/#6807/#6806 are client/security/dependency-level. #6808 is manifest-level (Pro coverage manifest +1). Every count surface moves to ~1,646.
>
> **New in v1.1.88 (counts unchanged — ~347 base + ~1,287 Pro, ~1,634 total):** no tools added or removed. #6792 (decision-model orchestration Phase A) is **service-level** — the base `WP_MCP_AI_Verification_Cascade` + `wp_mcp_ai_execution_depth_confidence` seam and the Pro `WP_MCP_AI_Pro_Jev_Tier_Routing` + citation cascade add no slugs (two new opt-in settings: `enable_jev_tier_routing`, `enable_jev_citation_escalation`). #6794–#6800 are **mcp-apps transport/oauth/credential/grant-level** (loopback OAuth + `/oauth/complete`, `client_id` exchange, encrypted inline secrets + refresh persistence, bare-400 handshake fallback, SSE parsing) and #6796 is **toolkit-MCP grant-level** — the bridged `mcp_app_<label>_<tool>` slugs stay dynamic chat-time registrations, deliberately not counted. #6801 hardens **8 existing tool files** (1 PayHere + 7 Flowhub — same slugs, now `file_exists()`-guarded so `is_available()` self-reports unavailable on missing client files). #6789 is test-manifest-level (Pro coverage manifest +15 outbound classes). #6790/#6793 (Upwork URL canonicalisation) are tool-param/output-level. Every count surface stays ~1,634.
>
> **New in v1.1.87 (PRs #6776–#6786, counts move +35 base +5 Pro — ~347 base + ~1,287 Pro, ~1,634 total):** #6777 registers **30 new base tools — the mcp-wordpress parity suite** (comment CRUD ×5, user CRUD ×4, content/media/terms ×7, site settings + application passwords ×5, SEO toolkit ×9 — `list_comments` through `seo_keyword_research`, `includes/tools/class-wp-mcp-ai-tool-*.php`; registry +30). #6780 registers **5 new base tools — the image identification ladder** (`identify_image`, `get_image_metadata`, `find_similar_media`, `detect_image_content`, `describe_image_layout`) and **2 new Pro tools** (`ocr_image_classic` in `media/`, `search_similar_images` in `vision-analysis/`). #6786 registers **3 new Pro tools** (`outbound_get_pipeline_stats`, `outbound_import_leads`, `outbound_manage_angle` — gated by `enable_outbound_booking_toolkit`, registered via the toolkit init's tools-map filter). #6785 and #6776's third commit are **preset-level** (image ladder → Media Generation image-analysis group; Higgsfield quartet → media generation preset) — no new slugs. #6776 (session-budget warnings + `wp_mcp_ai_chat_messages` filter), #6779 (restriction registry notice), and #6784 (upwork/schedule-manager tool-level params) add no new slugs. Every count surface moves to ~1,634.
>
> **New in v1.1.86 (PRs #6761–#6773, counts move +4 base — ~312 base + ~1,282 Pro, ~1,594 total):** #6772 registers **four new base tools — the Higgsfield quartet** (`generate_higgsfield_video`, `generate_higgsfield_image`, `check_higgsfield_request`, `cancel_higgsfield_request`, `includes/tools/class-wp-mcp-ai-tool-*higgsfield*.php`; registry +4). The same PR's four `lib/core/src/Tool/*Higgsfield*` wrappers register in the **framework-agnostic core registry via `oos-bridge`** (`includes/bootstrap/oos-bridge.php`) and are deliberately **not counted** in the base/Pro totals. #6761 (MCP Apps as a Remote Sites `mcp_server` connection type + per-assistant `connection_ref` reference mode) is connection/portability-level — no new slugs; #6767 (`get_environment_status` warnings + `plugin.default_provider_model`) and #6768 (`get_system_logs` `since`/`levels`/`search` filters) are tool-level fixes/params on existing tools; #6771 (tool-cost envelope) is REST/chat response-shape-level; #6773 (`action_items` delivery template + smart excerpts) is result-delivery-template-level. Every count surface moves to ~1,594.
>
> **New in v1.1.85 (PRs #6749–#6759, counts unchanged — ~308 base + ~1,282 Pro, ~1,590 total):** the MCP Apps wave is connection/exposure-level, **not registrations** — the bridged slugs (`mcp_app_<label>_<tool>`) are registered **dynamically** at chat time via the new `wp_mcp_ai_chat_effective_tools` filter seam and are deliberately not counted in the static totals. #6753 adds the metabox diagnostics (Test Connection / Discover Tools / status badge / Test All), basic auth, session capture + legacy fallback, the mcpServers import, and the Security Center MCP App Allowed Hosts setting; #6754 pins the negotiated protocol header; #6755 introduces the base `build_tools_payload()` seam + Pro `wp_mcp_ai_mcp_apps_expose_tools()`; #6756/#6757 add the in-process same-site bridge (`rest_do_request()` + `rest_post_dispatch` parity); #6758 carries the resolved assistant ID through `handle_tools_list()`/`handle_tool_request()`/`execute_tool_call_internal()`/the `list_mcp_tools` catalogue and registers bridges via `rest_pre_dispatch`. Every count surface stays ~1,590.
>
> **New in v1.1.84 (PRs #6745–#6747, counts move +1 base +3 Pro — ~308 base + ~1,282 Pro, ~1,590 total):** #6747 implements the TypeSafe Jev enhancement plan 040. **One new base registration — `typesafe_guardrail`** (batches one noul question per hazard category into advisory pass/review/block verdicts; `ai_ml` preset + coverage manifest). **Three new Pro registrations** — `typesafe_rerank`, `typesafe_eval` (+ `WP_MCP_AI_Pro_Jev_Eval`), `typesafe_skill_select` (all `manage_options`-gated). The Phase 0 work is decision-side, not registrations: noul criteria + structured EntryType fields (recursive two-gate walk), bounded 429/5xx retries on the native client + OpenRouter bridge, an opt-in advisory decision cache (`enable_typesafe_cache`), `typesafe_endpoint`, the `jev-preview` catalog alias (catalog → v2026.09.22), and `min_confidence`/`weights`/usage aliases on `typesafe_decide`. #6747 also adds the bundled skill `mcp-ai-wpoos-jev-decisions` (runtime bundled skills, not a coding-time skill) — bundled skills 74 → 75 base. #6745 is metadata-only (declared capability aligns with the enforced gate). Every count surface moves to ~1,590.
>
> **Post-window (PRs #6726–#6743, counts move +1 base — ~307 base + ~1,279 Pro, ~1,586 total):** #6728 registers **one new base tool, `typesafe_decide`** (TypeSafe Jev "System One" decision provider — decision-only, deliberately excluded from every chat-provider surface; the `Interface_WP_MCP_AI_Decision_Client` contract + `WP_MCP_AI_Typesafe_Client` + OpenRouter Decisions bridge are decision-side, not chat-side). The P3 data-contract waves (#6729–#6738) are **contract annotations on existing tools** (`produces`/`consumes` handoffs via `WP_MCP_AI_Tool_Data_Contract_Interface`; manifest + L1/L2 suites) — no registrations. #6740 closes the guidance gap on the last three webchat-folder tools + ports the member-mirror guidance to the four CG copies and adds the guidance interface to the CG interface copy. #6743 adds `typesafe_decide` to the `ai_ml` preset + coverage manifest and declares `items` on its array-typed schema nodes. #6727 adds an assistant (not a tool) — the Assistant Builder meta-assistant (default roster 6 → 7). Every count surface moves to ~1,586.
>
> **New in v1.1.83 (counts unchanged — ~306 base + ~1,279 Pro, ~1,585 total):** no tools added or removed. The window is dominated by the **Tool Description Engineering** program — #6686 adds `WP_MCP_AI_Tool_Usage_Guidance_Interface` (`when_to_use`/`when_not_to_use`/`related_tools`/`notes`) + the `[Usage: …]` suffix in `get_model_facing_description()` (REST chat path, Tool Service `/tools`, `list_mcp_tools`), the opt-in `WP_MCP_AI_Tool_Payload_Advisor` adaptive tool cap, and lazy schema loading (`tool_slug`/`include_schemas`); #6695 forwards guidance through `WP_MCP_AI_Legacy_Tool_Wrapper`; the 37-PR sweep (#6687–#6723) completes guidance across the full base+pro tree (~1,487 tools; 1,584/1,584 files clean) and #6723 enforces the `WPMCPAI.Tools.ToolDescriptionGuidance` sniff at severity 5 — guidance is a **contract addition on existing classes, not new registrations**. #6677 is service/tool-level hardening (Pro bootstrap incomplete-install guard, Telegram chunking, Gmail `"settings"` fallback, skill/OKF self-correction); #6678–#6680/#6682/#6684 are Upwork search + workflow-delivery fixes; #6689 migrates five regulatory tools to the canonical envelope (same slugs). Every count surface stays ~1,585 through this first pass — the post pass adds `typesafe_decide` (see above).
>
> **New in v1.1.82 (counts unchanged — ~306 base + ~1,279 Pro, ~1,585 total):** no tools added or removed. #6645 adds the four existing portability slugs (`export_assistant`/`import_assistant`/`duplicate_assistant`/`export_assistant_blueprint`) to the `assistant_management` preset — preset-level, not new registrations. #6661 (`delivery_safe_data()` + summary/SMS dedupe in the result-delivery service), #6665 (the Pro SPA `cron_monitor` shortcode flag), #6669 (token-tracking table verify-then-version/backoff/quiet-failure/graceful-reads), and #6672 (Pro SPA model-store seeding) are service/shortcode/DB/SPA-level. #6662–#6674 are demo blueprints, docs, skills (new `mcp-ai-wpoos-playground-demos`), and build artifacts. Every count surface stays ~1,585.
>
> **New in v1.1.81 (+13 Pro tools — ~306 base + ~1,279 Pro, ~1,585 total):** #6636 registers five CRM tools on the JobNavigator adoption batch — `bulk_move_deal_stages`, `create_tracked_link`, `record_crm_reply`, `get_crm_handover`, `get_pipeline_digest` (registered in `addons/pro/mcp-ai-wpoos-pro.php`; the helpers `WP_MCP_AI_CRM_Stage_History`/`_Identity`/`_Link_Tracker` are service classes, not tools). #6639 registers eight financial-planning tools — `market_screener`, `macro_data_fetcher`, `economic_calendar_fetcher`, `earnings_calendar_fetcher`, `options_chain_fetcher`, `crypto_market_data`, `portfolio_transaction_log`, `price_alerts` (`docs/reference/tools/tool-status.txt` +8; the transaction CPT + provider/indicator services are service-side). Every count surface moves to ~1,585. #6634/#6638 (Shopify UCP routing + image cards — a shared trait + existing tool files), #6635/#6637 (FlowHub resolver + proxy — a base helper class + existing tools), #6641 (Gmail reply poller — cron service, not a tool; `record_crm_reply` gains a static `apply()`), and #6643 (multi-recipient email — result-delivery service) add no new tool slugs.
>
> **New in v1.1.80 (+3 base tools, +1 Pro tool — ~306 base + ~1,266 Pro, ~1,572 total):** PR #6628 registers three base tools — `export_assistant` (canonical `nvoos-assistant` JSON bundle v1 via the new `WP_MCP_AI_Assistant_Portability` engine), `import_assistant` (schema-validated, skip/overwrite/duplicate, credential hashes stripped), `duplicate_assistant` (credential-free clone) — and one Pro tool `export_assistant_blueprint` (Blueprint Installer dialect). They are registered in the tool registry, toolkit-metadata mapping, and recommendations; the same PR rewrites the WP-CLI assistant export/import commands onto the engine and adds REST `POST /mcp-ai/v1/assistants/export|import`. Every count surface moves to ~1,572. #6625/#6626 (WP-CLI formatter/chat + streaming), #6631 (OKF editor JS), #6632 (usage-monitor sub-tab + 2 REST clear routes), #6622/#6623/#6624/#6630 (Pro Shopify/WhatsApp) add no new tool slugs.
>
> **New in v1.1.79 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. #6616 hardens the existing imaging study-deletion paths (link-first symlink removal, per-entry realpath containment, tightened `is_path_within_storage()` boundary, new `study_delete_link_failed` / `study_delete_outside_storage_blocked` audit events) — no new slugs. #6618 is test-only (toolkit slash suites). #6611/#6613/#6609/#6612/#6619 and the in-session content-graph 1.0.8 (Stripe billing-address `never` → `auto` + already-licensed gate) / checkout-api 0.1.2 (license emails) are sub-project. Every count surface stays ~1,568.
>
> **New in v1.1.78 (no base REST changes):** no base REST surface changed this window — the slash-command rework (#6604) is handler/registry/prompt-level (the MCP `prompts/list`/`prompts/get` surfaces gain `slash.*` templates, not new routes), the DeepSeek restoration (#6608) is catalog-level, and the legal consolidation (#6599/#6605/#6607) is docs-only. Sub-project: Docs Hub (**0.4.3 → 0.4.4**, #6606) fixes the `/search` context-source leak (users without `manage_options` no longer see `source = "context"` entries) and removes context slugs from the public WordPress sitemap; Content Graph checkout (#6603) reads the vendor price from the existing `/session` endpoint (display-only, no new route).
>
> **New in v1.1.78:** the slash-command suites were reworked for the declarative pipeline (#6604) — toolkit declarative registry + adapter + purge 26/26, workflow orchestrator suites 169/169, new prompts bridge 5/5, broad slash suite + dashboards 201/201, Pro slash + toolkit MCP server suites 109/109. The DeepSeek V4 Pro restoration (#6608) re-ran the model batches: `lib/core` standalone 447 tests / 1,400 assertions; content-graph-ai full Ecosystem suite 854 / 7,361 on both WP 6.9 and 7.1; base model batch (catalog, config, cost-calculator, deepseek-client, token-budget-manager, usage-tracker, rate-limits, config-renderer) 175 / 6,671 on both. Docs Hub 0.4.4 (#6606) adds `test-cache-staging.php` (4 tests) + 3 search-context tests in `test-rest-manifest.php` (one pre-existing Windows-only realpath failure noted). Content Graph unit suite 98 / 513 (mtime cache-busting #6598 + price sync #6603, incl. `CommerceTest::defaultPriceIs3499Cents`); the content-graph-ai model-management version test now derives from the bundled JSON (no future drift). The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
> **v1.1.78 updates**: **Slash-command tool adapter** (PR #6604) — `WP_MCP_AI_Slash_Command_Tool_Adapter::execute_tool_command()` delegates execution to `WP_MCP_AI_Tool_Registry::execute_tool()` so capability gates, validation, sanitisation, and the canonical envelope live in the tool layer; parsing, auth, rate-limiting, and audit stay in the handler — never bypass the tool layer from a command mapping. **MCP prompts bridge** (PR #6604) — `slash.*` prompt templates are user-controlled (MCP spec split: tools = model-controlled, prompts = user-controlled); keep the registry of commands the single source of truth for both surfaces. **Docs Hub 0.4.4 hardening** (PR #6606) — `/search` filters `source = "context"` entries for users without `manage_options`; context-source slugs no longer appear in the public sitemap; `uninstall.php`/`Cache::rm_rf()` skip symlinks and verify resolved-path containment inside the plugin cache directory; staging toggles isolate `get_page()`/`set_page()` from live transients. **DeepSeek V4 Pro restoration** (PR #6608) — model lifecycle only, no new credential surfaces; the migration map deliberately leaves v4-pro unmapped (stored references untouched). **Checkout price display** (PR #6603) — the modal's price label is display-only; the vendor re-verifies the amount server-side — keep it that way when touching the commerce JS.
> **New in v1.1.78 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. #6604 reworks the slash-command layer as declarative wrappers over the existing tool registry — the toolkit manager keeps 36 commands across 15 toolkits, each mapped to a verified real tool slug, and execution delegates through the new `WP_MCP_AI_Slash_Command_Tool_Adapter` to `WP_MCP_AI_Tool_Registry::execute_tool()` (no new registrations); the new `WP_MCP_AI_Slash_Command_Prompts` bridge exposes `slash.*` prompt templates via `prompts/list`/`prompts/get` — prompt-side, not tool registrations. #6608 restores DeepSeek V4 Pro to active (model-side; catalog version deliberately unbumped). #6597/#6598/#6603/#6606 are sub-project (content-graph checkout + docs-hub 0.4.4). Every count surface stays ~1,568.
> **New in v1.1.77 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. #6561 fixes the base+pro availability gates (all 21 toolkit `init.php` loaders + ~550 Pro tool `is_available()`/`get_unavailable_reason()` gates now honor `WP_MCP_AI_PRO_VERSION` in base builds — existing tool slugs newly visible in base+pro installs, not new registrations). #6570 adds the Knowledge Graph Companion onboarding preset (tool lists reference existing `search_content`/`semantic_content_search`/memory/OKF/`graphify_*` slugs — no new tools). #6555 refreshes the DeepSeek model lineup (model catalog v2026.09.10: new `deepseek-flash`, V4 Flash/Vision Exp retired, V4 Pro deprecated) and adds peak/off-peak cost-calculator methods — model-side, not tool-side. #6591 aligns the Graphify bridge + memory retention on the canonical `ai_agent_memories` CCT slug — service-side. Every count surface stays ~1,568.
> **New in v1.1.76 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. Chat delivery gains a `full` template and per-channel `format` selectors on the result-delivery schemas (Telegram allowlists `html`/`markdown`/`markdown_v2`/`plain`; WhatsApp/Slack/Discord/Teams `markdown`/`plain`; Messenger/Google Chat `plain`, #6525) and `send_telegram_message` accepts `MarkdownV2` with reserved-char escaping — schema extensions on existing tools, not new slugs. The Comic Creation toolkit's `enable_comic_creation_toolkit` toggle is now registered in the Tools section, Pro Features subtab, memory estimator, and WP-CLI maps (the 12 tools + 4 CPTs shipped in an earlier window; #6512). Playbook-seeder idempotency (`fe4d0ee880`) is service-side, not a tool. Every count surface stays ~1,568.
> **New in v1.1.75 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. `create_pro_schedule`/`update_pro_schedule` gain a `result_delivery` object in their MCP schemas so assistant-facing tools can configure delivery (channels may carry a `connection_id`, inline credentials, or rely on the new tier-4 fallback, #6488) — a schema extension on existing tools, not new slugs. The base `wake_up_context` tool gains a `wp_mcp_ai_wake_up_context_graph_retriever` filter seam (the standalone Content Graph bridge registers it; `graph`/`auto` mode activates when listeners exist, #6486) — a tool-level filter, no new slug. Every count surface stays ~1,568.
> **New in v1.1.74 (counts unchanged — ~303 base + ~1,265 Pro, ~1,568 total):** no tools added or removed. `update_pro_schedule` gains an `assistant_config` object in its MCP schema so assistant-run schedules can be edited via MCP (#6469) — a schema extension on an existing tool, not a new slug. The new `WP_MCP_AI_Markdown_Converter` service (#6465) is service-side (Result Delivery email rendering), not a tool. Every count surface stays ~1,568.
> **New in v1.1.71 (counts unchanged — ~303 base + ~1,263 Pro, ~1,566 total):** `wake_up_context`'s `matches_wake_filters()` now enforces `wing`/`room` exclusions — the Graphify graph anchors only *boost* scores for wing/room membership and never excluded out-of-scope memories, so wing-scoped blocks leaked cross-wing memories once the Graphify addon loaded (#6327). The September 2026 model-catalog refresh (#6328) changed model lists, defaults (`default_gemini_model` → `gemini-3.6-flash`, `openai_image_model` → `gpt-image-2`, Kimi default → `kimi-k3`), and migration-map successors — tool slugs are unchanged. The REST rate-limiter flags the restriction registry via `wp_mcp_ai_rest_request_rate_limit_exceeded` (#6322) — registry/limiter-side, no tool changes. No tools added or removed — every count surface stays ~1,566.
> **New in v1.1.70 (counts unchanged):** a fifth PHPUnit repair wave (PRs #6280–#6312, CI triage runs 91006542428 + 91771001271) carried grouped tool-contract fixes: the validated `web_search` variant's `profession_tags` now matches the base tool (`writer`/`librarian` added — the registry resolves `web_search` to the validated variant, so stale tags hid the tool from profession lookups, #6282); JetFormBuilder `get_jetformbuilder_submissions` restores the `id` + flat `per_page`/`status` dispatch params (a refactor dropped them and the HTTP path always failed `missing_id`, #6300); `wp_mcp_ai_pro_get_tool_map()` caches the computed Pro tool map and `WP_MCP_AI_Token_Usage_Service::get_unregistered_tools()` reads it — the old filter source was never registered, so settings-gated Pro tools vanished from the token-manager listing (#6300); `web_search` `validate_and_normalize_result()` preserves `published_date` (Tavily/Brave, #6306); `resolve_image_input()` rejects with `wp_mcp_ai_missing_image` when the resolver returns nothing instead of a misleading `wp_mcp_ai_missing_api_key` (#6306); the four `conversation_import_*` tools join the Data & Analytics preset (#6296); `create_chart` HTML attachments gate on the acting user's `unfiltered_html` (#6311); skill-pack `normalise_packs()` keeps only slug-keyed entries and `install_pack()` fires `wp_mcp_ai_skill_pack_installed` for empty packs (#6302); schedule presets drop the phantom `validate_contact_data` step and the `auto_import_scheduled_sources` hook moved into `schedule_data.hook` (#6283). No tools added or removed — every count surface stays ~1,566.

---

## Tool Registry Overview

Tools are the core extensibility unit of NV oOS. Each tool:
- Extends `WP_MCP_AI_Tool_Base` (or `WP_MCP_AI_Tool_Interface`)
- Has a unique slug (snake_case)
- Declares a `required_capability`
- Implements `execute( $arguments, $context )`
- Is registered in `includes/tools-init.php` (base) or `addons/pro/mcp-ai-wpoos-pro.php` (pro)

**Total tools:** ~1,730 (~354 base + ~1,376 Pro; live count via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative)

**New in v1.1.69:** +1 Pro tool — `analyze_image_objects` (Vision Analysis toolkit, `addons/pro/includes/tools/vision-analysis/`, PR #6267): detects and counts objects per category via HuggingFace OWLv2 / Ollama (`detection`), chat-VLM counting (`vlm`), or hybrid label normalization; `annotate=true` returns a GD box-annotated attachment. Gated by `enable_vision_analysis_toolkit` in the Pro module registry's conditional-toolkit map (off by default; the tool is only registered when enabled). Schema-contract sweep: every argument-less tool now emits `properties: {}` (never `[]`) — DeepSeek rejects empty-array properties with a 400 — across 29 files (`list_gmail_connections`, `list_drive_connections`, Cloudways ×4, DietPi ×7, `wait_for_user`, `okf_list_bundles`, WebChat `get_webchat_status`, graphify `content_gaps`/`graph_stats`, embedded ability `input_schema`s, `ProfessionStatsTool`, content-graph tools); `LegacyToolAdapter` preserves object maps and upgrades empty arrays to `stdClass` instead of normalizing objects back to arrays; the AI Tool Builder scaffold emits `new stdClass()` for parameterless tools (#6272). Model-catalog fixes: `gpt-4o` context limit 128000 in `WP_MCP_AI_Token_Budget_Manager::$model_limits` (prefix match no longer returns 8192), `gemini-2.0-flash` restored to the video-capable list (duplicate `gemini-2.5-flash` typo), `claude-sonnet-4-6`/`gpt-4o` restored to `active`, and two Qwen Hugging Face entries added to `includes/data/model-catalog.json` (#6274). SiteKit tools return string capability-flag arrays instead of the non-existent `CAPABILITY_CAN_USE_IF_ADMIN` constant (metabox crash, #6278).

**New in v1.1.68:** No tools added or removed. Preset and contract changes only: `WP_MCP_AI_Tool_Presets_Helper` gained the missing tools across presets — OKF `okf_enrich_site_content`/`route_knowledge_query`, the Google Calendar family (`list_google_calendars`, `list_google_calendar_events`, `update_google_calendar_event`, `delete_google_calendar_event`, `check_google_calendar_availability`, `quick_add_google_calendar_event`), Gmail/Drive (`get_gmail_message`, `get_gmail_thread`, `list_gmail_connections`, `modify_gmail_message`, `get_drive_file`, `list_drive_connections`), `composio_manage_accounts`, and `git_inspect`/`git_change` (#6242). `WP_MCP_AI_Token_Budget_Manager` dropped drifted duplicate catalog entries (`gpt-4.1`, `gemini-2.5-flash` now single entries with corrected limits) and `get_model_tpm_limit()` restored the `wp_mcp_ai_model_tpm_limit` filter seam across the CCT → bundled-catalog fallback path (#6233). The agent-identity resolver casts canonical IDs read from the alias table to int (`absint`, #6232). Assistant untrash restores the pre-trash status via `wp_untrash_post_status` so published assistants keep CCT sync (#6239). `wp_mcp_ai_seed_task_templates` AJAX action registered on the settings dashboard (#6243).

**New in v1.1.67:** +6 Pro tools. (1) Four Gmail tools in `addons/pro/includes/tools/google-workspace/` — `get_gmail_message`, `get_gmail_thread`, `list_gmail_connections`, `modify_gmail_message` (the modify tool is destructive-ops gated) — backed by the new `WP_MCP_AI_Pro_Gmail_Client` (PR #6151). (2) Two Drive tools — `get_drive_file`, `list_drive_connections` — backed by the new `WP_MCP_AI_Pro_Google_Drive_Client` (PR #6152). Both clients resolve credentials through the shared `includes/google/` foundation + Pro Remote Sites; `search_gmail`/`search_drive` were updated to match. Campaign-carried tool-contract fixes: `create_post` applies categories/tags only when explicitly passed as arrays (#6115); `generate_veo_video` duration floor raised to 5 seconds (#6180); `WP_MCP_AI_Tool_Token_Limits::get_tool_multiplier()` is now public (#6189); token-tier caching guards numeric user IDs (#6178); CRM workflow presets normalized to the canonical node schema (`toolSlug`/`arguments`, edge IDs, #6208); content-format helper exposes `wp_mcp_ai_detected_seo_plugin` + Elementor filter seams (#6203); Pro invoice-PDF tool class renamed to `generate_woocommerce_order_invoice_pdf` (Composer ambiguity, #6198); toolkit registry resolves the live tool-registry singleton per call (#6117).

**New in v1.1.66:** No tools added or removed — the Aug 28–31 test-suite repair campaign carried several tool-contract fixes. (1) Media Toolkit tools (`apply_collection_template`, `apply_media_template`, `list_media_templates`) now return the canonical `WP_Error` envelope for failures instead of `array( 'success' => false, ... )`. (2) The Pro `remove_background` tool gained a path guard + source resolution fix (shared `WP_MCP_AI_Tool_Image_Base`). (3) `auto_categorize_content` router + client API fixed. (4) `web_search` result building restored for the Exa and Perplexity providers. (5) The ecommerce toolkit enablement check was extracted into a shared helper (`class-wp-mcp-ai-ecommerce-helpers.php`) reused by the opt-in paths. (6) Validated-tool suites were swept onto the canonical error codes (test-only). (7) A2A webhook logging + delegate tool errors fixed; `manage_autonomous_session` tool error logging fixed.

**New in v1.1.65:** No tools added or removed — four tool-adjacent fixes. (1) Graphify `sync_remote_source` returns the canonical `WP_Error` envelope (never `array( 'success' => false, ... )`) and the remote-source crypto treats provider-prefixed `*_key` fields as sensitive. (2) `paper_store_import`/`paper_store_export` guard a missing `collection` argument (`isset()` before `sanitize_key()`). (3) `remote_wp_connection` error messages instruct callers to run `list_connections` first when a connection ID is missing/invalid. (4) `WP_MCP_AI_Token_Budget_Manager` falls back to the bundled model catalog (longest-prefix match for date-versioned IDs) when the rate-limits CCT has no entry — TPM limits work without JetEngine. Also: `research_model` checks the provider `WP_Error` before reading the model.

**New in v1.1.64:** +7 Pro tools. (1) Six Google Calendar tools in `addons/pro/includes/tools/google-workspace/` (`list_google_calendars`, `list_google_calendar_events`, `update_google_calendar_event`, `delete_google_calendar_event`, `check_google_calendar_availability`, `quick_add_google_calendar_event`) plus a reworked `create_google_calendar_event` (moved from `includes/src/Tools/`) — all resolve credentials via the shared `includes/google/` foundation (optional `connection_id` → Pro Remote Sites, else site-level Google Calendar settings) with scope enforcement from `WP_MCP_AI_Google_Calendar_Scopes`. (2) `composio_manage_accounts` (7th Composio tool, `manage_options`, `risk_level: high`, `destructive`): validate/reconnect/delete/prune for connected-account lifecycle. Also: the **Non-Loggable Result Fields** interface (see below) landed in-commit and the logger's redactor now masks credential-bearing URL query params. No base tools added or removed.

**New in v1.1.63:** No new tools — two registry-adjacent fixes. (1) DeepSeek rejects tool schemas whose `properties` encode as a JSON array: schema normalization must keep object-valued property maps as objects and convert empty maps to `stdClass` so every payload boundary (REST `/tools` output in `WP_MCP_AI_REST`, `WP_MCP_AI_Tool_Service`, `ChatOrchestrator`) encodes `"properties": {}` — never `"properties": []`. (2) Legacy-format tool classes are wrapped **before** the first `register_tool()` attempt (both base and Pro registration paths), so the registry's fail-loud "missing interface" log only fires for classes that genuinely fail to register. Tool counts unchanged: ~303 base + ~1,249 Pro (~1,552 total).

**New in v1.1.62:** OKF tool surface grows to 10 tools — three new base tools (`okf_list_bundles`, `okf_validate_bundle`, `okf_import_bundle`, all in `includes/tools/okf/`) back the new `WP_MCP_AI_OKF_Bundle_Manager` lifecycle (list/create/rename/archive/delete, ZipSlip-safe import/export, health stats) plus the provenance schema extension on `okf_write_concept` (`resource`/`sources`/`usage_window`/`verified`). Two new Pro tools — `okf_enrich_site_content` (`manage_options`) and `route_knowledge_query` (`read`), registered on `wp_mcp_ai_bootstrapped` priority 36 via the `pro_okf_skill_bridge` + `pro_okf_enrichment` modules. Presets updated: `essentials_internal` gains `okf_list_bundles` + `okf_validate_bundle`; `files_documents` gains all three new base tools. Vector store tools (`create_vector_store`, `list_vector_stores`, `get_vector_store`, `manage_vector_store_files` in both the WP client and `lib/core`) migrated to the Responses API — no more `OpenAI-Beta: assistants=v2` header; `file_batches` ingestion with bounded polling + single-file fallback.

**New in v1.1.61:** No new tools — behavior change in the memory tools. `store_agent_context` now resolves virtual / non-numeric agent keys to the canonical assistant post ID via `WP_MCP_AI_Agent_Identity_Resolver` (alias map `wp_mcp_ai_agent_id_aliases`, bounded, never autoloaded) and echoes `original_agent_id` / `agent_id_resolved` in its envelope; the `wp_mcp_ai_memory_stored` action payload carries the same fields. `wake_up_context` degrades to the transient retrieval path when the Graphify memory bridge errors (advisory use only).

**New in v1.1.60:** Four JetEngine-gated conversation-import tools — `conversation_import_detect`, `conversation_import_run`, `conversation_import_status`, `conversation_import_delete` (`includes/tools/`, `manage_options`, unavailable without JetEngine) — import external conversation exports into the `ai_chat_transcripts` CCT. Tool argument schemas are now normalized before being embedded in provider payloads (DeepSeek client, REST `/tools` schema output, `WP_MCP_AI_Tool_Service`, and the OOS `ChatOrchestrator`), preventing provider streaming failures from non-compliant schemas; registrations skipped for a missing tool contract are logged.

**New in v1.1.59:** Two read-only base discovery tools — `list_terms` and `list_taxonomies` (`includes/tools/`, wordpress-core group) — companions to `create_term`/`update_term`. ~32 previously-orphaned base tool files are now registered (2FA setup, content freshness, batch tools, omni-video, SEO/image optimizers, Site Kit integrations…). Legacy-format tool classes (pre-interface) are transparently wrapped by `WP_MCP_AI_Legacy_Tool_Wrapper` + `WP_MCP_AI_Tool_Legacy_Definition` (`includes/tools/`), so old-style `get_definition()`/`execute()` classes register without refactoring. New **`wp_mcp_ai_tools_init`** action fires after default + third-party registration so side-loaders (e.g. `includes/orchestration-init.php`) can register late. The registry tracks availability-check failures in `unavailable_tool_slugs` (alongside the existing `unavailable_tool_messages`), letting callers distinguish "known but unavailable" from "never registered".

**New in August 2026 (v1.1.58):** Composio Connect — 6 beta tools under `addons/pro/includes/tools/composio/` (`composio_list_tools`, `composio_get_tool_schema`, `composio_list_connected_accounts`, `composio_create_connect_link`, `composio_execute_tool`, `composio_manage_triggers`) backed by the `addons/pro/includes/composio/` subsystem (OAuth auth handler, API client, trigger bridge, signed webhook controller). OOS engine scoping: `ToolScope` / `ToolRestriction` domain objects (`lib/core`) + Pro composition subsystem (`addons/pro/includes/composition/`) — see [`.context/oos-engine.md`](oos-engine.md) and [`.context/tool-registry.md`](tool-registry.md).

**New in August 2026:** `list_mcp_tools` discovery tool (234 lines) — enables AI agent self-discovery of all available MCP tools. Returns tool names, descriptions, and JSON Schema parameter definitions. Filterable by toolkit namespace and search term. Design System tool preset (`design-system`) — 72 tools across 13 categories.

---

## Per-Toolkit MCP Servers (v1.1.40 — 33 servers)

Each Pro toolkit can expose its tools as an independent MCP JSON-RPC endpoint. **33 servers** are registered (up from 29), including 4 new Phase 8 servers:

| Server | Slug | Tools | Backend |
|--------|------|-------|---------|
| Pro Scheduler | `pro-scheduler` | 14 | WP-Cron + Schedule Manager |
| FlowHub Sync | `flowhub` | 6 | Action Scheduler + CCT cache |
| Shopify Sync | `shopify-sync` | 5 | Action Scheduler + CCT cache |
| EZuite ERP Sync | `ezuite` | 6 | Action Scheduler + CCT cache |

Shared infrastructure:
- **`ScheduledToolkitServerTrait`** — sync-interval, sync-status, connection-health, limit annotations.
- **OAuth 2.0** — PKCE flow, hierarchical scopes (`mcp:read`/`mcp:write`), browser-based login, token management UI.
- **Per-tool scope annotations** — `compute_tool_scopes()` marks each tool as `read_only` or `read_write`.

Reference: `addons/pro/includes/mcp-servers/README.md`, `docs/project/proposals/pro-toolkit-mcp-servers-expansion-plan.md`.

---

## Tool Presets System (v1.1.40)

Tools can be grouped into presets organized in a layered hierarchy:

- **Base Layer** → **Essentials Layer** → **Extended Layer** → **Specialist Layer**. Additive; assigning essentials auto-includes base.
- **Deduplication** — within-layer, cross-layer, and assistant-level. No tool appears twice in the final list.
- **Auto-upgrade** — validated tool variants automatically replace non-validated versions when available.
- **Tool payload cap** — 100 tools per assistant (raised from 50).
- Tools without `tool_call_id` in DeepSeek streaming are now handled: always included in `extract_request_messages` fallback; stripped from conversation when missing.

Reference: `docs/features/tool-presets-system.md`.

---

## Tool Description Engineering (v1.1.83)

Tool descriptions are engineered for the LLM, not just the admin UI:

- **`WP_MCP_AI_Tool_Usage_Guidance_Interface`** — optional tool interface declaring `get_usage_guidance()`, returning `when_to_use` / `when_not_to_use` / `related_tools` / `notes` (all keys optional).
- **Registry assembly** — `WP_MCP_AI_Tool_Registry::get_model_facing_description()` appends the guidance to the model-facing payload as a compact `[Usage: …]` suffix, mirroring the existing `[Data contract: …]` suffix so strict OpenAI schemas stay valid.
- **`WPMCPAI.Tools.ToolDescriptionGuidance` sniff** — warns when a tool implements `WP_MCP_AI_Tool_Interface` but neither implements the guidance interface nor embeds usage guidance in `get_description()`. **Sweep complete:** all base (`includes/tools/`) and Pro (`addons/pro/includes/tools/`) tool classes carry guidance — full-tree run passes 1,584/1,584 files with zero warnings (`vendor/bin/phpcs --standard=phpcs/WPMCPAI/ruleset.xml --severity=5 includes/tools addons/pro/includes/tools`). The sniff is now enforced at severity 5 in `phpcs.xml.dist` (warnings, so CI error thresholds are unaffected) so new tool classes without guidance surface on PRs. Legacy-format tools (plain classes without `implements`) opt in via a `get_usage_guidance()` method or a `usage_guidance` key in `get_definition()`, forwarded at runtime by `WP_MCP_AI_Legacy_Tool_Wrapper`.
- **Adaptive tool cap (opt-in)** — option `wp_mcp_ai_adaptive_tool_cap` (default off) + `WP_MCP_AI_Tool_Payload_Advisor` lower the effective payload cap by model context window: 40 tools ≤128K, 64 ≤256K, 100 above. Per-assistant override: `_wp_mcp_ai_adaptive_tool_cap` meta (`'on'` / `'off'` / `''` inherit) saved from the Assistant edit screen's Default Settings metabox and resolved by `WP_MCP_AI_Tool_Payload_Advisor::is_adaptive_cap_enabled( $assistant_config )`.
- **`list_mcp_tools` lazy schemas** — new params `tool_slug` (fetch one tool's full schema on demand) and `include_schemas` (default `true`; `false` returns a lean name/description/toolkit/risk catalogue).

Reference: `docs/features/tool-description-guidelines.md`, `docs/project/proposals/tool-description-engineering-proposal.md`.

---

## File Locations

| Type | Directory | Registration File |
|------|-----------|------------------|
| Base tools | `includes/tools/class-wp-mcp-ai-tool-{name}.php` | `includes/tools-init.php` |
| Base categorized | `includes/tools/{category}/class-wp-mcp-ai-tool-{name}.php` | `includes/{category}-init.php` or `includes/okf/okf-init.php` |
| Pro tools | `addons/pro/includes/tools/class-wp-mcp-ai-pro-tool-{name}.php` | `addons/pro/mcp-ai-wpoos-pro.php` |
| Pro categorized | `addons/pro/includes/tools/{category}/class-wp-mcp-ai-tool-{name}.php` | `addons/pro/mcp-ai-wpoos-pro.php` |
| MCP servers | `addons/pro/includes/mcp-servers/servers/class-wp-mcp-ai-{name}-mcp-server.php` | `addons/pro/includes/mcp-servers/mcp-servers-init.php` |

---

## Minimal Tool Skeleton

```php
<?php
/**
 * Tool: {slug} — {Brief description}.
 *
 * @package MCP_AI_WPooS
 * @since   1.x.x
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * {ClassName} — {Brief description}.
 *
 * @since 1.x.x
 */
class WP_MCP_AI_Tool_{Name} extends WP_MCP_AI_Tool_Base {

    /**
     * Returns the tool slug.
     *
     * @return string
     */
    public function get_slug() {
        return '{slug}';
    }

    /**
     * Returns the tool definition for the LLM.
     *
     * @return array
     */
    public function get_definition() {
        return array(
            'name'                => '{Display Name}',
            'description'         => '{Description for the LLM model}.',
            'required_capability' => '{wp_capability}',
            'parameters'          => array(
                'type'       => 'object',
                'properties' => array(
                    'action' => array(
                        'type'        => 'string',
                        'description' => 'Action to perform.',
                        'enum'        => array( 'create', 'list', 'delete' ),
                    ),
                ),
                'required' => array( 'action' ),
            ),
        );
    }

    /**
     * Executes the tool.
     *
     * @param array $arguments Tool arguments from the LLM.
     * @param array $context   Execution context (user_id, assistant, etc.).
     * @return array|WP_Error Result array or WP_Error on failure.
     */
    public function execute( $arguments, $context ) {
        if ( ! current_user_can( $this->get_required_capability() ) ) {
            return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos' ) );
        }

        $action = isset( $arguments['action'] ) ? sanitize_key( $arguments['action'] ) : '';

        switch ( $action ) {
            case 'create':
                return $this->handle_create( $arguments );
            case 'list':
                return $this->handle_list( $arguments );
            case 'delete':
                return $this->handle_delete( $arguments );
            default:
                return new WP_Error( 'invalid_action', __( 'Invalid action.', 'mcp-ai-wpoos' ) );
        }
    }
}
```

---

## Registering a Base Tool

In `includes/tools-init.php`:

```php
// Inside the registration function:
require_once WP_MCP_AI_PLUGIN_DIR . 'includes/tools/class-wp-mcp-ai-tool-{name}.php';
$registry->register_tool( 'WP_MCP_AI_Tool_{Name}' );
```

## Registering a Pro Tool

In `addons/pro/mcp-ai-wpoos-pro.php`, in the class loader section and the tool group map:

```php
// Class loader (load_tool_classes method):
'WP_MCP_AI_Tool_{Name}' => 'includes/tools/class-wp-mcp-ai-tool-{name}.php',

// Tool group map:
'tool_slug' => array(
    'class' => 'WP_MCP_AI_Tool_{Name}',
    'group' => 'wordpress-core',  // or other group
),
```

---

## Base Version Guard

Pro-only tools must be wrapped:

```php
if ( ! defined( 'WP_MCP_AI_BASE_VERSION' ) || ! WP_MCP_AI_BASE_VERSION ) {
    // Register pro tool
}
```

Or check the toolkit enable flag:

```php
if ( $this->is_toolkit_enabled( 'enable_crm_toolkit' ) ) {
    // Register CRM tools
}
```

---

## Optional Data-Contract Metadata (Unix Theory P3)

Tools may implement `WP_MCP_AI_Tool_Data_Contract_Interface`
(`includes/interfaces/interface-wp-mcp-ai-tool.php`) to declare what shape
of payload they produce and which input shapes they accept:

```php
class WP_MCP_AI_Tool_Example
    extends WP_MCP_AI_Tool_Base
    implements WP_MCP_AI_Tool_Data_Contract_Interface {

    public function get_data_contract() {
        return array(
            'produces' => 'post_id',
            'consumes' => array( 'post_id', 'post_ref' ),
        );
    }
}
```

`WP_MCP_AI_Tool_Registry::get_tool_data_contract( $slug )` normalises the
values via `sanitize_key()` and dedupes them. The tool-service surface
appends the line `[Data contract: produces=X, consumes=A|B]` to the
tool's description **only** in the OpenAI function-calling payload (OpenAI
rejects unknown top-level schema keys, so we cannot use a side-channel
field). Filter `wp_mcp_ai_tool_data_contract_description_suffix` lets a
tool customise the suffix per-request.

The contract is purely advisory metadata for the model and for downstream
hint planners; it does **not** validate inputs at runtime.

**Vocabulary rule (D1):** contract names must be the *exact* envelope /
parameter key names flowing between tools (`job_id`, `post_id`, `term_id`,
`assistant_id`, `vector_store_id`, `batch_id`, `schedule_id`). A tool
`produces X` iff its success envelope carries key `X`; a tool `consumes X`
iff its parameters schema has property `X`. Scope rule (D2): only
ID-bearing CRUD families are annotated; generators, search tools, and
stateless utilities stay contract-less by design.

**Rollout status (complete, Sep 2026):** all 15 ID-bearing families are
annotated via PRs #6729–#6738 — `job_id` (cron), `plan_id` (task plans),
`session_id` (autonomous sessions), `room_id` (webchat), `post_id`, `term_id`,
`assistant_id`, `vector_store_id`, `batch_id` (base) and `schedule_id`,
`item_id` (toolkit CPTs), `record_id` (medical records), `member_id`,
`event_id` (Google Calendar), `snippet_id` (WPCode) (Pro; medical-record
and member tool mirrors are ported to the CG Pro addon). Verified
out-of-scope: `workflow_id` (no tool produces it), `profession_id`
(slug-keyed), `team_id` (nested, unconsumed), `agent_id` (nested
assistant-ID aliases), plus the by-design exclusions listed in the
manifest fixture.

The manifest fixture `tests/fixtures/tool-contract-manifest.php` is the
single source of truth: the L1 honesty suite
(`tests/test-tool-id-handoff-contract.php`) checks it in both directions
(unvetted annotations fail CI) and the L2 round-trip suite
(`tests/test-tool-id-handoff-round-trip.php`) executes the
create → fetch → update → delete chain deterministically. Manifest
entries must land in the same PR as their annotations. Full plan:
`docs/project/proposals/P3-data-contract-rollout-plan-2026-09.md`.

---

## Non-Loggable Result Fields (capability credentials)

Most secrets are caught automatically before a log entry is persisted: the
logger's key deny-list masks `api_key` / `*_token` / `*_secret`-style keys, and
its URL redactor masks credential-bearing **query parameters**. Neither can
help when the credential *is* an opaque URL path segment, or when it sits under
an innocuous key like `url`, `link`, or `data` — `/link/lk_9XgCEUuh9JIN` is
indistinguishable from `/uploads/2026/08/image.png` to any heuristic. **Only
the tool knows its own result field is secret.**

Tools that return such values implement
`WP_MCP_AI_Tool_Sensitive_Result_Interface`
(`includes/interfaces/interface-wp-mcp-ai-tool.php`):

```php
class WP_MCP_AI_Tool_Example
    implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Sensitive_Result_Interface {

    public function get_sensitive_result_fields() {
        return array(
            'url',                                // top-level key
            'data.url',                           // nested key
            'components.plugins.*.download_url',  // any list element
        );
    }
}
```

`WP_MCP_AI_Logger::log_tool_execution()` masks every declared path with
`[redacted]` **before** `limit_result_payload()` JSON-truncates the preview
(otherwise the paths would no longer be addressable). The same paths are masked
in `arguments` and on the `tool_error` path. Declaring a container key masks its
whole subtree, which is how tools returning an unbounded third-party payload
(`composio_execute_tool` → `result`) opt out wholesale.

This affects **logging only** — the value returned to the caller and to the
model is never altered. Tools that declare nothing are completely unaffected.
Legacy-format tools reach the mechanism by exposing the same method; the
`WP_MCP_AI_Legacy_Tool_Wrapper` forwards it.

Filter `wp_mcp_ai_tool_sensitive_result_fields` ( `$declared`, `$tool_slug` ) is
additive-only, so it can shield a third-party tool that does not declare its
own fields but can never weaken a tool's own declaration.

Current declarers: `composio_create_connect_link`, `composio_manage_accounts`,
`composio_execute_tool`, `composio_manage_triggers`, `generate_booking_link`,
`vault_access`, `yahoo_ff_auth`, `get_update_status`.

---

## Deprecated Aliases (Unix Theory P5 — back-compat for decompositions)

When a multi-action mega-tool is decomposed into single-purpose tools,
register the old slug as a deprecated alias so existing transcripts and
saved playbooks keep working:

```php
$registry->register_deprecated_alias(
    'old_mega_tool_slug',          // legacy slug — kept callable
    'new_specific_tool_slug',      // canonical replacement
    array(
        'since'   => '1.3.0',      // version when alias landed
        'removal' => '1.4.0',      // version it will disappear
    )
);
```

Aliases are stored in a separate `$deprecated_aliases` map that is
**invisible to `build_tools_payload()`** — the LLM only sees the new
slug. `get_tool()` and `is_tool_registered()` thread through
`resolve_deprecated_alias()` so existing call sites just work. The action
`wp_mcp_ai_tool_deprecated_alias_invoked( $old, $new, $entry )` fires
**once per request per slug** (state reset in tests via
`reset_deprecated_alias_invocations()`), making it easy for observability
exporters to count residual usage and decide when removal is safe.

Master plan: [`docs/project/proposals/audits/P5-action-split-part-2-plan-2026-05.md`](../docs/project/proposals/audits/P5-action-split-part-2-plan-2026-05.md).

---

## Tool Return Format

Tools return **exactly one of two shapes** — the canonical envelope (see [`CLAUDE.md`](../CLAUDE.md#tool-return-format--canonical-envelope) and [`.context/conventions.md`](conventions.md#tool-return-envelope-canonical)):

```php
// Success:
return array(
    'success' => true,
    'message' => __( 'Done.', 'mcp-ai-wpoos' ),
    'data'    => $results,
);

// Error (use WP_Error — never `success => false`):
return new WP_Error( 'not_found', __( 'Resource not found.', 'mcp-ai-wpoos' ) );
```

For success responses, compose `format_success_response( $message, $data )` from [`trait-wp-mcp-ai-tool-envelope.php`](../includes/tools/trait-wp-mcp-ai-tool-envelope.php) — `use WP_MCP_AI_Tool_Envelope;` in the tool class. Tools that also need the broader chat-response helpers (collections, empty-result messages, etc.) should `use WP_MCP_AI_Tool_Chat_Response;` instead — it composes the envelope trait so `format_success_response()` is identical from either trait.

Returning `array( 'success' => false, ... )` for errors is forbidden in new code; observability subscribers (`wp_mcp_ai_after_tool_execution`, OTel, audit log, token tracking) rely on `is_wp_error( $result )` to classify outcomes. The `WPMCPAI.Tools.CanonicalReturnEnvelope` PHPCS sniff (Phase P1) warns on this pattern.

---

## Parameter Types Reference

```php
// String parameter:
array(
    'type'        => 'string',
    'description' => 'Description.',
)

// Integer parameter:
array(
    'type'        => 'integer',
    'description' => 'Numeric ID.',
    'minimum'     => 1,
)

// Boolean parameter:
array(
    'type'        => 'boolean',
    'description' => 'Whether to include X.',
    'default'     => false,
)

// Enum parameter:
array(
    'type'        => 'string',
    'description' => 'Action to perform.',
    'enum'        => array( 'create', 'list', 'delete' ),
)

// Array parameter:
array(
    'type'        => 'array',
    'description' => 'List of IDs.',
    'items'       => array( 'type' => 'integer' ),
)
```

---

## Capability Reference for Tools

| Tool Type | Recommended Capability |
|-----------|----------------------|
| Read-only public | `read` |
| Create/edit content | `edit_posts` |
| Delete content | `delete_posts` |
| Manage settings | `manage_options` |
| User management | `manage_options` |
| Medical/healthcare | Custom cap via plugin |

---

## Common Sanitization in Tool execute()

```php
$name     = isset( $arguments['name'] ) ? sanitize_text_field( $arguments['name'] ) : '';
$post_id  = isset( $arguments['post_id'] ) ? absint( $arguments['post_id'] ) : 0;
$content  = isset( $arguments['content'] ) ? wp_kses_post( $arguments['content'] ) : '';
$url      = isset( $arguments['url'] ) ? esc_url_raw( $arguments['url'] ) : '';
$action   = isset( $arguments['action'] ) ? sanitize_key( $arguments['action'] ) : '';
```
